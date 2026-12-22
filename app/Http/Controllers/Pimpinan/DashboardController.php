<?php

namespace App\Http\Controllers\Pimpinan;

use App\Http\Controllers\Controller;
use App\Models\Dosen;
use App\Models\Jadwal;
use App\Models\PengajuanJadwal;
use App\Models\Penugasan;
use App\Models\Saran;
use App\Services\RekapSksService;
use App\Support\TampilanJadwalPimpinan;
use Illuminate\Http\Request;
use App\Models\TahunAkademik;

/** Dashboard pimpinan: ringkasan jadwal, beban SKS dosen, penugasan belum terjadwal, dan (untuk penerima) saran terbaru. */
class DashboardController extends Controller
{
    public function index(Request $request, RekapSksService $rekap)
    {
        $ta = TahunAkademik::aktif();
        $tampil = TampilanJadwalPimpinan::kunci($request->query('tampil'));
        $status = TampilanJadwalPimpinan::status($tampil);
        $resmi = Jadwal::query()->whereNull('simulasi_id')->whereIn('status', $status)->where('tahun_akademik_id', $ta?->id ?? 0);

        $beban = ['lebih' => 0, 'kurang' => 0, 'daftarLebih' => collect(), 'daftarKurang' => collect()];
        $belumTerjadwal = collect();
        if ($ta) {
            $dosenRekap = collect($rekap->susun($ta, ['status' => $status])['dosen']);
            $beban = [
                'lebih'        => $dosenRekap->where('beban', '>', 0)->count(),
                'kurang'       => $dosenRekap->where('beban', '<', 0)->count(),
                'daftarLebih'  => $dosenRekap->where('beban', '>', 0)->sortByDesc('beban')->take(5)->values(),
                'daftarKurang' => $dosenRekap->where('beban', '<', 0)->sortBy('beban')->take(5)->values(),
            ];
            $belumTerjadwal = Penugasan::with(['mataKuliah', 'kelas', 'dosen'])
                ->where('tahun_akademik_id', $ta->id)
                ->whereDoesntHave('jadwal', fn ($q) => $q->whereNull('simulasi_id'))
                ->get();
        }

        $user = auth()->user();
        $saran = null;
        if ($user->menerimaSaran()) {
            $kotak = Saran::query()->whereRaw('lower(tujuan) = ?', [mb_strtolower(trim((string) $user->jabatan))]);
            $saran = ['baru' => (clone $kotak)->where('status', 'baru')->count(), 'terbaru' => (clone $kotak)->latest('id')->limit(5)->get()];
        }

        $menungguPersetujuan = $user->bolehMenyetujuiJadwal() ? PengajuanJadwal::menunggu()->count() : null;

        return view('dashboard.pimpinan', [
            'tampil'     => $tampil,
            'belumResmi' => TampilanJadwalPimpinan::belumResmi($tampil),
            'labelTampil' => TampilanJadwalPimpinan::PILIHAN[$tampil]['label'],
            'menungguPersetujuan' => $menungguPersetujuan,
            'beban'   => $beban,
            'belumTerjadwal' => $belumTerjadwal,
            'saran'   => $saran,
            'ta'      => $ta,
            'jadwal'  => (clone $resmi)->count(),
            'dosenMengajar' => (clone $resmi)->whereNotNull('dosen_id')->distinct()->count('dosen_id'),
            'dosen'   => Dosen::count(),
            'menu'    => collect(config('menu.pimpinan'))->flatMap(fn ($g) => $g['item'])->reject(fn ($i) => $i['route'] === 'pimpinan.dashboard' || (! empty($i['penerima']) && ! auth()->user()->menerimaSaran()) || (! empty($i['penyetuju']) && ! auth()->user()->bolehMenyetujuiJadwal()) || (! empty($i['tertaut']) && ! auth()->user()->punyaDataDosen()))->values(),
        ]);
    }
}
