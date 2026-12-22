# Periode, riwayat kelas, dan pindah kelas massal

## Masalah
Kelas milik satu semester, semester milik satu tahun akademik. Sebelumnya mahasiswa hanya punya satu kolom
`kelas_id` (ditambah tabel kelas tambahan), sehingga mengganti kelas ke periode baru menimpa kelas lama dan
mahasiswa tidak dapat lagi melihat jadwal periode sebelumnya.

## Rancangan
- Tabel `mahasiswa_kelas_periode` (mahasiswa, tahun akademik, kelas, jenis utama/tambahan) menyimpan kelas
  mahasiswa pada setiap periode. `mahasiswa.kelas_id` dan kelas tambahan tetap menunjuk kelas SAAT INI.
- `Mahasiswa::sinkronRiwayatKelas()` menulis ulang catatan hanya untuk periode yang kelasnya ada saat ini.
  Catatan periode lain dibiarkan, itulah riwayatnya. Dipanggil saat tambah/ubah mahasiswa, impor, dan pindah kelas massal.
- Migrasi mengisi awal tabel dari kelas yang sekarang tercatat.
- `JadwalPenggunaService::untukMahasiswa()` dan `untukDosen()` menerima periode (bawaan: periode aktif).
  Hanya jadwal resmi berstatus published yang tampil, termasuk pada periode lama.
- Mahasiswa memilih periode yang pernah punya kelasnya; dosen memilih periode yang punya jadwal terbit miliknya.
  Periode di luar pilihan diabaikan dan kembali ke periode aktif. Periode lama bersifat hanya-baca.
- Dashboard tetap menampilkan periode aktif.

## Pindah kelas massal (admin, menu Data Master > Pindah Kelas)
Pilih kelas asal, centang mahasiswa, pilih kelas tujuan (harus milik periode aktif). Hanya mahasiswa yang masih
berkelas utama = kelas asal yang dipindahkan. Opsi mengosongkan kelas tambahan dari periode lama (bawaan: ya).
Tindakan dicatat pada riwayat aktivitas. Kelas lama tetap tercatat di riwayat kelas.

## Alur saat periode baru
1. Buat kelas periode baru (Data Kelas) dan aktifkan tahun akademik baru.
2. Pindah Kelas: pindahkan mahasiswa per kelas asal.
3. Mahasiswa dengan kelas berbeda (sesuai KRS) diubah satu per satu lewat Data Mahasiswa.
