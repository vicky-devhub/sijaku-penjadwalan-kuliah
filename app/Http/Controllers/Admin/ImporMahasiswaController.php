<?php

namespace App\Http\Controllers\Admin;

use App\Exports\TabelExport;
use App\Http\Controllers\Controller;
use App\Models\TahunAkademik;
use App\Services\Impor\ImporMahasiswaService;
use App\Services\Impor\PembacaMahasiswa;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;
use Throwable;

/** Impor data mahasiswa dari Excel/CSV, dengan pratinjau sebelum disimpan. */
class ImporMahasiswaController extends Controller
{
    public function index()
    {
        return view('admin.impor-mahasiswa.index', ['ta' => TahunAkademik::aktif()]);
    }

    public function templat()
    {
        return Excel::download(new TabelExport(PembacaMahasiswa::JUDUL, [], 'Mahasiswa'), 'templat-impor-mahasiswa.xlsx');
    }

    public function pratinjau(Request $request, PembacaMahasiswa $pembaca, ImporMahasiswaService $impor)
    {
        $ta = TahunAkademik::aktif();
        if (! $ta) {
            return back()->with('error', 'Belum ada tahun akademik aktif.');
        }

        $data = $request->validate([
            'berkas'    => ['required', 'file', 'mimes:xlsx,xls,csv,txt', 'max:10240'],
            'duplikat'  => ['required', 'in:' . implode(',', ImporMahasiswaService::DUPLIKAT)],
            'buat_akun' => ['nullable', 'boolean'],
            'password'  => ['nullable', 'required_if:buat_akun,1', 'string', 'min:8', 'max:100'],
        ], [
            'password.required_if' => 'Kata sandi awal wajib diisi bila akun dibuat.',
            'password.min'         => 'Kata sandi awal minimal 8 karakter.',
        ]);

        $berkas = $request->file('berkas');
        $ekstensi = strtolower($berkas->getClientOriginalExtension() ?: 'csv');
        if ($ekstensi === 'txt') {
            $ekstensi = 'csv';
        }
        $token = Str::random(32);
        $path = "impor-mahasiswa/$token.$ekstensi";
        Storage::disk('local')->putFileAs('impor-mahasiswa', $berkas, "$token.$ekstensi");

        $opsi = ['duplikat' => $data['duplikat'], 'buat_akun' => $request->boolean('buat_akun'), 'password' => $data['password'] ?? null];

        set_time_limit(300);
        try {
            $baca = $pembaca->baca($path, $ekstensi);
            $hasil = $impor->jalankan($baca['baris'], $ta, $opsi, false);
        } catch (Throwable $e) {
            Storage::disk('local')->delete($path);

            return back()->withInput($request->except('password'))->with('error', 'Berkas tidak dapat dibaca: ' . $e->getMessage());
        }

        // Pilihan disimpan bersama berkas (kata sandi terenkripsi) agar tidak melewati formulir pratinjau.
        Storage::disk('local')->put("impor-mahasiswa/$token.json", json_encode([
            'duplikat' => $opsi['duplikat'], 'buat_akun' => $opsi['buat_akun'],
            'password' => $opsi['password'] ? Crypt::encryptString($opsi['password']) : null,
        ]));

        return view('admin.impor-mahasiswa.pratinjau', [
            'token' => $token, 'ekstensi' => $ekstensi, 'nama' => $berkas->getClientOriginalName(), 'ta' => $ta,
            'baris' => $hasil['baris'], 'ringkasan' => $hasil['ringkasan'], 'ditolak' => $baca['ditolak'], 'opsi' => $opsi,
        ]);
    }

    public function simpan(Request $request, PembacaMahasiswa $pembaca, ImporMahasiswaService $impor)
    {
        $data = $request->validate([
            'token'    => ['required', 'regex:/^[A-Za-z0-9]{32}$/'],
            'ekstensi' => ['required', 'in:xlsx,xls,csv'],
        ]);
        $ta = TahunAkademik::aktif();
        $path = "impor-mahasiswa/{$data['token']}.{$data['ekstensi']}";
        $pathOpsi = "impor-mahasiswa/{$data['token']}.json";
        $disk = Storage::disk('local');

        if (! $ta || ! $disk->exists($path) || ! $disk->exists($pathOpsi)) {
            return redirect()->route('admin.impor-mahasiswa.index')->with('error', 'Berkas impor tidak ditemukan atau sudah diproses. Unggah ulang untuk mengulang.');
        }

        $tersimpan = json_decode($disk->get($pathOpsi), true) ?: [];
        $opsi = [
            'duplikat' => $tersimpan['duplikat'] ?? 'lewati', 'buat_akun' => (bool) ($tersimpan['buat_akun'] ?? false),
            'password' => ! empty($tersimpan['password']) ? Crypt::decryptString($tersimpan['password']) : null,
        ];

        set_time_limit(300);
        try {
            $baca = $pembaca->baca($path, $data['ekstensi']);
            $hasil = $impor->jalankan($baca['baris'], $ta, $opsi, true);
        } catch (Throwable $e) {
            return redirect()->route('admin.impor-mahasiswa.index')->with('error', 'Impor gagal dan tidak ada data yang tersimpan: ' . $e->getMessage());
        }
        $disk->delete([$path, $pathOpsi]);

        $r = $hasil['ringkasan'];

        return redirect()->route('admin.mahasiswa.index')->with('success',
            "Impor selesai: {$r['baru']} mahasiswa baru, {$r['perbarui']} diperbarui, {$r['lewati']} dilewati, {$r['galat']} ditolak, {$r['akun']} akun dibuat.");
    }
}
