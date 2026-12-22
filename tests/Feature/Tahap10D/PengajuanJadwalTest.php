<?php

namespace Tests\Feature\Tahap10D;

use App\Exceptions\JadwalTidakValidException;
use App\Models\Jadwal;
use App\Models\PengajuanJadwal;
use App\Models\User;
use App\Services\JadwalManualService;
use App\Services\PengajuanService;
use App\Services\PublikasiService;
use Illuminate\Auth\Access\AuthorizationException;
use Tests\Feature\Tahap7\TahapTujuhTestCase;

/** Tahap 10D-1: persetujuan publikasi jadwal per semester oleh Ketua Program Studi. */
class PengajuanJadwalTest extends TahapTujuhTestCase
{
    private User $kaprodi;

    protected function setUp(): void
    {
        parent::setUp();
        $this->kaprodi = $this->pimpinan('kaprodi-10d', 'Ketua Program Studi');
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

    private function daftarStatus(): array
    {
        return Jadwal::orderBy('id')->pluck('status')->all();
    }

    private function dua(): void
    {
        $this->sisip('Satu', $this->dosen, $this->kA, 1, '07:30:00', '10:00:00', 'draft');
        $this->sisip('Dua', $this->dosen, $this->kB, 2, '07:30:00', '10:00:00', 'under_review');
    }

    // ---------- Mengajukan ----------

    public function test_ajukan_membuat_pengajuan_dan_menahan_jadwal(): void
    {
        $this->dua();

        $p = $this->layanan()->ajukan($this->ta->id, 3, $this->admin, 'Mohon ditinjau');

        $this->assertSame('menunggu', $p->status);
        $this->assertSame(2, $p->jumlah_jadwal);
        $this->assertSame('Mohon ditinjau', $p->catatan_pengaju);
        $this->assertSame($this->admin->name, $p->nama_pengaju);
        $this->assertSame(['under_review', 'under_review'], $this->daftarStatus());
        $this->assertSame([$p->id, $p->id], Jadwal::orderBy('id')->pluck('pengajuan_id')->all());
    }

    public function test_ajukan_tanpa_jadwal_ditolak(): void
    {
        $this->expectException(JadwalTidakValidException::class);
        $this->layanan()->ajukan($this->ta->id, 3, $this->admin);
    }

    public function test_satu_semester_hanya_satu_pengajuan_menunggu(): void
    {
        $this->dua();
        $this->layanan()->ajukan($this->ta->id, 3, $this->admin);
        $this->sisip('Tiga', $this->dosen, $this->kC, 3, '07:30:00', '10:00:00', 'draft');

        $this->expectException(JadwalTidakValidException::class);
        $this->expectExceptionMessage('sudah memiliki pengajuan');
        $this->layanan()->ajukan($this->ta->id, 3, $this->admin);
    }

    public function test_semester_bentrok_tidak_dapat_diajukan(): void
    {
        $this->sisip('A', $this->dosen, $this->kA, 1, '07:30:00', '10:00:00', 'draft');
        $this->sisip('B', $this->dosen, $this->kB, 1, '08:00:00', '10:30:00', 'draft', $this->lab);

        try {
            $this->layanan()->ajukan($this->ta->id, 3, $this->admin);
            $this->fail('Seharusnya ditolak.');
        } catch (JadwalTidakValidException) {
            $this->assertSame(0, PengajuanJadwal::count());
            $this->assertSame(['draft', 'draft'], $this->daftarStatus());
        }
    }

    public function test_jadwal_approved_atau_published_lama_tidak_ikut_diajukan(): void
    {
        $this->sisip('Lama Approved', $this->dosen, $this->kA, 1, '07:30:00', '10:00:00', 'approved');
        $this->sisip('Lama Terbit', $this->dosen, $this->kB, 2, '07:30:00', '10:00:00', 'published');
        $this->sisip('Baru', $this->dosen, $this->kC, 3, '07:30:00', '10:00:00', 'draft');

        $p = $this->layanan()->ajukan($this->ta->id, 3, $this->admin);

        $this->assertSame(1, $p->jumlah_jadwal);
        $this->assertSame(['approved', 'published', 'under_review'], $this->daftarStatus());
        $this->assertSame([null, null, $p->id], Jadwal::orderBy('id')->pluck('pengajuan_id')->all());
    }

    // ---------- Kunci selama pengajuan ----------

    public function test_jadwal_yang_diajukan_tidak_dapat_diubah_dihapus_atau_dipindah_status(): void
    {
        $this->dua();
        $this->layanan()->ajukan($this->ta->id, 3, $this->admin);
        $manual = app(JadwalManualService::class);
        $j = Jadwal::orderBy('id')->first();

        foreach (['hapus' => fn () => $manual->hapus($j), 'status' => fn () => $manual->ubahStatus($j->fresh(), 'draft')] as $aksi) {
            try {
                $aksi();
                $this->fail('Seharusnya ditolak saat diajukan.');
            } catch (JadwalTidakValidException $e) {
                $this->assertStringContainsString('diajukan', $e->getMessage());
            }
        }
        $this->assertSame(2, Jadwal::count());
        $this->assertSame('under_review', $j->fresh()->status);
    }

    public function test_admin_tidak_dapat_menyetujui_sendiri(): void
    {
        $j = $this->sisip('Satu', $this->dosen, $this->kA, 1, '07:30:00', '10:00:00', 'under_review');

        $this->actingAs($this->admin)->patch(route('admin.jadwal.status', $j), ['status' => 'approved'])->assertSessionHas('error');
        $this->assertSame('under_review', $j->fresh()->status);

        try {
            app(JadwalManualService::class)->ubahStatus($j->fresh(), 'approved');
            $this->fail('Seharusnya ditolak.');
        } catch (JadwalTidakValidException $e) {
            $this->assertStringContainsString('Ketua Program Studi', $e->getMessage());
        }
    }

    // ---------- Keputusan ----------

    public function test_ketua_prodi_menyetujui_dan_jadwal_siap_dipublikasikan(): void
    {
        $this->dua();
        $p = $this->layanan()->ajukan($this->ta->id, 3, $this->admin);

        $p = $this->layanan()->setujui($p, $this->kaprodi, 'Sudah sesuai');

        $this->assertSame('disetujui', $p->status);
        $this->assertSame($this->kaprodi->id, $p->diputuskan_oleh);
        $this->assertSame('Ketua Program Studi', $p->jabatan_pemutus);
        $this->assertSame('Sudah sesuai', $p->catatan_putusan);
        $this->assertNotNull($p->diputuskan_pada);
        $this->assertSame(['approved', 'approved'], $this->daftarStatus());
        $this->assertSame([null, null], Jadwal::orderBy('id')->pluck('pengajuan_id')->all());

        $hasil = app(PublikasiService::class)->proses('terbitkan', $this->ta->id);
        $this->assertSame(2, $hasil['berhasil']);
        $this->assertSame(['published', 'published'], $this->daftarStatus());
    }

    public function test_hanya_ketua_prodi_yang_boleh_memutuskan(): void
    {
        $this->dua();
        $p = $this->layanan()->ajukan($this->ta->id, 3, $this->admin);

        $tidakBerhak = [
            $this->admin,
            $this->pimpinan('wr-10d', 'Wakil Rektor Bidang Akademik'),
            $this->pimpinan('dekan-10d', 'Dekan'),
            $this->pimpinan('dirakad-10d', 'Direktur Akademik'),
            $this->akun('dosen', 'dosen-10d'),
        ];
        foreach ($tidakBerhak as $u) {
            try {
                $this->layanan()->setujui($p, $u);
                $this->fail('Seharusnya ditolak: ' . $u->username);
            } catch (AuthorizationException) {
                $this->assertSame('menunggu', $p->fresh()->status);
            }
        }
        $this->assertSame(['under_review', 'under_review'], $this->daftarStatus());
    }

    public function test_kaprodi_nonaktif_tidak_berhak(): void
    {
        $this->dua();
        $p = $this->layanan()->ajukan($this->ta->id, 3, $this->admin);
        $this->kaprodi->update(['is_aktif' => false]);

        $this->expectException(AuthorizationException::class);
        $this->layanan()->setujui($p, $this->kaprodi->fresh());
    }

    public function test_jabatan_penyetuju_tidak_peka_huruf_besar_kecil(): void
    {
        $u = $this->pimpinan('kaprodi-huruf', '  ketua program studi ');
        $this->assertTrue($u->bolehMenyetujuiJadwal());
        $this->assertFalse($this->pimpinan('dir-si', 'Direktur Sistem Informasi')->bolehMenyetujuiJadwal());
    }

    public function test_menolak_wajib_alasan_dan_mengembalikan_jadwal_ke_draft(): void
    {
        $this->dua();
        $p = $this->layanan()->ajukan($this->ta->id, 3, $this->admin);

        try {
            $this->layanan()->tolak($p, $this->kaprodi, '   ');
            $this->fail('Alasan wajib.');
        } catch (JadwalTidakValidException) {
            $this->assertSame('menunggu', $p->fresh()->status);
        }

        $p = $this->layanan()->tolak($p, $this->kaprodi, 'Jam Senin terlalu padat');

        $this->assertSame('ditolak', $p->status);
        $this->assertSame('Jam Senin terlalu padat', $p->catatan_putusan);
        $this->assertSame(['draft', 'draft'], $this->daftarStatus());
        $this->assertSame([null, null], Jadwal::orderBy('id')->pluck('pengajuan_id')->all());

        // setelah ditolak, admin dapat memperbaiki lalu mengajukan ulang
        $this->assertSame('menunggu', $this->layanan()->ajukan($this->ta->id, 3, $this->admin)->status);
    }

    public function test_pengajuan_yang_sudah_diputuskan_tidak_dapat_diputuskan_lagi(): void
    {
        $this->dua();
        $p = $this->layanan()->ajukan($this->ta->id, 3, $this->admin);
        $this->layanan()->setujui($p, $this->kaprodi);

        $this->expectException(JadwalTidakValidException::class);
        $this->layanan()->tolak($p, $this->kaprodi, 'Terlambat');
    }

    public function test_persetujuan_dibatalkan_seluruhnya_bila_ada_jadwal_bentrok_baru(): void
    {
        $this->dua();
        $p = $this->layanan()->ajukan($this->ta->id, 3, $this->admin);
        // jadwal lain (published, ruang dan dosen sama) disisipkan setelah pengajuan sehingga bentrok dengan "Satu"
        $this->sisip('Menyusul', $this->dosen, $this->kC, 1, '08:00:00', '09:00:00', 'published');

        try {
            $this->layanan()->setujui($p, $this->kaprodi);
            $this->fail('Seharusnya gagal.');
        } catch (JadwalTidakValidException $e) {
            $this->assertStringContainsString('Persetujuan dibatalkan', $e->getMessage());
        }
        $this->assertSame('menunggu', $p->fresh()->status);
        $this->assertSame(['under_review', 'under_review', 'published'], $this->daftarStatus());
    }

    // ---------- Membatalkan ----------

    public function test_admin_membatalkan_pengajuan(): void
    {
        $this->dua();
        $p = $this->layanan()->ajukan($this->ta->id, 3, $this->admin);

        $p = $this->layanan()->batalkan($p, $this->admin);

        $this->assertSame('dibatalkan', $p->status);
        $this->assertSame(['draft', 'draft'], $this->daftarStatus());
        $this->assertSame([null, null], Jadwal::orderBy('id')->pluck('pengajuan_id')->all());
    }

    // ---------- Halaman admin ----------

    public function test_admin_mengajukan_lewat_halaman_publikasi(): void
    {
        $this->dua();
        $this->actingAs($this->admin);

        $this->post(route('admin.publikasi.ajukan'), ['semester' => 3, 'catatan' => 'Tolong ditinjau'])
            ->assertRedirect(route('admin.publikasi.index'))->assertSessionHas('success');

        $this->assertSame(1, PengajuanJadwal::where('status', 'menunggu')->count());
        $this->get(route('admin.publikasi.index'))->assertOk()->assertSee('Menunggu persetujuan')->assertSee('Ajukan persetujuan');
        $this->post(route('admin.publikasi.ajukan'), ['semester' => 3])->assertSessionHas('error');   // sudah ada yang menunggu
    }

    public function test_pengajuan_butuh_semester_dan_hanya_untuk_admin(): void
    {
        $this->actingAs($this->admin)->post(route('admin.publikasi.ajukan'), [])->assertSessionHasErrors('semester');
        $this->actingAs($this->kaprodi)->post(route('admin.publikasi.ajukan'), ['semester' => 3])->assertForbidden();
        $this->actingAs($this->akun('dosen', 'dosen-10d2'))->post(route('admin.publikasi.ajukan'), ['semester' => 3])->assertForbidden();
    }

    public function test_admin_membatalkan_lewat_halaman_dan_aksi_setujui_lama_hilang(): void
    {
        $this->dua();
        $p = $this->layanan()->ajukan($this->ta->id, 3, $this->admin);
        $this->actingAs($this->admin);

        $this->patch(route('admin.publikasi.batal', $p))->assertSessionHas('success');
        $this->assertSame('dibatalkan', $p->fresh()->status);
        $this->patch(route('admin.publikasi.batal', $p))->assertSessionHas('error');   // sudah dibatalkan

        $this->post(route('admin.publikasi.proses'), ['aksi' => 'setujui'])->assertSessionHasErrors('aksi');
        $this->assertArrayNotHasKey('setujui', PublikasiService::AKSI);
    }

    public function test_daftar_jadwal_admin_menandai_diajukan_dan_menyembunyikan_tombol_approved(): void
    {
        $this->sisip('Review Bebas', $this->dosen, $this->kA, 1, '07:30:00', '10:00:00', 'under_review');
        $this->actingAs($this->admin);

        $this->get(route('admin.jadwal.index'))->assertOk()->assertDontSee('&rarr; Approved', false)->assertDontSee('Diajukan');

        $this->layanan()->ajukan($this->ta->id, 3, $this->admin);
        $this->get(route('admin.jadwal.index'))->assertOk()->assertSee('Diajukan');
    }
}
