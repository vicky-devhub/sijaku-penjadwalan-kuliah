<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\MencatatPerubahan;
use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\MataKuliah;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class MataKuliahController extends Controller
{
    use MencatatPerubahan;

    public function index(Request $request)
    {
        $daftar = MataKuliah::withCount('penugasan')
            ->when($request->q, fn ($q, $kata) => $q->where(fn ($w) => $w->where('nama', 'like', "%$kata%")->orWhere('kode', 'like', "%$kata%")))
            ->when($request->sks, fn ($q, $v) => $q->where('sks', $v))
            ->when($request->jenis, fn ($q, $v) => $q->where('jenis_ruangan', $v))
            ->when($request->agama, fn ($q, $v) => $q->where('agama_khusus', $v))
            ->when($request->status, fn ($q, $v) => $q->where('status_verifikasi', $v))
            ->orderBy('nama')->orderBy('sks')
            ->paginate(20)->withQueryString();

        return view('admin.mata-kuliah.index', compact('daftar'));
    }

    public function create()
    {
        return view('admin.mata-kuliah.form', ['item' => null]);
    }

    public function store(Request $request)
    {
        $mk = MataKuliah::create($this->validasi($request));
        ActivityLog::catat('tambah', $mk, "Menambah mata kuliah {$mk->nama} ({$mk->sks} SKS)");

        return redirect()->route('admin.mata-kuliah.index')->with('success', 'Mata kuliah berhasil ditambahkan.');
    }

    public function show(MataKuliah $mataKuliah)
    {
        $mataKuliah->loadCount(['penugasan', 'jadwal']);

        return view('admin.mata-kuliah.show', ['item' => $mataKuliah]);
    }

    public function edit(MataKuliah $mataKuliah)
    {
        return view('admin.mata-kuliah.form', ['item' => $mataKuliah]);
    }

    public function update(Request $request, MataKuliah $mataKuliah)
    {
        $this->ubahDanCatat($mataKuliah, $this->validasi($request, $mataKuliah), "Mengubah mata kuliah {$mataKuliah->nama}");

        return redirect()->route('admin.mata-kuliah.index')->with('success', 'Mata kuliah berhasil diperbarui.');
    }

    public function verifikasi(MataKuliah $mataKuliah)
    {
        $this->ubahDanCatat($mataKuliah, ['status_verifikasi' => 'terverifikasi'], "Menandai mata kuliah {$mataKuliah->nama} terverifikasi");

        return back()->with('success', 'Mata kuliah ditandai terverifikasi.');
    }

    public function destroy(MataKuliah $mataKuliah)
    {
        if ($mataKuliah->penugasan()->exists() || $mataKuliah->jadwal()->exists()) {
            return back()->with('error', 'Tidak dapat dihapus: mata kuliah ini sudah dipakai pada penugasan atau jadwal.');
        }

        $nama = $mataKuliah->nama;
        $mataKuliah->delete();
        ActivityLog::catat('hapus', null, "Menghapus mata kuliah $nama");

        return redirect()->route('admin.mata-kuliah.index')->with('success', 'Mata kuliah berhasil dihapus.');
    }

    private function validasi(Request $request, ?MataKuliah $mk = null): array
    {
        $request->merge(['kode' => filled($request->input('kode')) ? strtoupper(preg_replace('/\s+/', '', $request->input('kode'))) : null]);

        $data = $request->validate([
            'kode'              => ['nullable', 'string', 'max:20', Rule::unique('mata_kuliah', 'kode')->ignore($mk?->id)],
            'nama'              => ['required', 'string', 'max:150'],
            'sks'               => ['required', 'integer', 'between:1,6'],
            'jenis_ruangan'     => ['required', Rule::in(['kelas', 'lab'])],
            'agama_khusus'      => ['nullable', Rule::in(['islam', 'protestan', 'katolik', 'hindu'])],
            'status_verifikasi' => ['required', Rule::in(['terverifikasi', 'perlu_verifikasi'])],
            'catatan'           => ['nullable', 'string', 'max:1000'],
        ], [
            'kode.unique' => 'Kode mata kuliah sudah dipakai.',
        ]);

        $data['nama']       = trim(preg_replace('/\s+/', ' ', $data['nama']));
        $data['nama_kunci'] = MataKuliah::buatNamaKunci($data['nama']);
        $data['wajib']      = $request->boolean('wajib');

        $kembar = MataKuliah::where('nama_kunci', $data['nama_kunci'])->where('sks', $data['sks'])
            ->when($mk, fn ($q) => $q->where('id', '!=', $mk->id))->exists();
        if ($kembar) {
            throw ValidationException::withMessages(['nama' => "Mata kuliah dengan nama dan SKS yang sama sudah ada."]);
        }

        return $data;
    }
}
