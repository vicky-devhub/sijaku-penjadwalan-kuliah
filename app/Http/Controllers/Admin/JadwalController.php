<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\JadwalTidakValidException;
use App\Http\Controllers\Controller;
use App\Models\Dosen;
use App\Models\Jadwal;
use App\Models\Kelas;
use App\Models\Penugasan;
use App\Models\Ruangan;
use App\Models\TahunAkademik;
use App\Services\JadwalManualService;
use App\Services\NotifikasiService;
use Illuminate\Database\Eloquent\Collection as KoleksiEloquent;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class JadwalController extends Controller
{
    public function __construct(private JadwalManualService $layanan)
    {
    }

    public function index(Request $request)
    {
        $idTa = $request->has('tahun_akademik_id') ? $request->input('tahun_akademik_id') : TahunAkademik::aktif()?->id;

        $daftar = Jadwal::resmi()
            ->with(['mataKuliah', 'dosen', 'ruangan', 'kelas'])
            ->when($idTa, fn ($q, $v) => $q->where('tahun_akademik_id', $v))
            ->when($request->hari, fn ($q, $v) => $q->where('hari', $v))
            ->when($request->status, fn ($q, $v) => $q->where('status', $v))
            ->when($request->dosen_id, fn ($q, $v) => $q->where('dosen_id', $v))
            ->when($request->ruangan_id, fn ($q, $v) => $q->where('ruangan_id', $v))
            ->when($request->kelas_id, fn ($q, $v) => $q->whereHas('kelas', fn ($w) => $w->where('kelas.id', $v)))
            ->when($request->semester, fn ($q, $v) => $q->whereHas('kelas.semester', fn ($w) => $w->where('angka', $v)))
            ->when($request->q, fn ($q, $kata) => $q->whereHas('mataKuliah', fn ($m) => $m->where('nama', 'like', "%$kata%")))
            ->orderBy('hari')->orderBy('jam_mulai')->orderBy('id')
            ->paginate(25)->withQueryString();

        return view('admin.jadwal.index', [
            'daftar'       => $daftar,
            'opsiTa'       => TahunAkademik::orderByDesc('kode')->orderBy('periode')->get()->mapWithKeys(fn ($t) => [$t->id => $t->nama_lengkap . ($t->is_aktif ? ' (aktif)' : '')])->all(),
            'idTa'         => $idTa,
            'opsiSemester' => array_combine(range(1, 8), array_map(fn ($n) => 'Semester ' . $n, range(1, 8))),
            'opsiDosen'    => Dosen::orderBy('nama_kunci')->pluck('nama_lengkap', 'id')->all(),
            'opsiRuangan'  => Ruangan::orderBy('kode')->pluck('kode', 'id')->all(),
        ]);
    }

    public function create(Request $request)
    {
        $ta = TahunAkademik::aktif();
        if (! $ta) {
            return redirect()->route('admin.tahun-akademik.index')->with('error', 'Atur tahun akademik aktif terlebih dahulu.');
        }

        // Hanya penugasan yang belum punya jadwal
        $belum = Penugasan::with(['mataKuliah', 'dosen', 'kelas'])
            ->where('tahun_akademik_id', $ta->id)
            ->whereDoesntHave('jadwal', fn ($q) => $q->whereNull('simulasi_id')->whereNotIn('status', ['revised', 'archived']))
            ->get()
            ->sortBy(fn ($p) => $p->mataKuliah?->nama . '|' . $p->kelas->pluck('kode')->implode(','))
            ->mapWithKeys(fn ($p) => [$p->id => JadwalManualService::labelPenugasan($p)])->all();

        return view('admin.jadwal.form', [
            'item'        => null,
            'opsiPenugasan' => $belum,
            'penugasanDipilih' => $request->input('penugasan_id'),
        ] + $this->opsiBersama());
    }

    public function store(Request $request)
    {
        $data = $this->validasi($request);

        try {
            $jadwal = $this->layanan->simpan($data, null, $request->boolean('abaikan_peringatan'));
        } catch (JadwalTidakValidException $e) {
            return $this->kembaliDenganHasil($e);
        }

        return redirect()->route('admin.jadwal.index')->with('success', 'Jadwal berhasil disimpan sebagai Draft (selesai pukul ' . substr($jadwal->jam_selesai, 0, 5) . ').');
    }

    public function edit(Jadwal $jadwal)
    {
        $jadwal->load(['penugasan.mataKuliah', 'penugasan.dosen', 'penugasan.kelas']);

        return view('admin.jadwal.form', [
            'item'          => $jadwal,
            'opsiPenugasan' => [$jadwal->penugasan_id => JadwalManualService::labelPenugasan($jadwal->penugasan)],
            'penugasanDipilih' => $jadwal->penugasan_id,
        ] + $this->opsiBersama());
    }

    public function update(Request $request, Jadwal $jadwal)
    {
        $request->merge(['penugasan_id' => $jadwal->penugasan_id]);   // penugasan tidak dapat diganti
        $data = $this->validasi($request);

        try {
            $this->layanan->simpan($data, $jadwal, $request->boolean('abaikan_peringatan'));
        } catch (JadwalTidakValidException $e) {
            return $this->kembaliDenganHasil($e);
        }

        return redirect()->route('admin.jadwal.index')->with('success', 'Jadwal berhasil diperbarui.');
    }

    public function destroy(Jadwal $jadwal)
    {
        try {
            $this->layanan->hapus($jadwal);
        } catch (JadwalTidakValidException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('admin.jadwal.index')->with('success', 'Jadwal berhasil dihapus.');
    }

    /** Pemeriksaan langsung (AJAX) dari formulir, tanpa menyimpan. */
    public function cek(Request $request)
    {
        $data = $request->validate([
            'penugasan_id' => ['required', 'exists:penugasan,id'],
            'hari'         => ['required', 'integer', 'between:1,6'],
            'jam_mulai'    => ['required', 'date_format:H:i'],
            'ruangan_id'   => ['nullable', 'exists:ruangan,id'],
            'jadwal_id'    => ['nullable', 'exists:jadwal,id'],
        ]);

        $ada = isset($data['jadwal_id']) ? Jadwal::find($data['jadwal_id']) : null;

        return response()->json($this->layanan->periksa($data, $ada));
    }

    public function kunci(Jadwal $jadwal)
    {
        $this->layanan->kunci($jadwal, ! $jadwal->is_terkunci);

        return back()->with('success', $jadwal->is_terkunci ? 'Jadwal dikunci.' : 'Kunci jadwal dibuka.');
    }

    public function status(Request $request, Jadwal $jadwal, NotifikasiService $notifikasi)
    {
        $baru = $request->validate(['status' => ['required', Rule::in(array_keys(Jadwal::STATUS))]])['status'];

        $lama = $jadwal->status;
        try {
            $this->layanan->ubahStatus($jadwal, $baru);
        } catch (JadwalTidakValidException $e) {
            $pesan = $e->getMessage();
            foreach ($e->hasil['bentrok'] as $b) {
                $pesan .= ' ' . $b['pesan'];
            }

            return back()->with('error', trim($pesan));
        }

        // Jadwal terbit atau ditarik dari publikasi: beri tahu dosen dan mahasiswa terkait
        if ($baru === 'published') {
            $notifikasi->jadwalBerubah(new KoleksiEloquent([$jadwal]), 'terbit');
        } elseif ($lama === 'published') {
            $notifikasi->jadwalBerubah(new KoleksiEloquent([$jadwal]), 'cabut');
        }

        return back()->with('success', 'Status jadwal diubah menjadi ' . Jadwal::STATUS[$baru] . '.');
    }

    private function opsiBersama(): array
    {
        return [
            'opsiHari'    => Jadwal::HARI,
            'opsiRuangan' => Ruangan::where('is_aktif', true)->orderBy('jenis', 'desc')->orderBy('kode')->get()
                ->mapWithKeys(fn ($r) => [$r->id => $r->kode . ' (' . ($r->jenis === 'lab' ? 'lab' : 'kelas') . ')'])->all(),
            'slotJam'     => ['07:30', '08:20', '09:10', '10:00', '10:50', '11:40', '12:30', '13:00', '13:50', '14:40', '15:30', '16:20', '17:10', '18:00', '09:00', '13:30'],
        ];
    }

    private function validasi(Request $request): array
    {
        return $request->validate([
            'penugasan_id' => ['required', 'exists:penugasan,id'],
            'hari'         => ['required', 'integer', 'between:1,6'],
            'jam_mulai'    => ['required', 'date_format:H:i'],
            'ruangan_id'   => ['required', 'exists:ruangan,id'],
            'catatan'      => ['nullable', 'string', 'max:500'],
        ], [
            'jam_mulai.date_format' => 'Format jam harus JJ:MM, contoh 07:30.',
            'ruangan_id.required'   => 'Pilih ruangan.',
        ]);
    }

    private function kembaliDenganHasil(JadwalTidakValidException $e)
    {
        return back()->withInput()
            ->with('hasil_cek', $e->hasil)
            ->withErrors(['jadwal' => $e->getMessage()]);
    }
}
