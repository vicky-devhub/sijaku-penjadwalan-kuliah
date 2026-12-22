# Pimpinan yang Juga Dosen (Tahap 10H)

Satu akun pimpinan dapat ditautkan ke satu data dosen lewat kolom `dosen.user_id` (sama dengan tautan akun dosen biasa; sudah unik). Pimpinan yang mengajar tidak perlu dua akun.

## Cara menautkan (admin)
Admin > Akun Pimpinan > Tambah/Ubah > "Tautkan ke data dosen". Pilihan memuat dosen yang belum punya akun, yang sudah tertaut ke akun itu, dan dosen yang punya akun dosen biasa (diberi keterangan). Pada kasus terakhir, akun dosen lama **dinonaktifkan** (tidak dihapus, tetapi tidak lagi tertaut ke dosen sehingga tidak tampil di Admin > Dosen) agar tidak ada dua akun untuk satu orang. Dosen yang tertaut ke pimpinan lain tidak ditawarkan. Mengosongkan pilihan melepas tautan.

## Efek
- Menu **Jadwal Mengajar Saya** muncul untuk pimpinan tertaut (hanya baca, hanya jadwal Dipublikasikan, filter hari). Tanpa tautan: menu tersembunyi dan rute 403.
- Notifikasi jadwal terbit/dicabut: satu notifikasi gabungan (pimpinan), dengan catatan jumlah jadwal mengajarnya sendiri; tidak ada notifikasi dosen terpisah. Notifikasi terbit membuka Jadwal Mengajar Saya.
- Peran tidak berubah: pimpinan tetap pimpinan (hanya baca, tanpa pengumuman dan dashboard dosen).

## Pengaman
- Mengubah data dosen di Admin > Dosen tidak mengubah nama, username, sandi, atau status akun pimpinan yang tertaut.
- Menghapus data dosen tertaut tidak menghapus akun pimpinan; menghapus akun pimpinan hanya melepas tautan.
- Rekap SKS dan Jadwal Dosen memakai data dosen seperti biasa, sehingga beban mengajar pimpinan tetap tercatat.
