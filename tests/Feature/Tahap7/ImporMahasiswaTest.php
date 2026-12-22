<?php

namespace Tests\Feature\Tahap7;

use App\Models\ActivityLog;
use App\Models\Mahasiswa;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

class ImporMahasiswaTest extends TahapTujuhTestCase
{
    private const JUDUL = 'NIM,Nama,Kelas,Agama,Angkatan,Kelas Tambahan';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function csv(array $baris): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('mahasiswa.csv', self::JUDUL . "\n" . implode("\n", $baris) . "\n");
    }

    private function pratinjau(array $baris, array $opsi = [])
    {
        return $this->actingAs($this->admin)->post(route('admin.impor-mahasiswa.pratinjau'), $opsi + ['berkas' => $this->csv($baris), 'duplikat' => 'lewati']);
    }

    private function impor(array $baris, array $opsi = [])
    {
        $p = $this->pratinjau($baris, $opsi);
        $p->assertOk();

        return $this->actingAs($this->admin)->post(route('admin.impor-mahasiswa.simpan'), [
            'token' => $p->viewData('token'), 'ekstensi' => $p->viewData('ekstensi'),
        ]);
    }

    public function test_kolom_jenis_kelamin_dibaca_dan_divalidasi(): void
    {
        $judul = 'NIM,Nama,Jenis Kelamin,Kelas';
        $berkas = fn (array $baris) => UploadedFile::fake()->createWithContent('mahasiswa.csv', $judul . "\n" . implode("\n", $baris) . "\n");

        $p = $this->actingAs($this->admin)->post(route('admin.impor-mahasiswa.pratinjau'), [
            'berkas' => $berkas(['2024001,Budi Uji,Laki-laki,3A', '2024002,Sari Uji,P,3A', '2024003,Tono Uji,X,3A', '2024004,Rina Uji,,3A']),
            'duplikat' => 'lewati',
        ]);
        $p->assertOk()->assertSee('tidak dikenali (L/Laki-laki')
            ->assertViewHas('ringkasan', fn ($s) => $s['baru'] === 3 && $s['galat'] === 1);

        $this->actingAs($this->admin)->post(route('admin.impor-mahasiswa.simpan'), [
            'token' => $p->viewData('token'), 'ekstensi' => $p->viewData('ekstensi'),
        ])->assertRedirect(route('admin.mahasiswa.index'));

        $this->assertSame(['2024001' => 'L', '2024002' => 'P', '2024004' => null], Mahasiswa::orderBy('nim')->pluck('jenis_kelamin', 'nim')->all());
    }

    public function test_templat_memuat_kolom_jenis_kelamin(): void
    {
        $this->assertContains('Jenis Kelamin', \App\Services\Impor\PembacaMahasiswa::JUDUL);
    }

    public function test_pratinjau_tidak_menyimpan_apa_pun(): void
    {
        $r = $this->pratinjau(['2024001,Budi Uji,3A,Islam,2024,']);

        $r->assertOk()->assertSee('Budi Uji')->assertViewHas('ringkasan', fn ($s) => $s['baru'] === 1 && $s['galat'] === 0);
        $this->assertSame(0, Mahasiswa::count());
        $this->assertSame(0, User::where('username', '2024001')->count());
    }

    public function test_simpan_membuat_mahasiswa_dengan_kelas_agama_dan_angkatan(): void
    {
        $this->impor(['2024001,Budi Uji,Infor. 3A,Kristen,2024,"3B, 3C"'])->assertRedirect(route('admin.mahasiswa.index'))->assertSessionHas('success');

        $m = Mahasiswa::with('kelasTambahan')->sole();
        $this->assertSame('2024001', $m->nim);
        $this->assertSame($this->kA->id, $m->kelas_id);
        $this->assertSame('protestan', $m->agama);
        $this->assertSame(2024, $m->angkatan);
        $this->assertEqualsCanonicalizing([$this->kB->id, $this->kC->id], $m->kelasTambahan->pluck('id')->all());
        $this->assertNull($m->user_id);
        $this->assertSame(1, ActivityLog::where('aksi', 'impor')->count());
    }

    public function test_hanya_nim_dan_nama_sudah_cukup(): void
    {
        $this->impor(['2024001,Budi Uji,,,,'])->assertSessionHas('success');

        $m = Mahasiswa::sole();
        $this->assertNull($m->kelas_id);
        $this->assertNull($m->agama);
        $this->assertNull($m->angkatan);
    }

    public function test_nim_sudah_ada_dilewati_pada_mode_lewati(): void
    {
        Mahasiswa::create(['nim' => '2024001', 'nama' => 'Nama Lama', 'kelas_id' => $this->kA->id]);

        $this->impor(['2024001,Nama Baru,3B,Islam,2024,'])->assertSessionHas('success');

        $m = Mahasiswa::sole();
        $this->assertSame('Nama Lama', $m->nama);
        $this->assertSame($this->kA->id, $m->kelas_id);
    }

    public function test_mode_perbarui_mengubah_data_dan_sel_kosong_tidak_menghapus(): void
    {
        $m = Mahasiswa::create(['nim' => '2024001', 'nama' => 'Nama Lama', 'kelas_id' => $this->kA->id, 'agama' => 'hindu', 'angkatan' => 2023]);
        $m->kelasTambahan()->sync([$this->kC->id]);

        $this->impor(['2024001,Nama Baru,3B,,,'], ['duplikat' => 'perbarui'])->assertSessionHas('success');

        $m->refresh();
        $this->assertSame(1, Mahasiswa::count());
        $this->assertSame('Nama Baru', $m->nama);
        $this->assertSame($this->kB->id, $m->kelas_id);
        $this->assertSame('hindu', $m->agama);                                        // sel kosong: tidak dihapus
        $this->assertSame(2023, $m->angkatan);
        $this->assertSame([$this->kC->id], $m->kelasTambahan()->pluck('kelas.id')->all());   // kolom tambahan kosong: tidak diubah
    }

    public function test_kolom_kelas_tambahan_terisi_menggantikan_yang_lama(): void
    {
        $m = Mahasiswa::create(['nim' => '2024001', 'nama' => 'Budi Uji', 'kelas_id' => $this->kA->id]);
        $m->kelasTambahan()->sync([$this->kC->id]);

        $this->impor(['2024001,Budi Uji,3A,,,3B'], ['duplikat' => 'perbarui']);

        $this->assertSame([$this->kB->id], $m->kelasTambahan()->pluck('kelas.id')->all());
    }

    public function test_baris_tidak_valid_ditolak_dengan_alasan_dan_sisanya_tersimpan(): void
    {
        $p = $this->pratinjau([
            '2024001,Valid Uji,3A,Islam,2024,',
            '12,Nim Pendek,3A,,,',
            '2024003,Kelas Salah,9Z,,,',
            '2024004,Agama Salah,3A,Pagan,,',
            '2024005,Angkatan Salah,3A,,1990,',
            '2024001,Nim Ganda,3A,,,',
        ]);

        $p->assertViewHas('ringkasan', fn ($s) => $s['baru'] === 1 && $s['galat'] === 5);
        $p->assertSee('5 sampai 20 digit')->assertSee('tidak ditemukan pada tahun akademik aktif')->assertSee('tidak dikenali')->assertSee('Angkatan harus')->assertSee('NIM ganda dalam berkas');

        $this->impor([
            '2024001,Valid Uji,3A,Islam,2024,',
            '12,Nim Pendek,3A,,,',
        ]);
        $this->assertSame(['2024001'], Mahasiswa::pluck('nim')->all());
    }

    public function test_akun_login_dibuat_bila_diminta(): void
    {
        $this->impor(['2024001,Budi Uji,3A,,,'], ['buat_akun' => 1, 'password' => 'rahasia123'])->assertSessionHas('success');

        $m = Mahasiswa::with('user.role')->sole();
        $this->assertNotNull($m->user);
        $this->assertSame('2024001', $m->user->username);
        $this->assertSame('mahasiswa', $m->user->role->nama);
        $this->assertTrue($m->user->is_aktif);
        $this->assertTrue(Hash::check('rahasia123', $m->user->password));
        $this->assertTrue($m->user->wajib_ganti_sandi);          // kata sandi awal dari admin: wajib diganti saat masuk
    }

    public function test_pratinjau_tidak_membuat_akun_tetapi_menghitungnya(): void
    {
        $r = $this->pratinjau(['2024001,Budi Uji,3A,,,'], ['buat_akun' => 1, 'password' => 'rahasia123']);

        $r->assertViewHas('ringkasan', fn ($s) => $s['akun'] === 1);
        $this->assertSame(0, User::where('username', '2024001')->count());
    }

    public function test_username_sudah_dipakai_tidak_menggagalkan_data_mahasiswa(): void
    {
        $this->akun('dosen', '2024001');

        $r = $this->impor(['2024001,Budi Uji,3A,,,'], ['buat_akun' => 1, 'password' => 'rahasia123']);

        $r->assertSessionHas('success');
        $m = Mahasiswa::sole();
        $this->assertNull($m->user_id);
    }

    public function test_mode_perbarui_tidak_mengubah_akun_yang_sudah_ada(): void
    {
        $akun = $this->akun('mahasiswa', '2024001');
        Mahasiswa::create(['nim' => '2024001', 'nama' => 'Budi Uji', 'user_id' => $akun->id]);

        $this->impor(['2024001,Budi Uji,3A,,,'], ['duplikat' => 'perbarui', 'buat_akun' => 1, 'password' => 'sandibaru123']);

        $this->assertTrue(Hash::check('rahasia123', $akun->fresh()->password));
        $this->assertSame(1, User::where('username', '2024001')->count());
    }

    public function test_kata_sandi_wajib_bila_buat_akun_dicentang(): void
    {
        $this->pratinjau(['2024001,Budi Uji,3A,,,'], ['buat_akun' => 1])->assertSessionHasErrors('password');
        $this->pratinjau(['2024001,Budi Uji,3A,,,'], ['buat_akun' => 1, 'password' => 'pendek'])->assertSessionHasErrors('password');
        $this->assertSame(0, Mahasiswa::count());
    }

    public function test_kata_sandi_tidak_tersimpan_polos_di_berkas_pilihan(): void
    {
        $p = $this->pratinjau(['2024001,Budi Uji,3A,,,'], ['buat_akun' => 1, 'password' => 'rahasia123']);

        $isi = Storage::disk('local')->get('impor-mahasiswa/' . $p->viewData('token') . '.json');
        $this->assertStringNotContainsString('rahasia123', $isi);
    }

    public function test_simpan_dengan_token_tidak_dikenal_atau_ganda_tidak_berbuat_apa_apa(): void
    {
        $this->actingAs($this->admin)->post(route('admin.impor-mahasiswa.simpan'), ['token' => str_repeat('a', 32), 'ekstensi' => 'csv'])
            ->assertRedirect(route('admin.impor-mahasiswa.index'))->assertSessionHas('error');

        $p = $this->pratinjau(['2024001,Budi Uji,3A,,,']);
        $kirim = fn () => $this->actingAs($this->admin)->post(route('admin.impor-mahasiswa.simpan'), ['token' => $p->viewData('token'), 'ekstensi' => 'csv']);
        $kirim()->assertSessionHas('success');
        $kirim()->assertSessionHas('error');
        $this->assertSame(1, Mahasiswa::count());
    }

    public function test_token_tidak_valid_dan_berkas_salah_ditolak(): void
    {
        $this->actingAs($this->admin)->post(route('admin.impor-mahasiswa.simpan'), ['token' => '../../etc/passwd', 'ekstensi' => 'csv'])->assertSessionHasErrors('token');
        $this->actingAs($this->admin)->post(route('admin.impor-mahasiswa.pratinjau'), [
            'berkas' => UploadedFile::fake()->create('x.pdf', 10, 'application/pdf'), 'duplikat' => 'lewati',
        ])->assertSessionHasErrors('berkas');
    }

    public function test_berkas_tanpa_kolom_wajib_ditolak_dengan_pesan(): void
    {
        $berkas = UploadedFile::fake()->createWithContent('x.csv', "Nama,Kelas\nBudi,3A\n");

        $this->actingAs($this->admin)->post(route('admin.impor-mahasiswa.pratinjau'), ['berkas' => $berkas, 'duplikat' => 'lewati'])
            ->assertSessionHas('error');
        $this->assertSame([], Storage::disk('local')->allFiles('impor-mahasiswa'));
    }

    public function test_halaman_dan_templat_tampil_dan_hanya_admin_yang_boleh(): void
    {
        $this->actingAs($this->admin)->get(route('admin.impor-mahasiswa.index'))->assertOk()->assertSee('Impor Data Mahasiswa');
        $this->actingAs($this->admin)->get(route('admin.impor-mahasiswa.templat'))->assertOk()->assertDownload('templat-impor-mahasiswa.xlsx');
        $this->actingAs($this->admin)->get(route('admin.mahasiswa.index'))->assertOk()->assertSee('Impor dari Excel');

        $this->actingAs($this->akun('dosen', 'dosen-x'))->get(route('admin.impor-mahasiswa.index'))->assertForbidden();
        $this->actingAs($this->akun('mahasiswa', 'mhs-x'))->post(route('admin.impor-mahasiswa.pratinjau'), [])->assertForbidden();
        auth()->logout();
        $this->get(route('admin.impor-mahasiswa.index'))->assertRedirect('/login');
    }

    public function test_mahasiswa_hasil_impor_wajib_ganti_sandi_lalu_melihat_jadwal_kelasnya(): void
    {
        $this->impor(['2024001,Budi Uji,3A,Islam,2024,'], ['buat_akun' => 1, 'password' => 'rahasia123']);
        $this->sisip('Pemrograman Uji', $this->dosen, $this->kA, 1, '07:30:00', '10:00:00', 'published');

        $akun = User::where('username', '2024001')->sole();

        // sebelum mengganti sandi awal, halaman lain dialihkan ke profil
        $this->actingAs($akun)->get(route('mahasiswa.jadwal.index'))->assertRedirect(route('profile.edit'));

        $akun->update(['wajib_ganti_sandi' => false]);
        $this->actingAs($akun->fresh())->get(route('mahasiswa.jadwal.index'))->assertOk()->assertSee('Pemrograman Uji');
    }
}
