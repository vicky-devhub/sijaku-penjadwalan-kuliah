# Impor data dosen (Tahap 10B-3b)

Data Dosen > **Impor dari Excel** (`/admin/impor-dosen`). Unggah, periksa pratinjau, lalu simpan. Tidak ada yang tersimpan sebelum dikonfirmasi.

## Format berkas
Salah satu dari:
- templat satu baris per dosen (tombol "Unduh Templat Excel"), atau
- lembar **Rekap SKS Dosen** seperti berkas acuan (judul di atas, sel digabung per dosen, baris TOTAL). Baris lanjutan dan TOTAL dilewati otomatis.

Kolom **Nama Dosen** wajib. Opsional: Kualifikasi (S1/S2/S3), Status (kode, mis. DTY), Jabatan Fungsional, Jabatan Struktural, SKS Wajib. Tanda `-` atau `_` berarti kosong.

## Aturan
| Situasi | Perlakuan |
|---|---|
| Dosen sudah ada (dicocokkan lewat nama tanpa gelar) | Hanya field yang masih kosong diisi; isian yang ada tidak pernah ditimpa. Yang berbeda dicatat di pratinjau |
| Dosen belum ada | Dibuat baru, status **perlu verifikasi**, catatan "Dibuat otomatis dari impor data dosen." |
| Nama mirip dosen lain | Diberi tanda; tetap dibuat kecuali kotak "Lewati dosen baru yang namanya mirip" dicentang |
| Nama sama dua kali dalam berkas | Baris kedua dilewati |
| Kategori dosen | Tidak diimpor (dikosongkan); isi lewat Data Dosen |
| SKS Wajib pada berkas | Tidak disimpan; pratinjau menampilkan "berkas / sistem" beserta selisihnya |
| Jabatan struktural belum ada di daftar | Dilewati dengan catatan; tidak dibuat otomatis karena SKS-nya tidak diketahui |
| Jabatan fungsional / kualifikasi / status tidak valid | Dikosongkan dengan catatan |

Ejaan lain jabatan yang dikenali: KA.PRODI = Ketua Prodi; KEPALA BIIRO ADMINISTRASI = Kepala Biro Administrasi. Perbedaan huruf besar, titik, dan spasi diabaikan ("KA. LAB" = "Ka Lab").

Berkas sementara disimpan di `storage/app/private/impor-dosen` dan dibersihkan oleh `php artisan sistem:bersihkan` sesuai Pengaturan > Masa Simpan Data.
