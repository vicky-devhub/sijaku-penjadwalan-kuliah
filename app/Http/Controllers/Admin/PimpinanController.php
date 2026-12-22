<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Dosen;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Kelola akun pimpinan (Wakil Rektor Bidang Akademik, Dekan). Hanya akun berperan pimpinan yang dapat diakses lewat rute ini. */
class PimpinanController extends Controller
{
    /** Username akun dosen lama yang dinonaktifkan pada penyimpanan terakhir (untuk pesan hasil). */
    private ?string $catatanTautan = null;

    private function pesanTautan(): string
    {
        return $this->catatanTautan ? " Akun dosen lama ({$this->catatanTautan}) dinonaktifkan (tidak dihapus dan tidak lagi tertaut ke dosen)." : '';
    }

    /** Jabatan yang dapat dipilih (config/saran.php). Jabatan akun lama yang di luar daftar tetap dapat dipertahankan saat ubah. */
    private function opsiJabatan(?User $akun = null): array
    {
        $daftar = config('saran.jabatan', []);
        if ($akun?->jabatan && ! in_array($akun->jabatan, $daftar, true)) {
            $daftar[] = $akun->jabatan;
        }

        return array_combine($daftar, $daftar);
    }

    public function index(Request $request)
    {
        $daftar = $this->dasar()->with('dosen')
            ->when($request->q, fn ($q, $kata) => $q->where(fn ($w) => $w->where('name', 'like', "%$kata%")->orWhere('username', 'like', "%$kata%")->orWhere('jabatan', 'like', "%$kata%")))
            ->when($request->filled('aktif'), fn ($q) => $q->where('is_aktif', (bool) $request->aktif))
            ->orderBy('name')->paginate(20)->withQueryString();

        return view('admin.pimpinan.index', compact('daftar'));
    }

    public function create()
    {
        return view('admin.pimpinan.form', ['item' => null, 'jabatan' => $this->opsiJabatan(), 'opsiDosen' => $this->opsiDosen(null)]);
    }

    public function store(Request $request)
    {
        $data = $this->validasi($request, null);
        $akun = DB::transaction(function () use ($data, $request) {
            $akun = User::create([
                'name' => $data['name'], 'username' => $data['username'], 'email' => $data['email'] ?? null, 'jabatan' => $data['jabatan'],
                'password' => $data['password'], 'role_id' => Role::where('nama', 'pimpinan')->value('id'),
                'is_aktif' => $request->boolean('is_aktif'), 'wajib_ganti_sandi' => true,
            ]);
            [$dosen, $dinonaktifkan] = $this->tautkan($akun, $data['dosen_id'] ?? null);
            ActivityLog::catat('tambah', $akun, "Menambah akun pimpinan {$akun->name} ({$akun->jabatan})" . ($dosen ? ", ditautkan ke dosen {$dosen->nama_lengkap}" : '') . ($dinonaktifkan ? ", akun dosen {$dinonaktifkan} dinonaktifkan" : ''));
            $this->catatanTautan = $dinonaktifkan;

            return $akun;
        });

        return redirect()->route('admin.pimpinan.index')->with('success', 'Akun pimpinan berhasil ditambahkan. Pengguna wajib mengganti kata sandi saat pertama masuk.' . $this->pesanTautan());
    }

    public function edit(User $akun)
    {
        $this->pastikanPimpinan($akun);

        return view('admin.pimpinan.form', ['item' => $akun, 'jabatan' => $this->opsiJabatan($akun), 'opsiDosen' => $this->opsiDosen($akun)]);
    }

    public function update(Request $request, User $akun)
    {
        $this->pastikanPimpinan($akun);
        $data = $this->validasi($request, $akun);

        $ubah = ['name' => $data['name'], 'username' => $data['username'], 'email' => $data['email'] ?? null, 'jabatan' => $data['jabatan'], 'is_aktif' => $request->boolean('is_aktif')];
        $sandi = filled($data['password'] ?? null);
        if ($sandi) {
            $ubah['password'] = $data['password'];
            $ubah['wajib_ganti_sandi'] = true;          // sandi diatur admin: wajib diganti saat masuk
        }
        DB::transaction(function () use ($akun, $ubah, $sandi, $data) {
            $akun->update($ubah);
            $lama = $akun->dosen?->id;
            [$dosen, $dinonaktifkan] = $this->tautkan($akun, $data['dosen_id'] ?? null);
            $tautan = ($dosen?->id === $lama) ? '' : ($dosen ? ", ditautkan ke dosen {$dosen->nama_lengkap}" : ', tautan dosen dilepas');
            ActivityLog::catat('ubah', $akun, "Mengubah akun pimpinan {$akun->name}" . ($sandi ? ' (kata sandi diatur ulang)' : '') . $tautan . ($dinonaktifkan ? ", akun dosen {$dinonaktifkan} dinonaktifkan" : ''));
            $this->catatanTautan = $dinonaktifkan;
        });

        return redirect()->route('admin.pimpinan.index')->with('success', 'Akun pimpinan berhasil diperbarui.' . $this->pesanTautan());
    }

    public function destroy(User $akun)
    {
        $this->pastikanPimpinan($akun);
        $nama = $akun->name;
        $akun->delete();
        ActivityLog::catat('hapus', null, "Menghapus akun pimpinan $nama");

        return redirect()->route('admin.pimpinan.index')->with('success', 'Akun pimpinan berhasil dihapus.');
    }

    /**
     * Dosen yang dapat ditautkan: belum punya akun, sudah tertaut ke akun ini, atau punya akun dosen biasa (akun itu akan dinonaktifkan).
     * Dosen yang tertaut ke akun pimpinan lain atau akun selain dosen tidak ditawarkan.
     *
     * @return array<int,string>
     */
    private function opsiDosen(?User $akun): array
    {
        return Dosen::with('user.role')->orderBy('nama_kunci')->get()
            ->filter(fn ($d) => $this->bolehDitautkan($d, $akun))
            ->mapWithKeys(fn ($d) => [$d->id => trim($d->nama_lengkap) . ($d->user && $d->user->id !== $akun?->id ? " (punya akun dosen: {$d->user->username}, akan dinonaktifkan)" : '')])
            ->all();
    }

    private function bolehDitautkan(Dosen $d, ?User $akun): bool
    {
        return $d->user_id === null || $d->user_id === $akun?->id || $d->user?->hasRole('dosen');
    }

    /**
     * Satu akun satu dosen: tautan lama akun ini dilepas lebih dulu, lalu (bila dipilih) dosen baru ditautkan.
     * Akun dosen biasa milik dosen itu dinonaktifkan (tidak dihapus) agar tidak ada dua akun untuk satu orang.
     *
     * @return array{0:?Dosen,1:?string} dosen tertaut dan username akun dosen yang dinonaktifkan
     */
    private function tautkan(User $akun, ?int $dosenId): array
    {
        Dosen::where('user_id', $akun->id)->update(['user_id' => null]);
        if (! $dosenId) {
            return [null, null];
        }
        $dosen = Dosen::with('user.role')->findOrFail($dosenId);
        $dinonaktifkan = null;
        if ($dosen->user && $dosen->user->hasRole('dosen')) {
            $dosen->user->update(['is_aktif' => false]);
            $dinonaktifkan = $dosen->user->username;
        }
        $dosen->update(['user_id' => $akun->id]);

        return [$dosen, $dinonaktifkan];
    }

    private function dasar()
    {
        return User::query()->whereHas('role', fn ($q) => $q->where('nama', 'pimpinan'));
    }

    /** Rute ini tidak boleh dipakai untuk mengubah akun admin, dosen, atau mahasiswa. */
    private function pastikanPimpinan(User $akun): void
    {
        abort_unless($akun->hasRole('pimpinan'), 404);
    }

    private function validasi(Request $request, ?User $akun): array
    {
        return $request->validate([
            'name'     => ['required', 'string', 'max:150'],
            'jabatan'  => ['required', 'string', Rule::in(array_keys($this->opsiJabatan($akun)))],
            'username' => ['required', 'string', 'max:50', 'alpha_dash', Rule::unique('users', 'username')->ignore($akun?->id)],
            'email'    => ['nullable', 'email', 'max:255'],
            'password' => [$akun ? 'nullable' : 'required', 'string', 'min:8', 'max:100'],
            'is_aktif' => ['nullable', 'boolean'],
            'dosen_id' => ['nullable', 'integer', function ($atribut, $nilai, $gagal) use ($akun) {
                $d = $nilai ? Dosen::with('user.role')->find($nilai) : null;
                if (! $d || ! $this->bolehDitautkan($d, $akun)) {
                    $gagal('Dosen tidak ditemukan atau sudah tertaut ke akun lain.');
                }
            }],
        ]);
    }
}
