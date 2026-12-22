<?php

namespace Tests\Feature\Tahap10C;

use App\Models\Dosen;
use App\Models\MataKuliah;
use App\Models\Penugasan;
use App\Models\Saran;
use App\Models\User;
use Illuminate\Support\Facades\Route;
use Tests\Feature\Tahap7\TahapTujuhTestCase;

/** Tahap 10C-4: kalender jadwal pimpinan (hanya baca) dan ringkasan dashboard pimpinan. */
class PimpinanKalenderDashboardTest extends TahapTujuhTestCase
{
    private function pimpinan(string $username, string $jabatan): User
    {
        $u = $this->akun('pimpinan', $username);
        $u->update(['jabatan' => $jabatan]);

        return $u;
    }

    private function kalender(array $q = [])
    {
        return $this->get(route('pimpinan.kalender.index', $q + ['kelas_id' => $this->kA->id]));
    }

    // ---------- Kalender ----------

    public function test_kalender_tampil_untuk_pimpinan_dan_terlarang_bagi_peran_lain(): void
    {
        $this->actingAs($this->pimpinan('wr-k', 'Dekan'))->get(route('pimpinan.kalender.index'))->assertOk()->assertSee('Pilih kelas, dosen, atau ruangan');

        $this->actingAs($this->admin)->get(route('pimpinan.kalender.index'))->assertForbidden();
        $this->actingAs($this->akun('dosen', 'dosen-k'))->get(route('pimpinan.kalender.index'))->assertForbidden();
    }

    public function test_kalender_hanya_memuat_jadwal_published(): void
    {
        $this->sisip('Struktur Data', $this->dosen, $this->kA, 1, '07:30:00', '10:00:00', 'published');
        $this->sisip('Mata Kuliah Draf', $this->dosen, $this->kA, 2, '08:00:00', '10:00:00', 'draft');
        $this->sisip('Mata Kuliah Disetujui', $this->dosen, $this->kA, 3, '08:00:00', '10:00:00', 'approved');
        $this->sisip('Mata Kuliah Ditinjau', $this->dosen, $this->kA, 4, '08:00:00', '10:00:00', 'under_review');

        $this->actingAs($this->pimpinan('wr-k2', 'Dekan'));
        $this->kalender()->assertOk()->assertSee('Struktur Data')->assertSee('07:30-10:00')->assertDontSee('Mata Kuliah Draf')->assertDontSee('Mata Kuliah Disetujui')->assertDontSee('Mata Kuliah Ditinjau');
    }

    public function test_kalender_tanpa_tautan_ubah_dan_tanpa_penanda_bentrok(): void
    {
        $a = $this->sisip('Kuliah Pertama', $this->dosen, $this->kA, 1, '07:30:00', '10:00:00', 'published');
        $this->sisip('Kuliah Kedua', $this->dosen, $this->kA, 1, '08:00:00', '10:00:00', 'published');

        $this->actingAs($this->pimpinan('wr-k3', 'Dekan'));
        $this->kalender()->assertOk()
            ->assertDontSee(route('admin.jadwal.edit', $a), false)
            ->assertDontSee('ring-red-400', false)
            ->assertDontSee('Daftar Jadwal');
        $this->assertSame([], $this->kalender()->viewData('idBentrok'));
    }

    public function test_kalender_admin_tidak_berubah(): void
    {
        $a = $this->sisip('Kuliah Draf', $this->dosen, $this->kA, 1, '07:30:00', '10:00:00', 'draft');

        $this->actingAs($this->admin)->get(route('admin.kalender.index', ['kelas_id' => $this->kA->id]))
            ->assertOk()->assertSee('Kuliah Draf')->assertSee(route('admin.jadwal.edit', $a), false)->assertSee('Daftar Jadwal');
    }

    public function test_kalender_menyaring_dosen_dan_ruangan(): void
    {
        $lain = Dosen::create(['nama_lengkap' => 'Dosen Lain, M.T.', 'nama_kunci' => 'dosen lain']);
        $this->sisip('Kuliah Dosen Satu', $this->dosen, $this->kA, 1, '07:30:00', '10:00:00', 'published');
        $this->sisip('Kuliah Dosen Lain', $lain, $this->kB, 2, '07:30:00', '10:00:00', 'published', $this->lab);

        $this->actingAs($this->pimpinan('wr-k4', 'Dekan'));
        $this->get(route('pimpinan.kalender.index', ['dosen_id' => $lain->id]))->assertOk()->assertSee('Kuliah Dosen Lain')->assertDontSee('Kuliah Dosen Satu');
        $this->get(route('pimpinan.kalender.index', ['ruangan_id' => $this->lab->id]))->assertOk()->assertSee('Kuliah Dosen Lain')->assertDontSee('Kuliah Dosen Satu');
    }

    public function test_kalender_hanya_rute_baca_dan_menu_tidak_lagi_segera(): void
    {
        $r = Route::getRoutes()->getByName('pimpinan.kalender.index');
        $this->assertSame(['GET', 'HEAD'], $r->methods());

        $this->actingAs($this->pimpinan('wr-k5', 'Dekan'))->get(route('pimpinan.dashboard'))->assertOk()
            ->assertSee(route('pimpinan.kalender.index'), false);
    }

    // ---------- Ringkasan dashboard ----------

    public function test_ringkasan_beban_sks_lebih_dan_kurang(): void
    {
        $this->dosen->update(['sks_wajib' => 12]);
        $kurang = Dosen::create(['nama_lengkap' => 'Dosen Kurang, S.Kom.', 'nama_kunci' => 'dosen kurang', 'sks_wajib' => 12]);
        // 5 x 3 SKS = 15 untuk dosen satu (lebih 3); 1 x 3 SKS untuk dosen kurang (kurang 9)
        foreach (range(1, 5) as $i) {
            $this->sisip("MK Lebih $i", $this->dosen, $this->kA, 1 + ($i % 5), '07:30:00', '10:00:00', 'published');
        }
        $this->sisip('MK Kurang', $kurang, $this->kB, 1, '13:00:00', '15:00:00', 'published');

        $this->actingAs($this->pimpinan('wr-d1', 'Dekan'));
        $r = $this->get(route('pimpinan.dashboard'))->assertOk();
        $d = $r->viewData('beban');

        $this->assertSame(1, $d['lebih']);
        $this->assertSame(1, $d['kurang']);
        $r->assertSee('Dosen Satu, S.Kom., M.Kom.')->assertSee('+3 SKS', false)->assertSee('Dosen Kurang, S.Kom.')->assertSee('-9 SKS', false);
    }

    public function test_ringkasan_penugasan_belum_terjadwal(): void
    {
        $this->sisip('Sudah Terjadwal', $this->dosen, $this->kA, 1, '07:30:00', '10:00:00', 'published');
        $mk = MataKuliah::create(['nama' => 'Belum Ada Jadwal', 'nama_kunci' => 'belum ada jadwal', 'sks' => 3]);
        $p = Penugasan::create(['tahun_akademik_id' => $this->ta->id, 'mata_kuliah_id' => $mk->id, 'dosen_id' => $this->dosen->id]);
        $p->kelas()->sync([$this->kC->id]);

        $this->actingAs($this->pimpinan('wr-d2', 'Dekan'));
        $r = $this->get(route('pimpinan.dashboard'))->assertOk();

        $this->assertSame(1, $r->viewData('belumTerjadwal')->count());
        $r->assertSee('Belum Ada Jadwal')->assertSee('3C');
    }

    public function test_dashboard_kosong_tanpa_data_tidak_error(): void
    {
        $this->actingAs($this->pimpinan('wr-d3', 'Dekan'))->get(route('pimpinan.dashboard'))->assertOk()
            ->assertSee('Semua penugasan sudah terjadwal')->assertSee('Tidak ada dosen dengan beban lebih atau kurang');
    }

    // ---------- Saran di dashboard ----------

    private function kirimSaran(string $judul, string $tujuan, string $status = 'baru'): Saran
    {
        return Saran::create(['user_id' => null, 'nama_pengirim' => 'Pengirim', 'judul' => $judul, 'kategori' => 'lainnya', 'isi' => 'Isi saran uji.', 'tujuan' => $tujuan, 'status' => $status]);
    }

    public function test_penerima_melihat_saran_terbaru_dan_jumlah_belum_dibaca_miliknya(): void
    {
        $this->kirimSaran('Untuk Kaprodi A', 'Ketua Program Studi');
        $this->kirimSaran('Untuk Kaprodi B', 'Ketua Program Studi', 'dibaca');
        $this->kirimSaran('Untuk Direktur', 'Direktur Akademik');
        $this->kirimSaran('Untuk Admin', 'admin');

        $this->actingAs($this->pimpinan('kaprodi-d', 'Ketua Program Studi'));
        $r = $this->get(route('pimpinan.dashboard'))->assertOk();

        $this->assertSame(1, $r->viewData('saran')['baru']);
        $this->assertSame(['Untuk Kaprodi B', 'Untuk Kaprodi A'], $r->viewData('saran')['terbaru']->pluck('judul')->all());
        $r->assertSee('Saran belum dibaca')->assertSee('Saran terbaru untuk Anda');
    }

    public function test_pimpinan_bukan_penerima_tidak_melihat_bagian_saran(): void
    {
        $this->kirimSaran('Untuk Kaprodi', 'Ketua Program Studi');

        $this->actingAs($this->pimpinan('wr-d4', 'Wakil Rektor Bidang Akademik'));
        $r = $this->get(route('pimpinan.dashboard'))->assertOk();

        $this->assertNull($r->viewData('saran'));
        $r->assertDontSee('Saran terbaru untuk Anda')->assertDontSee('Saran belum dibaca');
    }

    public function test_saran_ke_jabatan_lain_tidak_bocor_ke_dashboard(): void
    {
        $this->kirimSaran('Rahasia Direktur', 'Direktur Akademik');

        $this->actingAs($this->pimpinan('kaprodi-d2', 'Ketua Program Studi'));
        $r = $this->get(route('pimpinan.dashboard'))->assertOk();

        $this->assertSame(0, $r->viewData('saran')['baru']);
        $this->assertCount(0, $r->viewData('saran')['terbaru']);
    }
}
