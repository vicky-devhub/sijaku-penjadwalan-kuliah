<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\MencatatPerubahan;
use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Kelas;
use App\Models\TahunAkademik;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class TahunAkademikController extends Controller
{
    use MencatatPerubahan;

    public function index()
    {
        $daftar = TahunAkademik::withCount(['semester', 'penugasan', 'jadwal'])
            ->orderByDesc('kode')->orderBy('periode')->get();

        return view('admin.tahun-akademik.index', compact('daftar'));
    }

    public function create()
    {
        return view('admin.tahun-akademik.form', ['item' => null]);
    }

    public function store(Request $request)
    {
        $data = $this->validasi($request);

        DB::transaction(function () use ($data) {
            if ($data['is_aktif']) {
                TahunAkademik::where('is_aktif', true)->update(['is_aktif' => false]);
            }
            $ta = TahunAkademik::create($data);
            foreach (range(1, 8) as $n) {
                $ta->semester()->create(['angka' => $n, 'nama' => "Semester $n"]);
            }
            ActivityLog::catat('tambah', $ta, "Menambah tahun akademik {$ta->nama_lengkap} (semester 1-8 dibuat otomatis)");
        });

        return redirect()->route('admin.tahun-akademik.index')->with('success', 'Tahun akademik berhasil ditambahkan beserta semester 1 sampai 8.');
    }

    public function edit(TahunAkademik $tahunAkademik)
    {
        return view('admin.tahun-akademik.form', ['item' => $tahunAkademik]);
    }

    public function update(Request $request, TahunAkademik $tahunAkademik)
    {
        $data = $this->validasi($request, $tahunAkademik);

        DB::transaction(function () use ($data, $tahunAkademik) {
            if ($data['is_aktif']) {
                TahunAkademik::where('id', '!=', $tahunAkademik->id)->where('is_aktif', true)->update(['is_aktif' => false]);
            }
            $this->ubahDanCatat($tahunAkademik, $data, "Mengubah tahun akademik {$tahunAkademik->nama_lengkap}");
        });

        return redirect()->route('admin.tahun-akademik.index')->with('success', 'Tahun akademik berhasil diperbarui.');
    }

    public function aktifkan(TahunAkademik $tahunAkademik)
    {
        DB::transaction(function () use ($tahunAkademik) {
            TahunAkademik::where('is_aktif', true)->update(['is_aktif' => false]);
            $tahunAkademik->update(['is_aktif' => true]);
            ActivityLog::catat('ubah', $tahunAkademik, "Mengaktifkan tahun akademik {$tahunAkademik->nama_lengkap}");
        });

        return back()->with('success', "{$tahunAkademik->nama_lengkap} sekarang menjadi periode aktif.");
    }

    public function destroy(TahunAkademik $tahunAkademik)
    {
        if ($tahunAkademik->is_aktif) {
            return back()->with('error', 'Periode yang sedang aktif tidak dapat dihapus. Aktifkan periode lain terlebih dahulu.');
        }

        $jumlahKelas = Kelas::whereIn('semester_id', $tahunAkademik->semester()->pluck('id'))->count();
        if ($jumlahKelas > 0 || $tahunAkademik->penugasan()->exists() || $tahunAkademik->jadwal()->exists()) {
            return back()->with('error', 'Tidak dapat dihapus: periode ini sudah memiliki kelas, penugasan, atau jadwal.');
        }

        $nama = $tahunAkademik->nama_lengkap;
        $tahunAkademik->delete();   // semester kosong ikut terhapus (cascade)
        ActivityLog::catat('hapus', null, "Menghapus tahun akademik $nama");

        return redirect()->route('admin.tahun-akademik.index')->with('success', 'Tahun akademik berhasil dihapus.');
    }

    private function validasi(Request $request, ?TahunAkademik $ta = null): array
    {
        $data = $request->validate([
            'kode' => [
                'bail', 'required', 'regex:/^\d{4}\/\d{4}$/',
                function ($atribut, $nilai, $gagal) {
                    [$a, $b] = explode('/', $nilai);
                    if ((int) $b !== (int) $a + 1) {
                        $gagal('Tahun kedua harus tepat satu tahun setelah tahun pertama, contoh 2026/2027.');
                    }
                },
                Rule::unique('tahun_akademik', 'kode')->where('periode', $request->input('periode'))->ignore($ta?->id),
            ],
            'periode'         => ['required', Rule::in(['ganjil', 'genap'])],
            'tanggal_mulai'   => ['nullable', 'date'],
            'tanggal_selesai' => ['nullable', 'date', 'after_or_equal:tanggal_mulai'],
        ], [
            'kode.regex'  => 'Format kode harus seperti 2026/2027.',
            'kode.unique' => 'Tahun akademik dengan periode tersebut sudah ada.',
        ]);

        $data['is_aktif'] = $request->boolean('is_aktif');

        return $data;
    }
}
