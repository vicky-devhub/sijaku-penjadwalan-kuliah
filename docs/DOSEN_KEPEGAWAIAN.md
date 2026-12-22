# Data kepegawaian dosen (Tahap 10B-1)

Field baru pada Data Dosen, mengikuti kolom berkas REKAP SKS DOSEN INFORMATIKA:

| Field | Isi | Catatan |
|---|---|---|
| Kategori dosen | Dosen Tetap Prodi / Dosen Tetap di Luar Prodi / Dosen Luar Biasa | Opsional; dosen lama tampil "Belum diisi" dan bisa difilter |
| Kualifikasi | S1, S2, S3 | |
| Kode status kepegawaian | Isian bebas, mis. DTY, DTU, DK, DPK | Terpisah dari kategori; arti singkatan tidak ditebak sistem |
| Jabatan fungsional | Tenaga Pengajar, Asisten Ahli, Lektor, Lektor Kepala, Guru Besar | |
| Jabatan struktural | Dipilih dari tabel `jabatan_struktural` | Daftar dan SKS-nya diatur di Pengaturan > SKS Wajib Dosen (10B-2) |
| SKS wajib khusus + alasan | Angka 0-24 | Pengecualian per dosen |

## Aturan SKS wajib
1. SKS wajib khusus dosen (angka 0 tetap dihormati);
2. bila kosong, SKS wajib jabatan struktural;
3. bila tanpa jabatan, nilai dasar menurut kategori dosen (Pengaturan > SKS Wajib Dosen, bawaan 12 untuk ketiganya);
4. bila kategori belum diisi, nilai `sks_wajib_standar` (bawaan 12).

## Nilai awal jabatan struktural
Berasal dari berkas rekap: Dekan 3; Wakil Dekan, Dir. Akademik, Dir. Sistem Informasi 6; Ketua Prodi 8; Ka. Lab, Ka. UP PMB, Kepala Biro Administrasi 9; Ka. UP KKN, Ka. Prodi Pasca, GPM, SPMPS, Humas, Pengelola HKI 12.
"Ketua Komdis" sengaja tidak diisi (0 SKS pada berkas, tetapi pemegangnya berstatus "-").

Jalankan: `php artisan migrate` lalu `php artisan db:seed --class=JabatanStrukturalSeeder` (aman diulang, tidak menimpa perubahan admin).
