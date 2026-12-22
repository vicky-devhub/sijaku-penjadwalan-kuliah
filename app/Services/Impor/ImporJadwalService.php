<?php

namespace App\Services\Impor;

use App\Models\ActivityLog;
use App\Models\Dosen;
use App\Models\Jadwal;
use App\Models\Kelas;
use App\Models\KonfigurasiPenjadwalan;
use App\Models\MataKuliah;
use App\Models\Penugasan;
use App\Models\Ruangan;
use App\Models\TahunAkademik;
use App\Services\ConflictDetectionService;
use App\Support\PengelompokDosen;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Menerapkan baris impor (dari Excel/CSV/PDF) menjadi penugasan dan jadwal draft.
 *
 * Pratinjau dan penyimpanan memakai jalur yang SAMA: pratinjau menjalankan semuanya di dalam transaksi
 * lalu membatalkannya, sehingga hasil pratinjau (termasuk bentrok antar baris yang diimpor) persis sama
 * dengan hasil penyimpanan.
 *
 * Aturan: tidak ada data yang dikarang. Kelas dan ruangan harus sudah ada; mata kuliah dan dosen yang
 * belum ada dibuat dengan status "perlu verifikasi"; jadwal yang bentrok tidak disimpan.
 */
class ImporJadwalService
{
    public const STATUS_SIMPAN = ['ok', 'peringatan'];

    public function __construct(private ConflictDetectionService $deteksi)
    {
    }

    /** Kunci pembanding label kelas: "Infor. 1A" -> "1a", "ISLAM 1A (Gab. A - B)" -> "islam1a", "5 JAR 1" -> "5jar1". */
    public static function kunciKelas(string $label): string
    {
        $label = preg_replace('/^\s*infor\.?\s*/i', '', $label);
        $label = preg_replace('/\(.*$/', '', $label);

        return mb_strtolower(preg_replace('/[\s.]+/', '', $label));
    }

    /**
     * @param  array<int,array>  $baris  baris baku dari PembacaBerkas
     * @return array{grup:array<int,array>, ringkasan:array<string,int>}
     */
    public function jalankan(array $baris, TahunAkademik $ta, bool $simpan): array
    {
        $peta = $this->petaKelas($ta);
        $kelompok = $this->kelompokkan($baris);
        $grup = [];

        DB::beginTransaction();
        try {
            foreach ($kelompok as $g) {
                $grup[] = $this->proses($g, $ta, $peta);
            }
            $simpan ? DB::commit() : DB::rollBack();
        } catch (Throwable $e) {
            DB::rollBack();
            throw $e;
        }

        $ringkasan = ['total' => count($grup), 'ok' => 0, 'peringatan' => 0, 'lewati' => 0, 'galat' => 0, 'jadwal' => 0, 'penugasan' => 0];
        foreach ($grup as $g) {
            $ringkasan[$g['status']]++;
            if (in_array($g['status'], self::STATUS_SIMPAN, true)) {
                $ringkasan[$g['punya_jadwal'] ? 'jadwal' : 'penugasan']++;
            }
        }

        if ($simpan) {
            ActivityLog::catat('impor', null, "Impor berkas: {$ringkasan['jadwal']} jadwal dan {$ringkasan['penugasan']} penugasan tanpa jadwal disimpan, {$ringkasan['lewati']} dilewati, {$ringkasan['galat']} ditolak.");
        }

        return ['grup' => $grup, 'ringkasan' => $ringkasan];
    }

    /** Baris dengan MK, dosen, hari, jam, ruangan yang sama digabung: kelasnya menjadi satu kelas gabungan. */
    private function kelompokkan(array $baris): array
    {
        $hasil = [];
        foreach ($baris as $r) {
            $dosen = $this->namaDosen($r['dosen'] ?? null);
            $kunci = implode('|', [
                MataKuliah::buatNamaKunci($r['mata_kuliah']), $r['sks'], $dosen ? Dosen::buatNamaKunci($dosen) : '-',
                $r['hari'] ?? '-', $r['jam_mulai'] ?? '-', $r['jam_selesai'] ?? '-', Ruangan::normalisasiKode((string) ($r['ruangan'] ?? '')),
            ]);
            $hasil[$kunci] ??= ['baris' => [], 'kelas' => [], 'data' => $r + ['dosen_bersih' => $dosen]];
            $hasil[$kunci]['baris'][] = $r['no'];
            foreach (preg_split('/\s*[,;]\s*/', (string) $r['kelas'], -1, PREG_SPLIT_NO_EMPTY) as $k) {
                $hasil[$kunci]['kelas'][] = $k;
            }
        }

        return array_values($hasil);
    }

    private function namaDosen(?string $nama): ?string
    {
        $nama = $nama === null ? '' : PengelompokDosen::rapikan($nama);
        if ($nama === '' || preg_match('/^(-|tim dosen|tba|tbd)$/i', $nama) || str_starts_with(mb_strtolower($nama), 'pindah')) {
            return null;
        }

        return $nama;
    }

    /** @return array<string,Kelas[]> kunci => daftar kelas (lebih dari satu = ambigu) */
    private function petaKelas(TahunAkademik $ta): array
    {
        $peta = [];
        foreach (Kelas::whereHas('semester', fn ($q) => $q->where('tahun_akademik_id', $ta->id))->get() as $k) {
            $peta[self::kunciKelas($k->kode)][] = $k;
        }

        return $peta;
    }

    private function proses(array $g, TahunAkademik $ta, array $peta): array
    {
        $d = $g['data'];
        $punyaJadwal = ! empty($d['hari']);
        $hasil = [
            'baris' => $g['baris'], 'status' => 'ok', 'pesan' => [], 'baru' => [], 'punya_jadwal' => $punyaJadwal,
            'ringkas' => $d['mata_kuliah'] . " ({$d['sks']} SKS)" . ' - ' . ($d['dosen_bersih'] ?? 'tanpa dosen') . ' - ' . implode(', ', array_unique($g['kelas']))
                . ($punyaJadwal ? ' - ' . (Jadwal::HARI[$d['hari']] ?? '?') . " {$d['jam_mulai']}-{$d['jam_selesai']} {$d['ruangan']}" : ''),
        ];
        $galat = function (string $pesan) use (&$hasil) {
            $hasil['status'] = 'galat';
            $hasil['pesan'][] = $pesan;
        };

        // ---- Kelas ----
        $kelas = [];
        foreach (array_unique($g['kelas']) as $label) {
            $kandidat = $peta[self::kunciKelas($label)] ?? [];
            if (count($kandidat) === 1) {
                $kelas[$kandidat[0]->id] = $kandidat[0];
            } elseif (! $kandidat) {
                $galat("Kelas \"$label\" tidak ditemukan pada tahun akademik aktif. Tambahkan dahulu di Data Kelas.");
            } else {
                $galat("Kelas \"$label\" ambigu (lebih dari satu kelas cocok).");
            }
        }
        if (! $kelas && $hasil['status'] !== 'galat') {
            $galat('Tidak ada kelas yang dikenali.');
        }

        // ---- Ruangan ----
        $ruangan = null;
        if ($punyaJadwal) {
            $ruangan = Ruangan::where('kode', Ruangan::normalisasiKode($d['ruangan']))->first();
            if (! $ruangan) {
                $galat("Ruangan \"{$d['ruangan']}\" tidak ditemukan di Data Ruangan.");
            }
        }
        if ($hasil['status'] === 'galat') {
            return $hasil;
        }

        // ---- Simpan per kelompok dengan savepoint: bila gagal, tidak ada sisa data ----
        DB::beginTransaction();
        try {
            $baru = [];
            $mk = $this->mataKuliah($d, $ruangan, $baru);
            $dosen = $this->dosen($d['dosen_bersih'], $baru, $hasil);
            $idKelas = array_keys($kelas);
            sort($idKelas);

            $penugasan = $this->penugasan($ta, $mk, $dosen, $idKelas, $baru);

            if ($punyaJadwal) {
                $sudah = Jadwal::resmi()->where('penugasan_id', $penugasan->id)
                    ->whereNotIn('status', ConflictDetectionService::STATUS_DIABAIKAN)->exists();
                if ($sudah) {
                    DB::rollBack();
                    $hasil['status'] = 'lewati';
                    $hasil['pesan'][] = 'Penugasan ini sudah memiliki jadwal; baris dilewati.';

                    return $hasil;
                }

                $kandidat = [
                    'tahun_akademik_id' => $ta->id, 'simulasi_id' => null, 'mata_kuliah_id' => $mk->id, 'dosen_id' => $dosen?->id,
                    'ruangan_id' => $ruangan->id, 'hari' => $d['hari'], 'jam_mulai' => $d['jam_mulai'], 'jam_selesai' => $d['jam_selesai'],
                    'kelas_ids' => $idKelas,
                ];
                $periksa = $this->deteksi->periksa($kandidat);
                if ($periksa['bentrok']) {
                    DB::rollBack();
                    foreach ($periksa['bentrok'] as $b) {
                        $galat($b['pesan']);
                    }

                    return $hasil;
                }
                foreach ($periksa['peringatan'] as $p) {
                    $hasil['status'] = 'peringatan';
                    $hasil['pesan'][] = $p['pesan'];
                }

                $durasi = ConflictDetectionService::menit($d['jam_selesai']) - ConflictDetectionService::menit($d['jam_mulai']);
                $harapan = $penugasan->sks_efektif * (int) KonfigurasiPenjadwalan::nilai('menit_per_sks', 50);
                if ($durasi !== $harapan) {
                    $hasil['status'] = 'peringatan';
                    $hasil['pesan'][] = "Durasi $durasi menit tidak sama dengan {$penugasan->sks_efektif} SKS x 50 menit ($harapan menit). Data dipakai apa adanya.";
                }

                $jadwal = Jadwal::create($kandidat + [
                    'penugasan_id' => $penugasan->id, 'status' => 'draft', 'sumber' => 'impor', 'versi' => 1,
                    'dibuat_oleh' => auth()->id(),
                ]);
                $jadwal->kelas()->sync($idKelas);
            }

            DB::commit();
            $hasil['baru'] = $baru;
        } catch (Throwable $e) {
            DB::rollBack();
            $galat('Gagal diproses: ' . $e->getMessage());
        }

        return $hasil;
    }

    private function mataKuliah(array $d, ?Ruangan $ruangan, array &$baru): MataKuliah
    {
        $kunci = MataKuliah::buatNamaKunci($d['mata_kuliah']);
        $mk = MataKuliah::where('nama_kunci', $kunci)->where('sks', $d['sks'])->first();
        if ($mk) {
            return $mk;
        }

        $agama = preg_match('/^agama\s+\(?(islam|protestan|katolik|hindu)\)?$/i', $d['mata_kuliah'], $m) ? mb_strtolower($m[1]) : null;
        $baru[] = "Mata kuliah baru: {$d['mata_kuliah']} ({$d['sks']} SKS), perlu diverifikasi.";

        return MataKuliah::create([
            'nama' => $d['mata_kuliah'], 'nama_kunci' => $kunci, 'sks' => $d['sks'],
            'jenis_ruangan' => $ruangan?->jenis === 'lab' ? 'lab' : 'kelas',
            'agama_khusus' => $agama, 'status_verifikasi' => 'perlu_verifikasi',
            'catatan' => 'Dibuat otomatis dari impor berkas.',
        ]);
    }

    private function dosen(?string $nama, array &$baru, array &$hasil): ?Dosen
    {
        if ($nama === null) {
            $hasil['status'] = $hasil['status'] === 'galat' ? 'galat' : 'peringatan';
            $hasil['pesan'][] = 'Dosen tidak tercantum (kosong, "Tim Dosen", atau pindah); penugasan dibuat tanpa dosen.';

            return null;
        }
        $kunci = Dosen::buatNamaKunci($nama);
        if ($kunci === '') {
            $hasil['status'] = 'peringatan';
            $hasil['pesan'][] = "Nama dosen \"$nama\" tidak dapat dibaca; penugasan dibuat tanpa dosen.";

            return null;
        }
        $dosen = Dosen::where('nama_kunci', $kunci)->first();
        if ($dosen) {
            return $dosen;
        }
        $baru[] = "Dosen baru: $nama, perlu diverifikasi.";

        return Dosen::create(['nama_lengkap' => $nama, 'nama_kunci' => $kunci, 'status_verifikasi' => 'perlu_verifikasi', 'catatan' => 'Dibuat otomatis dari impor berkas.']);
    }

    /** Cari penugasan dengan MK, dosen, dan himpunan kelas yang sama; jika tidak ada, buat baru. */
    private function penugasan(TahunAkademik $ta, MataKuliah $mk, ?Dosen $dosen, array $idKelas, array $baru): Penugasan
    {
        $kandidat = Penugasan::with('kelas')->where('tahun_akademik_id', $ta->id)->where('mata_kuliah_id', $mk->id)
            ->where('dosen_id', $dosen?->id)->get();
        foreach ($kandidat as $p) {
            $ada = $p->kelas->pluck('id')->sort()->values()->all();
            if ($ada === $idKelas) {
                return $p;
            }
        }

        $p = Penugasan::create([
            'tahun_akademik_id' => $ta->id, 'mata_kuliah_id' => $mk->id, 'dosen_id' => $dosen?->id,
            'status_verifikasi' => $baru ? 'perlu_verifikasi' : 'terverifikasi',
            'catatan' => 'Dibuat dari impor berkas.',
        ]);
        $p->kelas()->sync($idKelas);

        return $p->load('mataKuliah');
    }
}
