<?php

namespace Tests\Feature\Tahap2;

use App\Models\ActivityLog;
use App\Models\Dosen;
use App\Models\Kelas;
use App\Models\Mahasiswa;
use App\Models\MataKuliah;
use App\Models\Penugasan;
use App\Models\Role;
use App\Models\Ruangan;
use App\Models\Semester;
use App\Models\TahunAkademik;
use App\Models\User;
use Database\Seeders\DataAwalPdfSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\TahunAkademikSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Pengujian Tahap 2: dashboard admin dan CRUD data master.
 * Berjalan di SQLite memori; tidak menyentuh database MariaDB/MySQL Anda.
 */
class DataMasterTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(RoleSeeder::class);

        $this->admin = User::create([
            'name' => 'ADMIN UJI', 'username' => 'admin-uji', 'password' => 'rahasia123',
            'role_id' => Role::where('nama', 'admin')->value('id'), 'is_aktif' => true,
        ]);
        $this->actingAs($this->admin);
    }

    private function semesterId(int $angka): int
    {
        $this->seed(TahunAkademikSeeder::class);

        return Semester::where('tahun_akademik_id', TahunAkademik::aktif()->id)->where('angka', $angka)->value('id');
    }

    // ---------- Akses dan dashboard ----------

    public function test_dashboard_admin_menampilkan_statistik(): void
    {
        $this->seed(TahunAkademikSeeder::class);

        $this->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Dashboard Administrator')
            ->assertSee('Jumlah Kelas per Semester')
            ->assertSee('2026/2027 Ganjil');
    }

    public function test_dosen_tidak_bisa_membuka_modul_admin(): void
    {
        $dosen = User::create([
            'name' => 'DOSEN UJI', 'username' => 'dosen-uji', 'password' => 'rahasia123',
            'role_id' => Role::where('nama', 'dosen')->value('id'), 'is_aktif' => true,
        ]);

        $this->actingAs($dosen)->get(route('admin.dosen.index'))->assertForbidden();
        $this->actingAs($dosen)->get(route('admin.kelas.index'))->assertForbidden();
    }

    public function test_semua_halaman_daftar_dan_formulir_tampil(): void
    {
        $this->seed(TahunAkademikSeeder::class);

        foreach (['tahun-akademik', 'semester', 'ruangan', 'dosen', 'mata-kuliah', 'kelas', 'mahasiswa'] as $modul) {
            $this->get(route("admin.$modul.index"))->assertOk();
            $this->get(route("admin.$modul.create"))->assertOk();
        }
    }

    // ---------- Tahun akademik ----------

    public function test_tahun_akademik_membuat_8_semester_dan_hanya_satu_yang_aktif(): void
    {
        $this->post(route('admin.tahun-akademik.store'), ['kode' => '2026/2027', 'periode' => 'ganjil', 'is_aktif' => 1])
            ->assertRedirect(route('admin.tahun-akademik.index'));
        $this->post(route('admin.tahun-akademik.store'), ['kode' => '2026/2027', 'periode' => 'genap', 'is_aktif' => 1]);

        $this->assertSame(16, Semester::count());
        $this->assertSame(1, TahunAkademik::where('is_aktif', true)->count());
        $this->assertSame('genap', TahunAkademik::aktif()->periode);
    }

    public function test_kode_tahun_akademik_harus_berurutan(): void
    {
        $this->post(route('admin.tahun-akademik.store'), ['kode' => '2026/2028', 'periode' => 'ganjil'])
            ->assertSessionHasErrors('kode');
        $this->post(route('admin.tahun-akademik.store'), ['kode' => '2026-2027', 'periode' => 'ganjil'])
            ->assertSessionHasErrors('kode');
        $this->assertSame(0, TahunAkademik::count());
    }

    public function test_tahun_akademik_aktif_tidak_bisa_dihapus(): void
    {
        $this->seed(TahunAkademikSeeder::class);
        $ta = TahunAkademik::aktif();

        $this->delete(route('admin.tahun-akademik.destroy', $ta))->assertSessionHas('error');
        $this->assertDatabaseHas('tahun_akademik', ['id' => $ta->id]);
    }

    public function test_aktifkan_memindahkan_status_aktif(): void
    {
        $this->seed(TahunAkademikSeeder::class);
        $lama = TahunAkademik::aktif();
        $baru = TahunAkademik::create(['kode' => '2026/2027', 'periode' => 'genap', 'is_aktif' => false]);

        $this->patch(route('admin.tahun-akademik.aktifkan', $baru))->assertRedirect();

        $this->assertTrue($baru->fresh()->is_aktif);
        $this->assertFalse($lama->fresh()->is_aktif);
    }

    // ---------- Semester ----------

    public function test_semester_unik_per_tahun_akademik_dan_tidak_bisa_dihapus_bila_punya_kelas(): void
    {
        $id = $this->semesterId(3);
        $semester = Semester::find($id);

        $this->post(route('admin.semester.store'), ['tahun_akademik_id' => $semester->tahun_akademik_id, 'angka' => 3, 'nama' => 'Dobel'])
            ->assertSessionHasErrors('angka');

        Kelas::create(['semester_id' => $id, 'kode' => '3A', 'nama' => 'Informatika 3A', 'tipe' => 'reguler']);
        $this->delete(route('admin.semester.destroy', $semester))->assertSessionHas('error');
        $this->assertDatabaseHas('semester', ['id' => $id]);
    }

    // ---------- Ruangan ----------

    public function test_kode_ruangan_dinormalisasi_dan_harus_unik(): void
    {
        $data = ['kode' => 'lab 3', 'nama' => 'Laboratorium 3', 'jenis' => 'lab', 'status_verifikasi' => 'terverifikasi', 'is_aktif' => 1];

        $this->post(route('admin.ruangan.store'), $data)->assertRedirect(route('admin.ruangan.index'));
        $this->assertDatabaseHas('ruangan', ['kode' => 'LAB3', 'jenis' => 'lab']);

        $this->post(route('admin.ruangan.store'), ['kode' => 'Lab3'] + $data)->assertSessionHasErrors('kode');
        $this->assertSame(1, Ruangan::count());
    }

    public function test_ruangan_bisa_diubah_diverifikasi_dan_dihapus(): void
    {
        $r = Ruangan::create(['kode' => 'B7', 'nama' => 'Ruang B7', 'jenis' => 'kelas', 'status_verifikasi' => 'perlu_verifikasi']);

        $this->patch(route('admin.ruangan.verifikasi', $r))->assertRedirect();
        $this->assertSame('terverifikasi', $r->fresh()->status_verifikasi);

        $this->put(route('admin.ruangan.update', $r), ['kode' => 'B7', 'nama' => 'Ruang B7 Baru', 'jenis' => 'kelas', 'kapasitas' => 40, 'status_verifikasi' => 'terverifikasi', 'is_aktif' => 0])
            ->assertRedirect(route('admin.ruangan.index'));
        $this->assertDatabaseHas('ruangan', ['id' => $r->id, 'nama' => 'Ruang B7 Baru', 'kapasitas' => 40, 'is_aktif' => 0]);

        $this->delete(route('admin.ruangan.destroy', $r))->assertRedirect(route('admin.ruangan.index'));
        $this->assertDatabaseMissing('ruangan', ['id' => $r->id]);
    }

    public function test_pencarian_dan_filter_ruangan(): void
    {
        Ruangan::create(['kode' => 'ZZ1', 'nama' => 'Ruang Zeta', 'jenis' => 'kelas']);
        Ruangan::create(['kode' => 'YY2', 'nama' => 'Ruang Ypsilon', 'jenis' => 'lab']);

        $this->get(route('admin.ruangan.index', ['q' => 'ZZ']))->assertSee('ZZ1')->assertDontSee('YY2');
        $this->get(route('admin.ruangan.index', ['jenis' => 'lab']))->assertSee('YY2')->assertDontSee('ZZ1');
    }

    public function test_daftar_ruangan_dipaginasi(): void
    {
        foreach (range(1, 25) as $n) {
            Ruangan::create(['kode' => 'R' . $n, 'nama' => 'Ruang ' . $n, 'jenis' => 'kelas']);
        }

        $this->get(route('admin.ruangan.index'))->assertOk()->assertSee('Berikutnya')->assertSee('dari 25 data');
    }

    // ---------- Dosen ----------

    public function test_dosen_dibuat_beserta_akun_login(): void
    {
        $this->post(route('admin.dosen.store'), [
            'nama_lengkap' => 'Xuysoezo, S.Pd., M.T.', 'nidn' => '1234567890', 'status_verifikasi' => 'terverifikasi',
            'buat_akun' => 1, 'password' => 'rahasia123',
        ])->assertRedirect(route('admin.dosen.index'));

        $dosen = Dosen::where('nama_kunci', 'xuysoezo')->firstOrFail();
        $akun  = User::where('username', '1234567890')->firstOrFail();

        $this->assertSame($akun->id, $dosen->user_id);
        $this->assertSame('dosen', $akun->role->nama);
        $this->assertTrue(Hash::check('rahasia123', $akun->password));
    }

    public function test_akun_dosen_membutuhkan_password(): void
    {
        $this->post(route('admin.dosen.store'), [
            'nama_lengkap' => 'Tanpa Password, S.Kom.', 'nidn' => '1111111111', 'status_verifikasi' => 'terverifikasi', 'buat_akun' => 1,
        ])->assertSessionHasErrors('password');

        $this->assertSame(0, Dosen::count());   // transaksi dibatalkan
        $this->assertSame(0, User::where('username', '1111111111')->count());
    }

    public function test_nama_dosen_kembar_ditolak(): void
    {
        $this->post(route('admin.dosen.store'), ['nama_lengkap' => 'Xuysoezo, S.Pd., M.T.', 'status_verifikasi' => 'terverifikasi']);
        $this->post(route('admin.dosen.store'), ['nama_lengkap' => 'Dr. Xuysoezo, M.T', 'status_verifikasi' => 'terverifikasi'])
            ->assertSessionHasErrors('nama_lengkap');

        $this->assertSame(1, Dosen::count());
    }

    public function test_dosen_yang_punya_penugasan_tidak_bisa_dihapus(): void
    {
        $this->seed(TahunAkademikSeeder::class);
        $dosen = Dosen::create(['nama_lengkap' => 'Eqxesattoye, S.Pd., M.Pd.', 'nama_kunci' => 'eqxesattoye']);
        $mk = MataKuliah::create(['nama' => 'Struktur Data', 'nama_kunci' => 'struktur data', 'sks' => 3]);
        Penugasan::create(['tahun_akademik_id' => TahunAkademik::aktif()->id, 'mata_kuliah_id' => $mk->id, 'dosen_id' => $dosen->id]);

        $this->delete(route('admin.dosen.destroy', $dosen))->assertSessionHas('error');
        $this->assertDatabaseHas('dosen', ['id' => $dosen->id]);
        $this->delete(route('admin.mata-kuliah.destroy', $mk))->assertSessionHas('error');
        $this->assertDatabaseHas('mata_kuliah', ['id' => $mk->id]);
    }

    public function test_menghapus_dosen_juga_menghapus_akunnya(): void
    {
        $this->post(route('admin.dosen.store'), [
            'nama_lengkap' => 'Heyu Ero, S.Pd., M.Pd.', 'nidn' => '2222222222', 'status_verifikasi' => 'terverifikasi',
            'buat_akun' => 1, 'password' => 'rahasia123',
        ]);
        $dosen = Dosen::firstOrFail();

        $this->delete(route('admin.dosen.destroy', $dosen))->assertRedirect(route('admin.dosen.index'));

        $this->assertSame(0, Dosen::count());
        $this->assertSame(0, User::where('username', '2222222222')->count());
    }

    // ---------- Mata kuliah ----------

    public function test_mata_kuliah_unik_berdasarkan_nama_dan_sks(): void
    {
        $data = ['nama' => 'Struktur Data', 'sks' => 3, 'jenis_ruangan' => 'kelas', 'status_verifikasi' => 'terverifikasi', 'wajib' => 1];

        $this->post(route('admin.mata-kuliah.store'), $data)->assertRedirect(route('admin.mata-kuliah.index'));
        $this->post(route('admin.mata-kuliah.store'), ['nama' => 'struktur  data'] + $data)->assertSessionHasErrors('nama');
        $this->post(route('admin.mata-kuliah.store'), ['sks' => 2] + $data)->assertSessionHasNoErrors();

        $this->assertSame(2, MataKuliah::count());
    }

    public function test_sks_mata_kuliah_dibatasi(): void
    {
        $this->post(route('admin.mata-kuliah.store'), ['nama' => 'X', 'sks' => 9, 'jenis_ruangan' => 'kelas', 'status_verifikasi' => 'terverifikasi'])
            ->assertSessionHasErrors('sks');
    }

    // ---------- Kelas ----------

    public function test_kelas_dibuat_dan_kode_unik_per_semester(): void
    {
        $id = $this->semesterId(3);
        $data = ['semester_id' => $id, 'kode' => '3A', 'nama' => 'Informatika 3A', 'tipe' => 'reguler', 'status_verifikasi' => 'terverifikasi'];

        $this->post(route('admin.kelas.store'), $data)->assertRedirect(route('admin.kelas.index'));
        $this->post(route('admin.kelas.store'), $data)->assertSessionHasErrors('kode');

        $this->assertSame(1, Kelas::count());
    }

    public function test_kelas_konsentrasi_wajib_memilih_konsentrasi(): void
    {
        $id = $this->semesterId(5);
        $data = ['semester_id' => $id, 'kode' => '5 JAR 1', 'nama' => '5 JAR 1', 'tipe' => 'konsentrasi', 'status_verifikasi' => 'terverifikasi'];

        $this->post(route('admin.kelas.store'), $data)->assertSessionHasErrors('konsentrasi');
        $this->post(route('admin.kelas.store'), $data + ['konsentrasi' => 'JAR', 'kelompok' => 1])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('kelas', ['kode' => '5 JAR 1', 'konsentrasi' => 'JAR', 'kelompok' => 1]);
    }

    public function test_kelas_yang_punya_mahasiswa_tidak_bisa_dihapus(): void
    {
        $id = $this->semesterId(1);
        $kelas = Kelas::create(['semester_id' => $id, 'kode' => '1A', 'nama' => 'Infor. 1A', 'tipe' => 'reguler']);
        Mahasiswa::create(['nim' => '2026000001', 'nama' => 'Mahasiswa Uji', 'kelas_id' => $kelas->id]);

        $this->delete(route('admin.kelas.destroy', $kelas))->assertSessionHas('error');
        $this->assertDatabaseHas('kelas', ['id' => $kelas->id]);
    }

    // ---------- Mahasiswa ----------

    public function test_mahasiswa_dibuat_dengan_akun_dan_kelas_tambahan(): void
    {
        $id = $this->semesterId(3);
        $k1 = Kelas::create(['semester_id' => $id, 'kode' => '3A', 'nama' => 'Informatika 3A', 'tipe' => 'reguler']);
        $k2 = Kelas::create(['semester_id' => $id, 'kode' => '3B', 'nama' => 'Informatika 3B', 'tipe' => 'reguler']);

        $this->post(route('admin.mahasiswa.store'), [
            'nim' => '2023001001', 'nama' => 'Mahasiswa Uji', 'jenis_kelamin' => 'P', 'kelas_id' => $k1->id, 'agama' => 'islam', 'angkatan' => 2023,
            'kelas_tambahan' => [$k2->id, $k1->id],   // kelas utama otomatis dibuang dari kelas tambahan
            'buat_akun' => 1, 'password' => 'rahasia123',
        ])->assertRedirect(route('admin.mahasiswa.index'));

        $mhs = Mahasiswa::where('nim', '2023001001')->firstOrFail();
        $this->assertSame('P', $mhs->jenis_kelamin);
        $this->assertSame([$k2->id], $mhs->kelasTambahan()->pluck('kelas.id')->all());
        $this->assertSame('mahasiswa', $mhs->user->role->nama);
        $this->assertSame('2023001001', $mhs->user->username);
        $this->assertEqualsCanonicalizing([$k1->id, $k2->id], $mhs->idKelasDiizinkan());
    }

    public function test_jenis_kelamin_mahasiswa_wajib_dan_terbatas(): void
    {
        $this->get(route('admin.mahasiswa.create'))->assertOk()->assertSee('Jenis kelamin')->assertSee('Perempuan');

        $this->post(route('admin.mahasiswa.store'), ['nim' => '2023009001', 'nama' => 'Tanpa JK'])->assertSessionHasErrors('jenis_kelamin');
        $this->post(route('admin.mahasiswa.store'), ['nim' => '2023009001', 'nama' => 'JK Salah', 'jenis_kelamin' => 'X'])->assertSessionHasErrors('jenis_kelamin');
        $this->assertDatabaseMissing('mahasiswa', ['nim' => '2023009001']);
    }

    public function test_nim_harus_unik_dan_berupa_angka(): void
    {
        Mahasiswa::create(['nim' => '2023001001', 'nama' => 'Sudah Ada']);

        $this->post(route('admin.mahasiswa.store'), ['nim' => '2023001001', 'nama' => 'Kembar'])->assertSessionHasErrors('nim');
        $this->post(route('admin.mahasiswa.store'), ['nim' => 'ABC123', 'nama' => 'Huruf'])->assertSessionHasErrors('nim');
    }

    public function test_mengubah_mahasiswa_tanpa_kolom_status_tidak_menonaktifkan_akun(): void
    {
        $this->post(route('admin.mahasiswa.store'), ['nim' => '2023001002', 'nama' => 'Aktif', 'jenis_kelamin' => 'L', 'buat_akun' => 1, 'password' => 'rahasia123']);
        $mhs = Mahasiswa::where('nim', '2023001002')->firstOrFail();

        $this->put(route('admin.mahasiswa.update', $mhs), ['nim' => '2023001002', 'nama' => 'Aktif Diubah', 'jenis_kelamin' => 'L'])->assertSessionHasNoErrors();

        $this->assertTrue($mhs->user->fresh()->is_aktif);
        $this->assertSame('Aktif Diubah', $mhs->fresh()->nama);
    }

    // ---------- Riwayat aktivitas ----------

    public function test_perubahan_data_tercatat_di_riwayat_aktivitas(): void
    {
        $this->post(route('admin.ruangan.store'), ['kode' => 'H1', 'nama' => 'Ruang H1', 'jenis' => 'kelas', 'status_verifikasi' => 'terverifikasi', 'is_aktif' => 1]);
        $r = Ruangan::where('kode', 'H1')->firstOrFail();
        $this->put(route('admin.ruangan.update', $r), ['kode' => 'H1', 'nama' => 'Ruang H1 Baru', 'jenis' => 'kelas', 'status_verifikasi' => 'terverifikasi', 'is_aktif' => 1]);

        $this->assertDatabaseHas('activity_logs', ['aksi' => 'tambah', 'user_id' => $this->admin->id]);
        $ubah = ActivityLog::where('aksi', 'ubah')->firstOrFail();
        $this->assertSame(['nama' => 'Ruang H1'], $ubah->data_lama);
        $this->assertSame(['nama' => 'Ruang H1 Baru'], $ubah->data_baru);
    }

    // ---------- Seeder data awal PDF ----------

    public function test_seeder_data_awal_pdf_lengkap_bertanda_verifikasi_dan_idempoten(): void
    {
        $this->seed(TahunAkademikSeeder::class);

        $this->seed(DataAwalPdfSeeder::class);
        $this->seed(DataAwalPdfSeeder::class);   // dijalankan dua kali: tidak boleh menggandakan

        $this->assertSame(39, Ruangan::count());
        $this->assertSame(92, MataKuliah::count());
        $this->assertSame(97, Dosen::count());
        $this->assertSame(110, Kelas::count());

        $this->assertSame(0, Ruangan::where('status_verifikasi', 'terverifikasi')->count());
        $this->assertSame(0, MataKuliah::where('status_verifikasi', 'terverifikasi')->count());
        $this->assertSame(0, Dosen::where('status_verifikasi', 'terverifikasi')->count());
        $this->assertSame(0, Kelas::where('status_verifikasi', 'terverifikasi')->count());

        // Pasangan nama mirip ditandai, bukan digabung diam-diam
        $this->assertStringContainsString('Dugaan duplikat', Dosen::where('nama_kunci', 'nikf riuto eyhako')->value('catatan'));
        $this->assertSame(0, Dosen::whereNotNull('nidn')->count());   // PDF tidak memuat NIDN dosen biasa
        $this->assertSame(0, \App\Models\Mahasiswa::count());          // tidak ada data mahasiswa dari PDF
    }
}
