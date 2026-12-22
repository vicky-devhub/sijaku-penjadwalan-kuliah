<?php

namespace App\Http\Controllers\Pimpinan;

use App\Exports\TabelExport;
use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Dosen;
use App\Models\Jadwal;
use App\Models\TahunAkademik;
use App\Services\DokumenJadwalService;
use App\Services\EksporJadwalService;
use App\Services\JadwalPenggunaService;
use App\Services\PengaturanService;
use App\Support\TampilanJadwalPimpinan;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Jadwal mengajar seluruh dosen untuk pimpinan, hanya baca. Bawaan: jadwal yang dipublikasikan; pimpinan dapat memilih ikut melihat
 * jadwal yang sedang ditinjau (diberi penanda BELUM RESMI). Draf tidak pernah tampil.
 */
class JadwalDosenController extends Controller
{
    public function index(Request $request, EksporJadwalService $layanan, DokumenJadwalService $dokumen, JadwalPenggunaService $pengguna)
    {
        $daftarTa = TahunAkademik::orderByDesc('kode')->orderBy('periode')->get();
        $ta = $this->pilihTa($request, $daftarTa);
        $f = $this->saring($request);
        $jadwal = $ta ? $this->ambil($layanan, $ta, $f) : collect();

        return view('pimpinan.jadwal-dosen', [
            'opsiTa'       => $daftarTa->mapWithKeys(fn ($t) => [$t->id => $t->nama_lengkap])->all(),
            'opsiDosen'    => Dosen::orderBy('nama_kunci')->pluck('nama_lengkap', 'id')->all(),
            'ta'           => $ta,
            'f'            => $f,
            'dosenDipilih' => $f['dosen_id'] ? Dosen::find($f['dosen_id']) : null,
            'jumlah'       => $jadwal->count(),
            'jumlahDosen'  => $jadwal->pluck('dosen_id')->filter()->unique()->count(),
            'kelompok'     => $f['dosen_id'] ? $pengguna->perHari($jadwal) : [],
            'perDosen'     => $f['dosen_id'] ? collect() : collect($this->susunDenganStatus($jadwal))->groupBy('dosen'),
            'tampil'       => $f['tampil'],
            'belumResmi'   => TampilanJadwalPimpinan::belumResmi($f['tampil']),
            'kueri'        => array_filter(['tahun_akademik_id' => $ta?->id, 'dosen_id' => $f['dosen_id'], 'hari' => $f['hari'], 'tampil' => $f['tampil'] === TampilanJadwalPimpinan::BAWAAN ? null : $f['tampil']]),
        ]);
    }

    public function unduh(Request $request, EksporJadwalService $layanan, DokumenJadwalService $dokumen)
    {
        $ta = $this->pilihTa($request, TahunAkademik::all());
        if (! $ta) {
            return redirect()->route('pimpinan.jadwal-dosen.index')->with('error', 'Belum ada tahun akademik.');
        }
        $format = $request->validate(['format' => ['required', 'in:xlsx,pdf']])['format'];
        $f = $this->saring($request);

        $jadwal = $this->ambil($layanan, $ta, $f);
        ActivityLog::catat('ekspor', null, "Mengekspor jadwal dosen {$ta->nama_lengkap} ({$jadwal->count()} jadwal, format $format).");

        $belumResmi = TampilanJadwalPimpinan::belumResmi($f['tampil']);
        $susunan = DokumenJadwalService::susunanBawaan($ta->periode);
        $judulKolom = DokumenJadwalService::SUSUNAN_DOSEN[$susunan];
        $nama = 'jadwal-dosen' . ($belumResmi ? '-belum-resmi' : '');

        if ($belumResmi) {
            // Jadwal yang belum dipublikasikan: tambah kolom Status agar tidak tertukar dengan jadwal resmi
            $susun = $this->susunDenganStatus($jadwal);
            $baris = array_map(fn ($b, $s) => array_merge($b, [$s['status']]), $dokumen->barisDosen($susun, $susunan), $susun);
            $judulKolom[] = 'STATUS';
        } else {
            $baris = $dokumen->barisDosen($dokumen->susunDosen($dokumen->dariJadwal($jadwal)), $susunan);
        }

        if ($format === 'xlsx') {
            return Excel::download(new TabelExport($judulKolom, $baris, $belumResmi ? 'Jadwal Dosen BELUM RESMI' : 'Jadwal Dosen'), EksporJadwalService::namaBerkas($ta, $nama, 'xlsx'));
        }

        $pdf = Pdf::loadView('admin.impor-ekspor.pdf-dosen', [
            'ta' => $ta, 'total' => $jadwal->count(), 'tanggal' => DokumenJadwalService::tanggalIndonesia(now()),
            'pejabat' => [
                'dekan_nama' => PengaturanService::nilai('pejabat_dekan_nama'), 'dekan_nidn' => PengaturanService::nilai('pejabat_dekan_nidn'),
                'kaprodi_nama' => PengaturanService::nilai('pejabat_kaprodi_nama'), 'kaprodi_nidn' => PengaturanService::nilai('pejabat_kaprodi_nidn'),
            ],
            'susun' => $baris, 'judul' => $judulKolom, 'penanda' => $belumResmi ? TampilanJadwalPimpinan::PENANDA . ': ' . TampilanJadwalPimpinan::KETERANGAN : null,
        ]);

        return $pdf->setPaper('a4', 'landscape')->download(EksporJadwalService::namaBerkas($ta, $nama, 'pdf'));
    }

    /** Jadwal menurut pilihan tampilan (bawaan: dipublikasikan); filter dosen dan hari. */
    private function ambil(EksporJadwalService $layanan, TahunAkademik $ta, array $f): Collection
    {
        return $layanan->jadwal($ta, ['status' => TampilanJadwalPimpinan::status($f['tampil']), 'dosen_id' => $f['dosen_id']])
            ->when($f['hari'], fn ($c, $h) => $c->where('hari', $h))->values();
    }

    private function pilihTa(Request $request, $daftar): ?TahunAkademik
    {
        $id = $request->integer('tahun_akademik_id');

        return ($id ? $daftar->firstWhere('id', $id) : null) ?? TahunAkademik::aktif() ?? $daftar->first();
    }

    /**
     * Baris per sesi dengan kolom status, tersusun menurut dosen, hari, lalu jam (sama dengan DokumenJadwalService::susunDosen).
     * @return array<int,array<string,mixed>>
     */
    private function susunDenganStatus(Collection $jadwal): array
    {
        $daftar = $jadwal->map(fn (Jadwal $j) => [
            'dosen'  => $j->dosen?->nama_lengkap ?? '',
            'hari'   => DokumenJadwalService::HARI[$j->hari] ?? '-',
            'jam'    => DokumenJadwalService::jam(substr($j->jam_mulai, 0, 5), substr($j->jam_selesai, 0, 5)),
            'kelas'  => $j->kelas->sortBy('kode', SORT_NATURAL | SORT_FLAG_CASE)->pluck('kode')->implode(', '),
            'mk'     => $j->mataKuliah->nama,
            'ruang'  => $j->ruangan?->kode ?? '',
            'sks'    => $j->penugasan->sks_efektif,
            'status' => Jadwal::STATUS[$j->status] ?? $j->status,
            'kunci_status' => $j->status,
            '_hari'  => (int) $j->hari,
            '_mulai' => substr($j->jam_mulai, 0, 5),
        ])->all();

        usort($daftar, fn ($a, $b) => [$a['dosen'] === '' ? 1 : 0, mb_strtolower($a['dosen']), $a['_hari'], $a['_mulai'], $a['kelas']]
            <=> [$b['dosen'] === '' ? 1 : 0, mb_strtolower($b['dosen']), $b['_hari'], $b['_mulai'], $b['kelas']]);

        return array_map(fn ($x) => array_diff_key(['dosen' => $x['dosen'] !== '' ? $x['dosen'] : '(Tanpa dosen)'] + $x, ['_hari' => 1, '_mulai' => 1]), $daftar);
    }

    /** @return array{dosen_id:?int,hari:?int,tampil:string} */
    private function saring(Request $request): array
    {
        $data = $request->validate([
            'tampil'   => ['nullable', 'in:' . implode(',', array_keys(TampilanJadwalPimpinan::PILIHAN))],
            'dosen_id' => ['nullable', 'integer', 'exists:dosen,id'],
            'hari'     => ['nullable', 'integer', Rule::in(array_keys(Jadwal::HARI))],
        ]);

        return [
            'dosen_id' => isset($data['dosen_id']) ? (int) $data['dosen_id'] : null,
            'hari'     => isset($data['hari']) ? (int) $data['hari'] : null,
            'tampil'   => TampilanJadwalPimpinan::kunci($data['tampil'] ?? null),
        ];
    }
}
