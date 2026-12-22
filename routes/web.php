<?php

use App\Http\Controllers\Admin;
use App\Http\Controllers\Dosen;
use App\Http\Controllers\Mahasiswa;
use App\Http\Controllers\NotifikasiController;
use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect()->route('login'));

// Tahap 10: logo institusi dan gambar latar halaman masuk (publik; dipakai halaman masuk)
Route::get('/logo', [\App\Http\Controllers\LogoController::class, 'logo'])->name('logo');
Route::get('/latar-login', [\App\Http\Controllers\LogoController::class, 'latar'])->name('latar-login');

// Setelah login, arahkan sesuai role
Route::get('/dashboard', function () {
    return match (auth()->user()->role?->nama) {
        'admin'     => redirect()->route('admin.dashboard'),
        'dosen'     => redirect()->route('dosen.dashboard'),
        'mahasiswa' => redirect()->route('mahasiswa.dashboard'),
        'pimpinan'  => redirect()->route('pimpinan.dashboard'),
        default     => abort(403, 'Akun belum memiliki role.'),
    };
})->middleware('auth')->name('dashboard');

Route::middleware('auth')->group(function () {
    Route::get('/profil', [ProfileController::class, 'edit'])->name('profile.edit');

    // Tahap 8: notifikasi milik pengguna yang login (semua peran)
    Route::get('/notifikasi', [NotifikasiController::class, 'index'])->name('notifikasi.index');
    Route::post('/notifikasi/baca-semua', [NotifikasiController::class, 'bacaSemua'])->name('notifikasi.baca-semua');
    Route::post('/notifikasi/{id}/buka', [NotifikasiController::class, 'buka'])->where('id', '[0-9a-fA-F-]{36}')->name('notifikasi.buka');
});

// ---- Area Admin (dilindungi middleware 'role') ----
Route::middleware(['auth', 'role:admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/dashboard', [Admin\DashboardController::class, 'index'])->name('dashboard');

    // Tahap 2: data master
    Route::resource('tahun-akademik', Admin\TahunAkademikController::class)
        ->parameters(['tahun-akademik' => 'tahunAkademik'])->except('show');
    Route::patch('tahun-akademik/{tahunAkademik}/aktifkan', [Admin\TahunAkademikController::class, 'aktifkan'])->name('tahun-akademik.aktifkan');

    Route::resource('semester', Admin\SemesterController::class)
        ->parameters(['semester' => 'semester'])->except('show');

    Route::resource('ruangan', Admin\RuanganController::class)->parameters(['ruangan' => 'ruangan']);
    Route::patch('ruangan/{ruangan}/verifikasi', [Admin\RuanganController::class, 'verifikasi'])->name('ruangan.verifikasi');

    Route::resource('dosen', Admin\DosenController::class)->parameters(['dosen' => 'dosen']);
    Route::patch('dosen/{dosen}/verifikasi', [Admin\DosenController::class, 'verifikasi'])->name('dosen.verifikasi');

    Route::resource('mata-kuliah', Admin\MataKuliahController::class)->parameters(['mata-kuliah' => 'mataKuliah']);
    Route::patch('mata-kuliah/{mataKuliah}/verifikasi', [Admin\MataKuliahController::class, 'verifikasi'])->name('mata-kuliah.verifikasi');

    Route::resource('kelas', Admin\KelasController::class)->parameters(['kelas' => 'kelas']);
    Route::patch('kelas/{kelas}/verifikasi', [Admin\KelasController::class, 'verifikasi'])->name('kelas.verifikasi');

    Route::resource('mahasiswa', Admin\MahasiswaController::class)->parameters(['mahasiswa' => 'mahasiswa']);

    // Tahap 3: penjadwalan manual
    Route::resource('penugasan', Admin\PenugasanController::class)->parameters(['penugasan' => 'penugasan'])->except('show');
    Route::patch('penugasan/{penugasan}/verifikasi', [Admin\PenugasanController::class, 'verifikasi'])->name('penugasan.verifikasi');

    Route::post('jadwal/cek', [Admin\JadwalController::class, 'cek'])->name('jadwal.cek');
    Route::resource('jadwal', Admin\JadwalController::class)->parameters(['jadwal' => 'jadwal'])->except('show');
    Route::patch('jadwal/{jadwal}/kunci', [Admin\JadwalController::class, 'kunci'])->name('jadwal.kunci');
    Route::patch('jadwal/{jadwal}/status', [Admin\JadwalController::class, 'status'])->name('jadwal.status');

    Route::get('kalender', [Admin\KalenderController::class, 'index'])->name('kalender.index');
    Route::get('bentrok', [Admin\BentrokController::class, 'index'])->name('bentrok.index');

    // Tahap 4: penjadwalan otomatis
    Route::get('penjadwalan-otomatis', [Admin\OtomatisController::class, 'index'])->name('otomatis.index');
    Route::post('penjadwalan-otomatis/pratinjau', [Admin\OtomatisController::class, 'pratinjau'])->name('otomatis.pratinjau');
    Route::post('penjadwalan-otomatis/terapkan', [Admin\OtomatisController::class, 'terapkan'])->name('otomatis.terapkan');

    // Tahap 5: simulasi, validasi, optimasi
    Route::get('simulasi', [Admin\SimulasiController::class, 'index'])->name('simulasi.index');
    Route::post('simulasi', [Admin\SimulasiController::class, 'store'])->name('simulasi.store');
    Route::get('simulasi/bandingkan', [Admin\SimulasiController::class, 'bandingkan'])->name('simulasi.bandingkan');
    Route::get('simulasi/{simulasi}', [Admin\SimulasiController::class, 'show'])->name('simulasi.show');
    Route::post('simulasi/{simulasi}/optimalkan', [Admin\SimulasiController::class, 'optimalkan'])->name('simulasi.optimalkan');
    Route::post('simulasi/{simulasi}/terapkan', [Admin\SimulasiController::class, 'terapkan'])->name('simulasi.terapkan');
    Route::patch('simulasi/{simulasi}/arsip', [Admin\SimulasiController::class, 'arsip'])->name('simulasi.arsip');
    Route::delete('simulasi/{simulasi}', [Admin\SimulasiController::class, 'destroy'])->name('simulasi.destroy');

    // Tahap 7: impor/ekspor, publikasi, ketersediaan
    Route::get('impor-ekspor', [Admin\ImporEksporController::class, 'index'])->name('impor-ekspor.index');
    Route::get('impor-ekspor/ekspor', [Admin\ImporEksporController::class, 'ekspor'])->name('impor-ekspor.ekspor');
    Route::get('impor-ekspor/templat', [Admin\ImporEksporController::class, 'templat'])->name('impor-ekspor.templat');
    Route::post('impor-ekspor/pratinjau', [Admin\ImporEksporController::class, 'pratinjau'])->name('impor-ekspor.pratinjau');
    Route::post('impor-ekspor/simpan', [Admin\ImporEksporController::class, 'simpan'])->name('impor-ekspor.simpan');

    // Impor data mahasiswa (rute 'impor-mahasiswa' sengaja terpisah dari resource 'mahasiswa/{mahasiswa}')
    Route::get('impor-mahasiswa', [Admin\ImporMahasiswaController::class, 'index'])->name('impor-mahasiswa.index');
    Route::get('impor-mahasiswa/templat', [Admin\ImporMahasiswaController::class, 'templat'])->name('impor-mahasiswa.templat');
    Route::post('impor-mahasiswa/pratinjau', [Admin\ImporMahasiswaController::class, 'pratinjau'])->name('impor-mahasiswa.pratinjau');
    Route::post('impor-mahasiswa/simpan', [Admin\ImporMahasiswaController::class, 'simpan'])->name('impor-mahasiswa.simpan');

    // Pindah kelas banyak mahasiswa saat periode baru dimulai
    Route::get('pindah-kelas', [Admin\PindahKelasController::class, 'index'])->name('pindah-kelas.index');
    Route::post('pindah-kelas', [Admin\PindahKelasController::class, 'proses'])->name('pindah-kelas.proses');

    Route::get('publikasi', [Admin\PublikasiController::class, 'index'])->name('publikasi.index');
    Route::post('publikasi', [Admin\PublikasiController::class, 'proses'])->name('publikasi.proses');
    // 10D-1: pengajuan persetujuan ke Ketua Program Studi
    Route::post('publikasi/ajukan', [Admin\PublikasiController::class, 'ajukan'])->name('publikasi.ajukan');
    Route::get('publikasi/pengajuan/{pengajuan}', [Admin\PublikasiController::class, 'pengajuan'])->whereNumber('pengajuan')->name('publikasi.pengajuan');
    Route::patch('publikasi/pengajuan/{pengajuan}/batal', [Admin\PublikasiController::class, 'batal'])->whereNumber('pengajuan')->name('publikasi.batal');

    Route::get('ketersediaan', [Admin\KetersediaanController::class, 'index'])->name('ketersediaan.index');
    // Tahap 8: pengumuman dan riwayat aktivitas
    Route::resource('pengumuman', Admin\PengumumanController::class)->parameters(['pengumuman' => 'pengumuman'])->except('show');
    Route::patch('pengumuman/{pengumuman}/terbitkan', [Admin\PengumumanController::class, 'terbitkan'])->name('pengumuman.terbitkan');
    Route::patch('pengumuman/{pengumuman}/tarik', [Admin\PengumumanController::class, 'tarik'])->name('pengumuman.tarik');
    Route::get('aktivitas', [Admin\AktivitasController::class, 'index'])->name('aktivitas.index');

    // Tahap 10: pengaturan institusi, aturan jadwal, masa simpan data
    Route::get('pengaturan', [Admin\PengaturanController::class, 'index'])->name('pengaturan.index');
    // Tahap 10B-2: daftar jabatan struktural dan SKS wajibnya (tampil di halaman Pengaturan > SKS Wajib Dosen)
    Route::post('pengaturan/sks/jabatan', [Admin\JabatanStrukturalController::class, 'store'])->name('jabatan.store');
    Route::put('pengaturan/sks/jabatan/{jabatan}', [Admin\JabatanStrukturalController::class, 'update'])->name('jabatan.update');
    Route::delete('pengaturan/sks/jabatan/{jabatan}', [Admin\JabatanStrukturalController::class, 'destroy'])->name('jabatan.destroy');
    Route::get('pengaturan/{bagian}', [Admin\PengaturanController::class, 'tampil'])->name('pengaturan.bagian');   // identitas | institusi | jadwal | sks | retensi
    Route::put('pengaturan/{bagian}', [Admin\PengaturanController::class, 'update'])->name('pengaturan.update');

    // Tahap 10B-3b: impor data dosen (rute 'impor-dosen' terpisah dari resource 'dosen/{dosen}')
    Route::get('impor-dosen', [Admin\ImporDosenController::class, 'index'])->name('impor-dosen.index');
    Route::get('impor-dosen/templat', [Admin\ImporDosenController::class, 'templat'])->name('impor-dosen.templat');
    Route::post('impor-dosen/pratinjau', [Admin\ImporDosenController::class, 'pratinjau'])->name('impor-dosen.pratinjau');
    Route::post('impor-dosen/simpan', [Admin\ImporDosenController::class, 'simpan'])->name('impor-dosen.simpan');

    // Tahap 10B-3: rekap SKS dosen dan beban tambahan
    Route::get('rekap-sks', [Admin\RekapSksController::class, 'index'])->name('rekap-sks.index');
    Route::get('rekap-sks/ekspor', [Admin\RekapSksController::class, 'ekspor'])->name('rekap-sks.ekspor');
    Route::get('rekap-sks/pdf', [Admin\RekapSksController::class, 'pdf'])->name('rekap-sks.pdf');
    Route::post('dosen/{dosen}/beban-tambahan', [Admin\BebanTambahanController::class, 'store'])->name('beban-tambahan.store');
    Route::delete('beban-tambahan/{beban}', [Admin\BebanTambahanController::class, 'destroy'])->name('beban-tambahan.destroy');

    Route::post('ketersediaan', [Admin\KetersediaanController::class, 'store'])->name('ketersediaan.store');
    Route::delete('ketersediaan/{jenis}/{id}', [Admin\KetersediaanController::class, 'destroy'])->whereIn('jenis', ['dosen', 'ruangan'])->whereNumber('id')->name('ketersediaan.destroy');
});

// Tahap 10C: akun pimpinan dikelola admin
Route::middleware(['auth', 'role:admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::resource('pimpinan', Admin\PimpinanController::class)->except('show')->parameters(['pimpinan' => 'akun']);

    // 10C-3: kotak masuk saran dari pimpinan
    Route::get('saran', [Admin\SaranController::class, 'index'])->name('saran.index');
    Route::get('saran/{saran}', [Admin\SaranController::class, 'show'])->whereNumber('saran')->name('saran.show');
    Route::patch('saran/{saran}/status', [Admin\SaranController::class, 'status'])->whereNumber('saran')->name('saran.status');
    Route::post('saran/{saran}/balasan', [Admin\SaranController::class, 'balas'])->whereNumber('saran')->name('saran.balas');
    Route::delete('saran/{saran}', [Admin\SaranController::class, 'destroy'])->whereNumber('saran')->name('saran.destroy');
});

// Tahap 10C: area pimpinan (Wakil Rektor Bidang Akademik dan Dekan)
Route::middleware(['auth', 'role:pimpinan'])->prefix('pimpinan')->name('pimpinan.')->group(function () {
    Route::get('/dashboard', [\App\Http\Controllers\Pimpinan\DashboardController::class, 'index'])->name('dashboard');

    // 10C-2: hanya baca (GET). Tidak ada rute yang mengubah data.
    Route::get('/rekap-sks', [\App\Http\Controllers\Pimpinan\RekapSksController::class, 'index'])->name('rekap-sks.index');
    Route::get('/rekap-sks/ekspor', [\App\Http\Controllers\Pimpinan\RekapSksController::class, 'ekspor'])->name('rekap-sks.ekspor');
    Route::get('/rekap-sks/pdf', [\App\Http\Controllers\Pimpinan\RekapSksController::class, 'pdf'])->name('rekap-sks.pdf');
    Route::get('/jadwal-dosen', [\App\Http\Controllers\Pimpinan\JadwalDosenController::class, 'index'])->name('jadwal-dosen.index');
    // 10C-4: kalender jadwal (hanya baca)
    Route::get('/kalender', [\App\Http\Controllers\Pimpinan\KalenderController::class, 'index'])->name('kalender.index');
    // 10H: pimpinan yang juga dosen melihat jadwal mengajarnya sendiri (403 bila akun belum ditautkan ke data dosen)
    Route::get('/jadwal-saya', [\App\Http\Controllers\Pimpinan\JadwalSayaController::class, 'index'])->name('jadwal-saya.index');
    // 10F: laporan monitoring (hanya baca, dapat diunduh)
    Route::get('/laporan', [\App\Http\Controllers\Pimpinan\LaporanController::class, 'index'])->name('laporan.index');
    Route::get('/laporan/ekspor', [\App\Http\Controllers\Pimpinan\LaporanController::class, 'ekspor'])->name('laporan.ekspor');
    Route::get('/laporan/pdf', [\App\Http\Controllers\Pimpinan\LaporanController::class, 'pdf'])->name('laporan.pdf');
    // 10C-3: satu-satunya rute pimpinan yang menulis data: mengirim saran
    Route::get('/saran', [\App\Http\Controllers\Pimpinan\SaranController::class, 'index'])->name('saran.index');
    Route::get('/saran/buat', [\App\Http\Controllers\Pimpinan\SaranController::class, 'create'])->name('saran.create');
    Route::post('/saran', [\App\Http\Controllers\Pimpinan\SaranController::class, 'store'])->middleware('throttle:10,1')->name('saran.store');
    Route::get('/saran/{saran}', [\App\Http\Controllers\Pimpinan\SaranController::class, 'show'])->whereNumber('saran')->name('saran.show');

    // 10C-3b: kotak masuk untuk pimpinan berjabatan penerima saran (Ketua Prodi, Direktur Akademik, Direktur Sistem Informasi)
    Route::middleware(\App\Http\Middleware\PenerimaSaran::class)->prefix('saran-masuk')->name('saran-masuk.')->group(function () {
        Route::get('/', [\App\Http\Controllers\Pimpinan\SaranMasukController::class, 'index'])->name('index');
        Route::get('/{saran}', [\App\Http\Controllers\Pimpinan\SaranMasukController::class, 'show'])->whereNumber('saran')->name('show');
        Route::patch('/{saran}/status', [\App\Http\Controllers\Pimpinan\SaranMasukController::class, 'status'])->whereNumber('saran')->name('status');
        Route::post('/{saran}/balasan', [\App\Http\Controllers\Pimpinan\SaranMasukController::class, 'balas'])->whereNumber('saran')->name('balas');
    });

    // 10D-2: persetujuan jadwal oleh pimpinan berjabatan penyetuju (Ketua Program Studi)
    Route::middleware(\App\Http\Middleware\PenyetujuJadwal::class)->prefix('pengajuan')->name('pengajuan.')->group(function () {
        Route::get('/', [\App\Http\Controllers\Pimpinan\PengajuanController::class, 'index'])->name('index');
        Route::get('/{pengajuan}', [\App\Http\Controllers\Pimpinan\PengajuanController::class, 'show'])->whereNumber('pengajuan')->name('show');
        Route::post('/{pengajuan}/setujui', [\App\Http\Controllers\Pimpinan\PengajuanController::class, 'setujui'])->whereNumber('pengajuan')->name('setujui');
        Route::post('/{pengajuan}/tolak', [\App\Http\Controllers\Pimpinan\PengajuanController::class, 'tolak'])->whereNumber('pengajuan')->name('tolak');
    });

    Route::get('/jadwal-dosen/unduh', [\App\Http\Controllers\Pimpinan\JadwalDosenController::class, 'unduh'])->name('jadwal-dosen.unduh');
});

Route::middleware(['auth', 'role:dosen'])->prefix('dosen')->name('dosen.')->group(function () {
    // Tahap 6: jadwal mengajar dan pengumuman
    Route::get('/dashboard', [Dosen\DashboardController::class, 'index'])->name('dashboard');
    Route::get('/jadwal', [Dosen\JadwalController::class, 'index'])->name('jadwal.index');
    Route::get('/pengumuman', [Dosen\PengumumanController::class, 'index'])->name('pengumuman.index');
});

Route::middleware(['auth', 'role:mahasiswa'])->prefix('mahasiswa')->name('mahasiswa.')->group(function () {
    // Tahap 6: jadwal kuliah dan pengumuman
    Route::get('/dashboard', [Mahasiswa\DashboardController::class, 'index'])->name('dashboard');
    Route::get('/jadwal', [Mahasiswa\JadwalController::class, 'index'])->name('jadwal.index');
    Route::get('/pengumuman', [Mahasiswa\PengumumanController::class, 'index'])->name('pengumuman.index');
});

require __DIR__ . '/auth.php';
