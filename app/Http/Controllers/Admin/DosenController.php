<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\MencatatPerubahan;
use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Dosen;
use App\Models\JabatanStruktural;
use App\Models\TahunAkademik;
use App\Support\AkunPengguna;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class DosenController extends Controller
{
    use MencatatPerubahan;

    public function index(Request $request)
    {
        $daftar = Dosen::with(['user', 'jabatanStruktural'])->withCount('penugasan')
            ->when($request->q, fn ($q, $kata) => $q->where(fn ($w) => $w->where('nama_lengkap', 'like', "%$kata%")->orWhere('nidn', 'like', "%$kata%")))
            ->when($request->status, fn ($q, $v) => $q->where('status_verifikasi', $v))
            ->when($request->kategori === 'kosong', fn ($q) => $q->whereNull('kategori'),
                fn ($q) => $q->when(array_key_exists((string) $request->kategori, Dosen::KATEGORI), fn ($w) => $w->where('kategori', $request->kategori)))
            ->when($request->akun === 'ada', fn ($q) => $q->whereNotNull('user_id'))
            ->when($request->akun === 'belum', fn ($q) => $q->whereNull('user_id'))
            ->orderBy('nama_kunci')
            ->paginate(20)->withQueryString();

        // Peringatan nama mirip hanya ditampilkan pada halaman daftar tanpa filter
        $mirip = $request->hasAny(['q', 'status', 'akun', 'kategori', 'page']) ? [] : $this->pasanganMirip();

        return view('admin.dosen.index', compact('daftar', 'mirip'));
    }

    public function create()
    {
        return view('admin.dosen.form', ['item' => null] + $this->opsiForm());
    }

    public function store(Request $request)
    {
        $data = $this->validasi($request);

        DB::transaction(function () use ($request, $data) {
            $akun = AkunPengguna::sinkron($request, null, 'dosen', $data['nama_lengkap'], $data['nidn'] ?? null);
            $dosen = Dosen::create($data + ['user_id' => $akun?->id]);
            ActivityLog::catat('tambah', $dosen, "Menambah dosen {$dosen->nama_lengkap}" . ($akun ? ' beserta akun login' : ''));
        });

        return redirect()->route('admin.dosen.index')->with('success', 'Dosen berhasil ditambahkan.');
    }

    public function show(Dosen $dosen)
    {
        $dosen->load(['user', 'jabatanStruktural'])->loadCount(['penugasan', 'jadwal']);

        return view('admin.dosen.show', [
            'item'  => $dosen,
            'mirip' => $this->namaMiripDengan($dosen),
            'beban' => $dosen->bebanTambahan()->with('tahunAkademik')->orderByDesc('tahun_akademik_id')->orderBy('mata_kuliah')->get(),
            'opsiTa' => TahunAkademik::orderByDesc('kode')->orderBy('periode')->get()->mapWithKeys(fn ($t) => [$t->id => $t->nama_lengkap])->all(),
            'taAktif' => TahunAkademik::aktif()?->id,
        ]);
    }

    public function edit(Dosen $dosen)
    {
        return view('admin.dosen.form', ['item' => $dosen->load('user')] + $this->opsiForm());
    }

    public function update(Request $request, Dosen $dosen)
    {
        $data = $this->validasi($request, $dosen);

        DB::transaction(function () use ($request, $data, $dosen) {
            // Akun pimpinan yang ditautkan dikelola di Akun Pimpinan: nama, username, dan sandinya tidak disentuh dari sini.
            $akun = $dosen->user?->hasRole('pimpinan') ? $dosen->user
                : AkunPengguna::sinkron($request, $dosen->user, 'dosen', $data['nama_lengkap'], $data['nidn'] ?? null);
            $this->ubahDanCatat($dosen, $data + ['user_id' => $akun?->id], "Mengubah data dosen {$dosen->nama_lengkap}");
        });

        return redirect()->route('admin.dosen.index')->with('success', 'Data dosen berhasil diperbarui.');
    }

    public function verifikasi(Dosen $dosen)
    {
        $this->ubahDanCatat($dosen, ['status_verifikasi' => 'terverifikasi'], "Menandai dosen {$dosen->nama_lengkap} terverifikasi");

        return back()->with('success', 'Dosen ditandai terverifikasi.');
    }

    public function destroy(Dosen $dosen)
    {
        if ($dosen->penugasan()->exists() || $dosen->jadwal()->exists()) {
            return back()->with('error', 'Tidak dapat dihapus: dosen ini masih memiliki penugasan atau jadwal mengajar.');
        }
        if ($dosen->bebanTambahan()->exists()) {
            return back()->with('error', 'Tidak dapat dihapus: dosen ini masih memiliki beban tambahan. Hapus beban tambahannya terlebih dahulu.');
        }

        $nama = $dosen->nama_lengkap;
        DB::transaction(function () use ($dosen) {
            $akun = $dosen->user;
            $dosen->delete();
            if ($akun && ! $akun->hasRole('pimpinan')) {     // akun pimpinan tetap ada; hanya tautannya yang hilang
                $akun->delete();
            }
        });
        ActivityLog::catat('hapus', null, "Menghapus dosen $nama");

        return redirect()->route('admin.dosen.index')->with('success', 'Dosen berhasil dihapus.');
    }

    private function validasi(Request $request, ?Dosen $dosen = null): array
    {
        $data = $request->validate([
            'nama_lengkap'      => ['required', 'string', 'max:150'],
            'nidn'              => ['nullable', 'digits_between:8,20', Rule::unique('dosen', 'nidn')->ignore($dosen?->id)],
            'email'             => ['nullable', 'email', 'max:150'],
            'no_hp'             => ['nullable', 'string', 'max:20'],
            'status_verifikasi' => ['required', Rule::in(['terverifikasi', 'perlu_verifikasi'])],
            'catatan'           => ['nullable', 'string', 'max:1000'],
            'kategori'              => ['nullable', Rule::in(array_keys(Dosen::KATEGORI))],
            'kualifikasi'           => ['nullable', Rule::in(array_keys(Dosen::KUALIFIKASI))],
            'kode_status'           => ['nullable', 'string', 'max:10'],
            'jabatan_fungsional'    => ['nullable', Rule::in(array_keys(Dosen::FUNGSIONAL))],
            'jabatan_struktural_id' => ['nullable', 'integer', Rule::exists('jabatan_struktural', 'id')],
            'sks_wajib_khusus'      => ['nullable', 'integer', 'min:0', 'max:24'],
            'alasan_sks_khusus'     => ['nullable', 'string', 'max:255'],
        ] + AkunPengguna::aturan($dosen?->user), [
            'nidn.unique'           => 'NIDN sudah terdaftar pada dosen lain.',
            'sks_wajib_khusus.max'  => 'SKS wajib khusus paling banyak 24.',
            'kategori.in'           => 'Kategori dosen tidak dikenal.',
        ]);

        $data['kode_status'] = isset($data['kode_status']) ? strtoupper(trim($data['kode_status'])) : null;
        // Alasan tidak berarti bila tidak ada pengecualian SKS
        if (! isset($data['sks_wajib_khusus'])) {
            $data['alasan_sks_khusus'] = null;
        }

        $data['nama_lengkap'] = trim(preg_replace('/\s+/', ' ', $data['nama_lengkap']));
        $data['nama_kunci']   = Dosen::buatNamaKunci($data['nama_lengkap']);

        $kembar = Dosen::where('nama_kunci', $data['nama_kunci'])->when($dosen, fn ($q) => $q->where('id', '!=', $dosen->id))->first();
        if ($kembar) {
            throw ValidationException::withMessages([
                'nama_lengkap' => "Dosen dengan nama yang sama sudah ada: {$kembar->nama_lengkap}. Gelar dan tanda baca diabaikan saat membandingkan.",
            ]);
        }

        // Kolom akun tidak disimpan di tabel dosen
        return collect($data)->except(['buat_akun', 'username', 'password', 'akun_aktif'])->all();
    }

    private function opsiForm(): array
    {
        return ['opsiJabatan' => JabatanStruktural::orderBy('nama')->get()];
    }

    /** Pasangan nama dosen yang sangat mirip (dugaan duplikat, mis. Hedi vs Hedy). */
    private function pasanganMirip(): array
    {
        $semua = Dosen::orderBy('nama_kunci')->get(['id', 'nama_lengkap', 'nama_kunci']);
        $hasil = [];

        foreach ($semua as $i => $a) {
            foreach ($semua->slice($i + 1) as $b) {
                if ($this->mirip($a->nama_kunci, $b->nama_kunci)) {
                    $hasil[] = [$a, $b];
                }
            }
        }

        return $hasil;
    }

    private function namaMiripDengan(Dosen $dosen)
    {
        return Dosen::where('id', '!=', $dosen->id)->get(['id', 'nama_lengkap', 'nama_kunci'])
            ->filter(fn ($d) => $this->mirip($dosen->nama_kunci, $d->nama_kunci))->values();
    }

    private function mirip(string $a, string $b): bool
    {
        if (strlen($a) > 255 || strlen($b) > 255) {
            return false;
        }

        return abs(strlen($a) - strlen($b)) <= 2 && levenshtein($a, $b) <= 2;
    }
}
