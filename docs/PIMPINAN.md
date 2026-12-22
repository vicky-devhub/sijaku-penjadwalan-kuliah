# Peran Pimpinan (Tahap 10C)

Peran **pimpinan** dipakai Wakil Rektor Bidang Akademik dan Dekan. Satu peran untuk keduanya; yang membedakan hanya kolom **jabatan** pada akun.
Pimpinan hanya dapat **membaca** data, kecuali mengirim saran kepada admin.

## Sub-tahap
| Sub-tahap | Isi |
|---|---|
| 10C-1 | Peran, akun pimpinan (dikelola admin), dashboard dasar, pembatasan akses |
| 10C-2 | Rekap SKS Dosen dan Jadwal Dosen (baca saja, dapat diunduh) |
| 10C-3 | Form Saran, kotak masuk admin, status, balasan, notifikasi |
| 10C-4 | Kalender jadwal (baca saja) dan ringkasan di dashboard |

## 10C-1: akun pimpinan
Admin: **Administrasi > Akun Pimpinan** (`/admin/pimpinan`). Tambah, ubah, nonaktifkan, hapus; cari menurut nama, username, atau jabatan.
- Sandi awal diisi admin dan disimpan ter-hash. Pengguna **wajib mengganti sandi** saat pertama masuk; admin mengatur ulang sandi dengan mengisi kolom sandi baru saat ubah.
- Akun nonaktif tidak dapat masuk.
- Rute ini hanya menyentuh akun berperan pimpinan (akun admin, dosen, mahasiswa memberi 404).
- Peran dibuat oleh migrasi `2026_12_10_100001_tambah_peran_pimpinan.php` (juga ada di `RoleSeeder` untuk instalasi baru).

## Akses
| Area | Admin | Dosen | Mahasiswa | Pimpinan |
|---|---|---|---|---|
| /admin/* | ya | tidak | tidak | tidak |
| /dosen/* | tidak | ya | tidak | tidak |
| /mahasiswa/* | tidak | tidak | ya | tidak |
| /pimpinan/* | tidak | tidak | tidak | ya |

## 10C-2: Rekap SKS Dosen dan Jadwal Dosen (hanya baca)
Semua rute pimpinan pada tahap ini bersifat GET; tidak ada yang mengubah data (diuji otomatis).

**Rekap SKS Dosen** (`/pimpinan/rekap-sks`): tampilan, filter, dan unduhan Excel sama dengan admin (termasuk label kategori dosen). Nama dosen mengarah ke Jadwal Dosen dosen itu, bukan ke halaman admin. Beban tambahan dan SKS wajib hanya dapat diubah admin.

**Jadwal Dosen** (`/pimpinan/jadwal-dosen`):
- Hanya jadwal resmi yang sudah **dipublikasikan** (draf, simulasi, dan versi lama tidak tampil).
- Filter: tahun akademik (bawaan periode aktif), dosen, hari.
- Tanpa pilihan dosen: seluruh dosen, dikelompokkan per dosen menurut abjad. Dengan pilihan dosen: agenda per hari.
- Unduh **Excel** atau **PDF** (kop dan tanda tangan dari Pengaturan); mengikuti filter yang sedang dipakai dan tercatat di Riwayat Aktivitas.
- Total SKS dan beban lebih tidak ditampilkan di sini karena satu mata kuliah dapat punya beberapa sesi; gunakan Rekap SKS Dosen.

Jabatan yang dapat dipilih pada Akun Pimpinan: Wakil Rektor Bidang Akademik, Dekan, Ketua Program Studi, Direktur Akademik, Direktur Sistem Informasi (daftar di `config/saran.php`). Semuanya memakai peran **pimpinan** dengan hak baca yang sama; Ketua Program Studi dan kedua direktur juga memiliki menu **Saran Masuk**.

## 10C-3: Saran
Pimpinan mengirim saran kepada Admin Program Studi, Ketua Program Studi, atau direktur; penerima membaca, membalas, dan menandai tindak lanjut. Lihat `docs/SARAN.md`.

## 10C-4: Kalender Jadwal dan ringkasan dashboard
**Kalender Jadwal** (`/pimpinan/kalender`, rute `pimpinan.kalender.index`): tampilan mingguan Senin-Sabtu per kelas, dosen, atau ruangan, memakai ulang kode kalender admin (`Pimpinan\KalenderController` mewarisi `Admin\KalenderController`).
- Hanya jadwal **published** yang tampil (sama dengan Jadwal Dosen). Kalender admin tetap memuat semua jadwal resmi aktif.
- Hanya baca: blok jadwal tidak berupa tautan ubah, tombol "Daftar Jadwal" tidak ada, dan penanda bentrok tidak ditampilkan (bentrok adalah urusan admin).

**Dashboard pimpinan** menambah:
- Kartu **Beban SKS lebih**, **Beban SKS kurang**, dan **Belum terjadwal**, dihitung dengan `RekapSksService` dan data penugasan periode aktif (sama dengan halaman Rekap SKS secara bawaan).
- Daftar hingga 5 dosen dengan beban lebih terbesar dan 5 dengan beban kurang terbesar, serta daftar mata kuliah belum terjadwal (8 teratas).
- Khusus pimpinan **penerima saran** (Ketua Program Studi, Direktur Akademik, Direktur Sistem Informasi): kartu **Saran belum dibaca** dan lima saran terbaru yang ditujukan ke jabatannya. Jabatan lain tidak melihat bagian ini.

Tes: `tests/Feature/Tahap10C/PimpinanKalenderDashboardTest.php` (12 tes).
