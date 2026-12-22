<?php

namespace Tests\Feature\Tahap4;

use App\Models\Dosen;
use App\Models\Jadwal;
use App\Models\Kelas;
use App\Models\KetersediaanDosen;
use App\Models\KetersediaanRuangan;
use App\Models\MataKuliah;
use App\Models\Penugasan;
use App\Models\Role;
use App\Models\Ruangan;
use App\Models\Semester;
use App\Models\TahunAkademik;
use App\Models\User;
use App\Services\AutoSchedulingService;
use App\Services\ConflictDetectionService;
use App\Services\JadwalManualService;
use Database\Seeders\RoleSeeder;
use Database\Seeders\TahunAkademikSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Pengujian Tahap 4: penjadwalan otomatis (CSP, backtracking, MRV). Berjalan di SQLite memori. */
class PenjadwalanOtomatisTest extends TestCase
{
    use RefreshDatabase;

    private TahunAkademik $ta;
    private Kelas $kA;
    private Kelas $kB;
    private int $semId;
    private int $nomor = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(RoleSeeder::class);
        $this->seed(TahunAkademikSeeder::class);

        $admin = User::create([
            'name' => 'ADMIN UJI', 'username' => 'admin-uji', 'password' => 'rahasia123',
            'role_id' => Role::where('nama', 'admin')->value('id'), 'is_aktif' => true,
        ]);
        $this->actingAs($admin);

        $this->ta = TahunAkademik::aktif();
        $this->semId = Semester::where('tahun_akademik_id', $this->ta->id)->where('angka', 3)->value('id');
        $this->kA = $this->kelas('3A');
        $this->kB = $this->kelas('3B');
    }

    private function kelas(string $kode, int $jumlah = 30): Kelas
    {
        return Kelas::create(['semester_id' => $this->semId, 'kode' => $kode, 'nama' => "Informatika $kode", 'tipe' => 'reguler', 'jumlah_mhs' => $jumlah]);
    }

    private function mk(int $sks = 3, string $jenis = 'kelas', ?string $agama = null): MataKuliah
    {
        $n = ++$this->nomor;

        return MataKuliah::create(['nama' => "MK $n", 'nama_kunci' => "mk $n", 'sks' => $sks, 'jenis_ruangan' => $jenis, 'agama_khusus' => $agama]);
    }

    private function dosen(): Dosen
    {
        $n = ++$this->nomor;

        return Dosen::create(['nama_lengkap' => "Dosen $n", 'nama_kunci' => "dosen $n"]);
    }

    private function ruang(string $kode, string $jenis = 'kelas', int $kap = 50): Ruangan
    {
        return Ruangan::create(['kode' => $kode, 'nama' => "Ruang $kode", 'jenis' => $jenis, 'kapasitas' => $kap]);
    }

    private function pen(MataKuliah $mk, ?Dosen $d, array $kelas): Penugasan
    {
        $p = Penugasan::create(['tahun_akademik_id' => $this->ta->id, 'mata_kuliah_id' => $mk->id, 'dosen_id' => $d?->id]);
        $p->kelas()->sync(array_map(fn ($k) => $k->id, $kelas));

        return $p;
    }

    private function layanan(): AutoSchedulingService
    {
        return app(AutoSchedulingService::class);
    }

    private function menit(string $jam): int
    {
        return ConflictDetectionService::menit($jam);
    }

    private function pastikanTanpaBentrok(): void
    {
        $this->assertSame([], app(ConflictDetectionService::class)->pindaiSemua($this->ta->id), 'Ditemukan bentrok pada jadwal otomatis.');
    }

    // ---------- Hasil dasar ----------

    public function test_semua_penugasan_terjadwal_tanpa_bentrok(): void
    {
        $this->ruang('R1');
        $this->ruang('R2');
        $d1 = $this->dosen();
        $d2 = $this->dosen();
        foreach ([[$d1, $this->kA], [$d1, $this->kB], [$d2, $this->kA], [$d2, $this->kB], [$d1, $this->kA], [$d2, $this->kB]] as [$d, $k]) {
            $this->pen($this->mk(), $d, [$k]);
        }

        $hasil = $this->layanan()->terapkan([]);

        $this->assertSame(6, $hasil['tersimpan']);
        $this->assertSame([], $hasil['gagal']);
        $this->assertSame(6, Jadwal::where('sumber', 'otomatis')->where('status', 'draft')->count());
        $this->assertSame(6, Jadwal::whereNull('simulasi_id')->count());
        $this->pastikanTanpaBentrok();
    }

    public function test_durasi_mengikuti_sks_dan_jadwal_memiliki_kelas_dan_ruangan(): void
    {
        $this->ruang('R1');
        $p3 = $this->pen($this->mk(3), $this->dosen(), [$this->kA]);
        $p2 = $this->pen($this->mk(2), $this->dosen(), [$this->kB]);

        $this->layanan()->terapkan([]);

        foreach ([[$p3, 150], [$p2, 100]] as [$p, $durasi]) {
            $j = Jadwal::where('penugasan_id', $p->id)->firstOrFail();
            $this->assertSame($durasi, $this->menit($j->jam_selesai) - $this->menit($j->jam_mulai));
            $this->assertNotNull($j->ruangan_id);
            $this->assertEquals($p->kelas()->pluck('kelas.id')->all(), $j->kelas()->pluck('kelas.id')->all());
            $this->assertSame($p->dosen_id, $j->dosen_id);
        }
    }

    public function test_rancang_tidak_menyimpan_apa_pun_dan_hasilnya_sama_dengan_terapkan(): void
    {
        $this->ruang('R1');
        foreach ([$this->kA, $this->kB, $this->kA] as $k) {
            $this->pen($this->mk(), $this->dosen(), [$k]);
        }

        $pratinjau = $this->layanan()->rancang([]);
        $this->assertSame(0, Jadwal::count());
        $this->assertSame(3, $pratinjau['metrik']['berhasil']);

        $this->layanan()->terapkan([]);
        $disimpan = Jadwal::orderBy('penugasan_id')->get()->map(fn ($j) => [$j->penugasan_id, $j->hari, $j->jam_mulai, $j->ruangan_id])->all();
        $usulan = collect($pratinjau['dijadwalkan'])->sortBy(fn ($b) => $b['penugasan']->id)
            ->map(fn ($b) => [$b['penugasan']->id, $b['hari'], $b['jam_mulai'], $b['ruangan']->id])->values()->all();

        $this->assertEquals($usulan, $disimpan);
    }

    // ---------- Batasan keras ----------

    public function test_jadwal_yang_sudah_ada_tidak_berubah_dan_dihormati(): void
    {
        $r1 = $this->ruang('R1');
        $d = $this->dosen();
        $manual = app(JadwalManualService::class)->simpan(['penugasan_id' => $this->pen($this->mk(), $d, [$this->kA])->id, 'hari' => 1, 'jam_mulai' => '07:30', 'ruangan_id' => $r1->id]);
        $manual->update(['is_terkunci' => true]);
        $awal = $manual->fresh()->only(['hari', 'jam_mulai', 'jam_selesai', 'ruangan_id']);

        // dosen yang sama dan kelas yang sama, hanya Senin dan satu ruangan: tidak boleh menimpa slot manual
        for ($i = 0; $i < 3; $i++) {
            $this->pen($this->mk(), $d, [$this->kA]);
        }
        $hasil = $this->layanan()->terapkan(['hari' => [1]]);

        $this->assertSame($awal, $manual->fresh()->only(['hari', 'jam_mulai', 'jam_selesai', 'ruangan_id']));
        $this->assertSame('manual', $manual->fresh()->sumber);
        $this->assertGreaterThan(0, $hasil['tersimpan']);
        $this->pastikanTanpaBentrok();
    }

    public function test_tidak_menyentuh_istirahat_dan_jeda_jumat_dan_jam_operasional(): void
    {
        $this->ruang('R1');
        $this->ruang('R2');
        for ($i = 0; $i < 14; $i++) {
            $this->pen($this->mk([2, 3][$i % 2]), $this->dosen(), [$i % 2 ? $this->kA : $this->kB]);
        }

        $this->layanan()->terapkan([]);

        $this->assertSame(14, Jadwal::count());
        foreach (Jadwal::all() as $j) {
            $mulai = $this->menit($j->jam_mulai);
            $selesai = $this->menit($j->jam_selesai);
            $this->assertGreaterThanOrEqual($this->menit('07:30'), $mulai);
            $this->assertLessThanOrEqual($this->menit('18:00'), $selesai);
            $this->assertFalse($mulai < $this->menit('13:00') && $selesai > $this->menit('12:30'), 'Menyentuh istirahat: ' . $j->jam_mulai);
            if ($j->hari === 5) {
                $this->assertFalse($mulai < $this->menit('13:00') && $selesai > $this->menit('11:30'), 'Menyentuh jeda Jumat');
            }
        }
        $this->pastikanTanpaBentrok();
    }

    public function test_dosen_tidak_bisa_dihormati(): void
    {
        $this->ruang('R1');
        $d = $this->dosen();
        foreach (range(1, 5) as $hari) {   // tidak bisa Senin-Jumat seharian
            KetersediaanDosen::create(['dosen_id' => $d->id, 'hari' => $hari, 'jam_mulai' => '07:00:00', 'jam_selesai' => '19:00:00', 'tipe' => 'tidak_bisa']);
        }
        $p = $this->pen($this->mk(), $d, [$this->kA]);

        $this->layanan()->terapkan([]);   // hindari_sabtu hanya preferensi: Sabtu satu-satunya pilihan

        $this->assertEquals(6, Jadwal::where('penugasan_id', $p->id)->value('hari'));
    }

    public function test_dosen_tidak_bisa_sepanjang_pekan_menjadi_gagal_dengan_alasan(): void
    {
        $this->ruang('R1');
        $d = $this->dosen();
        foreach (range(1, 6) as $hari) {
            KetersediaanDosen::create(['dosen_id' => $d->id, 'hari' => $hari, 'jam_mulai' => '07:00:00', 'jam_selesai' => '19:00:00', 'tipe' => 'tidak_bisa']);
        }
        $this->pen($this->mk(), $d, [$this->kA]);

        $hasil = $this->layanan()->terapkan([]);

        $this->assertSame(0, Jadwal::count());
        $this->assertCount(1, $hasil['gagal']);
        $this->assertStringContainsString('Tidak ada slot waktu yang valid', $hasil['gagal'][0]['alasan']);
    }

    public function test_ruangan_nonaktif_dan_tertutup_tidak_dipakai(): void
    {
        $mati = $this->ruang('AA0');
        $mati->update(['is_aktif' => false]);
        $tutup = $this->ruang('AA1');   // diurutkan lebih dulu daripada BUKA, jadi penutupan benar-benar diuji
        foreach (range(1, 6) as $hari) {
            KetersediaanRuangan::create(['ruangan_id' => $tutup->id, 'hari' => $hari, 'jam_mulai' => '07:00:00', 'jam_selesai' => '19:00:00', 'keterangan' => 'perbaikan']);
        }
        $buka = $this->ruang('BUKA');
        $this->pen($this->mk(), $this->dosen(), [$this->kA]);

        $this->layanan()->terapkan([]);

        $this->assertEquals($buka->id, Jadwal::firstOrFail()->ruangan_id);
    }

    public function test_dua_mk_agama_berbeda_boleh_bersamaan_pada_kelas_yang_sama(): void
    {
        foreach (['R1', 'R2', 'R3', 'R4'] as $kode) {
            $this->ruang($kode);
        }
        // 4 SKS = 200 menit: hanya muat 2 slot per hari. Empat MK agama pada kelas yang sama dalam satu hari
        // hanya mungkin bila MK beragama berbeda boleh berbagi waktu.
        foreach (['islam', 'protestan', 'katolik', 'hindu'] as $agama) {
            $this->pen($this->mk(4, 'kelas', $agama), $this->dosen(), [$this->kA]);
        }

        $hasil = $this->layanan()->terapkan(['hari' => [1]]);

        $this->assertSame(4, $hasil['tersimpan']);
        $this->pastikanTanpaBentrok();
    }

    public function test_mk_agama_sama_pada_kelas_yang_sama_tidak_boleh_bersamaan(): void
    {
        foreach (['R1', 'R2', 'R3'] as $kode) {
            $this->ruang($kode);
        }
        foreach (range(1, 3) as $i) {
            $this->pen($this->mk(4, 'kelas', 'islam'), $this->dosen(), [$this->kA]);
        }

        $hasil = $this->layanan()->terapkan(['hari' => [1]]);

        $this->assertSame(2, $hasil['tersimpan']);   // hanya 2 slot 200 menit pada satu hari
        $this->assertCount(1, $hasil['gagal']);
        $this->pastikanTanpaBentrok();
    }

    public function test_jenis_ruangan_dan_kapasitas_dipertimbangkan(): void
    {
        $biasa = $this->ruang('R1', 'kelas', 50);
        $lab = $this->ruang('LAB', 'lab', 40);
        $kecil = $this->ruang('KECIL', 'kelas', 10);
        $this->pen($this->mk(3, 'lab'), $this->dosen(), [$this->kA]);
        $this->pen($this->mk(3, 'kelas'), $this->dosen(), [$this->kB]);

        $this->layanan()->terapkan([]);

        $ruangLab = Jadwal::whereHas('mataKuliah', fn ($q) => $q->where('jenis_ruangan', 'lab'))->value('ruangan_id');
        $ruangBiasa = Jadwal::whereHas('mataKuliah', fn ($q) => $q->where('jenis_ruangan', 'kelas'))->value('ruangan_id');
        $this->assertEquals($lab->id, $ruangLab);
        $this->assertEquals($biasa->id, $ruangBiasa);   // KECIL (10) tidak muat 30 mahasiswa
        $this->assertNotSame($kecil->id, $ruangBiasa);
    }

    public function test_pelonggaran_kapasitas_menghasilkan_peringatan(): void
    {
        $this->ruang('KECIL', 'kelas', 10);
        $this->pen($this->mk(), $this->dosen(), [$this->kA]);   // 30 mahasiswa > 10

        $hasil = $this->layanan()->rancang([]);

        $this->assertSame(1, $hasil['metrik']['berhasil']);
        $this->assertNotEmpty(array_filter($hasil['peringatan'], fn ($w) => str_contains($w, 'kapasitas dilonggarkan')));
    }

    public function test_penugasan_tanpa_dosen_tetap_dijadwalkan_dengan_peringatan(): void
    {
        $this->ruang('R1');
        $this->pen($this->mk(), null, [$this->kA]);

        $hasil = $this->layanan()->terapkan([]);

        $this->assertSame(1, $hasil['tersimpan']);
        $this->assertNotEmpty(array_filter($hasil['peringatan'], fn ($w) => str_contains($w, 'belum memiliki dosen')));
    }

    // ---------- Kegagalan, cakupan, ulang ----------

    public function test_kekurangan_ruangan_menghasilkan_gagal_bukan_bentrok(): void
    {
        $this->ruang('R1');   // satu ruangan, satu hari: maksimal 4 slot 3 SKS
        for ($i = 0; $i < 7; $i++) {
            $this->pen($this->mk(3), $this->dosen(), [$this->kelas('X' . $i)]);
        }

        $hasil = $this->layanan()->terapkan(['hari' => [1], 'maks_mundur' => 200]);

        $this->assertLessThanOrEqual(4, $hasil['tersimpan']);
        $this->assertGreaterThanOrEqual(3, count($hasil['gagal']));
        $this->assertSame(7, $hasil['tersimpan'] + count($hasil['gagal']));
        $this->assertNotEmpty($hasil['gagal'][0]['alasan']);
        $this->pastikanTanpaBentrok();
    }

    public function test_cakupan_semester_dan_hari_dihormati(): void
    {
        $this->ruang('R1');
        $sem5 = Semester::firstOrCreate(['tahun_akademik_id' => $this->ta->id, 'angka' => 5], ['nama' => 'Semester 5'])->id;
        $k5 = Kelas::create(['semester_id' => $sem5, 'kode' => '5A', 'nama' => 'Informatika 5A', 'tipe' => 'reguler', 'jumlah_mhs' => 30]);
        $p3 = $this->pen($this->mk(), $this->dosen(), [$this->kA]);
        $p5 = $this->pen($this->mk(), $this->dosen(), [$k5]);

        $this->layanan()->terapkan(['semester' => [5], 'hari' => [2, 4]]);

        $this->assertSame(0, Jadwal::where('penugasan_id', $p3->id)->count());
        $this->assertContains((int) Jadwal::where('penugasan_id', $p5->id)->value('hari'), [2, 4]);
    }

    public function test_penugasan_yang_sudah_terjadwal_tidak_dijadwalkan_dua_kali(): void
    {
        $this->ruang('R1');
        $this->pen($this->mk(), $this->dosen(), [$this->kA]);

        $this->layanan()->terapkan([]);
        $kedua = $this->layanan()->terapkan([]);

        $this->assertSame(0, $kedua['tersimpan']);
        $this->assertSame(0, $kedua['metrik']['total']);
        $this->assertSame(1, Jadwal::count());
    }

    public function test_jadwal_ulang_hanya_mengganti_draft_otomatis_yang_tidak_terkunci(): void
    {
        $r = $this->ruang('R1');
        $this->ruang('R2');
        $pOto = $this->pen($this->mk(), $this->dosen(), [$this->kA]);
        $pKunci = $this->pen($this->mk(), $this->dosen(), [$this->kB]);
        $pManual = $this->pen($this->mk(), $this->dosen(), [$this->kA]);

        $this->layanan()->terapkan([]);
        $manual = Jadwal::where('penugasan_id', $pManual->id)->first();
        $manual->update(['sumber' => 'manual']);
        $kunci = Jadwal::where('penugasan_id', $pKunci->id)->first();
        $kunci->update(['is_terkunci' => true]);
        $idLama = Jadwal::where('penugasan_id', $pOto->id)->value('id');

        $hasil = $this->layanan()->terapkan(['jadwal_ulang' => true, 'seed' => 7]);

        $this->assertSame(1, $hasil['dihapus']);
        $this->assertSame(1, $hasil['tersimpan']);
        $this->assertNull(Jadwal::find($idLama));
        $this->assertNotNull(Jadwal::find($manual->id));
        $this->assertNotNull(Jadwal::find($kunci->id));
        $this->assertSame(3, Jadwal::count());
        $this->pastikanTanpaBentrok();
    }

    public function test_jadwal_berstatus_lanjut_tidak_diganti_saat_jadwal_ulang(): void
    {
        $this->ruang('R1');
        $p = $this->pen($this->mk(), $this->dosen(), [$this->kA]);
        $this->layanan()->terapkan([]);
        $j = Jadwal::firstOrFail();
        app(JadwalManualService::class)->ubahStatus($j, 'under_review');

        $hasil = $this->layanan()->terapkan(['jadwal_ulang' => true]);

        $this->assertSame(0, $hasil['dihapus']);
        $this->assertSame('under_review', $j->fresh()->status);
    }

    public function test_hanya_terverifikasi(): void
    {
        $this->ruang('R1');
        $ok = $this->pen($this->mk(), $this->dosen(), [$this->kA]);
        $ragu = $this->pen($this->mk(), $this->dosen(), [$this->kB]);
        $ragu->update(['status_verifikasi' => 'perlu_verifikasi']);

        $this->layanan()->terapkan(['hanya_terverifikasi' => true]);

        $this->assertSame(1, Jadwal::where('penugasan_id', $ok->id)->count());
        $this->assertSame(0, Jadwal::where('penugasan_id', $ragu->id)->count());
    }

    public function test_kelas_gabungan_menempati_semua_kelasnya(): void
    {
        $this->ruang('R1');
        $d = $this->dosen();
        $this->pen($this->mk(), $d, [$this->kA, $this->kB]);
        $this->pen($this->mk(), $this->dosen(), [$this->kB]);

        $this->layanan()->terapkan([]);

        $this->assertSame(2, Jadwal::count());
        $this->assertSame(2, Jadwal::whereHas('kelas', fn ($q) => $q->where('kelas.id', $this->kB->id))->count());
        $this->pastikanTanpaBentrok();
    }

    public function test_variasi_seed_tetap_menghasilkan_jadwal_valid(): void
    {
        $this->ruang('R1');
        $this->ruang('R2');
        $d = $this->dosen();
        foreach (range(1, 6) as $i) {
            $this->pen($this->mk(), $i % 2 ? $d : $this->dosen(), [$i % 3 ? $this->kA : $this->kB]);
        }

        foreach ([0, 1, 99] as $seed) {
            Jadwal::query()->delete();
            $hasil = $this->layanan()->terapkan(['seed' => $seed]);
            $this->assertSame(6, $hasil['tersimpan'], "seed $seed");
            $this->pastikanTanpaBentrok();
        }
    }

    public function test_aktivitas_dicatat(): void
    {
        $this->ruang('R1');
        $this->pen($this->mk(), $this->dosen(), [$this->kA]);

        $this->layanan()->terapkan([]);

        $this->assertDatabaseHas('activity_logs', ['aksi' => 'generate']);
    }

    // ---------- HTTP ----------

    public function test_halaman_dan_alur_pratinjau_lalu_terapkan(): void
    {
        $this->ruang('R1');
        $this->pen($this->mk(), $this->dosen(), [$this->kA]);

        $this->get(route('admin.otomatis.index'))->assertOk()->assertSee('Penjadwalan Otomatis')->assertSee('Lihat Pratinjau');

        $this->post(route('admin.otomatis.pratinjau'), ['hindari_sabtu' => 1, 'maks_detik' => 5])
            ->assertOk()->assertSee('Pratinjau Penjadwalan Otomatis')->assertSee('Terapkan sebagai Draft')->assertSee('MK 1');
        $this->assertSame(0, Jadwal::count());

        $this->post(route('admin.otomatis.terapkan'), ['hindari_sabtu' => 1, 'maks_detik' => 5])
            ->assertRedirect(route('admin.otomatis.index'))
            ->assertSessionHas('ringkasan', fn ($r) => $r['tersimpan'] === 1);
        $this->assertSame(1, Jadwal::count());

        $this->get(route('admin.otomatis.index'))->assertOk();
    }

    public function test_validasi_opsi(): void
    {
        $this->post(route('admin.otomatis.pratinjau'), ['hari' => [9]])->assertSessionHasErrors('hari.0');
        $this->post(route('admin.otomatis.pratinjau'), ['maks_detik' => 0])->assertSessionHasErrors('maks_detik');
        $this->post(route('admin.otomatis.terapkan'), ['semester' => [12]])->assertSessionHasErrors('semester.0');
        $this->assertSame(0, Jadwal::count());
    }

    public function test_pratinjau_tanpa_penugasan_menampilkan_pesan_kosong(): void
    {
        $this->post(route('admin.otomatis.pratinjau'), [])->assertOk()->assertSee('Tidak ada penugasan yang perlu dijadwalkan');
    }

    public function test_hanya_admin_yang_boleh_mengakses(): void
    {
        $dosen = User::create([
            'name' => 'DOSEN UJI', 'username' => 'dosen-uji', 'password' => 'rahasia123',
            'role_id' => Role::where('nama', 'dosen')->value('id'), 'is_aktif' => true,
        ]);

        $this->actingAs($dosen)->get(route('admin.otomatis.index'))->assertForbidden();
        $this->actingAs($dosen)->post(route('admin.otomatis.pratinjau'), [])->assertForbidden();
        $this->actingAs($dosen)->post(route('admin.otomatis.terapkan'), [])->assertForbidden();
    }
}
