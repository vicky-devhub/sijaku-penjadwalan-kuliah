<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Jadwal;
use App\Models\Penugasan;
use App\Models\TahunAkademik;
use App\Services\AutoSchedulingService;
use Illuminate\Http\Request;

/** Penjadwalan otomatis: atur opsi, lihat pratinjau, lalu terapkan sebagai jadwal draft. */
class OtomatisController extends Controller
{
    public function index()
    {
        $ta = TahunAkademik::aktif();
        $statistik = null;

        if ($ta) {
            $aktif = fn ($q) => $q->whereNull('simulasi_id')->whereNotIn('status', ['revised', 'archived']);
            $total = Penugasan::where('tahun_akademik_id', $ta->id)->count();
            $statistik = [
                'total'         => $total,
                'terjadwal'     => Penugasan::where('tahun_akademik_id', $ta->id)->whereHas('jadwal', $aktif)->count(),
                'draft_otomatis' => Jadwal::resmi()->where('tahun_akademik_id', $ta->id)
                    ->where('status', 'draft')->where('sumber', 'otomatis')->where('is_terkunci', false)->count(),
            ];
            $statistik['belum'] = $statistik['total'] - $statistik['terjadwal'];
        }

        return view('admin.otomatis.index', [
            'ta'        => $ta,
            'statistik' => $statistik,
            'opsi'      => AutoSchedulingService::opsiBawaan(),
        ]);
    }

    public function pratinjau(Request $request, AutoSchedulingService $layanan)
    {
        $opsi = $this->opsi($request);
        if ($opsi === null) {
            return back()->with('error', 'Belum ada tahun akademik aktif.');
        }

        set_time_limit(180);
        $hasil = $layanan->rancang($opsi);

        return view('admin.otomatis.pratinjau', ['hasil' => $hasil, 'ta' => TahunAkademik::find($hasil['opsi']['tahun_akademik_id'])]);
    }

    public function terapkan(Request $request, AutoSchedulingService $layanan)
    {
        $opsi = $this->opsi($request);
        if ($opsi === null) {
            return back()->with('error', 'Belum ada tahun akademik aktif.');
        }

        set_time_limit(180);
        $hasil = $layanan->terapkan($opsi);

        return redirect()->route('admin.otomatis.index')->with('ringkasan', [
            'tersimpan'  => $hasil['tersimpan'],
            'dihapus'    => $hasil['dihapus'],
            'detik'      => $hasil['metrik']['detik'],
            'gagal'      => array_map(fn ($g) => [AutoSchedulingService::label($g['penugasan']), $g['alasan']], $hasil['gagal']),
            'peringatan' => array_values(array_unique($hasil['peringatan'])),
        ]);
    }

    /** Validasi opsi dari formulir; null bila tidak ada tahun akademik aktif. */
    private function opsi(Request $request): ?array
    {
        $ta = TahunAkademik::aktif();
        if (! $ta) {
            return null;
        }

        $data = $request->validate([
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
        ], [], [
            'maks_detik'  => 'batas waktu',
            'maks_mundur' => 'anggaran mundur',
        ]);

        return array_filter($data, fn ($v) => $v !== null) + ['tahun_akademik_id' => $ta->id];
    }
}
