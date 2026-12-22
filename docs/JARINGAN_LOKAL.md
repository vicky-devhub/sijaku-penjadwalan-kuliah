# Akses SIJAKU lewat Jaringan Lokal (Wi-Fi yang Sama)

Dokumen ini menjelaskan cara menjalankan SIJAKU di komputer pengembangan (macOS dengan XAMPP) agar dapat dibuka dari HP, tablet, atau laptop lain yang tersambung ke jaringan yang sama.
Cocok untuk **uji, demo, atau latihan**. Untuk pengguna sebenarnya, gunakan hosting dengan HTTPS (lihat `KEAMANAN_DAN_DEPLOY.md`).

Dokumen ini sengaja **tidak memuat rahasia**. Nilai seperti kata sandi basis data dan kredensial SMTP hanya berada di `.env`.

## 1. Prasyarat

- Komputer pengembangan dan perangkat penguji berada di jaringan yang sama (subnet yang sama, misalnya `192.168.1.x`).
- Jaringan tidak memakai **isolasi klien** (client isolation). Wi-Fi publik atau kampus sering memakainya. Bila perangkat lain tidak dapat menjangkau komputer Anda padahal firewall sudah benar, uji dengan router sendiri atau hotspot dari perangkat kedua.
- MariaDB (MySQL di XAMPP) berjalan. Apache **tidak perlu** dinyalakan.
- Ruang disk memadai (disarankan minimal 5 GB kosong).

## 2. Memeriksa jaringan

```
networksetup -getairportnetwork en0
ipconfig getifaddr en0
```

- Perintah pertama menampilkan nama Wi-Fi, perintah kedua menampilkan IP komputer.
- Bila antarmuka Wi-Fi bukan `en0`, periksa dengan `route -n get default | grep interface`.
- IP dapat berubah sewaktu-waktu pada jaringan yang tidak Anda kelola.

## 3. Pengaturan `.env` untuk akses jaringan

```
APP_ENV=production
APP_DEBUG=false
APP_URL=http://IP-KOMPUTER:8000
```

- `APP_DEBUG=false` mencegah halaman galat membuka detail internal kepada pengguna lain di jaringan.
- `APP_ENV=production` **diperlukan agar `trustHosts` berlaku**. Pada lingkungan `local`, Laravel melewati pemeriksaan host.
- `APP_URL` perlu sesuai dengan alamat yang dipakai, karena tautan di email reset sandi dibuat darinya (terutama bila email dikirim lewat antrean).
- Selama masih HTTP, **jangan** mengaktifkan `SESSION_SECURE_COOKIE`, karena login akan gagal.
- Pada lingkungan `production`, perintah seperti `php artisan migrate` memerlukan `--force`.

## 4. `trustHosts` di `bootstrap/app.php`

Hanya host berikut yang diterima (pola regex). Permintaan dengan header `Host` lain ditolak dengan galat 400.

```php
$middleware->trustHosts(at: [
    '^localhost$',
    '^127\.0\.0\.1$',
    '^192\.168\.1\.\d{1,3}$',
    '^macbook-pro-macbook-2\.local$',
]);
```

- Sesuaikan dengan subnet dan nama komputer Anda. Pindah ke jaringan lain (misalnya `10.x` atau `192.168.43.x`) berarti pola ini harus diubah, bila tidak halaman akan menampilkan galat 400.
- Di hosting, domain dari `APP_URL` beserta subdomainnya dipercaya secara bawaan. Tetap uji setelah deploy dengan `curl` (lihat bagian 8).

## 5. Menjalankan aplikasi

Skrip berikut mengambil IP terbaru, memperbarui `APP_URL`, membersihkan cache konfigurasi, lalu menjalankan server sambil mencegah komputer tidur. Simpan di luar repo (misalnya `~/sijaku-serve.sh`) dan sesuaikan path proyek.

```bash
#!/bin/bash
set -e
cd /path/ke/penjadwalan-kuliah
IP=$(ipconfig getifaddr en0)
[ -z "$IP" ] && { echo "Tidak ada IP di en0 (Wi-Fi mati?)"; exit 1; }
case "$IP" in
  192.168.1.*) ;;
  *) echo "PERINGATAN: IP $IP di luar 192.168.1.x. trustHosts akan menolak (galat 400) sampai bootstrap/app.php disesuaikan." ;;
esac
sed -i '' "s|^APP_URL=.*|APP_URL=http://$IP:8000|" .env
php artisan config:clear
echo "Buka dari perangkat lain: http://$IP:8000"
exec caffeinate -dimsu php artisan serve --host=0.0.0.0 --port=8000
```

- Jalankan dengan `chmod +x ~/sijaku-serve.sh && ~/sijaku-serve.sh`. Gunakan `php` dari XAMPP (`/Applications/XAMPP/xamppfiles/bin/php`) bila `php` di PATH berbeda.
- Karena `QUEUE_CONNECTION=database`, jalankan **pekerja antrean** di tab terminal terpisah agar email reset sandi terkirim:
  `php artisan queue:work --tries=3`
- Agar komputer tidak tidur: sambungkan charger, biarkan layar terbuka, dan matikan Low Power Mode. Periksa dengan `pmset -g assertions | grep -i caffeinate`.

## 6. Firewall dan layanan yang terbuka

1. Firewall macOS **aktif**, opsi *Block all incoming connections* **mati**, dan *stealth mode* **menyala**.
2. Izinkan hanya biner `php` yang dipakai:
   ```
   PHPBIN=$(php -r 'echo PHP_BINARY;')
   sudo /usr/libexec/ApplicationFirewall/socketfilterfw --add "$PHPBIN"
   sudo /usr/libexec/ApplicationFirewall/socketfilterfw --unblockapp "$PHPBIN"
   sudo /usr/libexec/ApplicationFirewall/socketfilterfw --setstealthmode on
   ```
   Di XAMPP, `PHP_BINARY` dapat berupa berkas seperti `php-8.2.4`, bukan `php`. Pilih berkas aslinya.
3. Cabut izin program yang tidak dipakai (misalnya `httpd` dan `mysqld` dari XAMPP) dengan `--remove`.
4. Firewall macOS mengizinkan layanan bawaan Apple secara otomatis, sehingga layanan berikut harus **dimatikan sendiri** di jaringan bersama:

   | Port | Layanan | Lokasi pengaturan |
   | --- | --- | --- |
   | 5900 | Screen Sharing | Pengaturan Sistem → Umum → Berbagi |
   | 445 | File Sharing (SMB) | Pengaturan Sistem → Umum → Berbagi |
   | 22 | Remote Login | Pengaturan Sistem → Umum → Berbagi |
   | 51406 | Content Caching | Berbagi, atau `sudo AssetCacheManagerUtil deactivate` |
   | 5000, 7000 | AirPlay Receiver | Umum → AirDrop & Handoff |

5. Audit port yang terbuka ke jaringan:
   ```
   sudo lsof -nP -iTCP -sTCP:LISTEN | grep -v -E "127\.0\.0\.1|\[::1\]|fe80"
   ```
   Hasil yang diharapkan hanya `php` di port 8000, serta `rapportd` milik sistem (Handoff).

## 7. Basis data

- MariaDB harus hanya mendengarkan di `127.0.0.1`. Pada XAMPP macOS, tambahkan di bawah `[mysqld]` pada `/Applications/XAMPP/xamppfiles/etc/my.cnf`:
  ```
  bind-address = 127.0.0.1
  ```
  lalu mulai ulang MySQL. Periksa dengan `sudo lsof -nP -iTCP -sTCP:LISTEN | grep -i mysql`. Hasil yang benar adalah `127.0.0.1:3306`, bukan `*:3306`.
- Bawaan XAMPP membuat akun `root` tanpa kata sandi. Beri kata sandi, dan gunakan akun khusus aplikasi dengan hak seperlunya (lihat `KEAMANAN_DAN_DEPLOY.md`).
- Cadangkan basis data secara rutin dan simpan di luar folder proyek.

## 8. Daftar uji dari perangkat lain

Gunakan **akun uji** dengan kata sandi yang tidak dipakai di tempat lain.

| Uji | Hasil yang benar |
| --- | --- |
| Halaman login dibuka dari HP | Tampil lengkap dengan gambar dan CSS |
| Halaman tidak ada, misalnya `/halaman-tidak-ada` | 404 biasa tanpa layar galat dan jejak berkas |
| Login mahasiswa, dosen, admin, pimpinan | Masing-masing masuk ke dasbor perannya |
| Halaman jadwal | Tampil rapi di layar kecil |
| Ekspor (PDF/Excel) | Berkas terunduh dan dapat dibuka |
| Lupa kata sandi (dengan email uji) | Email diterima, tautan terbuka, kata sandi baru dapat dibuat |
| Sandi salah berulang | Pembatasan percobaan berlaku |

Uji `trustHosts` dari terminal:

```
curl -s -o /dev/null -w "%{http_code}\n" http://IP-KOMPUTER:8000/login
curl -s -o /dev/null -w "%{http_code}\n" -H "Host: evil.example" http://IP-KOMPUTER:8000/login
```

Hasil yang benar: `200`, lalu `400`.

## 9. Catatan keamanan untuk jaringan bersama

| Risiko | Keterangan | Mitigasi |
| --- | --- | --- |
| Kata sandi dan sesi dapat disadap | Akses masih HTTP di jaringan yang dipakai orang lain | Pakai hanya akun dan data uji. Untuk pengguna sebenarnya, gunakan HTTPS (hosting atau tunnel) |
| Cookie tanpa `Secure` | `SESSION_SECURE_COOKIE` dimatikan selama HTTP | Aktifkan setelah HTTPS tersedia |
| Pihak lain mencoba login | Port 8000 terbuka bagi seluruh perangkat di jaringan | Kata sandi kuat dan pembatasan percobaan login |
| IP berubah | DHCP di jaringan yang tidak dikelola | Selalu jalankan skrip pada bagian 5 |
| Basis data terbuka ke jaringan | Bawaan XAMPP mendengarkan di semua antarmuka | `bind-address = 127.0.0.1` (bagian 7) |
| Rahasia ikut ter-commit | `.env`, cadangan `.env`, atau cadangan basis data | Pastikan masuk `.gitignore` (`git check-ignore -v NAMA-BERKAS`) dan jangan ditempel ke chat atau tiket |

Setelah sesi selesai: hentikan server dan pekerja antrean (Ctrl+C di tiap tab). Bila tidak sedang melayani, nyalakan kembali *Block all incoming connections*.

## 10. Bila nanti memakai router sendiri

- Reservasi DHCP: di halaman admin router, ikat alamat MAC komputer (Pengaturan Sistem → Jaringan → Wi-Fi → Detail → Perangkat Keras) ke satu IP agar alamatnya tidak berubah.
- Nama `NAMA-KOMPUTER.local` dapat dipakai sebagai alamat bila sudah masuk daftar `trustHosts`. Nama ini bekerja baik di perangkat Apple, namun tidak selalu di Android.
- Jaringan yang Anda kelola tidak memakai isolasi klien, sehingga uji antarperangkat lebih mudah.

## 11. Bila aplikasi dipindah ke hosting

Yang tidak ikut ke hosting: `.env`, pengaturan firewall, `bind-address` XAMPP, `php artisan serve`, dan IP lokal.
Yang ikut ter-commit dan perlu diperiksa: blok `trustHosts` di `bootstrap/app.php`.

| Item | Nilai di hosting |
| --- | --- |
| `APP_URL` | `https://domain-anda` |
| `SESSION_SECURE_COOKIE` | `true` (HTTPS) |
| Basis data | Host, nama, pengguna, dan kata sandi dari hosting (bukan `root`) |
| SMTP | Kredensial dipindah ke `.env` hosting |
| Antrean | `QUEUE_CONNECTION=database` memerlukan `queue:work` yang selalu berjalan (Supervisor di VPS, atau cron di shared hosting) |
| Document root | Mengarah ke folder `public/` |
| Perintah deploy | `php artisan migrate --force`, `php artisan storage:link`, dan cache konfigurasi (lihat `KEAMANAN_DAN_DEPLOY.md`) |

Setelah deploy, uji `trustHosts` dengan `curl` ke domain (hasil `200` untuk host benar, `400` untuk host palsu). Bila domain ditolak, tambahkan domain ke daftar `trustHosts`.

## 12. Pemecahan masalah

| Gejala | Penyebab yang umum | Tindakan |
| --- | --- | --- |
| `ERR_CONNECTION_TIMED_OUT` atau `ERR_CONNECTION_ABORTED` dari perangkat lain | Firewall memblokir, atau isolasi klien di jaringan | Periksa izin `php` di firewall dan uji dengan router atau hotspot lain |
| `ERR_CONNECTION_REFUSED` | Tidak ada layanan di port yang dibuka | Periksa nomor port (8000, bukan 8080) dan pastikan server berjalan |
| Galat 400 pada semua halaman | Host tidak cocok dengan pola `trustHosts` | Sesuaikan pola, atau periksa IP dengan `ipconfig getifaddr en0` |
| Gambar dan CSS tidak muncul | `public/hot` ada karena Vite dev server pernah aktif | Hentikan Vite dan pakai hasil build (`npm run build`) |
| Tautan email reset mengarah ke alamat yang salah | `APP_URL` tidak sesuai | Perbarui `APP_URL` lalu `php artisan config:clear` |
| Email reset tidak terkirim | Pekerja antrean tidak berjalan, atau SMTP salah | Jalankan `queue:work`, periksa `storage/logs/laravel.log` (hapus data pribadi sebelum membagikannya) |
| Komputer tidur dan akses putus | `caffeinate` tidak aktif, atau layar ditutup | Jalankan lewat skrip, sambungkan charger, biarkan layar terbuka |
