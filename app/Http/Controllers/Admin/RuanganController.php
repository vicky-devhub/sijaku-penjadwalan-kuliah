<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\MencatatPerubahan;
use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Kelas;
use App\Models\Ruangan;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class RuanganController extends Controller
{
    use MencatatPerubahan;

    public function index(Request $request)
    {
        $daftar = Ruangan::query()
            ->when($request->q, fn ($q, $kata) => $q->where(fn ($w) => $w->where('kode', 'like', "%$kata%")->orWhere('nama', 'like', "%$kata%")))
            ->when($request->jenis, fn ($q, $v) => $q->where('jenis', $v))
            ->when($request->status, fn ($q, $v) => $q->where('status_verifikasi', $v))
            ->when($request->filled('aktif'), fn ($q) => $q->where('is_aktif', (bool) $request->aktif))
            ->orderBy('jenis', 'desc')->orderBy('kode')   // lab dulu, lalu ruang kelas
            ->paginate(20)->withQueryString();

        return view('admin.ruangan.index', compact('daftar'));
    }

    public function create()
    {
        return view('admin.ruangan.form', ['item' => null]);
    }

    public function store(Request $request)
    {
        $ruangan = Ruangan::create($this->validasi($request));
        ActivityLog::catat('tambah', $ruangan, "Menambah ruangan {$ruangan->kode}");

        return redirect()->route('admin.ruangan.index')->with('success', 'Ruangan berhasil ditambahkan.');
    }

    public function show(Ruangan $ruangan)
    {
        return view('admin.ruangan.show', [
            'item'        => $ruangan,
            'jumlahJadwal' => $ruangan->jadwal()->count(),
            'kelasTetap'  => Kelas::with('semester.tahunAkademik')->where('ruang_tetap_id', $ruangan->id)->orderBy('kode')->get(),
        ]);
    }

    public function edit(Ruangan $ruangan)
    {
        return view('admin.ruangan.form', ['item' => $ruangan]);
    }

    public function update(Request $request, Ruangan $ruangan)
    {
        $this->ubahDanCatat($ruangan, $this->validasi($request, $ruangan), "Mengubah ruangan {$ruangan->kode}");

        return redirect()->route('admin.ruangan.index')->with('success', 'Ruangan berhasil diperbarui.');
    }

    public function verifikasi(Ruangan $ruangan)
    {
        $this->ubahDanCatat($ruangan, ['status_verifikasi' => 'terverifikasi'], "Menandai ruangan {$ruangan->kode} terverifikasi");

        return back()->with('success', "Ruangan {$ruangan->kode} ditandai terverifikasi.");
    }

    public function destroy(Ruangan $ruangan)
    {
        if ($ruangan->jadwal()->exists() || Kelas::where('ruang_tetap_id', $ruangan->id)->exists()) {
            return back()->with('error', 'Tidak dapat dihapus: ruangan ini dipakai pada jadwal atau sebagai ruang tetap kelas. Nonaktifkan saja jika tidak dipakai lagi.');
        }

        $kode = $ruangan->kode;
        $ruangan->delete();
        ActivityLog::catat('hapus', null, "Menghapus ruangan $kode");

        return redirect()->route('admin.ruangan.index')->with('success', 'Ruangan berhasil dihapus.');
    }

    private function validasi(Request $request, ?Ruangan $ruangan = null): array
    {
        $request->merge(['kode' => Ruangan::normalisasiKode((string) $request->input('kode'))]);

        $data = $request->validate([
            'kode'              => ['required', 'string', 'max:20', Rule::unique('ruangan', 'kode')->ignore($ruangan?->id)],
            'nama'              => ['required', 'string', 'max:60'],
            'jenis'             => ['required', Rule::in(['kelas', 'lab'])],
            'kapasitas'         => ['nullable', 'integer', 'between:1,1000'],
            'status_verifikasi' => ['required', Rule::in(['terverifikasi', 'perlu_verifikasi'])],
        ], [
            'kode.unique' => 'Kode ruangan sudah dipakai (spasi dan huruf besar/kecil diabaikan).',
        ]);

        $data['is_aktif'] = $request->boolean('is_aktif');

        return $data;
    }
}
