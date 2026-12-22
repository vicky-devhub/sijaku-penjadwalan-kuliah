<?php

namespace Tests\Feature\Tahap13Periode;

use App\Models\SimulasiJadwal;
use Tests\Feature\Tahap7\TahapTujuhTestCase;

/** Kartu status pada halaman Publikasi dapat diklik dan menampilkan daftar jadwalnya. */
class PublikasiDaftarStatusTest extends TahapTujuhTestCase
{
    public function test_tanpa_status_dipilih_daftar_tidak_tampil(): void
    {
        $this->sisip('Materi Terbit', $this->dosen, $this->kA, 1, status: 'published');

        $this->actingAs($this->admin)->get(route('admin.publikasi.index'))
            ->assertOk()->assertDontSee('Jadwal berstatus')->assertDontSee('Materi Terbit');
    }

    public function test_klik_status_menampilkan_hanya_jadwal_berstatus_itu(): void
    {
        $this->sisip('Materi Terbit', $this->dosen, $this->kA, 1, status: 'published');
        $this->sisip('Materi Draft', $this->dosen, $this->kB, 2, status: 'draft');

        $this->actingAs($this->admin)->get(route('admin.publikasi.index', ['status' => 'published']))
            ->assertOk()->assertSee('Jadwal berstatus Published')
            ->assertSee('Materi Terbit')->assertDontSee('Materi Draft');
    }

    public function test_daftar_mengikuti_lingkup_semester_dan_kelas(): void
    {
        $this->sisip('Materi Kelas A', $this->dosen, $this->kA, 1, status: 'published');
        $this->sisip('Materi Kelas B', $this->dosen, $this->kB, 2, status: 'published');

        $this->actingAs($this->admin)->get(route('admin.publikasi.index', ['status' => 'published', 'kelas_id' => $this->kA->id]))
            ->assertOk()->assertSee('Materi Kelas A')->assertDontSee('Materi Kelas B');

        $this->actingAs($this->admin)->get(route('admin.publikasi.index', ['status' => 'published', 'semester' => 5]))
            ->assertOk()->assertDontSee('Materi Kelas A')->assertSee('Tidak ada jadwal pada lingkup ini');
    }

    public function test_status_tidak_sah_diabaikan(): void
    {
        $this->sisip('Materi Terbit', $this->dosen, $this->kA, 1, status: 'published');

        $this->actingAs($this->admin)->get(route('admin.publikasi.index', ['status' => 'bukan-status']))
            ->assertOk()->assertDontSee('Jadwal berstatus')->assertDontSee('Materi Terbit');
    }

    public function test_hanya_kartu_berisi_yang_menjadi_tautan(): void
    {
        $this->sisip('Materi Terbit', $this->dosen, $this->kA, 1, status: 'published');

        $this->actingAs($this->admin)->get(route('admin.publikasi.index'))
            ->assertOk()->assertSee('status=published', false)->assertDontSee('status=archived', false);
    }

    public function test_jadwal_simulasi_tidak_ikut_daftar(): void
    {
        $this->sisip('Materi Terbit', $this->dosen, $this->kA, 1, status: 'published');
        $sim = SimulasiJadwal::create(['tahun_akademik_id' => $this->ta->id, 'nama' => 'Sim', 'cakupan' => 'semua', 'status' => 'draft']);
        $s = $this->sisip('Materi Simulasi', $this->dosen, $this->kB, 3, status: 'published');
        $s->update(['simulasi_id' => $sim->id]);

        $this->actingAs($this->admin)->get(route('admin.publikasi.index', ['status' => 'published']))
            ->assertOk()->assertSee('Materi Terbit')->assertDontSee('Materi Simulasi');
    }

    public function test_hanya_admin_yang_dapat_membuka_halaman(): void
    {
        $this->actingAs($this->akun('mahasiswa', '2025009'))
            ->get(route('admin.publikasi.index', ['status' => 'published']))->assertForbidden();
    }
}
