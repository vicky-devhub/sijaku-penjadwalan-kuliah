<?php

/**
 * Menu sidebar per role. Item tanpa 'route' (atau route belum terdaftar)
 * tampil abu-abu dengan label "Segera" sampai halamannya dibuat pada tahap berikutnya.
 */
return [

    'admin' => [
        ['judul' => 'Utama', 'item' => [
            ['label' => 'Dashboard', 'route' => 'admin.dashboard'],
        ]],
        ['judul' => 'Data Master', 'item' => [
            ['label' => 'Data Mahasiswa',  'route' => 'admin.mahasiswa.index'],
            ['label' => 'Pindah Kelas', 'route' => 'admin.pindah-kelas.index', 'ikon' => 'ubah'],
            ['label' => 'Data Dosen',      'route' => 'admin.dosen.index'],
            ['label' => 'Data Mata Kuliah', 'route' => 'admin.mata-kuliah.index'],
            ['label' => 'Data Kelas',      'route' => 'admin.kelas.index'],
            ['label' => 'Data Semester',   'route' => 'admin.semester.index'],
            ['label' => 'Data Ruangan',    'route' => 'admin.ruangan.index'],
            ['label' => 'Tahun Akademik',  'route' => 'admin.tahun-akademik.index'],
        ]],
        ['judul' => 'Penjadwalan', 'item' => [
            ['label' => 'Penugasan',             'route' => 'admin.penugasan.index'],
            ['label' => 'Jadwal Manual',         'route' => 'admin.jadwal.index'],
            ['label' => 'Kalender Jadwal',       'route' => 'admin.kalender.index'],
            ['label' => 'Penjadwalan Otomatis',  'route' => 'admin.otomatis.index'],
            ['label' => 'Simulasi Jadwal',       'route' => 'admin.simulasi.index'],
            ['label' => 'Deteksi Bentrok',       'route' => 'admin.bentrok.index'],
            ['label' => 'Ketersediaan',          'route' => 'admin.ketersediaan.index'],
            ['label' => 'Publikasi Jadwal',      'route' => 'admin.publikasi.index'],
        ]],
        ['judul' => 'Administrasi', 'item' => [
            ['label' => 'Import dan Export',   'route' => 'admin.impor-ekspor.index'],
            ['label' => 'Rekap SKS Dosen',     'route' => 'admin.rekap-sks.index'],
            ['label' => 'Pengumuman',          'route' => 'admin.pengumuman.index'],
            ['label' => 'Saran Pimpinan',      'route' => 'admin.saran.index'],
            ['label' => 'Akun Pimpinan',       'route' => 'admin.pimpinan.index'],
            ['label' => 'Riwayat Aktivitas',   'route' => 'admin.aktivitas.index'],
            // Item dengan 'anak' tampil sebagai grup yang dapat dibuka; setiap anak memuat 'route' dan 'param' (parameter rute).
            ['label' => 'Pengaturan', 'route' => 'admin.pengaturan.index', 'anak' => [
                ['label' => 'Identitas Sistem dan Logo',  'route' => 'admin.pengaturan.bagian', 'param' => ['bagian' => 'identitas']],
                ['label' => 'Institusi dan Tanda Tangan', 'route' => 'admin.pengaturan.bagian', 'param' => ['bagian' => 'institusi']],
                ['label' => 'Aturan Jadwal',              'route' => 'admin.pengaturan.bagian', 'param' => ['bagian' => 'jadwal']],
                ['label' => 'SKS Wajib Dosen',            'route' => 'admin.pengaturan.bagian', 'param' => ['bagian' => 'sks']],
                ['label' => 'Masa Simpan Data',           'route' => 'admin.pengaturan.bagian', 'param' => ['bagian' => 'retensi']],
            ]],
        ]],
    ],

    'dosen' => [
        ['judul' => 'Utama', 'item' => [
            ['label' => 'Dashboard',        'route' => 'dosen.dashboard'],
            ['label' => 'Jadwal Mengajar',  'route' => 'dosen.jadwal.index'],
            ['label' => 'Pengumuman',       'route' => 'dosen.pengumuman.index'],
        ]],
    ],

    // Pimpinan (Wakil Rektor Bidang Akademik, Dekan): hanya baca, kecuali Saran. Item tanpa rute tampil "Segera".
    'pimpinan' => [
        ['judul' => 'Utama', 'item' => [
            ['label' => 'Dashboard',        'route' => 'pimpinan.dashboard'],
            ['label' => 'Rekap SKS Dosen',  'route' => 'pimpinan.rekap-sks.index'],
            ['label' => 'Jadwal Dosen',     'route' => 'pimpinan.jadwal-dosen.index'],
            ['label' => 'Jadwal Mengajar Saya', 'route' => 'pimpinan.jadwal-saya.index', 'tertaut' => true],
            ['label' => 'Kalender Jadwal',  'route' => 'pimpinan.kalender.index'],
            ['label' => 'Laporan Monitoring', 'route' => 'pimpinan.laporan.index'],
            ['label' => 'Saran',            'route' => 'pimpinan.saran.index'],
            // Hanya untuk pimpinan berjabatan penerima saran (lihat config/saran.php)
            ['label' => 'Saran Masuk',      'route' => 'pimpinan.saran-masuk.index', 'penerima' => true],
            // Hanya untuk pimpinan berjabatan penyetuju jadwal (lihat config/persetujuan.php)
            ['label' => 'Persetujuan Jadwal', 'route' => 'pimpinan.pengajuan.index', 'penyetuju' => true],
        ]],
    ],

    'mahasiswa' => [
        ['judul' => 'Utama', 'item' => [
            ['label' => 'Dashboard',      'route' => 'mahasiswa.dashboard'],
            ['label' => 'Jadwal Kuliah',  'route' => 'mahasiswa.jadwal.index'],
            ['label' => 'Pengumuman',     'route' => 'mahasiswa.pengumuman.index'],
        ]],
    ],

];
