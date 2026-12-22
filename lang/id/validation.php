<?php

return [
    'accepted'        => ':attribute harus disetujui.',
    'alpha_dash'      => ':attribute hanya boleh berisi huruf, angka, strip, dan garis bawah.',
    'array'           => ':attribute harus berupa daftar.',
    'after_or_equal'  => ':attribute harus sama dengan atau setelah :date.',
    'between'         => [
        'numeric' => ':attribute harus di antara :min dan :max.',
        'string'  => ':attribute harus di antara :min dan :max karakter.',
    ],
    'boolean'         => ':attribute harus bernilai benar atau salah.',
    'confirmed'       => 'Konfirmasi :attribute tidak cocok.',
    'current_password' => 'Password saat ini salah.',
    'date'            => ':attribute bukan tanggal yang valid.',
    'digits_between'  => ':attribute harus berupa angka sepanjang :min sampai :max digit.',
    'email'           => ':attribute harus berupa alamat email yang valid.',
    'exists'          => ':attribute yang dipilih tidak valid.',
    'in'              => ':attribute yang dipilih tidak valid.',
    'integer'         => ':attribute harus berupa bilangan bulat.',
    'max'             => [
        'numeric' => ':attribute tidak boleh lebih dari :max.',
        'string'  => ':attribute tidak boleh lebih dari :max karakter.',
    ],
    'min'             => [
        'numeric' => ':attribute minimal :min.',
        'string'  => ':attribute minimal :min karakter.',
    ],
    'numeric'         => ':attribute harus berupa angka.',
    'regex'           => 'Format :attribute tidak valid.',
    'required'        => ':attribute wajib diisi.',
    'required_if'     => ':attribute wajib diisi.',
    'string'          => ':attribute harus berupa teks.',
    'unique'          => ':attribute sudah dipakai.',

    'custom' => [],

    'attributes' => [
        'kode' => 'Kode', 'nama' => 'Nama', 'nama_lengkap' => 'Nama lengkap', 'periode' => 'Periode',
        'tanggal_mulai' => 'Tanggal mulai', 'tanggal_selesai' => 'Tanggal selesai',
        'tahun_akademik_id' => 'Tahun akademik', 'angka' => 'Angka semester', 'semester_id' => 'Semester',
        'jenis' => 'Jenis', 'kapasitas' => 'Kapasitas', 'status_verifikasi' => 'Status verifikasi',
        'nidn' => 'NIDN', 'nim' => 'NIM', 'email' => 'Email', 'no_hp' => 'No. HP', 'catatan' => 'Catatan',
        'sks' => 'SKS', 'jenis_ruangan' => 'Jenis ruangan', 'agama_khusus' => 'Agama khusus', 'agama' => 'Agama',
        'tipe' => 'Tipe', 'konsentrasi' => 'Konsentrasi', 'kelompok' => 'Kelompok', 'jumlah_mhs' => 'Jumlah mahasiswa',
        'ruang_tetap_id' => 'Ruang tetap', 'kelas_id' => 'Kelas', 'angkatan' => 'Angkatan',
        'kelas_tambahan' => 'Kelas tambahan', 'kelas_tambahan.*' => 'Kelas tambahan',
        'username' => 'Username', 'password' => 'Password', 'current_password' => 'Password saat ini',
    ],
];
