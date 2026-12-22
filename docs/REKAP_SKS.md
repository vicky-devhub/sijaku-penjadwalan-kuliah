# Rekap SKS Dosen (Tahap 10B-3a)

Menu: Administrasi > Rekap SKS Dosen. Pilih tahun akademik, lihat pratinjau, lalu **Unduh Excel**.

## Sumber data
- Jadwal resmi (bukan simulasi) pada tahun akademik terpilih. Tanpa filter status, versi lama (revised/archived) tidak ikut.
- Beban tambahan dosen (lihat di bawah).
- Satu baris = satu penugasan. Kelas digabung pada kolom KELAS; JUMLAH PESERTA = jumlah mahasiswa seluruh kelas; SKS MK = SKS efektif penugasan (dihitung sekali walau kelas gabungan).
- Kolom PRODI untuk baris jadwal = nama program studi di Pengaturan (huruf besar).

## Kolom (sama dengan berkas REKAP SKS DOSEN INFORMATIKA)
NO, NAMA DOSEN, KUALIFIKASI, STATUS (kode status kepegawaian), JABATAN FUNGSIONAL, JABATAN STRUKTURAL, SKS WAJIB, MATA KULIAH YANG DIAMPUH, KELAS, JUMLAH PESERTA, SKS MK, PRODI, TOTAL SKS, BEBAN LEBIH.
Satu blok per dosen dengan baris TOTAL. TOTAL SKS dan BEBAN LEBIH berupa rumus Excel (`=K..` dan `=M..-G..`); beban lebih bisa negatif. Dosen dikelompokkan menurut kategori (lihat di bawah), lalu diurutkan menurut nama tanpa gelar.

## Pengelompokan per kategori (Tahap 10B-4)
Urutan: **Dosen Tetap Prodi**, **Dosen Tetap di Luar Prodi**, **Dosen Luar Biasa**, lalu dosen yang kategorinya belum diisi.
- Di awal tiap kelompok ada satu baris label (di Excel digabung kolom A sampai N, tebal, berlatar biru muda; di halaman berupa baris judul kelompok).
- Nomor urut dimulai dari 1 lagi di setiap kelompok.
- Label hanya muncul untuk kelompok yang punya dosen. Bila belum ada satu pun dosen yang berkategori, tidak ada label sama sekali (tata letak sama seperti sebelumnya).
- Kategori diisi pada Data Dosen (atau lewat filter "Kategori belum diisi").

## Beban tambahan
Untuk mengajar di prodi lain atau mata kuliah di luar jadwal sistem. Diisi pada halaman detail dosen (bagian "Beban mengajar di luar jadwal prodi"): tahun akademik, mata kuliah, kelas dan peserta (opsional), SKS, prodi. Dosen yang masih punya beban tambahan tidak bisa dihapus.

## Peringatan di halaman
- Jadwal yang penugasannya belum punya dosen tidak masuk rekap.
- Kelas yang jumlah mahasiswanya belum diisi membuat kolom JUMLAH PESERTA kosong atau kurang.
