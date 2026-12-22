<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Jadwal;
use App\Models\SimulasiJadwal;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Simulasi jadwal: susunan otomatis yang disimpan terpisah (jadwal.simulasi_id terisi) sehingga jadwal resmi
 * tidak tersentuh. Simulasi dapat dibandingkan, divalidasi, dioptimalkan, lalu diterapkan ke jadwal resmi.
 */
class SimulasiService
{
    public function __construct(
        private AutoSchedulingService $otomatis,
        private ScheduleOptimizationService $optimasi,
        private ConflictDetectionService $deteksi,
    ) {
    }

    /**
     * Buat satu atau beberapa simulasi (varian) dari opsi yang sama dengan seed berurutan.
     * @return SimulasiJadwal[]
     */
    public function buat(string $nama, array $opsi, int $varian = 1): array
    {
        $varian = max(1, min(5, $varian));
        $hasil = [];
        $seedAwal = (int) ($opsi['seed'] ?? 0);

        for ($i = 0; $i < $varian; $i++) {
            $o = ['seed' => $seedAwal + $i] + $opsi;
            $o['seed'] = $seedAwal + $i;
            $hasil[] = $this->buatSatu($varian > 1 ? $nama . ' (varian ' . ($i + 1) . ')' : $nama, $o);
        }

        return $hasil;
    }

    private function buatSatu(string $nama, array $opsi): SimulasiJadwal
    {
        $o = $this->otomatis->normalisasiOpsi($opsi);
        $rancang = $this->otomatis->rancang($o);

        return DB::transaction(function () use ($nama, $o, $rancang) {
            $sim = SimulasiJadwal::create([
                'tahun_akademik_id' => $o['tahun_akademik_id'],
                'nama'              => mb_substr($nama, 0, 120),
                'cakupan'           => $o['semester'] ? 'semester ' . implode(', ', $o['semester']) : 'semua semester',
                'parameter'         => $o,
                'status'            => 'draft',
                'dibuat_oleh'       => auth()->id(),
            ]);

            foreach ($rancang['dijadwalkan'] as $b) {
                $p = $b['penugasan'];
                $j = Jadwal::create([
                    'tahun_akademik_id' => $p->tahun_akademik_id,
                    'penugasan_id'      => $p->id,
                    'mata_kuliah_id'    => $p->mata_kuliah_id,
                    'dosen_id'          => $p->dosen_id,
                    'ruangan_id'        => $b['ruangan']->id,
                    'hari'              => $b['hari'],
                    'jam_mulai'         => $b['jam_mulai'],
                    'jam_selesai'       => $b['jam_selesai'],
                    'status'            => 'draft',
                    'sumber'            => 'otomatis',
                    'versi'             => 1,
                    'simulasi_id'       => $sim->id,
                    'dibuat_oleh'       => auth()->id(),
                ]);
                $j->kelas()->sync($p->kelas->pluck('id')->all());
            }

            $m = $rancang['metrik'];
            $sim->update(['metrik' => [
                'total'      => $m['total'],
                'berhasil'   => $m['berhasil'],
                'gagal'      => $m['gagal'],
                'persen'     => $m['persen'],
                'node'       => $m['node'],
                'mundur'     => $m['mundur'],
                'detik'      => $m['detik'],
                'menyerah'   => $m['menyerah'],
                'waktu_habis' => $m['waktu_habis'],
                'serakah'    => $m['serakah'],
                'gagal_rinci' => array_map(fn ($g) => ['penugasan_id' => $g['penugasan']->id, 'label' => AutoSchedulingService::label($g['penugasan']), 'alasan' => $g['alasan']], $rancang['gagal']),
                'peringatan' => array_values(array_unique($rancang['peringatan'])),
                'kualitas'   => $this->optimasi->metrik($this->optimasi->kumpulkan($sim)),
            ]]);

            ActivityLog::catat('generate', $sim, "Membuat simulasi \"{$sim->nama}\": {$m['berhasil']} dari {$m['total']} penugasan terjadwal.");

            return $sim;
        });
    }

    /**
     * Validasi simulasi terhadap kondisi jadwal resmi saat ini.
     * @return array{valid:bool,bentrok:array,belum:array,peringatan:array,kualitas:array,jumlah:int,dihapus:int}
     */
    public function validasi(SimulasiJadwal $sim): array
    {
        $o = $this->optimasi->opsiDari($sim);
        $gabungan = $this->optimasi->kumpulkan($sim);

        // hanya bentrok yang melibatkan isi simulasi; bentrok antar jadwal resmi bukan urusan simulasi ini
        $bentrok = array_values(array_filter(
            $this->deteksi->pindaiKoleksi($gabungan),
            fn ($b) => (int) $b["a"]->simulasi_id === (int) $sim->id || (int) $b["b"]->simulasi_id === (int) $sim->id
        ));

        ['penugasan' => $cakupan, 'akanDihapus' => $akanDihapus] = $this->otomatis->konteks($o);
        $terjadwal = $gabungan->pluck('penugasan_id')->all();
        $alasan = collect($sim->metrik['gagal_rinci'] ?? [])->keyBy('penugasan_id');
        $belum = [];
        foreach ($cakupan as $p) {
            if (! in_array($p->id, $terjadwal, true)) {
                $belum[] = ['label' => AutoSchedulingService::label($p), 'alasan' => $alasan[$p->id]['alasan'] ?? 'Tidak ada jadwal pada simulasi maupun jadwal resmi.'];
            }
        }

        $kualitas = $this->optimasi->metrik($gabungan);
        $peringatan = [];
        if ($kualitas['jenis_ruangan_salah']) {
            $peringatan[] = $kualitas['jenis_ruangan_salah'] . ' sesi memakai ruangan yang jenisnya tidak sesuai.';
        }
        if ($kualitas['kapasitas_lebih']) {
            $peringatan[] = $kualitas['kapasitas_lebih'] . ' sesi melebihi kapasitas ruangan.';
        }
        if ($kualitas['tanpa_dosen']) {
            $peringatan[] = $kualitas['tanpa_dosen'] . ' sesi belum memiliki dosen pengampu.';
        }
        if ($kualitas['sabtu']) {
            $peringatan[] = $kualitas['sabtu'] . ' sesi dijadwalkan pada hari Sabtu.';
        }

        return [
            'valid'      => ! $bentrok,
            'bentrok'    => $bentrok,
            'belum'      => $belum,
            'peringatan' => $peringatan,
            'kualitas'   => $kualitas,
            'jumlah'     => $gabungan->where('simulasi_id', $sim->id)->count(),
            'dihapus'    => $akanDihapus->whereIn('penugasan_id', $gabungan->where('simulasi_id', $sim->id)->pluck('penugasan_id'))->count(),
        ];
    }

    /**
     * Jadikan isi simulasi sebagai jadwal resmi (status draft). Setiap jadwal diperiksa ulang terhadap jadwal resmi
     * saat ini; yang bermasalah ditolak dan tetap tinggal di simulasi.
     * @return array{diterapkan:int,ditolak:array,dihapus:int}
     */
    public function terapkan(SimulasiJadwal $sim): array
    {
        if ($sim->status !== 'draft') {
            throw new RuntimeException('Hanya simulasi berstatus draft yang dapat diterapkan.');
        }

        return DB::transaction(function () use ($sim) {
            $o = $this->optimasi->opsiDari($sim);
            $isi = Jadwal::where('simulasi_id', $sim->id)->with(['kelas', 'penugasan'])->orderBy('hari')->orderBy('jam_mulai')->orderBy('id')->get();

            $dihapus = 0;
            if ($o['jadwal_ulang']) {
                $dihapus = Jadwal::resmi()
                    ->where('tahun_akademik_id', $sim->tahun_akademik_id)
                    ->whereIn('penugasan_id', $isi->pluck('penugasan_id'))
                    ->where('status', 'draft')->where('sumber', 'otomatis')->where('is_terkunci', false)
                    ->delete();
            }

            $diterapkan = 0;
            $ditolak = [];
            foreach ($isi as $j) {
                $label = ConflictDetectionService::deskripsi($j->loadMissing('mataKuliah'));

                $sudahAda = Jadwal::resmi()->where('penugasan_id', $j->penugasan_id)
                    ->whereNotIn('status', ConflictDetectionService::STATUS_DIABAIKAN)->exists();
                if ($sudahAda) {
                    $ditolak[] = "$label: penugasan ini sudah memiliki jadwal resmi.";
                    continue;
                }

                $cek = $this->deteksi->periksa([
                    'tahun_akademik_id' => $j->tahun_akademik_id,
                    'simulasi_id'       => null,
                    'mata_kuliah_id'    => $j->mata_kuliah_id,
                    'dosen_id'          => $j->dosen_id,
                    'ruangan_id'        => $j->ruangan_id,
                    'hari'              => $j->hari,
                    'jam_mulai'         => $j->jam_mulai,
                    'jam_selesai'       => $j->jam_selesai,
                    'kelas_ids'         => $j->kelas->pluck('id')->all(),
                ], $j->id);
                if ($cek['bentrok']) {
                    $ditolak[] = "$label: " . $cek['bentrok'][0]['pesan'];
                    continue;
                }

                $j->update(['simulasi_id' => null]);
                $diterapkan++;
            }

            $metrik = $sim->metrik ?? [];
            $metrik['diterapkan'] = ['jumlah' => $diterapkan, 'ditolak' => $ditolak, 'dihapus' => $dihapus, 'oleh' => auth()->id(), 'waktu' => now()->toDateTimeString()];
            $sim->update(['status' => 'dipilih', 'metrik' => $metrik]);

            ActivityLog::catat(
                'terapkan_simulasi', $sim,
                "Menerapkan simulasi \"{$sim->nama}\" ke jadwal resmi: $diterapkan jadwal" . ($ditolak ? ', ' . count($ditolak) . ' ditolak' : '') . ($dihapus ? ", $dihapus draft lama diganti" : '') . '.'
            );

            return ['diterapkan' => $diterapkan, 'ditolak' => $ditolak, 'dihapus' => $dihapus];
        });
    }

    public function arsipkan(SimulasiJadwal $sim): void
    {
        if ($sim->status !== 'draft') {
            throw new RuntimeException('Hanya simulasi berstatus draft yang dapat diarsipkan.');
        }
        $sim->update(['status' => 'diarsipkan']);
        ActivityLog::catat('ubah', $sim, "Mengarsipkan simulasi \"{$sim->nama}\".");
    }

    /** Hapus simulasi beserta sisa jadwalnya (jadwal yang sudah diterapkan ke jadwal resmi tidak ikut terhapus). */
    public function hapus(SimulasiJadwal $sim): void
    {
        $nama = $sim->nama;
        $sim->delete();   // jadwal.simulasi_id cascade
        ActivityLog::catat('hapus', null, "Menghapus simulasi \"$nama\".");
    }

    /**
     * Urutkan simulasi dari yang terbaik: lebih banyak penugasan terjadwal, lebih sedikit bentrok, lalu skor penalti terkecil.
     * @param Collection<int, SimulasiJadwal> $daftar
     * @return array<int, array{simulasi:SimulasiJadwal,validasi:array,peringkat:int}>
     */
    public function bandingkan(Collection $daftar): array
    {
        $baris = $daftar->map(fn (SimulasiJadwal $s) => ['simulasi' => $s, 'validasi' => $this->validasi($s)])->all();

        usort($baris, fn ($a, $b) => [
            count($a['validasi']['belum']), count($a['validasi']['bentrok']), $a['validasi']['kualitas']['skor'], $a['simulasi']->id,
        ] <=> [
            count($b['validasi']['belum']), count($b['validasi']['bentrok']), $b['validasi']['kualitas']['skor'], $b['simulasi']->id,
        ]);

        foreach ($baris as $i => &$b) {
            $b['peringkat'] = $i + 1;
        }

        return $baris;
    }
}
