<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\MencatatPerubahan;
use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Dosen;
use App\Models\Kelas;
use App\Models\MataKuliah;
use App\Models\Penugasan;
use App\Models\TahunAkademik;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Penugasan = unit yang dijadwalkan: satu mata kuliah + satu dosen + satu atau banyak kelas.
 * Kelas gabungan (mis. Agama "ISLAM 1A (Gab. A - B)") cukup satu penugasan dengan beberapa kelas.
 */
class PenugasanController extends Controller
{
    use MencatatPerubahan;

    public function index(Request $request)
    {
        $idTa = $request->has('tahun_akademik_id') ? $request->input('tahun_akademik_id') : TahunAkademik::aktif()?->id;

        $daftar = Penugasan::query()
            ->with(['mataKuliah', 'dosen', 'kelas.semester'])
            ->withCount(['jadwal as jadwal_resmi_count' => fn ($q) => $q->whereNull('simulasi_id')])
            ->when($idTa, fn ($q, $v) => $q->where('tahun_akademik_id', $v))
            ->when($request->semester, fn ($q, $v) => $q->whereHas('kelas.semester', fn ($w) => $w->where('angka', $v)))
            ->when($request->dosen_id === '0', fn ($q) => $q->whereNull('dosen_id'))
            ->when($request->dosen_id && $request->dosen_id !== '0', fn ($q) => $q->where('dosen_id', $request->dosen_id))
            ->when($request->jadwal === 'belum', fn ($q) => $q->whereDoesntHave('jadwal', fn ($w) => $w->whereNull('simulasi_id')))
            ->when($request->jadwal === 'sudah', fn ($q) => $q->whereHas('jadwal', fn ($w) => $w->whereNull('simulasi_id')))
            ->when($request->status, fn ($q, $v) => $q->where('status_verifikasi', $v))
            ->when($request->q, fn ($q, $kata) => $q->where(function ($w) use ($kata) {
                $w->where('label', 'like', "%$kata%")->orWhereHas('mataKuliah', fn ($m) => $m->where('nama', 'like', "%$kata%"));
            }))
            ->orderBy(MataKuliah::select('nama')->whereColumn('mata_kuliah.id', 'penugasan.mata_kuliah_id'))
            ->orderBy('id')
            ->paginate(25)->withQueryString();

        return view('admin.penugasan.index', [
            'daftar'       => $daftar,
            'idTa'         => $idTa,
            'opsiTa'       => $this->opsiTahun(),
            'opsiSemester' => array_combine(range(1, 8), array_map(fn ($n) => 'Semester ' . $n, range(1, 8))),
            'opsiDosen'    => ['0' => 'Tanpa dosen'] + Dosen::orderBy('nama_kunci')->pluck('nama_lengkap', 'id')->all(),
        ]);
    }

    public function create(Request $request)
    {
        $ta = TahunAkademik::find($request->input('tahun_akademik_id')) ?? TahunAkademik::aktif();
        if (! $ta) {
            return redirect()->route('admin.tahun-akademik.index')->with('error', 'Atur tahun akademik aktif terlebih dahulu.');
        }

        return view('admin.penugasan.form', ['item' => null, 'ta' => $ta] + $this->opsiForm($ta));
    }

    public function store(Request $request)
    {
        $data = $this->validasi($request);

        DB::transaction(function () use ($data) {
            $p = Penugasan::create(collect($data)->except('kelas_ids')->all());
            $p->kelas()->sync($data['kelas_ids']);
            ActivityLog::catat('tambah', $p, 'Menambah penugasan ' . $this->ringkas($p));
        });

        return redirect()->route('admin.penugasan.index')->with('success', 'Penugasan berhasil ditambahkan. Lanjutkan dengan menjadwalkannya.');
    }

    public function edit(Penugasan $penugasan)
    {
        $penugasan->load('kelas');

        return view('admin.penugasan.form', ['item' => $penugasan, 'ta' => $penugasan->tahunAkademik] + $this->opsiForm($penugasan->tahunAkademik));
    }

    public function update(Request $request, Penugasan $penugasan)
    {
        $data = $this->validasi($request, $penugasan);

        // Bila sudah dijadwalkan, bagian yang menentukan jadwal tidak boleh berubah diam-diam
        if ($penugasan->jadwal()->whereNull('simulasi_id')->exists()) {
            $kelasLama = $penugasan->kelas()->pluck('kelas.id')->sort()->values()->all();
            $kelasBaru = collect($data['kelas_ids'])->map(fn ($i) => (int) $i)->sort()->values()->all();

            $berubah = (int) $data['mata_kuliah_id'] !== (int) $penugasan->mata_kuliah_id
                || (int) ($data['dosen_id'] ?? 0) !== (int) $penugasan->dosen_id
                || (int) ($data['sks_override'] ?? 0) !== (int) $penugasan->sks_override
                || $kelasLama !== $kelasBaru;

            if ($berubah) {
                throw ValidationException::withMessages([
                    'mata_kuliah_id' => 'Penugasan ini sudah dijadwalkan. Hapus jadwalnya terlebih dahulu jika ingin mengubah mata kuliah, dosen, SKS, atau kelas.',
                ]);
            }
        }

        DB::transaction(function () use ($data, $penugasan) {
            $this->ubahDanCatat($penugasan, collect($data)->except('kelas_ids')->all(), 'Mengubah penugasan ' . $this->ringkas($penugasan));
            $penugasan->kelas()->sync($data['kelas_ids']);
        });

        return redirect()->route('admin.penugasan.index')->with('success', 'Penugasan berhasil diperbarui.');
    }

    public function verifikasi(Penugasan $penugasan)
    {
        $this->ubahDanCatat($penugasan, ['status_verifikasi' => 'terverifikasi'], 'Menandai penugasan terverifikasi');

        return back()->with('success', 'Penugasan ditandai terverifikasi.');
    }

    public function destroy(Penugasan $penugasan)
    {
        if ($penugasan->jadwal()->whereNull('simulasi_id')->exists()) {
            return back()->with('error', 'Tidak dapat dihapus: penugasan ini sudah memiliki jadwal. Hapus jadwalnya terlebih dahulu.');
        }

        $ringkas = $this->ringkas($penugasan);
        $penugasan->delete();   // penugasan_kelas ikut terhapus (cascade)
        ActivityLog::catat('hapus', null, "Menghapus penugasan $ringkas");

        return redirect()->route('admin.penugasan.index')->with('success', 'Penugasan berhasil dihapus.');
    }

    private function opsiTahun(): array
    {
        return TahunAkademik::orderByDesc('kode')->orderBy('periode')->get()
            ->mapWithKeys(fn ($t) => [$t->id => $t->nama_lengkap . ($t->is_aktif ? ' (aktif)' : '')])->all();
    }

    private function opsiForm(TahunAkademik $ta): array
    {
        $kelas = Kelas::select('kelas.*')
            ->join('semester', 'semester.id', '=', 'kelas.semester_id')
            ->where('semester.tahun_akademik_id', $ta->id)
            ->with('semester')
            ->orderBy('semester.angka')->orderBy('kelas.kode')
            ->get()
            ->groupBy(fn ($k) => $k->semester->angka);

        return [
            'opsiMk'    => MataKuliah::orderBy('nama')->get()->mapWithKeys(fn ($m) => [$m->id => "{$m->nama} ({$m->sks} SKS)"])->all(),
            'opsiDosen' => Dosen::orderBy('nama_kunci')->pluck('nama_lengkap', 'id')->all(),
            'kelasPerSemester' => $kelas,
        ];
    }

    private function validasi(Request $request, ?Penugasan $penugasan = null): array
    {
        $data = $request->validate([
            'tahun_akademik_id' => ['required', 'exists:tahun_akademik,id'],
            'mata_kuliah_id'    => ['required', 'exists:mata_kuliah,id'],
            'dosen_id'          => ['nullable', 'exists:dosen,id'],
            'label'             => ['nullable', 'string', 'max:120'],
            'sks_override'      => ['nullable', 'integer', 'between:1,6'],
            'kelas_ids'         => ['required', 'array', 'min:1'],
            'kelas_ids.*'       => ['exists:kelas,id'],
            'status_verifikasi' => ['required', Rule::in(['terverifikasi', 'perlu_verifikasi'])],
            'catatan'           => ['nullable', 'string', 'max:1000'],
        ], [
            'kelas_ids.required' => 'Pilih minimal satu kelas.',
            'kelas_ids.min'      => 'Pilih minimal satu kelas.',
        ]);

        $kelasIds = array_values(array_unique(array_map('intval', $data['kelas_ids'])));

        // Semua kelas harus milik periode yang sama dengan penugasan
        $salah = Kelas::whereIn('id', $kelasIds)
            ->whereHas('semester', fn ($q) => $q->where('tahun_akademik_id', '!=', $data['tahun_akademik_id']))
            ->exists();
        if ($salah) {
            throw ValidationException::withMessages(['kelas_ids' => 'Ada kelas yang bukan milik tahun akademik penugasan ini.']);
        }

        // Cegah penugasan ganda: mata kuliah yang sama dengan himpunan kelas yang persis sama
        sort($kelasIds);
        $kembar = Penugasan::with('kelas')
            ->where('tahun_akademik_id', $data['tahun_akademik_id'])
            ->where('mata_kuliah_id', $data['mata_kuliah_id'])
            ->when($penugasan, fn ($q) => $q->where('id', '!=', $penugasan->id))
            ->get()
            ->contains(fn ($p) => $p->kelas->pluck('id')->map(fn ($i) => (int) $i)->sort()->values()->all() === $kelasIds);
        if ($kembar) {
            throw ValidationException::withMessages(['mata_kuliah_id' => 'Penugasan untuk mata kuliah dan kelas yang sama sudah ada.']);
        }

        $data['kelas_ids'] = $kelasIds;

        return $data;
    }

    private function ringkas(Penugasan $p): string
    {
        $p->loadMissing(['mataKuliah', 'dosen', 'kelas']);

        return \App\Services\JadwalManualService::labelPenugasan($p);
    }
}
