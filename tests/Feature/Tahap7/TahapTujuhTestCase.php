<?php

namespace Tests\Feature\Tahap7;

use App\Models\Dosen;
use App\Models\Jadwal;
use App\Models\Kelas;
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

/** Dasar bersama pengujian Tahap 7: periode aktif, kelas 3A/3B/3C, ruangan, dosen, dan akun admin. */
abstract class TahapTujuhTestCase extends TestCase
{
    use RefreshDatabase;

    protected TahunAkademik $ta;
    protected Kelas $kA;
    protected Kelas $kB;
    protected Kelas $kC;
    protected Ruangan $ruang;
    protected Ruangan $lab;
    protected Dosen $dosen;
    protected User $admin;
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
        $this->lab = Ruangan::create(['kode' => 'LAB1', 'nama' => 'Lab 1', 'jenis' => 'lab', 'kapasitas' => 50]);
        $this->dosen = Dosen::create(['nama_lengkap' => 'Dosen Satu, S.Kom., M.Kom.', 'nama_kunci' => 'dosen satu']);
        $this->admin = $this->akun('admin', 'admin-uji');
    }

    protected function kelas(int $sem, string $kode): Kelas
    {
        return Kelas::create(['semester_id' => $sem, 'kode' => $kode, 'nama' => "Informatika $kode", 'tipe' => 'reguler', 'jumlah_mhs' => 30]);
    }

    protected function akun(string $peran, string $username): User
    {
        return User::create([
            'name' => strtoupper($username), 'username' => $username, 'password' => 'rahasia123',
            'role_id' => Role::where('nama', $peran)->value('id'), 'is_aktif' => true,
        ]);
    }

    /** Jadwal resmi langsung ke database. $kelas = satu Kelas atau daftar Kelas. */
    protected function sisip(string $nama, ?Dosen $dosen, $kelas, int $hari = 1, string $mulai = '07:30:00', string $selesai = '10:00:00', string $status = 'draft', ?Ruangan $ruang = null, int $sks = 3): Jadwal
    {
        $mk = MataKuliah::create(['nama' => $nama, 'nama_kunci' => strtolower($nama) . ++$this->nomor, 'sks' => $sks]);
        $p = Penugasan::create(['tahun_akademik_id' => $this->ta->id, 'mata_kuliah_id' => $mk->id, 'dosen_id' => $dosen?->id]);
        $daftar = is_array($kelas) ? $kelas : [$kelas];
        $p->kelas()->sync(array_map(fn ($k) => $k->id, $daftar));

        $j = Jadwal::create([
            'tahun_akademik_id' => $this->ta->id, 'penugasan_id' => $p->id, 'mata_kuliah_id' => $mk->id, 'dosen_id' => $dosen?->id,
            'ruangan_id' => ($ruang ?? $this->ruang)->id, 'hari' => $hari, 'jam_mulai' => $mulai, 'jam_selesai' => $selesai,
            'status' => $status, 'sumber' => 'manual',
        ]);
        $j->kelas()->sync(array_map(fn ($k) => $k->id, $daftar));

        return $j;
    }
}
