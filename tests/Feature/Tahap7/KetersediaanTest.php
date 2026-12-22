<?php

namespace Tests\Feature\Tahap7;

use App\Models\KetersediaanDosen;
use App\Models\KetersediaanRuangan;
use App\Services\ConflictDetectionService;

class KetersediaanTest extends TahapTujuhTestCase
{
    public function test_halaman_dosen_dan_ruangan_tampil(): void
    {
        $this->actingAs($this->admin)->get(route('admin.ketersediaan.index'))->assertOk()->assertSee('Ketersediaan Dosen dan Ruangan')->assertSee('Dosen Satu');
        $this->actingAs($this->admin)->get(route('admin.ketersediaan.index', ['jenis' => 'ruangan']))->assertOk()->assertSee('Ruang R1');
    }

    public function test_tambah_ketersediaan_dosen(): void
    {
        $this->actingAs($this->admin)->post(route('admin.ketersediaan.store'), [
            'jenis' => 'dosen', 'dosen_id' => $this->dosen->id, 'hari' => 2, 'jam_mulai' => '07:30', 'jam_selesai' => '12:00',
            'tipe' => 'tidak_bisa', 'keterangan' => 'Mengajar di kampus lain',
        ])->assertRedirect(route('admin.ketersediaan.index', ['jenis' => 'dosen']))->assertSessionHas('success');

        $k = KetersediaanDosen::sole();
        $this->assertSame([2, 'tidak_bisa', 'Mengajar di kampus lain'], [$k->hari, $k->tipe, $k->keterangan]);
        $this->actingAs($this->admin)->get(route('admin.ketersediaan.index'))->assertSee('Mengajar di kampus lain')->assertSee('Tidak bisa');
    }

    public function test_tambah_ketidaktersediaan_ruangan(): void
    {
        $this->actingAs($this->admin)->post(route('admin.ketersediaan.store'), [
            'jenis' => 'ruangan', 'ruangan_id' => $this->ruang->id, 'hari' => 3, 'jam_mulai' => '13:00', 'jam_selesai' => '15:30', 'keterangan' => 'Perbaikan AC',
        ])->assertRedirect(route('admin.ketersediaan.index', ['jenis' => 'ruangan']));

        $this->assertSame('Perbaikan AC', KetersediaanRuangan::sole()->keterangan);
    }

    public function test_jam_selesai_harus_setelah_jam_mulai_dan_data_wajib_diisi(): void
    {
        $this->actingAs($this->admin)->post(route('admin.ketersediaan.store'), [
            'jenis' => 'dosen', 'dosen_id' => $this->dosen->id, 'hari' => 2, 'jam_mulai' => '10:00', 'jam_selesai' => '09:00',
        ])->assertSessionHasErrors('jam_selesai');

        $this->actingAs($this->admin)->post(route('admin.ketersediaan.store'), ['jenis' => 'dosen', 'hari' => 9, 'jam_mulai' => 'x', 'jam_selesai' => 'y'])
            ->assertSessionHasErrors(['dosen_id', 'hari', 'jam_mulai', 'jam_selesai']);
        $this->actingAs($this->admin)->post(route('admin.ketersediaan.store'), ['jenis' => 'ruangan', 'hari' => 1, 'jam_mulai' => '07:30', 'jam_selesai' => '09:00'])
            ->assertSessionHasErrors('ruangan_id');
        $this->assertSame(0, KetersediaanDosen::count() + KetersediaanRuangan::count());
    }

    public function test_peringatan_bila_jadwal_yang_ada_beririsan(): void
    {
        $this->sisip('Sudah Terjadwal', $this->dosen, $this->kA, 2, '08:00:00', '10:30:00', 'draft');

        $this->actingAs($this->admin)->post(route('admin.ketersediaan.store'), [
            'jenis' => 'dosen', 'dosen_id' => $this->dosen->id, 'hari' => 2, 'jam_mulai' => '07:30', 'jam_selesai' => '09:00', 'tipe' => 'tidak_bisa',
        ])->assertSessionHas('success', fn ($p) => str_contains($p, '1 jadwal'));

        // preferensi tidak memblokir sehingga tidak ada peringatan
        $this->actingAs($this->admin)->post(route('admin.ketersediaan.store'), [
            'jenis' => 'dosen', 'dosen_id' => $this->dosen->id, 'hari' => 2, 'jam_mulai' => '07:30', 'jam_selesai' => '09:00', 'tipe' => 'preferensi',
        ])->assertSessionHas('success', fn ($p) => ! str_contains($p, 'Perhatian'));
    }

    public function test_jadwal_yang_bersambung_tidak_dihitung_terdampak(): void
    {
        $this->sisip('Mulai Pukul Sepuluh', $this->dosen, $this->kA, 2, '10:00:00', '12:30:00', 'draft');

        $this->actingAs($this->admin)->post(route('admin.ketersediaan.store'), [
            'jenis' => 'dosen', 'dosen_id' => $this->dosen->id, 'hari' => 2, 'jam_mulai' => '07:30', 'jam_selesai' => '10:00', 'tipe' => 'tidak_bisa',
        ])->assertSessionHas('success', fn ($p) => ! str_contains($p, 'Perhatian'));
    }

    public function test_ketersediaan_dipakai_deteksi_bentrok(): void
    {
        KetersediaanDosen::create(['dosen_id' => $this->dosen->id, 'hari' => 1, 'jam_mulai' => '07:00:00', 'jam_selesai' => '12:00:00', 'tipe' => 'tidak_bisa']);
        KetersediaanRuangan::create(['ruangan_id' => $this->lab->id, 'hari' => 2, 'jam_mulai' => '07:00:00', 'jam_selesai' => '12:00:00']);
        $mk = \App\Models\MataKuliah::create(['nama' => 'Uji', 'nama_kunci' => 'uji', 'sks' => 3]);
        $dasar = ['tahun_akademik_id' => $this->ta->id, 'mata_kuliah_id' => $mk->id, 'kelas_ids' => [$this->kA->id], 'jam_mulai' => '08:00', 'jam_selesai' => '10:30'];
        $deteksi = app(ConflictDetectionService::class);

        $dosenTidakBisa = $deteksi->periksa($dasar + ['dosen_id' => $this->dosen->id, 'ruangan_id' => $this->ruang->id, 'hari' => 1]);
        $ruangTutup = $deteksi->periksa($dasar + ['dosen_id' => $this->dosen->id, 'ruangan_id' => $this->lab->id, 'hari' => 2]);
        $aman = $deteksi->periksa($dasar + ['dosen_id' => $this->dosen->id, 'ruangan_id' => $this->ruang->id, 'hari' => 3]);

        $this->assertNotEmpty($dosenTidakBisa['bentrok']);
        $this->assertNotEmpty($ruangTutup['bentrok']);
        $this->assertSame([], $aman['bentrok']);
    }

    public function test_hapus_ketersediaan(): void
    {
        $k = KetersediaanDosen::create(['dosen_id' => $this->dosen->id, 'hari' => 1, 'jam_mulai' => '07:00:00', 'jam_selesai' => '12:00:00', 'tipe' => 'tidak_bisa']);
        $r = KetersediaanRuangan::create(['ruangan_id' => $this->ruang->id, 'hari' => 1, 'jam_mulai' => '07:00:00', 'jam_selesai' => '12:00:00']);

        $this->actingAs($this->admin)->delete(route('admin.ketersediaan.destroy', ['dosen', $k->id]))->assertRedirect(route('admin.ketersediaan.index', ['jenis' => 'dosen']));
        $this->actingAs($this->admin)->delete(route('admin.ketersediaan.destroy', ['ruangan', $r->id]))->assertRedirect(route('admin.ketersediaan.index', ['jenis' => 'ruangan']));
        $this->assertSame(0, KetersediaanDosen::count() + KetersediaanRuangan::count());

        $this->actingAs($this->admin)->delete('/admin/ketersediaan/pengguna/1')->assertNotFound();
        $this->actingAs($this->admin)->delete(route('admin.ketersediaan.destroy', ['dosen', 99999]))->assertNotFound();
    }

    public function test_hanya_admin(): void
    {
        $this->actingAs($this->akun('dosen', 'dosen-x'))->get(route('admin.ketersediaan.index'))->assertForbidden();
        $this->actingAs($this->akun('mahasiswa', 'mhs-x'))->post(route('admin.ketersediaan.store'), [])->assertForbidden();
        auth()->logout();   // actingAs bertahan di tes yang sama; keluar dulu agar diperlakukan sebagai tamu
        $this->get(route('admin.ketersediaan.index'))->assertRedirect('/login');
    }
}
