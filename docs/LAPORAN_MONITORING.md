# Laporan Monitoring Pimpinan (Tahap 10F)

Menu: Pimpinan > Laporan Monitoring (`pimpinan.laporan.index`). Hanya baca; unduhan Excel (`.ekspor`) dan PDF (`.pdf`).

## Isi
1. **Beban SKS dosen**: jumlah dosen berbeban lebih, kurang, dan sesuai; daftar dosen yang menyimpang (selisih = total SKS - SKS wajib). Sumber: `RekapSksService`.
2. **Pemakaian ruangan**: setiap ruangan aktif (termasuk yang belum dipakai), jumlah sesi, jam per pekan, dan persentase terhadap Senin-Sabtu 07.00-18.30 (690 menit x 6 hari).
3. **Belum terjadwal**: penugasan (mata kuliah) dan kelas tanpa jadwal pada status yang sedang ditampilkan.
4. **Status pengajuan**: jumlah menunggu, disetujui, ditolak, dibatalkan, dan 10 pengajuan terakhir periode itu.

## Pilihan tampilan
Sama seperti 10E-1: bawaan hanya jadwal Dipublikasikan; pimpinan dapat memilih Dalam peninjauan atau keduanya (diberi penanda BELUM RESMI, juga pada nama berkas dan lembar unduhan). Draf tidak pernah dihitung. Akibatnya, mata kuliah yang baru berstatus draf muncul di "Belum terjadwal".

## Keterbatasan
- Persentase ruangan memakai jendela tetap 07.00-18.30; ketersediaan khusus ruangan tidak mengurangi pembaginya.
- Jadwal tanpa ruangan tidak masuk pemakaian ruangan.
- PDF tanpa blok tanda tangan (laporan internal pemantauan).

# Notifikasi Pimpinan (Tahap 10G)

Saat jadwal dipublikasikan atau publikasinya dicabut, semua akun pimpinan aktif menerima satu notifikasi ringkas (jumlah jadwal, semester yang terkena, periode). Berlaku untuk publikasi massal maupun perubahan status satu jadwal, karena keduanya lewat `NotifikasiService::jadwalBerubah`.

- Terbit: membuka Jadwal Dosen pimpinan. Cabut: membuka Laporan Monitoring.
- Persetujuan Kaprodi tidak memicu notifikasi ini (sudah punya notifikasi pengajuan sendiri).
- Hanya lewat lonceng notifikasi; email menunggu Tahap 11.
- Jadwal yang gagal terbit (bentrok) tidak dihitung.
