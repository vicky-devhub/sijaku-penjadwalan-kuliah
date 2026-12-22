<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Dosen;
use App\Models\Jadwal;
use App\Models\KetersediaanDosen;
use App\Models\KetersediaanRuangan;
use App\Models\Ruangan;
use App\Services\ConflictDetectionService;
use Illuminate\Http\Request;

/**
 * Ketersediaan dosen (tidak bisa / preferensi) dan ruangan (tidak tersedia).
 * Dipakai oleh deteksi bentrok dan penjadwalan otomatis.
 */
class KetersediaanController extends Controller
{
    public function index(Request $request)
    {
        $jenis = $request->query('jenis') === 'ruangan' ? 'ruangan' : 'dosen';

        $daftar = $jenis === 'dosen'
            ? KetersediaanDosen::with('dosen')->when($request->integer('dosen_id'), fn ($q, $v) => $q->where('dosen_id', $v))->orderBy('dosen_id')->orderBy('hari')->orderBy('jam_mulai')->get()
            : KetersediaanRuangan::with('ruangan')->when($request->integer('ruangan_id'), fn ($q, $v) => $q->where('ruangan_id', $v))->orderBy('ruangan_id')->orderBy('hari')->orderBy('jam_mulai')->get();

        return view('admin.ketersediaan.index', [
            'jenis'   => $jenis,
            'daftar'  => $daftar,
            'dosen'   => Dosen::orderBy('nama_lengkap')->pluck('nama_lengkap', 'id'),
            'ruangan' => Ruangan::orderBy('kode')->get()->mapWithKeys(fn ($r) => [$r->id => $r->kode . ' - ' . $r->nama]),
        ]);
    }

    public function store(Request $request)
    {
        $jenis = $request->input('jenis') === 'ruangan' ? 'ruangan' : 'dosen';
        $data = $request->validate([
            'dosen_id'   => [$jenis === 'dosen' ? 'required' : 'nullable', 'integer', 'exists:dosen,id'],
            'ruangan_id' => [$jenis === 'ruangan' ? 'required' : 'nullable', 'integer', 'exists:ruangan,id'],
            'hari'       => ['required', 'integer', 'between:1,6'],
            'jam_mulai'  => ['required', 'date_format:H:i'],
            'jam_selesai' => ['required', 'date_format:H:i', 'after:jam_mulai'],
            'tipe'       => ['nullable', 'in:tidak_bisa,preferensi'],
            'keterangan' => ['nullable', 'string', 'max:255'],
        ]);

        if ($jenis === 'dosen') {
            $baris = KetersediaanDosen::create([
                'dosen_id' => $data['dosen_id'], 'hari' => $data['hari'], 'jam_mulai' => $data['jam_mulai'], 'jam_selesai' => $data['jam_selesai'],
                'tipe' => $data['tipe'] ?? 'tidak_bisa', 'keterangan' => $data['keterangan'] ?? null,
            ]);
            $terdampak = $baris->tipe === 'tidak_bisa' ? $this->terdampak('dosen_id', $data['dosen_id'], $data) : 0;
            ActivityLog::catat('tambah', $baris, 'Menambah ketersediaan dosen ' . $baris->dosen->nama_lengkap . ' (' . Jadwal::HARI[$baris->hari] . " {$data['jam_mulai']}-{$data['jam_selesai']}, {$baris->tipe})");
        } else {
            $baris = KetersediaanRuangan::create([
                'ruangan_id' => $data['ruangan_id'], 'hari' => $data['hari'], 'jam_mulai' => $data['jam_mulai'], 'jam_selesai' => $data['jam_selesai'],
                'keterangan' => $data['keterangan'] ?? null,
            ]);
            $terdampak = $this->terdampak('ruangan_id', $data['ruangan_id'], $data);
            ActivityLog::catat('tambah', $baris, 'Menambah ketidaktersediaan ruangan ' . $baris->ruangan->kode . ' (' . Jadwal::HARI[$baris->hari] . " {$data['jam_mulai']}-{$data['jam_selesai']})");
        }

        $pesan = 'Ketersediaan disimpan.';
        if ($terdampak) {
            $pesan .= " Perhatian: $terdampak jadwal yang sudah ada beririsan dengan waktu ini. Periksa di menu Deteksi Bentrok.";
        }

        return redirect()->route('admin.ketersediaan.index', ['jenis' => $jenis])->with('success', $pesan);
    }

    public function destroy(Request $request, string $jenis, int $id)
    {
        $baris = $jenis === 'ruangan' ? KetersediaanRuangan::findOrFail($id) : KetersediaanDosen::findOrFail($id);
        ActivityLog::catat('hapus', null, 'Menghapus data ketersediaan ' . $jenis . " #$id");
        $baris->delete();

        return redirect()->route('admin.ketersediaan.index', ['jenis' => $jenis === 'ruangan' ? 'ruangan' : 'dosen'])->with('success', 'Data ketersediaan dihapus.');
    }

    /** Jumlah jadwal resmi aktif yang beririsan dengan rentang waktu baru. */
    private function terdampak(string $kolom, int $id, array $d): int
    {
        return Jadwal::resmi()->where($kolom, $id)->where('hari', $d['hari'])
            ->whereNotIn('status', ConflictDetectionService::STATUS_DIABAIKAN)
            ->where('jam_mulai', '<', $d['jam_selesai'] . ':00')->where('jam_selesai', '>', $d['jam_mulai'] . ':00')->count();
    }
}
