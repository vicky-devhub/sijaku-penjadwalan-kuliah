<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Jadwal;
use App\Models\JabatanStruktural;
use App\Services\LatarLoginService;
use App\Services\LogoService;
use App\Services\PengaturanService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Pengaturan, dibagi lima halaman: identitas sistem dan logo, institusi dan tanda tangan, aturan jadwal, SKS wajib dosen, masa simpan data. */
class PengaturanController extends Controller
{
    /** slug => [judul, penjelasan, kelompok pada PengaturanService::DEFINISI]. Urutan = urutan submenu. */
    public const BAGIAN = [
        'identitas' => ['Identitas Sistem dan Logo', 'Tampil di sidebar, halaman masuk, judul tab browser. Perubahan berlaku segera.', 'tampilan'],
        'institusi' => ['Institusi dan Tanda Tangan', 'Dipakai pada kepala dan blok tanda tangan PDF jadwal. Nama dan NIDN pejabat boleh dikosongkan; PDF lalu memuat garis titik-titik untuk diisi manual.', 'institusi'],
        'jadwal'    => ['Aturan Jadwal', 'Dipakai deteksi bentrok, penjadwalan otomatis, dan simulasi. Perubahan berlaku untuk pemeriksaan berikutnya; jadwal yang sudah ada tidak diubah otomatis.', 'jadwal'],
        'sks'       => ['SKS Wajib Dosen', 'Beban mengajar wajib per semester. Urutan penentuan: SKS wajib khusus pada data dosen, lalu SKS wajib jabatan struktural, lalu nilai dasar menurut kategori dosen. Dipakai pada rekap SKS dosen.', 'sks'],
        'retensi'   => ['Masa Simpan Data', 'Dipakai perintah pembersihan harian php artisan sistem:bersihkan. Data yang lebih tua dari batas ini dihapus.', 'retensi'],
    ];

    /** Kolom di luar DEFINISI yang termasuk pada tiap halaman. */
    private const TAMBAHAN = [
        'identitas' => ['logo', 'hapus_logo', 'latar_login', 'hapus_latar_login', 'login_ikut_utama'],
        'jadwal'    => ['hari_aktif', 'hari_aktif.*'],
    ];

    /** /admin/pengaturan membuka halaman pertama. */
    public function index()
    {
        return redirect()->route('admin.pengaturan.bagian', array_key_first(self::BAGIAN));
    }

    public function tampil(string $bagian, PengaturanService $layanan)
    {
        $this->pastikanBagian($bagian);

        return view('admin.pengaturan.bagian', [
            'bagian'   => $bagian,
            'judul'    => self::BAGIAN[$bagian][0],
            'catatan'  => self::BAGIAN[$bagian][1],
            'nilai'    => $layanan->semua(),
            'logoUrl'  => LogoService::url(),
            'latarUrl' => LatarLoginService::url(),
            'definisi' => PengaturanService::DEFINISI,
            'tema'        => PengaturanService::TEMA,
            'warnaUtama'  => PengaturanService::warnaUtama(),
            'warnaAksen'  => PengaturanService::warnaAksen(),
            'hari'     => PengaturanService::HARI,
            'jabatan'  => $bagian === 'sks' ? JabatanStruktural::withCount('dosen')->orderBy('nama')->get() : collect(),
        ]);
    }

    public function update(Request $request, string $bagian, PengaturanService $layanan)
    {
        $this->pastikanBagian($bagian);

        $data = $request->validate($this->aturan($bagian), $this->pesan(), $this->nama());
        if ($bagian === 'jadwal') {
            $this->periksaUrutanJam($data);
        }
        if ($bagian === 'identitas') {
            $this->periksaWarna($data);
            foreach (['warna_utama', 'warna_aksen'] as $k) {
                $data[$k] = strtoupper($data[$k]);
            }
            // Kosong = panel masuk mengikuti warna utama. Warna khusus hanya disimpan bila kotak "Ikuti warna utama" tidak dicentang.
            $khusus = $request->boolean('login_ikut_utama') ? null : ($data['warna_login'] ?? null);
            $data['warna_login'] = blank($khusus) ? '' : strtoupper($khusus);
            unset($data['login_ikut_utama']);
        }

        $berubah = DB::transaction(function () use ($layanan, $data, $request, $bagian) {
            $berubah = $layanan->simpan($data);

            if ($bagian === 'identitas') {
                $berubah = array_merge($berubah, $this->simpanGambar($request, LogoService::class, 'logo', 'hapus_logo'), $this->simpanGambar($request, LatarLoginService::class, 'latar_login', 'hapus_latar_login'));
            }

            if ($berubah) {
                $daftar = implode(', ', array_map(fn ($k) => PengaturanService::label($k), $berubah));
                ActivityLog::catat('ubah', null, Str::limit('Mengubah pengaturan: ' . $daftar, 250, '...'));
            }

            return $berubah;
        });

        if (! $berubah) {
            return back()->with('success', 'Tidak ada perubahan untuk disimpan.');
        }

        $pesan = 'Pengaturan disimpan (' . count($berubah) . ' item diubah).';
        if ($bagian === 'jadwal' && ($jadwalLuar = $this->jadwalDiLuarAturan()) > 0) {
            $pesan .= " Perhatian: $jadwalLuar jadwal yang sudah ada berada di luar jam atau hari aktif yang baru. Jadwal tidak diubah otomatis; periksa di Deteksi Bentrok.";
        }

        return back()->with('success', $pesan);
    }

    /** Warna utama harus terbaca dengan teks putih; aksen harus kontras terhadap warna utama. */
    private function periksaWarna(array $d): void
    {
        $salah = [];
        if (PengaturanService::kontras($d['warna_utama'], '#FFFFFF') < PengaturanService::KONTRAS_UTAMA_PUTIH) {
            $salah['warna_utama'] = 'Warna utama terlalu terang: teks putih di sidebar dan tombol tidak akan terbaca. Pilih warna yang lebih gelap.';
        } elseif (PengaturanService::kontras($d['warna_aksen'], $d['warna_utama']) < PengaturanService::KONTRAS_AKSEN_UTAMA) {
            $salah['warna_aksen'] = 'Warna aksen terlalu mirip dengan warna utama. Pilih warna aksen yang lebih kontras.';
        }
        if ($salah) {
            throw ValidationException::withMessages($salah);
        }
    }

    private function pastikanBagian(string $bagian): void
    {
        abort_unless(array_key_exists($bagian, self::BAGIAN), 404);
    }

    /** Unggah atau hapus satu gambar (logo atau latar). @return string[] kunci yang berubah */
    private function simpanGambar(Request $request, string $layanan, string $kolom, string $kolomHapus): array
    {
        if ($request->hasFile($kolom)) {
            $layanan::simpan($request->file($kolom));

            return [$kolom];
        }
        if ($request->boolean($kolomHapus) && $layanan::ada()) {
            $layanan::hapus();

            return [$kolom];
        }

        return [];
    }

    /** Aturan hanya untuk kolom milik halaman ini; kolom halaman lain yang ikut terkirim diabaikan. */
    private function aturan(string $bagian): array
    {
        $aturan = ['hari_aktif' => ['required', 'array', 'min:1'], 'hari_aktif.*' => ['integer', 'between:1,6']];

        foreach (array_keys(PengaturanService::DEFINISI['institusi']) as $kunci) {
            $wajib = str_starts_with($kunci, 'pejabat_') ? 'nullable' : 'required';
            $aturan[$kunci] = [$wajib, 'string', str_ends_with($kunci, '_nidn') ? 'max:30' : 'max:150'];
        }

        $aturan = array_merge($aturan, [
            'kota'                  => ['required', 'string', 'max:60'],
            'alamat_institusi'      => ['nullable', 'string', 'max:200'],
            'kontak_institusi'      => ['nullable', 'string', 'max:150'],
            'nama_aplikasi'         => ['required', 'string', 'max:120'],
            'nama_singkat_aplikasi' => ['required', 'string', 'max:40'],
            'singkatan_institusi'   => ['required', 'string', 'max:12'],
            'warna_utama'           => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'warna_aksen'           => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'warna_login'           => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'login_ikut_utama'      => ['nullable', 'boolean'],
            'overlay_login'         => ['required', 'integer', 'between:0,90'],
            'latar_login'           => ['nullable', 'file', 'image', 'mimes:png,jpg,jpeg,webp', 'max:' . LatarLoginService::MAKS_KB, 'dimensions:min_width=800,min_height=500,max_width=6000,max_height=6000'],
            'hapus_latar_login'     => ['nullable', 'boolean'],
            'logo'                  => ['nullable', 'file', 'image', 'mimes:png,jpg,jpeg,webp', 'max:' . LogoService::MAKS_KB, 'dimensions:min_width=64,min_height=64,max_width=3000,max_height=3000'],
            'hapus_logo'            => ['nullable', 'boolean'],
        ]);

        foreach (['jam_mulai_operasional', 'jam_selesai_operasional', 'istirahat_mulai', 'istirahat_selesai', 'jumat_blokir_mulai', 'jumat_blokir_selesai'] as $kunci) {
            $aturan[$kunci] = ['required', 'date_format:H:i'];
        }
        $aturan['menit_per_sks'] = ['required', 'integer', 'between:30,90'];

        foreach (array_keys(PengaturanService::DEFINISI['sks']) as $kunci) {
            $aturan[$kunci] = ['required', 'integer', 'between:0,24'];
        }

        $aturan['retensi_log_hari'] = ['required', 'integer', 'between:30,3650'];
        $aturan['retensi_notifikasi_hari'] = ['required', 'integer', 'between:7,3650'];
        $aturan['retensi_impor_jam'] = ['required', 'integer', 'between:1,168'];

        $milik = array_merge(array_keys(PengaturanService::DEFINISI[self::BAGIAN[$bagian][2]]), self::TAMBAHAN[$bagian] ?? []);

        return array_intersect_key($aturan, array_flip($milik));
    }

    /** Urutan jam harus masuk akal; kesalahan dikembalikan ke kolom terkait. */
    private function periksaUrutanJam(array $d): void
    {
        $salah = [];
        if ($d['jam_mulai_operasional'] >= $d['jam_selesai_operasional']) {
            $salah['jam_selesai_operasional'] = 'Jam kuliah paling akhir harus setelah jam paling awal.';
        }
        if ($d['istirahat_mulai'] >= $d['istirahat_selesai']) {
            $salah['istirahat_selesai'] = 'Istirahat selesai harus setelah istirahat mulai.';
        }
        if ($d['jumat_blokir_mulai'] >= $d['jumat_blokir_selesai']) {
            $salah['jumat_blokir_selesai'] = 'Jeda Jumat selesai harus setelah jeda Jumat mulai.';
        }
        if ($d['istirahat_mulai'] < $d['jam_mulai_operasional'] || $d['istirahat_selesai'] > $d['jam_selesai_operasional']) {
            $salah['istirahat_mulai'] = 'Istirahat harus berada di dalam jam kuliah.';
        }

        if ($salah) {
            throw ValidationException::withMessages($salah);
        }
    }

    /** Jadwal resmi (bukan versi lama) di luar hari aktif atau jam operasional yang berlaku sekarang. */
    private function jadwalDiLuarAturan(): int
    {
        PengaturanService::lupakan();
        $buka = PengaturanService::nilai('jam_mulai_operasional') . ':00';
        $tutup = PengaturanService::nilai('jam_selesai_operasional') . ':00';

        return Jadwal::whereNotIn('status', ['revised', 'archived'])
            ->where(fn ($q) => $q->whereNotIn('hari', PengaturanService::hariAktif())->orWhere('jam_mulai', '<', $buka)->orWhere('jam_selesai', '>', $tutup))
            ->count();
    }

    private function pesan(): array
    {
        return [
            'required'    => ':attribute wajib diisi.',
            'max'         => ':attribute terlalu panjang (maksimal :max karakter).',
            'integer'     => ':attribute harus berupa bilangan bulat.',
            'between'     => ':attribute harus antara :min dan :max.',
            'date_format' => ':attribute harus berformat JJ:MM, contoh 07:30.',
            'logo.image'      => 'Logo harus berupa gambar PNG, JPG, atau WebP.',
            'logo.mimes'      => 'Logo harus berformat PNG, JPG, atau WebP (SVG tidak diterima).',
            'logo.max'        => 'Ukuran logo maksimal 1 MB.',
            'logo.dimensions' => 'Ukuran logo minimal 64x64 piksel dan maksimal 3000x3000 piksel.',
            'logo.uploaded'   => 'Logo gagal diunggah. Periksa ukuran berkas.',
            'latar_login.image'      => 'Gambar latar harus berupa PNG, JPG, atau WebP.',
            'latar_login.mimes'      => 'Gambar latar harus berformat PNG, JPG, atau WebP (SVG tidak diterima).',
            'latar_login.max'        => 'Ukuran gambar latar maksimal 2 MB.',
            'latar_login.dimensions' => 'Ukuran gambar latar minimal 800x500 piksel dan maksimal 6000x6000 piksel.',
            'warna_utama.regex'      => 'Warna harus berformat #RRGGBB, contoh #0B2A5B.',
            'warna_aksen.regex'      => 'Warna harus berformat #RRGGBB, contoh #C9A227.',
            'warna_login.regex'      => 'Warna harus berformat #RRGGBB, contoh #0B2A5B.',
            'hari_aktif.required' => 'Pilih minimal satu hari kuliah.',
            'hari_aktif.min'      => 'Pilih minimal satu hari kuliah.',
        ];
    }

    private function nama(): array
    {
        $nama = ['hari_aktif' => 'Hari kuliah aktif', 'logo' => 'Logo', 'latar_login' => 'Gambar latar'];
        foreach (PengaturanService::DEFINISI as $kelompok) {
            foreach ($kelompok as $kunci => $d) {
                $nama[$kunci] = $d[0];
            }
        }

        return $nama;
    }
}
