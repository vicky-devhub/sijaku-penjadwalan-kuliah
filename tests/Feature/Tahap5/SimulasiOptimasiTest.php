<?php

namespace Tests\Feature\Tahap5;

use App\Models\ActivityLog;
use App\Models\Dosen;
use App\Models\Jadwal;
use App\Models\Kelas;
use App\Models\MataKuliah;
use App\Models\Penugasan;
use App\Models\Role;
use App\Models\Ruangan;
use App\Models\Semester;
use App\Models\SimulasiJadwal;
use App\Models\TahunAkademik;
use App\Models\User;
use App\Services\AutoSchedulingService;
use App\Services\ConflictDetectionService;
use App\Services\JadwalManualService;
use App\Services\ScheduleOptimizationService;
use App\Services\SimulasiService;
use Database\Seeders\RoleSeeder;
use Database\Seeders\TahunAkademikSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

/** Pengujian Tahap 5: simulasi, validasi, perbandingan, optimasi, dan penerapan ke jadwal resmi. */
class SimulasiOptimasiTest extends TestCase
{
    use RefreshDatabase;

    private TahunAkademik $ta;
    private Kelas $kA;
    private Kelas $kB;
    private int $semId;
    private int $nomor = 0;
    private int $nomorMk = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(RoleSeeder::class);
        $this->seed(TahunAkademikSeeder::class);

        $this->actingAs(User::create([
            'name' => 'ADMIN UJI', 'username' => 'admin-uji', 'password' => 'rahasia123',
            'role_id' => Role::where('nama', 'admin')->value('id'), 'is_aktif' => true,
        ]));

        $this->ta = TahunAkademik::aktif();
        $this->semId = Semester::where('tahun_akademik_id', $this->ta->id)->where('angka', 3)->value('id');
        $this->kA = $this->kelas('3A');
        $this->kB = $this->kelas('3B');
    }

    // ---------- pembantu ----------

    private function kelas(string $kode): Kelas
    {
        return Kelas::create(['semester_id' => $this->semId, 'kode' => $kode, 'nama' => "Informatika $kode", 'tipe' => 'reguler', 'jumlah_mhs' => 30]);
    }

    private function mk(int $sks = 3): MataKuliah
    {
        $n = ++$this->nomorMk;

        return MataKuliah::create(['nama' => "MK $n", 'nama_kunci' => "mk $n", 'sks' => $sks]);
    }

    private function dosen(): Dosen
    {
        $n = ++$this->nomor;

        return Dosen::create(['nama_lengkap' => "Dosen $n", 'nama_kunci' => "dosen $n"]);
    }

    private function ruang(string $kode): Ruangan
    {
        return Ruangan::create(['kode' => $kode, 'nama' => "Ruang $kode", 'jenis' => 'kelas', 'kapasitas' => 50]);
    }

    private function pen(?Dosen $d = null, array $kelas = [], int $sks = 3): Penugasan
    {
        $p = Penugasan::create(['tahun_akademik_id' => $this->ta->id, 'mata_kuliah_id' => $this->mk($sks)->id, 'dosen_id' => ($d ?? $this->dosen())->id]);
        $p->kelas()->sync(array_map(fn ($k) => $k->id, $kelas ?: [$this->kA]));

        return $p;
    }

    /** Jadwal langsung ke database (melewati semua pemeriksaan), resmi atau milik simulasi. */
    private function sisip(Penugasan $p, int $hari, string $mulai, string $selesai, ?Ruangan $r, ?SimulasiJadwal $sim = null, string $status = 'draft'): Jadwal
    {
        $j = Jadwal::create([
            'tahun_akademik_id' => $this->ta->id, 'penugasan_id' => $p->id, 'mata_kuliah_id' => $p->mata_kuliah_id, 'dosen_id' => $p->dosen_id,
            'ruangan_id' => $r?->id, 'hari' => $hari, 'jam_mulai' => $mulai, 'jam_selesai' => $selesai,
            'status' => $status, 'sumber' => 'otomatis', 'simulasi_id' => $sim?->id,
        ]);
        $j->kelas()->sync($p->kelas()->pluck('kelas.id')->all());

        return $j;
    }

    private function simulasiKosong(array $parameter = []): SimulasiJadwal
    {
        return SimulasiJadwal::create([
            'tahun_akademik_id' => $this->ta->id, 'nama' => 'Uji', 'cakupan' => 'semua semester',
            'parameter' => $parameter + ['tahun_akademik_id' => $this->ta->id], 'status' => 'draft',
        ]);
    }

    private function layanan(): SimulasiService
    {
        return app(SimulasiService::class);
    }

    private function optimasi(): ScheduleOptimizationService
    {
        return app(ScheduleOptimizationService::class);
    }

    /** Siapkan beberapa penugasan yang saling berbagi dosen dan kelas. */
    private function siapkanBeban(int $jumlah = 6): array
    {
        $this->ruang('R1');
        $this->ruang('R2');
        $d1 = $this->dosen();
        $d2 = $this->dosen();
        $hasil = [];
        for ($i = 0; $i < $jumlah; $i++) {
            $hasil[] = $this->pen($i % 2 ? $d1 : $d2, [$i % 3 ? $this->kA : $this->kB]);
        }

        return $hasil;
    }

    private function bentrokResmi(): array
    {
        return app(ConflictDetectionService::class)->pindaiSemua($this->ta->id);
    }

    // ---------- membuat simulasi ----------

    public function test_simulasi_tidak_mengubah_jadwal_resmi(): void
    {
        $this->siapkanBeban();

        [$sim] = $this->layanan()->buat('Coba', []);

        $this->assertSame(0, Jadwal::resmi()->count());
        $this->assertSame(6, Jadwal::where('simulasi_id', $sim->id)->count());
        $this->assertSame('draft', $sim->status);
        $this->assertSame('semua semester', $sim->cakupan);
        $this->assertSame(6, $sim->metrik['berhasil']);
        $this->assertArrayHasKey('skor', $sim->metrik['kualitas']);
        $this->assertEquals($this->ta->id, $sim->parameter['tahun_akademik_id']);
    }

    public function test_simulasi_menghormati_jadwal_resmi_yang_ada(): void
    {
        $r1 = $this->ruang('R1');
        $d = $this->dosen();
        $this->ruang('R2');
        app(JadwalManualService::class)->simpan(['penugasan_id' => $this->pen($d, [$this->kA])->id, 'hari' => 1, 'jam_mulai' => '07:30', 'ruangan_id' => $r1->id]);
        for ($i = 0; $i < 3; $i++) {
            $this->pen($d, [$this->kA]);
        }

        [$sim] = $this->layanan()->buat('Sisa', ['hari' => [1]]);
        $validasi = $this->layanan()->validasi($sim);

        $this->assertTrue($validasi['valid']);
        $this->assertSame(1, Jadwal::resmi()->count());
        $this->assertGreaterThan(0, $validasi['jumlah']);
    }

    public function test_beberapa_varian_menghasilkan_simulasi_valid_terpisah(): void
    {
        $this->siapkanBeban(8);

        $hasil = $this->layanan()->buat('Rencana', ['seed' => 0], 3);

        $this->assertCount(3, $hasil);
        $this->assertSame(['Rencana (varian 1)', 'Rencana (varian 2)', 'Rencana (varian 3)'], array_map(fn ($s) => $s->nama, $hasil));
        $this->assertSame(24, Jadwal::whereNotNull('simulasi_id')->count());
        foreach ($hasil as $s) {
            $this->assertTrue($this->layanan()->validasi($s)['valid']);
        }
    }

    public function test_cakupan_semester_dicatat(): void
    {
        $this->siapkanBeban(2);

        [$sim] = $this->layanan()->buat('Smt', ['semester' => [3]]);

        $this->assertSame('semester 3', $sim->cakupan);
    }

    // ---------- validasi ----------

    public function test_validasi_mendeteksi_bentrok_setelah_jadwal_resmi_berubah(): void
    {
        $this->siapkanBeban(2);
        [$sim] = $this->layanan()->buat('Rawan', []);
        $this->assertTrue($this->layanan()->validasi($sim)['valid']);

        // jadwal resmi baru dengan dosen dan waktu yang sama dengan salah satu isi simulasi
        $contoh = Jadwal::where('simulasi_id', $sim->id)->first();
        $this->sisip($this->pen(Dosen::find($contoh->dosen_id), [$this->kelas('9Z')]), $contoh->hari, $contoh->jam_mulai, $contoh->jam_selesai, $this->ruang('R9'));

        $validasi = $this->layanan()->validasi($sim);

        $this->assertFalse($validasi['valid']);
        $this->assertSame('dosen', $validasi['bentrok'][0]['jenis']);
    }

    public function test_validasi_melaporkan_penugasan_yang_belum_terjadwal(): void
    {
        $this->ruang('R1');
        $d = $this->dosen();
        foreach (range(1, 7) as $i) {
            $this->pen($this->dosen(), [$this->kelas('X' . $i)]);
        }

        [$sim] = $this->layanan()->buat('Sempit', ['hari' => [1], 'maks_mundur' => 100]);
        $validasi = $this->layanan()->validasi($sim);

        $this->assertNotEmpty($validasi['belum']);
        $this->assertNotEmpty($validasi['belum'][0]['alasan']);
        $this->assertSame(7, $validasi['jumlah'] + count($validasi['belum']));
        $this->assertTrue($validasi['valid']);
    }

    // ---------- menerapkan ----------

    public function test_terapkan_menjadikan_isi_simulasi_jadwal_resmi(): void
    {
        $this->siapkanBeban();
        [$sim] = $this->layanan()->buat('Terapkan', []);

        $hasil = $this->layanan()->terapkan($sim);

        $this->assertSame(6, $hasil['diterapkan']);
        $this->assertSame([], $hasil['ditolak']);
        $this->assertSame(6, Jadwal::resmi()->count());
        $this->assertSame(0, Jadwal::where('simulasi_id', $sim->id)->count());
        $this->assertSame('dipilih', $sim->fresh()->status);
        $this->assertSame([], $this->bentrokResmi());
        $this->assertSame(6, Jadwal::resmi()->where('status', 'draft')->where('sumber', 'otomatis')->count());
        $this->assertDatabaseHas('activity_logs', ['aksi' => 'terapkan_simulasi']);
    }

    public function test_simulasi_tidak_dapat_diterapkan_dua_kali(): void
    {
        $this->siapkanBeban(2);
        [$sim] = $this->layanan()->buat('Sekali', []);
        $this->layanan()->terapkan($sim);

        $this->expectException(RuntimeException::class);
        $this->layanan()->terapkan($sim->fresh());
    }

    public function test_terapkan_menolak_jadwal_yang_bentrok_dengan_jadwal_resmi_terbaru(): void
    {
        $this->ruang('R1');
        $this->ruang('R2');
        $d1 = $this->dosen();
        $p1 = $this->pen($d1, [$this->kA]);
        $p2 = $this->pen($this->dosen(), [$this->kB]);
        [$sim] = $this->layanan()->buat('Basi', []);

        $j1 = Jadwal::where('simulasi_id', $sim->id)->where('penugasan_id', $p1->id)->first();
        // jadwal resmi baru dengan dosen yang sama pada waktu yang sama dengan jadwal p1 di simulasi
        $this->sisip($this->pen($d1, [$this->kelas('9Y')]), $j1->hari, $j1->jam_mulai, $j1->jam_selesai, $this->ruang('R9'));

        $hasil = $this->layanan()->terapkan($sim);

        $this->assertSame(1, $hasil['diterapkan']);
        $this->assertCount(1, $hasil['ditolak']);
        $this->assertNull(Jadwal::resmi()->where('penugasan_id', $p1->id)->first());
        $this->assertNotNull(Jadwal::resmi()->where('penugasan_id', $p2->id)->first());
        $this->assertSame([], $this->bentrokResmi());
    }

    public function test_terapkan_menolak_penugasan_yang_sudah_dijadwalkan_resmi(): void
    {
        $r = $this->ruang('R1');
        $p = $this->pen(null, [$this->kA]);
        [$sim] = $this->layanan()->buat('Dobel', []);
        app(JadwalManualService::class)->simpan(['penugasan_id' => $p->id, 'hari' => 4, 'jam_mulai' => '07:30', 'ruangan_id' => $r->id]);

        $hasil = $this->layanan()->terapkan($sim);

        $this->assertSame(0, $hasil['diterapkan']);
        $this->assertStringContainsString('sudah memiliki jadwal resmi', $hasil['ditolak'][0]);
        $this->assertSame(1, Jadwal::resmi()->count());
    }

    public function test_jadwal_ulang_mengganti_draft_otomatis_saat_diterapkan(): void
    {
        $this->siapkanBeban(4);
        app(AutoSchedulingService::class)->terapkan([]);
        $this->assertSame(4, Jadwal::resmi()->count());

        [$sim] = $this->layanan()->buat('Ganti', ['jadwal_ulang' => true, 'seed' => 5]);
        $this->assertSame(4, Jadwal::where('simulasi_id', $sim->id)->count());
        $this->assertSame(4, Jadwal::resmi()->count());   // belum diterapkan: resmi masih utuh

        $hasil = $this->layanan()->terapkan($sim);

        $this->assertSame(4, $hasil['dihapus']);
        $this->assertSame(4, $hasil['diterapkan']);
        $this->assertSame(4, Jadwal::resmi()->count());
        $this->assertSame([], $this->bentrokResmi());
    }

    public function test_menghapus_simulasi_tidak_menghapus_jadwal_yang_sudah_diterapkan(): void
    {
        $this->siapkanBeban(3);
        [$sim] = $this->layanan()->buat('Hapus', []);
        $this->layanan()->terapkan($sim);

        $this->layanan()->hapus($sim->fresh());

        $this->assertNull(SimulasiJadwal::find($sim->id));
        $this->assertSame(3, Jadwal::resmi()->count());
    }

    public function test_arsip_hanya_untuk_draft(): void
    {
        $sim = $this->simulasiKosong();
        $this->layanan()->arsipkan($sim);
        $this->assertSame('diarsipkan', $sim->fresh()->status);

        $this->expectException(RuntimeException::class);
        $this->layanan()->arsipkan($sim->fresh());
    }

    // ---------- optimasi ----------

    public function test_optimasi_memindahkan_sesi_dari_sabtu_dan_menurunkan_skor(): void
    {
        $r1 = $this->ruang('R1');
        $r2 = $this->ruang('R2');
        $r3 = $this->ruang('R3');
        $sim = $this->simulasiKosong();
        $p1 = $this->pen(null, [$this->kA]);
        $p2 = $this->pen(null, [$this->kB]);
        $p3 = $this->pen(null, [$this->kA]);
        $this->sisip($p1, 6, '07:30:00', '10:00:00', $r1, $sim);
        $this->sisip($p2, 6, '07:30:00', '10:00:00', $r2, $sim);
        $this->sisip($p3, 6, '13:00:00', '15:30:00', $r3, $sim);

        $hasil = $this->optimasi()->optimalkan($sim);

        $this->assertGreaterThan($hasil['sesudah']['skor'], $hasil['sebelum']['skor']);
        $this->assertSame(3, $hasil['sebelum']['sabtu']);
        $this->assertSame(0, $hasil['sesudah']['sabtu']);
        $this->assertGreaterThan(0, $hasil['pindah']);
        $this->assertTrue($this->layanan()->validasi($sim->fresh())['valid']);
        $this->assertEquals($hasil['sesudah']['skor'], $sim->fresh()->metrik['kualitas']['skor']);
        $this->assertEquals($hasil['sebelum']['skor'], $sim->fresh()->metrik['optimasi']['skor_sebelum']);
        $this->assertGreaterThanOrEqual(2, Jadwal::where('simulasi_id', $sim->id)->max('versi'));
        $this->assertDatabaseHas('activity_logs', ['aksi' => 'optimasi']);
    }

    public function test_optimasi_mempertahankan_durasi_dan_kelas(): void
    {
        $r1 = $this->ruang('R1');
        $sim = $this->simulasiKosong();
        $p = $this->pen(null, [$this->kA, $this->kB], 2);
        $j = $this->sisip($p, 6, '07:30:00', '09:10:00', $r1, $sim);

        $this->optimasi()->optimalkan($sim);

        $baru = $j->fresh();
        $this->assertSame(100, ConflictDetectionService::menit($baru->jam_selesai) - ConflictDetectionService::menit($baru->jam_mulai));
        $this->assertEqualsCanonicalizing([$this->kA->id, $this->kB->id], $baru->kelas()->pluck('kelas.id')->all());
        $this->assertNotNull($baru->ruangan_id);
    }

    public function test_optimasi_tidak_memperburuk_dan_tetap_valid(): void
    {
        $this->siapkanBeban(10);
        [$sim] = $this->layanan()->buat('Acak', ['seed' => 3]);

        $hasil = $this->optimasi()->optimalkan($sim);

        $this->assertLessThanOrEqual($hasil['sebelum']['skor'], $hasil['sesudah']['skor']);
        $this->assertTrue($this->layanan()->validasi($sim->fresh())['valid']);
        $this->assertSame(10, Jadwal::where('simulasi_id', $sim->id)->count());
        $this->assertSame(0, Jadwal::resmi()->count());
    }

    public function test_optimasi_hanya_untuk_simulasi_draft(): void
    {
        $sim = $this->simulasiKosong();
        $sim->update(['status' => 'dipilih']);

        $this->expectException(RuntimeException::class);
        $this->optimasi()->optimalkan($sim);
    }

    // ---------- ukuran kualitas ----------

    public function test_metrik_menghitung_jam_kosong_sabtu_dan_skor(): void
    {
        $r = $this->ruang('R1');
        $this->sisip($this->pen(null, [$this->kA], 2), 2, '07:30:00', '09:10:00', $r);
        $this->sisip($this->pen(null, [$this->kA], 2), 2, '10:50:00', '12:30:00', $r);   // jam kosong 100 menit
        $this->sisip($this->pen(null, [$this->kB], 3), 6, '07:30:00', '10:00:00', $r);

        $m = $this->optimasi()->metrik(Jadwal::with(['mataKuliah', 'kelas', 'ruangan'])->get());

        $this->assertSame(3, $m['sesi']);
        $this->assertSame(1, $m['sabtu']);
        $this->assertSame(100, $m['jam_kosong_menit']);
        $this->assertEquals(round(50 + 100 / 30, 1), $m['skor']);
    }

    public function test_istirahat_tidak_dihitung_sebagai_jam_kosong(): void
    {
        $r = $this->ruang('R1');
        $this->sisip($this->pen(null, [$this->kA]), 1, '10:00:00', '12:30:00', $r);
        $this->sisip($this->pen(null, [$this->kA]), 1, '13:00:00', '15:30:00', $r);

        $m = $this->optimasi()->metrik(Jadwal::with(['mataKuliah', 'kelas', 'ruangan'])->get());

        $this->assertSame(0, $m['jam_kosong_menit']);
        $this->assertSame(0, $m['kelas_hari_padat']);
    }

    public function test_perbandingan_mengurutkan_dari_yang_terbaik(): void
    {
        $this->ruang('R1');
        foreach (range(1, 6) as $i) {
            $this->pen(null, [$this->kelas('Q' . $i)]);
        }
        [$sempit] = $this->layanan()->buat('Sempit', ['hari' => [1], 'maks_mundur' => 50]);   // satu hari saja: tidak semua muat
        [$longgar] = $this->layanan()->buat('Longgar', []);

        $baris = $this->layanan()->bandingkan(collect([$sempit, $longgar]));

        $this->assertSame($longgar->id, $baris[0]['simulasi']->id);
        $this->assertSame(1, $baris[0]['peringkat']);
        $this->assertSame(2, $baris[1]['peringkat']);
    }

    // ---------- keterkaitan dengan modul lain ----------

    public function test_jadwal_simulasi_tidak_tampil_di_daftar_jadwal_resmi(): void
    {
        $this->siapkanBeban(2);
        $this->layanan()->buat('Tersembunyi', []);

        $this->get(route('admin.jadwal.index'))->assertOk()->assertDontSee('MK 1');
        $this->get(route('admin.kalender.index', ['kelas_id' => $this->kA->id]))->assertOk()->assertDontSee('MK 1');
    }

    public function test_penugasan_dalam_simulasi_masih_bisa_dihapus(): void
    {
        $this->ruang('R1');
        $p = $this->pen(null, [$this->kA]);
        $this->layanan()->buat('Ada', []);
        $this->assertSame(1, Jadwal::whereNotNull('simulasi_id')->count());

        $this->delete(route('admin.penugasan.destroy', $p))->assertRedirect(route('admin.penugasan.index'));

        $this->assertSame(0, Penugasan::count());
        $this->assertSame(0, Jadwal::count());
    }

    // ---------- HTTP ----------

    public function test_alur_lengkap_lewat_halaman(): void
    {
        $this->siapkanBeban(4);

        $this->get(route('admin.simulasi.index'))->assertOk()->assertSee('Simulasi Jadwal')->assertSee('Buat Simulasi');

        $this->post(route('admin.simulasi.store'), ['nama' => 'Percobaan', 'varian' => 1, 'maks_detik' => 5, 'hindari_sabtu' => 1])
            ->assertRedirect();
        $sim = SimulasiJadwal::firstOrFail();

        $this->get(route('admin.simulasi.show', $sim))->assertOk()->assertSee('Percobaan')->assertSee('Valid')->assertSee('Skor penalti')->assertSee('MK 1');

        $this->post(route('admin.simulasi.optimalkan', $sim))->assertSessionHas('success');
        $this->get(route('admin.simulasi.show', $sim))->assertOk()->assertSee('Optimasi terakhir');

        $this->post(route('admin.simulasi.terapkan', $sim))->assertRedirect(route('admin.jadwal.index'))->assertSessionHas('success');
        $this->assertSame(4, Jadwal::resmi()->count());
        $this->assertSame('dipilih', $sim->fresh()->status);

        $this->get(route('admin.simulasi.show', $sim))->assertOk()->assertSee('tidak dapat dioptimalkan');
        $this->post(route('admin.simulasi.terapkan', $sim))->assertSessionHas('error');
    }

    public function test_beberapa_varian_mengarah_ke_halaman_perbandingan(): void
    {
        $this->siapkanBeban(4);

        $respons = $this->post(route('admin.simulasi.store'), ['nama' => 'Banding', 'varian' => 2, 'maks_detik' => 5]);

        $this->assertSame(2, SimulasiJadwal::count());
        $ids = SimulasiJadwal::orderBy('id')->pluck('id')->all();
        $respons->assertRedirect(route('admin.simulasi.bandingkan', ['ids' => $ids]));

        $this->get(route('admin.simulasi.bandingkan', ['ids' => $ids]))->assertOk()->assertSee('Terbaik')->assertSee('Banding (varian 1)')->assertSee('Banding (varian 2)');
    }

    public function test_perbandingan_membutuhkan_dua_sampai_lima_simulasi(): void
    {
        $a = $this->simulasiKosong();
        $this->get(route('admin.simulasi.bandingkan', ['ids' => [$a->id]]))->assertRedirect(route('admin.simulasi.index'))->assertSessionHas('error');

        $semua = collect(range(1, 6))->map(fn () => $this->simulasiKosong()->id)->all();
        $this->get(route('admin.simulasi.bandingkan', ['ids' => $semua]))->assertRedirect(route('admin.simulasi.index'))->assertSessionHas('error');
    }

    public function test_arsip_dan_hapus_lewat_halaman(): void
    {
        $a = $this->simulasiKosong();
        $b = $this->simulasiKosong();

        $this->patch(route('admin.simulasi.arsip', $a))->assertRedirect(route('admin.simulasi.index'));
        $this->assertSame('diarsipkan', $a->fresh()->status);
        $this->post(route('admin.simulasi.optimalkan', $a))->assertSessionHas('error');

        $this->delete(route('admin.simulasi.destroy', $b))->assertRedirect(route('admin.simulasi.index'));
        $this->assertNull(SimulasiJadwal::find($b->id));
    }

    public function test_validasi_formulir_simulasi(): void
    {
        $this->post(route('admin.simulasi.store'), [])->assertSessionHasErrors('nama');
        $this->post(route('admin.simulasi.store'), ['nama' => 'X', 'varian' => 9])->assertSessionHasErrors('varian');
        $this->post(route('admin.simulasi.store'), ['nama' => 'X', 'hari' => [8]])->assertSessionHasErrors('hari.0');
        $this->assertSame(0, SimulasiJadwal::count());
    }

    public function test_hanya_admin_yang_boleh_mengakses(): void
    {
        $sim = $this->simulasiKosong();
        $dosen = User::create([
            'name' => 'DOSEN UJI', 'username' => 'dosen-uji', 'password' => 'rahasia123',
            'role_id' => Role::where('nama', 'dosen')->value('id'), 'is_aktif' => true,
        ]);

        $this->actingAs($dosen);
        $this->get(route('admin.simulasi.index'))->assertForbidden();
        $this->get(route('admin.simulasi.show', $sim))->assertForbidden();
        $this->get(route('admin.simulasi.bandingkan'))->assertForbidden();
        $this->post(route('admin.simulasi.store'), ['nama' => 'X'])->assertForbidden();
        $this->post(route('admin.simulasi.terapkan', $sim))->assertForbidden();
        $this->delete(route('admin.simulasi.destroy', $sim))->assertForbidden();
    }
}
