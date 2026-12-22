<?php

namespace App\Http\Controllers\Admin;

use App\Exports\TabelExport;
use App\Http\Controllers\Controller;
use App\Services\Impor\ImporDosenService;
use App\Services\Impor\PembacaDosen;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;
use Throwable;

/** Impor data kepegawaian dosen dari Excel/CSV (templat atau lembar Rekap SKS Dosen), dengan pratinjau sebelum disimpan. */
class ImporDosenController extends Controller
{
    private const FOLDER = 'impor-dosen';

    public function index()
    {
        return view('admin.impor-dosen.index');
    }

    public function templat()
    {
        return Excel::download(new TabelExport(PembacaDosen::JUDUL, [], 'Dosen'), 'templat-impor-dosen.xlsx');
    }

    public function pratinjau(Request $request, PembacaDosen $pembaca, ImporDosenService $impor)
    {
        $request->validate([
            'berkas'       => ['required', 'file', 'mimes:xlsx,xls,csv,txt', 'max:10240'],
            'lewati_mirip' => ['nullable', 'boolean'],
        ]);

        $berkas = $request->file('berkas');
        $ekstensi = strtolower($berkas->getClientOriginalExtension() ?: 'csv');
        if ($ekstensi === 'txt') {
            $ekstensi = 'csv';
        }
        $token = Str::random(32);
        $path = self::FOLDER . "/$token.$ekstensi";
        Storage::disk('local')->putFileAs(self::FOLDER, $berkas, "$token.$ekstensi");

        $opsi = ['lewati_mirip' => $request->boolean('lewati_mirip')];

        set_time_limit(300);
        try {
            $baca = $pembaca->baca($path, $ekstensi);
            $hasil = $impor->jalankan($baca['baris'], $opsi, false);
        } catch (Throwable $e) {
            Storage::disk('local')->delete($path);

            return back()->withInput()->with('error', 'Berkas tidak dapat dibaca: ' . $e->getMessage());
        }

        Storage::disk('local')->put(self::FOLDER . "/$token.json", json_encode($opsi));

        return view('admin.impor-dosen.pratinjau', [
            'token' => $token, 'ekstensi' => $ekstensi, 'nama' => $berkas->getClientOriginalName(),
            'baris' => $hasil['baris'], 'ringkasan' => $hasil['ringkasan'], 'ditolak' => $baca['ditolak'], 'opsi' => $opsi,
        ]);
    }

    public function simpan(Request $request, PembacaDosen $pembaca, ImporDosenService $impor)
    {
        $data = $request->validate([
            'token'    => ['required', 'regex:/^[A-Za-z0-9]{32}$/'],
            'ekstensi' => ['required', 'in:xlsx,xls,csv'],
        ]);
        $path = self::FOLDER . "/{$data['token']}.{$data['ekstensi']}";
        $pathOpsi = self::FOLDER . "/{$data['token']}.json";
        $disk = Storage::disk('local');

        if (! $disk->exists($path) || ! $disk->exists($pathOpsi)) {
            return redirect()->route('admin.impor-dosen.index')->with('error', 'Berkas impor tidak ditemukan atau sudah diproses. Unggah ulang untuk mengulang.');
        }
        $opsi = ['lewati_mirip' => (bool) (json_decode($disk->get($pathOpsi), true)['lewati_mirip'] ?? false)];

        set_time_limit(300);
        try {
            $baca = $pembaca->baca($path, $data['ekstensi']);
            $hasil = $impor->jalankan($baca['baris'], $opsi, true);
        } catch (Throwable $e) {
            return redirect()->route('admin.impor-dosen.index')->with('error', 'Impor gagal dan tidak ada data yang tersimpan: ' . $e->getMessage());
        }
        $disk->delete([$path, $pathOpsi]);

        $r = $hasil['ringkasan'];

        return redirect()->route('admin.dosen.index')->with('success',
            "Impor selesai: {$r['baru']} dosen baru (perlu verifikasi), {$r['perbarui']} diperbarui, {$r['tetap']} tanpa perubahan, {$r['lewati']} dilewati, {$r['galat']} ditolak.");
    }
}
