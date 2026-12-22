<?php

namespace Tests\Feature\Tahap8;

use App\Models\Jadwal;
use App\Services\PublikasiService;

class NotifikasiTest extends TahapDelapanTestCase
{
    public function test_menerbitkan_jadwal_massal_memberi_satu_ringkasan_per_penerima(): void
    {
        [$dosen, $uDosen] = $this->dosenAkun();
        [, $uA] = $this->mahasiswaAkun($this->kA);
        [, $uB] = $this->mahasiswaAkun($this->kB);
        [, $uC] = $this->mahasiswaAkun($this->kC);
        $this->sisip('Pemrograman Uji', $dosen, $this->kA, 1, '07:30:00', '10:00:00', 'approved');
        $this->sisip('Basis Data Uji', $dosen, [$this->kA, $this->kB], 2, '07:30:00', '10:00:00', 'approved');

        app(PublikasiService::class)->proses('terbitkan', $this->ta->id);

        $this->assertSame(1, $this->jumlahNotifikasi($uDosen));            // dua jadwal, satu notifikasi
        $this->assertSame(1, $this->jumlahNotifikasi($uA));
        $this->assertSame(1, $this->jumlahNotifikasi($uB));
        $this->assertSame(0, $this->jumlahNotifikasi($uC));                // kelas tanpa jadwal tidak diganggu

        $d = $uDosen->notifications()->first()->data;
        $this->assertSame('jadwal', $d['tujuan']);
        $this->assertSame('Jadwal kuliah diterbitkan', $d['judul']);
        $this->assertStringContainsString('2 jadwal', $d['pesan']);
        $this->assertStringContainsString('Pemrograman Uji (Senin 07:30)', $d['pesan']);

        $this->assertStringContainsString('2 jadwal', $uA->notifications()->first()->data['pesan']);
        $this->assertStringContainsString('1 jadwal', $uB->notifications()->first()->data['pesan']);
    }

    public function test_mencabut_publikasi_memberi_tahu(): void
    {
        [$dosen, $uDosen] = $this->dosenAkun();
        $this->sisip('Pemrograman Uji', $dosen, $this->kA, 1, '07:30:00', '10:00:00', 'published');

        app(PublikasiService::class)->proses('cabut', $this->ta->id);

        $this->assertSame('Publikasi jadwal dicabut', $uDosen->notifications()->sole()->data['judul']);
    }

    public function test_menyetujui_tidak_mengirim_notifikasi(): void
    {
        [$dosen, $uDosen] = $this->dosenAkun();
        $this->sisip('Pemrograman Uji', $dosen, $this->kA, 1, '07:30:00', '10:00:00', 'draft');

        $kaprodi = $this->akun('pimpinan', 'kaprodi-notif');
        $kaprodi->update(['jabatan' => 'Ketua Program Studi']);
        $layanan = app(\App\Services\PengajuanService::class);
        $layanan->setujui($layanan->ajukan($this->ta->id, 3, $this->admin), $kaprodi);

        $this->assertSame(0, $this->jumlahNotifikasi($uDosen));
    }

    public function test_jadwal_yang_gagal_terbit_tidak_dinotifikasikan(): void
    {
        [$dosen, $uDosen] = $this->dosenAkun();
        [, $uA] = $this->mahasiswaAkun($this->kA);
        [, $uB] = $this->mahasiswaAkun($this->kB);
        // dua jadwal dosen sama beririsan: keduanya approved, tetapi bentrok saat diterbitkan
        $this->sisip('Satu', $dosen, $this->kA, 1, '07:30:00', '10:00:00', 'approved');
        $this->sisip('Dua', $dosen, $this->kB, 1, '08:00:00', '10:30:00', 'approved', $this->lab);

        $hasil = app(PublikasiService::class)->proses('terbitkan', $this->ta->id);

        $this->assertSame(0, $hasil['berhasil']);
        $this->assertSame([0, 0, 0], [$this->jumlahNotifikasi($uDosen), $this->jumlahNotifikasi($uA), $this->jumlahNotifikasi($uB)]);
    }

    public function test_mata_kuliah_agama_hanya_diberitahukan_kepada_yang_sesuai(): void
    {
        [$dosen] = $this->dosenAkun();
        [, $uIslam] = $this->mahasiswaAkun($this->kA, 'islam');
        [, $uHindu] = $this->mahasiswaAkun($this->kA, 'hindu');
        [, $uTanpa] = $this->mahasiswaAkun($this->kA, null);
        $j = $this->sisip('Agama Hindu Uji', $dosen, $this->kA, 1, '07:30:00', '09:10:00', 'approved', null, 2);
        $j->mataKuliah->update(['agama_khusus' => 'hindu']);

        app(PublikasiService::class)->proses('terbitkan', $this->ta->id);

        $this->assertSame([0, 1, 0], [$this->jumlahNotifikasi($uIslam), $this->jumlahNotifikasi($uHindu), $this->jumlahNotifikasi($uTanpa)]);
    }

    public function test_mahasiswa_dengan_kelas_utama_dan_tambahan_hanya_menerima_satu(): void
    {
        [$dosen] = $this->dosenAkun();
        [, $u] = $this->mahasiswaAkun($this->kA, 'islam', [$this->kB]);
        $this->sisip('Gabungan Uji', $dosen, [$this->kA, $this->kB], 1, '07:30:00', '10:00:00', 'approved');

        app(PublikasiService::class)->proses('terbitkan', $this->ta->id);

        $this->assertSame(1, $this->jumlahNotifikasi($u));
        $this->assertStringContainsString('1 jadwal', $u->notifications()->first()->data['pesan']);
    }

    public function test_dosen_tanpa_akun_atau_nonaktif_tidak_menimbulkan_galat(): void
    {
        [$dosenNonaktif, $uNonaktif] = $this->dosenAkun('Dosen Nonaktif, S.Kom.');
        $uNonaktif->update(['is_aktif' => false]);
        $this->sisip('Tanpa Akun', $this->dosen, $this->kA, 1, '07:30:00', '10:00:00', 'approved');
        $this->sisip('Nonaktif', $dosenNonaktif, $this->kB, 2, '07:30:00', '10:00:00', 'approved');
        $this->sisip('Tanpa Dosen', null, $this->kC, 3, '07:30:00', '10:00:00', 'approved');

        $hasil = app(PublikasiService::class)->proses('terbitkan', $this->ta->id);

        $this->assertSame(3, $hasil['berhasil']);
        $this->assertSame(0, $this->jumlahNotifikasi($uNonaktif));
    }

    public function test_perubahan_status_satu_jadwal_lewat_halaman_juga_memberi_tahu(): void
    {
        [$dosen, $uDosen] = $this->dosenAkun();
        $j = $this->sisip('Pemrograman Uji', $dosen, $this->kA, 1, '07:30:00', '10:00:00', 'approved');

        $this->actingAs($this->admin)->patch(route('admin.jadwal.status', $j), ['status' => 'published'])->assertSessionHas('success');
        $this->assertSame('Jadwal kuliah diterbitkan', $uDosen->notifications()->sole()->data['judul']);

        $this->actingAs($this->admin)->patch(route('admin.jadwal.status', $j), ['status' => 'draft'])->assertSessionHas('success');
        $judul = $uDosen->notifications()->get()->map(fn ($n) => $n->data['judul'])->sort()->values()->all();
        $this->assertSame(['Jadwal kuliah diterbitkan', 'Publikasi jadwal dicabut'], $judul);
    }

    public function test_perpindahan_status_biasa_tidak_memberi_tahu(): void
    {
        [$dosen, $uDosen] = $this->dosenAkun();
        $j = $this->sisip('Pemrograman Uji', $dosen, $this->kA, 1, '07:30:00', '10:00:00', 'draft');

        $this->actingAs($this->admin)->patch(route('admin.jadwal.status', $j), ['status' => 'under_review'])->assertSessionHas('success');

        $this->assertSame(0, $this->jumlahNotifikasi($uDosen));
    }

    // ---------------- halaman dan lonceng ----------------

    private function beriNotifikasi($user, int $jumlah = 1): void
    {
        for ($i = 1; $i <= $jumlah; $i++) {
            $user->notify(new \App\Notifications\PengumumanBaru(\App\Models\Pengumuman::create(['judul' => "Judul Notif $i", 'isi' => 'Isi', 'jenis' => 'informasi', 'target' => 'semua'])));
        }
    }

    public function test_halaman_notifikasi_menampilkan_milik_sendiri(): void
    {
        [, $u1] = $this->mahasiswaAkun($this->kA);
        [, $u2] = $this->mahasiswaAkun($this->kA);
        $this->beriNotifikasi($u1);
        $u2->notify(new \App\Notifications\JadwalDiperbarui('terbit', 1, ['Rahasia Orang Lain (Senin 07:30)']));

        $this->actingAs($u1)->get(route('notifikasi.index'))->assertOk()->assertSee('Judul Notif 1')->assertDontSee('Rahasia Orang Lain');
    }

    public function test_membuka_notifikasi_menandai_dibaca_dan_mengarahkan_menurut_peran(): void
    {
        [, $uMhs] = $this->mahasiswaAkun($this->kA);
        [, $uDosen] = $this->dosenAkun();
        $this->beriNotifikasi($uMhs);
        $uDosen->notify(new \App\Notifications\JadwalDiperbarui('terbit', 1, ['X (Senin 07:30)']));

        $n = $uMhs->notifications()->first();
        $this->actingAs($uMhs)->post(route('notifikasi.buka', $n->id))->assertRedirect(route('mahasiswa.pengumuman.index'));
        $this->assertNotNull($n->fresh()->read_at);

        $n2 = $uDosen->notifications()->first();
        $this->actingAs($uDosen)->post(route('notifikasi.buka', $n2->id))->assertRedirect(route('dosen.jadwal.index'));
        $this->assertNotNull($n2->fresh()->read_at);
    }

    public function test_tidak_dapat_membuka_notifikasi_orang_lain(): void
    {
        [, $u1] = $this->mahasiswaAkun($this->kA);
        [, $u2] = $this->mahasiswaAkun($this->kA);
        $this->beriNotifikasi($u1);
        $n = $u1->notifications()->first();

        $this->actingAs($u2)->post(route('notifikasi.buka', $n->id))->assertNotFound();
        $this->assertNull($n->fresh()->read_at);
        $this->actingAs($u2)->post(route('notifikasi.buka', 'bukan-uuid'))->assertNotFound();
    }

    public function test_tandai_semua_dibaca_dan_filter_belum_dibaca(): void
    {
        [, $u] = $this->mahasiswaAkun($this->kA);
        $this->beriNotifikasi($u, 3);
        $u->notifications()->first()->markAsRead();

        $this->actingAs($u)->get(route('notifikasi.index', ['tampil' => 'belum']))->assertViewHas('daftar', fn ($d) => $d->total() === 2);

        $this->actingAs($u)->post(route('notifikasi.baca-semua'))->assertSessionHas('success');
        $this->assertSame(0, $u->unreadNotifications()->count());
        $this->assertSame(3, $u->notifications()->count());
    }

    public function test_lonceng_menampilkan_jumlah_belum_dibaca(): void
    {
        [, $u] = $this->mahasiswaAkun($this->kA);
        $this->beriNotifikasi($u, 2);

        $r = $this->actingAs($u)->get(route('mahasiswa.dashboard'))->assertOk();
        $r->assertSee('Judul Notif 1')->assertSee('Lihat semua notifikasi');
        $r->assertSeeHtml('>2</span>');
    }

    public function test_notifikasi_perlu_login(): void
    {
        $this->get(route('notifikasi.index'))->assertRedirect('/login');
        $this->post(route('notifikasi.baca-semua'))->assertRedirect('/login');
    }

    public function test_admin_juga_dapat_membuka_halaman_notifikasi(): void
    {
        $this->actingAs($this->admin)->get(route('notifikasi.index'))->assertOk()->assertSee('Tidak ada notifikasi');
    }
}
