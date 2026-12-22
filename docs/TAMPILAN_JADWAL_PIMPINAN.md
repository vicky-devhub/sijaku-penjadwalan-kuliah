# Tampilan Jadwal untuk Pimpinan (Tahap 10E-1)

Pimpinan dapat memilih jadwal mana yang ditampilkan agar bisa memberi saran sebelum jadwal terbit.

| Pilihan (`?tampil=`) | Status yang tampil | Keterangan |
|---|---|---|
| `resmi` (bawaan) | Published | sama dengan yang dilihat dosen dan mahasiswa |
| `peninjauan` | Under Review, Approved | jadwal yang sudah diajukan ke Ketua Program Studi |
| `semua` | Published, Under Review, Approved | gabungan |

**Draf tidak pernah ditampilkan** ke pimpinan mana pun. Nilai `tampil` yang tidak dikenal jatuh ke bawaan (Kalender dan Dashboard) atau ditolak validasi (Jadwal Dosen dan Rekap SKS).
Pilihan didefinisikan di `App\Support\TampilanJadwalPimpinan`. Data diambil langsung dari database, sehingga ikut berubah saat admin memperbaiki jadwal.

## Halaman yang terpengaruh
- **Jadwal Dosen**: kotak pilihan, banner BELUM RESMI, kolom Status (tampilan semua dosen) atau lencana status (satu dosen).
- **Kalender Jadwal**: kotak pilihan, banner, blok jadwal belum terbit berbingkai kuning putus-putus dengan label status.
- **Rekap SKS Dosen**: pimpinan kini memakai pilihan yang sama (bukan filter status admin), sehingga draf tidak lagi ikut terhitung. Admin tidak berubah.
- **Dashboard**: kotak pilihan; jumlah jadwal, dosen mengajar, beban SKS lebih dan kurang mengikuti pilihan. "Belum terjadwal" tetap menghitung penugasan yang belum punya jadwal sama sekali.

## Unduhan
Bila pilihan memuat jadwal belum terbit:
- Nama berkas diberi `-belum-resmi` (mis. `jadwal-dosen-belum-resmi-2026-2027-ganjil.xlsx`).
- Excel Jadwal Dosen: nama lembar "Jadwal Dosen BELUM RESMI" dan kolom STATUS. PDF: kotak peringatan di bawah kop.
- Excel Rekap SKS: subjudul diberi "(BELUM RESMI)".
Unduhan bawaan (hanya published) tidak berubah.

Tes: `tests/Feature/Tahap10E/TampilanJadwalPimpinanTest.php` (20 tes).

---

# PDF Rekap SKS Dosen (Tahap 10E-2)
Tombol **Unduh PDF** di halaman Rekap SKS Dosen (admin: `admin.rekap-sks.pdf`, pimpinan: `pimpinan.rekap-sks.pdf`), di samping Unduh Excel.
- A4 landscape dengan kop institusi, judul dan subjudul periode, tabel 14 kolom yang sama dengan Excel (satu blok per dosen dengan baris TOTAL, kolom Total SKS dan Beban Lebih), ringkasan di bawah tabel, serta tanda tangan Dekan dan Ketua Program Studi (nama dan NIDN dari Pengaturan > Pejabat).
- Dosen dikelompokkan dengan baris label (Dosen Tetap Prodi, Dosen Tetap di Luar Prodi, Dosen Luar Biasa; nomor urut mulai dari 1 pada tiap kelompok), sama seperti Excel.
- Mengikuti filter halaman: admin dengan filter status dan "semua dosen", pimpinan dengan pilihan tampilan (Dipublikasikan, Dalam peninjauan, atau keduanya). Bila memuat jadwal belum terbit, PDF diberi kotak peringatan BELUM RESMI dan nama berkas `rekap-sks-dosen-belum-resmi-...pdf`.
- Pengunduhan dicatat di log aktivitas ("Mengekspor PDF Rekap SKS Dosen ...").

Tes: `tests/Feature/Tahap10E/RekapSksPdfTest.php` (10 tes).
