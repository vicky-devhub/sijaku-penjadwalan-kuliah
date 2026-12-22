# Reset Kata Sandi Lewat Email (Tahap 11)

## Alur pengguna
1. Halaman masuk > **Lupa password?** > isi NIM/NIDN/username.
2. Sistem mengirim tautan ke email akun (kolom email akun; bila kosong, email pada data dosen).
3. Tautan berlaku 60 menit, sekali pakai. Pengguna mengisi kata sandi baru (min. 8 karakter, huruf dan angka, tidak sama dengan username).
4. Setelah berhasil: sesi lama dan "ingat saya" dicabut, tanda wajib ganti sandi dihapus, dan pemilik menerima email pemberitahuan.

## Keamanan
- Respons selalu sama (akun ada atau tidak, punya email atau tidak, aktif atau tidak), sehingga daftar akun tidak dapat ditebak.
- Token acak 64 karakter; yang disimpan hanya hash SHA-256. Satu token aktif per akun; permintaan baru membatalkan yang lama.
- Batas: 5 permintaan per menit per alamat IP, dan 3 permintaan per jam per akun (`config/reset_sandi.php`); kelebihannya diabaikan diam-diam.
- Akun nonaktif tidak dapat reset. Halaman reset memakai `referrer: no-referrer`.
- Reset dan permintaannya tercatat di Riwayat Aktivitas.
- Akun tanpa email tetap direset oleh admin (Ubah akun > kata sandi baru).

## Pengaturan SMTP (.env, diisi sendiri; jangan dibagikan)
```
MAIL_MAILER=smtp
MAIL_HOST=<host SMTP>
MAIL_PORT=587
MAIL_USERNAME=<akun SMTP>
MAIL_PASSWORD=<sandi atau app password SMTP>
MAIL_ENCRYPTION=tls
MAIL_FROM_ADDRESS="<alamat pengirim>"
MAIL_FROM_NAME="${APP_NAME}"
```
Pastikan juga `APP_URL` berisi alamat situs sebenarnya, karena dipakai membentuk tautan di email. Setelah mengubah `.env`: `php artisan config:clear`.

Uji pengiriman: `php artisan surel:uji alamat-anda@contoh.ac.id`. Untuk uji tanpa SMTP, pakai `MAIL_MAILER=log` (email ditulis ke `storage/logs/laravel.log`).

## Keterbatasan
- Mahasiswa umumnya belum punya email pada akunnya, jadi reset mereka tetap lewat admin sampai emailnya diisi.
- Email dikirim langsung (tanpa antrean): bila SMTP lambat, permintaan ikut lambat. Kegagalan kirim dicatat di log dan pengguna tetap menerima pesan umum.
- Akun admin juga dapat direset lewat email; keamanannya bergantung pada kotak email pemilik (disarankan 2FA di Tahap 12).

## Tampilan email
Nama dan logo pada email mengikuti **Pengaturan > Identitas Sistem dan Logo** (bukan `APP_NAME`): judul memakai "Nama sistem", penutup memakai nama universitas, pengirim memakai nama sistem. Template ada di `resources/views/vendor/mail/html/` dan `resources/views/vendor/notifications/email.blade.php`.

Logo hanya ikut bila alamat situs dapat dijangkau penerima (bukan localhost atau `.test`/`.local`), karena email client tidak dapat membuka alamat lokal. Di server dengan `APP_URL` publik, logo universitas tampil otomatis. Disarankan juga mengisi `APP_NAME` di `.env` dengan nama sistem (mis. `APP_NAME="Sistem Informasi Penjadwalan Mata Kuliah Informatika UNCP"`).
