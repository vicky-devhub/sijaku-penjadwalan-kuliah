# Halaman Pengaturan (Tahap 10)

Menu: Administrasi > Pengaturan (hanya admin), dengan empat submenu. Setiap submenu adalah halaman dan tombol Simpan sendiri:

| Submenu | Alamat |
|---|---|
| Identitas Sistem dan Logo | `/admin/pengaturan/identitas` |
| Institusi dan Tanda Tangan | `/admin/pengaturan/institusi` |
| Aturan Jadwal | `/admin/pengaturan/jadwal` |
| Masa Simpan Data | `/admin/pengaturan/retensi` |

`/admin/pengaturan` mengarah ke halaman pertama. Menyimpan satu halaman tidak menyentuh isian halaman lain.

| Kelompok | Isi | Dipakai oleh |
|---|---|---|
| Identitas sistem dan logo | logo, nama sistem, nama singkat, singkatan institusi, warna dan gambar latar halaman masuk | sidebar, halaman masuk, judul tab, kepala PDF |
| Institusi dan tanda tangan | nama universitas/fakultas/prodi, kota, alamat dan kontak (opsional), jabatan penandatangan, nama dan NIDN dekan/kaprodi | kepala dan blok tanda tangan PDF jadwal, formulir ekspor |
| Aturan jadwal | hari aktif, jam kuliah awal/akhir, istirahat, jeda Jumat, menit per SKS | deteksi bentrok, penjadwalan otomatis, simulasi, optimasi, validasi manual dan impor |
| Masa simpan data | log (hari), notifikasi terbaca (hari), berkas impor (jam) | `php artisan sistem:bersihkan` (opsi perintah tetap mengalahkan pengaturan) |

Penyimpanan: tabel `konfigurasi_penjadwalan` (kunci/nilai), tabel yang sama yang sudah dibaca mesin penjadwalan sejak tahap 3-5.
Tidak ada migrasi baru.

Catatan perilaku:
- Jadwal yang sudah ada tidak diubah saat aturan berubah. Setelah menyimpan, sistem memberi peringatan bila ada jadwal resmi di luar jam atau hari aktif yang baru.
- Nama dan NIDN pejabat yang dikosongkan sengaja tidak jatuh kembali ke data awal: PDF memuat garis titik-titik.
- NIDN dekan pada data awal memang kosong karena PDF sumber memuat dua NIDN berbeda (0000000002 dan 0000000003). Isi yang benar sendiri di halaman ini.
- Setiap perubahan dicatat di Riwayat Aktivitas ("Mengubah pengaturan: ...").

## Logo
- Format PNG, JPG, atau WebP; maksimal 1 MB; 64 sampai 3000 piksel. SVG ditolak karena dapat memuat skrip.
- Disimpan di `storage/app/private/branding/logo.<ext>` (bukan folder publik) dan disajikan lewat rute `/logo`, jadi tidak perlu `php artisan storage:link`.
- Mengunggah logo baru menggantikan yang lama. Centang "Hapus logo saat ini" untuk kembali ke singkatan institusi.
- Sertakan folder `storage/app/private/branding` dalam backup.
- Pada PDF, logo disisipkan di kiri kepala dokumen.

## Tema warna seluruh halaman
- Di Pengaturan > Identitas Sistem dan Logo ada blok "Tema warna": pilih salah satu tema siap pakai (Navy-Emas, Hijau-Emas, Marun-Emas, Biru-Oranye, Teal-Kuning, Arang-Cyan) atau atur sendiri warna utama dan warna aksen dengan pemilih warna.
- Warna utama dipakai untuk sidebar, tombol, judul, dan penanda menu aktif; warna aksen untuk penanda dan sorotan. Warna hover dihitung otomatis (utama dicampur putih 14 persen).
- Aturan keterbacaan (WCAG): warna utama harus berkontras minimal 4,5 dengan putih; warna aksen minimal 3,0 dengan warna utama. Pilihan yang melanggar ditolak dengan pesan. Jika nilai di database rusak, sistem kembali ke bawaan (#0B2A5B dan #C9A227).
- Tema dikirim sebagai variabel CSS (`--tema-utama`, `--tema-utama-hover`, `--tema-aksen`) lewat `layouts/tema.blade.php`, dipakai di halaman masuk dan seluruh layout.
- Setelah memperbarui file, jalankan `npm run build` (atau `npm run dev`) agar kelas Tailwind baru terbangun.

## Panel halaman masuk (warna dan gambar latar)
- Secara bawaan panel kiri halaman masuk mengikuti warna utama (centang "Ikut warna utama"). Hapus centang untuk memilih warna khusus lewat pemilih warna (format #RRGGBB, disimpan huruf besar). Warna terang otomatis memakai teks gelap.
- Gambar latar opsional: PNG, JPG, atau WebP, maksimal 2 MB, 800x500 sampai 6000x6000 piksel (disarankan 1920x1080). SVG ditolak.
- Bila ada gambar, warna di atas menjadi lapisan penutup dengan kekuatan 0 sampai 90 persen (bawaan 45) agar tulisan tetap terbaca; teks selalu putih di atas gambar.
- Disimpan di `storage/app/private/branding/latar-login.<ext>` dan disajikan lewat rute `/latar-login`.
- Nilai warna divalidasi ketat dan diperiksa lagi saat ditampilkan, sehingga tidak dapat dipakai menyisipkan CSS.
- Jika Tailwind Anda dibangun untuk produksi, jalankan `npm run build` setelah memperbarui file agar kelas teks baru ikut terbangun.


## SKS Wajib Dosen (submenu kelima)
- Nilai dasar per kategori dosen (Tetap Prodi, Tetap di Luar Prodi, Luar Biasa) dan nilai untuk dosen yang kategorinya belum diisi. Bawaan semuanya 12; isi 0 bila suatu kategori tidak dikenai kewajiban SKS. Rentang 0 sampai 24.
- Tabel jabatan struktural: tambah, ubah, hapus. Jabatan yang masih dipegang dosen tidak bisa dihapus.
- Urutan penentuan SKS wajib dosen: SKS wajib khusus pada data dosen, lalu SKS jabatan struktural, lalu nilai dasar kategori, lalu nilai "kategori belum diisi".
- Semua perubahan tercatat di Riwayat Aktivitas.
