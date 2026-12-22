<?php

namespace Tests\Feature\Tahap10D;

use App\Models\Jadwal;
use App\Models\PengajuanJadwal;
use App\Models\User;
use App\Services\PengajuanService;
use Illuminate\Support\Facades\Route;
use Tests\Feature\Tahap7\TahapTujuhTestCase;

/** Tahap 10D-2: halaman Ketua Program Studi untuk meninjau, menyetujui, dan menolak pengajuan jadwal. */
class PengajuanKaprodiTest extends TahapTujuhTestCase
{
    private User $kaprodi;
    private PengajuanJadwal $p;

    protected function setUp(): void
    {
        parent::setUp();
        $this->kaprodi = $this->pimpinan('kaprodi-2', 'Ketua Program Studi');
        $this->sisip('Struktur Data Ajuan', $this->dosen, $this->kA, 1, '07:30:00', '10:00:00', 'draft');
        $this->sisip('Basis Data Ajuan', $this->dosen, $this->kB, 2, '07:30:00', '10:00:00', 'draft');
        $this->p = app(PengajuanService::class)->ajukan($this->ta->id, 3, $this->admin, 'Mohon ditinjau Pak');
    }

    private function pimpinan(string $username, string $jabatan): User
    {
        $u = $this->akun('pimpinan', $username);
        $u->update(['jabatan' => $jabatan]);

        return $u;
    }

    private function statusJadwal(): array
    {
        return Jadwal::orderBy('id')->pluck('status')->all();
    }

    // ---------- Akses ----------

    public function test_hanya_ketua_prodi_yang_dapat_membuka_halaman_persetujuan(): void
    {
        $this->actingAs($this->kaprodi)->get(route('pimpinan.pengajuan.index'))->assertOk();
        $this->actingAs($this->kaprodi)->get(route('pimpinan.pengajuan.show', $this->p))->assertOk();

        foreach ([$this->admin, $this->pimpinan('wr-2', 'Wakil Rektor Bidang Akademik'), $this->pimpinan('dekan-2', 'Dekan'), $this->pimpinan('dirsi-2', 'Direktur Sistem Informasi'), $this->akun('dosen', 'dosen-2')] as $u) {
            $this->actingAs($u)->get(route('pimpinan.pengajuan.index'))->assertForbidden();
            $this->actingAs($u)->get(route('pimpinan.pengajuan.show', $this->p))->assertForbidden();
            $this->actingAs($u)->post(route('pimpinan.pengajuan.setujui', $this->p))->assertForbidden();
            $this->actingAs($u)->post(route('pimpinan.pengajuan.tolak', $this->p), ['catatan' => 'Alasan cukup panjang'])->assertForbidden();
        }
        $this->assertSame('menunggu', $this->p->fresh()->status);
        $this->assertSame(['under_review', 'under_review'], $this->statusJadwal());
    }

    public function test_ketua_prodi_nonaktif_ditolak(): void
    {
        $this->kaprodi->update(['is_aktif' => false]);
        $this->actingAs($this->kaprodi->fresh())->get(route('pimpinan.pengajuan.index'))->assertForbidden();
    }

    // ---------- Tampilan ----------

    public function test_daftar_menampilkan_pengajuan_menunggu_dan_riwayat(): void
    {
        $this->actingAs($this->kaprodi);

        $this->get(route('pimpinan.pengajuan.index'))->assertOk()
            ->assertSee('Menunggu keputusan (1)')->assertSee('Semester 3')->assertSee('Mohon ditinjau Pak')->assertSee('Belum ada riwayat pengajuan');

        $this->post(route('pimpinan.pengajuan.setujui', $this->p), ['catatan' => 'Silakan terbitkan']);
        $this->get(route('pimpinan.pengajuan.index'))->assertOk()
            ->assertSee('Tidak ada pengajuan yang menunggu')->assertSee('Disetujui')->assertSee('Silakan terbitkan');
    }

    public function test_halaman_tinjau_memuat_jadwal_yang_diajukan(): void
    {
        $this->actingAs($this->kaprodi)->get(route('pimpinan.pengajuan.show', $this->p))->assertOk()
            ->assertSee('Struktur Data Ajuan')->assertSee('Basis Data Ajuan')->assertSee('07:30-10:00')->assertSee('Mohon ditinjau Pak')
            ->assertSee('Setujui pengajuan')->assertSee('Tolak pengajuan');
    }

    public function test_pengajuan_yang_sudah_diputuskan_tidak_menampilkan_tombol_keputusan(): void
    {
        $this->actingAs($this->kaprodi);
        $this->post(route('pimpinan.pengajuan.tolak', $this->p), ['catatan' => 'Ada kelas yang bentrok jam']);

        $this->get(route('pimpinan.pengajuan.show', $this->p))->assertOk()
            ->assertSee('Ditolak')->assertSee('Ada kelas yang bentrok jam')->assertDontSee('Setujui pengajuan')->assertDontSee('Tolak pengajuan');
    }

    // ---------- Keputusan ----------

    public function test_menyetujui_mengubah_jadwal_menjadi_approved(): void
    {
        $this->actingAs($this->kaprodi)->post(route('pimpinan.pengajuan.setujui', $this->p), ['catatan' => 'OK'])
            ->assertRedirect(route('pimpinan.pengajuan.index'))->assertSessionHas('success');

        $p = $this->p->fresh();
        $this->assertSame('disetujui', $p->status);
        $this->assertSame($this->kaprodi->id, $p->diputuskan_oleh);
        $this->assertSame(['approved', 'approved'], $this->statusJadwal());
    }

    public function test_menolak_wajib_alasan_yang_cukup(): void
    {
        $this->actingAs($this->kaprodi);

        $this->post(route('pimpinan.pengajuan.tolak', $this->p), [])->assertSessionHasErrors('catatan');
        $this->post(route('pimpinan.pengajuan.tolak', $this->p), ['catatan' => 'abc'])->assertSessionHasErrors('catatan');
        $this->assertSame('menunggu', $this->p->fresh()->status);

        $this->post(route('pimpinan.pengajuan.tolak', $this->p), ['catatan' => 'Jam Senin terlalu padat'])
            ->assertRedirect(route('pimpinan.pengajuan.index'))->assertSessionHas('success');
        $this->assertSame('ditolak', $this->p->fresh()->status);
        $this->assertSame(['draft', 'draft'], $this->statusJadwal());
    }

    public function test_keputusan_ganda_dan_pengajuan_dibatalkan_ditolak_dengan_pesan(): void
    {
        $this->actingAs($this->kaprodi);
        $this->post(route('pimpinan.pengajuan.setujui', $this->p));

        $this->post(route('pimpinan.pengajuan.setujui', $this->p))->assertSessionHas('error');
        $this->post(route('pimpinan.pengajuan.tolak', $this->p), ['catatan' => 'Terlambat sekali'])->assertSessionHas('error');
        $this->assertSame('disetujui', $this->p->fresh()->status);
    }

    public function test_pengajuan_yang_dibatalkan_admin_tidak_dapat_disetujui(): void
    {
        app(PengajuanService::class)->batalkan($this->p, $this->admin);

        $this->actingAs($this->kaprodi)->post(route('pimpinan.pengajuan.setujui', $this->p))->assertSessionHas('error');
        $this->assertSame(['draft', 'draft'], $this->statusJadwal());
    }

    public function test_alur_penuh_ajukan_setujui_terbitkan_terlihat_dosen(): void
    {
        $this->actingAs($this->kaprodi)->post(route('pimpinan.pengajuan.setujui', $this->p));

        $this->actingAs($this->admin)->post(route('admin.publikasi.proses'), ['aksi' => 'terbitkan'])->assertSessionHas('success');
        $this->assertSame(['published', 'published'], $this->statusJadwal());
    }

    // ---------- Menu dan dashboard ----------

    public function test_menu_persetujuan_hanya_untuk_ketua_prodi(): void
    {
        $this->actingAs($this->kaprodi)->get(route('pimpinan.dashboard'))->assertOk()
            ->assertSee('Persetujuan Jadwal')->assertSee(route('pimpinan.pengajuan.index'), false);

        $this->actingAs($this->pimpinan('wr-3', 'Wakil Rektor Bidang Akademik'))->get(route('pimpinan.dashboard'))->assertOk()
            ->assertDontSee('Persetujuan Jadwal')->assertDontSee(route('pimpinan.pengajuan.index'), false);
    }

    public function test_dashboard_menghitung_pengajuan_menunggu_untuk_ketua_prodi(): void
    {
        $r = $this->actingAs($this->kaprodi)->get(route('pimpinan.dashboard'))->assertOk();
        $this->assertSame(1, $r->viewData('menungguPersetujuan'));
        $r->assertSee('menunggu persetujuan Anda');

        $r2 = $this->actingAs($this->pimpinan('dekan-3', 'Dekan'))->get(route('pimpinan.dashboard'))->assertOk();
        $this->assertNull($r2->viewData('menungguPersetujuan'));
        $r2->assertDontSee('menunggu persetujuan Anda');
    }

    public function test_hanya_dua_rute_persetujuan_yang_menulis_data(): void
    {
        foreach (['pimpinan.pengajuan.index', 'pimpinan.pengajuan.show'] as $nama) {
            $this->assertSame(['GET', 'HEAD'], Route::getRoutes()->getByName($nama)->methods());
        }
        foreach (['pimpinan.pengajuan.setujui', 'pimpinan.pengajuan.tolak'] as $nama) {
            $this->assertSame(['POST'], Route::getRoutes()->getByName($nama)->methods());
        }
    }
}
