<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\MencatatPerubahan;
use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Kelas;
use App\Models\Mahasiswa;
use App\Models\TahunAkademik;
use App\Support\AkunPengguna;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class MahasiswaController extends Controller
{
    use MencatatPerubahan;

    public const AGAMA = ['islam' => 'Islam', 'protestan' => 'Kristen Protestan', 'katolik' => 'Katolik', 'hindu' => 'Hindu', 'lainnya' => 'Lainnya'];

    public const JENIS_KELAMIN = ['L' => 'Laki-laki', 'P' => 'Perempuan'];

    public function index(Request $request)
    {
        $daftar = Mahasiswa::with(['kelas.semester', 'user'])
            ->when($request->q, fn ($q, $kata) => $q->where(fn ($w) => $w->where('nama', 'like', "%$kata%")->orWhere('nim', 'like', "%$kata%")))
            ->when($request->kelas_id, fn ($q, $v) => $q->where('kelas_id', $v))
            ->when($request->agama, fn ($q, $v) => $q->where('agama', $v))
            ->when($request->angkatan, fn ($q, $v) => $q->where('angkatan', $v))
            ->when($request->kelas_id === '0', fn ($q) => $q->whereNull('kelas_id'))
            ->orderBy('nim')
            ->paginate(20)->withQueryString();

        return view('admin.mahasiswa.index', [
            'daftar'    => $daftar,
            'opsiKelas' => $this->opsiKelas(),
            'opsiAgama' => self::AGAMA,
        ]);
    }

    public function create()
    {
        return view('admin.mahasiswa.form', ['item' => null] + $this->opsiForm());
    }

    public function store(Request $request)
    {
        $data = $this->validasi($request);

        DB::transaction(function () use ($request, $data) {
            $akun = AkunPengguna::sinkron($request, null, 'mahasiswa', $data['nama'], $data['nim']);
            $mhs  = Mahasiswa::create(collect($data)->except('kelas_tambahan')->all() + ['user_id' => $akun?->id]);
            $mhs->kelasTambahan()->sync($data['kelas_tambahan'] ?? []);
            $mhs->sinkronRiwayatKelas();
            ActivityLog::catat('tambah', $mhs, "Menambah mahasiswa {$mhs->nim} {$mhs->nama}" . ($akun ? ' beserta akun login' : ''));
        });

        return redirect()->route('admin.mahasiswa.index')->with('success', 'Mahasiswa berhasil ditambahkan.');
    }

    public function show(Mahasiswa $mahasiswa)
    {
        $mahasiswa->load(['user', 'kelas.semester.tahunAkademik', 'kelasTambahan.semester', 'riwayatKelas.kelas.semester', 'riwayatKelas.tahunAkademik']);

        return view('admin.mahasiswa.show', [
            'item'        => $mahasiswa,
            'opsiAgama'   => self::AGAMA,
            'opsiJenisKelamin' => self::JENIS_KELAMIN,
        ]);
    }

    public function edit(Mahasiswa $mahasiswa)
    {
        $mahasiswa->load(['user', 'kelasTambahan']);

        return view('admin.mahasiswa.form', ['item' => $mahasiswa] + $this->opsiForm($mahasiswa));
    }

    public function update(Request $request, Mahasiswa $mahasiswa)
    {
        $data = $this->validasi($request, $mahasiswa);

        DB::transaction(function () use ($request, $data, $mahasiswa) {
            $akun = AkunPengguna::sinkron($request, $mahasiswa->user, 'mahasiswa', $data['nama'], $data['nim']);
            $this->ubahDanCatat($mahasiswa, collect($data)->except('kelas_tambahan')->all() + ['user_id' => $akun?->id], "Mengubah data mahasiswa {$mahasiswa->nim}");
            $mahasiswa->kelasTambahan()->sync($data['kelas_tambahan'] ?? []);
            $mahasiswa->sinkronRiwayatKelas();
        });

        return redirect()->route('admin.mahasiswa.index')->with('success', 'Data mahasiswa berhasil diperbarui.');
    }

    public function destroy(Mahasiswa $mahasiswa)
    {
        $label = "{$mahasiswa->nim} {$mahasiswa->nama}";

        DB::transaction(function () use ($mahasiswa) {
            $akun = $mahasiswa->user;
            $mahasiswa->delete();   // kelas tambahan ikut terhapus (cascade)
            $akun?->delete();
        });
        ActivityLog::catat('hapus', null, "Menghapus mahasiswa $label");

        return redirect()->route('admin.mahasiswa.index')->with('success', 'Mahasiswa berhasil dihapus.');
    }

    /** Kelas pada periode aktif (ditambah kelas yang sedang dipakai mahasiswa) sebagai pilihan. */
    private function opsiKelas(?Mahasiswa $mhs = null): array
    {
        $idTa = TahunAkademik::aktif()?->id;
        $dipakai = $mhs ? $mhs->kelasTambahan->pluck('id')->push($mhs->kelas_id)->filter()->all() : [];

        return Kelas::select('kelas.*')
            ->join('semester', 'semester.id', '=', 'kelas.semester_id')
            ->with('semester.tahunAkademik')
            ->where(function ($q) use ($idTa, $dipakai) {
                $q->where('semester.tahun_akademik_id', $idTa)->orWhereIn('kelas.id', $dipakai);
            })
            ->orderByDesc('semester.tahun_akademik_id')->orderBy('semester.angka')->orderBy('kelas.kode')
            ->get()
            ->mapWithKeys(fn ($k) => [$k->id => "Sem {$k->semester->angka} - {$k->kode}"])->all();
    }

    private function opsiForm(?Mahasiswa $mhs = null): array
    {
        return ['opsiKelas' => $this->opsiKelas($mhs), 'opsiAgama' => self::AGAMA, 'opsiJenisKelamin' => self::JENIS_KELAMIN];
    }

    private function validasi(Request $request, ?Mahasiswa $mhs = null): array
    {
        $data = $request->validate([
            'nim'      => ['required', 'digits_between:5,20', Rule::unique('mahasiswa', 'nim')->ignore($mhs?->id)],
            'nama'     => ['required', 'string', 'max:120'],
            'jenis_kelamin' => array_merge($mhs ? ['sometimes'] : [], ['required', Rule::in(array_keys(self::JENIS_KELAMIN))]),
            'kelas_id' => ['nullable', 'exists:kelas,id'],
            'agama'    => ['nullable', Rule::in(array_keys(self::AGAMA))],
            'angkatan' => ['nullable', 'integer', 'between:2000,' . (date('Y') + 1)],
            'kelas_tambahan'   => ['nullable', 'array'],
            'kelas_tambahan.*' => ['exists:kelas,id'],
        ] + AkunPengguna::aturan($mhs?->user), [
            'nim.unique' => 'NIM sudah terdaftar.',
            'jenis_kelamin.required' => 'Jenis kelamin wajib dipilih.',
            'jenis_kelamin.in'       => 'Jenis kelamin harus Laki-laki atau Perempuan.',
        ]);

        $data['nama'] = trim(preg_replace('/\s+/', ' ', $data['nama']));
        $data['kelas_tambahan'] = array_values(array_diff($data['kelas_tambahan'] ?? [], [$data['kelas_id'] ?? null]));

        return collect($data)->except(['buat_akun', 'username', 'password', 'akun_aktif'])->all();
    }
}
