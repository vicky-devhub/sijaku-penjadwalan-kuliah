<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Jadwal;
use App\Exceptions\JadwalTidakValidException;
use App\Models\Kelas;
use App\Models\PengajuanJadwal;
use App\Models\TahunAkademik;
use App\Services\PengajuanService;
use App\Services\PublikasiService;
use Illuminate\Http\Request;

/** Publikasi jadwal secara massal per semester atau kelas, serta pengajuan persetujuan ke Ketua Program Studi (10D). */
class PublikasiController extends Controller
{
    public function index(Request $request, PublikasiService $layanan, PengajuanService $pengajuanLayanan)
    {
        $ta = TahunAkademik::aktif();
        $semester = $request->integer('semester') ?: null;
        $kelasId = $request->integer('kelas_id') ?: null;

        // Kartu status yang diklik: tampilkan daftar jadwal berstatus itu pada lingkup yang sama.
        $statusDipilih = array_key_exists((string) $request->query('status'), Jadwal::STATUS) ? (string) $request->query('status') : null;
        $daftar = $ta && $statusDipilih
            ? $layanan->lingkup($ta->id, $semester, $kelasId)->where('status', $statusDipilih)
                ->with(['mataKuliah', 'dosen', 'ruangan', 'kelas.semester'])
                ->orderBy('hari')->orderBy('jam_mulai')->orderBy('id')
                ->paginate(20)->withQueryString()->fragment('daftar-jadwal')
            : null;

        return view('admin.publikasi.index', [
            'ta'       => $ta,
            'semester' => $semester,
            'kelasId'  => $kelasId,
            'hitung'   => $ta ? $layanan->hitung($ta->id, $semester, $kelasId) : [],
            'kelas'    => $ta ? Kelas::whereHas('semester', fn ($q) => $q->where('tahun_akademik_id', $ta->id))->orderBy('kode')->pluck('kode', 'id') : collect(),
            'status'   => Jadwal::STATUS,
            'statusDipilih' => $statusDipilih,
            'daftar'   => $daftar,
            'pengajuan' => $ta ? PengajuanJadwal::where('tahun_akademik_id', $ta->id)->latest('id')->limit(10)->get() : collect(),
            'siapDiajukan' => $ta && $semester ? $pengajuanLayanan->dapatDiajukan($ta->id, $semester)->count() : null,
        ]);
    }

    /** Ajukan seluruh jadwal Draft/Under Review satu semester untuk disetujui Ketua Program Studi. */
    public function ajukan(Request $request, PengajuanService $layanan)
    {
        $data = $request->validate([
            'semester' => ['required', 'integer', 'between:1,8'],
            'catatan'  => ['nullable', 'string', 'max:500'],
        ]);
        $ta = TahunAkademik::aktif();
        if (! $ta) {
            return back()->with('error', 'Belum ada tahun akademik aktif.');
        }

        try {
            $p = $layanan->ajukan($ta->id, (int) $data['semester'], $request->user(), $data['catatan'] ?? null);
        } catch (JadwalTidakValidException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('admin.publikasi.index')->with('success', "Semester {$p->semester}: {$p->jumlah_jadwal} jadwal diajukan ke Ketua Program Studi.");
    }

    /** Rincian dan riwayat satu pengajuan (hanya baca). */
    public function pengajuan(PengajuanJadwal $pengajuan)
    {
        return view('pimpinan.pengajuan.show', \App\Http\Controllers\Pimpinan\PengajuanController::dataTinjau($pengajuan) + [
            'bisaPutuskan' => false,
            'kembali'      => route('admin.publikasi.index'),
        ]);
    }

    public function batal(PengajuanJadwal $pengajuan, PengajuanService $layanan, Request $request)
    {
        try {
            $layanan->batalkan($pengajuan, $request->user());
        } catch (JadwalTidakValidException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "Pengajuan semester {$pengajuan->semester} dibatalkan; jadwal kembali ke Draft.");
    }

    public function proses(Request $request, PublikasiService $layanan)
    {
        $data = $request->validate([
            'aksi'     => ['required', 'in:' . implode(',', array_keys(PublikasiService::AKSI))],
            'semester' => ['nullable', 'integer', 'between:1,8'],
            'kelas_id' => ['nullable', 'integer', 'exists:kelas,id'],
        ]);
        $ta = TahunAkademik::aktif();
        if (! $ta) {
            return back()->with('error', 'Belum ada tahun akademik aktif.');
        }

        $hasil = $layanan->proses($data['aksi'], $ta->id, $data['semester'] ?? null, $data['kelas_id'] ?? null);
        $label = PublikasiService::AKSI[$data['aksi']];
        $kembali = redirect()->route('admin.publikasi.index', array_filter(['semester' => $data['semester'] ?? null, 'kelas_id' => $data['kelas_id'] ?? null]));

        if ($hasil['total'] === 0) {
            return $kembali->with('error', "$label: tidak ada jadwal yang memenuhi syarat pada lingkup ini.");
        }
        $pesan = "$label: {$hasil['berhasil']} dari {$hasil['total']} jadwal berhasil.";
        if ($hasil['gagal']) {
            $pesan .= ' Gagal: ' . collect($hasil['gagal'])->take(5)->map(fn ($g) => $g['jadwal'] . ' (' . $g['pesan'] . ')')->implode('; ')
                . (count($hasil['gagal']) > 5 ? '; dan ' . (count($hasil['gagal']) - 5) . ' lainnya' : '') . '.';
        }

        return $kembali->with($hasil['gagal'] && ! $hasil['berhasil'] ? 'error' : 'success', $pesan);
    }
}
