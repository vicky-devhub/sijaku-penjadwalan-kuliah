<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

/** Notifikasi milik pengguna yang sedang login (semua peran). Setiap pengguna hanya dapat membuka notifikasinya sendiri. */
class NotifikasiController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $daftar = ($request->query('tampil') === 'belum' ? $user->unreadNotifications() : $user->notifications())
            ->latest()->paginate(15)->withQueryString();

        return view('notifikasi.index', ['daftar' => $daftar, 'belumDibaca' => $user->unreadNotifications()->count()]);
    }

    /** Tandai dibaca lalu arahkan ke halaman yang relevan menurut peran. */
    public function buka(Request $request, string $id)
    {
        $notifikasi = $request->user()->notifications()->findOrFail($id);
        $notifikasi->markAsRead();

        return redirect($this->tujuan($request->user(), $notifikasi->data));
    }

    public function bacaSemua(Request $request)
    {
        $request->user()->unreadNotifications->markAsRead();

        return back()->with('success', 'Semua notifikasi ditandai sudah dibaca.');
    }

    /** @param array<string,mixed> $data isi notifikasi */
    private function tujuan(\App\Models\User $user, array $data): string
    {
        $peran = $user->role?->nama;
        $tujuan = $data['tujuan'] ?? null;

        // Notifikasi saran langsung membuka saran terkait (bila masih ada), selain itu ke daftar saran.
        // Pimpinan penerima membuka kotak masuk; pimpinan pengirim membuka sarannya sendiri.
        if ($tujuan === 'saran' && in_array($peran, ['admin', 'pimpinan'], true)) {
            $awalan = match (true) {
                $peran === 'admin'                                                  => 'admin.saran',
                ($data['peristiwa'] ?? null) === 'baru' && $user->menerimaSaran()  => 'pimpinan.saran-masuk',
                default                                                             => 'pimpinan.saran',
            };
            $id = $data['saran_id'] ?? null;

            return $id && \App\Models\Saran::whereKey($id)->exists() ? route("$awalan.show", $id) : route("$awalan.index");
        }

        // Notifikasi persetujuan jadwal: Ketua Program Studi membuka pengajuannya, admin membuka rinciannya.
        if ($tujuan === 'pengajuan' && in_array($peran, ['admin', 'pimpinan'], true)) {
            $id = $data['pengajuan_id'] ?? null;
            $ada = $id && \App\Models\PengajuanJadwal::whereKey($id)->exists();

            return match (true) {
                $peran === 'admin'                    => $ada ? route('admin.publikasi.pengajuan', $id) : route('admin.publikasi.index'),
                $user->bolehMenyetujuiJadwal()        => $ada ? route('pimpinan.pengajuan.show', $id) : route('pimpinan.pengajuan.index'),
                default                               => route('notifikasi.index'),
            };
        }

        // Jadwal diterbitkan: pimpinan membuka jadwal dosen; jadwal dicabut: membuka laporan monitoring (yang belum terjadwal).
        if ($tujuan === 'jadwal_pimpinan' && $peran === 'pimpinan') {
            $cabut = ($data['peristiwa'] ?? null) === 'cabut';

            return route($cabut ? 'pimpinan.laporan.index' : ($user->punyaDataDosen() ? 'pimpinan.jadwal-saya.index' : 'pimpinan.jadwal-dosen.index'));
        }

        $rute = match ([$peran, $tujuan]) {
            ['dosen', 'pengumuman'], ['mahasiswa', 'pengumuman'] => "$peran.pengumuman.index",
            ['dosen', 'jadwal'], ['mahasiswa', 'jadwal']         => "$peran.jadwal.index",
            ['admin', 'pengumuman']                              => 'admin.pengumuman.index',
            ['admin', 'jadwal']                                  => 'admin.publikasi.index',
            default                                              => 'notifikasi.index',
        };

        return route($rute);
    }
}
