<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Jadwal;
use App\Models\TahunAkademik;
use App\Services\DokumenJadwalService;
use App\Services\EksporJadwalService;
use App\Services\PengaturanService;
use App\Services\RekapSksExcel;
use App\Services\RekapSksService;
use App\Support\TampilanJadwalPimpinan;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;

/** Rekap SKS Dosen: pratinjau di layar, unduhan Excel berformat rekap, dan PDF resmi (kop dan tanda tangan pejabat). */
class RekapSksController extends Controller
{
    public function index(Request $request, RekapSksService $layanan)
    {
        $daftarTa = TahunAkademik::orderByDesc('kode')->orderBy('periode')->get();
        $ta = $this->pilihTa($request, $daftarTa);
        $f = $this->saring($request);

        return view('admin.rekap-sks.index', [
            'opsiTa'  => $daftarTa->mapWithKeys(fn ($t) => [$t->id => $t->nama_lengkap])->all(),
            'ta'      => $ta,
            'f'       => $f,
            'status'  => Jadwal::STATUS,
            'rekap'   => $ta ? $layanan->susun($ta, $f) : null,
            'awalan'  => $this->awalan(),
            'opsiTampil' => $this->opsiTampil(),
            'tampil'  => $f['tampil'] ?? null,
            'belumResmi' => (bool) $this->penanda($f),
            'kueri'   => array_filter(['tahun_akademik_id' => $ta?->id, 'status' => is_string($f['status']) ? $f['status'] : null, 'tampil' => ($f['tampil'] ?? null) === \App\Support\TampilanJadwalPimpinan::BAWAAN ? null : ($f['tampil'] ?? null), 'semua_dosen' => $f['semua_dosen'] ? 1 : null]),
        ]);
    }

    public function ekspor(Request $request, RekapSksService $layanan, RekapSksExcel $excel)
    {
        $ta = $this->pilihTa($request, TahunAkademik::all());
        if (! $ta) {
            return redirect()->route($this->awalan() . '.rekap-sks.index')->with('error', 'Belum ada tahun akademik.');
        }

        $f = $this->saring($request);
        $penanda = $this->penanda($f);
        $susunan = $layanan->susun($ta, $f);
        ActivityLog::catat('ekspor', null, "Mengekspor Rekap SKS Dosen {$ta->nama_lengkap} ({$susunan['ringkasan']['dosen']} dosen)" . ($penanda ? ", $penanda" : '') . '.');

        return $excel->unduh($excel->buat($layanan->rencana($ta, $susunan, $penanda)), EksporJadwalService::namaBerkas($ta, 'rekap-sks-dosen' . ($penanda ? '-belum-resmi' : ''), 'xlsx'));
    }

    /** PDF resmi: tata letak sama dengan Excel (kelompok dosen, total, beban lebih), dengan kop institusi dan tanda tangan Dekan dan Ketua Program Studi. */
    public function pdf(Request $request, RekapSksService $layanan)
    {
        $ta = $this->pilihTa($request, TahunAkademik::all());
        if (! $ta) {
            return redirect()->route($this->awalan() . '.rekap-sks.index')->with('error', 'Belum ada tahun akademik.');
        }

        $f = $this->saring($request);
        $penanda = $this->penanda($f);
        $susunan = $layanan->susun($ta, $f);
        ActivityLog::catat('ekspor', null, "Mengekspor PDF Rekap SKS Dosen {$ta->nama_lengkap} ({$susunan['ringkasan']['dosen']} dosen)" . ($penanda ? ", $penanda" : '') . '.');

        $pdf = Pdf::loadView('admin.rekap-sks.pdf', [
            'ta' => $ta, 'dosen' => $susunan['dosen'], 'ringkasan' => $susunan['ringkasan'],
            'judul' => RekapSksService::judul(), 'subjudul' => RekapSksService::subjudul($ta),
            'tanggal' => DokumenJadwalService::tanggalIndonesia(now()),
            'pejabat' => [
                'dekan_nama' => PengaturanService::nilai('pejabat_dekan_nama'), 'dekan_nidn' => PengaturanService::nilai('pejabat_dekan_nidn'),
                'kaprodi_nama' => PengaturanService::nilai('pejabat_kaprodi_nama'), 'kaprodi_nidn' => PengaturanService::nilai('pejabat_kaprodi_nidn'),
            ],
            'penanda' => $penanda ? $penanda . ': ' . TampilanJadwalPimpinan::KETERANGAN : null,
        ]);

        return $pdf->setPaper('a4', 'landscape')->download(EksporJadwalService::namaBerkas($ta, 'rekap-sks-dosen' . ($penanda ? '-belum-resmi' : ''), 'pdf'));
    }

    /** Awalan nama rute: 'admin', atau 'pimpinan' pada subkelas Pimpinan\RekapSksController (tampilan baca saja). */
    protected function awalan(): string
    {
        return 'admin';
    }

    private function pilihTa(Request $request, $daftar): ?TahunAkademik
    {
        $id = $request->integer('tahun_akademik_id');

        return ($id ? $daftar->firstWhere('id', $id) : null) ?? TahunAkademik::aktif() ?? $daftar->first();
    }

    /** Kotak pilihan jadwal yang ditampilkan; null pada admin (memakai filter status biasa). */
    protected function opsiTampil(): ?array
    {
        return null;
    }

    /** Penanda "belum resmi" pada unduhan; null bila hanya jadwal resmi atau pada admin. */
    protected function penanda(array $f): ?string
    {
        return null;
    }

    /** @return array{status:string|array|null,semua_dosen:bool,tampil?:?string} */
    protected function saring(Request $request): array
    {
        $data = $request->validate([
            'status'      => ['nullable', 'in:' . implode(',', array_keys(Jadwal::STATUS))],
            'semua_dosen' => ['nullable', 'boolean'],
        ]);

        return ['status' => $data['status'] ?? null, 'semua_dosen' => (bool) ($data['semua_dosen'] ?? false)];
    }
}
