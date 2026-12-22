<?php

namespace Tests\Feature\Tahap10B;

use App\Models\ActivityLog;
use App\Models\Dosen;
use App\Models\JabatanStruktural;
use App\Models\KonfigurasiPenjadwalan;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\JabatanStrukturalSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Tahap 10B-2: submenu Pengaturan "SKS Wajib Dosen" (nilai dasar per kategori dan daftar jabatan struktural). */
class SksWajibPengaturanTest extends TestCase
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
        return Dosen::create($tambahan + ['nama_lengkap' => 'Uji Dua, S.Kom.', 'nama_kunci' => 'uji dua']);
    }

    private function nilaiDasar(array $timpa = []): array
    {
        return array_replace(['sks_wajib_tetap_prodi' => 12, 'sks_wajib_tetap_luar_prodi' => 12, 'sks_wajib_luar_biasa' => 12, 'sks_wajib_standar' => 12], $timpa);
    }

    // ---------- Halaman dan submenu ----------

    public function test_submenu_sks_wajib_dosen_tampil_dan_halaman_terbuka(): void
    {
        $r = $this->get(route('admin.pengaturan.bagian', 'sks'))->assertOk();

        $r->assertSeeInOrder(['Identitas Sistem dan Logo', 'Institusi dan Tanda Tangan', 'Aturan Jadwal', 'SKS Wajib Dosen', 'Masa Simpan Data']);
        $r->assertSee('href="' . route('admin.pengaturan.bagian', 'sks') . '"', false);
        $r->assertSee('SKS wajib Dosen Tetap Prodi')->assertSee('SKS wajib Dosen Luar Biasa')->assertSee('SKS wajib menurut jabatan struktural');
        $r->assertSee('Wakil Dekan')->assertSee('Kepala Biro Administrasi');           // jabatan awal dari seeder

        $this->get(route('admin.pengaturan.bagian', 'identitas'))->assertSee('href="' . route('admin.pengaturan.bagian', 'sks') . '"', false);   // submenu ada di halaman lain juga
    }

    public function test_nilai_dasar_bawaan_adalah_12(): void
    {
        $this->get(route('admin.pengaturan.bagian', 'sks'))->assertOk()->assertSee('value="12"', false);

        $this->assertSame(12, $this->dosen(['kategori' => 'luar_biasa'])->sks_wajib);
    }

    // ---------- Nilai dasar per kategori ----------

    public function test_nilai_dasar_disimpan_dan_dipakai_menurut_kategori(): void
    {
        $this->put(route('admin.pengaturan.update', 'sks'), $this->nilaiDasar(['sks_wajib_luar_biasa' => 0, 'sks_wajib_tetap_luar_prodi' => 6, 'sks_wajib_standar' => 10]))
            ->assertSessionHasNoErrors()->assertSessionHas('success');

        $this->assertSame('0', KonfigurasiPenjadwalan::nilai('sks_wajib_luar_biasa'));
        $this->assertSame(0, $this->dosen(['nama_kunci' => 'a', 'kategori' => 'luar_biasa'])->sks_wajib);
        $this->assertSame(6, $this->dosen(['nama_kunci' => 'b', 'kategori' => 'tetap_luar_prodi'])->sks_wajib);
        $this->assertSame(12, $this->dosen(['nama_kunci' => 'c', 'kategori' => 'tetap_prodi'])->sks_wajib);
        $this->assertSame(10, $this->dosen(['nama_kunci' => 'd'])->sks_wajib);                      // kategori belum diisi
        $this->assertTrue(ActivityLog::where('deskripsi', 'like', 'Mengubah pengaturan:%SKS wajib Dosen Luar Biasa%')->exists());
    }

    public function test_urutan_khusus_lalu_jabatan_lalu_kategori(): void
    {
        $this->put(route('admin.pengaturan.update', 'sks'), $this->nilaiDasar(['sks_wajib_luar_biasa' => 0]));

        $biasaTanpaJabatan = $this->dosen(['nama_kunci' => 'a', 'kategori' => 'luar_biasa']);
        $biasaDenganJabatan = $this->dosen(['nama_kunci' => 'b', 'kategori' => 'luar_biasa', 'jabatan_struktural_id' => $this->jabatan('Ka. Lab')->id]);
        $biasaKhusus = $this->dosen(['nama_kunci' => 'c', 'kategori' => 'luar_biasa', 'jabatan_struktural_id' => $this->jabatan('Ka. Lab')->id, 'sks_wajib_khusus' => 4]);

        $this->assertSame(0, $biasaTanpaJabatan->sks_wajib);
        $this->assertSame(9, $biasaDenganJabatan->sks_wajib);      // jabatan mengalahkan kategori
        $this->assertSame(4, $biasaKhusus->sks_wajib);             // khusus mengalahkan jabatan
    }

    public function test_nilai_dasar_tidak_valid_ditolak(): void
    {
        foreach ([['sks_wajib_tetap_prodi', 25], ['sks_wajib_luar_biasa', -1], ['sks_wajib_standar', 'abc'], ['sks_wajib_tetap_luar_prodi', '']] as [$kunci, $nilai]) {
            $this->put(route('admin.pengaturan.update', 'sks'), $this->nilaiDasar([$kunci => $nilai]))->assertSessionHasErrors($kunci);
        }
        $this->assertSame(0, KonfigurasiPenjadwalan::where('kunci', 'like', 'sks_wajib_%')->count());     // tidak ada yang tersimpan
    }

    public function test_menyimpan_nilai_yang_sama_tidak_mencatat_perubahan(): void
    {
        $this->put(route('admin.pengaturan.update', 'sks'), $this->nilaiDasar())->assertSessionHas('success', 'Tidak ada perubahan untuk disimpan.');
        $this->assertSame(0, ActivityLog::where('deskripsi', 'like', 'Mengubah pengaturan:%')->count());
    }

    // ---------- Daftar jabatan struktural ----------

    public function test_jabatan_baru_ditambahkan_dan_tercatat(): void
    {
        $this->post(route('admin.jabatan.store'), ['nama' => '  Ketua   Komdis ', 'sks_wajib' => 6, 'keterangan' => 'Komisi disiplin'])
            ->assertRedirect(route('admin.pengaturan.bagian', 'sks'))->assertSessionHas('success');

        $j = $this->jabatan('Ketua Komdis');                         // spasi dirapikan
        $this->assertSame(6, $j->sks_wajib);
        $this->assertSame('Komisi disiplin', $j->keterangan);
        $this->assertTrue(ActivityLog::where('aksi', 'tambah')->where('deskripsi', 'like', '%Ketua Komdis%')->exists());
    }

    public function test_jabatan_tidak_valid_ditolak_dengan_pesan(): void
    {
        $this->from(route('admin.pengaturan.bagian', 'sks'));
        foreach ([
            ['nama' => '', 'sks_wajib' => 6], ['nama' => 'Dekan', 'sks_wajib' => 6],            // kosong, kembar
            ['nama' => 'Baru A', 'sks_wajib' => 25], ['nama' => 'Baru B', 'sks_wajib' => -1], ['nama' => 'Baru C', 'sks_wajib' => ''],
            ['nama' => str_repeat('A', 81), 'sks_wajib' => 6],
        ] as $isi) {
            $this->post(route('admin.jabatan.store'), $isi)->assertSessionHasErrorsIn('jabatan');
        }
        $this->assertSame(14, JabatanStruktural::count());
    }

    public function test_jabatan_diubah_dan_berdampak_pada_sks_wajib_dosen(): void
    {
        $d = $this->dosen(['jabatan_struktural_id' => $this->jabatan('Dekan')->id]);
        $this->assertSame(3, $d->sks_wajib);

        $this->put(route('admin.jabatan.update', $this->jabatan('Dekan')), ['nama' => 'Dekan', 'sks_wajib' => 4, 'keterangan' => ''])
            ->assertRedirect(route('admin.pengaturan.bagian', 'sks'));

        $this->assertSame(4, $d->fresh()->sks_wajib);
        $this->assertTrue(ActivityLog::where('aksi', 'ubah')->where('deskripsi', 'like', 'Mengubah jabatan struktural Dekan%')->exists());
    }

    public function test_nama_jabatan_boleh_tetap_sama_saat_diubah_tetapi_tidak_boleh_sama_dengan_jabatan_lain(): void
    {
        $this->put(route('admin.jabatan.update', $this->jabatan('Humas')), ['nama' => 'Humas', 'sks_wajib' => 10])->assertSessionHasNoErrors();
        $this->put(route('admin.jabatan.update', $this->jabatan('Humas')), ['nama' => 'Dekan', 'sks_wajib' => 10])->assertSessionHasErrorsIn('jabatan');

        $this->assertSame('Humas', $this->jabatan('Humas')->nama);
    }

    public function test_jabatan_yang_dipakai_dosen_tidak_bisa_dihapus(): void
    {
        $this->dosen(['jabatan_struktural_id' => $this->jabatan('Dekan')->id]);

        $this->delete(route('admin.jabatan.destroy', $this->jabatan('Dekan')))->assertSessionHas('error');

        $this->assertDatabaseHas('jabatan_struktural', ['nama' => 'Dekan']);
    }

    public function test_jabatan_yang_tidak_dipakai_bisa_dihapus(): void
    {
        $this->delete(route('admin.jabatan.destroy', $this->jabatan('Humas')))->assertRedirect(route('admin.pengaturan.bagian', 'sks'))->assertSessionHas('success');

        $this->assertDatabaseMissing('jabatan_struktural', ['nama' => 'Humas']);
        $this->assertTrue(ActivityLog::where('aksi', 'hapus')->where('deskripsi', 'Menghapus jabatan struktural Humas')->exists());
    }

    public function test_halaman_menampilkan_jumlah_dosen_pemegang_jabatan(): void
    {
        $this->dosen(['jabatan_struktural_id' => $this->jabatan('Dekan')->id]);
        $this->dosen(['nama_kunci' => 'lain', 'jabatan_struktural_id' => $this->jabatan('Dekan')->id]);

        $this->get(route('admin.pengaturan.bagian', 'sks'))->assertOk()->assertSee('value="Dekan"', false)->assertSee('<td class="px-3 py-2 text-slate-600">2</td>', false);
    }

    // ---------- Akses ----------

    public function test_hanya_admin_boleh_membuka_dan_mengubah(): void
    {
        $jabatan = $this->jabatan('Dekan');
        auth()->logout();

        $this->get(route('admin.pengaturan.bagian', 'sks'))->assertRedirect(route('login'));
        $this->post(route('admin.jabatan.store'), ['nama' => 'X', 'sks_wajib' => 1])->assertRedirect(route('login'));

        $dosen = User::create([
            'name' => 'DOSEN UJI', 'username' => 'dosen-uji', 'password' => 'rahasia123',
            'role_id' => Role::where('nama', 'dosen')->value('id'), 'is_aktif' => true,
        ]);
        $this->actingAs($dosen);
        $this->get(route('admin.pengaturan.bagian', 'sks'))->assertForbidden();
        $this->put(route('admin.pengaturan.update', 'sks'), $this->nilaiDasar(['sks_wajib_luar_biasa' => 0]))->assertForbidden();
        $this->post(route('admin.jabatan.store'), ['nama' => 'X', 'sks_wajib' => 1])->assertForbidden();
        $this->put(route('admin.jabatan.update', $jabatan), ['nama' => 'Dekan', 'sks_wajib' => 0])->assertForbidden();
        $this->delete(route('admin.jabatan.destroy', $jabatan))->assertForbidden();

        $this->assertSame(3, $jabatan->fresh()->sks_wajib);
        $this->assertSame(0, KonfigurasiPenjadwalan::where('kunci', 'like', 'sks_wajib_%')->count());
    }
}
