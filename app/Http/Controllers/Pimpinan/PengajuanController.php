<?php

namespace App\Http\Controllers\Pimpinan;

use App\Exceptions\JadwalTidakValidException;
use App\Http\Controllers\Controller;
use App\Models\PengajuanJadwal;
use App\Services\PengajuanService;
use Illuminate\Http\Request;

/** Persetujuan jadwal oleh Ketua Program Studi: meninjau pengajuan per semester, lalu menyetujui atau menolak. */
class PengajuanController extends Controller
{
    public function index()
    {
        return view('pimpinan.pengajuan.index', [
            'menunggu' => PengajuanJadwal::menunggu()->with('tahunAkademik')->oldest('id')->get(),
            'riwayat'  => PengajuanJadwal::where('status', '!=', 'menunggu')->with('tahunAkademik')->latest('id')->limit(30)->get(),
        ]);
    }

    public function show(PengajuanJadwal $pengajuan)
    {
        return view('pimpinan.pengajuan.show', self::dataTinjau($pengajuan) + [
            'bisaPutuskan' => true,
            'kembali'      => route('pimpinan.pengajuan.index'),
        ]);
    }

    /**
     * Data halaman tinjau (dipakai juga oleh admin): rincian jadwal dari salinan saat diajukan.
     * Pengajuan lama tanpa salinan yang masih menunggu memakai jadwal terikatnya.
     *
     * @return array{pengajuan:PengajuanJadwal,baris:array<int,array<string,string>>}
     */
    public static function dataTinjau(PengajuanJadwal $pengajuan): array
    {
        $baris = $pengajuan->rincian;
        if ($baris === null && $pengajuan->status === 'menunggu') {
            $baris = $pengajuan->jadwal()->with(['mataKuliah', 'dosen', 'ruangan', 'kelas'])->orderBy('hari')->orderBy('jam_mulai')->get()->map(fn ($j) => [
                'hari' => $j->nama_hari, 'jam' => substr($j->jam_mulai, 0, 5) . '-' . substr($j->jam_selesai, 0, 5), 'mk' => $j->mataKuliah->nama,
                'kelas' => $j->kelas->sortBy('kode')->pluck('kode')->implode(', '), 'dosen' => $j->dosen?->nama_lengkap ?? '-', 'ruangan' => $j->ruangan?->kode ?? '-',
            ])->all();
        }

        return ['pengajuan' => $pengajuan->load('tahunAkademik'), 'baris' => $baris];
    }

    public function setujui(Request $request, PengajuanJadwal $pengajuan, PengajuanService $layanan)
    {
        $data = $request->validate(['catatan' => ['nullable', 'string', 'max:500']]);

        try {
            $layanan->setujui($pengajuan, $request->user(), $data['catatan'] ?? null);
        } catch (JadwalTidakValidException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('pimpinan.pengajuan.index')->with('success', "Jadwal semester {$pengajuan->semester} disetujui. Admin dapat mempublikasikannya.");
    }

    public function tolak(Request $request, PengajuanJadwal $pengajuan, PengajuanService $layanan)
    {
        $data = $request->validate(['catatan' => ['required', 'string', 'min:5', 'max:500']]);

        try {
            $layanan->tolak($pengajuan, $request->user(), $data['catatan']);
        } catch (JadwalTidakValidException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('pimpinan.pengajuan.index')->with('success', "Pengajuan semester {$pengajuan->semester} ditolak dan dikembalikan ke admin.");
    }
}
