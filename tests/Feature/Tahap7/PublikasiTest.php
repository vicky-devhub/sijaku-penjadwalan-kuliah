<?php

namespace Tests\Feature\Tahap7;

use App\Models\Dosen;
use App\Models\Jadwal;
use App\Models\Semester;
use App\Services\PublikasiService;

class PublikasiTest extends TahapTujuhTestCase
{
    private function daftarStatus(): array
    {
        return Jadwal::orderBy('id')->pluck('status')->all();
    }

    /** Sejak 10D, persetujuan lewat pengajuan ke Ketua Program Studi; helper ini mengajukan lalu menyetujui satu semester. */
    private function setujuiSemester(int $semester = 3): void
    {
        $kaprodi = $this->akun('pimpinan', 'kaprodi-' . uniqid());
        $kaprodi->update(['jabatan' => 'Ketua Program Studi']);
        $layanan = app(\App\Services\PengajuanService::class);
        $layanan->setujui($layanan->ajukan($this->ta->id, $semester, $this->admin), $kaprodi);
    }

    public function test_setujui_lalu_terbitkan_lalu_cabut(): void
    {
        $this->sisip('Satu', $this->dosen, $this->kA, 1, '07:30:00', '10:00:00', 'draft');
        $this->sisip('Dua', $this->dosen, $this->kB, 2, '07:30:00', '10:00:00', 'under_review');
        $layanan = app(PublikasiService::class);

        $this->setujuiSemester();
        $this->assertSame(['approved', 'approved'], $this->daftarStatus());

        $b = $layanan->proses('terbitkan', $this->ta->id);
        $this->assertSame(2, $b['berhasil']);
        $this->assertSame(['published', 'published'], $this->daftarStatus());

        $c = $layanan->proses('cabut', $this->ta->id);
        $this->assertSame(2, $c['berhasil']);
        $this->assertSame(['draft', 'draft'], $this->daftarStatus());
        $this->assertSame([2, 2], Jadwal::orderBy('id')->pluck('versi')->all());   // dicabut dari published: versi naik
    }

    public function test_hanya_status_yang_sesuai_diproses(): void
    {
        $this->sisip('Draft', $this->dosen, $this->kA, 1, '07:30:00', '10:00:00', 'draft');
        $this->sisip('Approved', $this->dosen, $this->kB, 2, '07:30:00', '10:00:00', 'approved');
        $this->sisip('Arsip', $this->dosen, $this->kC, 3, '07:30:00', '10:00:00', 'archived');

        $hasil = app(PublikasiService::class)->proses('terbitkan', $this->ta->id);

        $this->assertSame(1, $hasil['total']);
        $this->assertSame(['draft', 'published', 'archived'], $this->daftarStatus());
    }

    public function test_pengajuan_semester_yang_masih_bentrok_ditolak_sistem(): void
    {
        // dua jadwal dosen sama pada jam beririsan (bentrok)
        $this->sisip('Bentrok Satu', $this->dosen, $this->kA, 1, '07:30:00', '10:00:00', 'draft');
        $this->sisip('Bentrok Dua', $this->dosen, $this->kB, 1, '08:00:00', '10:30:00', 'draft', $this->lab);

        try {
            app(\App\Services\PengajuanService::class)->ajukan($this->ta->id, 3, $this->admin);
            $this->fail('Pengajuan seharusnya ditolak karena bentrok.');
        } catch (\App\Exceptions\JadwalTidakValidException $e) {
            $this->assertStringContainsString('bentrok', $e->getMessage());
        }
        $this->assertSame(['draft', 'draft'], $this->daftarStatus());
    }

    public function test_lingkup_per_semester_dan_per_kelas(): void
    {
        $sem5 = Semester::where('tahun_akademik_id', $this->ta->id)->where('angka', 5)->value('id');
        $k5 = $this->kelas($sem5, '5A');
        $this->sisip('Semester Tiga', $this->dosen, $this->kA, 1, '07:30:00', '10:00:00', 'approved');
        $this->sisip('Semester Lima', $this->dosen, $k5, 2, '07:30:00', '10:00:00', 'approved');
        $layanan = app(PublikasiService::class);

        $this->assertSame(['approved' => 1], $layanan->hitung($this->ta->id, 5));
        $this->assertSame(['approved' => 2], $layanan->hitung($this->ta->id));
        $this->assertSame(['approved' => 1], $layanan->hitung($this->ta->id, null, $this->kA->id));

        $layanan->proses('terbitkan', $this->ta->id, 5);
        $this->assertSame(['approved', 'published'], $this->daftarStatus());
    }

    public function test_jadwal_simulasi_tidak_tersentuh(): void
    {
        $sim = \App\Models\SimulasiJadwal::create(['tahun_akademik_id' => $this->ta->id, 'nama' => 'Sim', 'cakupan' => 'semua', 'status' => 'draft']);
        $j = $this->sisip('Dari Simulasi', $this->dosen, $this->kA, 1, '07:30:00', '10:00:00', 'approved');
        $j->update(['simulasi_id' => $sim->id]);

        $hasil = app(PublikasiService::class)->proses('terbitkan', $this->ta->id);

        $this->assertSame(0, $hasil['total']);
        $this->assertSame('approved', $j->fresh()->status);
    }

    public function test_aksi_tidak_dikenal_ditolak(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        app(PublikasiService::class)->proses('hapus-semua', $this->ta->id);
    }

    public function test_halaman_menampilkan_hitungan_dan_tombol(): void
    {
        $this->sisip('Satu', $this->dosen, $this->kA, 1, '07:30:00', '10:00:00', 'approved');

        $this->actingAs($this->admin)->get(route('admin.publikasi.index'))
            ->assertOk()->assertSee('Publikasi Jadwal')->assertSee('Publikasikan')->assertSee('Cabut publikasi')
            ->assertViewHas('hitung', fn ($h) => ($h['approved'] ?? 0) === 1);
    }

    public function test_alur_lewat_halaman_dan_pesan_hasil(): void
    {
        $j = $this->sisip('Satu', $this->dosen, $this->kA, 1, '07:30:00', '10:00:00', 'approved');

        $this->actingAs($this->admin)->post(route('admin.publikasi.proses'), ['aksi' => 'terbitkan'])
            ->assertRedirect(route('admin.publikasi.index'))->assertSessionHas('success');
        $this->assertSame('published', $j->fresh()->status);

        $this->actingAs($this->admin)->post(route('admin.publikasi.proses'), ['aksi' => 'terbitkan'])->assertSessionHas('error');   // tidak ada yang tersisa
    }

    public function test_validasi_dan_akses(): void
    {
        $this->actingAs($this->admin)->post(route('admin.publikasi.proses'), ['aksi' => 'x'])->assertSessionHasErrors('aksi');
        $this->actingAs($this->admin)->post(route('admin.publikasi.proses'), ['aksi' => 'terbitkan', 'semester' => 9])->assertSessionHasErrors('semester');
        $this->actingAs($this->akun('dosen', 'dosen-x'))->post(route('admin.publikasi.proses'), ['aksi' => 'terbitkan'])->assertForbidden();
        $this->actingAs($this->akun('mahasiswa', 'mhs-x'))->get(route('admin.publikasi.index'))->assertForbidden();
        auth()->logout();   // actingAs bertahan di tes yang sama; keluar dulu agar diperlakukan sebagai tamu
        $this->get(route('admin.publikasi.index'))->assertRedirect('/login');
    }

    public function test_jadwal_terbit_tampil_ke_dosen_dan_mahasiswa(): void
    {
        $akunDosen = $this->akun('dosen', 'dosen-uji');
        $this->dosen->update(['user_id' => $akunDosen->id]);
        $this->sisip('Terbit Lewat Massal', $this->dosen, $this->kA, 1, '07:30:00', '10:00:00', 'approved');

        $this->actingAs($akunDosen)->get(route('dosen.jadwal.index'))->assertDontSee('Terbit Lewat Massal');
        app(PublikasiService::class)->proses('terbitkan', $this->ta->id);
        $akunDosen->unsetRelations();
        $this->actingAs($akunDosen)->get(route('dosen.jadwal.index'))->assertSee('Terbit Lewat Massal');
    }
}
