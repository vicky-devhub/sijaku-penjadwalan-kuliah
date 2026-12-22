<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Saran;
use App\Services\SaranService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Kotak masuk saran. Admin melihat saran bertujuan "Admin Program Studi".
 * Subkelas Pimpinan\SaranMasukController memakai logika dan tampilan yang sama untuk pimpinan berjabatan penerima.
 */
class SaranController extends Controller
{
    /** Awalan nama rute (index, show, status, balas, destroy). */
    protected function awalan(): string
    {
        return 'admin.saran';
    }

    /** Saran yang menjadi hak kotak masuk ini. */
    protected function dasar(): Builder
    {
        return Saran::query()->where('tujuan', Saran::TUJUAN_ADMIN);
    }

    protected function bolehHapus(): bool
    {
        return true;
    }

    protected function judul(): string
    {
        return 'Saran Pimpinan';
    }

    public function index(Request $request)
    {
        $f = $request->validate([
            'q'        => ['nullable', 'string', 'max:100'],
            'status'   => ['nullable', Rule::in(array_keys(Saran::STATUS))],
            'kategori' => ['nullable', Rule::in(array_keys(Saran::KATEGORI))],
        ]);

        $daftar = $this->dasar()->withCount('balasan')
            ->when($f['q'] ?? null, fn ($q, $kata) => $q->where(fn ($w) => $w->where('judul', 'like', "%$kata%")->orWhere('nama_pengirim', 'like', "%$kata%")))
            ->when($f['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->when($f['kategori'] ?? null, fn ($q, $v) => $q->where('kategori', $v))
            ->orderByRaw("status = 'baru' desc")->latest()      // yang baru di atas
            ->paginate(20)->withQueryString();

        return view('admin.saran.index', $this->umum() + ['daftar' => $daftar, 'jumlahBaru' => $this->dasar()->where('status', 'baru')->count()]);
    }

    public function show(Saran $saran, SaranService $layanan)
    {
        $this->pastikan($saran);
        $layanan->tandaiDibaca($saran);

        return view('admin.saran.show', $this->umum() + ['saran' => $saran->load(['dosen', 'mataKuliah', 'balasan'])]);
    }

    public function status(Request $request, Saran $saran, SaranService $layanan)
    {
        $this->pastikan($saran);
        $status = $request->validate(['status' => ['required', Rule::in(array_keys(Saran::STATUS))]])['status'];
        $layanan->ubahStatus($saran, $status);

        return back()->with('success', 'Status saran diperbarui.');
    }

    public function balas(Request $request, Saran $saran, SaranService $layanan)
    {
        $this->pastikan($saran);
        $data = $request->validate(['isi' => ['required', 'string', 'min:2', 'max:2000']]);
        $layanan->balas($saran, $request->user(), $data['isi']);

        return back()->with('success', 'Balasan terkirim kepada pengirim saran.');
    }

    public function destroy(Saran $saran)
    {
        abort_unless($this->bolehHapus(), 403);
        $this->pastikan($saran);
        $judul = $saran->judul;
        $saran->delete();
        ActivityLog::catat('hapus', null, "Menghapus saran: $judul");

        return redirect()->route($this->awalan() . '.index')->with('success', 'Saran dihapus.');
    }

    /** Saran yang bukan hak kotak masuk ini dianggap tidak ada. */
    private function pastikan(Saran $saran): void
    {
        abort_unless($this->dasar()->whereKey($saran->id)->exists(), 404);
    }

    private function umum(): array
    {
        return ['awalan' => $this->awalan(), 'judulHalaman' => $this->judul(), 'bolehHapus' => $this->bolehHapus()];
    }
}
