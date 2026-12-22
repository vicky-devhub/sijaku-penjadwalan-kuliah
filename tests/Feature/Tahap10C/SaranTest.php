<?php

namespace Tests\Feature\Tahap10C;

use App\Models\ActivityLog;
use App\Models\Dosen;
use App\Models\MataKuliah;
use App\Models\Saran;
use App\Models\User;
use App\Notifications\SaranNotifikasi;
use Tests\Feature\Tahap7\TahapTujuhTestCase;

/** Tahap 10C-3: Form Saran pimpinan, kotak masuk penerima, status, balasan, dan notifikasi. */
class SaranTest extends TahapTujuhTestCase
{
    private User $wr;
    private User $dekan;

    protected function setUp(): void
    {
        parent::setUp();
        $this->wr = $this->akun('pimpinan', 'wr-saran');
        $this->wr->update(['name' => 'Dr. Wakil Rektor', 'jabatan' => 'Wakil Rektor Bidang Akademik']);
        $this->dekan = $this->akun('pimpinan', 'dekan-saran');
        $this->dekan->update(['name' => 'Dr. Dekan', 'jabatan' => 'Dekan']);
    }

    private function data(array $ubah = []): array
    {
        return $ubah + ['judul' => 'Usulan jadwal praktikum', 'kategori' => 'jadwal', 'isi' => 'Mohon praktikum tidak dijadwalkan bersamaan dengan kuliah umum.'];
    }

    private function kirim(?User $oleh = null, array $ubah = []): Saran
    {
        $this->actingAs($oleh ?? $this->wr)->post(route('pimpinan.saran.store'), $this->data($ubah))->assertRedirect();

        return Saran::latest('id')->firstOrFail();
    }

    private function tanggal(Saran $s, int $hariLalu): void
    {
        Saran::whereKey($s->id)->update(['created_at' => now()->subDays($hariLalu)]);
    }

    // ---------- Pimpinan: kirim dan lihat ----------

    public function test_daftar_saran_kosong_dengan_tombol_kirim(): void
    {
        $this->actingAs($this->wr)->get(route('pimpinan.saran.index'))->assertOk()->assertSee('Anda belum mengirim saran')->assertSee('Kirim Saran');
    }

    public function test_formulir_memuat_kategori_dan_pilihan_terkait(): void
    {
        MataKuliah::create(['nama' => 'Basis Data Lanjut', 'nama_kunci' => 'basis data lanjut', 'sks' => 3]);

        $this->actingAs($this->wr)->get(route('pimpinan.saran.create'))->assertOk()
            ->assertSee('Jadwal perkuliahan')->assertSee('Beban SKS dosen')->assertSee('Dosen Satu')->assertSee('Basis Data Lanjut')->assertSee('Program Studi');
    }

    public function test_kirim_saran_tersimpan_dengan_nama_dan_jabatan_pengirim(): void
    {
        $r = $this->actingAs($this->wr)->post(route('pimpinan.saran.store'), $this->data());
        $saran = Saran::firstOrFail();

        $r->assertRedirect(route('pimpinan.saran.show', $saran))->assertSessionHas('success');
        $this->assertSame($this->wr->id, $saran->user_id);
        $this->assertSame('Dr. Wakil Rektor', $saran->nama_pengirim);
        $this->assertSame('Wakil Rektor Bidang Akademik', $saran->jabatan_pengirim);
        $this->assertSame('baru', $saran->status);
        $this->assertTrue(ActivityLog::where('aksi', 'tambah')->where('deskripsi', 'like', 'Mengirim saran%')->exists());
    }

    public function test_saran_dapat_ditautkan_ke_dosen_dan_mata_kuliah(): void
    {
        $mk = MataKuliah::create(['nama' => 'Jaringan Lanjut', 'nama_kunci' => 'jaringan lanjut', 'sks' => 3]);

        $saran = $this->kirim($this->wr, ['dosen_id' => $this->dosen->id, 'mata_kuliah_id' => $mk->id]);

        $this->assertSame($this->dosen->id, $saran->dosen_id);
        $this->actingAs($this->wr)->get(route('pimpinan.saran.show', $saran))->assertOk()->assertSee('Dosen Satu, S.Kom., M.Kom.')->assertSee('Jaringan Lanjut');
    }

    public function test_validasi_pengiriman_saran(): void
    {
        $this->actingAs($this->wr);

        $this->post(route('pimpinan.saran.store'), $this->data(['judul' => '']))->assertSessionHasErrors('judul');
        $this->post(route('pimpinan.saran.store'), $this->data(['kategori' => 'ngawur']))->assertSessionHasErrors('kategori');
        $this->post(route('pimpinan.saran.store'), $this->data(['isi' => 'pendek']))->assertSessionHasErrors('isi');
        $this->post(route('pimpinan.saran.store'), $this->data(['isi' => str_repeat('a', 5001)]))->assertSessionHasErrors('isi');
        $this->post(route('pimpinan.saran.store'), $this->data(['dosen_id' => 99999]))->assertSessionHasErrors('dosen_id');
        $this->post(route('pimpinan.saran.store'), $this->data(['mata_kuliah_id' => 99999]))->assertSessionHasErrors('mata_kuliah_id');
        $this->assertSame(0, Saran::count());
    }

    public function test_pengirim_tidak_dapat_dipalsukan_lewat_isian(): void
    {
        $this->actingAs($this->wr)->post(route('pimpinan.saran.store'), $this->data(['user_id' => $this->dekan->id, 'nama_pengirim' => 'Orang Lain', 'status' => 'ditindaklanjuti']));
        $saran = Saran::firstOrFail();

        $this->assertSame($this->wr->id, $saran->user_id);
        $this->assertSame('Dr. Wakil Rektor', $saran->nama_pengirim);
        $this->assertSame('baru', $saran->status);
    }

    public function test_isi_saran_tidak_dijalankan_sebagai_html(): void
    {
        $saran = $this->kirim($this->wr, ['judul' => '<b>Judul</b>', 'isi' => '<script>alert(1)</script> isi saran panjang']);

        $this->actingAs($this->wr)->get(route('pimpinan.saran.show', $saran))->assertOk()
            ->assertDontSee('<script>alert(1)</script>', false)->assertSee('&lt;script&gt;', false);
    }

    public function test_pimpinan_hanya_melihat_saran_miliknya(): void
    {
        $milikWr = $this->kirim($this->wr, ['judul' => 'Saran milik WR']);
        $this->kirim($this->dekan, ['judul' => 'Saran milik Dekan']);

        $this->actingAs($this->wr)->get(route('pimpinan.saran.index'))->assertOk()->assertSee('Saran milik WR')->assertDontSee('Saran milik Dekan');
        $milikDekan = Saran::where('judul', 'Saran milik Dekan')->firstOrFail();
        $this->get(route('pimpinan.saran.show', $milikDekan))->assertNotFound();
        $this->get(route('pimpinan.saran.show', $milikWr))->assertOk();
    }

    // ---------- Notifikasi ----------

    public function test_penerima_mendapat_notifikasi_saran_baru_dan_pengirim_tidak(): void
    {
        $saran = $this->kirim();

        $n = $this->admin->notifications()->get();
        $this->assertCount(1, $n);
        $this->assertSame('saran', $n[0]->data['jenis']);
        $this->assertSame($saran->id, $n[0]->data['saran_id']);
        $this->assertSame('baru', $n[0]->data['peristiwa']);
        $this->assertStringContainsString('Dr. Wakil Rektor', $n[0]->data['judul']);
        $this->assertCount(0, $this->wr->notifications()->get());
    }

    public function test_admin_nonaktif_tidak_mendapat_notifikasi(): void
    {
        $mati = $this->akun('admin', 'admin-mati');
        $mati->update(['is_aktif' => false]);

        $this->kirim();

        $this->assertCount(1, $this->admin->notifications()->get());
        $this->assertCount(0, $mati->notifications()->get());
    }

    public function test_penerima_mengikuti_pengaturan_config(): void
    {
        config(['saran.penerima' => ['pimpinan']]);

        $this->kirim($this->wr);

        $this->assertCount(0, $this->admin->notifications()->get());
        $this->assertCount(1, $this->dekan->notifications()->get());
    }

    public function test_membuka_notifikasi_mengarah_ke_saran_terkait(): void
    {
        $saran = $this->kirim();
        $n = $this->admin->notifications()->firstOrFail();

        $this->actingAs($this->admin)->post(route('notifikasi.buka', $n->id))->assertRedirect(route('admin.saran.show', $saran));

        $this->actingAs($this->admin)->post(route('admin.saran.balas', $saran), ['isi' => 'Terima kasih, kami tinjau.']);
        $balasan = $this->wr->notifications()->firstOrFail();
        $this->actingAs($this->wr)->post(route('notifikasi.buka', $balasan->id))->assertRedirect(route('pimpinan.saran.show', $saran));
    }

    public function test_notifikasi_saran_yang_sudah_dihapus_mengarah_ke_daftar(): void
    {
        $saran = $this->kirim();
        $n = $this->admin->notifications()->firstOrFail();
        $saran->delete();

        $this->actingAs($this->admin)->post(route('notifikasi.buka', $n->id))->assertRedirect(route('admin.saran.index'));
    }

    // ---------- Penerima (admin): kotak masuk ----------

    public function test_kotak_masuk_menampilkan_semua_saran_baru_di_atas_dan_jumlahnya(): void
    {
        $a = $this->kirim($this->wr, ['judul' => 'Saran A lama']);
        $b = $this->kirim($this->dekan, ['judul' => 'Saran B baru']);
        $c = $this->kirim($this->wr, ['judul' => 'Saran C dibaca']);
        Saran::whereKey($a->id)->update(['status' => 'ditindaklanjuti']);
        Saran::whereKey($c->id)->update(['status' => 'dibaca']);
        $this->tanggal($a, 3);
        $this->tanggal($b, 2);
        $this->tanggal($c, 1);

        $r = $this->actingAs($this->admin)->get(route('admin.saran.index'))->assertOk();

        $this->assertSame(['Saran B baru', 'Saran C dibaca', 'Saran A lama'], $r->viewData('daftar')->pluck('judul')->all());    // baru dulu, lalu terbaru
        $r->assertViewHas('jumlahBaru', 1)->assertSee('1 saran baru')->assertSee('Dr. Dekan')->assertSee('Wakil Rektor Bidang Akademik');
    }

    public function test_filter_dan_pencarian_kotak_masuk(): void
    {
        $this->kirim($this->wr, ['judul' => 'Soal jadwal', 'kategori' => 'jadwal']);
        $this->kirim($this->dekan, ['judul' => 'Soal fitur', 'kategori' => 'fitur']);
        $this->actingAs($this->admin);

        // Diperiksa lewat data tampilan: lonceng notifikasi di header admin juga memuat judul saran
        $judul = fn (array $kueri) => $this->get(route('admin.saran.index', $kueri))->assertOk()->viewData('daftar')->pluck('judul')->all();

        $this->assertSame(['Soal fitur'], $judul(['kategori' => 'fitur']));
        $this->assertSame(['Soal fitur'], $judul(['q' => 'Dekan']));
        $this->assertSame(['Soal jadwal'], $judul(['q' => 'jadwal']));
        $this->assertSame([], $judul(['status' => 'dibaca']));
        $this->get(route('admin.saran.index', ['status' => 'dibaca']))->assertSee('Belum ada saran yang cocok');
        $this->get(route('admin.saran.index', ['status' => 'ngawur']))->assertSessionHasErrors('status');
    }

    public function test_membuka_saran_mengubah_baru_menjadi_dibaca_tetapi_tidak_menurunkan_status_lain(): void
    {
        $saran = $this->kirim();
        $this->actingAs($this->admin)->get(route('admin.saran.show', $saran))->assertOk()->assertSee($saran->judul)->assertSee('Kirim Balasan');
        $this->assertSame('dibaca', $saran->fresh()->status);

        Saran::whereKey($saran->id)->update(['status' => 'ditindaklanjuti']);
        $this->get(route('admin.saran.show', $saran));
        $this->assertSame('ditindaklanjuti', $saran->fresh()->status);
    }

    // ---------- Balasan dan status ----------

    public function test_admin_membalas_dan_pengirim_diberi_tahu_serta_melihat_balasannya(): void
    {
        $saran = $this->kirim();
        $this->actingAs($this->admin)->post(route('admin.saran.balas', $saran), ['isi' => 'Terima kasih, jadwal praktikum akan kami sesuaikan.'])->assertSessionHas('success');

        $b = $saran->balasan()->firstOrFail();
        $this->assertSame($this->admin->name, $b->nama);
        $this->assertSame('dibaca', $saran->fresh()->status);
        $n = $this->wr->notifications()->get();
        $this->assertCount(1, $n);
        $this->assertSame('dibalas', $n[0]->data['peristiwa']);

        $this->actingAs($this->wr)->get(route('pimpinan.saran.show', $saran))->assertOk()->assertSee('akan kami sesuaikan')->assertSee('Balasan (1)');
    }

    public function test_validasi_balasan(): void
    {
        $saran = $this->kirim();
        $this->actingAs($this->admin);

        $this->post(route('admin.saran.balas', $saran), ['isi' => ''])->assertSessionHasErrors('isi');
        $this->post(route('admin.saran.balas', $saran), ['isi' => str_repeat('b', 2001)])->assertSessionHasErrors('isi');
        $this->assertSame(0, $saran->balasan()->count());
    }

    public function test_status_ditindaklanjuti_memberi_tahu_pengirim_sekali(): void
    {
        $saran = $this->kirim();
        $this->actingAs($this->admin);

        $this->patch(route('admin.saran.status', $saran), ['status' => 'ditindaklanjuti'])->assertSessionHas('success');
        $this->patch(route('admin.saran.status', $saran), ['status' => 'ditindaklanjuti']);          // tidak berubah: tidak diberi tahu lagi

        $this->assertSame('ditindaklanjuti', $saran->fresh()->status);
        $this->assertCount(1, $this->wr->notifications()->where('type', SaranNotifikasi::class)->get());
        $this->assertSame('ditindaklanjuti', $this->wr->notifications()->first()->data['peristiwa']);
        $this->assertTrue(ActivityLog::where('aksi', 'ubah')->where('deskripsi', 'like', 'Mengubah status saran%')->exists());
    }

    public function test_status_selain_ditindaklanjuti_tidak_memicu_notifikasi_dan_nilai_asing_ditolak(): void
    {
        $saran = $this->kirim();
        $this->actingAs($this->admin);

        $this->patch(route('admin.saran.status', $saran), ['status' => 'dibaca']);
        $this->patch(route('admin.saran.status', $saran), ['status' => 'ngawur'])->assertSessionHasErrors('status');

        $this->assertSame('dibaca', $saran->fresh()->status);
        $this->assertCount(0, $this->wr->notifications()->get());
    }

    public function test_pengirim_nonaktif_tidak_diberi_notifikasi_balasan(): void
    {
        $saran = $this->kirim();
        $this->wr->update(['is_aktif' => false]);

        $this->actingAs($this->admin)->post(route('admin.saran.balas', $saran), ['isi' => 'Balasan untuk akun nonaktif.'])->assertSessionHas('success');

        $this->assertCount(0, $this->wr->notifications()->get());
    }

    public function test_admin_menghapus_saran_beserta_balasan(): void
    {
        $saran = $this->kirim();
        $this->actingAs($this->admin)->post(route('admin.saran.balas', $saran), ['isi' => 'Balasan akan ikut terhapus.']);

        $this->delete(route('admin.saran.destroy', $saran))->assertRedirect(route('admin.saran.index'));

        $this->assertNull(Saran::find($saran->id));
        $this->assertSame(0, \App\Models\SaranBalasan::count());
        $this->assertTrue(ActivityLog::where('aksi', 'hapus')->where('deskripsi', 'like', 'Menghapus saran%')->exists());
    }

    public function test_saran_tetap_terbaca_bila_akun_pengirim_dihapus(): void
    {
        $saran = $this->kirim();
        $this->wr->delete();

        $this->actingAs($this->admin)->get(route('admin.saran.show', $saran))->assertOk()->assertSee('Dr. Wakil Rektor');
        $this->post(route('admin.saran.balas', $saran), ['isi' => 'Tetap dapat dibalas.'])->assertSessionHas('success');
        $this->assertNull($saran->fresh()->user_id);
    }

    public function test_dosen_terkait_dihapus_saran_tetap_ada(): void
    {
        $saran = $this->kirim($this->wr, ['dosen_id' => $this->dosen->id]);
        $this->dosen->delete();

        $this->assertNull($saran->fresh()->dosen_id);
        $this->assertNotNull(Saran::find($saran->id));
    }

    // ---------- Akses ----------

    public function test_pimpinan_tidak_dapat_membuka_kotak_masuk_dan_admin_tidak_dapat_membuka_area_pimpinan(): void
    {
        $saran = $this->kirim();

        $this->actingAs($this->wr);
        $this->get(route('admin.saran.index'))->assertForbidden();
        $this->get(route('admin.saran.show', $saran))->assertForbidden();
        $this->post(route('admin.saran.balas', $saran), ['isi' => 'Membalas sendiri'])->assertForbidden();
        $this->patch(route('admin.saran.status', $saran), ['status' => 'ditindaklanjuti'])->assertForbidden();
        $this->delete(route('admin.saran.destroy', $saran))->assertForbidden();

        $this->actingAs($this->admin);
        $this->get(route('pimpinan.saran.index'))->assertForbidden();
        $this->post(route('pimpinan.saran.store'), $this->data())->assertForbidden();
        $this->assertSame(1, Saran::count());
        $this->assertSame(0, $saran->balasan()->count());
    }

    public function test_dosen_mahasiswa_dan_tamu_tidak_dapat_mengakses_saran(): void
    {
        $saran = $this->kirim();
        $rute = [route('pimpinan.saran.index'), route('pimpinan.saran.create'), route('pimpinan.saran.show', $saran), route('admin.saran.index'), route('admin.saran.show', $saran)];

        foreach ([$this->akun('dosen', 'd-saran'), $this->akun('mahasiswa', 'm-saran')] as $u) {
            $this->actingAs($u);
            foreach ($rute as $url) {
                $this->get($url)->assertForbidden();
            }
            $this->post(route('pimpinan.saran.store'), $this->data())->assertForbidden();
        }

        auth()->logout();
        foreach ($rute as $url) {
            $this->get($url)->assertRedirect('/login');
        }
    }

    public function test_menu_saran_tersedia_untuk_pimpinan_dan_admin(): void
    {
        $this->actingAs($this->wr)->get(route('pimpinan.dashboard'))->assertOk()->assertSee(route('pimpinan.saran.index'), false);
        $this->actingAs($this->admin)->get(route('admin.dashboard'))->assertOk()->assertSee('Saran Pimpinan')->assertSee(route('admin.saran.index'), false);
    }
}
