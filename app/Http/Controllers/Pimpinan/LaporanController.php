<?php

namespace App\Http\Controllers\Pimpinan;

use App\Exports\LaporanMonitoringExport;
use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\TahunAkademik;
use App\Services\DokumenJadwalService;
use App\Services\EksporJadwalService;
use App\Services\LaporanMonitoringService;
use App\Support\TampilanJadwalPimpinan;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;

/** Laporan monitoring pimpinan (10F): hanya baca, dapat diunduh sebagai Excel dan PDF. */
class LaporanController extends Controller
{
    public function index(Request $request, LaporanMonitoringService $layanan)
    {
        [$ta, $tampil] = $this->masukan($request);
        $daftarTa = TahunAkademik::orderByDesc('kode')->orderBy('periode')->get();
        $kueri = array_filter(['tahun_akademik_id' => $ta?->id, 'tampil' => $tampil === TampilanJadwalPimpinan::BAWAAN ? null : $tampil]);

        return view('pimpinan.laporan.index', [
            'opsiTa'     => $daftarTa->mapWithKeys(fn ($t) => [$t->id => $t->nama_lengkap])->all(),
            'ta'         => $ta,
            'tampil'     => $tampil,
            'belumResmi' => TampilanJadwalPimpinan::belumResmi($tampil),
            'laporan'    => $ta ? $layanan->susun($ta, TampilanJadwalPimpinan::status($tampil)) : null,
            'kueri'      => $kueri,
        ]);
    }

    public function ekspor(Request $request, LaporanMonitoringService $layanan)
    {
        [$ta, $tampil] = $this->masukan($request);
        if (! $ta) {
            return redirect()->route('pimpinan.laporan.index')->with('error', 'Belum ada tahun akademik.');
        }
        $penanda = TampilanJadwalPimpinan::belumResmi($tampil) ? TampilanJadwalPimpinan::PENANDA : null;
        $data = $layanan->susun($ta, TampilanJadwalPimpinan::status($tampil));
        ActivityLog::catat('ekspor', null, "Mengekspor Laporan Monitoring {$ta->nama_lengkap}" . ($penanda ? ", $penanda" : '') . '.');

        return Excel::download(new LaporanMonitoringExport($layanan->lembar($data)), EksporJadwalService::namaBerkas($ta, 'laporan-monitoring' . ($penanda ? '-belum-resmi' : ''), 'xlsx'));
    }

    public function pdf(Request $request, LaporanMonitoringService $layanan)
    {
        [$ta, $tampil] = $this->masukan($request);
        if (! $ta) {
            return redirect()->route('pimpinan.laporan.index')->with('error', 'Belum ada tahun akademik.');
        }
        $penanda = TampilanJadwalPimpinan::belumResmi($tampil) ? TampilanJadwalPimpinan::PENANDA : null;
        $data = $layanan->susun($ta, TampilanJadwalPimpinan::status($tampil));
        ActivityLog::catat('ekspor', null, "Mengekspor PDF Laporan Monitoring {$ta->nama_lengkap}" . ($penanda ? ", $penanda" : '') . '.');

        $pdf = Pdf::loadView('pimpinan.laporan.pdf', [
            'ta' => $ta, 'laporan' => $data, 'tanggal' => DokumenJadwalService::tanggalIndonesia(now()),
            'penanda' => $penanda ? $penanda . ': ' . TampilanJadwalPimpinan::KETERANGAN : null,
        ]);

        return $pdf->setPaper('a4', 'portrait')->download(EksporJadwalService::namaBerkas($ta, 'laporan-monitoring' . ($penanda ? '-belum-resmi' : ''), 'pdf'));
    }

    /** @return array{0:?TahunAkademik,1:string} */
    private function masukan(Request $request): array
    {
        $data = $request->validate([
            'tahun_akademik_id' => ['nullable', 'integer'],
            'tampil'            => ['nullable', 'in:' . implode(',', array_keys(TampilanJadwalPimpinan::PILIHAN))],
        ]);
        $id = $data['tahun_akademik_id'] ?? null;
        $ta = ($id ? TahunAkademik::find($id) : null) ?? TahunAkademik::aktif() ?? TahunAkademik::orderByDesc('kode')->first();

        return [$ta, TampilanJadwalPimpinan::kunci($data['tampil'] ?? null)];
    }
}
