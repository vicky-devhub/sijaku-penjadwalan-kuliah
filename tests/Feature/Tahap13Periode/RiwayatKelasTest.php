<?php

namespace Tests\Feature\Tahap13Periode;

use App\Models\Dosen;
use App\Models\Jadwal;
use App\Models\Kelas;
use App\Models\Mahasiswa;
use App\Models\MataKuliah;
use App\Models\Penugasan;
use App\Models\Role;
use App\Models\Ruangan;
use App\Models\Semester;
use App\Models\TahunAkademik;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Database\Seeders\TahunAkademikSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Riwayat kelas per periode, pemilih periode (mahasiswa dan dosen), dan pindah kelas massal. */
class RiwayatKelasTest extends TestCase
{
    use RefreshDatabase;

    private TahunAkademik $lama;
    private TahunAkademik $baru;
    private Kelas $kLama;
    private Kelas $kBaru;
    private Kelas $kBaruLain;
    private Ruangan $ruang;
    private Dosen $dosen;
    private User $userDosen;
    private User $userMhs;
    private User $admin;
    private Mahasiswa $mhs;
    private int $nomor = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(RoleSeeder::class);
        $this->seed(TahunAkademikSeeder::class);

        $this->lama = TahunAkademik::aktif();
        $this->baru = TahunAkademik::create(['kode' => '2098/2099', 'periode' => 'ganjil', 'is_aktif' => false]);

        $semLama = Semester::where('tahun_akademik_id', $this->lama->id)->where('angka', 3)->value('id');
        $semBaru = Semester::create(['tahun_akademik_id' => $this->baru->id, 'angka' => 5, 'nama' => 'Semester 5'])->id;
        $this->kLama = $this->kelas($semLama, '3A');
        $this->kBaru = $this->kelas($semBaru, '5A');
        $this->kBaruLain = $this->kelas($semBaru, '5B');
        $this->ruang = Ruangan::create(['kode' => 'R1', 'nama' => 'Ruang R1', 'jenis' => 'kelas', 'kapasitas' => 50]);

        $this->admin = $this->akun('admin', 'admin-uji');
        $this->userDosen = $this->akun('dosen', 'dosen-uji');
        $this->dosen = Dosen::create(['user_id' => $this->userDosen->id, 'nama_lengkap' => 'Dosen Uji, S.Kom.', 'nama_kunci' => 'dosen uji']);
        $this->userMhs = $this->akun('mahasiswa', '2025001');
        $this->mhs = Mahasiswa::create(['user_id' => $this->userMhs->id, 'nim' => '2025001', 'nama' => 'Mahasiswa Uji', 'kelas_id' => $this->kLama->id, 'agama' => 'islam']);
        $this->mhs->sinkronRiwayatKelas();
    }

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

    private function sisip(string $nama, Kelas $kelas, TahunAkademik $ta, int $hari = 1): Jadwal
    {
        $mk = MataKuliah::create(['nama' => $nama, 'nama_kunci' => strtolower($nama) . ++$this->nomor, 'sks' => 3]);
        $p = Penugasan::create(['tahun_akademik_id' => $ta->id, 'mata_kuliah_id' => $mk->id, 'dosen_id' => $this->dosen->id]);
        $p->kelas()->sync([$kelas->id]);
        $j = Jadwal::create([
            'tahun_akademik_id' => $ta->id, 'penugasan_id' => $p->id, 'mata_kuliah_id' => $mk->id, 'dosen_id' => $this->dosen->id,
            'ruangan_id' => $this->ruang->id, 'hari' => $hari, 'jam_mulai' => '07:30:00', 'jam_selesai' => '10:00:00',
            'status' => 'published', 'sumber' => 'manual',
        ]);
        $j->kelas()->sync([$kelas->id]);

        return $j;
    }

    /** Periode baru dimulai: diaktifkan dan kelas mahasiswa dipindah ke kelas periode baru. */
    private function mulaiPeriodeBaru(): void
    {
        TahunAkademik::where('id', $this->lama->id)->update(['is_aktif' => false]);
        $this->baru->update(['is_aktif' => true]);
        $this->mhs->update(['kelas_id' => $this->kBaru->id]);
        $this->mhs->sinkronRiwayatKelas();
    }

    // ---------- riwayat ----------

    public function test_riwayat_kelas_lama_tetap_ada_setelah_kelas_diganti_ke_periode_baru(): void
    {
        $this->mulaiPeriodeBaru();

        $this->assertEqualsCanonicalizing(
            [$this->kLama->id, $this->kBaru->id],
            $this->mhs->riwayatKelas()->pluck('kelas_id')->all()
        );
        $this->assertSame([$this->kLama->id], $this->mhs->idKelasPeriode($this->lama));
        $this->assertSame([$this->kBaru->id], $this->mhs->idKelasPeriode($this->baru));
    }

    public function test_koreksi_kelas_pada_periode_yang_sama_menggantikan_catatan_bukan_menambah(): void
    {
        $this->mhs->update(['kelas_id' => $this->kBaru->id]);
        $this->mhs->sinkronRiwayatKelas();
        $this->mhs->update(['kelas_id' => $this->kBaruLain->id]);
        $this->mhs->sinkronRiwayatKelas();

        $this->assertSame([$this->kBaruLain->id], $this->mhs->idKelasPeriode($this->baru));
        $this->assertSame(1, $this->mhs->riwayatKelas()->where('tahun_akademik_id', $this->baru->id)->count());
        $this->assertSame(1, $this->mhs->riwayatKelas()->where('tahun_akademik_id', $this->lama->id)->count());
    }

    // ---------- mahasiswa memilih periode ----------

    public function test_mahasiswa_masih_dapat_melihat_jadwal_periode_lama_setelah_periode_baru_aktif(): void
    {
        $this->sisip('Materi Periode Lama', $this->kLama, $this->lama);
        $this->sisip('Materi Periode Baru', $this->kBaru, $this->baru, 2);
        $this->mulaiPeriodeBaru();

        $this->actingAs($this->userMhs)->get(route('mahasiswa.jadwal.index'))
            ->assertOk()->assertSee('Materi Periode Baru')->assertDontSee('Materi Periode Lama');

        $this->actingAs($this->userMhs)->get(route('mahasiswa.jadwal.index', ['periode' => $this->lama->id]))
            ->assertOk()->assertSee('Materi Periode Lama')->assertDontSee('Materi Periode Baru')
            ->assertSee('riwayat');
    }

    public function test_periode_di_luar_riwayat_mahasiswa_kembali_ke_periode_aktif(): void
    {
        $lain = TahunAkademik::create(['kode' => '2090/2091', 'periode' => 'ganjil', 'is_aktif' => false]);
        $this->sisip('Materi Aktif', $this->kLama, $this->lama);

        $this->actingAs($this->userMhs)->get(route('mahasiswa.jadwal.index', ['periode' => $lain->id]))
            ->assertOk()->assertSee('Materi Aktif')
            ->assertViewHas('ta', fn ($t) => $t->id === $this->lama->id);

        $this->actingAs($this->userMhs)->get(route('mahasiswa.jadwal.index', ['periode' => 'abc']))
            ->assertOk()->assertViewHas('ta', fn ($t) => $t->id === $this->lama->id);
    }

    public function test_jadwal_periode_lama_hanya_yang_published(): void
    {
        $j = $this->sisip('Materi Draft Lama', $this->kLama, $this->lama);
        $j->update(['status' => 'draft']);
        $this->mulaiPeriodeBaru();

        $this->actingAs($this->userMhs)->get(route('mahasiswa.jadwal.index', ['periode' => $this->lama->id]))
            ->assertOk()->assertDontSee('Materi Draft Lama');
    }

    public function test_dashboard_mahasiswa_hanya_menampilkan_kelas_saat_ini(): void
    {
        $this->mulaiPeriodeBaru();

        $this->actingAs($this->userMhs)->get(route('mahasiswa.dashboard'))
            ->assertOk()->assertSee('Kelas 5A')->assertDontSee('Kelas 3A');
    }

    // ---------- dosen memilih periode ----------

    public function test_dosen_dapat_memilih_periode_lama_dan_melihat_jadwalnya(): void
    {
        $this->sisip('Mengajar Periode Lama', $this->kLama, $this->lama);
        $this->sisip('Mengajar Periode Baru', $this->kBaru, $this->baru, 2);
        $this->mulaiPeriodeBaru();

        $this->actingAs($this->userDosen)->get(route('dosen.jadwal.index'))
            ->assertOk()->assertSee('Mengajar Periode Baru')->assertDontSee('Mengajar Periode Lama');

        $this->actingAs($this->userDosen)->get(route('dosen.jadwal.index', ['periode' => $this->lama->id]))
            ->assertOk()->assertSee('Mengajar Periode Lama')->assertDontSee('Mengajar Periode Baru')->assertSee('riwayat');
    }

    public function test_dosen_tidak_dapat_memilih_periode_tanpa_jadwal_miliknya(): void
    {
        $lain = TahunAkademik::create(['kode' => '2090/2091', 'periode' => 'ganjil', 'is_aktif' => false]);
        $this->actingAs($this->userDosen)->get(route('dosen.jadwal.index', ['periode' => $lain->id]))
            ->assertOk()->assertViewHas('ta', fn ($t) => $t->id === $this->lama->id);
    }

    // ---------- pindah kelas massal ----------

    public function test_admin_memindahkan_mahasiswa_terpilih_ke_kelas_periode_aktif(): void
    {
        TahunAkademik::where('id', $this->lama->id)->update(['is_aktif' => false]);
        $this->baru->update(['is_aktif' => true]);
        $lain = Mahasiswa::create(['nim' => '2025002', 'nama' => 'Tidak Dipilih', 'kelas_id' => $this->kLama->id]);
        $lain->sinkronRiwayatKelas();

        $this->actingAs($this->admin)->post(route('admin.pindah-kelas.proses'), [
            'asal' => $this->kLama->id, 'tujuan' => $this->kBaru->id, 'mahasiswa' => [$this->mhs->id],
        ])->assertRedirect(route('admin.pindah-kelas.index'));

        $this->assertSame($this->kBaru->id, $this->mhs->fresh()->kelas_id);
        $this->assertSame($this->kLama->id, $lain->fresh()->kelas_id);
        $this->assertSame([$this->kLama->id], $this->mhs->idKelasPeriode($this->lama));
        $this->assertSame([$this->kBaru->id], $this->mhs->idKelasPeriode($this->baru));
        $this->assertDatabaseHas('activity_logs', ['aksi' => 'ubah']);
    }

    public function test_pindah_kelas_menolak_kelas_tujuan_bukan_periode_aktif(): void
    {
        TahunAkademik::where('id', $this->lama->id)->update(['is_aktif' => false]);
        $this->baru->update(['is_aktif' => true]);
        $lamaLain = $this->kelas($this->kLama->semester_id, '3B');

        $this->actingAs($this->admin)->post(route('admin.pindah-kelas.proses'), [
            'asal' => $this->kLama->id, 'tujuan' => $lamaLain->id, 'mahasiswa' => [$this->mhs->id],
        ])->assertSessionHasErrors('tujuan');

        $this->assertSame($this->kLama->id, $this->mhs->fresh()->kelas_id);
    }

    public function test_pindah_kelas_mengabaikan_mahasiswa_yang_bukan_dari_kelas_asal(): void
    {
        TahunAkademik::where('id', $this->lama->id)->update(['is_aktif' => false]);
        $this->baru->update(['is_aktif' => true]);
        $orangLain = Mahasiswa::create(['nim' => '2025003', 'nama' => 'Kelas Lain', 'kelas_id' => $this->kBaruLain->id]);

        $this->actingAs($this->admin)->post(route('admin.pindah-kelas.proses'), [
            'asal' => $this->kLama->id, 'tujuan' => $this->kBaru->id, 'mahasiswa' => [$this->mhs->id, $orangLain->id],
        ])->assertRedirect();

        $this->assertSame($this->kBaruLain->id, $orangLain->fresh()->kelas_id);
        $this->assertSame($this->kBaru->id, $this->mhs->fresh()->kelas_id);
    }

    public function test_kelas_tambahan_periode_lama_dikosongkan_bila_diminta(): void
    {
        TahunAkademik::where('id', $this->lama->id)->update(['is_aktif' => false]);
        $this->baru->update(['is_aktif' => true]);
        $kLamaLain = $this->kelas($this->kLama->semester_id, '3B');
        $this->mhs->kelasTambahan()->sync([$kLamaLain->id]);
        $this->mhs->sinkronRiwayatKelas();

        $this->actingAs($this->admin)->post(route('admin.pindah-kelas.proses'), [
            'asal' => $this->kLama->id, 'tujuan' => $this->kBaru->id, 'mahasiswa' => [$this->mhs->id], 'kosongkan_tambahan' => '1',
        ])->assertRedirect();

        $this->assertSame(0, $this->mhs->kelasTambahan()->count());
        $this->assertEqualsCanonicalizing([$this->kLama->id, $kLamaLain->id], $this->mhs->idKelasPeriode($this->lama));
    }

    public function test_hanya_admin_yang_boleh_membuka_pindah_kelas(): void
    {
        $this->actingAs($this->userMhs)->get(route('admin.pindah-kelas.index'))->assertForbidden();
        $this->actingAs($this->userDosen)->post(route('admin.pindah-kelas.proses'), [])->assertForbidden();
        $this->actingAs($this->admin)->get(route('admin.pindah-kelas.index'))->assertOk();
        $this->actingAs($this->admin)->get(route('admin.pindah-kelas.index', ['asal' => $this->kLama->id]))
            ->assertOk()->assertSee('2025001');
    }
}
