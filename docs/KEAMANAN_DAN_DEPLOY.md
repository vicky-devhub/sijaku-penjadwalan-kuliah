# Keamanan dan Penerapan (Deploy)

Dokumen ini merangkum pengaturan yang harus Anda periksa sebelum sistem dipakai oleh pengguna sebenarnya.
Item bertanda **[WAJIB]** tidak dapat diatur dari dalam kode karena berada di berkas `.env` atau server Anda.

## 1. Berkas `.env` produksi

```
APP_ENV=production
APP_DEBUG=false            # [WAJIB] jangan pernah true di server publik: halaman galat membocorkan kode dan kata sandi basis data
APP_URL=https://alamat-resmi-anda
APP_TIMEZONE=Asia/Makassar
APP_LOCALE=id

SESSION_LIFETIME=120
SESSION_SECURE_COOKIE=true # [WAJIB bila memakai HTTPS] cookie sesi hanya dikirim lewat HTTPS
SESSION_HTTP_ONLY=true
SESSION_SAME_SITE=lax

LOG_LEVEL=warning
BCRYPT_ROUNDS=12
```

- Buat `APP_KEY` baru di server (`php artisan key:generate`) dan **jangan** membagikannya. Kata sandi impor sementara dienkripsi dengan kunci ini.
- Pastikan `.env` tidak dapat diunduh dari web: arahkan document root server ke folder `public`, bukan ke folder proyek.
- Ganti kata sandi akun admin bawaan segera setelah instalasi pertama.

## 2. Basis data

- Gunakan akun MySQL khusus aplikasi dengan hak seperlunya (SELECT, INSERT, UPDATE, DELETE, dan hak skema hanya saat migrasi). Jangan memakai `root`.
- Jalankan migrasi: `php artisan migrate --force`.
- **[WAJIB] Cadangan (backup)** berkala, misalnya setiap malam:
  `mysqldump -u USER -p db_penjadwalan_kuliah | gzip > cadangan-$(date +%F).sql.gz`
  Simpan salinan di tempat lain, dan sesekali uji pemulihan.

## 3. Penjadwal pembersihan otomatis

Perintah `php artisan sistem:bersihkan` membuang berkas impor yang tidak dikonfirmasi (24 jam), riwayat aktivitas lama (365 hari), dan notifikasi yang sudah dibaca (90 hari). Opsi dapat diubah: `--impor-jam=`, `--log-hari=`, `--notifikasi-hari=`.
Perintah ini sudah dijadwalkan harian pukul 02.30. Agar berjalan sendiri di server, pasang cron berikut:

```
* * * * * cd /path/ke/proyek && php artisan schedule:run >> /dev/null 2>&1
```

Di komputer pengembangan, jalankan manual bila perlu: `php artisan sistem:bersihkan`.

## 4. Optimasi dan izin berkas

```
composer install --no-dev --optimize-autoloader
npm run build
php artisan config:cache && php artisan route:cache && php artisan view:cache
```

Folder `storage` dan `bootstrap/cache` harus dapat ditulis oleh pengguna server web, dan **tidak** boleh dapat dibaca publik.

## 5. Yang sudah ditangani oleh kode (Tahap 9)

| Risiko | Penanganan |
| --- | --- |
| Pengguna tanpa hak mengetahui apakah suatu ID ada | Pemeriksaan peran berjalan sebelum pengikatan model: selalu 403, bukan 404 |
| Akun dinonaktifkan tetapi sesinya masih terbuka | Keluar otomatis pada permintaan berikutnya |
| Kata sandi awal diketahui banyak pihak (impor, atur ulang admin) | Wajib diganti saat masuk pertama; sebelum itu hanya profil dan keluar yang dapat dibuka |
| Kata sandi lemah | Minimal 8 karakter, memuat huruf dan angka, berbeda dari sandi lama dan dari username |
| Rumus berbahaya di sel Excel/CSV hasil ekspor (`=HYPERLINK(...)`) | Sel teks berawalan `=`, `+`, `-`, `@` diberi apostrof |
| Berkas impor sisa menumpuk (berisi data pribadi dan kata sandi terenkripsi) | `sistem:bersihkan` |
| Clickjacking, sniffing tipe berkas | Header `X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy`, `Permissions-Policy`, serta HSTS pada HTTPS |
| Tebak kata sandi | Pembatasan 5 percobaan per username dan IP, serta pencatatan percobaan gagal |

## 6. Hal yang sengaja belum ada

- **Content-Security-Policy**: Alpine.js versi standar memerlukan `unsafe-eval`, sehingga CSP yang ketat akan merusak antarmuka.
- **Autentikasi dua langkah (2FA)** dan **reset kata sandi lewat email**: akun diatur admin, dan pengaturan ulang dilakukan admin.
- **Antivirus untuk berkas unggahan**: unggahan dibatasi ke xlsx/xls/csv/pdf, maksimal 10 MB, disimpan di folder privat, dan hanya dibaca sebagai data (tidak pernah dieksekusi atau disajikan kembali).
