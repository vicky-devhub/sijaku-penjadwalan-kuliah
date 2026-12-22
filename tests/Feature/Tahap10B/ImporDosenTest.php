<?php

namespace Tests\Feature\Tahap10B;

use App\Models\ActivityLog;
use App\Models\Dosen;
use App\Models\JabatanStruktural;
use App\Services\Impor\PembacaDosen;
use App\Services\RekapSksExcel;
use App\Support\TataRekapSks;
use Database\Seeders\JabatanStrukturalSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\Feature\Tahap7\TahapTujuhTestCase;

/** Tahap 10B-3b: impor data dosen dari Excel/CSV dengan pratinjau. */
class ImporDosenTest extends TahapTujuhTestCase
{
    private const JUDUL = ['Nama Dosen', 'Kualifikasi', 'Status', 'Jabatan Fungsional', 'Jabatan Struktural', 'SKS Wajib'];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed(JabatanStrukturalSeeder::class);
        Dosen::whereKey($this->dosen->id)->delete();      // dosen bawaan kelas dasar tes; tes ini menghitung jumlah dosen secara pasti
        $this->actingAs($this->admin);
    }

    private function csv(array $baris, array $judul = self::JUDUL): UploadedFile
    {
        $h = fopen('php://temp', 'r+');
        foreach (array_merge([$judul], $baris) as $b) {
            fputcsv($h, $b);
        }
        rewind($h);

        return UploadedFile::fake()->createWithContent('dosen.csv', stream_get_contents($h));
    }

    private function pratinjau(array $baris, array $opsi = [])
    {
        return $this->post(route('admin.impor-dosen.pratinjau'), $opsi + ['berkas' => $this->csv($baris)]);
    }

    private function impor(array $baris, array $opsi = [])
    {
        $p = $this->pratinjau($baris, $opsi);
        $p->assertOk();

        return $this->post(route('admin.impor-dosen.simpan'), ['token' => $p->viewData('token'), 'ekstensi' => $p->viewData('ekstensi')]);
    }

    private function jabatanId(string $nama): int
    {
        return JabatanStruktural::where('nama', $nama)->value('id');
    }

    private function ada(string $nama, array $tambahan = []): Dosen
    {
        return Dosen::create($tambahan + ['nama_lengkap' => $nama, 'nama_kunci' => Dosen::buatNamaKunci($nama)]);
    }

    // ---------- Halaman ----------

    public function test_halaman_impor_dan_tautan_dari_data_dosen(): void
    {
        $this->get(route('admin.impor-dosen.index'))->assertOk()->assertSee('Impor Data Dosen')->assertSee('Lihat Pratinjau')->assertSee('Unduh Templat Excel');
        $this->get(route('admin.dosen.index'))->assertOk()->assertSee('href="' . route('admin.impor-dosen.index') . '"', false);
        $this->get(route('admin.impor-dosen.templat'))->assertOk()->assertDownload('templat-impor-dosen.xlsx');
    }

    public function test_pratinjau_tidak_menyimpan_apa_pun(): void
    {
        $r = $this->pratinjau([['Budi Uji, S.Kom., M.Kom.', 'S2', 'DTY', 'Lektor', 'Dekan', '3']]);

        $r->assertOk()->assertSee('Budi Uji, S.Kom., M.Kom.')->assertViewHas('ringkasan', fn ($s) => $s['baru'] === 1 && $s['galat'] === 0);
        $this->assertSame(0, Dosen::count());
    }

    // ---------- Dosen baru ----------

    public function test_dosen_baru_dibuat_perlu_verifikasi_tanpa_kategori(): void
    {
        $this->impor([['Budi Uji, S.Kom., M.Kom.', 's2', 'dty', 'LEKTOR', 'WAKIL DEKAN', '6']])->assertRedirect(route('admin.dosen.index'))->assertSessionHas('success');

        $d = Dosen::sole();
        $this->assertSame('Budi Uji, S.Kom., M.Kom.', $d->nama_lengkap);
        $this->assertSame('perlu_verifikasi', $d->status_verifikasi);
        $this->assertNull($d->kategori);                           // dikosongkan sesuai ketentuan
        $this->assertSame('S2', $d->kualifikasi);
        $this->assertSame('DTY', $d->kode_status);
        $this->assertSame('Lektor', $d->jabatan_fungsional);
        $this->assertSame($this->jabatanId('Wakil Dekan'), $d->jabatan_struktural_id);
        $this->assertSame(1, ActivityLog::where('aksi', 'impor')->where('deskripsi', 'like', 'Impor data dosen: 1 baru%')->count());
    }

    public function test_nama_saja_sudah_cukup_dan_tanda_strip_berarti_kosong(): void
    {
        $this->impor([['Cuma Nama, S.Kom.', '-', '-', '_', '-', '']])->assertSessionHas('success');

        $d = Dosen::sole();
        $this->assertNull($d->kualifikasi);
        $this->assertNull($d->kode_status);
        $this->assertNull($d->jabatan_fungsional);
        $this->assertNull($d->jabatan_struktural_id);
    }

    // ---------- Dosen yang sudah ada ----------

    public function test_dosen_lama_hanya_diisi_pada_field_yang_kosong(): void
    {
        $d = $this->ada('Rina Lama, S.Pd., M.Pd.', ['kualifikasi' => 'S3', 'kode_status' => 'DK', 'status_verifikasi' => 'terverifikasi']);

        $p = $this->pratinjau([['Rina Lama, S.Pd., M.Pd.', 'S2', 'DTY', 'Lektor', 'Ka. Lab', '9']]);
        $p->assertOk()->assertSee('Sudah terisi di sistem dan tidak diubah: Kualifikasi, Kode status.');
        $this->post(route('admin.impor-dosen.simpan'), ['token' => $p->viewData('token'), 'ekstensi' => 'csv']);

        $d->refresh();
        $this->assertSame('S3', $d->kualifikasi);                  // tidak ditimpa
        $this->assertSame('DK', $d->kode_status);                  // tidak ditimpa
        $this->assertSame('Lektor', $d->jabatan_fungsional);       // kosong -> diisi
        $this->assertSame($this->jabatanId('Ka. Lab'), $d->jabatan_struktural_id);
        $this->assertSame('terverifikasi', $d->status_verifikasi);  // status verifikasi tidak disentuh
        $this->assertSame(1, Dosen::count());
    }

    public function test_dosen_lama_tanpa_yang_perlu_diisi_berstatus_tanpa_perubahan(): void
    {
        $this->ada('Sudah Lengkap, S.Kom.', ['kualifikasi' => 'S2']);

        $this->pratinjau([['Sudah Lengkap, S.Kom.', 'S2', '', '', '', '']])->assertViewHas('ringkasan', fn ($s) => $s['tetap'] === 1 && $s['perbarui'] === 0 && $s['baru'] === 0);
    }

    public function test_pencocokan_nama_mengabaikan_gelar_dan_tanda_baca(): void
    {
        $this->ada('Ojncet Saoy, S.Si.');

        $this->impor([['Dr. Ojncet Saoy, S.ST, MPS.Sp', 'S2', 'DTY', 'Lektor', '', '']]);

        $this->assertSame(1, Dosen::count());
        $this->assertSame('DTY', Dosen::sole()->kode_status);
    }

    // ---------- SKS wajib: hanya selisih ----------

    public function test_sks_wajib_berkas_tidak_disimpan_hanya_ditampilkan_selisihnya(): void
    {
        $this->ada('Tanpa Jabatan, S.Kom.');

        $p = $this->pratinjau([
            ['Tanpa Jabatan, S.Kom.', '', '', '', '', '6'],         // sistem 12, berkas 6 -> -6
            ['Pak Dekan, M.Pd.', 'S2', 'DTY', 'Lektor', 'DEKAN', '3'],   // sistem 3, berkas 3 -> 0
        ]);

        $p->assertOk()->assertSee('(-6)')->assertViewHas('ringkasan', fn ($s) => $s['selisih'] === 1);
        $baris = collect($p->viewData('baris'));
        $this->assertSame([6, 12, -6], [$baris[0]['sks_excel'], $baris[0]['sks_sistem'], $baris[0]['selisih']]);
        $this->assertSame([3, 3, 0], [$baris[1]['sks_excel'], $baris[1]['sks_sistem'], $baris[1]['selisih']]);

        $this->post(route('admin.impor-dosen.simpan'), ['token' => $p->viewData('token'), 'ekstensi' => 'csv']);
        $this->assertNull(Dosen::where('nama_kunci', 'tanpa jabatan')->value('sks_wajib_khusus'));   // tidak disimpan
    }

    // ---------- Jabatan dan fungsional ----------

    public function test_ejaan_lain_jabatan_dikenali(): void
    {
        $this->impor([
            ['A Satu, S.Kom.', '', '', '', 'KA.PRODI', ''],
            ['B Dua, S.Kom.', '', '', '', 'KETUA PRODI', ''],
            ['C Tiga, S.Kom.', '', '', '', 'KEPALA BIIRO ADMINISTRASI', ''],
            ['D Empat, S.Kom.', '', '', '', 'ka. lab', ''],
            ['E Lima, S.Kom.', '', '', '', 'DIR. SISTEM INFORMASI', ''],
        ]);

        $ids = Dosen::orderBy('nama_kunci')->pluck('jabatan_struktural_id', 'nama_kunci')->all();
        $this->assertSame($this->jabatanId('Ketua Prodi'), $ids['a satu']);
        $this->assertSame($this->jabatanId('Ketua Prodi'), $ids['b dua']);
        $this->assertSame($this->jabatanId('Kepala Biro Administrasi'), $ids['c tiga']);
        $this->assertSame($this->jabatanId('Ka. Lab'), $ids['d empat']);
        $this->assertSame($this->jabatanId('Dir. Sistem Informasi'), $ids['e lima']);
    }

    public function test_jabatan_tidak_dikenal_dilewati_dengan_catatan_dan_tidak_dibuat_otomatis(): void
    {
        $p = $this->pratinjau([['Pak Komdis, M.Pd.', 'S2', 'DTY', 'Lektor', 'KETUA KOMDIS', '']]);

        $p->assertOk()->assertSee('Jabatan struktural "KETUA KOMDIS" belum ada di daftar');
        $this->post(route('admin.impor-dosen.simpan'), ['token' => $p->viewData('token'), 'ekstensi' => 'csv']);

        $this->assertNull(Dosen::sole()->jabatan_struktural_id);
        $this->assertSame(14, JabatanStruktural::count());           // daftar jabatan tidak bertambah
    }

    public function test_jabatan_fungsional_dinormalkan_dan_yang_asing_dicatat(): void
    {
        $p = $this->pratinjau([['F Satu, S.Kom.', '', '', 'ASISTEN AHLI', '', ''], ['F Dua, S.Kom.', '', '', 'Profesor Muda', '', ''], ['F Tiga, S.Kom.', '', '', 'guru besar', '', '']]);
        $p->assertSee('Jabatan fungsional "Profesor Muda" tidak dikenal');
        $this->post(route('admin.impor-dosen.simpan'), ['token' => $p->viewData('token'), 'ekstensi' => 'csv']);

        $f = Dosen::pluck('jabatan_fungsional', 'nama_kunci')->all();
        $this->assertEquals(['f satu' => 'Asisten Ahli', 'f dua' => null, 'f tiga' => 'Guru Besar'], $f);
    }

    public function test_nilai_tidak_valid_dikosongkan_dengan_catatan(): void
    {
        $p = $this->pratinjau([['Salah Isi, S.Kom.', 'Profesi', 'TERLALU_PANJANG_X', '', '', 'banyak']]);

        $p->assertOk()->assertSee('Kualifikasi "Profesi" tidak dikenal')->assertSee('lebih dari 10 karakter')->assertSee('SKS wajib "banyak" tidak valid');
        $this->post(route('admin.impor-dosen.simpan'), ['token' => $p->viewData('token'), 'ekstensi' => 'csv']);

        $d = Dosen::sole();
        $this->assertNull($d->kualifikasi);
        $this->assertNull($d->kode_status);
    }

    // ---------- Duplikat ----------

    public function test_nama_sama_dalam_satu_berkas_hanya_diproses_sekali(): void
    {
        $p = $this->pratinjau([['Kembar Uji, S.Kom.', 'S2', '', '', '', ''], ['Dr. Kembar Uji, M.Kom.', 'S3', '', '', '', '']]);

        $p->assertViewHas('ringkasan', fn ($s) => $s['baru'] === 1 && $s['lewati'] === 1)->assertSee('Nama yang sama sudah ada pada baris 2');
        $this->post(route('admin.impor-dosen.simpan'), ['token' => $p->viewData('token'), 'ekstensi' => 'csv']);

        $this->assertSame(1, Dosen::count());
        $this->assertSame('S2', Dosen::sole()->kualifikasi);          // baris pertama yang dipakai
    }

    public function test_nama_mirip_dosen_lama_diberi_tanda_dan_tetap_dibuat_secara_bawaan(): void
    {
        $this->ada('Taxjneixeto Qekox, S.Kom., M.Kom.');

        $p = $this->pratinjau([['Taxjneito Qekox, S.Kom., M.Kom.', 'S2', 'DK', '', '', '']]);

        $p->assertSee('Namanya mirip dengan "Taxjneixeto Qekox, S.Kom., M.Kom."')->assertViewHas('ringkasan', fn ($s) => $s['baru'] === 1);
        $this->post(route('admin.impor-dosen.simpan'), ['token' => $p->viewData('token'), 'ekstensi' => 'csv']);
        $this->assertSame(2, Dosen::count());
    }

    public function test_opsi_lewati_dosen_mirip(): void
    {
        $this->ada('Taxjneixeto Qekox, S.Kom., M.Kom.');

        $p = $this->pratinjau([['Taxjneito Qekox, S.Kom., M.Kom.', 'S2', 'DK', '', '', '']], ['lewati_mirip' => 1]);

        $p->assertViewHas('ringkasan', fn ($s) => $s['lewati'] === 1 && $s['baru'] === 0);
        $this->post(route('admin.impor-dosen.simpan'), ['token' => $p->viewData('token'), 'ekstensi' => 'csv']);
        $this->assertSame(1, Dosen::count());
    }

    // ---------- Berkas ----------

    public function test_lembar_rekap_sks_dosen_dapat_dibaca_ulang(): void
    {
        $b = fn ($mk) => ['mk' => $mk, 'kelas' => '3A', 'peserta' => 30, 'sks' => 2, 'prodi' => 'INFORMATIKA'];
        $dosen = fn ($nama, $struk, $wajib) => ['nama' => $nama, 'kualifikasi' => 'S2', 'status' => 'DTY', 'fungsional' => 'LEKTOR', 'struktural' => $struk, 'wajib' => $wajib, 'baris' => [$b('MK A'), $b('MK B')]];
        $rencana = TataRekapSks::rencana('REKAP SKS DOSEN PROGRAM STUDI INFORMATIKA', 'SEMESTER GENAP TAHUN AKADEMIK 2025/2026',
            [$dosen('Ehkar Genox, S.Pd., M.Pd.', '-', 12), $dosen('Toxyer, S.Kom., M.Pd.', 'DEKAN', 3)]);

        $berkas = tempnam(sys_get_temp_dir(), 'rekap') . '.xlsx';
        (new Xlsx(app(RekapSksExcel::class)->buat($rencana)))->save($berkas);
        Storage::disk('local')->put('uji/rekap.xlsx', file_get_contents($berkas));
        unlink($berkas);

        $baca = app(PembacaDosen::class)->baca('uji/rekap.xlsx', 'xlsx');

        $this->assertSame([], $baca['ditolak']);
        $this->assertSame(['Ehkar Genox, S.Pd., M.Pd.', 'Toxyer, S.Kom., M.Pd.'], array_column($baca['baris'], 'nama'));   // baris lanjutan dan TOTAL dilewati
        $this->assertSame(['S2', 'DTY', 'LEKTOR', null, 12], [$baca['baris'][0]['kualifikasi'], $baca['baris'][0]['kode_status'], $baca['baris'][0]['fungsional'], $baca['baris'][0]['struktural'], $baca['baris'][0]['sks_wajib']]);
        $this->assertSame(['DEKAN', 3], [$baca['baris'][1]['struktural'], $baca['baris'][1]['sks_wajib']]);
    }

    public function test_berkas_tanpa_kolom_nama_ditolak_dan_tidak_menyisakan_berkas(): void
    {
        $this->post(route('admin.impor-dosen.pratinjau'), ['berkas' => $this->csv([['x', 'y']], ['Kolom A', 'Kolom B'])])
            ->assertSessionHas('error', fn ($p) => str_contains($p, 'NAMA DOSEN'));

        $this->assertSame([], Storage::disk('local')->files('impor-dosen'));
    }

    public function test_jenis_berkas_salah_ditolak(): void
    {
        $this->post(route('admin.impor-dosen.pratinjau'), ['berkas' => UploadedFile::fake()->create('dosen.pdf', 10, 'application/pdf')])->assertSessionHasErrors('berkas');
    }

    public function test_simpan_menghapus_berkas_dan_tidak_bisa_diulang(): void
    {
        $p = $this->pratinjau([['Sekali Saja, S.Kom.', 'S2', '', '', '', '']]);
        $data = ['token' => $p->viewData('token'), 'ekstensi' => 'csv'];

        $this->post(route('admin.impor-dosen.simpan'), $data)->assertSessionHas('success');
        $this->post(route('admin.impor-dosen.simpan'), $data)->assertRedirect(route('admin.impor-dosen.index'))->assertSessionHas('error');

        $this->assertSame(1, Dosen::count());
        $this->assertSame([], Storage::disk('local')->files('impor-dosen'));
    }

    public function test_token_tidak_valid_ditolak(): void
    {
        $this->post(route('admin.impor-dosen.simpan'), ['token' => '../../etc/passwd', 'ekstensi' => 'csv'])->assertSessionHasErrors('token');
        $this->post(route('admin.impor-dosen.simpan'), ['token' => str_repeat('a', 32), 'ekstensi' => 'csv'])->assertSessionHas('error');
    }

    // ---------- Akses ----------

    public function test_hanya_admin_boleh_mengimpor(): void
    {
        auth()->logout();
        $this->get(route('admin.impor-dosen.index'))->assertRedirect(route('login'));
        $this->post(route('admin.impor-dosen.pratinjau'), ['berkas' => $this->csv([])])->assertRedirect(route('login'));

        $this->actingAs($this->akun('dosen', 'dosen-uji'));
        $this->get(route('admin.impor-dosen.index'))->assertForbidden();
        $this->get(route('admin.impor-dosen.templat'))->assertForbidden();
        $this->post(route('admin.impor-dosen.pratinjau'), ['berkas' => $this->csv([['X Y, S.Kom.', '', '', '', '', '']])])->assertForbidden();
        $this->post(route('admin.impor-dosen.simpan'), ['token' => str_repeat('a', 32), 'ekstensi' => 'csv'])->assertForbidden();

        $this->assertSame(0, Dosen::count());
    }
}
