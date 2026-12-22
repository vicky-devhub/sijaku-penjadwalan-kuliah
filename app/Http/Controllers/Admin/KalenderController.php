<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Dosen;
use App\Models\Jadwal;
use App\Models\Kelas;
use App\Models\Ruangan;
use App\Models\TahunAkademik;
use App\Services\ConflictDetectionService;
use App\Support\TampilanJadwalPimpinan;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/** Tampilan mingguan (Senin-Sabtu) per kelas, dosen, atau ruangan. */
class KalenderController extends Controller
{
    public const AWAL = 7 * 60;          // 07.00
    public const AKHIR = 18 * 60 + 30;   // 18.30
    public const PX_PER_MENIT = 1.1;

    public function index(Request $request, ConflictDetectionService $deteksi)
    {
        $ta = TahunAkademik::aktif();
        $adaFilter = $request->filled('kelas_id') || $request->filled('dosen_id') || $request->filled('ruangan_id');

        $kolom = [];
        $idBentrok = [];

        if ($ta && $adaFilter) {
            $daftar = Jadwal::resmi()
                ->with(['mataKuliah', 'dosen', 'ruangan', 'kelas'])
                ->where('tahun_akademik_id', $ta->id)
                ->when($this->statusDitampilkan($request),
                    fn ($q, $status) => $q->whereIn('status', $status),
                    fn ($q) => $q->whereNotIn('status', ConflictDetectionService::STATUS_DIABAIKAN))
                ->when($request->kelas_id, fn ($q, $v) => $q->whereHas('kelas', fn ($w) => $w->where('kelas.id', $v)))
                ->when($request->dosen_id, fn ($q, $v) => $q->where('dosen_id', $v))
                ->when($request->ruangan_id, fn ($q, $v) => $q->where('ruangan_id', $v))
                ->orderBy('jam_mulai')->get();

            foreach (Jadwal::HARI as $h => $nama) {
                $kolom[$h] = $this->susunLajur($daftar->where('hari', $h)->values());
            }

            $idBentrok = ! $this->tandaiBentrok() ? [] : collect($deteksi->pindaiSemua($ta->id))->flatMap(fn ($b) => [$b['a']->id, $b['b']->id])->unique()->all();
        }

        $kelas = $ta
            ? Kelas::select('kelas.*')->join('semester', 'semester.id', '=', 'kelas.semester_id')
                ->where('semester.tahun_akademik_id', $ta->id)->with('semester')
                ->orderBy('semester.angka')->orderBy('kelas.kode')->get()
                ->mapWithKeys(fn ($k) => [$k->id => 'Sem ' . $k->semester->angka . ' - ' . $k->kode])->all()
            : [];

        return view('admin.kalender.index', [
            'ta'        => $ta,
            'adaFilter' => $adaFilter,
            'kolom'     => $kolom,
            'idBentrok' => $idBentrok,
            'opsiKelas' => $kelas,
            'opsiDosen' => Dosen::orderBy('nama_kunci')->pluck('nama_lengkap', 'id')->all(),
            'opsiRuangan' => Ruangan::orderBy('kode')->pluck('kode', 'id')->all(),
            'awalan'    => $this->awalan(),
            'bisaUbah'  => $this->awalan() === 'admin',
            'tampil'    => $this->awalan() === 'admin' ? null : TampilanJadwalPimpinan::kunci($request->query('tampil')),
            'belumResmi' => $this->awalan() !== 'admin' && TampilanJadwalPimpinan::belumResmi($request->query('tampil')),
            'awal'      => self::AWAL,
            'akhir'     => self::AKHIR,
            'px'        => self::PX_PER_MENIT,
        ]);
    }

    /** Awalan nama rute: 'admin', atau 'pimpinan' pada subkelas Pimpinan\KalenderController (hanya baca). */
    protected function awalan(): string
    {
        return 'admin';
    }

    /** Status yang ditampilkan. Null = semua jadwal resmi aktif (admin); pimpinan memakai pilihan tampilan. @return string[]|null */
    protected function statusDitampilkan(Request $request): ?array
    {
        return null;
    }

    /** Penanda bentrok hanya untuk admin. */
    protected function tandaiBentrok(): bool
    {
        return true;
    }

    /**
     * Bagi jadwal pada satu hari ke dalam lajur agar yang beririsan tampil berdampingan.
     * @return array{blok: array<int,array>, jumlah:int}
     */
    private function susunLajur(Collection $daftar): array
    {
        $akhirLajur = [];
        $blok = [];

        foreach ($daftar as $j) {
            $m = ConflictDetectionService::menit($j->jam_mulai);
            $s = ConflictDetectionService::menit($j->jam_selesai);

            $idx = null;
            foreach ($akhirLajur as $i => $akhir) {
                if ($akhir <= $m) {
                    $idx = $i;
                    break;
                }
            }
            $idx ??= count($akhirLajur);
            $akhirLajur[$idx] = $s;

            $blok[] = ['jadwal' => $j, 'lajur' => $idx, 'mulai' => $m, 'selesai' => $s];
        }

        return ['blok' => $blok, 'jumlah' => max(1, count($akhirLajur))];
    }
}
