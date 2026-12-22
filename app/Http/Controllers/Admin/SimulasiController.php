<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Jadwal;
use App\Models\SimulasiJadwal;
use App\Models\TahunAkademik;
use App\Services\AutoSchedulingService;
use App\Services\ScheduleOptimizationService;
use App\Services\SimulasiService;
use Illuminate\Http\Request;
use RuntimeException;

/** Simulasi jadwal: buat beberapa varian, bandingkan, validasi, optimalkan, lalu terapkan ke jadwal resmi. */
class SimulasiController extends Controller
{
    public function index()
    {
        $ta = TahunAkademik::aktif();
        $daftar = $ta ? SimulasiJadwal::where('tahun_akademik_id', $ta->id)->latest('id')->get() : collect();

        return view('admin.simulasi.index', [
            'ta'     => $ta,
            'daftar' => $daftar,
            'opsi'   => AutoSchedulingService::opsiBawaan(),
        ]);
    }

    public function store(Request $request, SimulasiService $layanan)
    {
        $ta = TahunAkademik::aktif();
        if (! $ta) {
            return back()->with('error', 'Belum ada tahun akademik aktif.');
        }

        $data = $request->validate([
            'nama'                => ['required', 'string', 'max:100'],
            'varian'              => ['nullable', 'integer', 'between:1,5'],
            'semester'            => ['nullable', 'array'],
            'semester.*'          => ['integer', 'between:1,8'],
            'hari'                => ['nullable', 'array'],
            'hari.*'              => ['integer', 'between:1,6'],
            'hindari_sabtu'       => ['nullable', 'boolean'],
            'jadwal_ulang'        => ['nullable', 'boolean'],
            'hanya_terverifikasi' => ['nullable', 'boolean'],
            'maks_detik'          => ['nullable', 'integer', 'between:1,120'],
            'maks_mundur'         => ['nullable', 'integer', 'between:0,50000'],
            'seed'                => ['nullable', 'integer', 'between:0,999999'],
        ]);

        set_time_limit(300);
        $opsi = collect($data)->except(['nama', 'varian'])->filter(fn ($v) => $v !== null)->all() + ['tahun_akademik_id' => $ta->id];
        $hasil = $layanan->buat($data['nama'], $opsi, (int) ($data['varian'] ?? 1));

        if (count($hasil) > 1) {
            return redirect()->route('admin.simulasi.bandingkan', ['ids' => collect($hasil)->pluck('id')->all()])
                ->with('success', count($hasil) . ' varian simulasi dibuat. Bandingkan dan pilih yang terbaik.');
        }

        return redirect()->route('admin.simulasi.show', $hasil[0])->with('success', 'Simulasi dibuat. Jadwal resmi tidak berubah.');
    }

    public function show(SimulasiJadwal $simulasi, SimulasiService $layanan)
    {
        $validasi = $layanan->validasi($simulasi);
        $isi = Jadwal::where('simulasi_id', $simulasi->id)
            ->with(['mataKuliah', 'dosen', 'ruangan', 'kelas'])
            ->orderBy('hari')->orderBy('jam_mulai')->get();

        return view('admin.simulasi.show', ['simulasi' => $simulasi, 'validasi' => $validasi, 'isi' => $isi, 'bobot' => ScheduleOptimizationService::BOBOT]);
    }

    public function optimalkan(SimulasiJadwal $simulasi, ScheduleOptimizationService $optimasi)
    {
        set_time_limit(180);
        try {
            $hasil = $optimasi->optimalkan($simulasi);
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        if ($hasil['dibatalkan']) {
            return back()->with('success', "Tidak ditemukan perbaikan lebih lanjut; skor penalti tetap {$hasil['sebelum']['skor']} dan jadwal tidak diubah.");
        }

        return back()->with('success', "Optimasi selesai: skor penalti {$hasil['sebelum']['skor']} menjadi {$hasil['sesudah']['skor']} ({$hasil['pindah']} sesi dipindah).");
    }

    public function terapkan(SimulasiJadwal $simulasi, SimulasiService $layanan)
    {
        try {
            $hasil = $layanan->terapkan($simulasi);
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        $pesan = "{$hasil['diterapkan']} jadwal diterapkan ke jadwal resmi sebagai Draft.";
        if ($hasil['ditolak']) {
            $pesan .= ' ' . count($hasil['ditolak']) . ' ditolak: ' . implode(' | ', array_slice($hasil['ditolak'], 0, 3)) . (count($hasil['ditolak']) > 3 ? ' ...' : '');
        }

        return redirect()->route('admin.jadwal.index')->with($hasil['ditolak'] ? 'error' : 'success', $pesan);
    }

    public function arsip(SimulasiJadwal $simulasi, SimulasiService $layanan)
    {
        try {
            $layanan->arsipkan($simulasi);
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('admin.simulasi.index')->with('success', 'Simulasi diarsipkan.');
    }

    public function destroy(SimulasiJadwal $simulasi, SimulasiService $layanan)
    {
        $layanan->hapus($simulasi);

        return redirect()->route('admin.simulasi.index')->with('success', 'Simulasi dihapus.');
    }

    public function bandingkan(Request $request, SimulasiService $layanan)
    {
        $ids = array_values(array_unique(array_map('intval', (array) $request->input('ids', []))));
        $daftar = SimulasiJadwal::whereIn('id', $ids)->get();

        if ($daftar->count() < 2) {
            return redirect()->route('admin.simulasi.index')->with('error', 'Pilih minimal dua simulasi untuk dibandingkan.');
        }
        if ($daftar->count() > 5) {
            return redirect()->route('admin.simulasi.index')->with('error', 'Maksimal lima simulasi dapat dibandingkan sekaligus.');
        }

        return view('admin.simulasi.bandingkan', ['baris' => $layanan->bandingkan($daftar)]);
    }
}
