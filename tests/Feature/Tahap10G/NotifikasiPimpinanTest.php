<?php

namespace Tests\Feature\Tahap10G;

use App\Models\Semester;
use App\Models\User;
use App\Notifications\JadwalPimpinanNotifikasi;
use App\Services\NotifikasiService;
use App\Services\PengajuanService;
use App\Services\PublikasiService;
use Illuminate\Database\Eloquent\Collection as KoleksiEloquent;
use Tests\Feature\Tahap7\TahapTujuhTestCase;

/** Tahap 10G: pimpinan diberi tahu saat jadwal dipublikasikan atau publikasinya dicabut. */
class NotifikasiPimpinanTest extends TahapTujuhTestCase
{
    private User $dekan;
    private User $kaprodi;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dekan = $this->akun('pimpinan', 'dekan-nt');
        $this->dekan->update(['jabatan' => 'Dekan']);
        $this->kaprodi = $this->akun('pimpinan', 'kaprodi-nt');
        $this->kaprodi->update(['jabatan' => 'Ketua Program Studi']);
    }

    private function jumlah(User $u): int
    {
        return $u->notifications()->where('type', JadwalPimpinanNotifikasi::class)->count();
    }

    public function test_menerbitkan_jadwal_memberi_satu_ringkasan_ke_setiap_pimpinan_aktif(): void
    {
        $mati = $this->akun('pimpinan', 'pimpinan-mati');
        $mati->update(['is_aktif' => false]);
        $this->sisip('MK Satu', $this->dosen, $this->kA, 1, '07:30:00', '10:00:00', 'approved');
        $this->sisip('MK Dua', $this->dosen, $this->kB, 2, '07:30:00', '10:00:00', 'approved');

        app(PublikasiService::class)->proses('terbitkan', $this->ta->id);

        $this->assertSame(1, $this->jumlah($this->dekan));      // dua jadwal, satu notifikasi
        $this->assertSame(1, $this->jumlah($this->kaprodi));
        $this->assertSame(0, $this->jumlah($mati));
        $this->assertSame(0, $this->jumlah($this->admin));

        $d = $this->dekan->notifications()->where('type', JadwalPimpinanNotifikasi::class)->first()->data;
        $this->assertSame('jadwal_pimpinan', $d['tujuan']);
        $this->assertSame('terbit', $d['peristiwa']);
        $this->assertStringContainsString('semester 3', $d['judul']);
        $this->assertStringContainsString('2 jadwal', $d['pesan']);
        $this->assertStringContainsString($this->ta->nama_lengkap, $d['pesan']);
    }

    public function test_beberapa_semester_disebut_dalam_satu_notifikasi(): void
    {
        $kelas5 = $this->kelas(Semester::where('tahun_akademik_id', $this->ta->id)->where('angka', 5)->value('id'), '5A');
        $this->sisip('MK Sem 3', $this->dosen, $this->kA, 1, '07:30:00', '10:00:00', 'approved');
        $this->sisip('MK Sem 5', $this->dosen, $kelas5, 2, '07:30:00', '10:00:00', 'approved');

        app(PublikasiService::class)->proses('terbitkan', $this->ta->id);

        $judul = $this->dekan->notifications()->where('type', JadwalPimpinanNotifikasi::class)->sole()->data['judul'];
        $this->assertStringContainsString('semester 3, 5', $judul);
    }

    public function test_mencabut_publikasi_memberi_tahu_pimpinan(): void
    {
        $this->sisip('MK Cabut', $this->dosen, $this->kA, 1, '07:30:00', '10:00:00', 'published');

        app(PublikasiService::class)->proses('cabut', $this->ta->id);

        $d = $this->kaprodi->notifications()->where('type', JadwalPimpinanNotifikasi::class)->sole()->data;
        $this->assertSame('cabut', $d['peristiwa']);
        $this->assertStringContainsString('dicabut', $d['judul']);
        $this->assertStringContainsString('draf', $d['pesan']);
    }

    public function test_perubahan_satu_jadwal_juga_memberi_tahu_pimpinan(): void
    {
        $j = $this->sisip('MK Tunggal', $this->dosen, $this->kA, 1, '07:30:00', '10:00:00', 'published');

        app(NotifikasiService::class)->jadwalBerubah(new KoleksiEloquent([$j]), 'cabut');

        $this->assertSame(1, $this->jumlah($this->dekan));
    }

    public function test_tanpa_jadwal_yang_berubah_tidak_ada_notifikasi(): void
    {
        $this->sisip('MK Draf', $this->dosen, $this->kA, 1, '07:30:00', '10:00:00', 'draft');

        app(PublikasiService::class)->proses('terbitkan', $this->ta->id);    // tidak ada yang berstatus approved

        $this->assertSame(0, $this->jumlah($this->dekan));
    }

    public function test_persetujuan_tidak_mengirim_notifikasi_terbit_ke_pimpinan(): void
    {
        $this->sisip('MK Setuju', $this->dosen, $this->kA, 1, '07:30:00', '10:00:00', 'draft');
        $layanan = app(PengajuanService::class);

        $layanan->setujui($layanan->ajukan($this->ta->id, 3, $this->admin), $this->kaprodi);

        $this->assertSame(0, $this->jumlah($this->dekan));
        $this->assertSame(0, $this->jumlah($this->kaprodi));
    }

    public function test_membuka_notifikasi_terbit_mengarah_ke_jadwal_dosen_dan_menandai_dibaca(): void
    {
        $this->sisip('MK Buka', $this->dosen, $this->kA, 1, '07:30:00', '10:00:00', 'approved');
        app(PublikasiService::class)->proses('terbitkan', $this->ta->id);
        $n = $this->dekan->notifications()->where('type', JadwalPimpinanNotifikasi::class)->sole();

        $this->actingAs($this->dekan)->post(route('notifikasi.buka', $n->id))->assertRedirect(route('pimpinan.jadwal-dosen.index'));

        $this->assertNotNull($n->fresh()->read_at);
    }

    public function test_membuka_notifikasi_cabut_mengarah_ke_laporan_monitoring(): void
    {
        $this->sisip('MK Buka Cabut', $this->dosen, $this->kA, 1, '07:30:00', '10:00:00', 'published');
        app(PublikasiService::class)->proses('cabut', $this->ta->id);
        $n = $this->dekan->notifications()->where('type', JadwalPimpinanNotifikasi::class)->sole();

        $this->actingAs($this->dekan)->post(route('notifikasi.buka', $n->id))->assertRedirect(route('pimpinan.laporan.index'));
    }

    public function test_notifikasi_tampil_di_daftar_notifikasi_pimpinan(): void
    {
        $this->sisip('MK Daftar', $this->dosen, $this->kA, 1, '07:30:00', '10:00:00', 'approved');
        app(PublikasiService::class)->proses('terbitkan', $this->ta->id);

        $this->actingAs($this->dekan)->get(route('notifikasi.index'))->assertOk()->assertSee('dipublikasikan');
    }

    public function test_notifikasi_pimpinan_tidak_dapat_dibuka_pengguna_lain(): void
    {
        $this->sisip('MK Milik', $this->dosen, $this->kA, 1, '07:30:00', '10:00:00', 'approved');
        app(PublikasiService::class)->proses('terbitkan', $this->ta->id);
        $n = $this->dekan->notifications()->where('type', JadwalPimpinanNotifikasi::class)->sole();

        $this->actingAs($this->kaprodi)->post(route('notifikasi.buka', $n->id))->assertNotFound();
        $this->assertNull($n->fresh()->read_at);
    }
}
