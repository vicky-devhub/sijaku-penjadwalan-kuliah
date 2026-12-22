<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Dosen;
use App\Models\Jadwal;
use App\Models\Kelas;
use App\Models\Mahasiswa;
use App\Models\MataKuliah;
use App\Models\Penugasan;
use App\Models\Ruangan;
use App\Models\TahunAkademik;
use App\Services\ConflictDetectionService;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function index(ConflictDetectionService $deteksi)
    {
        $ta   = TahunAkademik::aktif();
        $idTa = $ta?->id;

        $kelasPerSemester = $idTa
            ? Kelas::query()
                ->join('semester', 'semester.id', '=', 'kelas.semester_id')
                ->where('semester.tahun_akademik_id', $idTa)
                ->groupBy('semester.angka')
                ->orderBy('semester.angka')
                ->selectRaw('semester.angka as angka, count(kelas.id) as jumlah')
                ->pluck('jumlah', 'angka')
            : collect();

        $statistik = [
            ['label' => 'Dosen',           'nilai' => Dosen::count(),      'rute' => 'admin.dosen.index'],
            ['label' => 'Mahasiswa',       'nilai' => Mahasiswa::count(),  'rute' => 'admin.mahasiswa.index'],
            ['label' => 'Mata Kuliah',     'nilai' => MataKuliah::count(), 'rute' => 'admin.mata-kuliah.index'],
            ['label' => 'Ruangan Aktif',   'nilai' => Ruangan::where('is_aktif', true)->count(), 'rute' => 'admin.ruangan.index'],
            ['label' => 'Kelas (periode aktif)', 'nilai' => $kelasPerSemester->sum(), 'rute' => 'admin.kelas.index'],
            ['label' => 'Penugasan (periode aktif)', 'nilai' => $idTa ? Penugasan::where('tahun_akademik_id', $idTa)->count() : 0, 'rute' => 'admin.penugasan.index'],
            ['label' => 'Jadwal Resmi (periode aktif)', 'nilai' => $idTa ? Jadwal::whereNull('simulasi_id')->where('tahun_akademik_id', $idTa)->count() : 0, 'rute' => 'admin.jadwal.index'],
        ];

        $perluVerifikasi = [
            ['label' => 'Dosen',        'jumlah' => Dosen::where('status_verifikasi', 'perlu_verifikasi')->count(),      'rute' => 'admin.dosen.index'],
            ['label' => 'Mata kuliah',  'jumlah' => MataKuliah::where('status_verifikasi', 'perlu_verifikasi')->count(),  'rute' => 'admin.mata-kuliah.index'],
            ['label' => 'Ruangan',      'jumlah' => Ruangan::where('status_verifikasi', 'perlu_verifikasi')->count(),     'rute' => 'admin.ruangan.index'],
            ['label' => 'Kelas',        'jumlah' => Kelas::where('status_verifikasi', 'perlu_verifikasi')->count(),       'rute' => 'admin.kelas.index'],
        ];

        $peringatan = [
            'dosen_tanpa_akun'       => Dosen::whereNull('user_id')->count(),
            'mahasiswa_tanpa_kelas'  => Mahasiswa::whereNull('kelas_id')->count(),
            'penugasan_belum_dijadwalkan' => $idTa
                ? Penugasan::where('tahun_akademik_id', $idTa)->whereDoesntHave('jadwal', fn ($q) => $q->whereNull('simulasi_id'))->count()
                : 0,
            'jumlah_bentrok' => $idTa ? count($deteksi->pindaiSemua($idTa)) : 0,
        ];

        return view('dashboard.admin', [
            'ta'               => $ta,
            'statistik'        => $statistik,
            'perluVerifikasi'  => $perluVerifikasi,
            'kelasPerSemester' => $kelasPerSemester,
            'peringatan'       => $peringatan,
            'aktivitas'        => ActivityLog::with('user')->latest('id')->limit(8)->get(),
            'namaDatabase'     => DB::connection()->getDatabaseName(),
        ]);
    }
}
