<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\MencatatPerubahan;
use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Semester;
use App\Models\TahunAkademik;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SemesterController extends Controller
{
    use MencatatPerubahan;

    public function index(Request $request)
    {
        $idTa = $request->has('tahun_akademik_id')
            ? $request->input('tahun_akademik_id')
            : TahunAkademik::aktif()?->id;

        $daftar = Semester::with('tahunAkademik')->withCount('kelas')
            ->when($idTa, fn ($q) => $q->where('tahun_akademik_id', $idTa))
            ->orderByDesc('tahun_akademik_id')->orderBy('angka')
            ->get();

        return view('admin.semester.index', [
            'daftar'   => $daftar,
            'idTa'     => $idTa,
            'opsiTa'   => $this->opsiTahun(),
        ]);
    }

    public function create()
    {
        return view('admin.semester.form', ['item' => null, 'opsiTa' => $this->opsiTahun()]);
    }

    public function store(Request $request)
    {
        $semester = Semester::create($this->validasi($request));
        ActivityLog::catat('tambah', $semester, "Menambah {$semester->nama} pada tahun akademik {$semester->tahunAkademik->nama_lengkap}");

        return redirect()->route('admin.semester.index')->with('success', 'Semester berhasil ditambahkan.');
    }

    public function edit(Semester $semester)
    {
        return view('admin.semester.form', ['item' => $semester, 'opsiTa' => $this->opsiTahun()]);
    }

    public function update(Request $request, Semester $semester)
    {
        $this->ubahDanCatat($semester, $this->validasi($request, $semester), "Mengubah {$semester->nama}");

        return redirect()->route('admin.semester.index')->with('success', 'Semester berhasil diperbarui.');
    }

    public function destroy(Semester $semester)
    {
        if ($semester->kelas()->exists()) {
            return back()->with('error', 'Tidak dapat dihapus: semester ini masih memiliki kelas.');
        }

        $nama = $semester->nama . ' ' . $semester->tahunAkademik->nama_lengkap;
        $semester->delete();
        ActivityLog::catat('hapus', null, "Menghapus $nama");

        return redirect()->route('admin.semester.index')->with('success', 'Semester berhasil dihapus.');
    }

    private function opsiTahun(): array
    {
        return TahunAkademik::orderByDesc('kode')->orderBy('periode')->get()
            ->mapWithKeys(fn ($t) => [$t->id => $t->nama_lengkap . ($t->is_aktif ? ' (aktif)' : '')])->all();
    }

    private function validasi(Request $request, ?Semester $semester = null): array
    {
        return $request->validate([
            'tahun_akademik_id' => ['required', 'exists:tahun_akademik,id'],
            'angka' => [
                'required', 'integer', 'between:1,8',
                Rule::unique('semester', 'angka')->where('tahun_akademik_id', $request->input('tahun_akademik_id'))->ignore($semester?->id),
            ],
            'nama' => ['required', 'string', 'max:30'],
        ], [
            'angka.unique' => 'Semester dengan angka tersebut sudah ada pada tahun akademik ini.',
        ]);
    }
}
