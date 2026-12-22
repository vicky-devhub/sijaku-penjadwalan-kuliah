<?php

namespace Tests\Feature\Tahap10D;

use App\Exceptions\JadwalTidakValidException;
use App\Models\PengajuanJadwal;
use App\Models\User;
use App\Notifications\PengajuanNotifikasi;
use App\Services\PengajuanService;
use Tests\Feature\Tahap7\TahapTujuhTestCase;

/** Tahap 10D-3: notifikasi pengajuan jadwal dan riwayat (salinan rincian jadwal). */
class PengajuanNotifikasiTest extends TahapTujuhTestCase
{
    private User $kaprodi;
    private User $wr;

    protected function setUp(): void
    {
        parent::setUp();
        $this->kaprodi = $this->pimpinan('kaprodi-3', 'Ketua Program Studi');
        $this->wr = $this->pimpinan('wr-n', 'Wakil Rektor Bidang Akademik');
        $this->sisip('Pemrograman Web Ajuan', $this->dosen, $this->kA, 2, '10:00:00', '12:30:00', 'draft');
        $this->sisip('Algoritma Ajuan', $this->dosen, $this->kB, 1, '07:30:00', '10:00:00', 'draft');
    }

    private function pimpinan(string $username, string $jabatan): User
    {
        $u = $this->akun('pimpinan', $username);
        $u->update(['jabatan' => $jabatan]);

        return $u;
    }

    private function layanan(): PengajuanService
    {
        return app(PengajuanService::class);
    }

    private function notif(User $u): array
    {
        return $u->fresh()->notifications()->where('type', PengajuanNotifikasi::class)->oldest()->get()->pluck('data.peristiwa')->all();
    }

    // ---------- Notifikasi ----------

    public function test_pengajuan_memberi_tahu_ketua_prodi_saja(): void
    {
        $nonaktif = $this->pimpinan('kaprodi-mati', 'Ketua Program Studi');
        $nonaktif->update(['is_aktif' => false]);

        $this->layanan()->ajukan($this->ta->id, 3, $this->admin, 'Mohon dicek');

        $this->assertSame(['diajukan'], $this->notif($this->kaprodi));
        $this->assertSame([], $this->notif($this->wr));
        $this->assertSame([], $this->notif($this->admin));
        $this->assertSame([], $this->notif($nonaktif));

        $data = $this->kaprodi->notifications()->sole()->data;
        $this->assertSame('pengajuan', $data['tujuan']);
        $this->assertStringContainsString('semester 3', $data['judul']);
        $this->assertStringContainsString('Mohon dicek', $data['pesan']);
    }

    public function test_persetujuan_memberi_tahu_admin(): void
    {
        $p = $this->layanan()->ajukan($this->ta->id, 3, $this->admin);
        $this->layanan()->setujui($p, $this->kaprodi, 'Sesuai');

        $this->assertSame(['disetujui'], $this->notif($this->admin));
        $this->assertSame(['diajukan'], $this->notif($this->kaprodi));   // tidak menerima notifikasi keputusannya sendiri
        $this->assertSame([], $this->notif($this->wr));
        $this->assertStringContainsString('siap dipublikasikan', $this->admin->notifications()->sole()->data['pesan']);
    }

    public function test_penolakan_membawa_alasan_ke_admin(): void
    {
        $p = $this->layanan()->ajukan($this->ta->id, 3, $this->admin);
        $this->layanan()->tolak($p, $this->kaprodi, 'Jam Selasa bentrok dengan rapat');

        $this->assertSame(['ditolak'], $this->notif($this->admin));
        $this->assertStringContainsString('Jam Selasa bentrok dengan rapat', $this->admin->notifications()->sole()->data['pesan']);
    }

    public function test_pembatalan_memberi_tahu_ketua_prodi(): void
    {
        $p = $this->layanan()->ajukan($this->ta->id, 3, $this->admin);
        $this->layanan()->batalkan($p, $this->admin);

        $this->assertSame(['diajukan', 'dibatalkan'], $this->notif($this->kaprodi));
        $this->assertSame([], $this->notif($this->admin));
    }

    public function test_tanpa_notifikasi_bila_aksi_gagal(): void
    {
        $p = $this->layanan()->ajukan($this->ta->id, 3, $this->admin);

        try {
            $this->layanan()->tolak($p, $this->kaprodi, '');
        } catch (JadwalTidakValidException) {
        }
        try {
            $this->layanan()->setujui($p, $this->wr);
        } catch (\Illuminate\Auth\Access\AuthorizationException) {
        }

        $this->assertSame([], $this->notif($this->admin));
        $this->assertSame(['diajukan'], $this->notif($this->kaprodi));
    }

    public function test_notifikasi_tampil_di_daftar_dan_membuka_halaman_yang_tepat(): void
    {
        $p = $this->layanan()->ajukan($this->ta->id, 3, $this->admin);
        $this->layanan()->setujui($p, $this->kaprodi);

        $this->actingAs($this->kaprodi)->get(route('notifikasi.index'))->assertOk()->assertSee('menunggu persetujuan Anda');
        $n = $this->kaprodi->notifications()->sole();
        $this->actingAs($this->kaprodi)->post(route('notifikasi.buka', $n->id))->assertRedirect(route('pimpinan.pengajuan.show', $p));

        $m = $this->admin->notifications()->sole();
        $this->actingAs($this->admin)->post(route('notifikasi.buka', $m->id))->assertRedirect(route('admin.publikasi.pengajuan', $p));
    }

    public function test_notifikasi_ke_pengajuan_yang_hilang_diarahkan_ke_daftar(): void
    {
        $p = $this->layanan()->ajukan($this->ta->id, 3, $this->admin);
        $n = $this->kaprodi->notifications()->sole();
        PengajuanJadwal::whereKey($p->id)->delete();

        $this->actingAs($this->kaprodi)->post(route('notifikasi.buka', $n->id))->assertRedirect(route('pimpinan.pengajuan.index'));
    }

    // ---------- Riwayat ----------

    public function test_rincian_disalin_saat_diajukan_menurut_hari_dan_jam(): void
    {
        $p = $this->layanan()->ajukan($this->ta->id, 3, $this->admin);

        $r = $p->fresh()->rincian;
        $this->assertCount(2, $r);
        $this->assertSame(['Algoritma Ajuan', 'Pemrograman Web Ajuan'], array_column($r, 'mk'));   // Senin sebelum Selasa
        $this->assertSame('Senin', $r[0]['hari']);
        $this->assertSame('07:30-10:00', $r[0]['jam']);
        $this->assertSame('3B', $r[0]['kelas']);
        $this->assertSame('R1', $r[0]['ruangan']);
    }

    public function test_rincian_tetap_dapat_dilihat_setelah_diputuskan(): void
    {
        $p = $this->layanan()->ajukan($this->ta->id, 3, $this->admin);
        $this->layanan()->tolak($p, $this->kaprodi, 'Perlu perbaikan jam');

        $this->actingAs($this->kaprodi)->get(route('pimpinan.pengajuan.show', $p))->assertOk()
            ->assertSee('Algoritma Ajuan')->assertSee('Pemrograman Web Ajuan')->assertSee('Perlu perbaikan jam')
            ->assertDontSee('Setujui pengajuan')->assertDontSee('Tolak pengajuan');
    }

    public function test_pengajuan_lama_tanpa_rincian_menampilkan_keterangan(): void
    {
        $p = $this->layanan()->ajukan($this->ta->id, 3, $this->admin);
        $this->layanan()->setujui($p, $this->kaprodi);
        PengajuanJadwal::whereKey($p->id)->update(['rincian' => null]);

        $this->actingAs($this->kaprodi)->get(route('pimpinan.pengajuan.show', $p))->assertOk()->assertSee('Rincian jadwal tidak tersimpan');
    }

    // ---------- Halaman admin ----------

    public function test_admin_melihat_rincian_tanpa_tombol_keputusan(): void
    {
        $p = $this->layanan()->ajukan($this->ta->id, 3, $this->admin);

        $this->actingAs($this->admin)->get(route('admin.publikasi.pengajuan', $p))->assertOk()
            ->assertSee('Algoritma Ajuan')->assertDontSee('Setujui pengajuan')->assertDontSee('Tolak pengajuan');
        $this->get(route('admin.publikasi.index'))->assertOk()->assertSee(route('admin.publikasi.pengajuan', $p), false);
    }

    public function test_halaman_rincian_admin_tertutup_bagi_peran_lain(): void
    {
        $p = $this->layanan()->ajukan($this->ta->id, 3, $this->admin);

        $this->actingAs($this->kaprodi)->get(route('admin.publikasi.pengajuan', $p))->assertForbidden();
        $this->actingAs($this->akun('dosen', 'dosen-n'))->get(route('admin.publikasi.pengajuan', $p))->assertForbidden();
    }
}
