# Form Saran (Tahap 10C-3 dan 10C-3b)

Pimpinan mengirim saran perbaikan dan memilih **kepada siapa** saran ditujukan.

## Tujuan saran
| Tujuan | Penerima | Kotak masuk |
|---|---|---|
| Admin Program Studi (bawaan) | pengguna aktif berperan di `config/saran.php` > `penerima` (admin) | Administrasi > Saran Pimpinan |
| Ketua Program Studi | akun pimpinan aktif berjabatan itu | menu Saran Masuk |
| Direktur Akademik | akun pimpinan aktif berjabatan itu | menu Saran Masuk |
| Direktur Sistem Informasi | akun pimpinan aktif berjabatan itu | menu Saran Masuk |

Pilihan tujuan tidak memuat jabatan pengirim sendiri. Bila belum ada akun aktif dengan jabatan tujuan, saran tetap tersimpan dan pengirim diberi tahu bahwa belum ada penerima.

## Alur
1. Pengirim membuka **Saran > Kirim Saran**: tujuan, judul, kategori, isi (10 sampai 5000 karakter), tautan opsional ke dosen atau mata kuliah.
2. Penerima mendapat notifikasi dan melihat saran di kotak masuknya. Saran baru tampil paling atas dan otomatis berstatus **Dibaca** saat dibuka.
3. Penerima dapat **membalas** dan menandai **Ditindaklanjuti**. Pengirim diberi notifikasi saat saran dibalas atau ditindaklanjuti.

## Aturan
- Saran **pribadi**: hanya pengirim dan penerima yang dipilih. Admin **tidak** melihat saran yang ditujukan ke Kaprodi atau direktur (dan sebaliknya); saran milik pihak lain memberi 404.
- Pimpinan penerima dapat membaca, membalas, dan mengubah status, tetapi **tidak menghapus**; hanya admin yang dapat menghapus saran yang ditujukan kepadanya.
- Nama dan jabatan pengirim disalin ke saran, sehingga tetap terbaca walau akun pengirim dihapus.
- Isi saran dan balasan ditampilkan sebagai teks (bukan HTML). Pengiriman dibatasi 10 saran per menit.
- Kecocokan jabatan tidak peka huruf besar-kecil dan mengabaikan spasi di ujung.

## Konfigurasi (`config/saran.php`)
- `penerima`: peran penerima saran bertujuan Admin.
- `jabatan_penerima`: jabatan pimpinan yang dapat menjadi tujuan dan memiliki Saran Masuk.
- `jabatan`: seluruh jabatan yang dapat dipilih pada Akun Pimpinan (penulisan harus sama dengan `jabatan_penerima`).

## Bila peran terpisah dibuat nanti (Kaprodi, direktur)
Saat ini ketiga jabatan memakai peran **pimpinan** (hak akses baca yang sama, ditambah Saran Masuk). Bila kelak diberi peran sendiri: buat peran di `roles`, pindahkan akunnya, lalu ganti pemeriksaan `User::menerimaSaran()` dan `SaranService::penerima()` agar membaca peran, bukan jabatan. Struktur tabel saran tidak berubah.
