<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Kelas;
use App\Models\Pengumuman;
use App\Models\TahunAkademik;
use App\Services\NotifikasiService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** CRUD pengumuman oleh admin. Pengumuman baru tampil ke pengguna hanya setelah diterbitkan. */
class PengumumanController extends Controller
{
    public const JENIS = [
        'informasi' => 'Informasi', 'perubahan_jadwal' => 'Perubahan Jadwal', 'perubahan_ruangan' => 'Perubahan Ruangan',
        'perubahan_dosen' => 'Perubahan Dosen', 'pembatalan' => 'Pembatalan',
    ];
    public const TARGET = ['semua' => 'Semua pengguna', 'mahasiswa' => 'Semua mahasiswa', 'dosen' => 'Semua dosen', 'kelas' => 'Mahasiswa pada kelas tertentu'];

    public function index(Request $request)
    {
        $daftar = Pengumuman::with(['kelas', 'pembuat'])
            ->when($request->q, fn ($q, $k) => $q->where(fn ($w) => $w->where('judul', 'like', "%$k%")->orWhere('isi', 'like', "%$k%")))
            ->when($request->status === 'terbit', fn ($q) => $q->whereNotNull('dipublikasikan_pada'))
            ->when($request->status === 'draf', fn ($q) => $q->whereNull('dipublikasikan_pada'))
            ->when($request->target, fn ($q, $v) => $q->where('target', $v))
            ->when($request->jenis, fn ($q, $v) => $q->where('jenis', $v))
            ->latest('id')
            ->paginate(10)->withQueryString();

        return view('admin.pengumuman.index', ['daftar' => $daftar, 'opsiJenis' => self::JENIS, 'opsiTarget' => self::TARGET]);
    }

    public function create()
    {
        return view('admin.pengumuman.form', ['item' => null] + $this->opsiForm());
    }

    public function store(Request $request, NotifikasiService $notifikasi)
    {
        $data = $this->validasi($request);
        $terbit = (bool) $data['terbitkan'];
        unset($data['terbitkan']);

        $p = Pengumuman::create($data + ['dibuat_oleh' => auth()->id(), 'dipublikasikan_pada' => $terbit ? now() : null]);
        ActivityLog::catat('tambah', $p, "Membuat pengumuman \"{$this->ringkas($p->judul)}\"" . ($terbit ? ' dan menerbitkannya' : ' sebagai draf'));

        return redirect()->route('admin.pengumuman.index')->with('success', $this->pesanTerbit($p, $terbit ? $notifikasi->pengumumanBaru($p) : null, 'Pengumuman berhasil dibuat'));
    }

    public function edit(Pengumuman $pengumuman)
    {
        return view('admin.pengumuman.form', ['item' => $pengumuman] + $this->opsiForm($pengumuman));
    }

    public function update(Request $request, Pengumuman $pengumuman, NotifikasiService $notifikasi)
    {
        $data = $this->validasi($request);
        $terbitkan = (bool) $data['terbitkan'] && $pengumuman->dipublikasikan_pada === null;   // yang sudah terbit tidak dikirim ulang
        unset($data['terbitkan']);

        $lama = $pengumuman->only(['judul', 'jenis', 'target', 'kelas_id']);
        $pengumuman->update($data + ($terbitkan ? ['dipublikasikan_pada' => now()] : []));
        ActivityLog::catat('ubah', $pengumuman, "Mengubah pengumuman \"{$this->ringkas($pengumuman->judul)}\"" . ($terbitkan ? ' dan menerbitkannya' : ''), $lama, $pengumuman->only(array_keys($lama)));

        return redirect()->route('admin.pengumuman.index')->with('success', $this->pesanTerbit($pengumuman, $terbitkan ? $notifikasi->pengumumanBaru($pengumuman) : null, 'Pengumuman berhasil diperbarui'));
    }

    public function terbitkan(Pengumuman $pengumuman, NotifikasiService $notifikasi)
    {
        if ($pengumuman->dipublikasikan_pada) {
            return back()->with('error', 'Pengumuman ini sudah terbit.');
        }
        $pengumuman->update(['dipublikasikan_pada' => now()]);
        ActivityLog::catat('publikasi', $pengumuman, "Menerbitkan pengumuman \"{$this->ringkas($pengumuman->judul)}\"");

        return back()->with('success', $this->pesanTerbit($pengumuman, $notifikasi->pengumumanBaru($pengumuman), 'Pengumuman diterbitkan'));
    }

    public function tarik(Pengumuman $pengumuman, NotifikasiService $notifikasi)
    {
        if (! $pengumuman->dipublikasikan_pada) {
            return back()->with('error', 'Pengumuman ini masih berupa draf.');
        }
        $pengumuman->update(['dipublikasikan_pada' => null]);
        $notifikasi->cabutPengumuman($pengumuman);
        ActivityLog::catat('publikasi', $pengumuman, "Menarik pengumuman \"{$this->ringkas($pengumuman->judul)}\" menjadi draf");

        return back()->with('success', 'Pengumuman ditarik; tidak lagi tampil dan notifikasinya dihapus dari penerima.');
    }

    public function destroy(Pengumuman $pengumuman, NotifikasiService $notifikasi)
    {
        $judul = $pengumuman->judul;
        $notifikasi->cabutPengumuman($pengumuman);
        $pengumuman->delete();
        ActivityLog::catat('hapus', null, "Menghapus pengumuman \"{$this->ringkas($judul)}\"");

        return redirect()->route('admin.pengumuman.index')->with('success', 'Pengumuman berhasil dihapus.');
    }

    private function validasi(Request $request): array
    {
        $data = $request->validate([
            'judul'     => ['required', 'string', 'max:200'],
            'isi'       => ['required', 'string', 'max:5000'],
            'jenis'     => ['required', Rule::in(array_keys(self::JENIS))],
            'target'    => ['required', Rule::in(array_keys(self::TARGET))],
            'kelas_id'  => ['nullable', 'required_if:target,kelas', 'exists:kelas,id'],
            'terbitkan' => ['nullable', 'boolean'],
        ], [
            'kelas_id.required_if' => 'Pilih kelas bila sasaran adalah kelas tertentu.',
        ]);

        $data['judul'] = trim(preg_replace('/\s+/', ' ', $data['judul']));
        $data['isi'] = trim($data['isi']);
        $data['kelas_id'] = $data['target'] === 'kelas' ? $data['kelas_id'] : null;
        $data['terbitkan'] = (bool) ($data['terbitkan'] ?? false);

        return $data;
    }

    /** Judul dipotong agar deskripsi log (maks 255 karakter) tidak melampaui batas kolom. */
    private function ringkas(string $judul): string
    {
        return \Illuminate\Support\Str::limit($judul, 100);
    }

    private function pesanTerbit(Pengumuman $p, ?int $penerima, string $awal): string
    {
        return $penerima === null ? "$awal sebagai draf." : "$awal dan diterbitkan. Notifikasi dikirim ke $penerima pengguna.";
    }

    private function opsiForm(?Pengumuman $p = null): array
    {
        $idTa = TahunAkademik::aktif()?->id;
        $kelas = Kelas::select('kelas.*')->join('semester', 'semester.id', '=', 'kelas.semester_id')->with('semester')
            ->where(fn ($q) => $q->where('semester.tahun_akademik_id', $idTa)->orWhere('kelas.id', $p?->kelas_id))
            ->orderBy('semester.angka')->orderBy('kelas.kode')->get()
            ->mapWithKeys(fn ($k) => [$k->id => "Sem {$k->semester->angka} - {$k->kode}"])->all();

        return ['opsiJenis' => self::JENIS, 'opsiTarget' => self::TARGET, 'opsiKelas' => $kelas];
    }
}
