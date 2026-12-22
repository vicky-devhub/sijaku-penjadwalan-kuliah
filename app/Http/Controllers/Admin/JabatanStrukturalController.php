<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\MencatatPerubahan;
use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\JabatanStruktural;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Daftar jabatan struktural dan SKS wajibnya. Tampil di Pengaturan > SKS Wajib Dosen. */
class JabatanStrukturalController extends Controller
{
    use MencatatPerubahan;

    public function store(Request $request)
    {
        $data = $this->validasi($request);
        $jabatan = JabatanStruktural::create($data);
        ActivityLog::catat('tambah', $jabatan, "Menambah jabatan struktural {$jabatan->nama} ({$jabatan->sks_wajib} SKS wajib)");

        return $this->kembali('Jabatan struktural ditambahkan.');
    }

    public function update(Request $request, JabatanStruktural $jabatan)
    {
        $data = $this->validasi($request, $jabatan);
        $this->ubahDanCatat($jabatan, $data, "Mengubah jabatan struktural {$jabatan->nama}");

        return $this->kembali('Jabatan struktural diperbarui.');
    }

    public function destroy(JabatanStruktural $jabatan)
    {
        $dipakai = $jabatan->dosen()->count();
        if ($dipakai > 0) {
            return back()->with('error', "Jabatan \"{$jabatan->nama}\" masih dipakai $dipakai dosen. Ubah jabatan dosen tersebut terlebih dahulu.");
        }

        $nama = $jabatan->nama;
        $jabatan->delete();
        ActivityLog::catat('hapus', null, "Menghapus jabatan struktural $nama");

        return $this->kembali('Jabatan struktural dihapus.');
    }

    private function validasi(Request $request, ?JabatanStruktural $jabatan = null): array
    {
        $data = $request->validateWithBag('jabatan', [
            'nama'       => ['required', 'string', 'max:80', Rule::unique('jabatan_struktural', 'nama')->ignore($jabatan?->id)],
            'sks_wajib'  => ['required', 'integer', 'between:0,24'],
            'keterangan' => ['nullable', 'string', 'max:255'],
        ], [
            'required'    => ':attribute wajib diisi.',
            'max'         => ':attribute terlalu panjang (maksimal :max karakter).',
            'integer'     => ':attribute harus berupa bilangan bulat.',
            'between'     => ':attribute harus antara :min dan :max.',
            'nama.unique' => 'Nama jabatan sudah ada.',
        ], ['nama' => 'Nama jabatan', 'sks_wajib' => 'SKS wajib', 'keterangan' => 'Keterangan']);

        $data['nama'] = trim(preg_replace('/\s+/', ' ', $data['nama']));

        return $data;
    }

    private function kembali(string $pesan)
    {
        return redirect()->route('admin.pengaturan.bagian', 'sks')->with('success', $pesan);
    }
}
