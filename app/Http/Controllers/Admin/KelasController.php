<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\MencatatPerubahan;
use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Kelas;
use App\Models\Ruangan;
use App\Models\Semester;
use App\Models\TahunAkademik;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class KelasController extends Controller
{
    use MencatatPerubahan;

    public const KONSENTRASI = ['JAR' => 'Jaringan (JAR)', 'MUL' => 'Multimedia (MUL)', 'RPL' => 'Rekayasa Perangkat Lunak (RPL)', 'SIG' => 'Sistem Informasi Geografis (SIG)', 'WEB' => 'Web (WEB)'];

    public function index(Request $request)
    {
        // Pertama kali dibuka: tampilkan periode aktif. Pilihan "Semua" mengirim nilai kosong.
        $idTa = $request->has('tahun_akademik_id') ? $request->input('tahun_akademik_id') : TahunAkademik::aktif()?->id;

        $daftar = Kelas::query()
            ->select('kelas.*')
            ->join('semester', 'semester.id', '=', 'kelas.semester_id')
            ->with(['semester.tahunAkademik', 'ruangTetap'])
            ->withCount(['mahasiswa', 'penugasan'])
            ->when($idTa, fn ($q) => $q->where('semester.tahun_akademik_id', $idTa))
            ->when($request->semester, fn ($q, $v) => $q->where('semester.angka', $v))
            ->when($request->tipe, fn ($q, $v) => $q->where('kelas.tipe', $v))
            ->when($request->status, fn ($q, $v) => $q->where('kelas.status_verifikasi', $v))
            ->when($request->q, fn ($q, $kata) => $q->where(fn ($w) => $w->where('kelas.kode', 'like', "%$kata%")->orWhere('kelas.nama', 'like', "%$kata%")))
            ->orderByDesc('semester.tahun_akademik_id')->orderBy('semester.angka')->orderBy('kelas.kode')
            ->paginate(25)->withQueryString();

        return view('admin.kelas.index', [
            'daftar' => $daftar,
            'idTa'   => $idTa,
            'opsiTa' => $this->opsiTahun(),
            'opsiSemester' => array_combine(range(1, 8), array_map(fn ($n) => 'Semester ' . $n, range(1, 8))),
        ]);
    }

    public function create()
    {
        return view('admin.kelas.form', ['item' => null] + $this->opsiForm());
    }

    public function store(Request $request)
    {
        $kelas = Kelas::create($this->validasi($request));
        ActivityLog::catat('tambah', $kelas, "Menambah kelas {$kelas->kode}");

        return redirect()->route('admin.kelas.index')->with('success', 'Kelas berhasil ditambahkan.');
    }

    public function show(Kelas $kelas)
    {
        $kelas->load(['semester.tahunAkademik', 'ruangTetap'])->loadCount(['mahasiswa', 'penugasan', 'jadwal']);

        return view('admin.kelas.show', [
            'item'      => $kelas,
            'mahasiswa' => $kelas->mahasiswa()->orderBy('nim')->limit(100)->get(),
        ]);
    }

    public function edit(Kelas $kelas)
    {
        return view('admin.kelas.form', ['item' => $kelas] + $this->opsiForm());
    }

    public function update(Request $request, Kelas $kelas)
    {
        $this->ubahDanCatat($kelas, $this->validasi($request, $kelas), "Mengubah kelas {$kelas->kode}");

        return redirect()->route('admin.kelas.index')->with('success', 'Kelas berhasil diperbarui.');
    }

    public function verifikasi(Kelas $kelas)
    {
        $this->ubahDanCatat($kelas, ['status_verifikasi' => 'terverifikasi'], "Menandai kelas {$kelas->kode} terverifikasi");

        return back()->with('success', "Kelas {$kelas->kode} ditandai terverifikasi.");
    }

    public function destroy(Kelas $kelas)
    {
        if ($kelas->mahasiswa()->exists() || $kelas->penugasan()->exists() || $kelas->jadwal()->exists()) {
            return back()->with('error', 'Tidak dapat dihapus: kelas ini masih memiliki mahasiswa, penugasan, atau jadwal.');
        }

        $kode = $kelas->kode;
        $kelas->delete();
        ActivityLog::catat('hapus', null, "Menghapus kelas $kode");

        return redirect()->route('admin.kelas.index')->with('success', 'Kelas berhasil dihapus.');
    }

    private function opsiTahun(): array
    {
        return TahunAkademik::orderByDesc('kode')->orderBy('periode')->get()
            ->mapWithKeys(fn ($t) => [$t->id => $t->nama_lengkap . ($t->is_aktif ? ' (aktif)' : '')])->all();
    }

    private function opsiForm(): array
    {
        $semester = Semester::with('tahunAkademik')->orderByDesc('tahun_akademik_id')->orderBy('angka')->get()
            ->mapWithKeys(fn ($s) => [$s->id => $s->tahunAkademik->nama_lengkap . ' - ' . $s->nama])->all();

        $ruangan = Ruangan::orderBy('kode')->get()->mapWithKeys(fn ($r) => [$r->id => $r->kode . ' - ' . $r->nama])->all();

        return ['opsiSemester' => $semester, 'opsiRuangan' => $ruangan, 'opsiKonsentrasi' => self::KONSENTRASI];
    }

    private function validasi(Request $request, ?Kelas $kelas = null): array
    {
        $request->merge(['kode' => trim(preg_replace('/\s+/', ' ', (string) $request->input('kode')))]);

        $data = $request->validate([
            'semester_id' => ['required', 'exists:semester,id'],
            'kode'        => ['required', 'string', 'max:40', Rule::unique('kelas', 'kode')->where('semester_id', $request->input('semester_id'))->ignore($kelas?->id)],
            'nama'        => ['required', 'string', 'max:80'],
            'tipe'        => ['required', Rule::in(['reguler', 'konsentrasi', 'gabungan'])],
            'konsentrasi' => ['nullable', Rule::in(array_keys(self::KONSENTRASI)), 'required_if:tipe,konsentrasi'],
            'kelompok'    => ['nullable', 'integer', 'between:1,20'],
            'jumlah_mhs'  => ['nullable', 'integer', 'between:0,500'],
            'ruang_tetap_id'    => ['nullable', 'exists:ruangan,id'],
            'status_verifikasi' => ['required', Rule::in(['terverifikasi', 'perlu_verifikasi'])],
            'catatan'           => ['nullable', 'string', 'max:1000'],
        ], [
            'kode.unique'           => 'Kode kelas tersebut sudah ada pada semester yang sama.',
            'konsentrasi.required_if' => 'Konsentrasi wajib dipilih untuk kelas bertipe konsentrasi.',
        ]);

        if ($data['tipe'] === 'reguler') {
            $data['konsentrasi'] = null;
            $data['kelompok']    = null;
        }

        return $data;
    }
}
