# Persetujuan Publikasi Jadwal (Tahap 10D)

Jadwal baru dapat dipublikasikan hanya setelah **Ketua Program Studi** menyetujuinya. Admin tidak lagi menyetujui sendiri.
Pimpinan lain (Wakil Rektor, Dekan, Direktur Akademik, Direktur Sistem Informasi) tidak ikut menyetujui; mereka memberi saran lewat Form Saran.

## Sub-tahap
| Sub-tahap | Isi |
|---|---|
| 10D-1 | Tabel pengajuan, layanan ajukan/setujui/tolak/batalkan, pengunci alur status, kartu "Ajukan persetujuan" di halaman Publikasi admin |
| 10D-2 | Halaman Ketua Program Studi (daftar pengajuan, tinjau, setujui/tolak) |
| 10D-3 | Notifikasi dan riwayat (salinan rincian jadwal) |

## Alur
1. Admin menyusun jadwal (Draft).
2. Admin: **Publikasi Jadwal > Ajukan persetujuan**, pilih semester, catatan opsional. Seluruh jadwal Draft dan Under Review semester itu menjadi **Under Review** dan terikat satu pengajuan.
3. Ketua Program Studi menyetujui atau menolak (alasan wajib bila menolak). Disetujui: jadwal menjadi **Approved**. Ditolak: kembali ke **Draft**.
4. Admin menekan **Publikasikan** (Approved menjadi Published) seperti sebelumnya.

## Aturan
- Satu semester hanya boleh punya satu pengajuan berstatus menunggu.
- Semester yang masih memiliki bentrok tidak dapat diajukan.
- Jadwal yang sedang diajukan **tidak dapat diubah, dihapus, atau dipindah status** satu per satu. Admin dapat membatalkan pengajuan (jadwal kembali ke Draft).
- Saat menyetujui, setiap jadwal diperiksa ulang terhadap bentrok. Bila ada yang bentrok, **seluruh persetujuan dibatalkan** dan pengajuan tetap menunggu.
- Jadwal lama yang sudah Approved atau Published tidak perlu diajukan ulang.
- Penyetuju ditentukan oleh jabatan pada `config/persetujuan.php` (`jabatan_penyetuju`, bawaan: Ketua Program Studi), tidak peka huruf besar-kecil, akun harus aktif.
- Aksi massal "Setujui" pada Publikasi Jadwal dihapus. Perpindahan ke Approved hanya lewat `PengajuanService` (`JadwalManualService::ubahStatus(..., true)`).

## Berkas
`database/migrations/2026_12_11_100001_buat_pengajuan_jadwal.php`, `app/Models/PengajuanJadwal.php`, `app/Services/PengajuanService.php`, `config/persetujuan.php`, `User::bolehMenyetujuiJadwal()`.
Tes: `tests/Feature/Tahap10D/PengajuanJadwalTest.php`.

## 10D-2: halaman Ketua Program Studi
Menu **Persetujuan Jadwal** (`/pimpinan/pengajuan`) hanya tampil dan hanya dapat dibuka oleh pimpinan berjabatan penyetuju (middleware `PenyetujuJadwal`, 403 untuk yang lain, termasuk admin dan akun nonaktif).
- **Daftar**: pengajuan yang menunggu (terlama di atas) dan riwayat 30 keputusan terakhir.
- **Tinjau** (`/pimpinan/pengajuan/{id}`): ringkasan pengajuan dan tabel seluruh jadwal yang diajukan (hari, jam, mata kuliah, kelas, dosen, ruangan).
- **Setujui** (catatan opsional) atau **Tolak** (alasan wajib, minimal 5 karakter). Pengajuan yang sudah diputuskan tidak dapat diputuskan lagi, dan tidak menampilkan daftar jadwal.
- Dashboard pimpinan penyetuju menampilkan jumlah pengajuan yang menunggu.
- Rute yang menulis data hanya `pimpinan.pengajuan.setujui` dan `pimpinan.pengajuan.tolak` (dikecualikan dalam tes aturan "pimpinan hanya baca").

Tes: `tests/Feature/Tahap10D/PengajuanKaprodiTest.php` (13 tes).

## 10D-3: notifikasi dan riwayat
Notifikasi database (`PengajuanNotifikasi`), muncul di lonceng dan halaman Notifikasi:
| Peristiwa | Penerima |
|---|---|
| Pengajuan baru | Ketua Program Studi (pimpinan aktif berjabatan penyetuju) |
| Pengajuan dibatalkan admin | Ketua Program Studi |
| Disetujui | Semua admin aktif |
| Ditolak (memuat alasan) | Semua admin aktif |
Notifikasi tidak dikirim bila aksi gagal. Pelaku keputusan tidak menerima notifikasi keputusannya sendiri. Membuka notifikasi mengarahkan Ketua Program Studi ke halaman tinjau dan admin ke rincian pengajuan (ke daftar bila pengajuan sudah tidak ada).

**Riwayat**: saat diajukan, rincian jadwal (hari, jam, mata kuliah, kelas, dosen, ruangan) disalin ke kolom `pengajuan_jadwal.rincian`, sehingga tetap dapat dilihat setelah pengajuan disetujui, ditolak, atau dibatalkan, walau jadwalnya kemudian berubah.
- Ketua Program Studi: halaman tinjau pada daftar pengajuan.
- Admin: tautan **Lihat** pada daftar pengajuan di Publikasi Jadwal (`admin.publikasi.pengajuan`, hanya baca).
- Pengajuan dari 10D-1 yang dibuat sebelum kolom ini ada tidak memiliki salinan; yang masih menunggu memakai jadwal terikatnya, yang sudah diputuskan menampilkan keterangan bahwa rincian tidak tersimpan.

Migrasi: `2026_12_12_100001_tambah_rincian_pada_pengajuan.php`. Tes: `tests/Feature/Tahap10D/PengajuanNotifikasiTest.php` (12 tes).
