<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Jadwal;
use App\Models\KetersediaanDosen;
use App\Models\KetersediaanRuangan;
use App\Models\KonfigurasiPenjadwalan;
use App\Models\Penugasan;
use App\Models\Ruangan;
use App\Models\TahunAkademik;
use App\Services\Penjadwalan\PenyelesaiJadwal;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Penjadwalan otomatis berbasis CSP (backtracking + MRV + forward checking).
 *
 *  - rancang()  : menghitung susunan jadwal TANPA menyimpan apa pun (pratinjau).
 *  - terapkan() : menjalankan hal yang sama lalu menyimpannya sebagai jadwal resmi berstatus draft
 *                 (sumber "otomatis"). Setiap jadwal diperiksa ulang oleh ConflictDetectionService sebelum disimpan.
 *
 * Jadwal yang sudah ada (manual, terkunci, disetujui, dipublikasikan) tidak pernah diubah dan diperlakukan sebagai
 * hunian tetap. Hanya bila opsi "jadwal_ulang" aktif, jadwal berstatus draft, bersumber otomatis, dan tidak terkunci
 * pada cakupan yang sama dihapus lalu disusun ulang.
 */
class AutoSchedulingService
{
    public function __construct(private ConflictDetectionService $deteksi)
    {
    }

    /** Opsi bawaan, dipakai juga oleh formulir. */
    public static function opsiBawaan(): array
    {
        return [
            'semester'            => [],
            'hari'                => [],
            'hindari_sabtu'       => true,
            'jadwal_ulang'        => false,
            'hanya_terverifikasi' => false,
            'maks_detik'          => 20,
            'maks_mundur'         => 3000,
            'seed'                => 0,
        ];
    }

    public function rancang(array $opsi): array
    {
        $o = $this->normalisasi($opsi);
        $ta = TahunAkademik::find($o['tahun_akademik_id']) ?? throw new InvalidArgumentException('Tahun akademik tidak ditemukan.');

        ['penugasan' => $penugasan, 'tetap' => $tetap, 'akanDihapus' => $akanDihapus, 'sudahAda' => $sudahAda] = $this->konteks($o);
        [$penyelesai, $ruangan, $perSks] = $this->siapkan($o, $tetap);

        // Variabel: penugasan yang belum punya jadwal
        $peringatan = [];
        $indeks = [];
        foreach ($penugasan as $p) {
            if (in_array($p->id, $sudahAda, true)) {
                continue;
            }
            $v = $this->variabel($p, $ruangan, $perSks, $peringatan);
            if (! $v) {
                continue;
            }
            $indeks[$penyelesai->tambahVariabel($v)] = $p;
        }

        $hasilCsp = $penyelesai->selesaikan();

        $dijadwalkan = [];
        $perHari = [];
        $ruanganPerId = $ruangan->keyBy('id');
        foreach ($hasilCsp['assign'] as $i => [$h, $s, $r]) {
            $p = $indeks[$i];
            $mulaiMenit = $s * PenyelesaiJadwal::UNIT;
            $selesaiMenit = $mulaiMenit + $p->sks_efektif * $perSks;
            $dijadwalkan[] = [
                'penugasan'   => $p,
                'hari'        => $h,
                'jam_mulai'   => ConflictDetectionService::format($mulaiMenit) . ':00',
                'jam_selesai' => ConflictDetectionService::format($selesaiMenit) . ':00',
                'ruangan'     => $ruanganPerId[$r],
            ];
            $perHari[$h] = ($perHari[$h] ?? 0) + 1;
        }
        usort($dijadwalkan, fn ($a, $b) => [$a['hari'], $a['jam_mulai'], $a['penugasan']->id] <=> [$b['hari'], $b['jam_mulai'], $b['penugasan']->id]);
        ksort($perHari);

        $gagal = [];
        foreach ($hasilCsp['gagal'] as $i => $alasan) {
            $gagal[] = ['penugasan' => $indeks[$i], 'alasan' => $alasan];
        }

        $total = count($indeks);

        return [
            'opsi'        => $o,
            'dijadwalkan' => $dijadwalkan,
            'gagal'       => $gagal,
            'peringatan'  => $peringatan,
            'dihapus'     => $akanDihapus->count(),
            'metrik'      => [
                'total'        => $total,
                'berhasil'     => count($dijadwalkan),
                'gagal'        => count($gagal),
                'persen'       => $total ? round(count($dijadwalkan) / $total * 100, 1) : 100.0,
                'per_hari'     => $perHari,
                'node'         => $hasilCsp['node'],
                'mundur'       => $hasilCsp['mundur'],
                'menyerah'     => $hasilCsp['menyerah'],
                'waktu_habis'  => $hasilCsp['waktu_habis'],
                'serakah'      => $hasilCsp['serakah'],
                'detik'        => $hasilCsp['detik'],
            ],
        ];
    }

    /** Jalankan dan simpan sebagai jadwal draft. Mengembalikan hasil rancang() ditambah 'tersimpan' dan 'ditolak'. */
    public function terapkan(array $opsi): array
    {
        $o = $this->normalisasi($opsi);

        return DB::transaction(function () use ($o) {
            $dihapus = 0;
            if ($o['jadwal_ulang']) {
                $dihapus = $this->hapusDraftOtomatis($o);
            }

            $hasil = $this->rancang($o);
            $hasil['dihapus'] = $dihapus;
            $hasil['tersimpan'] = 0;
            $hasil['ditolak'] = [];
            $aman = [];

            foreach ($hasil['dijadwalkan'] as $baris) {
                /** @var Penugasan $p */
                $p = $baris['penugasan'];
                $kandidat = [
                    'tahun_akademik_id' => $p->tahun_akademik_id,
                    'simulasi_id'       => null,
                    'mata_kuliah_id'    => $p->mata_kuliah_id,
                    'dosen_id'          => $p->dosen_id,
                    'ruangan_id'        => $baris['ruangan']->id,
                    'hari'              => $baris['hari'],
                    'jam_mulai'         => $baris['jam_mulai'],
                    'jam_selesai'       => $baris['jam_selesai'],
                    'kelas_ids'         => $p->kelas->pluck('id')->all(),
                ];

                // Pemeriksaan ulang independen terhadap data di database
                $cek = $this->deteksi->periksa($kandidat);
                if ($cek['bentrok']) {
                    $hasil['gagal'][] = ['penugasan' => $p, 'alasan' => 'Verifikasi akhir menolak: ' . $cek['bentrok'][0]['pesan']];
                    $hasil['ditolak'][] = $p->id;
                    continue;
                }
                foreach ($cek['peringatan'] as $w) {
                    if ($w['jenis'] !== 'dosen') {   // peringatan "tanpa dosen" sudah tercatat
                        $hasil['peringatan'][] = self::label($p) . ': ' . $w['pesan'];
                    }
                }

                $j = Jadwal::create([
                    'tahun_akademik_id' => $p->tahun_akademik_id,
                    'penugasan_id'      => $p->id,
                    'mata_kuliah_id'    => $p->mata_kuliah_id,
                    'dosen_id'          => $p->dosen_id,
                    'ruangan_id'        => $baris['ruangan']->id,
                    'hari'              => $baris['hari'],
                    'jam_mulai'         => $baris['jam_mulai'],
                    'jam_selesai'       => $baris['jam_selesai'],
                    'status'            => 'draft',
                    'sumber'            => 'otomatis',
                    'versi'             => 1,
                    'dibuat_oleh'       => auth()->id(),
                ]);
                $j->kelas()->sync($kandidat['kelas_ids']);
                $aman[] = $baris;
                $hasil['tersimpan']++;
            }

            $hasil['dijadwalkan'] = $aman;
            $hasil['metrik']['berhasil'] = count($aman);
            $hasil['metrik']['gagal'] = count($hasil['gagal']);
            $hasil['metrik']['persen'] = $hasil['metrik']['total'] ? round(count($aman) / $hasil['metrik']['total'] * 100, 1) : 100.0;

            ActivityLog::catat(
                'generate', null,
                "Penjadwalan otomatis: {$hasil['tersimpan']} jadwal dibuat, " . count($hasil['gagal']) . " penugasan belum terjadwal" . ($dihapus ? ", $dihapus draft lama diganti" : '') . '.',
                null,
                ['tersimpan' => $hasil['tersimpan'], 'gagal' => count($hasil['gagal']), 'dihapus' => $dihapus, 'detik' => $hasil['metrik']['detik']]
            );

            return $hasil;
        });
    }

    // ---------------------------------------------------------------- dipakai juga oleh Tahap 5

    /**
     * Cakupan penugasan dan jadwal tetap untuk satu set opsi.
     * @return array{penugasan:\Illuminate\Support\Collection,tetap:\Illuminate\Support\Collection,akanDihapus:\Illuminate\Support\Collection,sudahAda:int[]}
     */
    public function konteks(array $o): array
    {
        $penugasan = $this->ambilPenugasan($o);
        $semuaAktif = Jadwal::resmi()
            ->with(['mataKuliah', 'kelas'])
            ->where('tahun_akademik_id', $o['tahun_akademik_id'])
            ->whereNotIn('status', ConflictDetectionService::STATUS_DIABAIKAN)
            ->get();

        // Jadwal yang akan dihapus bila "jadwal ulang" aktif
        $idCakupan = $penugasan->pluck('id')->all();
        $akanDihapus = $o['jadwal_ulang']
            ? $semuaAktif->filter(fn (Jadwal $j) => $this->bisaDijadwalUlang($j) && in_array($j->penugasan_id, $idCakupan, true))
            : collect();
        $tetap = $semuaAktif->reject(fn (Jadwal $j) => $akanDihapus->contains('id', $j->id));

        return [
            'penugasan'   => $penugasan,
            'tetap'       => $tetap,
            'akanDihapus' => $akanDihapus,
            'sudahAda'    => $tetap->pluck('penugasan_id')->all(),
        ];
    }

    /**
     * Penyelesai baru yang sudah memuat konfigurasi dan jadwal tetap sebagai hunian.
     * @return array{0:PenyelesaiJadwal,1:\Illuminate\Support\Collection,2:int} penyelesai, ruangan aktif, menit per SKS
     */
    public function siapkan(array $o, $tetap): array
    {
        $perSks = (int) KonfigurasiPenjadwalan::nilai('menit_per_sks', 50);
        $ruangan = Ruangan::where('is_aktif', true)->orderBy('kode')->get();

        $penyelesai = new PenyelesaiJadwal([
            'hari'             => $o['hari'],
            'buka'             => $this->unit(self::menitKonfig('jam_mulai_operasional', '07:30'), false),
            'tutup'            => $this->unit(self::menitKonfig('jam_selesai_operasional', '18:00'), true),
            'ist_mulai'        => $this->unit(self::menitKonfig('istirahat_mulai', '12:30'), false),
            'ist_selesai'      => $this->unit(self::menitKonfig('istirahat_selesai', '13:00'), true),
            'jumat_mulai'      => $this->unit(self::menitKonfig('jumat_blokir_mulai', '11:30'), false),
            'jumat_selesai'    => $this->unit(self::menitKonfig('jumat_blokir_selesai', '13:00'), true),
            'langkah'          => max(1, (int) round($perSks / PenyelesaiJadwal::UNIT)),
            'hindari_sabtu'    => $o['hindari_sabtu'],
            'seed'             => $o['seed'],
            'maks_detik'       => $o['maks_detik'],
            'maks_mundur'      => $o['maks_mundur'],
            'dosen_tidak_bisa' => $this->ketersediaanDosen('tidak_bisa'),
            'dosen_preferensi' => $this->ketersediaanDosen('preferensi'),
            'ruang_tutup'      => $this->ruangTutup(),
        ]);

        foreach ($tetap as $j) {
            $penyelesai->tetapkan(
                $j->dosen_id, $j->ruangan_id, $j->kelas->pluck('id')->map(fn ($i) => (int) $i)->all(), $j->mataKuliah?->agama_khusus,
                (int) $j->hari, $this->unit(ConflictDetectionService::menit($j->jam_mulai), false), $this->unit(ConflictDetectionService::menit($j->jam_selesai), true),
                'f' . $j->id
            );
        }

        return [$penyelesai, $ruangan, $perSks];
    }

    /** Variabel CSP untuk satu penugasan; null bila durasinya nol. Catatan pelonggaran ditambahkan ke $peringatan. */
    public function variabel(Penugasan $p, $ruangan, int $perSks, array &$peringatan): ?array
    {
        $durasi = $p->sks_efektif * $perSks;
        if ($durasi <= 0) {
            return null;
        }
        [$daftarRuang, $catatan] = $this->pilihRuangan($ruangan, $p->mataKuliah->jenis_ruangan, (int) $p->kelas->sum('jumlah_mhs'));
        if ($catatan) {
            $peringatan[] = self::label($p) . ': ' . $catatan;
        }
        if (! $p->dosen_id) {
            $peringatan[] = self::label($p) . ': belum memiliki dosen pengampu, bentrok dosen tidak dapat dicegah.';
        }

        return [
            'id'     => $p->id,
            'durasi' => $this->unit($durasi, true),
            'dosen'  => $p->dosen_id ? (int) $p->dosen_id : null,
            'kelas'  => $p->kelas->pluck('id')->map(fn ($x) => (int) $x)->all(),
            'agama'  => $p->mataKuliah->agama_khusus,
            'ruang'  => $daftarRuang,
            'bobot'  => $p->kelas->count() * 10 + $p->sks_efektif,
        ];
    }

    public function unitKe(int $menit, bool $naik): int
    {
        return $this->unit($menit, $naik);
    }

    public function normalisasiOpsi(array $opsi): array
    {
        return $this->normalisasi($opsi);
    }

    public function bisaDijadwalUlang(Jadwal $j): bool
    {
        return $j->status === 'draft' && $j->sumber === 'otomatis' && ! $j->is_terkunci;
    }

    // ---------------------------------------------------------------- bagian dalam

    private function normalisasi(array $opsi): array
    {
        $o = $opsi + self::opsiBawaan();

        $ta = ! empty($o['tahun_akademik_id']) ? (int) $o['tahun_akademik_id'] : TahunAkademik::aktif()?->id;
        if (! $ta) {
            throw new InvalidArgumentException('Belum ada tahun akademik aktif.');
        }

        $hariAktif = json_decode((string) KonfigurasiPenjadwalan::nilai('hari_aktif', '[1,2,3,4,5,6]'), true) ?: [1, 2, 3, 4, 5, 6];
        $hari = array_values(array_intersect(array_map('intval', (array) $o['hari']) ?: $hariAktif, $hariAktif));
        sort($hari);

        return [
            'tahun_akademik_id'   => $ta,
            'semester'            => array_values(array_unique(array_map('intval', (array) $o['semester']))),
            'hari'                => $hari,
            'hindari_sabtu'       => filter_var($o['hindari_sabtu'], FILTER_VALIDATE_BOOLEAN),
            'jadwal_ulang'        => filter_var($o['jadwal_ulang'], FILTER_VALIDATE_BOOLEAN),
            'hanya_terverifikasi' => filter_var($o['hanya_terverifikasi'], FILTER_VALIDATE_BOOLEAN),
            'maks_detik'          => max(1, min(120, (int) $o['maks_detik'])),
            'maks_mundur'         => max(0, min(50000, (int) $o['maks_mundur'])),
            'seed'                => (int) $o['seed'],
        ];
    }

    public function ambilPenugasan(array $o)
    {
        return Penugasan::with(['mataKuliah', 'dosen', 'kelas.semester'])
            ->where('tahun_akademik_id', $o['tahun_akademik_id'])
            ->when($o['hanya_terverifikasi'], fn ($q) => $q->where('status_verifikasi', 'terverifikasi'))
            ->orderBy('id')
            ->get()
            ->filter(fn (Penugasan $p) => $p->kelas->isNotEmpty()
                && (! $o['semester'] || $p->kelas->contains(fn ($k) => in_array((int) $k->semester?->angka, $o['semester'], true))))
            ->values();
    }

    private function hapusDraftOtomatis(array $o): int
    {
        $ids = $this->ambilPenugasan($o)->pluck('id');

        return Jadwal::resmi()
            ->where('tahun_akademik_id', $o['tahun_akademik_id'])
            ->whereIn('penugasan_id', $ids)
            ->where('status', 'draft')->where('sumber', 'otomatis')->where('is_terkunci', false)
            ->delete();
    }

    /**
     * Ruangan kandidat untuk sebuah penugasan, dengan urutan paling pas (kapasitas terkecil yang cukup) lebih dulu.
     * Tingkat 1: jenis cocok dan kapasitas cukup. Tingkat 2: jenis cocok. Tingkat 3: ruangan aktif mana pun.
     * Pelonggaran dicatat sebagai peringatan.
     * @return array{0:int[],1:?string}
     */
    private function pilihRuangan($ruangan, string $jenis, int $jumlah): array
    {
        $urut = fn ($daftar) => $daftar->sortBy([['kapasitas', 'asc'], ['kode', 'asc']])->pluck('id')->map(fn ($i) => (int) $i)->values()->all();

        $cocok = $ruangan->where('jenis', $jenis);
        $cukup = $cocok->filter(fn ($r) => ! $r->kapasitas || $r->kapasitas >= $jumlah);
        if ($cukup->isNotEmpty()) {
            return [$urut($cukup), null];
        }
        if ($cocok->isNotEmpty()) {
            return [$urut($cocok), "tidak ada ruangan sejenis dengan kapasitas cukup untuk perkiraan $jumlah mahasiswa; kapasitas dilonggarkan."];
        }
        if ($ruangan->isNotEmpty()) {
            return [$urut($ruangan), 'tidak ada ruangan aktif berjenis ' . ($jenis === 'lab' ? 'laboratorium' : 'kelas') . '; jenis ruangan dilonggarkan.'];
        }

        return [[], null];
    }

    /** @return array<int,array<int,array<int,array{0:int,1:int}>>> [dosen][hari] => [[mulaiUnit, selesaiUnit]] */
    private function ketersediaanDosen(string $tipe): array
    {
        $out = [];
        foreach (KetersediaanDosen::where('tipe', $tipe)->get() as $k) {
            $out[(int) $k->dosen_id][(int) $k->hari][] = [
                $this->unit(ConflictDetectionService::menit($k->jam_mulai), false),
                $this->unit(ConflictDetectionService::menit($k->jam_selesai), true),
            ];
        }

        return $out;
    }

    private function ruangTutup(): array
    {
        $out = [];
        foreach (KetersediaanRuangan::all() as $k) {
            $out[(int) $k->ruangan_id][(int) $k->hari][] = [
                $this->unit(ConflictDetectionService::menit($k->jam_mulai), false),
                $this->unit(ConflictDetectionService::menit($k->jam_selesai), true),
            ];
        }

        return $out;
    }

    /** Menit ke unit 10 menit; $naik = true membulatkan ke atas (untuk waktu selesai). */
    private function unit(int $menit, bool $naik): int
    {
        return $naik ? (int) ceil($menit / PenyelesaiJadwal::UNIT) : intdiv($menit, PenyelesaiJadwal::UNIT);
    }

    private static function menitKonfig(string $kunci, string $bawaan): int
    {
        return ConflictDetectionService::menit((string) KonfigurasiPenjadwalan::nilai($kunci, $bawaan));
    }

    public static function label(Penugasan $p): string
    {
        return JadwalManualService::labelPenugasan($p);
    }
}
