<?php

namespace App\Http\Controllers\Admin;

use App\Exports\TabelExport;
use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Dosen;
use App\Models\Jadwal;
use App\Models\Kelas;
use App\Models\TahunAkademik;
use App\Models\KonfigurasiPenjadwalan;
use App\Services\DokumenJadwalService;
use App\Services\EksporJadwalService;
use App\Services\PengaturanService;
use App\Services\Impor\ImporJadwalService;
use App\Services\Impor\PembacaBerkas;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Excel as TipeExcel;
use Maatwebsite\Excel\Facades\Excel;
use Throwable;

/** Impor dan ekspor jadwal (Excel, CSV, PDF). */
class ImporEksporController extends Controller
{
    public function index()
    {
        $ta = TahunAkademik::aktif();

        return view('admin.impor-ekspor.index', [
            'ta'     => $ta,
            'kelas'  => $ta ? Kelas::whereHas('semester', fn ($q) => $q->where('tahun_akademik_id', $ta->id))->orderBy('kode')->pluck('kode', 'id') : collect(),
            'dosen'  => Dosen::orderBy('nama_lengkap')->pluck('nama_lengkap', 'id'),
            'status' => Jadwal::STATUS,
            'pejabat' => collect(self::KUNCI_PEJABAT)->mapWithKeys(fn ($k) => [$k => PengaturanService::nilai("pejabat_$k")])->all(),
        ]);
    }

    // ---------------- Ekspor ----------------

    /** Kunci konfigurasi untuk pejabat penanda tangan (diingat dari ekspor terakhir). */
    private const KUNCI_PEJABAT = ['dekan_nama', 'dekan_nidn', 'kaprodi_nama', 'kaprodi_nidn'];

    public function ekspor(Request $request, EksporJadwalService $layanan, DokumenJadwalService $dokumen)
    {
        $ta = TahunAkademik::aktif();
        if (! $ta) {
            return back()->with('error', 'Belum ada tahun akademik aktif.');
        }

        $data = $request->validate([
            'jenis'    => ['required', 'in:mahasiswa,dosen,data'],
            'format'   => ['required', 'in:xlsx,csv,pdf'],
            'susunan'  => ['nullable', 'in:otomatis,hari,kelas'],
            'semester' => ['nullable', 'integer', 'between:1,8'],
            'kelas_id' => ['nullable', 'integer', 'exists:kelas,id'],
            'dosen_id' => ['nullable', 'integer', 'exists:dosen,id'],
            'status'   => ['nullable', 'in:' . implode(',', array_keys(Jadwal::STATUS))],
            'tanggal'  => ['nullable', 'date'],
            'dekan_nama' => ['nullable', 'string', 'max:150'], 'dekan_nidn' => ['nullable', 'string', 'max:30'],
            'kaprodi_nama' => ['nullable', 'string', 'max:150'], 'kaprodi_nidn' => ['nullable', 'string', 'max:30'],
        ]);

        if ($data['format'] === 'csv' && $data['jenis'] !== 'data') {
            return back()->withInput()->with('error', 'CSV hanya tersedia untuk jenis "Data datar". Pilih Excel atau PDF untuk dokumen mahasiswa/dosen.');
        }
        if ($data['format'] === 'pdf' && $data['jenis'] === 'data') {
            return back()->withInput()->with('error', 'Data datar (untuk impor ulang) hanya tersedia dalam Excel atau CSV.');
        }

        $jadwal = $layanan->jadwal($ta, $data);
        ActivityLog::catat('ekspor', null, "Mengekspor {$jadwal->count()} jadwal (jenis {$data['jenis']}, format {$data['format']}).");

        if ($data['jenis'] === 'data') {
            $export = new TabelExport(EksporJadwalService::JUDUL, $layanan->baris($jadwal), 'Jadwal');
            $nama = EksporJadwalService::namaBerkas($ta, 'jadwal-data', $data['format']);

            return $data['format'] === 'csv' ? Excel::download($export, $nama, TipeExcel::CSV) : Excel::download($export, $nama);
        }

        $baris = $dokumen->dariJadwal($jadwal);
        $susunanDosen = ($data['susunan'] ?? 'otomatis') === 'otomatis' || empty($data['susunan'])
            ? DokumenJadwalService::susunanBawaan($ta->periode) : $data['susunan'];

        if ($data['format'] === 'xlsx') {
            if ($data['jenis'] === 'mahasiswa') {
                $export = new TabelExport(DokumenJadwalService::JUDUL_MAHASISWA, $dokumen->barisExcelMahasiswa($dokumen->susunMahasiswa($baris)), 'Jadwal Mahasiswa');
            } else {
                $export = new TabelExport(DokumenJadwalService::SUSUNAN_DOSEN[$susunanDosen], $dokumen->barisDosen($dokumen->susunDosen($baris), $susunanDosen), 'Jadwal Dosen');
            }

            return Excel::download($export, EksporJadwalService::namaBerkas($ta, 'jadwal-' . $data['jenis'], 'xlsx'));
        }

        // PDF: simpan pejabat yang diisi agar terisi otomatis pada ekspor berikutnya
        foreach (self::KUNCI_PEJABAT as $k) {
            if (! empty($data[$k])) {
                KonfigurasiPenjadwalan::updateOrCreate(['kunci' => "pejabat_$k"], ['nilai' => $data[$k]]);
            }
        }
        PengaturanService::lupakan();
        $tanggal = ! empty($data['tanggal']) ? Carbon::parse($data['tanggal']) : now();
        $umum = [
            'ta' => $ta, 'total' => $jadwal->count(),
            'tanggal' => DokumenJadwalService::tanggalIndonesia($tanggal),
            'pejabat' => [
                'dekan_nama' => $data['dekan_nama'] ?? null, 'dekan_nidn' => $data['dekan_nidn'] ?? null,
                'kaprodi_nama' => $data['kaprodi_nama'] ?? null, 'kaprodi_nidn' => $data['kaprodi_nidn'] ?? null,
            ],
        ];

        $pdf = $data['jenis'] === 'mahasiswa'
            ? Pdf::loadView('admin.impor-ekspor.pdf-mahasiswa', $umum + ['susun' => $dokumen->susunMahasiswa($baris), 'judul' => DokumenJadwalService::JUDUL_MAHASISWA])
            : Pdf::loadView('admin.impor-ekspor.pdf-dosen', $umum + ['susun' => $dokumen->barisDosen($dokumen->susunDosen($baris), $susunanDosen), 'judul' => DokumenJadwalService::SUSUNAN_DOSEN[$susunanDosen]]);

        return $pdf->setPaper('a4', 'landscape')->download(EksporJadwalService::namaBerkas($ta, 'jadwal-' . $data['jenis'], 'pdf'));
    }

    /** Templat kosong: hanya judul kolom. */
    public function templat()
    {
        return Excel::download(new TabelExport(EksporJadwalService::JUDUL, [], 'Impor'), 'templat-impor-jadwal.xlsx');
    }

    // ---------------- Impor ----------------

    public function pratinjau(Request $request, PembacaBerkas $pembaca, ImporJadwalService $impor)
    {
        $ta = TahunAkademik::aktif();
        if (! $ta) {
            return back()->with('error', 'Belum ada tahun akademik aktif.');
        }

        $request->validate([
            'berkas' => ['required', 'file', 'mimes:xlsx,xls,csv,txt,pdf', 'max:10240'],
        ], [], ['berkas' => 'berkas']);

        $berkas = $request->file('berkas');
        $ekstensi = strtolower($berkas->getClientOriginalExtension() ?: 'csv');
        if ($ekstensi === 'txt') {
            $ekstensi = 'csv';
        }
        $token = Str::random(32);
        $path = "impor/$token.$ekstensi";
        Storage::disk('local')->putFileAs('impor', $berkas, "$token.$ekstensi");

        set_time_limit(300);
        try {
            $baca = $pembaca->baca($path, $ekstensi);
            $hasil = $impor->jalankan($baca['baris'], $ta, false);
        } catch (Throwable $e) {
            Storage::disk('local')->delete($path);

            return back()->with('error', 'Berkas tidak dapat dibaca: ' . $e->getMessage());
        }

        return view('admin.impor-ekspor.pratinjau', [
            'token' => $token, 'ekstensi' => $ekstensi, 'nama' => $berkas->getClientOriginalName(), 'sumber' => $baca['sumber'],
            'grup' => $hasil['grup'], 'ringkasan' => $hasil['ringkasan'], 'ditolak' => $baca['ditolak'], 'ta' => $ta,
        ]);
    }

    public function simpan(Request $request, PembacaBerkas $pembaca, ImporJadwalService $impor)
    {
        $data = $request->validate([
            'token'    => ['required', 'regex:/^[A-Za-z0-9]{32}$/'],
            'ekstensi' => ['required', 'in:xlsx,xls,csv,pdf'],
        ]);
        $ta = TahunAkademik::aktif();
        $path = "impor/{$data['token']}.{$data['ekstensi']}";

        if (! $ta || ! Storage::disk('local')->exists($path)) {
            return redirect()->route('admin.impor-ekspor.index')->with('error', 'Berkas impor tidak ditemukan atau sudah diproses. Unggah ulang untuk mengulang.');
        }

        set_time_limit(300);
        try {
            $baca = $pembaca->baca($path, $data['ekstensi']);
            $hasil = $impor->jalankan($baca['baris'], $ta, true);
        } catch (Throwable $e) {
            return redirect()->route('admin.impor-ekspor.index')->with('error', 'Impor gagal dan tidak ada data yang tersimpan: ' . $e->getMessage());
        }
        Storage::disk('local')->delete($path);

        $r = $hasil['ringkasan'];

        return redirect()->route('admin.jadwal.index')->with('success',
            "Impor selesai: {$r['jadwal']} jadwal draft dan {$r['penugasan']} penugasan tanpa jadwal disimpan; {$r['lewati']} dilewati, {$r['galat']} ditolak.");
    }
}
