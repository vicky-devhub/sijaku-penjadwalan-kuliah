<?php

namespace Tests\Feature\Tahap10C;

use App\Models\ActivityLog;
use App\Models\Saran;
use App\Models\User;
use Illuminate\Support\Facades\Route;
use Tests\Feature\Tahap7\TahapTujuhTestCase;

/** Tahap 10C-3b: saran ditujukan ke Admin atau pimpinan berjabatan penerima (Ketua Prodi, Direktur Akademik, Direktur Sistem Informasi). */
class SaranTujuanTest extends TahapTujuhTestCase
{
    private User $wr;
    private User $kaprodi;
    private User $dirAkademik;

    protected function setUp(): void
    {
        parent::setUp();
        $this->wr = $this->pimpinan('wr-t', 'Dr. Wakil Rektor', 'Wakil Rektor Bidang Akademik');
        $this->kaprodi = $this->pimpinan('kaprodi-t', 'Dr. Kaprodi', 'Ketua Program Studi');
        $this->dirAkademik = $this->pimpinan('dirakad-t', 'Dr. Direktur Akademik', 'Direktur Akademik');
    }

    private function pimpinan(string $username, string $nama, string $jabatan): User
    {
        $u = $this->akun('pimpinan', $username);
        $u->update(['name' => $nama, 'jabatan' => $jabatan]);

        return $u;
    }

    private function data(array $ubah = []): array
    {
        return $ubah + ['judul' => 'Usulan tindak lanjut', 'kategori' => 'jadwal', 'isi' => 'Mohon ditinjau penyesuaian jadwal semester depan.'];
    }

    private function kirim(User $oleh, ?string $tujuan, array $ubah = []): Saran
    {
        $this->actingAs($oleh)->post(route('pimpinan.saran.store'), $this->data($ubah + ['tujuan' => $tujuan]))->assertRedirect();

        return Saran::latest('id')->firstOrFail();
    }

    private function daftar($respons): array
    {
        return $respons->assertOk()->viewData('daftar')->pluck('judul')->all();
    }

    // ---------- Formulir dan pengiriman ----------

    public function test_formulir_menawarkan_admin_dan_jabatan_penerima(): void
    {
        $r = $this->actingAs($this->wr)->get(route('pimpinan.saran.create'))->assertOk();

        $this->assertSame(['admin', 'Ketua Program Studi', 'Direktur Akademik', 'Direktur Sistem Informasi'], array_keys($r->viewData('tujuan')));
        $r->assertSee('Ditujukan kepada')->assertSee('Admin Program Studi');
    }

    public function test_pilihan_tujuan_tidak_memuat_jabatan_pengirim_sendiri(): void
    {
        $r = $this->actingAs($this->kaprodi)->get(route('pimpinan.saran.create'))->assertOk();

        $this->assertSame(['admin', 'Direktur Akademik', 'Direktur Sistem Informasi'], array_keys($r->viewData('tujuan')));
    }

    public function test_tujuan_kosong_berarti_admin(): void
    {
        $this->actingAs($this->wr)->post(route('pimpinan.saran.store'), $this->data());

        $this->assertSame('admin', Saran::firstOrFail()->tujuan);
    }

    public function test_tujuan_asing_dan_tujuan_diri_sendiri_ditolak(): void
    {
        $this->actingAs($this->wr)->post(route('pimpinan.saran.store'), $this->data(['tujuan' => 'Rektor']))->assertSessionHasErrors('tujuan');
        $this->actingAs($this->wr)->post(route('pimpinan.saran.store'), $this->data(['tujuan' => 'Dekan']))->assertSessionHasErrors('tujuan');
        $this->actingAs($this->kaprodi)->post(route('pimpinan.saran.store'), $this->data(['tujuan' => 'Ketua Program Studi']))->assertSessionHasErrors('tujuan');
        $this->assertSame(0, Saran::count());
    }

    public function test_saran_ke_kaprodi_hanya_memberi_tahu_kaprodi(): void
    {
        $saran = $this->kirim($this->wr, 'Ketua Program Studi');

        $this->assertSame('Ketua Program Studi', $saran->tujuan);
        $this->assertSame('Ketua Program Studi', $saran->label_tujuan);
        $n = $this->kaprodi->notifications()->get();
        $this->assertCount(1, $n);
        $this->assertSame('baru', $n[0]->data['peristiwa']);
        $this->assertCount(0, $this->admin->notifications()->get());
        $this->assertCount(0, $this->dirAkademik->notifications()->get());
        $this->assertCount(0, $this->wr->notifications()->get());
        $this->assertTrue(ActivityLog::where('aksi', 'tambah')->where('deskripsi', 'like', 'Mengirim saran kepada Ketua Program Studi%')->exists());
    }

    public function test_saran_ke_admin_tidak_memberi_tahu_pimpinan_penerima(): void
    {
        $this->kirim($this->wr, 'admin');

        $this->assertCount(1, $this->admin->notifications()->get());
        $this->assertCount(0, $this->kaprodi->notifications()->get());
    }

    public function test_pesan_bila_belum_ada_akun_aktif_dengan_jabatan_tujuan(): void
    {
        $this->actingAs($this->wr)->post(route('pimpinan.saran.store'), $this->data(['tujuan' => 'Direktur Sistem Informasi']))
            ->assertSessionHas('success', fn ($v) => str_contains($v, 'belum ada akun aktif'));
        $this->assertSame(1, Saran::count());
    }

    public function test_akun_nonaktif_tidak_diberi_tahu(): void
    {
        $this->kaprodi->update(['is_aktif' => false]);

        $this->actingAs($this->wr)->post(route('pimpinan.saran.store'), $this->data(['tujuan' => 'Ketua Program Studi']))
            ->assertSessionHas('success', fn ($v) => str_contains($v, 'belum ada akun aktif'));
        $this->assertCount(0, $this->kaprodi->notifications()->get());
    }

    public function test_kecocokan_jabatan_tidak_peka_huruf_dan_spasi(): void
    {
        $lama = $this->pimpinan('kaprodi-lama', 'Kaprodi Lama', '  ketua PROGRAM studi ');

        $this->assertTrue($lama->menerimaSaran());
        $this->kirim($this->wr, 'Ketua Program Studi');
        $this->assertCount(1, $lama->notifications()->get());
    }

    public function test_pimpinan_penerima_dapat_mengirim_saran_ke_admin_dan_direktur(): void
    {
        $this->kirim($this->kaprodi, 'admin', ['judul' => 'Dari Kaprodi ke Admin']);
        $this->kirim($this->kaprodi, 'Direktur Akademik', ['judul' => 'Dari Kaprodi ke Direktur']);

        $this->assertCount(1, $this->dirAkademik->notifications()->get());
        $this->actingAs($this->kaprodi);
        $this->assertEqualsCanonicalizing(['Dari Kaprodi ke Direktur', 'Dari Kaprodi ke Admin'], $this->daftar($this->get(route('pimpinan.saran.index'))->assertSee('Direktur Akademik')));
    }

    // ---------- Menu dan akses kotak masuk ----------

    public function test_menu_saran_masuk_hanya_untuk_jabatan_penerima(): void
    {
        $this->actingAs($this->kaprodi)->get(route('pimpinan.dashboard'))->assertOk()->assertSee('Saran Masuk')->assertSee(route('pimpinan.saran-masuk.index'), false);
        $this->actingAs($this->dirAkademik)->get(route('pimpinan.dashboard'))->assertOk()->assertSee('Saran Masuk');
        $this->actingAs($this->wr)->get(route('pimpinan.dashboard'))->assertOk()->assertDontSee('Saran Masuk')->assertDontSee(route('pimpinan.saran-masuk.index'), false);
    }

    public function test_hanya_penerima_boleh_membuka_kotak_masuk_pimpinan(): void
    {
        $saran = $this->kirim($this->wr, 'Ketua Program Studi');
        $rute = [['get', route('pimpinan.saran-masuk.index')], ['get', route('pimpinan.saran-masuk.show', $saran)],
            ['post', route('pimpinan.saran-masuk.balas', $saran), ['isi' => 'Membalas tanpa hak']], ['patch', route('pimpinan.saran-masuk.status', $saran), ['status' => 'ditindaklanjuti']]];

        foreach ([$this->wr, $this->admin, $this->akun('dosen', 'd-t'), $this->akun('mahasiswa', 'm-t')] as $u) {
            $this->actingAs($u);
            foreach ($rute as $r) {
                $this->{$r[0]}($r[1], $r[2] ?? [])->assertForbidden();
            }
        }
        $this->assertSame(0, $saran->balasan()->count());
        $this->assertSame('baru', $saran->fresh()->status);

        auth()->logout();
        $this->get(route('pimpinan.saran-masuk.index'))->assertRedirect('/login');
    }

    public function test_kotak_masuk_pimpinan_hanya_memuat_saran_untuk_jabatannya(): void
    {
        $this->kirim($this->wr, 'Ketua Program Studi', ['judul' => 'Untuk Kaprodi']);
        $this->kirim($this->wr, 'Direktur Akademik', ['judul' => 'Untuk Direktur']);
        $this->kirim($this->wr, 'admin', ['judul' => 'Untuk Admin']);

        $this->assertSame(['Untuk Kaprodi'], $this->daftar($this->actingAs($this->kaprodi)->get(route('pimpinan.saran-masuk.index'))));
        $this->assertSame(['Untuk Direktur'], $this->daftar($this->actingAs($this->dirAkademik)->get(route('pimpinan.saran-masuk.index'))));
        $this->assertSame(['Untuk Admin'], $this->daftar($this->actingAs($this->admin)->get(route('admin.saran.index'))));
    }

    public function test_saran_untuk_tujuan_lain_dianggap_tidak_ada(): void
    {
        $untukDirektur = $this->kirim($this->wr, 'Direktur Akademik');
        $untukAdmin = $this->kirim($this->wr, 'admin');
        $untukKaprodi = $this->kirim($this->wr, 'Ketua Program Studi');

        $this->actingAs($this->kaprodi);
        foreach ([$untukDirektur, $untukAdmin] as $s) {
            $this->get(route('pimpinan.saran-masuk.show', $s))->assertNotFound();
            $this->post(route('pimpinan.saran-masuk.balas', $s), ['isi' => 'Bukan hak saya'])->assertNotFound();
            $this->patch(route('pimpinan.saran-masuk.status', $s), ['status' => 'dibaca'])->assertNotFound();
        }

        $this->actingAs($this->admin);
        $this->get(route('admin.saran.show', $untukKaprodi))->assertNotFound();
        $this->post(route('admin.saran.balas', $untukKaprodi), ['isi' => 'Bukan hak admin'])->assertNotFound();
        $this->patch(route('admin.saran.status', $untukKaprodi), ['status' => 'dibaca'])->assertNotFound();
        $this->delete(route('admin.saran.destroy', $untukKaprodi))->assertNotFound();
        $this->assertNotNull(Saran::find($untukKaprodi->id));
        $this->assertSame('baru', $untukKaprodi->fresh()->status);
    }

    // ---------- Penerima pimpinan menangani saran ----------

    public function test_penerima_membuka_membalas_dan_menandai_tindak_lanjut(): void
    {
        $saran = $this->kirim($this->wr, 'Ketua Program Studi');

        $this->actingAs($this->kaprodi)->get(route('pimpinan.saran-masuk.show', $saran))->assertOk()->assertSee($saran->judul)->assertSee('Kirim Balasan');
        $this->assertSame('dibaca', $saran->fresh()->status);

        $this->post(route('pimpinan.saran-masuk.balas', $saran), ['isi' => 'Akan kami bahas pada rapat prodi.'])->assertSessionHas('success');
        $this->patch(route('pimpinan.saran-masuk.status', $saran), ['status' => 'ditindaklanjuti'])->assertSessionHas('success');

        $this->assertSame('Dr. Kaprodi', $saran->balasan()->firstOrFail()->nama);
        $this->assertSame('ditindaklanjuti', $saran->fresh()->status);
        $peristiwa = $this->wr->notifications()->get()->pluck('data.peristiwa')->sort()->values()->all();
        $this->assertSame(['dibalas', 'ditindaklanjuti'], $peristiwa);

        $this->actingAs($this->wr)->get(route('pimpinan.saran.show', $saran))->assertOk()->assertSee('Akan kami bahas')->assertSee('Ditujukan kepada Ketua Program Studi');
    }

    public function test_penerima_pimpinan_tidak_dapat_menghapus_saran(): void
    {
        $saran = $this->kirim($this->wr, 'Ketua Program Studi');

        $this->assertFalse(Route::has('pimpinan.saran-masuk.destroy'));
        $this->actingAs($this->kaprodi)->delete('/pimpinan/saran-masuk/' . $saran->id)->assertStatus(405);
        $this->get(route('pimpinan.saran-masuk.show', $saran))->assertOk()->assertDontSee('Hapus');
        $this->assertNotNull(Saran::find($saran->id));
    }

    public function test_validasi_balasan_penerima_pimpinan(): void
    {
        $saran = $this->kirim($this->wr, 'Ketua Program Studi');

        $this->actingAs($this->kaprodi)->post(route('pimpinan.saran-masuk.balas', $saran), ['isi' => ''])->assertSessionHasErrors('isi');
        $this->patch(route('pimpinan.saran-masuk.status', $saran), ['status' => 'ngawur'])->assertSessionHasErrors('status');
    }

    public function test_notifikasi_membuka_halaman_sesuai_peran_pada_saran(): void
    {
        $saran = $this->kirim($this->wr, 'Ketua Program Studi');
        $this->actingAs($this->kaprodi)->post(route('notifikasi.buka', $this->kaprodi->notifications()->firstOrFail()->id))
            ->assertRedirect(route('pimpinan.saran-masuk.show', $saran));

        $this->post(route('pimpinan.saran-masuk.balas', $saran), ['isi' => 'Terima kasih atas sarannya.']);
        $this->actingAs($this->wr)->post(route('notifikasi.buka', $this->wr->notifications()->firstOrFail()->id))
            ->assertRedirect(route('pimpinan.saran.show', $saran));
    }

    public function test_kaprodi_yang_membalas_saran_dari_direktur_mendapat_balasan_di_halaman_saran_miliknya(): void
    {
        $saran = $this->kirim($this->kaprodi, 'Direktur Akademik');
        $this->actingAs($this->dirAkademik)->post(route('pimpinan.saran-masuk.balas', $saran), ['isi' => 'Disetujui untuk dibahas.']);

        $n = $this->kaprodi->notifications()->firstOrFail();      // kaprodi sebagai pengirim, bukan penerima
        $this->actingAs($this->kaprodi)->post(route('notifikasi.buka', $n->id))->assertRedirect(route('pimpinan.saran.show', $saran));
    }

    // ---------- Akun pimpinan: jabatan ----------

    public function test_formulir_akun_menyediakan_semua_jabatan(): void
    {
        $r = $this->actingAs($this->admin)->get(route('admin.pimpinan.create'))->assertOk();

        $this->assertSame(['Wakil Rektor Bidang Akademik', 'Dekan', 'Ketua Program Studi', 'Direktur Akademik', 'Direktur Sistem Informasi'], array_keys($r->viewData('jabatan')));
    }

    public function test_jabatan_baru_diterima_dan_jabatan_di_luar_daftar_ditolak(): void
    {
        $this->actingAs($this->admin);
        $akun = fn (string $username, string $jabatan) => ['name' => 'Akun Uji', 'jabatan' => $jabatan, 'username' => $username, 'password' => 'sandiawal123', 'is_aktif' => 1];

        $this->post(route('admin.pimpinan.store'), $akun('dirsi-baru', 'Direktur Sistem Informasi'))->assertSessionHasNoErrors();
        $this->post(route('admin.pimpinan.store'), $akun('rektor-baru', 'Rektor'))->assertSessionHasErrors('jabatan');

        $dirSi = User::where('username', 'dirsi-baru')->firstOrFail();
        $this->assertTrue($dirSi->menerimaSaran());
        $this->assertNull(User::where('username', 'rektor-baru')->first());
    }

    public function test_jabatan_lama_di_luar_daftar_tetap_boleh_dipertahankan_saat_ubah(): void
    {
        $lama = $this->pimpinan('wakil-dekan', 'Wakil Dekan', 'Wakil Dekan');
        $this->actingAs($this->admin);

        $r = $this->get(route('admin.pimpinan.edit', $lama))->assertOk();
        $this->assertContains('Wakil Dekan', array_keys($r->viewData('jabatan')));
        $this->put(route('admin.pimpinan.update', $lama), ['name' => 'Wakil Dekan Baru', 'jabatan' => 'Wakil Dekan', 'username' => 'wakil-dekan', 'password' => '', 'is_aktif' => 1])->assertSessionHasNoErrors();
        $this->assertSame('Wakil Dekan Baru', $lama->fresh()->name);
        $this->assertFalse($lama->fresh()->menerimaSaran());
    }

    public function test_saran_lama_tanpa_tujuan_tetap_ke_admin(): void
    {
        $lama = Saran::create(['user_id' => $this->wr->id, 'nama_pengirim' => 'WR', 'judul' => 'Saran lama', 'kategori' => 'lainnya', 'isi' => 'Isi saran lama.']);

        $this->assertSame('admin', $lama->fresh()->tujuan);
        $this->assertSame(['Saran lama'], $this->daftar($this->actingAs($this->admin)->get(route('admin.saran.index'))));
    }
}
