<?php

namespace Tests\Feature\Tahap6;

use App\Models\Dosen;
use App\Models\Jadwal;
use App\Models\Kelas;
use App\Models\Mahasiswa;
use App\Models\MataKuliah;
use App\Models\Pengumuman;
use App\Models\Penugasan;
use App\Models\Role;
use App\Models\Ruangan;
use App\Models\Semester;
use App\Models\SimulasiJadwal;
use App\Models\TahunAkademik;
use App\Models\User;
use App\Services\JadwalPenggunaService;
use Carbon\Carbon;
use Database\Seeders\RoleSeeder;
use Database\Seeders\TahunAkademikSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Pengujian Tahap 6: dashboard dan jadwal dosen/mahasiswa, pengumuman, isolasi data. */
class DashboardPenggunaTest extends TestCase
{
    use RefreshDatabase;

    private TahunAkademik $ta;
    private Kelas $kA;
    private Kelas $kB;
    private Kelas $kC;
    private Ruangan $ruang;
    private Dosen $dosen;
    private Dosen $dosenLain;
    private User $userDosen;
    private User $userMhs;
    private Mahasiswa $mhs;
    private int $nomor = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(RoleSeeder::class);
        $this->seed(TahunAkademikSeeder::class);

        $this->ta = TahunAkademik::aktif();
        $sem = Semester::where('tahun_akademik_id', $this->ta->id)->where('angka', 3)->value('id');
        $this->kA = $this->kelas($sem, '3A');
        $this->kB = $this->kelas($sem, '3B');
        $this->kC = $this->kelas($sem, '3C');
        $this->ruang = Ruangan::create(['kode' => 'R1', 'nama' => 'Ruang R1', 'jenis' => 'kelas', 'kapasitas' => 50]);

        $this->userDosen = $this->akun('dosen', 'dosen-uji');
        $this->dosen = Dosen::create(['user_id' => $this->userDosen->id, 'nama_lengkap' => 'Dosen Uji, S.Kom.', 'nama_kunci' => 'dosen uji']);
        $this->dosenLain = Dosen::create(['nama_lengkap' => 'Dosen Lain, S.Kom.', 'nama_kunci' => 'dosen lain']);

        $this->userMhs = $this->akun('mahasiswa', '2025001');
        $this->mhs = Mahasiswa::create(['user_id' => $this->userMhs->id, 'nim' => '2025001', 'nama' => 'Mahasiswa Uji', 'kelas_id' => $this->kA->id, 'agama' => 'islam', 'angkatan' => 2025]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    // ---------- pembantu ----------

    private function kelas(int $sem, string $kode): Kelas
    {
        return Kelas::create(['semester_id' => $sem, 'kode' => $kode, 'nama' => "Informatika $kode", 'tipe' => 'reguler', 'jumlah_mhs' => 30]);
    }

    private function akun(string $peran, string $username): User
    {
        return User::create([
            'name' => strtoupper($username), 'username' => $username, 'password' => 'rahasia123',
            'role_id' => Role::where('nama', $peran)->value('id'), 'is_aktif' => true,
        ]);
    }

    /** Jadwal langsung ke database. $kelas boleh satu Kelas atau daftar Kelas. */
    private function sisip(string $nama, Dosen $dosen, $kelas, int $hari = 1, string $mulai = '07:30:00', string $selesai = '10:00:00', string $status = 'published', int $sks = 3, ?string $agama = null, ?SimulasiJadwal $sim = null, ?TahunAkademik $ta = null): Jadwal
    {
        $ta ??= $this->ta;
        $mk = MataKuliah::create(['nama' => $nama, 'nama_kunci' => strtolower($nama) . ++$this->nomor, 'sks' => $sks, 'agama_khusus' => $agama]);
        $p = Penugasan::create(['tahun_akademik_id' => $ta->id, 'mata_kuliah_id' => $mk->id, 'dosen_id' => $dosen->id]);
        $daftarKelas = is_array($kelas) ? $kelas : [$kelas];
        $p->kelas()->sync(array_map(fn ($k) => $k->id, $daftarKelas));

        $j = Jadwal::create([
            'tahun_akademik_id' => $ta->id, 'penugasan_id' => $p->id, 'mata_kuliah_id' => $mk->id, 'dosen_id' => $dosen->id,
            'ruangan_id' => $this->ruang->id, 'hari' => $hari, 'jam_mulai' => $mulai, 'jam_selesai' => $selesai,
            'status' => $status, 'sumber' => 'manual', 'simulasi_id' => $sim?->id,
        ]);
        $j->kelas()->sync(array_map(fn ($k) => $k->id, $daftarKelas));

        return $j;
    }

    private function umumkan(string $judul, string $target = 'semua', $terbit = 'lalu', ?Kelas $kelas = null): Pengumuman
    {
        return Pengumuman::create([
            'judul' => $judul, 'isi' => "Isi $judul", 'jenis' => 'informasi', 'target' => $target, 'kelas_id' => $kelas?->id,
            'dipublikasikan_pada' => match ($terbit) { 'lalu' => now()->subDay(), 'depan' => now()->addDay(), default => null },
        ]);
    }

    // ---------- dosen ----------

    public function test_dosen_hanya_melihat_jadwal_published_miliknya_pada_periode_aktif(): void
    {
        $this->sisip('Algoritma Terbit', $this->dosen, $this->kA);
        $this->sisip('Materi Draft', $this->dosen, $this->kA, 2, status: 'draft');
        $this->sisip('Materi Review', $this->dosen, $this->kA, 3, status: 'under_review');
        $this->sisip('Materi Disetujui', $this->dosen, $this->kA, 3, status: 'approved');
        $this->sisip('Milik Dosen Lain', $this->dosenLain, $this->kA, 4);
        $sim = SimulasiJadwal::create(['tahun_akademik_id' => $this->ta->id, 'nama' => 'Sim', 'cakupan' => 'semua', 'status' => 'draft']);
        $this->sisip('Dari Simulasi', $this->dosen, $this->kA, 5, sim: $sim);
        $genap = TahunAkademik::create(['kode' => '2026/2027', 'periode' => 'genap', 'is_aktif' => false]);
        $this->sisip('Periode Lain', $this->dosen, $this->kA, 6, ta: $genap);

        $this->actingAs($this->userDosen)->get(route('dosen.jadwal.index'))
            ->assertOk()->assertSee('Algoritma Terbit')
            ->assertDontSee('Materi Draft')->assertDontSee('Materi Review')->assertDontSee('Materi Disetujui')
            ->assertDontSee('Milik Dosen Lain')->assertDontSee('Dari Simulasi')->assertDontSee('Periode Lain');

        $this->actingAs($this->userDosen)->get(route('dosen.dashboard'))
            ->assertOk()->assertViewHas('ringkasan', fn ($r) => $r['sesi'] === 1);
    }

    public function test_dosen_lain_tidak_melihat_jadwal_dosen_ini(): void
    {
        $this->sisip('Rahasia Dosen Uji', $this->dosen, $this->kA);
        $akunLain = $this->akun('dosen', 'dosen-lain');
        $this->dosenLain->update(['user_id' => $akunLain->id]);

        $this->actingAs($akunLain)->get(route('dosen.jadwal.index'))->assertOk()->assertDontSee('Rahasia Dosen Uji');
        $this->actingAs($akunLain)->get(route('dosen.dashboard'))->assertOk()->assertViewHas('ringkasan', fn ($r) => $r['sesi'] === 0);
    }

    public function test_ringkasan_dosen_menghitung_sesi_sks_hari_dan_mata_kuliah(): void
    {
        $this->sisip('MK Tiga SKS', $this->dosen, $this->kA, 1, sks: 3);
        $this->sisip('MK Dua SKS', $this->dosen, $this->kB, 2, '07:30:00', '09:10:00', sks: 2);

        $this->actingAs($this->userDosen)->get(route('dosen.dashboard'))
            ->assertViewHas('ringkasan', fn ($r) => $r === ['sesi' => 2, 'sks' => 5, 'hari' => 2, 'mk' => 2]);
    }

    public function test_dosen_tanpa_data_dosen_melihat_pemberitahuan_bukan_galat(): void
    {
        $akun = $this->akun('dosen', 'dosen-tanpa-data');

        $this->actingAs($akun)->get(route('dosen.dashboard'))->assertOk()->assertSee('belum ditautkan ke data dosen');
        $this->actingAs($akun)->get(route('dosen.jadwal.index'))->assertOk()->assertSee('belum ditautkan');
        $this->actingAs($akun)->get(route('dosen.pengumuman.index'))->assertOk();
    }

    public function test_dosen_dapat_menyaring_menurut_hari(): void
    {
        $this->sisip('Kuliah Senin', $this->dosen, $this->kA, 1);
        $this->sisip('Kuliah Rabu', $this->dosen, $this->kB, 3);

        $this->actingAs($this->userDosen)->get(route('dosen.jadwal.index', ['hari' => 3]))
            ->assertSee('Kuliah Rabu')->assertDontSee('Kuliah Senin');
        $this->actingAs($this->userDosen)->get(route('dosen.jadwal.index', ['hari' => 99]))
            ->assertSee('Kuliah Rabu')->assertSee('Kuliah Senin');   // nilai tidak valid diabaikan
    }

    public function test_jadwal_hari_ini_dan_berikutnya_pada_dashboard_dosen(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-07 08:00:00'));   // Senin
        $this->sisip('Sudah Lewat', $this->dosen, $this->kA, 1, '07:30:00', '08:00:00', sks: 1);
        $nanti = $this->sisip('Segera Mulai', $this->dosen, $this->kB, 1, '10:00:00', '12:30:00');
        $this->sisip('Besok Pagi', $this->dosen, $this->kC, 2);

        $this->actingAs($this->userDosen)->get(route('dosen.dashboard'))
            ->assertOk()
            ->assertViewHas('hariIni', fn ($h) => $h->count() === 2)
            ->assertViewHas('berikutnya', fn ($b) => $b['hari_ini'] === true && $b['jadwal']->id === $nanti->id)
            ->assertSee('Segera Mulai');
    }

    // ---------- layanan: sesi berikutnya ----------

    private function sesi(int $hari, string $mulai): Jadwal
    {
        return Jadwal::make(['hari' => $hari, 'jam_mulai' => $mulai, 'jam_selesai' => '23:00:00']);
    }

    public function test_sesi_berikutnya_hari_ini_lalu_hari_lain_lalu_pekan_depan(): void
    {
        $layanan = app(JadwalPenggunaService::class);
        $senin730 = $this->sesi(1, '07:30:00');
        $senin1000 = $this->sesi(1, '10:00:00');
        $selasa = $this->sesi(2, '07:30:00');
        $semua = collect([$senin730, $senin1000, $selasa]);

        $a = $layanan->berikutnya($semua, Carbon::parse('2026-12-07 09:00:00'));   // Senin 09.00
        $this->assertSame($senin1000, $a['jadwal']);
        $this->assertTrue($a['hari_ini']);

        $b = $layanan->berikutnya($semua, Carbon::parse('2026-12-07 11:00:00'));   // Senin 11.00
        $this->assertSame($selasa, $b['jadwal']);
        $this->assertFalse($b['hari_ini']);

        $c = $layanan->berikutnya($semua, Carbon::parse('2026-12-13 12:00:00'));   // Minggu
        $this->assertSame($senin730, $c['jadwal']);
        $this->assertFalse($c['hari_ini']);

        $d = $layanan->berikutnya(collect([$senin730]), Carbon::parse('2026-12-07 09:00:00'));   // hanya sesi yang sudah lewat
        $this->assertSame($senin730, $d['jadwal']);
        $this->assertFalse($d['hari_ini']);

        $this->assertNull($layanan->berikutnya(collect(), Carbon::parse('2026-12-07 09:00:00')));
    }

    public function test_hari_ini_kosong_pada_hari_minggu(): void
    {
        $layanan = app(JadwalPenggunaService::class);

        $this->assertTrue($layanan->hariIni(collect([$this->sesi(1, '07:30:00')]), Carbon::parse('2026-12-13 08:00:00'))->isEmpty());
    }

    // ---------- mahasiswa ----------

    public function test_mahasiswa_melihat_kelas_sendiri_dan_kelas_tambahan_saja(): void
    {
        $this->mhs->kelasTambahan()->attach($this->kC->id);
        $this->sisip('Kelas Sendiri', $this->dosen, $this->kA);
        $this->sisip('Kelas Tambahan', $this->dosen, $this->kC, 2);
        $this->sisip('Kelas Orang Lain', $this->dosen, $this->kB, 3);
        $this->sisip('Masih Draft', $this->dosen, $this->kA, 4, status: 'draft');

        $this->actingAs($this->userMhs)->get(route('mahasiswa.jadwal.index'))
            ->assertOk()->assertSee('Kelas Sendiri')->assertSee('Kelas Tambahan')
            ->assertDontSee('Kelas Orang Lain')->assertDontSee('Masih Draft');
    }

    public function test_jadwal_gabungan_tampil_bagi_semua_kelas_yang_tergabung(): void
    {
        $this->sisip('Kuliah Gabungan', $this->dosen, [$this->kA, $this->kB]);

        $this->actingAs($this->userMhs)->get(route('mahasiswa.jadwal.index'))->assertSee('Kuliah Gabungan');
    }

    public function test_mata_kuliah_agama_mengikuti_agama_pada_profil(): void
    {
        $this->sisip('Pemrograman Umum', $this->dosen, $this->kA, 1);
        $this->sisip('Pendidikan Agama Islam', $this->dosen, $this->kA, 2, agama: 'islam');
        $this->sisip('Pendidikan Agama Kristen', $this->dosen, $this->kA, 3, agama: 'protestan');

        $this->actingAs($this->userMhs)->get(route('mahasiswa.jadwal.index'))
            ->assertSee('Pemrograman Umum')->assertSee('Pendidikan Agama Islam')->assertDontSee('Pendidikan Agama Kristen');

        $this->mhs->update(['agama' => 'protestan']);
        $this->userMhs->unsetRelations();   // relasi mahasiswa sudah ter-cache dari permintaan pertama
        $this->actingAs($this->userMhs)->get(route('mahasiswa.jadwal.index'))
            ->assertSee('Pendidikan Agama Kristen')->assertDontSee('Pendidikan Agama Islam');
    }

    public function test_tanpa_agama_yang_dikenali_mata_kuliah_agama_disembunyikan_dengan_pemberitahuan(): void
    {
        $this->sisip('Pemrograman Umum', $this->dosen, $this->kA, 1);
        $this->sisip('Pendidikan Agama Islam', $this->dosen, $this->kA, 2, agama: 'islam');

        foreach ([null, 'lainnya'] as $agama) {
            $this->mhs->update(['agama' => $agama]);
            $this->userMhs->unsetRelations();
            $this->actingAs($this->userMhs)->get(route('mahasiswa.jadwal.index'))
                ->assertSee('Pemrograman Umum')->assertDontSee('Pendidikan Agama Islam')->assertSee('Agama pada profil Anda belum diisi');
        }
    }

    public function test_mahasiswa_tanpa_kelas_dan_tanpa_data_mendapat_pemberitahuan(): void
    {
        $this->sisip('Tidak Boleh Tampil', $this->dosen, $this->kA);
        $this->mhs->update(['kelas_id' => null]);

        $this->actingAs($this->userMhs)->get(route('mahasiswa.dashboard'))
            ->assertOk()->assertSee('belum ditempatkan pada sebuah kelas')->assertDontSee('Tidak Boleh Tampil');
        $this->actingAs($this->userMhs)->get(route('mahasiswa.jadwal.index'))->assertOk()->assertDontSee('Tidak Boleh Tampil');

        $akun = $this->akun('mahasiswa', '2025999');
        $this->actingAs($akun)->get(route('mahasiswa.dashboard'))->assertOk()->assertSee('belum ditautkan ke data mahasiswa');
        $this->actingAs($akun)->get(route('mahasiswa.jadwal.index'))->assertOk();
        $this->actingAs($akun)->get(route('mahasiswa.pengumuman.index'))->assertOk();
    }

    public function test_dashboard_mahasiswa_menampilkan_identitas_dan_ringkasan(): void
    {
        $this->sisip('MK Satu', $this->dosen, $this->kA, 1, sks: 3);
        $this->sisip('MK Dua', $this->dosen, $this->kA, 3, '07:30:00', '09:10:00', sks: 2);

        $this->actingAs($this->userMhs)->get(route('mahasiswa.dashboard'))
            ->assertOk()->assertSee('Mahasiswa Uji')->assertSee('2025001')->assertSee('Kelas 3A')
            ->assertViewHas('ringkasan', fn ($r) => $r === ['sesi' => 2, 'sks' => 5, 'hari' => 2, 'mk' => 2]);
    }

    public function test_dashboard_mahasiswa_menampilkan_dosen_pengampu_di_jadwal(): void
    {
        $this->sisip('Basis Data', $this->dosen, $this->kA);

        $this->actingAs($this->userMhs)->get(route('mahasiswa.jadwal.index'))->assertSee('Dosen Uji, S.Kom.')->assertSee('Ruang R1');
    }

    // ---------- pengumuman ----------

    public function test_pengumuman_untuk_dosen(): void
    {
        $this->umumkan('Untuk Semua');
        $this->umumkan('Khusus Dosen', 'dosen');
        $this->umumkan('Khusus Mahasiswa', 'mahasiswa');
        $this->umumkan('Khusus Kelas 3A', 'kelas', 'lalu', $this->kA);
        $this->umumkan('Belum Terbit', 'semua', 'draft');
        $this->umumkan('Terbit Besok', 'semua', 'depan');

        $this->actingAs($this->userDosen)->get(route('dosen.pengumuman.index'))
            ->assertOk()->assertSee('Untuk Semua')->assertSee('Khusus Dosen')
            ->assertDontSee('Khusus Mahasiswa')->assertDontSee('Khusus Kelas 3A')->assertDontSee('Belum Terbit')->assertDontSee('Terbit Besok');
    }

    public function test_pengumuman_untuk_mahasiswa(): void
    {
        $this->mhs->kelasTambahan()->attach($this->kC->id);
        $this->umumkan('Untuk Semua');
        $this->umumkan('Khusus Mahasiswa', 'mahasiswa');
        $this->umumkan('Khusus Dosen', 'dosen');
        $this->umumkan('Kelas Saya 3A', 'kelas', 'lalu', $this->kA);
        $this->umumkan('Kelas Tambahan 3C', 'kelas', 'lalu', $this->kC);
        $this->umumkan('Kelas Lain 3B', 'kelas', 'lalu', $this->kB);
        $this->umumkan('Belum Terbit', 'semua', 'draft');

        $this->actingAs($this->userMhs)->get(route('mahasiswa.pengumuman.index'))
            ->assertOk()->assertSee('Untuk Semua')->assertSee('Khusus Mahasiswa')->assertSee('Kelas Saya 3A')->assertSee('Kelas Tambahan 3C')
            ->assertDontSee('Khusus Dosen')->assertDontSee('Kelas Lain 3B')->assertDontSee('Belum Terbit');
    }

    public function test_dashboard_hanya_menampilkan_tiga_pengumuman_terbaru(): void
    {
        foreach (range(1, 5) as $i) {
            Pengumuman::create(['judul' => "Info $i", 'isi' => 'x', 'jenis' => 'informasi', 'target' => 'semua', 'dipublikasikan_pada' => now()->subDays(10 - $i)]);
        }

        $this->actingAs($this->userDosen)->get(route('dosen.dashboard'))
            ->assertViewHas('pengumuman', fn ($p) => $p->pluck('judul')->all() === ['Info 5', 'Info 4', 'Info 3']);
    }

    // ---------- akses ----------

    public function test_semua_halaman_pengguna_tampil_dengan_data(): void
    {
        $this->sisip('Pemrograman Web', $this->dosen, $this->kA);
        $this->umumkan('Selamat Datang');

        foreach (['dosen.dashboard', 'dosen.jadwal.index', 'dosen.pengumuman.index'] as $rute) {
            $this->actingAs($this->userDosen)->get(route($rute))->assertOk();
        }
        foreach (['mahasiswa.dashboard', 'mahasiswa.jadwal.index', 'mahasiswa.pengumuman.index'] as $rute) {
            $this->actingAs($this->userMhs)->get(route($rute))->assertOk();
        }
        $this->actingAs($this->userDosen)->get(route('dosen.dashboard'))->assertSee(route('dosen.jadwal.index'), false);
        $this->actingAs($this->userMhs)->get(route('mahasiswa.dashboard'))->assertSee(route('mahasiswa.jadwal.index'), false);
    }

    public function test_pembatasan_akses_antar_peran(): void
    {
        foreach (['dosen.dashboard', 'dosen.jadwal.index', 'dosen.pengumuman.index'] as $rute) {
            $this->actingAs($this->userMhs)->get(route($rute))->assertForbidden();
            $this->actingAs($this->akun('admin', 'admin-' . $rute))->get(route($rute))->assertForbidden();
        }
        foreach (['mahasiswa.dashboard', 'mahasiswa.jadwal.index', 'mahasiswa.pengumuman.index'] as $rute) {
            $this->actingAs($this->userDosen)->get(route($rute))->assertForbidden();
        }
    }

    public function test_tamu_diarahkan_ke_halaman_masuk(): void
    {
        foreach (['dosen.jadwal.index', 'dosen.pengumuman.index', 'mahasiswa.jadwal.index', 'mahasiswa.pengumuman.index'] as $rute) {
            $this->get(route($rute))->assertRedirect('/login');
        }
    }
}