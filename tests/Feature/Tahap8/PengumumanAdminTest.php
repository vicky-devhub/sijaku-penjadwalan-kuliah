<?php

namespace Tests\Feature\Tahap8;

use App\Models\ActivityLog;
use App\Models\Pengumuman;

class PengumumanAdminTest extends TahapDelapanTestCase
{
    private function kirim(array $data = [])
    {
        return $this->actingAs($this->admin)->post(route('admin.pengumuman.store'), $data + [
            'judul' => 'Perubahan Jadwal Uji', 'isi' => 'Kuliah dipindah ke ruang lain.', 'jenis' => 'perubahan_jadwal', 'target' => 'semua',
        ]);
    }

    private function buat(array $data = []): Pengumuman
    {
        return Pengumuman::create($data + ['judul' => 'Judul Uji', 'isi' => 'Isi uji', 'jenis' => 'informasi', 'target' => 'semua', 'dibuat_oleh' => $this->admin->id]);
    }

    public function test_simpan_sebagai_draf_tidak_menerbitkan_dan_tidak_mengirim_notifikasi(): void
    {
        [, $uDosen] = $this->dosenAkun();

        $this->kirim()->assertRedirect(route('admin.pengumuman.index'))->assertSessionHas('success');

        $p = Pengumuman::sole();
        $this->assertNull($p->dipublikasikan_pada);
        $this->assertSame($this->admin->id, $p->dibuat_oleh);
        $this->assertSame(0, $this->jumlahNotifikasi($uDosen));
        $this->assertSame(1, ActivityLog::where('aksi', 'tambah')->count());
    }

    public function test_terbitkan_saat_membuat_mengirim_notifikasi_ke_dosen_dan_mahasiswa(): void
    {
        [, $uDosen] = $this->dosenAkun();
        [, $uMhs] = $this->mahasiswaAkun($this->kA);

        $r = $this->kirim(['terbitkan' => 1]);

        $this->assertNotNull(Pengumuman::sole()->dipublikasikan_pada);
        $r->assertSessionHas('success', fn ($pesan) => str_contains($pesan, 'Notifikasi dikirim ke 2 pengguna'));
        $this->assertSame(1, $this->jumlahNotifikasi($uDosen));
        $this->assertSame(1, $this->jumlahNotifikasi($uMhs));
        $data = $uMhs->notifications()->first()->data;
        $this->assertSame('pengumuman', $data['tujuan']);
        $this->assertStringContainsString('Perubahan Jadwal Uji', $data['judul']);
    }

    public function test_sasaran_menentukan_penerima(): void
    {
        [, $uDosen] = $this->dosenAkun();
        [, $uA] = $this->mahasiswaAkun($this->kA);
        [, $uB] = $this->mahasiswaAkun($this->kB);
        [, $uTambahan] = $this->mahasiswaAkun($this->kB, 'islam', [$this->kA]);
        [, $uNonaktif] = $this->mahasiswaAkun($this->kA);
        $uNonaktif->update(['is_aktif' => false]);

        $this->kirim(['terbitkan' => 1, 'target' => 'dosen']);
        $this->assertSame([1, 0, 0, 0, 0], array_map(fn ($u) => $this->jumlahNotifikasi($u), [$uDosen, $uA, $uB, $uTambahan, $uNonaktif]));

        $this->kirim(['terbitkan' => 1, 'target' => 'mahasiswa']);
        $this->assertSame([1, 1, 1, 1, 0], array_map(fn ($u) => $this->jumlahNotifikasi($u), [$uDosen, $uA, $uB, $uTambahan, $uNonaktif]));

        $this->kirim(['terbitkan' => 1, 'target' => 'kelas', 'kelas_id' => $this->kA->id]);
        $this->assertSame([1, 2, 1, 2, 0], array_map(fn ($u) => $this->jumlahNotifikasi($u), [$uDosen, $uA, $uB, $uTambahan, $uNonaktif]));
    }

    public function test_validasi_masukan(): void
    {
        $this->kirim(['judul' => ''])->assertSessionHasErrors('judul');
        $this->kirim(['isi' => ''])->assertSessionHasErrors('isi');
        $this->kirim(['isi' => str_repeat('a', 5001)])->assertSessionHasErrors('isi');
        $this->kirim(['jenis' => 'lain'])->assertSessionHasErrors('jenis');
        $this->kirim(['target' => 'semua-orang'])->assertSessionHasErrors('target');
        $this->kirim(['target' => 'kelas'])->assertSessionHasErrors('kelas_id');
        $this->kirim(['target' => 'kelas', 'kelas_id' => 99999])->assertSessionHasErrors('kelas_id');
        $this->assertSame(0, Pengumuman::count());
    }

    public function test_kelas_dibuang_bila_sasaran_bukan_kelas(): void
    {
        $this->kirim(['target' => 'dosen', 'kelas_id' => $this->kA->id]);

        $this->assertNull(Pengumuman::sole()->kelas_id);
    }

    public function test_ubah_draf_lalu_terbitkan_mengirim_sekali_dan_ubah_yang_terbit_tidak_mengirim_ulang(): void
    {
        [, $uDosen] = $this->dosenAkun();
        $p = $this->buat();

        $this->actingAs($this->admin)->put(route('admin.pengumuman.update', $p), ['judul' => 'Baru', 'isi' => 'Isi baru', 'jenis' => 'informasi', 'target' => 'semua', 'terbitkan' => 1])
            ->assertRedirect(route('admin.pengumuman.index'));
        $this->assertSame(1, $this->jumlahNotifikasi($uDosen));
        $this->assertSame('Baru', $p->fresh()->judul);

        $this->actingAs($this->admin)->put(route('admin.pengumuman.update', $p), ['judul' => 'Diubah Lagi', 'isi' => 'Isi', 'jenis' => 'informasi', 'target' => 'semua', 'terbitkan' => 1]);
        $this->assertSame(1, $this->jumlahNotifikasi($uDosen));
        $this->assertSame('Diubah Lagi', $p->fresh()->judul);
    }

    public function test_judul_panjang_tidak_merusak_log(): void
    {
        $this->kirim(['judul' => str_repeat('Judul ', 33), 'terbitkan' => 1])->assertSessionHasNoErrors();   // 198 karakter

        $this->assertLessThanOrEqual(255, mb_strlen(ActivityLog::where('aksi', 'tambah')->value('deskripsi')));
    }

    public function test_terbitkan_tarik_dan_hapus(): void
    {
        [, $uDosen] = $this->dosenAkun();
        $p = $this->buat();

        $this->actingAs($this->admin)->patch(route('admin.pengumuman.terbitkan', $p))->assertSessionHas('success');
        $this->assertNotNull($p->fresh()->dipublikasikan_pada);
        $this->assertSame(1, $this->jumlahNotifikasi($uDosen));

        $this->actingAs($this->admin)->patch(route('admin.pengumuman.terbitkan', $p))->assertSessionHas('error');
        $this->assertSame(1, $this->jumlahNotifikasi($uDosen));

        $this->actingAs($this->admin)->patch(route('admin.pengumuman.tarik', $p))->assertSessionHas('success');
        $this->assertNull($p->fresh()->dipublikasikan_pada);
        $this->actingAs($this->admin)->patch(route('admin.pengumuman.tarik', $p))->assertSessionHas('error');

        $this->actingAs($this->admin)->delete(route('admin.pengumuman.destroy', $p))->assertRedirect(route('admin.pengumuman.index'));
        $this->assertSame(0, Pengumuman::count());
        $this->assertSame(1, ActivityLog::where('aksi', 'hapus')->count());
    }

    public function test_pengumuman_terbit_tampil_ke_mahasiswa_dan_hilang_setelah_ditarik(): void
    {
        [, $uMhs] = $this->mahasiswaAkun($this->kA);
        $p = $this->buat(['judul' => 'Pengumuman Terlihat Uji']);
        // Diperiksa lewat data halaman, bukan teks: lonceng notifikasi ikut memuat judul pengumuman yang sudah dikirim.
        $jumlah = fn () => $this->actingAs($uMhs)->get(route('mahasiswa.pengumuman.index'))->assertOk()->viewData('daftar')->total();

        $this->assertSame(0, $jumlah());

        $this->actingAs($this->admin)->patch(route('admin.pengumuman.terbitkan', $p));
        $this->assertSame(1, $jumlah());

        $this->actingAs($this->admin)->patch(route('admin.pengumuman.tarik', $p));
        $this->assertSame(0, $jumlah());
    }

    public function test_menarik_atau_menghapus_pengumuman_menghapus_notifikasinya_saja(): void
    {
        [, $uDosen] = $this->dosenAkun();
        [, $uMhs] = $this->mahasiswaAkun($this->kA);
        $p1 = $this->buat(['judul' => 'Pengumuman Satu']);
        $p2 = $this->buat(['judul' => 'Pengumuman Dua']);
        $this->actingAs($this->admin)->patch(route('admin.pengumuman.terbitkan', $p1));
        $this->actingAs($this->admin)->patch(route('admin.pengumuman.terbitkan', $p2));
        $dua = fn ($u) => $u->notifications()->count();
        $this->assertSame([2, 2], [$dua($uDosen), $dua($uMhs)]);

        $this->actingAs($this->admin)->patch(route('admin.pengumuman.tarik', $p1));
        $this->assertSame([1, 1], [$dua($uDosen), $dua($uMhs)]);
        $this->assertStringContainsString('Pengumuman Dua', $uMhs->notifications()->sole()->data['judul']);

        $this->actingAs($this->admin)->patch(route('admin.pengumuman.terbitkan', $p1));      // terbit ulang: notifikasi dikirim lagi
        $this->assertSame([2, 2], [$dua($uDosen), $dua($uMhs)]);

        $this->actingAs($this->admin)->delete(route('admin.pengumuman.destroy', $p2));
        $this->assertSame([1, 1], [$dua($uDosen), $dua($uMhs)]);
        $this->assertStringContainsString('Pengumuman Satu', $uMhs->notifications()->sole()->data['judul']);
    }

    public function test_daftar_menampilkan_dan_menyaring(): void
    {
        $this->buat(['judul' => 'Draf Satu Uji']);
        $this->buat(['judul' => 'Terbit Dua Uji', 'dipublikasikan_pada' => now(), 'target' => 'dosen']);

        $this->actingAs($this->admin)->get(route('admin.pengumuman.index'))->assertOk()->assertSee('Draf Satu Uji')->assertSee('Terbit Dua Uji');
        $this->actingAs($this->admin)->get(route('admin.pengumuman.index', ['status' => 'draf']))->assertSee('Draf Satu Uji')->assertDontSee('Terbit Dua Uji');
        $this->actingAs($this->admin)->get(route('admin.pengumuman.index', ['status' => 'terbit']))->assertDontSee('Draf Satu Uji')->assertSee('Terbit Dua Uji');
        $this->actingAs($this->admin)->get(route('admin.pengumuman.index', ['target' => 'dosen']))->assertDontSee('Draf Satu Uji');
        $this->actingAs($this->admin)->get(route('admin.pengumuman.index', ['q' => 'Dua']))->assertSee('Terbit Dua Uji')->assertDontSee('Draf Satu Uji');
    }

    public function test_halaman_formulir_tampil(): void
    {
        $p = $this->buat();

        $this->actingAs($this->admin)->get(route('admin.pengumuman.create'))->assertOk()->assertSee('Terbitkan sekarang');
        $this->actingAs($this->admin)->get(route('admin.pengumuman.edit', $p))->assertOk()->assertSee('Judul Uji');
    }

    public function test_hanya_admin(): void
    {
        $p = $this->buat();

        $this->actingAs($this->akun('dosen', 'dosen-x'))->get(route('admin.pengumuman.index'))->assertForbidden();
        $this->actingAs($this->akun('mahasiswa', 'mhs-x'))->post(route('admin.pengumuman.store'), [])->assertForbidden();
        $this->actingAs($this->akun('mahasiswa', 'mhs-y'))->delete(route('admin.pengumuman.destroy', $p))->assertForbidden();
        $this->assertSame(1, Pengumuman::count());
        auth()->logout();
        $this->get(route('admin.pengumuman.index'))->assertRedirect('/login');
    }
}
