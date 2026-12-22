<?php

namespace Tests\Feature\Tahap10B;

use App\Models\Dosen;
use App\Models\JabatanStruktural;
use App\Models\KonfigurasiPenjadwalan;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\JabatanStrukturalSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Tahap 10B-1: data kepegawaian dosen (kategori, kualifikasi, status, jabatan, SKS wajib). */
class DosenKepegawaianTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(RoleSeeder::class);
        $this->seed(JabatanStrukturalSeeder::class);

        $this->admin = User::create([
            'name' => 'ADMIN UJI', 'username' => 'admin-uji', 'password' => 'rahasia123',
            'role_id' => Role::where('nama', 'admin')->value('id'), 'is_aktif' => true,
        ]);
        $this->actingAs($this->admin);
    }

    private function jabatan(string $nama): JabatanStruktural
    {
        return JabatanStruktural::where('nama', $nama)->firstOrFail();
    }

    private function dosen(array $tambahan = []): Dosen
    {
        return Dosen::create($tambahan + ['nama_lengkap' => 'Uji Satu, S.Kom., M.Kom.', 'nama_kunci' => 'uji satu']);
    }

    private function data(array $timpa = []): array
    {
        return array_replace([
            'nama_lengkap' => 'Yfelxoeko, S.Kom., M.Kom.', 'status_verifikasi' => 'terverifikasi',
            'kategori' => 'tetap_prodi', 'kualifikasi' => 'S2', 'kode_status' => 'dty',
            'jabatan_fungsional' => 'Lektor', 'jabatan_struktural_id' => $this->jabatan('Wakil Dekan')->id,
        ], $timpa);
    }

    // ---------- Formulir dan penyimpanan ----------

    public function test_formulir_menampilkan_field_baru_dan_daftar_jabatan(): void
    {
        $this->get(route('admin.dosen.create'))->assertOk()
            ->assertSee('Kategori dosen')->assertSee('Dosen Tetap Prodi')->assertSee('Dosen Tetap di Luar Prodi')->assertSee('Dosen Luar Biasa')
            ->assertSee('Kualifikasi')->assertSee('Kode status kepegawaian')->assertSee('Jabatan fungsional')
            ->assertSee('Jabatan struktural')->assertSee('Wakil Dekan (6 SKS)')->assertSee('SKS wajib khusus');
    }

    public function test_dosen_disimpan_beserta_data_kepegawaian(): void
    {
        $this->post(route('admin.dosen.store'), $this->data())->assertRedirect(route('admin.dosen.index'));

        $d = Dosen::where('nama_kunci', 'yfelxoeko')->firstOrFail();
        $this->assertSame('tetap_prodi', $d->kategori);
        $this->assertSame('S2', $d->kualifikasi);
        $this->assertSame('DTY', $d->kode_status);                 // huruf besar otomatis
        $this->assertSame('Lektor', $d->jabatan_fungsional);
        $this->assertSame('Wakil Dekan', $d->jabatanStruktural->nama);
        $this->assertSame(6, $d->sks_wajib);
    }

    public function test_data_kepegawaian_bersifat_opsional_agar_dosen_hasil_impor_tetap_bisa_disimpan(): void
    {
        $this->post(route('admin.dosen.store'), ['nama_lengkap' => 'Tanpa Data, S.Kom.', 'status_verifikasi' => 'terverifikasi'])
            ->assertRedirect(route('admin.dosen.index'));

        $d = Dosen::where('nama_kunci', 'tanpa data')->firstOrFail();
        $this->assertNull($d->kategori);
        $this->assertNull($d->jabatan_struktural_id);
        $this->assertSame(12, $d->sks_wajib);                       // standar
    }

    public function test_nilai_tidak_dikenal_ditolak(): void
    {
        foreach ([
            ['kategori', 'dosen_lain'], ['kualifikasi', 'S4'], ['jabatan_fungsional', 'Profesor Muda'],
            ['jabatan_struktural_id', 99999], ['sks_wajib_khusus', 25], ['sks_wajib_khusus', -1], ['sks_wajib_khusus', 'abc'],
            ['kode_status', str_repeat('A', 11)],
        ] as [$kolom, $nilai]) {
            $this->post(route('admin.dosen.store'), $this->data([$kolom => $nilai]))->assertSessionHasErrors($kolom);
        }
        $this->assertSame(0, Dosen::count());
    }

    public function test_ubah_dosen_memperbarui_dan_menghapus_isian(): void
    {
        $d = $this->dosen(['kategori' => 'luar_biasa', 'kode_status' => 'DK']);

        $this->put(route('admin.dosen.update', $d), $this->data(['nama_lengkap' => $d->nama_lengkap, 'kategori' => '', 'kode_status' => '', 'jabatan_struktural_id' => '']))
            ->assertRedirect(route('admin.dosen.index'));

        $d->refresh();
        $this->assertNull($d->kategori);
        $this->assertNull($d->kode_status);
        $this->assertNull($d->jabatan_struktural_id);
    }

    public function test_alasan_dibuang_bila_tidak_ada_sks_khusus(): void
    {
        $this->post(route('admin.dosen.store'), $this->data(['alasan_sks_khusus' => 'sisa alasan']));
        $this->assertNull(Dosen::where('nama_kunci', 'yfelxoeko')->value('alasan_sks_khusus'));

        $this->post(route('admin.dosen.store'), $this->data(['nama_lengkap' => 'Dosen Khusus, M.Pd.', 'sks_wajib_khusus' => 6, 'alasan_sks_khusus' => 'Tugas tambahan']));
        $d = Dosen::where('nama_kunci', 'dosen khusus')->firstOrFail();
        $this->assertSame(6, $d->sks_wajib_khusus);
        $this->assertSame('Tugas tambahan', $d->alasan_sks_khusus);
    }

    public function test_hanya_admin_boleh_menyimpan(): void
    {
        auth()->logout();
        $akun = User::create([
            'name' => 'DOSEN UJI', 'username' => 'dosen-uji', 'password' => 'rahasia123',
            'role_id' => Role::where('nama', 'dosen')->value('id'), 'is_aktif' => true,
        ]);

        $this->actingAs($akun)->post(route('admin.dosen.store'), $this->data())->assertForbidden();
        $this->assertSame(0, Dosen::count());
    }

    // ---------- SKS wajib ----------

    public function test_urutan_sks_wajib_khusus_lalu_jabatan_lalu_standar(): void
    {
        $this->assertSame(12, $this->dosen()->sks_wajib);

        $dekan = $this->dosen(['nama_kunci' => 'a', 'jabatan_struktural_id' => $this->jabatan('Dekan')->id]);
        $this->assertSame(3, $dekan->sks_wajib);

        $khusus = $this->dosen(['nama_kunci' => 'b', 'jabatan_struktural_id' => $this->jabatan('Dekan')->id, 'sks_wajib_khusus' => 8]);
        $this->assertSame(8, $khusus->sks_wajib);
    }

    public function test_sks_khusus_nol_dihormati_dan_tidak_dianggap_kosong(): void
    {
        $d = $this->dosen(['jabatan_struktural_id' => $this->jabatan('Dekan')->id, 'sks_wajib_khusus' => 0]);

        $this->assertSame(0, $d->sks_wajib);
    }

    public function test_nilai_standar_dapat_diubah_lewat_konfigurasi(): void
    {
        KonfigurasiPenjadwalan::create(['kunci' => 'sks_wajib_standar', 'nilai' => '10']);

        $this->assertSame(10, $this->dosen()->sks_wajib);
    }

    public function test_menghapus_jabatan_tidak_menghapus_dosen_dan_kembali_ke_standar(): void
    {
        $d = $this->dosen(['jabatan_struktural_id' => $this->jabatan('Dekan')->id]);

        $this->jabatan('Dekan')->delete();

        $d->refresh();
        $this->assertNull($d->jabatan_struktural_id);
        $this->assertSame(12, $d->sks_wajib);
    }

    // ---------- Daftar dan detail ----------

    public function test_daftar_menampilkan_kolom_baru_dan_filter_kategori(): void
    {
        $this->dosen(['nama_lengkap' => 'Prodi AAA', 'nama_kunci' => 'prodi aaa', 'kategori' => 'tetap_prodi']);
        $this->dosen(['nama_lengkap' => 'Luar BBB', 'nama_kunci' => 'luar bbb', 'kategori' => 'tetap_luar_prodi']);
        $this->dosen(['nama_lengkap' => 'Biasa CCC', 'nama_kunci' => 'biasa ccc', 'kategori' => 'luar_biasa']);
        $this->dosen(['nama_lengkap' => 'Kosong DDD', 'nama_kunci' => 'kosong ddd']);

        $this->get(route('admin.dosen.index'))->assertOk()->assertSee('Kategori')->assertSee('SKS wajib')->assertSee('Prodi AAA')->assertSee('Kosong DDD');

        $this->get(route('admin.dosen.index', ['kategori' => 'luar_biasa']))->assertSee('Biasa CCC')->assertDontSee('Prodi AAA')->assertDontSee('Kosong DDD');
        $this->get(route('admin.dosen.index', ['kategori' => 'kosong']))->assertSee('Kosong DDD')->assertDontSee('Prodi AAA');
        $this->get(route('admin.dosen.index', ['kategori' => 'ngawur']))->assertOk()->assertSee('Prodi AAA')->assertSee('Kosong DDD');   // nilai asing diabaikan
    }

    public function test_detail_menampilkan_data_kepegawaian(): void
    {
        $d = $this->dosen(['kategori' => 'tetap_luar_prodi', 'kualifikasi' => 'S3', 'kode_status' => 'DTU', 'jabatan_fungsional' => 'Guru Besar',
            'jabatan_struktural_id' => $this->jabatan('Ka. Lab')->id, 'sks_wajib_khusus' => 8, 'alasan_sks_khusus' => 'Penugasan khusus']);

        $this->get(route('admin.dosen.show', $d))->assertOk()
            ->assertSee('Dosen Tetap di Luar Prodi')->assertSee('S3')->assertSee('DTU')->assertSee('Guru Besar')->assertSee('Ka. Lab')
            ->assertSee('8 SKS')->assertSee('Penugasan khusus');
    }

    // ---------- Nilai awal jabatan ----------

    public function test_nilai_awal_jabatan_sesuai_rekap_dan_aman_dijalankan_ulang(): void
    {
        $this->assertSame(
            ['Dekan' => 3, 'Wakil Dekan' => 6, 'Dir. Akademik' => 6, 'Dir. Sistem Informasi' => 6, 'Ketua Prodi' => 8, 'Ka. Lab' => 9, 'Ka. UP PMB' => 9,
             'Kepala Biro Administrasi' => 9, 'Ka. UP KKN' => 12, 'Ka. Prodi Pasca' => 12, 'GPM' => 12, 'SPMPS' => 12, 'Humas' => 12, 'Pengelola HKI' => 12],
            JabatanStruktural::orderBy('id')->pluck('sks_wajib', 'nama')->all(),
        );

        $this->jabatan('Dekan')->update(['sks_wajib' => 4]);      // perubahan admin
        $this->seed(JabatanStrukturalSeeder::class);

        $this->assertSame(4, $this->jabatan('Dekan')->sks_wajib);   // tidak tertimpa
        $this->assertSame(14, JabatanStruktural::count());          // tidak ganda
    }
}
