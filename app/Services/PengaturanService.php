<?php

namespace App\Services;

use App\Models\KonfigurasiPenjadwalan;

/**
 * Pengaturan yang dapat diubah admin. Disimpan pada tabel konfigurasi_penjadwalan (kunci/nilai),
 * tabel yang sama dengan yang sudah dibaca oleh ConflictDetectionService dan AutoSchedulingService,
 * sehingga perubahan langsung berlaku tanpa mengubah kode penjadwalan.
 */
class PengaturanService
{
    /** Kelompok => kunci => [label, tipe, bawaan, bantuan]. Tipe: teks | jam | angka | warna. */
    public const DEFINISI = [
        'institusi' => [
            'nama_universitas' => ['Nama universitas', 'teks', 'Universitas Cokroaminoto Palopo', 'Tercetak pada kepala PDF jadwal.'],
            'nama_fakultas'    => ['Nama fakultas', 'teks', 'Fakultas Teknik Komputer', null],
            'nama_prodi'       => ['Nama program studi', 'teks', 'Informatika', null],
            'kota'             => ['Kota penandatanganan', 'teks', 'Palopo', 'Muncul pada blok tanda tangan, mis. "Palopo, 7 Desember 2026".'],
            'alamat_institusi' => ['Alamat (opsional)', 'teks', '', 'Dicetak di bawah kepala PDF jadwal.'],
            'kontak_institusi' => ['Telepon/email/situs (opsional)', 'teks', '', 'Dicetak di bawah alamat pada kepala PDF jadwal.'],
            'jabatan_dekan'    => ['Jabatan penandatangan 1', 'teks', 'Dekan Fakultas Teknik Komputer', null],
            'jabatan_kaprodi'  => ['Jabatan penandatangan 2', 'teks', 'Ketua Prodi Informatika', null],
            'pejabat_dekan_nama'   => ['Nama dekan', 'teks', '', 'Boleh dikosongkan; PDF memuat garis titik-titik untuk diisi manual.'],
            'pejabat_dekan_nidn'   => ['NIDN dekan', 'teks', '', null],
            'pejabat_kaprodi_nama' => ['Nama ketua prodi', 'teks', '', null],
            'pejabat_kaprodi_nidn' => ['NIDN ketua prodi', 'teks', '', null],
        ],
        'tampilan' => [
            'warna_utama'           => ['Warna utama', 'warna', '#0B2A5B', 'Sidebar, tombol, dan judul di seluruh halaman. Harus cukup gelap agar teks putih terbaca.'],
            'warna_aksen'           => ['Warna aksen', 'warna', '#C9A227', 'Garis, penanda menu aktif, dan tombol emas. Harus kontras terhadap warna utama.'],
            'nama_aplikasi'         => ['Nama sistem (judul panjang)', 'teks', 'Sistem Informasi Penjadwalan Mata Kuliah', 'Muncul sebagai judul besar di halaman masuk.'],
            'nama_singkat_aplikasi' => ['Nama singkat sistem', 'teks', 'SI Penjadwalan Kuliah', 'Muncul di sidebar dan judul tab browser.'],
            'singkatan_institusi'   => ['Singkatan institusi', 'teks', 'UNCP', 'Muncul di sidebar, judul tab, dan sebagai pengganti logo bila belum ada logo.'],
            'warna_login'           => ['Warna panel halaman masuk', 'warna', '', 'Kosong = mengikuti warna utama. Warna terang otomatis memakai teks gelap.'],
            'overlay_login'         => ['Kekuatan warna di atas gambar latar (%)', 'angka', '45', 'Hanya bila ada gambar latar: 0 = gambar polos, 90 = hampir tertutup warna. Naikkan agar tulisan tetap terbaca.'],
        ],
        'jadwal' => [
            'jam_mulai_operasional'   => ['Jam kuliah paling awal', 'jam', '07:30', null],
            'jam_selesai_operasional' => ['Jam kuliah paling akhir', 'jam', '18:00', null],
            'istirahat_mulai'         => ['Istirahat mulai', 'jam', '12:30', 'Tidak ada kuliah pada jeda ini.'],
            'istirahat_selesai'       => ['Istirahat selesai', 'jam', '13:00', null],
            'jumat_blokir_mulai'      => ['Jeda Jumat mulai', 'jam', '11:30', 'Peringatan (bukan larangan mutlak) bila kuliah bersinggungan.'],
            'jumat_blokir_selesai'    => ['Jeda Jumat selesai', 'jam', '13:00', null],
            'menit_per_sks'           => ['Menit per SKS', 'angka', '50', '3 SKS = 150 menit. Dipakai untuk memeriksa durasi jadwal.'],
        ],
        'sks' => [
            'sks_wajib_tetap_prodi'      => ['SKS wajib Dosen Tetap Prodi', 'angka', '12', 'Dipakai bila dosen tidak punya jabatan struktural dan tidak punya SKS wajib khusus.'],
            'sks_wajib_tetap_luar_prodi' => ['SKS wajib Dosen Tetap di Luar Prodi', 'angka', '12', null],
            'sks_wajib_luar_biasa'       => ['SKS wajib Dosen Luar Biasa', 'angka', '12', 'Isi 0 bila dosen luar biasa tidak dikenai kewajiban SKS.'],
            'sks_wajib_standar'          => ['SKS wajib bila kategori belum diisi', 'angka', '12', 'Untuk dosen yang kategorinya masih "Belum diisi".'],
        ],
        'retensi' => [
            'retensi_log_hari'        => ['Simpan riwayat aktivitas (hari)', 'angka', '365', 'Lebih lama dari ini dihapus oleh perintah pembersihan.'],
            'retensi_notifikasi_hari' => ['Simpan notifikasi yang sudah dibaca (hari)', 'angka', '90', 'Notifikasi yang belum dibaca tidak pernah dihapus.'],
            'retensi_impor_jam'       => ['Simpan berkas impor yang belum dikonfirmasi (jam)', 'angka', '24', null],
        ],
    ];

    /** Tema siap pakai: slug => [nama, warna utama, warna aksen]. Semuanya lolos aturan kontras (diuji). */
    public const TEMA = [
        'navy-emas'   => ['Navy dan Emas (bawaan)', '#0B2A5B', '#C9A227'],
        'hijau-emas'  => ['Hijau Hutan dan Emas', '#14532D', '#D4A72C'],
        'marun-emas'  => ['Marun dan Emas', '#7A1F2B', '#D9B44A'],
        'biru-oranye' => ['Biru Tua dan Oranye', '#1E3A8A', '#F59E0B'],
        'teal-kuning' => ['Teal dan Kuning', '#0F4C5C', '#E9C46A'],
        'arang-cyan'  => ['Arang dan Cyan', '#1F2937', '#22D3EE'],
    ];

    public const KONTRAS_UTAMA_PUTIH = 4.5;     // teks putih di atas warna utama (sidebar, tombol)
    public const KONTRAS_AKSEN_UTAMA = 3.0;     // aksen sebagai teks/garis di atas warna utama, dan sebaliknya

    public const HARI = [1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu'];

    /** Padanan lama pada config/jadwal_cetak.php dan benih awal, dipakai bila tabel belum berisi kunci. */
    private const CADANGAN = [
        'nama_universitas' => 'universitas', 'nama_fakultas' => 'fakultas', 'nama_prodi' => 'prodi',
        'kota' => 'kota', 'jabatan_dekan' => 'jabatan_dekan', 'jabatan_kaprodi' => 'jabatan_kaprodi',
    ];

    /**
     * Cache per permintaan, disimpan pada container aplikasi (bukan properti static) agar setiap permintaan
     * dan setiap tes memulai dari keadaan bersih.
     */
    private static function wadah(): \ArrayObject
    {
        if (! app()->bound('pengaturan.wadah')) {
            app()->instance('pengaturan.wadah', new \ArrayObject(['peta' => null, 'cache' => []]));
        }

        return app('pengaturan.wadah');
    }

    public static function lupakan(): void
    {
        if (app()->bound('pengaturan.wadah')) {
            app()->forgetInstance('pengaturan.wadah');
        }
    }

    /** Seluruh isi tabel konfigurasi (kunci => nilai), dimuat sekali per permintaan: satu query untuk seluruh halaman. */
    private static function mentah(string $kunci): ?string
    {
        $w = self::wadah();
        if ($w['peta'] === null) {
            $w['peta'] = KonfigurasiPenjadwalan::query()->pluck('nilai', 'kunci')->all();
        }

        return $w['peta'][$kunci] ?? null;
    }

    /** Nilai satu kunci: isi tabel, atau (bila kosong/tidak ada) cadangan config, atau nilai bawaan. */
    public static function nilai(string $kunci): string
    {
        $w = self::wadah();
        $simpan = $w['cache'];
        if (array_key_exists($kunci, $simpan)) {
            return $simpan[$kunci];
        }

        $isi = self::mentah($kunci);
        if (($isi === null || $isi === '') && ! str_starts_with($kunci, 'pejabat_')) {
            $isi = isset(self::CADANGAN[$kunci]) ? config('jadwal_cetak.' . self::CADANGAN[$kunci]) : null;
        }
        if ($isi === null && str_starts_with($kunci, 'pejabat_')) {
            $isi = self::mentah(substr($kunci, strlen('pejabat_')));   // benih awal: dekan_nama, kaprodi_nidn, dst.
        }

        $hasil = (string) ($isi ?? self::bawaan($kunci));
        $simpan[$kunci] = $hasil;
        $w['cache'] = $simpan;

        return $hasil;
    }

    /** Teks kepala dokumen: universitas, fakultas, prodi, kota, jabatan_dekan, jabatan_kaprodi. */
    public static function institusi(string $bagian): string
    {
        return match ($bagian) {
            'universitas' => self::nilai('nama_universitas'),
            'fakultas'    => self::nilai('nama_fakultas'),
            'prodi'       => self::nilai('nama_prodi'),
            default       => self::nilai($bagian),
        };
    }

    public static function bawaan(string $kunci): string
    {
        foreach (self::DEFINISI as $kelompok) {
            if (isset($kelompok[$kunci])) {
                return $kelompok[$kunci][2];
            }
        }

        return $kunci === 'hari_aktif' ? '[1,2,3,4,5,6]' : '';
    }

    /** @return int[] hari aktif (1=Senin..6=Sabtu), terurut. */
    public static function hariAktif(): array
    {
        $hari = json_decode((string) (self::mentah('hari_aktif') ?? '[1,2,3,4,5,6]'), true);

        return is_array($hari) && $hari ? array_values(array_map('intval', $hari)) : [1, 2, 3, 4, 5, 6];
    }

    /** Seluruh nilai untuk formulir: kunci => nilai saat ini. */
    public function semua(): array
    {
        self::lupakan();
        $hasil = [];
        foreach (self::DEFINISI as $kelompok) {
            foreach (array_keys($kelompok) as $kunci) {
                $hasil[$kunci] = self::nilai($kunci);
            }
        }
        $hasil['hari_aktif'] = self::hariAktif();

        return $hasil;
    }

    /**
     * Simpan nilai (sudah tervalidasi). Hanya kunci yang berubah ditulis.
     *
     * @return string[] kunci yang berubah
     */
    public function simpan(array $data): array
    {
        $lama = $this->semua();
        $berubah = [];

        foreach (self::DEFINISI as $kelompok) {
            foreach (array_keys($kelompok) as $kunci) {
                if (! array_key_exists($kunci, $data)) {
                    continue;
                }
                $baru = trim((string) ($data[$kunci] ?? ''));
                if ($baru !== $lama[$kunci]) {
                    KonfigurasiPenjadwalan::updateOrCreate(['kunci' => $kunci], ['nilai' => $baru]);
                    $berubah[] = $kunci;
                }
            }
        }

        if (isset($data['hari_aktif'])) {
            $hari = array_values(array_unique(array_map('intval', $data['hari_aktif'])));
            sort($hari);
            if ($hari !== $lama['hari_aktif']) {
                KonfigurasiPenjadwalan::updateOrCreate(['kunci' => 'hari_aktif'], ['nilai' => json_encode($hari)]);
                $berubah[] = 'hari_aktif';
            }
        }

        self::lupakan();

        return $berubah;
    }

    /** Warna hex valid (#RRGGBB)? Dipakai juga untuk menjaga agar nilai aman dimasukkan ke atribut style. */
    public static function warnaValid(string $hex): bool
    {
        return (bool) preg_match('/^#[0-9A-Fa-f]{6}$/', $hex);
    }

    /** Luminansi relatif WCAG (0 gelap sampai 1 terang). Hanya untuk #RRGGBB yang valid. */
    public static function luminansi(string $hex): float
    {
        $kanal = function (string $dua): float {
            $c = hexdec($dua) / 255;

            return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        };

        return 0.2126 * $kanal(substr($hex, 1, 2)) + 0.7152 * $kanal(substr($hex, 3, 2)) + 0.0722 * $kanal(substr($hex, 5, 2));
    }

    /** Rasio kontras WCAG antara dua warna, 1.0 sampai 21.0. */
    public static function kontras(string $a, string $b): float
    {
        [$x, $y] = [self::luminansi($a), self::luminansi($b)];

        return (max($x, $y) + 0.05) / (min($x, $y) + 0.05);
    }

    /** Warna utama tersimpan; bila rusak atau terlalu terang, kembali ke bawaan. */
    public static function warnaUtama(): string
    {
        $w = strtoupper(self::nilai('warna_utama'));

        return self::warnaValid($w) && self::kontras($w, '#FFFFFF') >= self::KONTRAS_UTAMA_PUTIH ? $w : self::bawaan('warna_utama');
    }

    public static function warnaAksen(): string
    {
        $w = strtoupper(self::nilai('warna_aksen'));

        return self::warnaValid($w) && self::kontras($w, self::warnaUtama()) >= self::KONTRAS_AKSEN_UTAMA ? $w : self::bawaan('warna_aksen');
    }

    /** Warna utama yang dicerahkan sedikit, untuk keadaan hover. */
    public static function warnaHover(string $hex): string
    {
        $campur = fn (string $dua) => str_pad(dechex((int) round(hexdec($dua) + (255 - hexdec($dua)) * 0.14)), 2, '0', STR_PAD_LEFT);

        return strtoupper('#' . $campur(substr($hex, 1, 2)) . $campur(substr($hex, 3, 2)) . $campur(substr($hex, 5, 2)));
    }

    /** CSS variabel tema untuk blok <style>. Seluruh nilai berasal dari fungsi di atas yang sudah memvalidasi #RRGGBB. */
    public static function temaCss(): string
    {
        $utama = self::warnaUtama();

        return ':root{--tema-utama:' . $utama . ';--tema-utama-hover:' . self::warnaHover($utama) . ';--tema-aksen:' . self::warnaAksen() . ';}';
    }

    /** Warna panel masuk yang pasti aman dipakai pada atribut style: kosong atau rusak = mengikuti warna utama. */
    public static function warnaLogin(): string
    {
        $w = strtoupper(self::nilai('warna_login'));

        return self::warnaValid($w) ? $w : self::warnaUtama();      // kosong = mengikuti warna utama
    }

    /** Kekuatan lapisan warna di atas gambar latar, 0.00 sampai 0.90. */
    public static function overlayLogin(): string
    {
        return number_format(min(90, max(0, (int) self::nilai('overlay_login'))) / 100, 2, '.', '');
    }

    /** true bila warna cukup terang sehingga teks di atasnya sebaiknya gelap. */
    public static function warnaTerang(string $hex): bool
    {
        if (! self::warnaValid($hex)) {
            return false;
        }
        [$r, $g, $b] = [hexdec(substr($hex, 1, 2)), hexdec(substr($hex, 3, 2)), hexdec(substr($hex, 5, 2))];

        return (0.299 * $r + 0.587 * $g + 0.114 * $b) / 255 > 0.6;
    }

    /** Label kunci untuk riwayat aktivitas. */
    public static function label(string $kunci): string
    {
        foreach (self::DEFINISI as $kelompok) {
            if (isset($kelompok[$kunci])) {
                return $kelompok[$kunci][0];
            }
        }

        return ['hari_aktif' => 'Hari kuliah aktif', 'logo' => 'Logo', 'latar_login' => 'Gambar latar halaman masuk'][$kunci] ?? $kunci;
    }
}
