<?php

namespace Tests\Feature\Tahap10H;

use App\Models\ActivityLog;
use App\Models\Dosen;
use App\Models\User;
use App\Notifications\JadwalDiperbarui;
use App\Notifications\JadwalPimpinanNotifikasi;
use App\Services\PublikasiService;
use Tests\Feature\Tahap7\TahapTujuhTestCase;

/** Tahap 10H: akun pimpinan dapat ditautkan ke data dosen, sehingga pimpinan yang mengajar cukup memakai satu akun. */
class PimpinanTertautDosenTest extends TahapTujuhTestCase
{
    private User $dekan;
    private Dosen $dosenDekan;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dekan = $this->akun('pimpinan', 'dekan-tautan');
        $this->dekan->update(['jabatan' => 'Dekan', 'name' => 'Dekan Asli']);
        $this->dosenDekan = Dosen::create(['nama_lengkap' => 'Dekan Pengajar, M.T.', 'nama_kunci' => 'dekan pengajar', 'user_id' => $this->dekan->id]);
    }

    private function formPimpinan(array $tambah = []): array
    {
        return array_merge(['name' => 'Dekan Asli', 'jabatan' => 'Dekan', 'username' => 'dekan-tautan', 'is_aktif' => 1], $tambah);
    }

    // ---------- Penautan oleh admin ----------

    public function test_admin_menautkan_akun_baru_ke_dosen_dan_tercatat(): void
    {
        $bebas = Dosen::create(['nama_lengkap' => 'Dosen Bebas', 'nama_kunci' => 'dosen bebas']);

        $this->actingAs($this->admin)->post(route('admin.pimpinan.store'), $this->formPimpinan(['name' => 'Kaprodi Baru', 'username' => 'kaprodi-baru', 'password' => 'rahasia123', 'dosen_id' => $bebas->id]))
            ->assertRedirect(route('admin.pimpinan.index'));

        $akun = User::where('username', 'kaprodi-baru')->first();
        $this->assertSame($akun->id, $bebas->fresh()->user_id);
        $this->assertTrue(ActivityLog::where('deskripsi', 'like', '%Kaprodi Baru%ditautkan ke dosen Dosen Bebas%')->exists());
    }

    public function test_dosen_dengan_akun_dosen_ditawarkan_dan_akun_lamanya_dinonaktifkan(): void
    {
        $akunDosen = $this->akun('dosen', 'dsn-aku');
        $punyaAkun = Dosen::create(['nama_lengkap' => 'Vicky Contoh', 'nama_kunci' => 'vicky contoh', 'user_id' => $akunDosen->id]);

        $this->actingAs($this->admin)->get(route('admin.pimpinan.create'))->assertOk()->assertSee('Vicky Contoh')->assertSee('punya akun dosen: dsn-aku');

        $this->post(route('admin.pimpinan.store'), $this->formPimpinan(['name' => 'Kaprodi Vicky', 'username' => 'kaprodi-vicky', 'password' => 'rahasia123', 'dosen_id' => $punyaAkun->id]))
            ->assertRedirect(route('admin.pimpinan.index'))->assertSessionHas('success', fn ($m) => str_contains($m, 'dsn-aku'));

        $baru = User::where('username', 'kaprodi-vicky')->first();
        $this->assertSame($baru->id, $punyaAkun->fresh()->user_id);
        $this->assertFalse($akunDosen->fresh()->is_aktif);
        $this->assertNotNull(User::find($akunDosen->id));       // tidak dihapus
        $this->assertTrue(ActivityLog::where('deskripsi', 'like', '%akun dosen dsn-aku dinonaktifkan%')->exists());
    }

    public function test_dosen_milik_akun_non_dosen_tidak_dapat_dipilih(): void
    {
        $adminLain = $this->akun('admin', 'admin-lain');
        $d = Dosen::create(['nama_lengkap' => 'Dosen Akun Admin', 'nama_kunci' => 'dosen akun admin', 'user_id' => $adminLain->id]);

        $this->actingAs($this->admin)->post(route('admin.pimpinan.store'), $this->formPimpinan(['username' => 'baru-x', 'password' => 'rahasia123', 'dosen_id' => $d->id]))
            ->assertSessionHasErrors('dosen_id');
        $this->assertNull(User::where('username', 'baru-x')->first());
        $this->assertTrue($adminLain->fresh()->is_aktif);
    }

    public function test_dosen_tertaut_ke_pimpinan_lain_tidak_dapat_dipilih_dan_milik_sendiri_tetap_tampil(): void
    {
        $lain = $this->akun('pimpinan', 'pimpinan-lain');
        $lain->update(['jabatan' => 'Dekan']);

        $this->actingAs($this->admin)->put(route('admin.pimpinan.update', $lain), $this->formPimpinan(['username' => 'pimpinan-lain', 'dosen_id' => $this->dosenDekan->id]))
            ->assertSessionHasErrors('dosen_id');

        $this->get(route('admin.pimpinan.edit', $this->dekan))->assertOk()->assertSee('Dekan Pengajar');
    }

    public function test_mengganti_dan_melepas_tautan(): void
    {
        $baru = Dosen::create(['nama_lengkap' => 'Dosen Pengganti', 'nama_kunci' => 'dosen pengganti']);
        $this->actingAs($this->admin);

        $this->put(route('admin.pimpinan.update', $this->dekan), $this->formPimpinan(['dosen_id' => $baru->id]))->assertRedirect();
        $this->assertNull($this->dosenDekan->fresh()->user_id);
        $this->assertSame($this->dekan->id, $baru->fresh()->user_id);

        $this->put(route('admin.pimpinan.update', $this->dekan), $this->formPimpinan(['dosen_id' => '']))->assertRedirect();
        $this->assertNull($baru->fresh()->user_id);
        $this->assertTrue(ActivityLog::where('deskripsi', 'like', '%tautan dosen dilepas%')->exists());
    }

    public function test_daftar_akun_pimpinan_menampilkan_dosen_tertaut(): void
    {
        $this->actingAs($this->admin)->get(route('admin.pimpinan.index'))->assertOk()->assertSee('Dekan Pengajar');
    }

    public function test_menghapus_akun_pimpinan_hanya_melepas_tautan_dosen(): void
    {
        $this->actingAs($this->admin)->delete(route('admin.pimpinan.destroy', $this->dekan))->assertRedirect();

        $this->assertNotNull($this->dosenDekan->fresh());
        $this->assertNull($this->dosenDekan->fresh()->user_id);
    }

    // ---------- Pelindung di sisi data dosen ----------

    public function test_mengubah_data_dosen_tidak_menyentuh_akun_pimpinan(): void
    {
        $this->actingAs($this->admin)->put(route('admin.dosen.update', $this->dosenDekan), [
            'nama_lengkap' => 'Nama Dosen Diubah', 'status_verifikasi' => 'terverifikasi', 'username' => 'dibajak', 'password' => 'sandibaru123', 'akun_aktif' => 0,
        ])->assertRedirect();

        $akun = $this->dekan->fresh();
        $this->assertSame('Dekan Asli', $akun->name);
        $this->assertSame('dekan-tautan', $akun->username);
        $this->assertTrue($akun->is_aktif);
        $this->assertSame($akun->id, $this->dosenDekan->fresh()->user_id);
        $this->assertSame('Nama Dosen Diubah', $this->dosenDekan->fresh()->nama_lengkap);
    }

    public function test_menghapus_dosen_tertaut_tidak_menghapus_akun_pimpinan(): void
    {
        $this->actingAs($this->admin)->delete(route('admin.dosen.destroy', $this->dosenDekan))->assertRedirect();

        $this->assertNull(Dosen::find($this->dosenDekan->id));
        $this->assertNotNull(User::find($this->dekan->id));
    }

    public function test_formulir_dosen_menjelaskan_akun_dikelola_di_akun_pimpinan(): void
    {
        $this->actingAs($this->admin)->get(route('admin.dosen.edit', $this->dosenDekan))->assertOk()->assertSee('Akun Pimpinan')->assertDontSee('Password baru');
    }

    // ---------- Jadwal mengajar saya ----------

    public function test_pimpinan_tertaut_melihat_menu_dan_hanya_jadwal_terbit_miliknya(): void
    {
        $this->sisip('MK Dekan Terbit', $this->dosenDekan, $this->kA, 1, '07:30:00', '10:00:00', 'published');
        $this->sisip('MK Dekan Draf', $this->dosenDekan, $this->kB, 2, '07:30:00', '10:00:00', 'draft');
        $this->sisip('MK Dosen Lain', $this->dosen, $this->kC, 3, '07:30:00', '10:00:00', 'published');

        $this->actingAs($this->dekan)->get(route('pimpinan.dashboard'))->assertOk()->assertSee(route('pimpinan.jadwal-saya.index'), false);
        $this->get(route('pimpinan.jadwal-saya.index'))->assertOk()
            ->assertSee('MK Dekan Terbit')->assertDontSee('MK Dekan Draf')->assertDontSee('MK Dosen Lain');
    }

    public function test_pimpinan_tanpa_tautan_ditolak_dan_menunya_tersembunyi(): void
    {
        $biasa = $this->akun('pimpinan', 'pimpinan-biasa');
        $biasa->update(['jabatan' => 'Wakil Rektor Bidang Akademik']);

        $this->actingAs($biasa)->get(route('pimpinan.jadwal-saya.index'))->assertForbidden();
        $this->get(route('pimpinan.dashboard'))->assertOk()->assertDontSee(route('pimpinan.jadwal-saya.index'), false);
    }

    public function test_peran_lain_tidak_dapat_membuka_jadwal_saya_pimpinan(): void
    {
        $this->get(route('pimpinan.jadwal-saya.index'))->assertRedirect(route('login'));
        foreach ([$this->admin, $this->akun('dosen', 'dsn-js'), $this->akun('mahasiswa', 'mhs-js')] as $u) {
            $this->actingAs($u)->get(route('pimpinan.jadwal-saya.index'))->assertForbidden();
        }
    }

    public function test_filter_hari_pada_jadwal_saya(): void
    {
        $this->sisip('MK Senin Dekan', $this->dosenDekan, $this->kA, 1, '07:30:00', '10:00:00', 'published');
        $this->sisip('MK Rabu Dekan', $this->dosenDekan, $this->kB, 3, '07:30:00', '10:00:00', 'published');

        $this->actingAs($this->dekan)->get(route('pimpinan.jadwal-saya.index', ['hari' => 3]))->assertOk()
            ->assertSee('MK Rabu Dekan')->assertDontSee('MK Senin Dekan');
    }

    // ---------- Notifikasi gabungan ----------

    public function test_pimpinan_tertaut_menerima_satu_notifikasi_gabungan_bukan_dua(): void
    {
        $lain = $this->akun('pimpinan', 'pimpinan-lain-n');
        $lain->update(['jabatan' => 'Ketua Program Studi']);
        $this->sisip('MK Dekan', $this->dosenDekan, $this->kA, 1, '07:30:00', '10:00:00', 'approved');
        $this->sisip('MK Lain', $this->dosen, $this->kB, 2, '07:30:00', '10:00:00', 'approved');

        app(PublikasiService::class)->proses('terbitkan', $this->ta->id);

        $this->assertSame(0, $this->dekan->notifications()->where('type', JadwalDiperbarui::class)->count());
        $n = $this->dekan->notifications()->where('type', JadwalPimpinanNotifikasi::class)->sole();
        $this->assertStringContainsString('1 di antaranya adalah jadwal mengajar Anda', $n->data['pesan']);

        $m = $lain->notifications()->where('type', JadwalPimpinanNotifikasi::class)->sole();
        $this->assertStringNotContainsString('jadwal mengajar Anda', $m->data['pesan']);
    }

    public function test_dosen_biasa_tetap_menerima_notifikasi_dosen(): void
    {
        $akunDosen = $this->akun('dosen', 'dsn-notif');
        $this->dosen->update(['user_id' => $akunDosen->id]);
        $this->sisip('MK Biasa', $this->dosen, $this->kA, 1, '07:30:00', '10:00:00', 'approved');

        app(PublikasiService::class)->proses('terbitkan', $this->ta->id);

        $this->assertSame(1, $akunDosen->notifications()->where('type', JadwalDiperbarui::class)->count());
    }

    public function test_notifikasi_pimpinan_tertaut_mengarah_ke_jadwal_saya(): void
    {
        $this->sisip('MK Arah', $this->dosenDekan, $this->kA, 1, '07:30:00', '10:00:00', 'approved');
        app(PublikasiService::class)->proses('terbitkan', $this->ta->id);
        $n = $this->dekan->notifications()->where('type', JadwalPimpinanNotifikasi::class)->sole();

        $this->actingAs($this->dekan)->post(route('notifikasi.buka', $n->id))->assertRedirect(route('pimpinan.jadwal-saya.index'));
    }
}
