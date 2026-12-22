<?php

return [
    /*
     * Peran yang menerima saran bertujuan 'admin' (Admin Program Studi): notifikasi, kotak masuk, hak membalas.
     */
    'penerima' => ['admin'],

    /*
     * Jabatan pimpinan yang dapat dipilih sebagai tujuan saran. Penerimanya adalah akun pimpinan aktif
     * dengan jabatan tersebut; mereka mendapat menu "Saran Masuk". Tulisan harus sama dengan daftar 'jabatan'.
     */
    'jabatan_penerima' => ['Ketua Program Studi', 'Direktur Akademik', 'Direktur Sistem Informasi'],

    // Seluruh jabatan yang dapat dipilih pada Akun Pimpinan
    'jabatan' => ['Wakil Rektor Bidang Akademik', 'Dekan', 'Ketua Program Studi', 'Direktur Akademik', 'Direktur Sistem Informasi'],

    // Nama tujuan 'admin' yang dilihat pimpinan
    'label_admin' => 'Admin Program Studi',
];
