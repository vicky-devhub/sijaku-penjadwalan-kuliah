<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\BebanTambahan;
use App\Models\Dosen;
use Illuminate\Http\Request;

/** Beban mengajar di luar jadwal prodi (mis. mengajar di prodi lain), ikut dihitung di Rekap SKS Dosen. */
class BebanTambahanController extends Controller
{
    public function store(Request $request, Dosen $dosen)
    {
        $data = $request->validateWithBag('beban', [
            'tahun_akademik_id' => ['required', 'integer', 'exists:tahun_akademik,id'],
            'mata_kuliah'       => ['required', 'string', 'max:150'],
            'kelas'             => ['nullable', 'string', 'max:80'],
            'jumlah_peserta'    => ['nullable', 'integer', 'between:0,1000'],
            'sks'               => ['required', 'integer', 'between:1,12'],
            'prodi'             => ['required', 'string', 'max:60'],
            'catatan'           => ['nullable', 'string', 'max:255'],
        ], [
            'required' => ':attribute wajib diisi.',
            'max'      => ':attribute terlalu panjang (maksimal :max karakter).',
            'integer'  => ':attribute harus berupa bilangan bulat.',
            'between'  => ':attribute harus antara :min dan :max.',
            'exists'   => ':attribute tidak ditemukan.',
        ], [
            'tahun_akademik_id' => 'Tahun akademik', 'mata_kuliah' => 'Mata kuliah', 'kelas' => 'Kelas',
            'jumlah_peserta' => 'Jumlah peserta', 'sks' => 'SKS', 'prodi' => 'Prodi', 'catatan' => 'Catatan',
        ]);

        $data['mata_kuliah'] = trim(preg_replace('/\s+/', ' ', $data['mata_kuliah']));
        $data['prodi'] = mb_strtoupper(trim($data['prodi']));

        $beban = $dosen->bebanTambahan()->create($data);
        ActivityLog::catat('tambah', $beban, "Menambah beban tambahan {$beban->mata_kuliah} ({$beban->sks} SKS, {$beban->prodi}) untuk {$dosen->nama_lengkap}");

        return redirect()->route('admin.dosen.show', $dosen)->with('success', 'Beban tambahan ditambahkan.');
    }

    public function destroy(BebanTambahan $beban)
    {
        $dosen = $beban->dosen;
        $keterangan = "Menghapus beban tambahan {$beban->mata_kuliah} ({$beban->sks} SKS) dari {$dosen->nama_lengkap}";
        $beban->delete();
        ActivityLog::catat('hapus', null, $keterangan);

        return redirect()->route('admin.dosen.show', $dosen)->with('success', 'Beban tambahan dihapus.');
    }
}
