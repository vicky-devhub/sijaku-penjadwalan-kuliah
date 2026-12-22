<?php

namespace Tests\Feature\Tahap3;

use App\Exceptions\JadwalTidakValidException;
use App\Models\Dosen;
use App\Models\Jadwal;
use App\Models\Kelas;
use App\Models\KetersediaanDosen;
use App\Models\MataKuliah;
use App\Models\Penugasan;
use App\Models\Role;
use App\Models\Ruangan;
use App\Models\Semester;
use App\Models\TahunAkademik;
use App\Models\User;
use App\Services\ConflictDetectionService;
use App\Services\JadwalManualService;
use Database\Seeders\RoleSeeder;
use Database\Seeders\TahunAkademikSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Pengujian Tahap 3: penugasan, penjadwalan manual, deteksi bentrok, status, kunci, kalender.
 * Berjalan di SQLite memori.
 */
class PenjadwalanManualTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private TahunAkademik $ta;
    private Kelas $kA;
    private Kelas $kB;
    private MataKuliah $mk3;
    private MataKuliah $mk2;
    private MataKuliah $mkLab;
    private Dosen $d1;
    private Dosen $d2;
    private Ruangan $r1;
    private Ruangan $r2;
    private Ruangan $lab;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(RoleSeeder::class);
        $this->seed(TahunAkademikSeeder::class);

        $this->admin = User::create([
            'name' => 'ADMIN UJI', 'username' => 'admin-uji', 'password' => 'rahasia123',
            'role_id' => Role::where('nama', 'admin')->value('id'), 'is_aktif' => true,
        ]);
        $this->actingAs($this->admin);

        $this->ta = TahunAkademik::aktif();
        $sem = Semester::where('tahun_akademik_id', $this->ta->id)->where('angka', 3)->value('id');
        $this->kA = Kelas::create(['semester_id' => $sem, 'kode' => '3A', 'nama' => 'Informatika 3A', 'tipe' => 'reguler', 'jumlah_mhs' => 30]);
        $this->kB = Kelas::create(['semester_id' => $sem, 'kode' => '3B', 'nama' => 'Informatika 3B', 'tipe' => 'reguler', 'jumlah_mhs' => 30]);

        $this->mk3   = MataKuliah::create(['nama' => 'Struktur Data', 'nama_kunci' => 'struktur data', 'sks' => 3]);
        $this->mk2   = MataKuliah::create(['nama' => 'Etika Profesi', 'nama_kunci' => 'etika profesi', 'sks' => 2]);
        $this->mkLab = MataKuliah::create(['nama' => 'Jaringan Komputer', 'nama_kunci' => 'jaringan komputer', 'sks' => 3, 'jenis_ruangan' => 'lab']);

        $this->d1 = Dosen::create(['nama_lengkap' => 'Dosen Satu, S.Kom.', 'nama_kunci' => 'dosen satu']);
        $this->d2 = Dosen::create(['nama_lengkap' => 'Dosen Dua, S.Kom.', 'nama_kunci' => 'dosen dua']);

        $this->r1  = Ruangan::create(['kode' => 'R1', 'nama' => 'Ruang R1', 'jenis' => 'kelas', 'kapasitas' => 50]);
        $this->r2  = Ruangan::create(['kode' => 'R2', 'nama' => 'Ruang R2', 'jenis' => 'kelas', 'kapasitas' => 50]);
        $this->lab = Ruangan::create(['kode' => 'LAB1', 'nama' => 'Laboratorium 1', 'jenis' => 'lab', 'kapasitas' => 40]);
    }

    private function pen(MataKuliah $mk, ?Dosen $dosen, array $kelas): Penugasan
    {
        $p = Penugasan::create(['tahun_akademik_id' => $this->ta->id, 'mata_kuliah_id' => $mk->id, 'dosen_id' => $dosen?->id]);
        $p->kelas()->sync(array_map(fn ($k) => $k->id, $kelas));

        return $p;
    }

    private function layanan(): JadwalManualService
    {
        return app(JadwalManualService::class);
    }

    private function simpan(Penugasan $p, int $hari, string $mulai, Ruangan $r, bool $abaikan = false): Jadwal
    {
        return $this->layanan()->simpan(['penugasan_id' => $p->id, 'hari' => $hari, 'jam_mulai' => $mulai, 'ruangan_id' => $r->id], null, $abaikan);
    }

    /** Jalankan penyimpanan, kembalikan daftar jenis bentrok (kosong bila berhasil). */
    private function jenisBentrok(callable $aksi): array
    {
        try {
            $aksi();
        } catch (JadwalTidakValidException $e) {
            return collect($e->hasil['bentrok'])->pluck('jenis')->all();
        }

        return [];
    }

    // ---------- Durasi ----------

    public function test_jam_selesai_dihitung_dari_sks(): void
    {
        $j3 = $this->simpan($this->pen($this->mk3, $this->d1, [$this->kA]), 1, '07:30', $this->r1);
        $j2 = $this->simpan($this->pen($this->mk2, $this->d2, [$this->kB]), 1, '07:30', $this->r2);

        $this->assertSame('10:00:00', $j3->jam_selesai);   // 3 SKS = 150 menit
        $this->assertSame('09:10:00', $j2->jam_selesai);   // 2 SKS = 100 menit
        $this->assertSame('draft', $j3->status);
        $this->assertSame('manual', $j3->sumber);
        $this->assertSame([$this->kA->id], $j3->kelas()->pluck('kelas.id')->all());
    }

    public function test_sks_khusus_pada_penugasan_dipakai(): void
    {
        $p = $this->pen($this->mk3, $this->d1, [$this->kA]);
        $p->update(['sks_override' => 2]);

        $this->assertSame('09:10:00', $this->simpan($p, 2, '07:30', $this->r1)->jam_selesai);
    }

    // ---------- Bentrok ----------

    public function test_bentrok_dosen_ditolak(): void
    {
        $this->simpan($this->pen($this->mk3, $this->d1, [$this->kA]), 1, '07:30', $this->r1);
        $p2 = $this->pen($this->mk2, $this->d1, [$this->kB]);

        $this->assertSame(['dosen'], $this->jenisBentrok(fn () => $this->simpan($p2, 1, '08:20', $this->r2)));
        $this->assertSame(1, Jadwal::count());
    }

    public function test_bentrok_ruangan_ditolak(): void
    {
        $this->simpan($this->pen($this->mk3, $this->d1, [$this->kA]), 1, '07:30', $this->r1);
        $p2 = $this->pen($this->mk2, $this->d2, [$this->kB]);

        $this->assertSame(['ruangan'], $this->jenisBentrok(fn () => $this->simpan($p2, 1, '09:10', $this->r1)));
    }

    public function test_bentrok_kelas_ditolak(): void
    {
        $this->simpan($this->pen($this->mk3, $this->d1, [$this->kA]), 1, '07:30', $this->r1);
        $p2 = $this->pen($this->mk2, $this->d2, [$this->kA, $this->kB]);   // salah satu kelasnya sama

        $this->assertSame(['kelas'], $this->jenisBentrok(fn () => $this->simpan($p2, 1, '09:10', $this->r2)));
    }

    public function test_jam_yang_bersambung_bukan_bentrok(): void
    {
        $this->simpan($this->pen($this->mk3, $this->d1, [$this->kA]), 1, '07:30', $this->r1);   // selesai 10.00
        $j = $this->simpan($this->pen($this->mk2, $this->d1, [$this->kA]), 1, '10:00', $this->r1);   // mulai 10.00

        $this->assertSame('11:40:00', $j->jam_selesai);
        $this->assertSame(2, Jadwal::count());
    }

    public function test_hari_berbeda_tidak_bentrok(): void
    {
        $this->simpan($this->pen($this->mk3, $this->d1, [$this->kA]), 1, '07:30', $this->r1);
        $this->simpan($this->pen($this->mk2, $this->d1, [$this->kA]), 2, '07:30', $this->r1);

        $this->assertSame(2, Jadwal::count());
    }

    public function test_dua_mata_kuliah_agama_berbeda_boleh_bersamaan_pada_kelas_yang_sama(): void
    {
        $islam = MataKuliah::create(['nama' => 'Agama Islam', 'nama_kunci' => 'agama islam', 'sks' => 3, 'agama_khusus' => 'islam']);
        $kristen = MataKuliah::create(['nama' => 'Agama Protestan', 'nama_kunci' => 'agama protestan', 'sks' => 3, 'agama_khusus' => 'protestan']);
        $islam2 = MataKuliah::create(['nama' => 'Agama Islam Lanjut', 'nama_kunci' => 'agama islam lanjut', 'sks' => 3, 'agama_khusus' => 'islam']);

        $this->simpan($this->pen($islam, $this->d1, [$this->kA]), 1, '07:30', $this->r1);
        $this->simpan($this->pen($kristen, $this->d2, [$this->kA]), 1, '07:30', $this->r2);   // agama berbeda: boleh
        $this->assertSame(2, Jadwal::count());

        $dosen3 = Dosen::create(['nama_lengkap' => 'Dosen Tiga', 'nama_kunci' => 'dosen tiga']);
        $ruang3 = Ruangan::create(['kode' => 'R3', 'nama' => 'R3', 'jenis' => 'kelas']);
        $p = $this->pen($islam2, $dosen3, [$this->kA]);   // agama sama dengan yang sudah ada: bentrok kelas
        $this->assertSame(['kelas'], $this->jenisBentrok(fn () => $this->simpan($p, 1, '07:30', $ruang3)));
    }

    public function test_jadwal_arsip_dan_revisi_tidak_ikut_dihitung(): void
    {
        $lama = $this->simpan($this->pen($this->mk3, $this->d1, [$this->kA]), 1, '07:30', $this->r1);
        $lama->update(['status' => 'archived']);

        $baru = $this->simpan($this->pen($this->mk2, $this->d1, [$this->kA]), 1, '07:30', $this->r1);
        $this->assertSame('draft', $baru->status);
    }

    // ---------- Aturan lain ----------

    public function test_ruangan_nonaktif_ditolak(): void
    {
        $this->r2->update(['is_aktif' => false]);
        $p = $this->pen($this->mk3, $this->d1, [$this->kA]);

        $this->assertSame(['ruangan_nonaktif'], $this->jenisBentrok(fn () => $this->simpan($p, 1, '07:30', $this->r2)));
    }

    public function test_dosen_yang_tidak_bisa_ditolak(): void
    {
        KetersediaanDosen::create(['dosen_id' => $this->d1->id, 'hari' => 1, 'jam_mulai' => '07:00:00', 'jam_selesai' => '09:00:00', 'tipe' => 'tidak_bisa', 'keterangan' => 'rapat']);
        $p = $this->pen($this->mk3, $this->d1, [$this->kA]);

        $this->assertSame(['ketersediaan_dosen'], $this->jenisBentrok(fn () => $this->simpan($p, 1, '07:30', $this->r1)));
        $this->simpan($p, 2, '07:30', $this->r1);   // hari lain tidak masalah
        $this->assertSame(1, Jadwal::count());
    }

    public function test_penugasan_yang_sudah_terjadwal_ditolak(): void
    {
        $p = $this->pen($this->mk3, $this->d1, [$this->kA]);
        $this->simpan($p, 1, '07:30', $this->r1);

        $this->assertSame(['penugasan'], $this->jenisBentrok(fn () => $this->simpan($p, 3, '07:30', $this->r2)));
    }

    public function test_istirahat_menjadi_peringatan_yang_perlu_konfirmasi(): void
    {
        $p = $this->pen($this->mk3, $this->d1, [$this->kA]);   // 10.50 + 150 menit = 13.20, memotong istirahat 12.30-13.00

        try {
            $this->simpan($p, 1, '10:50', $this->r1);
            $this->fail('Seharusnya meminta konfirmasi.');
        } catch (JadwalTidakValidException $e) {
            $this->assertTrue($e->perluKonfirmasi);
            $this->assertSame(['istirahat'], collect($e->hasil['peringatan'])->pluck('jenis')->all());
        }
        $this->assertSame(0, Jadwal::count());

        $this->simpan($p, 1, '10:50', $this->r1, abaikan: true);
        $this->assertSame(1, Jadwal::count());
    }

    public function test_jeda_jumat_dan_jam_operasional_menjadi_peringatan(): void
    {
        $p = $this->pen($this->mk3, $this->d1, [$this->kA]);

        $hasil = $this->layanan()->periksa(['penugasan_id' => $p->id, 'hari' => 5, 'jam_mulai' => '10:00', 'ruangan_id' => $this->r1->id]);
        $this->assertContains('jumat', array_column($hasil['peringatan'], 'jenis'));

        $hasil = $this->layanan()->periksa(['penugasan_id' => $p->id, 'hari' => 1, 'jam_mulai' => '17:00', 'ruangan_id' => $this->r1->id]);
        $this->assertContains('jam_operasional', array_column($hasil['peringatan'], 'jenis'));
        $this->assertSame([], $hasil['bentrok']);
    }

    public function test_jenis_ruangan_dan_kapasitas_menjadi_peringatan(): void
    {
        $this->kA->update(['jumlah_mhs' => 60]);
        $p = $this->pen($this->mkLab, $this->d1, [$this->kA]);

        $hasil = $this->layanan()->periksa(['penugasan_id' => $p->id, 'hari' => 1, 'jam_mulai' => '07:30', 'ruangan_id' => $this->r1->id]);
        $jenis = array_column($hasil['peringatan'], 'jenis');
        $this->assertContains('jenis_ruangan', $jenis);
        $this->assertContains('kapasitas', $jenis);

        $hasilLab = $this->layanan()->periksa(['penugasan_id' => $p->id, 'hari' => 1, 'jam_mulai' => '07:30', 'ruangan_id' => $this->lab->id]);
        $this->assertNotContains('jenis_ruangan', array_column($hasilLab['peringatan'], 'jenis'));
        $this->assertContains('kapasitas', array_column($hasilLab['peringatan'], 'jenis'));   // 60 > 40
    }

    public function test_penugasan_tanpa_dosen_diberi_peringatan(): void
    {
        $p = $this->pen($this->mk3, null, [$this->kA]);

        $hasil = $this->layanan()->periksa(['penugasan_id' => $p->id, 'hari' => 1, 'jam_mulai' => '07:30', 'ruangan_id' => $this->r1->id]);
        $this->assertContains('dosen', array_column($hasil['peringatan'], 'jenis'));
    }

    // ---------- Ubah, kunci, hapus, status ----------

    public function test_ubah_jadwal_mengabaikan_dirinya_sendiri_dan_menaikkan_versi(): void
    {
        $j = $this->simpan($this->pen($this->mk3, $this->d1, [$this->kA]), 1, '07:30', $this->r1);

        $baru = $this->layanan()->simpan(['penugasan_id' => $j->penugasan_id, 'hari' => 1, 'jam_mulai' => '08:20', 'ruangan_id' => $this->r1->id], $j);   // tumpang tindih dengan slot lamanya sendiri

        $this->assertSame('10:50:00', $baru->jam_selesai);
        $this->assertSame(2, $baru->versi);
        $this->assertSame(1, Jadwal::count());
    }

    public function test_jadwal_terkunci_tidak_bisa_diubah_atau_dihapus(): void
    {
        $j = $this->simpan($this->pen($this->mk3, $this->d1, [$this->kA]), 1, '07:30', $this->r1);
        $this->layanan()->kunci($j, true);

        $this->assertNotEmpty($this->jenisBentrok(fn () => $this->layanan()->hapus($j)));
        $this->assertNotEmpty($this->jenisBentrok(fn () => $this->layanan()->simpan(['penugasan_id' => $j->penugasan_id, 'hari' => 2, 'jam_mulai' => '07:30', 'ruangan_id' => $this->r1->id], $j)));
        $this->assertSame(1, Jadwal::count());

        $this->layanan()->kunci($j, false);
        $this->layanan()->hapus($j->fresh());
        $this->assertSame(0, Jadwal::count());
    }

    public function test_alur_status_harus_berurutan(): void
    {
        $j = $this->simpan($this->pen($this->mk3, $this->d1, [$this->kA]), 1, '07:30', $this->r1);

        $this->assertNotEmpty($this->jenisBentrok(fn () => $this->layanan()->ubahStatus($j, 'published')));   // melompat

        foreach (['under_review', 'approved', 'published'] as $status) {
            $j = $this->layanan()->ubahStatus($j->fresh(), $status, true);   // approved hanya lewat pengajuan (10D)
        }
        $this->assertSame('published', $j->status);

        // Jadwal terpublikasi tidak bisa diedit atau dihapus; harus ditarik ke draft
        $this->assertNotEmpty($this->jenisBentrok(fn () => $this->layanan()->hapus($j->fresh())));
        $j = $this->layanan()->ubahStatus($j->fresh(), 'draft');
        $this->assertSame('draft', $j->status);
        $this->assertSame(2, $j->versi);
    }

    public function test_jadwal_bentrok_tidak_boleh_disetujui(): void
    {
        $j = $this->simpan($this->pen($this->mk3, $this->d1, [$this->kA]), 1, '07:30', $this->r1);

        // Jadwal ke-2 disisipkan langsung ke database (melewati layanan) sehingga bentrok dosen
        $p2 = $this->pen($this->mk2, $this->d1, [$this->kB]);
        $j2 = Jadwal::create([
            'tahun_akademik_id' => $this->ta->id, 'penugasan_id' => $p2->id, 'mata_kuliah_id' => $this->mk2->id, 'dosen_id' => $this->d1->id,
            'ruangan_id' => $this->r2->id, 'hari' => 1, 'jam_mulai' => '08:20:00', 'jam_selesai' => '10:00:00', 'status' => 'draft',
        ]);
        $j2->kelas()->sync([$this->kB->id]);

        $j = $this->layanan()->ubahStatus($j, 'under_review');
        $this->assertNotEmpty($this->jenisBentrok(fn () => $this->layanan()->ubahStatus($j->fresh(), 'approved', true)));
        $this->assertSame('under_review', $j->fresh()->status);
    }

    public function test_pindai_semua_menemukan_bentrok(): void
    {
        $this->simpan($this->pen($this->mk3, $this->d1, [$this->kA]), 1, '07:30', $this->r1);
        $p2 = $this->pen($this->mk2, $this->d1, [$this->kA]);
        $j2 = Jadwal::create([
            'tahun_akademik_id' => $this->ta->id, 'penugasan_id' => $p2->id, 'mata_kuliah_id' => $this->mk2->id, 'dosen_id' => $this->d1->id,
            'ruangan_id' => $this->r1->id, 'hari' => 1, 'jam_mulai' => '09:00:00', 'jam_selesai' => '10:40:00', 'status' => 'draft',
        ]);
        $j2->kelas()->sync([$this->kA->id]);

        $jenis = collect(app(ConflictDetectionService::class)->pindaiSemua($this->ta->id))->pluck('jenis')->sort()->values()->all();

        $this->assertSame(['dosen', 'kelas', 'ruangan'], $jenis);
    }

    // ---------- HTTP: penugasan ----------

    public function test_penugasan_dibuat_lewat_formulir(): void
    {
        $this->post(route('admin.penugasan.store'), [
            'tahun_akademik_id' => $this->ta->id, 'mata_kuliah_id' => $this->mk3->id, 'dosen_id' => $this->d1->id,
            'kelas_ids' => [$this->kA->id, $this->kB->id], 'status_verifikasi' => 'terverifikasi',
        ])->assertRedirect(route('admin.penugasan.index'));

        $p = Penugasan::firstOrFail();
        $this->assertEqualsCanonicalizing([$this->kA->id, $this->kB->id], $p->kelas()->pluck('kelas.id')->all());

        // himpunan kelas yang sama untuk mata kuliah yang sama ditolak
        $this->post(route('admin.penugasan.store'), [
            'tahun_akademik_id' => $this->ta->id, 'mata_kuliah_id' => $this->mk3->id, 'dosen_id' => $this->d2->id,
            'kelas_ids' => [$this->kB->id, $this->kA->id], 'status_verifikasi' => 'terverifikasi',
        ])->assertSessionHasErrors('mata_kuliah_id');
        $this->assertSame(1, Penugasan::count());
    }

    public function test_penugasan_wajib_punya_kelas_dan_kelas_harus_satu_periode(): void
    {
        $this->post(route('admin.penugasan.store'), ['tahun_akademik_id' => $this->ta->id, 'mata_kuliah_id' => $this->mk3->id, 'status_verifikasi' => 'terverifikasi'])
            ->assertSessionHasErrors('kelas_ids');

        $genap = TahunAkademik::create(['kode' => '2026/2027', 'periode' => 'genap', 'is_aktif' => false]);
        $sem = Semester::create(['tahun_akademik_id' => $genap->id, 'angka' => 2, 'nama' => 'Semester 2']);
        $kelasLain = Kelas::create(['semester_id' => $sem->id, 'kode' => '2A', 'nama' => 'Informatika 2A', 'tipe' => 'reguler']);

        $this->post(route('admin.penugasan.store'), [
            'tahun_akademik_id' => $this->ta->id, 'mata_kuliah_id' => $this->mk3->id, 'kelas_ids' => [$kelasLain->id], 'status_verifikasi' => 'terverifikasi',
        ])->assertSessionHasErrors('kelas_ids');
        $this->assertSame(0, Penugasan::count());
    }

    public function test_penugasan_yang_sudah_dijadwalkan_dikunci_dari_perubahan_inti(): void
    {
        $p = $this->pen($this->mk3, $this->d1, [$this->kA]);
        $this->simpan($p, 1, '07:30', $this->r1);

        $dasar = ['tahun_akademik_id' => $this->ta->id, 'mata_kuliah_id' => $this->mk3->id, 'dosen_id' => $this->d1->id, 'kelas_ids' => [$this->kA->id], 'status_verifikasi' => 'terverifikasi'];

        $this->put(route('admin.penugasan.update', $p), ['dosen_id' => $this->d2->id] + $dasar)->assertSessionHasErrors('mata_kuliah_id');
        $this->put(route('admin.penugasan.update', $p), ['catatan' => 'hanya catatan'] + $dasar)->assertSessionHasNoErrors();
        $this->assertSame('hanya catatan', $p->fresh()->catatan);

        $this->delete(route('admin.penugasan.destroy', $p))->assertSessionHas('error');
        $this->assertSame(1, Penugasan::count());
    }

    public function test_penugasan_tanpa_jadwal_bisa_dihapus(): void
    {
        $p = $this->pen($this->mk3, $this->d1, [$this->kA]);

        $this->delete(route('admin.penugasan.destroy', $p))->assertRedirect(route('admin.penugasan.index'));
        $this->assertSame(0, Penugasan::count());
    }

    // ---------- HTTP: jadwal ----------

    public function test_semua_halaman_tahap_3_tampil(): void
    {
        $p = $this->pen($this->mk3, $this->d1, [$this->kA]);

        foreach (['admin.penugasan.index', 'admin.penugasan.create', 'admin.jadwal.index', 'admin.jadwal.create', 'admin.kalender.index', 'admin.bentrok.index'] as $rute) {
            $this->get(route($rute))->assertOk();
        }
        $this->get(route('admin.penugasan.edit', $p))->assertOk();
        $this->get(route('admin.jadwal.create', ['penugasan_id' => $p->id]))->assertOk()->assertSee('Struktur Data');
    }

    public function test_jadwal_disimpan_lewat_formulir(): void
    {
        $p = $this->pen($this->mk3, $this->d1, [$this->kA]);

        $this->post(route('admin.jadwal.store'), ['penugasan_id' => $p->id, 'hari' => 3, 'jam_mulai' => '07:30', 'ruangan_id' => $this->r1->id])
            ->assertRedirect(route('admin.jadwal.index'))->assertSessionHasNoErrors();

        $this->assertDatabaseHas('jadwal', ['penugasan_id' => $p->id, 'hari' => 3, 'jam_mulai' => '07:30:00', 'jam_selesai' => '10:00:00', 'status' => 'draft']);
        $this->get(route('admin.jadwal.index'))->assertOk()->assertSee('Struktur Data')->assertSee('Rabu')->assertSee('07:30-10:00');
        $this->assertDatabaseHas('activity_logs', ['aksi' => 'tambah']);
    }

    public function test_jadwal_bentrok_ditolak_dengan_rincian(): void
    {
        $this->simpan($this->pen($this->mk3, $this->d1, [$this->kA]), 1, '07:30', $this->r1);
        $p2 = $this->pen($this->mk2, $this->d1, [$this->kB]);

        $respons = $this->from(route('admin.jadwal.create'))
            ->post(route('admin.jadwal.store'), ['penugasan_id' => $p2->id, 'hari' => 1, 'jam_mulai' => '08:20', 'ruangan_id' => $this->r2->id]);

        $respons->assertRedirect(route('admin.jadwal.create'))->assertSessionHasErrors('jadwal');
        $respons->assertSessionHas('hasil_cek', fn ($h) => $h['bentrok'][0]['jenis'] === 'dosen');
        $this->assertSame(1, Jadwal::count());
    }

    public function test_peringatan_perlu_dicentang_lalu_boleh_disimpan(): void
    {
        $p = $this->pen($this->mk3, $this->d1, [$this->kA]);
        $data = ['penugasan_id' => $p->id, 'hari' => 1, 'jam_mulai' => '10:50', 'ruangan_id' => $this->r1->id];

        $this->post(route('admin.jadwal.store'), $data)->assertSessionHasErrors('jadwal');
        $this->assertSame(0, Jadwal::count());

        $this->post(route('admin.jadwal.store'), $data + ['abaikan_peringatan' => 1])->assertSessionHasNoErrors();
        $this->assertSame(1, Jadwal::count());
    }

    public function test_endpoint_cek_mengembalikan_hasil_json(): void
    {
        $this->simpan($this->pen($this->mk3, $this->d1, [$this->kA]), 1, '07:30', $this->r1);
        $p2 = $this->pen($this->mk2, $this->d2, [$this->kB]);

        $this->postJson(route('admin.jadwal.cek'), ['penugasan_id' => $p2->id, 'hari' => 1, 'jam_mulai' => '08:20', 'ruangan_id' => $this->r1->id])
            ->assertOk()
            ->assertJsonPath('jam_selesai', '10:00')
            ->assertJsonPath('bentrok.0.jenis', 'ruangan');

        $this->postJson(route('admin.jadwal.cek'), ['penugasan_id' => $p2->id, 'hari' => 4, 'jam_mulai' => '07:30', 'ruangan_id' => $this->r1->id])
            ->assertOk()->assertJsonPath('bentrok', []);

        $this->postJson(route('admin.jadwal.cek'), ['penugasan_id' => $p2->id, 'hari' => 9, 'jam_mulai' => 'abc'])->assertStatus(422);
    }

    public function test_ubah_kunci_status_dan_hapus_lewat_http(): void
    {
        $j = $this->simpan($this->pen($this->mk3, $this->d1, [$this->kA]), 1, '07:30', $this->r1);

        $this->put(route('admin.jadwal.update', $j), ['hari' => 2, 'jam_mulai' => '09:10', 'ruangan_id' => $this->r2->id])
            ->assertRedirect(route('admin.jadwal.index'));
        $this->assertDatabaseHas('jadwal', ['id' => $j->id, 'hari' => 2, 'jam_mulai' => '09:10:00', 'ruangan_id' => $this->r2->id]);

        $this->patch(route('admin.jadwal.kunci', $j))->assertSessionHas('success');
        $this->assertTrue($j->fresh()->is_terkunci);
        $this->delete(route('admin.jadwal.destroy', $j))->assertSessionHas('error');

        $this->patch(route('admin.jadwal.kunci', $j));
        $this->patch(route('admin.jadwal.status', $j), ['status' => 'published'])->assertSessionHas('error');
        $this->patch(route('admin.jadwal.status', $j), ['status' => 'under_review'])->assertSessionHas('success');
        $this->assertSame('under_review', $j->fresh()->status);

        $this->delete(route('admin.jadwal.destroy', $j))->assertRedirect(route('admin.jadwal.index'));
        $this->assertSame(0, Jadwal::count());
    }

    public function test_filter_daftar_jadwal(): void
    {
        $this->simpan($this->pen($this->mk3, $this->d1, [$this->kA]), 1, '07:30', $this->r1);
        $this->simpan($this->pen($this->mk2, $this->d2, [$this->kB]), 2, '07:30', $this->r2);

        $this->get(route('admin.jadwal.index', ['hari' => 2]))->assertSee('Etika Profesi')->assertDontSee('Struktur Data');
        $this->get(route('admin.jadwal.index', ['dosen_id' => $this->d1->id]))->assertSee('Struktur Data')->assertDontSee('Etika Profesi');
        $this->get(route('admin.jadwal.index', ['q' => 'etika']))->assertSee('Etika Profesi')->assertDontSee('Struktur Data');
    }

    public function test_kalender_dan_halaman_bentrok(): void
    {
        $this->simpan($this->pen($this->mk3, $this->d1, [$this->kA]), 1, '07:30', $this->r1);

        $this->get(route('admin.kalender.index'))->assertOk()->assertSee('Pilih kelas, dosen, atau ruangan');
        $this->get(route('admin.kalender.index', ['kelas_id' => $this->kA->id]))->assertOk()->assertSee('Struktur Data')->assertSee('07:30-10:00');
        $this->get(route('admin.kalender.index', ['kelas_id' => $this->kB->id]))->assertOk()->assertDontSee('Struktur Data');

        $this->get(route('admin.bentrok.index'))->assertOk()->assertSee('Tidak ditemukan bentrok');
    }

    public function test_dosen_tidak_bisa_membuka_menu_penjadwalan(): void
    {
        $dosen = User::create([
            'name' => 'DOSEN UJI', 'username' => 'dosen-uji', 'password' => 'rahasia123',
            'role_id' => Role::where('nama', 'dosen')->value('id'), 'is_aktif' => true,
        ]);

        foreach (['admin.penugasan.index', 'admin.jadwal.index', 'admin.kalender.index', 'admin.bentrok.index'] as $rute) {
            $this->actingAs($dosen)->get(route($rute))->assertForbidden();
        }
        $this->actingAs($dosen)->postJson(route('admin.jadwal.cek'), [])->assertForbidden();
    }
}
