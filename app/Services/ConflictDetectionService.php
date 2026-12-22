<?php

namespace App\Services;

use App\Models\Jadwal;
use App\Models\KetersediaanDosen;
use App\Models\KetersediaanRuangan;
use App\Models\KonfigurasiPenjadwalan;
use App\Models\Kelas;
use App\Models\MataKuliah;
use App\Models\Ruangan;

/**
 * Deteksi bentrok jadwal. Dipakai penjadwalan manual (Tahap 3), otomatis (Tahap 4) dan simulasi (Tahap 5).
 *
 * Hasil dibagi dua:
 *  - 'bentrok'    : memblokir penyimpanan (dosen/ruangan/kelas ganda, dosen/ruangan tidak tersedia, ruangan nonaktif, hari tidak aktif).
 *  - 'peringatan' : boleh dilanjutkan setelah dikonfirmasi (istirahat, jam operasional, jeda Jumat, jenis ruangan, kapasitas, tanpa dosen).
 *
 * Jadwal berstatus revised/archived dianggap versi lama dan tidak ikut dihitung.
 * Jam yang saling bersambung (selesai 10.00, mulai 10.00) BUKAN bentrok.
 */
class ConflictDetectionService
{
    public const STATUS_DIABAIKAN = ['revised', 'archived'];

    /**
     * @param array{tahun_akademik_id:int,simulasi_id?:?int,mata_kuliah_id:int,dosen_id?:?int,ruangan_id?:?int,hari:int,jam_mulai:string,jam_selesai:string,kelas_ids?:array} $k
     * @return array{bentrok: array<int,array>, peringatan: array<int,array>}
     */
    public function periksa(array $k, ?int $kecualiJadwalId = null): array
    {
        $hasil = ['bentrok' => [], 'peringatan' => []];
        $tambah = function (string $tingkat, string $jenis, string $pesan, ?int $jadwalId = null) use (&$hasil) {
            $hasil[$tingkat][] = ['jenis' => $jenis, 'pesan' => $pesan, 'jadwal_id' => $jadwalId];
        };

        $mulai    = self::normal($k['jam_mulai']);
        $selesai  = self::normal($k['jam_selesai']);
        $mMulai   = self::menit($mulai);
        $mSelesai = self::menit($selesai);
        $hari     = (int) $k['hari'];
        $dosenId  = isset($k['dosen_id']) ? (int) $k['dosen_id'] : null;
        $ruangId  = isset($k['ruangan_id']) ? (int) $k['ruangan_id'] : null;
        $kelasIds = array_values(array_unique(array_map('intval', $k['kelas_ids'] ?? [])));
        $mk       = MataKuliah::find($k['mata_kuliah_id']);
        $ruangan  = $ruangId ? Ruangan::find($ruangId) : null;
        $namaHari = Jadwal::HARI[$hari] ?? "hari $hari";

        // ---- Aturan dasar ----
        $hariAktif = json_decode((string) KonfigurasiPenjadwalan::nilai('hari_aktif', '[1,2,3,4,5,6]'), true) ?: [1, 2, 3, 4, 5, 6];
        if (! in_array($hari, $hariAktif, true)) {
            $tambah('bentrok', 'hari', "$namaHari bukan hari kuliah aktif.");
        }
        if ($mSelesai <= $mMulai) {
            $tambah('bentrok', 'jam', 'Jam selesai harus lebih besar dari jam mulai.');
        }

        // ---- Bentrok dengan jadwal lain ----
        $beririsan = Jadwal::query()
            ->with(['mataKuliah', 'dosen', 'ruangan', 'kelas'])
            ->where('tahun_akademik_id', $k['tahun_akademik_id'])
            ->when($k['simulasi_id'] ?? null, fn ($q, $v) => $q->where('simulasi_id', $v), fn ($q) => $q->whereNull('simulasi_id'))
            ->where('hari', $hari)
            ->whereNotIn('status', self::STATUS_DIABAIKAN)
            ->when($kecualiJadwalId, fn ($q, $v) => $q->where('id', '!=', $v))
            ->where('jam_mulai', '<', $selesai)
            ->where('jam_selesai', '>', $mulai)
            ->get();

        foreach ($beririsan as $j) {
            $ket = self::deskripsi($j);

            if ($dosenId && (int) $j->dosen_id === $dosenId) {
                $tambah('bentrok', 'dosen', "Dosen {$j->dosen?->nama_lengkap} sudah mengajar pada waktu yang sama: $ket.", $j->id);
            }
            if ($ruangId && (int) $j->ruangan_id === $ruangId) {
                $tambah('bentrok', 'ruangan', "Ruangan {$j->ruangan?->kode} sudah dipakai pada waktu yang sama: $ket.", $j->id);
            }

            $irisan = array_values(array_intersect($kelasIds, $j->kelas->pluck('id')->map(fn ($i) => (int) $i)->all()));
            if ($irisan && ! self::agamaSalingLepas($mk, $j->mataKuliah)) {
                $kode = Kelas::whereIn('id', $irisan)->orderBy('kode')->pluck('kode')->implode(', ');
                $tambah('bentrok', 'kelas', "Kelas $kode sudah punya kuliah pada waktu yang sama: $ket.", $j->id);
            }
        }

        // ---- Ketersediaan ----
        if ($dosenId) {
            $tidakBisa = KetersediaanDosen::where('dosen_id', $dosenId)->where('hari', $hari)->where('tipe', 'tidak_bisa')
                ->where('jam_mulai', '<', $selesai)->where('jam_selesai', '>', $mulai)->first();
            if ($tidakBisa) {
                $tambah('bentrok', 'ketersediaan_dosen', 'Dosen tidak bisa pada waktu ini' . ($tidakBisa->keterangan ? " ({$tidakBisa->keterangan})" : '') . '.');
            }
        } else {
            $tambah('peringatan', 'dosen', 'Penugasan ini belum memiliki dosen pengampu, sehingga bentrok dosen tidak dapat diperiksa.');
        }

        if ($ruangan) {
            if (! $ruangan->is_aktif) {
                $tambah('bentrok', 'ruangan_nonaktif', "Ruangan {$ruangan->kode} berstatus nonaktif.");
            }
            $tertutup = KetersediaanRuangan::where('ruangan_id', $ruangan->id)->where('hari', $hari)
                ->where('jam_mulai', '<', $selesai)->where('jam_selesai', '>', $mulai)->first();
            if ($tertutup) {
                $tambah('bentrok', 'ketersediaan_ruangan', "Ruangan {$ruangan->kode} tidak tersedia pada waktu ini" . ($tertutup->keterangan ? " ({$tertutup->keterangan})" : '') . '.');
            }

            if ($mk && $mk->jenis_ruangan !== $ruangan->jenis) {
                $butuh = $mk->jenis_ruangan === 'lab' ? 'laboratorium' : 'ruang kelas';
                $tambah('peringatan', 'jenis_ruangan', "{$mk->nama} membutuhkan $butuh, sedangkan {$ruangan->kode} adalah " . ($ruangan->jenis === 'lab' ? 'laboratorium' : 'ruang kelas') . '.');
            }

            $jumlah = (int) Kelas::whereIn('id', $kelasIds)->sum('jumlah_mhs');
            if ($ruangan->kapasitas && $jumlah > $ruangan->kapasitas) {
                $tambah('peringatan', 'kapasitas', "Perkiraan $jumlah mahasiswa melebihi kapasitas {$ruangan->kode} ({$ruangan->kapasitas}).");
            }
        }

        // ---- Aturan jam (peringatan) ----
        $buka  = self::menit((string) KonfigurasiPenjadwalan::nilai('jam_mulai_operasional', '07:30'));
        $tutup = self::menit((string) KonfigurasiPenjadwalan::nilai('jam_selesai_operasional', '18:00'));
        if ($mMulai < $buka || $mSelesai > $tutup) {
            $tambah('peringatan', 'jam_operasional', 'Di luar jam operasional (' . self::format($buka) . '-' . self::format($tutup) . ').');
        }

        $jumatMulai   = self::menit((string) KonfigurasiPenjadwalan::nilai('jumat_blokir_mulai', '11:30'));
        $jumatSelesai = self::menit((string) KonfigurasiPenjadwalan::nilai('jumat_blokir_selesai', '13:00'));
        $istMulai     = self::menit((string) KonfigurasiPenjadwalan::nilai('istirahat_mulai', '12:30'));
        $istSelesai   = self::menit((string) KonfigurasiPenjadwalan::nilai('istirahat_selesai', '13:00'));

        if ($hari === 5 && $mMulai < $jumatSelesai && $mSelesai > $jumatMulai) {
            $tambah('peringatan', 'jumat', 'Bersinggungan dengan jeda Jumat (' . self::format($jumatMulai) . '-' . self::format($jumatSelesai) . ').');
        } elseif ($mMulai < $istSelesai && $mSelesai > $istMulai) {
            $tambah('peringatan', 'istirahat', 'Bersinggungan dengan jam istirahat (' . self::format($istMulai) . '-' . self::format($istSelesai) . ').');
        }

        return $hasil;
    }

    /**
     * Pindai seluruh jadwal pada satu periode dan kembalikan semua pasangan yang bentrok.
     * @return array<int, array{jenis:string,pesan:string,a:Jadwal,b:Jadwal}>
     */
    public function pindaiSemua(int $tahunAkademikId, ?int $simulasiId = null): array
    {
        $semua = Jadwal::query()
            ->with(['mataKuliah', 'dosen', 'ruangan', 'kelas'])
            ->where('tahun_akademik_id', $tahunAkademikId)
            ->when($simulasiId, fn ($q, $v) => $q->where('simulasi_id', $v), fn ($q) => $q->whereNull('simulasi_id'))
            ->whereNotIn('status', self::STATUS_DIABAIKAN)
            ->get();

        return $this->pindaiKoleksi($semua);
    }

    /**
     * Pindai kumpulan jadwal apa pun (mis. jadwal resmi digabung isi simulasi). Relasi mataKuliah, dosen,
     * ruangan, dan kelas sebaiknya sudah dimuat.
     * @param \Illuminate\Support\Collection<int, Jadwal> $kumpulan
     * @return array<int, array{jenis:string,pesan:string,a:Jadwal,b:Jadwal}>
     */
    public function pindaiKoleksi($kumpulan): array
    {
        $perHari = $kumpulan->sortBy('jam_mulai')->groupBy('hari');

        $hasil = [];
        foreach ($perHari as $daftar) {
            $daftar = $daftar->values();
            foreach ($daftar as $i => $a) {
                for ($j = $i + 1; $j < $daftar->count(); $j++) {
                    $b = $daftar[$j];
                    if ($b->jam_mulai >= $a->jam_selesai) {
                        break;   // terurut menurut jam mulai: sisanya tidak mungkin beririsan dengan $a
                    }
                    foreach ($this->bentrokAntara($a, $b) as [$jenis, $pesan]) {
                        $hasil[] = ['jenis' => $jenis, 'pesan' => $pesan, 'a' => $a, 'b' => $b];
                    }
                }
            }
        }

        return $hasil;
    }

    /** @return array<int, array{0:string,1:string}> */
    private function bentrokAntara(Jadwal $a, Jadwal $b): array
    {
        $out = [];
        $hari = Jadwal::HARI[$a->hari] ?? $a->hari;

        if ($a->dosen_id && $a->dosen_id === $b->dosen_id) {
            $out[] = ['dosen', "Dosen {$a->dosen?->nama_lengkap} mengajar {$a->mataKuliah?->nama} dan {$b->mataKuliah?->nama} bersamaan ($hari)."];
        }
        if ($a->ruangan_id && $a->ruangan_id === $b->ruangan_id) {
            $out[] = ['ruangan', "Ruangan {$a->ruangan?->kode} dipakai {$a->mataKuliah?->nama} dan {$b->mataKuliah?->nama} bersamaan ($hari)."];
        }
        $irisan = array_intersect($a->kelas->pluck('id')->all(), $b->kelas->pluck('id')->all());
        if ($irisan && ! self::agamaSalingLepas($a->mataKuliah, $b->mataKuliah)) {
            $kode = Kelas::whereIn('id', $irisan)->orderBy('kode')->pluck('kode')->implode(', ');
            $out[] = ['kelas', "Kelas $kode punya {$a->mataKuliah?->nama} dan {$b->mataKuliah?->nama} bersamaan ($hari)."];
        }

        return $out;
    }

    /** Dua mata kuliah agama berbeda tidak pernah diikuti mahasiswa yang sama, jadi tidak dihitung bentrok. */
    public static function agamaSalingLepas(?MataKuliah $a, ?MataKuliah $b): bool
    {
        return $a && $b && $a->agama_khusus && $b->agama_khusus && $a->agama_khusus !== $b->agama_khusus;
    }

    public static function deskripsi(Jadwal $j): string
    {
        $kelas = $j->kelas->pluck('kode')->implode(', ');

        return ($j->mataKuliah?->nama ?? 'Mata kuliah') . ' ' . (Jadwal::HARI[$j->hari] ?? '') . ' '
            . substr($j->jam_mulai, 0, 5) . '-' . substr($j->jam_selesai, 0, 5)
            . ($kelas ? " (kelas $kelas)" : '');
    }

    // ---- Utilitas waktu ----

    /** "7:30" / "07:30:00" menjadi menit sejak 00:00. */
    public static function menit(string $jam): int
    {
        $bagian = explode(':', $jam);

        return ((int) $bagian[0]) * 60 + (int) ($bagian[1] ?? 0);
    }

    /** Selalu "HH:MM:00" agar perbandingan teks pada kolom TIME konsisten. */
    public static function normal(string $jam): string
    {
        return self::format(self::menit($jam)) . ':00';
    }

    public static function format(int $menit): string
    {
        $menit = max(0, min($menit, 24 * 60 - 1));

        return sprintf('%02d:%02d', intdiv($menit, 60), $menit % 60);
    }

    public static function tambahMenit(string $jam, int $menit): string
    {
        return self::format(self::menit($jam) + $menit) . ':00';
    }
}
