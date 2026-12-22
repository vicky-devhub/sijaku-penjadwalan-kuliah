# SIJAKU: Sistem Informasi Penjadwalan Mata Kuliah

Aplikasi web untuk menyusun, memeriksa, mempublikasikan, dan memantau jadwal perkuliahan Program Studi Informatika, Universitas Cokroaminoto Palopo (UNCP). Dibangun dengan Laravel 12, PHP 8.2, MySQL/MariaDB, Blade, Tailwind CSS, dan Alpine.js.

> Seluruh data nama dosen, NIDN, dan alamat email pada repositori ini adalah **data contoh (fiktif)**. Akun dan sandi bawaan hanya untuk percobaan. Lihat bagian [Keamanan](#keamanan-sebelum-dipakai-sungguhan).

## Fitur

**Administrator program studi**
- Data induk: tahun akademik, semester, kelas, mata kuliah, ruangan, dosen (termasuk data kepegawaian), mahasiswa.
- Penugasan dosen dan penyusunan jadwal secara manual, dengan pemeriksaan bentrok dosen, ruangan, dan kelas.
- Penjadwalan otomatis, simulasi jadwal, dan perbandingan beberapa varian jadwal.
- Deteksi bentrok, pengaturan ketersediaan dosen dan ruangan, kalender jadwal.
- Alur status jadwal: draft, under review, approved, published, revised, archived, dengan rangkuman yang dapat diklik di halaman Publikasi Jadwal.
- Impor dan ekspor data (Excel dan PDF), rekap SKS dosen, pengumuman, dan riwayat aktivitas.
- Periode akademik dengan riwayat kelas mahasiswa per periode dan pemindahan kelas massal saat periode baru dimulai.
- Pengaturan identitas sistem, logo, data institusi dan penandatangan, aturan jadwal, SKS wajib, dan masa simpan data.

**Dosen dan mahasiswa**
- Melihat jadwal yang sudah dipublikasikan, dengan pemilihan periode untuk melihat riwayat jadwal sebelumnya.
- Menerima pengumuman dan notifikasi.

**Pimpinan**
- Rekap SKS dosen, jadwal dosen, kalender jadwal, dan laporan monitoring.
- Mengirim saran dan menyetujui jadwal sesuai kewenangan.

**Umum**
- Empat peran: admin, dosen, mahasiswa, pimpinan, dengan pembatasan akses per peran.
- Reset kata sandi lewat email, kewajiban mengganti sandi awal, dan header keamanan.

## Kebutuhan

- PHP 8.2 atau lebih baru, beserta ekstensi yang diminta Composer (antara lain `zip`, `gd`, `mbstring`, `pdo_mysql`)
- Composer
- MySQL 8 atau MariaDB 10.4 atau lebih baru
- Node.js dan npm (untuk membangun aset CSS dan JavaScript)

## Instalasi (lingkungan lokal)

```bash
git clone https://github.com/vicky-devhub/sijaku-penjadwalan-kuliah.git
cd sijaku-penjadwalan-kuliah

composer install
cp .env.example .env
php artisan key:generate
```

Buat database kosong bernama `db_penjadwalan_kuliah`, lalu isi pengaturan `DB_*` di `.env`. Atur juga sandi awal admin di `.env` **sebelum** menjalankan seeder:

```
ADMIN_PASSWORD=isi-sandi-awal-anda
```

Lanjutkan:

```bash
php artisan migrate --seed
npm install
npm run build

php artisan serve
```

Buka `http://127.0.0.1:8000`. Untuk pengembangan antarmuka, jalankan `npm run dev` di terminal terpisah.

### Akun awal

| Akun | Username | Sandi |
|---|---|---|
| Administrator | `admin` | nilai `ADMIN_PASSWORD` di `.env` (bila kosong, lihat `database/seeders/AdminSeeder.php`) |
| Dosen uji, mahasiswa uji | lihat `database/seeders/PenggunaUjiSeeder.php` | dibuat **hanya** bila `APP_ENV=local` |

Akun admin wajib mengganti sandi setelah masuk pertama kali.

### Data contoh (opsional)

Untuk mengisi ruangan, mata kuliah, dosen, dan kelas contoh agar sistem dapat dicoba, jalankan setelah seeder utama:

```bash
php artisan db:seed --class=DataAwalPdfSeeder
```

Seeder ini berisi data fiktif dan aman dijalankan berulang.

## Menjalankan tes

```bash
php artisan test
```

Suite berisi 715 tes (4.533 asersi). Karena beberapa tes mengekspor berkas Excel, bila muncul galat "Allowed memory size exhausted", jalankan PHPUnit langsung dengan batas memori lebih besar:

```bash
php -d memory_limit=512M vendor/bin/phpunit --no-progress
```

Tes memakai SQLite di memori, sehingga tidak menyentuh database Anda.

## Perintah pemeliharaan

```bash
php artisan sistem:bersihkan   # membuang berkas impor lama, riwayat aktivitas lama, dan notifikasi terbaca
php artisan surel:uji alamat@contoh.ac.id   # menguji pengiriman email
```

Untuk berjalan otomatis di server, pasang penjadwal Laravel (`schedule:run`) lewat cron. Rinciannya ada di `docs/KEAMANAN_DAN_DEPLOY.md`.

## Keamanan sebelum dipakai sungguhan

- Jangan menaruh `.env` di repositori. Berkas itu sudah diabaikan oleh `.gitignore`.
- Di server: `APP_ENV=production` dan `APP_DEBUG=false`.
- Ganti sandi admin bawaan. Hapus akun uji bila ada. Sandi pada seeder hanya untuk percobaan karena terlihat publik.
- Arahkan document root server web ke folder `public`.
- Lakukan backup database secara berkala dan uji pemulihannya.

Daftar lengkap ada di [`docs/KEAMANAN_DAN_DEPLOY.md`](docs/KEAMANAN_DAN_DEPLOY.md).

## Dokumentasi

| Dokumen | Isi |
|---|---|
| [KEAMANAN_DAN_DEPLOY](docs/KEAMANAN_DAN_DEPLOY.md) | Pengaturan produksi, backup, penjadwal |
| [JARINGAN_LOKAL](docs/JARINGAN_LOKAL.md) | Mengakses aplikasi dari perangkat lain di jaringan yang sama |
| [PENGATURAN](docs/PENGATURAN.md) | Halaman Pengaturan |
| [PERIODE_DAN_RIWAYAT_KELAS](docs/PERIODE_DAN_RIWAYAT_KELAS.md) | Riwayat kelas per periode dan pindah kelas massal |
| [PERSETUJUAN_JADWAL](docs/PERSETUJUAN_JADWAL.md) | Alur persetujuan publikasi jadwal |
| [RESET_SANDI](docs/RESET_SANDI.md) | Reset kata sandi lewat email |
| [IMPOR_DOSEN](docs/IMPOR_DOSEN.md), [DOSEN_KEPEGAWAIAN](docs/DOSEN_KEPEGAWAIAN.md), [REKAP_SKS](docs/REKAP_SKS.md) | Data dosen dan rekap SKS |
| [PIMPINAN](docs/PIMPINAN.md), [PIMPINAN_TERTAUT_DOSEN](docs/PIMPINAN_TERTAUT_DOSEN.md), [SARAN](docs/SARAN.md) | Peran pimpinan dan saran |
| [LAPORAN_MONITORING](docs/LAPORAN_MONITORING.md), [TAMPILAN_JADWAL_PIMPINAN](docs/TAMPILAN_JADWAL_PIMPINAN.md) | Laporan dan tampilan jadwal untuk pimpinan |

## Lisensi

Dilisensikan di bawah [PolyForm Noncommercial 1.0.0](LICENSE): boleh disalin, dipakai, dan diubah untuk tujuan nonkomersial; tidak boleh dijual atau dipakai secara komersial. Lihat berkas LICENSE.
