<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Jadwal;
use App\Models\KonfigurasiPenjadwalan;
use App\Models\SimulasiJadwal;
use App\Services\Penjadwalan\PenyelesaiJadwal;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use LogicException;
use RuntimeException;

/**
 * Mengukur kualitas jadwal dan memperbaikinya dengan pencarian lokal.
 *
 * Skor kualitas adalah JUMLAH PENALTI: makin kecil makin baik. Bobotnya ada di BOBOT.
 * Optimasi hanya memindahkan sesi bila penalti benar-benar turun dan tidak pernah melanggar batasan keras
 * (bentrok dosen/ruangan/kelas, istirahat, jam operasional, ketersediaan). Hasilnya diverifikasi ulang
 * dengan ConflictDetectionService sebelum disimpan; bila ada bentrok, seluruh perubahan dibatalkan.
 */
class ScheduleOptimizationService
{
    public const BOBOT = [
        'sabtu'            => 50,   // per sesi pada hari Sabtu
        'jumat'            => 4,    // per sesi pada hari Jumat
        'kelas_padat'      => 8,    // per kelas-hari dengan lebih dari 3 sesi
        'jam_kosong_30m'   => 1,    // per 30 menit jam kosong di antara sesi satu kelas pada hari yang sama
        'sesi_sore'        => 3,    // per sesi yang dimulai pukul 15.30 atau lebih
        'jenis_ruangan'    => 20,   // per sesi yang jenis ruangannya tidak sesuai
        'kapasitas'        => 10,   // per sesi yang melebihi kapasitas ruangan
    ];

    public const BATAS_SESI_PER_HARI = 3;
    public const MENIT_SORE = 15 * 60 + 30;

    public function __construct(private AutoSchedulingService $otomatis, private ConflictDetectionService $deteksi)
    {
    }

    /**
     * Ukuran kualitas sekumpulan jadwal. Relasi mataKuliah, kelas, dan ruangan sebaiknya sudah dimuat.
     * @param Collection<int, Jadwal> $jadwal
     */
    public function metrik(Collection $jadwal): array
    {
        $istMulai = ConflictDetectionService::menit((string) KonfigurasiPenjadwalan::nilai('istirahat_mulai', '12:30'));
        $istSelesai = ConflictDetectionService::menit((string) KonfigurasiPenjadwalan::nilai('istirahat_selesai', '13:00'));

        $perHari = array_fill_keys(array_keys(Jadwal::HARI), 0);
        $kelasHari = [];
        $hariKelas = [];
        $hariDosen = [];
        $sore = $jenisSalah = $kapasitasLebih = $tanpaDosen = 0;

        foreach ($jadwal as $j) {
            $s = ConflictDetectionService::menit($j->jam_mulai);
            $e = ConflictDetectionService::menit($j->jam_selesai);
            $h = (int) $j->hari;
            $perHari[$h] = ($perHari[$h] ?? 0) + 1;

            $kelasIds = $j->kelas->pluck('id')->all();
            foreach ($kelasIds as $k) {
                $kelasHari[$k][$h][] = [$s, $e];
                $hariKelas[$k][$h] = true;
            }
            if ($j->dosen_id) {
                $hariDosen[$j->dosen_id][$h] = true;
            } else {
                $tanpaDosen++;
            }
            if ($s >= self::MENIT_SORE) {
                $sore++;
            }
            if ($j->ruangan) {
                if ($j->mataKuliah && $j->mataKuliah->jenis_ruangan !== $j->ruangan->jenis) {
                    $jenisSalah++;
                }
                if ($j->ruangan->kapasitas && (int) $j->kelas->sum('jumlah_mhs') > $j->ruangan->kapasitas) {
                    $kapasitasLebih++;
                }
            }
        }

        $padat = 0;
        $kosongMenit = 0;
        foreach ($kelasHari as $perKelas) {
            foreach ($perKelas as $sesi) {
                if (count($sesi) > self::BATAS_SESI_PER_HARI) {
                    $padat++;
                }
                usort($sesi, fn ($a, $b) => $a[0] <=> $b[0]);
                $akhir = $sesi[0][1];
                foreach (array_slice($sesi, 1) as [$s, $e]) {
                    if ($s > $akhir) {
                        $kosongMenit += ($s - $akhir) - max(0, min($s, $istSelesai) - max($akhir, $istMulai));
                    }
                    $akhir = max($akhir, $e);
                }
            }
        }

        $skor = self::BOBOT['sabtu'] * ($perHari[6] ?? 0)
            + self::BOBOT['jumat'] * ($perHari[5] ?? 0)
            + self::BOBOT['kelas_padat'] * $padat
            + self::BOBOT['jam_kosong_30m'] * ($kosongMenit / 30)
            + self::BOBOT['sesi_sore'] * $sore
            + self::BOBOT['jenis_ruangan'] * $jenisSalah
            + self::BOBOT['kapasitas'] * $kapasitasLebih;

        return [
            'sesi'              => $jadwal->count(),
            'per_hari'          => $perHari,
            'sabtu'             => $perHari[6] ?? 0,
            'kelas_hari_padat'  => $padat,
            'jam_kosong_menit'  => (int) $kosongMenit,
            'sesi_sore'         => $sore,
            'jenis_ruangan_salah' => $jenisSalah,
            'kapasitas_lebih'   => $kapasitasLebih,
            'tanpa_dosen'       => $tanpaDosen,
            'hari_kuliah_kelas' => $hariKelas ? round(array_sum(array_map('count', $hariKelas)) / count($hariKelas), 2) : 0,
            'hari_mengajar_dosen' => $hariDosen ? round(array_sum(array_map('count', $hariDosen)) / count($hariDosen), 2) : 0,
            'skor'              => round($skor, 1),
        ];
    }

    /** Jadwal resmi yang tetap berlaku digabung dengan isi simulasi: gambaran jadwal bila simulasi diterapkan. */
    public function kumpulkan(SimulasiJadwal $sim): Collection
    {
        $o = $this->opsiDari($sim);
        ['tetap' => $tetap] = $this->otomatis->konteks($o);
        $tetap->load(['mataKuliah', 'dosen', 'ruangan', 'kelas']);

        $isi = Jadwal::where('simulasi_id', $sim->id)->with(['mataKuliah', 'dosen', 'ruangan', 'kelas'])->get();

        return $tetap->concat($isi)->values();
    }

    public function opsiDari(SimulasiJadwal $sim): array
    {
        return $this->otomatis->normalisasiOpsi(($sim->parameter ?? []) + ['tahun_akademik_id' => $sim->tahun_akademik_id]);
    }

    /**
     * Perbaiki isi simulasi. Mengembalikan ringkasan sebelum dan sesudah.
     * @return array{sebelum:array,sesudah:array,pindah:int,putaran:int,detik:float,dibatalkan:bool}
     */
    public function optimalkan(SimulasiJadwal $sim, int $maksPutaran = 20, int $maksDetik = 20): array
    {
        if ($sim->status !== 'draft') {
            throw new RuntimeException('Hanya simulasi berstatus draft yang dapat dioptimalkan.');
        }

        $o = $this->opsiDari($sim);
        $o['seed'] = 0;   // tanpa derau acak agar perbaikan hanya digerakkan oleh penalti
        $o['maks_detik'] = $maksDetik;
        ['tetap' => $tetap] = $this->otomatis->konteks($o);
        [$penyelesai, $ruangan, $perSks] = $this->otomatis->siapkan($o, $tetap);

        $sebelum = $this->metrik($this->kumpulkan($sim));

        $isi = Jadwal::where('simulasi_id', $sim->id)
            ->with(['penugasan.mataKuliah', 'penugasan.dosen', 'penugasan.kelas'])
            ->orderBy('id')->get();

        $peta = [];
        $peringatan = [];
        foreach ($isi as $j) {
            $v = $this->otomatis->variabel($j->penugasan, $ruangan, $perSks, $peringatan);
            $ruangAwal = $j->ruangan_id ?: ($v['ruang'][0] ?? null);
            if (! $v || ! $ruangAwal) {
                continue;
            }
            $i = $penyelesai->tambahVariabel($v);
            $peta[$i] = $j;
            $penyelesai->tempatkan($i, (int) $j->hari, $this->otomatis->unitKe(ConflictDetectionService::menit($j->jam_mulai), false), (int) $ruangAwal);
        }

        $hasil = $penyelesai->perbaiki($maksPutaran, $maksDetik);

        try {
            return DB::transaction(function () use ($hasil, $peta, $perSks, $sim, $sebelum) {
                $berubah = 0;
                foreach ($hasil['assign'] as $i => [$h, $s, $r]) {
                    $j = $peta[$i];
                    $mulai = ConflictDetectionService::format($s * PenyelesaiJadwal::UNIT) . ':00';
                    if ((int) $j->hari === $h && ConflictDetectionService::normal($j->jam_mulai) === $mulai && (int) $j->ruangan_id === $r) {
                        continue;
                    }
                    $j->update([
                        'hari'        => $h,
                        'jam_mulai'   => $mulai,
                        'jam_selesai' => ConflictDetectionService::tambahMenit($mulai, $j->penugasan->sks_efektif * $perSks),
                        'ruangan_id'  => $r,
                        'versi'       => $j->versi + 1,
                    ]);
                    $berubah++;
                }

                // Jaring pengaman: hasil akhir tidak boleh mengandung bentrok
                $akhir = $this->kumpulkan($sim);
                if ($this->deteksi->pindaiKoleksi($akhir)) {
                    throw new RuntimeException('Optimasi dibatalkan karena menghasilkan bentrok.');
                }

                // Optimasi tidak boleh memperburuk skor yang dilaporkan: tanpa penurunan, semua perubahan dibatalkan
                $sesudah = $this->metrik($akhir);
                if ($sesudah['skor'] >= $sebelum['skor']) {
                    throw new LogicException('Tidak ada perbaikan.');
                }

                $ringkas = ['sebelum' => $sebelum, 'sesudah' => $sesudah, 'pindah' => $berubah, 'putaran' => $hasil['putaran'], 'detik' => $hasil['detik'], 'dibatalkan' => false];
                $this->catat($sim, $ringkas, $sesudah);

                return $ringkas;
            });
        } catch (LogicException) {
            $ringkas = ['sebelum' => $sebelum, 'sesudah' => $sebelum, 'pindah' => 0, 'putaran' => $hasil['putaran'], 'detik' => $hasil['detik'], 'dibatalkan' => true];
            $this->catat($sim, $ringkas, $sebelum);

            return $ringkas;
        }
    }

    private function catat(SimulasiJadwal $sim, array $ringkas, array $kualitas): void
    {
        $metrik = $sim->metrik ?? [];
        $metrik['kualitas'] = $kualitas;
        $metrik['optimasi'] = ['skor_sebelum' => $ringkas['sebelum']['skor'], 'skor_sesudah' => $ringkas['sesudah']['skor']] + $ringkas;
        $sim->update(['metrik' => $metrik]);

        ActivityLog::catat(
            'optimasi', $sim,
            $ringkas['dibatalkan']
                ? "Optimasi simulasi \"{$sim->nama}\": tidak ada perbaikan, skor tetap {$ringkas['sebelum']['skor']}."
                : "Optimasi simulasi \"{$sim->nama}\": skor {$ringkas['sebelum']['skor']} menjadi {$ringkas['sesudah']['skor']}, {$ringkas['pindah']} sesi dipindah.",
            ['skor' => $ringkas['sebelum']['skor']], ['skor' => $ringkas['sesudah']['skor']]
        );
    }
}
