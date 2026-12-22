<?php

namespace Tests\Feature\Tahap7;

use App\Models\Dosen;
use App\Models\Jadwal;
use App\Models\KetersediaanDosen;
use App\Models\MataKuliah;
use App\Models\Penugasan;
use App\Services\Impor\ImporJadwalService;
use App\Services\Impor\PembacaBerkas;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class ImporJadwalTest extends TahapTujuhTestCase
{
    private const JUDUL = 'Kelas,Mata Kuliah,SKS,Hari,Jam Mulai,Jam Selesai,Ruangan,Dosen';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function csv(array $baris): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('jadwal.csv', self::JUDUL . "\n" . implode("\n", $baris) . "\n");
    }

    private function pratinjau(array $baris)
    {
        return $this->actingAs($this->admin)->post(route('admin.impor-ekspor.pratinjau'), ['berkas' => $this->csv($baris)]);
    }

    /** Pratinjau lalu simpan; mengembalikan respons simpan. */
    private function impor(array $baris)
    {
        $p = $this->pratinjau($baris);
        $p->assertOk();

        return $this->actingAs($this->admin)->post(route('admin.impor-ekspor.simpan'), ['token' => $p->viewData('token'), 'ekstensi' => $p->viewData('ekstensi')]);
    }

    // ---------- pratinjau ----------

    public function test_pratinjau_tidak_menyimpan_apa_pun(): void
    {
        $r = $this->pratinjau(['3A,Pemrograman Uji,3,Senin,07.30,10.00,R1,"Dosen Baru, S.Kom., M.Kom."']);

        $r->assertOk()->assertSee('Siap disimpan')->assertSee('Pemrograman Uji')
            ->assertViewHas('ringkasan', fn ($s) => $s['ok'] === 1 && $s['galat'] === 0);
        $this->assertSame(0, Jadwal::count());
        $this->assertSame(0, MataKuliah::count());
        $this->assertSame(1, Dosen::count());          // hanya dosen dari setUp
        $this->assertSame(0, Penugasan::count());
    }

    public function test_simpan_membuat_penugasan_dan_jadwal_draft_bersumber_impor(): void
    {
        $this->impor(['3A,Pemrograman Uji,3,Senin,07.30,10.00,R1,"Dosen Satu, S.Kom., M.Kom."'])
            ->assertRedirect(route('admin.jadwal.index'))->assertSessionHas('success');

        $j = Jadwal::with('kelas')->sole();
        $this->assertSame('draft', $j->status);
        $this->assertSame('impor', $j->sumber);
        $this->assertSame(1, $j->hari);
        $this->assertSame('07:30', substr($j->jam_mulai, 0, 5));
        $this->assertSame('10:00', substr($j->jam_selesai, 0, 5));
        $this->assertSame($this->ruang->id, $j->ruangan_id);
        $this->assertSame($this->dosen->id, $j->dosen_id);
        $this->assertSame(['3A'], $j->kelas->pluck('kode')->all());
        $this->assertSame(1, Penugasan::count());
    }

    public function test_mata_kuliah_dan_dosen_baru_ditandai_perlu_verifikasi_dan_yang_ada_dipakai_ulang(): void
    {
        $ada = MataKuliah::create(['nama' => 'Basis Data Uji', 'nama_kunci' => 'basis data uji', 'sks' => 3, 'status_verifikasi' => 'terverifikasi']);

        $this->impor([
            '3A,Basis Data Uji,3,Senin,07.30,10.00,R1,"Dosen Satu, S.Kom., M.Kom."',
            '3B,Jaringan Uji,3,Selasa,07.30,10.00,R1,"Dosen Baru, S.T., M.T."',
        ]);

        $this->assertSame(2, MataKuliah::count());                       // Basis Data Uji tidak diduplikasi
        $baru = MataKuliah::where('nama_kunci', 'jaringan uji')->sole();
        $this->assertSame('perlu_verifikasi', $baru->status_verifikasi);
        $this->assertSame('terverifikasi', $ada->fresh()->status_verifikasi);

        $this->assertSame(2, Dosen::count());
        $this->assertSame('perlu_verifikasi', Dosen::where('nama_kunci', 'dosen baru')->value('status_verifikasi'));
        $this->assertSame('perlu_verifikasi', Penugasan::where('mata_kuliah_id', $baru->id)->value('status_verifikasi'));
    }

    public function test_mata_kuliah_lab_baru_mengikuti_jenis_ruangan(): void
    {
        $this->impor(['3A,Praktikum Uji,3,Senin,07.30,10.00,LAB 1,"Dosen Satu, S.Kom., M.Kom."']);

        $this->assertSame('lab', MataKuliah::where('nama_kunci', 'praktikum uji')->value('jenis_ruangan'));
    }

    // ---------- kelas gabungan, penugasan saja ----------

    public function test_baris_identik_beda_kelas_digabung_menjadi_satu_jadwal(): void
    {
        $this->impor([
            '3A,Kuliah Gabungan,3,Rabu,07.30,10.00,R1,"Dosen Satu, S.Kom., M.Kom."',
            '3B,Kuliah Gabungan,3,Rabu,07.30,10.00,R1,"Dosen Satu, S.Kom., M.Kom."',
        ]);

        $j = Jadwal::with('kelas')->sole();
        $this->assertSame(['3A', '3B'], $j->kelas->pluck('kode')->sort()->values()->all());
    }

    public function test_beberapa_kelas_dalam_satu_sel_dipisah_koma(): void
    {
        $this->impor(['"3A, 3C",Kuliah Gabungan,3,Kamis,07.30,10.00,R1,"Dosen Satu, S.Kom., M.Kom."']);

        $this->assertSame(['3A', '3C'], Jadwal::with('kelas')->sole()->kelas->pluck('kode')->sort()->values()->all());
    }

    public function test_baris_tanpa_hari_dan_jam_hanya_membuat_penugasan(): void
    {
        $this->impor(['3A,Hanya Penugasan,3,,,,,"Dosen Satu, S.Kom., M.Kom."']);

        $this->assertSame(0, Jadwal::count());
        $this->assertSame(1, Penugasan::count());
        $this->assertSame(['3A'], Penugasan::with('kelas')->sole()->kelas->pluck('kode')->all());
    }

    public function test_penugasan_yang_sudah_punya_jadwal_dilewati(): void
    {
        $this->impor(['3A,Kuliah Uji,3,Senin,07.30,10.00,R1,"Dosen Satu, S.Kom., M.Kom."']);
        $r = $this->pratinjau(['3A,Kuliah Uji,3,Selasa,07.30,10.00,R1,"Dosen Satu, S.Kom., M.Kom."']);

        $r->assertSee('Dilewati')->assertViewHas('ringkasan', fn ($s) => $s['lewati'] === 1 && $s['ok'] === 0);
        $this->assertSame(1, Jadwal::count());
    }

    // ---------- penolakan ----------

    public function test_kelas_atau_ruangan_tidak_dikenal_ditolak_dan_tidak_menciptakan_data(): void
    {
        $r = $this->pratinjau([
            '9Z,Kuliah A,3,Senin,07.30,10.00,R1,"Dosen Satu, S.Kom., M.Kom."',
            '3A,Kuliah B,3,Senin,07.30,10.00,R99,"Dosen Satu, S.Kom., M.Kom."',
        ]);

        $r->assertViewHas('ringkasan', fn ($s) => $s['galat'] === 2 && $s['ok'] === 0)
            ->assertSee('tidak ditemukan pada tahun akademik aktif')->assertSee('tidak ditemukan di Data Ruangan');
        $this->assertSame(0, MataKuliah::count());
    }

    public function test_bentrok_dengan_jadwal_yang_sudah_ada_ditolak(): void
    {
        $this->sisip('Sudah Ada', $this->dosen, $this->kB, 1, '07:30:00', '10:00:00', 'draft', $this->lab);

        $r = $this->pratinjau(['3A,Kuliah Bentrok,3,Senin,08.00,10.30,R1,"Dosen Satu, S.Kom., M.Kom."']);   // dosen sama, jam beririsan

        $r->assertViewHas('ringkasan', fn ($s) => $s['galat'] === 1 && $s['ok'] === 0);
        $this->assertSame(1, Jadwal::count());
    }

    public function test_bentrok_antar_baris_dalam_berkas_yang_sama_hanya_menyimpan_yang_pertama(): void
    {
        $this->impor([
            '3A,Kuliah Satu,3,Senin,07.30,10.00,R1,"Dosen Satu, S.Kom., M.Kom."',
            '3B,Kuliah Dua,3,Senin,08.00,10.30,LAB1,"Dosen Satu, S.Kom., M.Kom."',   // dosen sama, beririsan
        ]);

        $this->assertSame(1, Jadwal::count());
        $this->assertSame('Kuliah Satu', Jadwal::with('mataKuliah')->sole()->mataKuliah->nama);
        $this->assertSame(0, MataKuliah::where('nama_kunci', 'kuliah dua')->count());   // data baris yang ditolak tidak bersisa
    }

    public function test_dosen_yang_tidak_bisa_pada_waktu_itu_membuat_baris_ditolak(): void
    {
        KetersediaanDosen::create(['dosen_id' => $this->dosen->id, 'hari' => 1, 'jam_mulai' => '07:00:00', 'jam_selesai' => '12:00:00', 'tipe' => 'tidak_bisa']);

        $this->pratinjau(['3A,Kuliah Uji,3,Senin,07.30,10.00,R1,"Dosen Satu, S.Kom., M.Kom."'])
            ->assertViewHas('ringkasan', fn ($s) => $s['galat'] === 1);
    }

    public function test_durasi_tidak_sesuai_sks_menjadi_catatan_bukan_penolakan(): void
    {
        $this->impor(['3A,Kuliah Uji,3,Senin,07.30,09.10,R1,"Dosen Satu, S.Kom., M.Kom."']);   // 100 menit, bukan 150

        $j = Jadwal::sole();
        $this->assertSame('09:10', substr($j->jam_selesai, 0, 5));   // data dipakai apa adanya
    }

    public function test_tim_dosen_dibuat_tanpa_dosen_dengan_catatan(): void
    {
        $r = $this->pratinjau(['3A,Kuliah Uji,3,Senin,07.30,10.00,R1,Tim Dosen']);

        $r->assertSee('penugasan dibuat tanpa dosen')->assertViewHas('ringkasan', fn ($s) => $s['peringatan'] === 1);
        $this->impor(['3A,Kuliah Uji,3,Senin,07.30,10.00,R1,Tim Dosen']);
        $this->assertNull(Jadwal::sole()->dosen_id);
    }

    // ---------- berkas dan akses ----------

    public function test_baris_tidak_valid_pada_berkas_dilaporkan(): void
    {
        $this->pratinjau([
            '3A,Kuliah Uji,tiga,Senin,07.30,10.00,R1,"Dosen Satu, S.Kom., M.Kom."',
            '3A,Kuliah Valid,3,Senin,07.30,10.00,R1,"Dosen Satu, S.Kom., M.Kom."',
        ])->assertSee('SKS harus bilangan bulat')->assertViewHas('ditolak', fn ($d) => count($d) === 1 && $d[0]['no'] === 2);
    }

    public function test_berkas_tanpa_kolom_wajib_ditolak_dengan_pesan(): void
    {
        $f = UploadedFile::fake()->createWithContent('salah.csv', "Nama,Nilai\nA,1\n");

        $this->actingAs($this->admin)->post(route('admin.impor-ekspor.pratinjau'), ['berkas' => $f])
            ->assertSessionHas('error');
    }

    public function test_simpan_dengan_token_tidak_dikenal_atau_ganda_tidak_menyimpan(): void
    {
        $this->actingAs($this->admin)->post(route('admin.impor-ekspor.simpan'), ['token' => str_repeat('a', 32), 'ekstensi' => 'csv'])
            ->assertRedirect(route('admin.impor-ekspor.index'))->assertSessionHas('error');

        $p = $this->pratinjau(['3A,Kuliah Uji,3,Senin,07.30,10.00,R1,"Dosen Satu, S.Kom., M.Kom."']);
        $data = ['token' => $p->viewData('token'), 'ekstensi' => 'csv'];
        $this->actingAs($this->admin)->post(route('admin.impor-ekspor.simpan'), $data)->assertSessionHas('success');
        $this->actingAs($this->admin)->post(route('admin.impor-ekspor.simpan'), $data)->assertSessionHas('error');   // kirim ganda
        $this->assertSame(1, Jadwal::count());
    }

    public function test_token_tidak_valid_ditolak_validasi(): void
    {
        $this->actingAs($this->admin)->post(route('admin.impor-ekspor.simpan'), ['token' => '../../etc/passwd', 'ekstensi' => 'csv'])
            ->assertSessionHasErrors('token');
    }

    public function test_pratinjau_menolak_jenis_berkas_yang_salah(): void
    {
        $this->actingAs($this->admin)->post(route('admin.impor-ekspor.pratinjau'), ['berkas' => UploadedFile::fake()->create('a.exe', 10)])
            ->assertSessionHasErrors('berkas');
        $this->actingAs($this->admin)->post(route('admin.impor-ekspor.pratinjau'), [])->assertSessionHasErrors('berkas');
    }

    public function test_hanya_admin_dapat_mengakses_impor(): void
    {
        $this->actingAs($this->akun('dosen', 'dosen-x'))->get(route('admin.impor-ekspor.index'))->assertForbidden();
        $this->actingAs($this->akun('mahasiswa', 'mhs-x'))->post(route('admin.impor-ekspor.pratinjau'), ['berkas' => $this->csv([])])->assertForbidden();
        auth()->logout();   // actingAs bertahan di tes yang sama; keluar dulu agar diperlakukan sebagai tamu
        $this->post(route('admin.impor-ekspor.simpan'), [])->assertRedirect('/login');
    }

    public function test_halaman_impor_ekspor_tampil_dan_templat_dapat_diunduh(): void
    {
        $this->actingAs($this->admin)->get(route('admin.impor-ekspor.index'))->assertOk()->assertSee('Ekspor Jadwal')->assertSee('Impor Penugasan dan Jadwal');
        $this->actingAs($this->admin)->get(route('admin.impor-ekspor.templat'))->assertOk()->assertDownload('templat-impor-jadwal.xlsx');
    }

    // ---------- layanan langsung ----------

    public function test_jalankan_tanpa_simpan_dapat_diulang_dengan_hasil_sama(): void
    {
        $layanan = app(ImporJadwalService::class);
        $baris = [['no' => 2, 'kelas' => '3A', 'mata_kuliah' => 'Kuliah Uji', 'sks' => 3, 'hari' => 1, 'jam_mulai' => '07:30', 'jam_selesai' => '10:00', 'ruangan' => 'R1', 'dosen' => 'Dosen Satu, S.Kom., M.Kom.']];

        $a = $layanan->jalankan($baris, $this->ta, false);
        $b = $layanan->jalankan($baris, $this->ta, false);
        $this->assertEquals($a['ringkasan'], $b['ringkasan']);
        $this->assertSame(0, Jadwal::count());

        $c = $layanan->jalankan($baris, $this->ta, true);
        $this->assertSame(1, $c['ringkasan']['jadwal']);
        $this->assertSame(1, Jadwal::count());
    }

    public function test_label_kelas_gaya_pdf_dicocokkan_dengan_kode_kelas(): void
    {
        $sem = $this->kA->semester_id;
        $this->kelas($sem, 'Infor. 1A');            // kode dengan awalan, cocok dengan label "Infor. 1A"
        $this->kelas($sem, '5 JAR 1');

        $layanan = app(ImporJadwalService::class);
        $baris = [
            ['no' => 1, 'kelas' => 'Infor. 1A', 'mata_kuliah' => 'Etika Uji', 'sks' => 2, 'hari' => 4, 'jam_mulai' => '13:00', 'jam_selesai' => '14:40', 'ruangan' => 'R1', 'dosen' => 'Dosen Satu, S.Kom., M.Kom.'],
            ['no' => 2, 'kelas' => '5 JAR 1', 'mata_kuliah' => 'Jaringan Uji', 'sks' => 3, 'hari' => 2, 'jam_mulai' => '07:30', 'jam_selesai' => '10:00', 'ruangan' => 'R1', 'dosen' => 'Dosen Satu, S.Kom., M.Kom.'],
        ];

        $h = $layanan->jalankan($baris, $this->ta, false);
        $this->assertSame(2, $h['ringkasan']['ok'] + $h['ringkasan']['peringatan']);
    }

    public function test_pembaca_membaca_csv_dari_disk_termasuk_jam_dan_hari(): void
    {
        Storage::disk('local')->put('impor/uji.csv', self::JUDUL . "\n3A,Kuliah Uji,3,Jumat,07.30,10.00,R1,Dosen Satu\n");

        $h = app(PembacaBerkas::class)->baca('impor/uji.csv', 'csv');

        $this->assertSame('excel', $h['sumber']);
        $this->assertSame([5, '07:30', '10:00', 'R1'], [$h['baris'][0]['hari'], $h['baris'][0]['jam_mulai'], $h['baris'][0]['jam_selesai'], $h['baris'][0]['ruangan']]);
    }
}
