<?php

namespace Tests\Unit\Tahap4;

use App\Services\Penjadwalan\PenyelesaiJadwal;
use PHPUnit\Framework\TestCase;

/** Menguji penyelesai CSP secara murni, tanpa database dan tanpa Laravel. */
class PenyelesaiJadwalTest extends TestCase
{
    private function cfg(array $ganti = []): array
    {
        return $ganti + [
            'hari' => [1, 2, 3, 4, 5, 6], 'buka' => 45, 'tutup' => 108, 'ist_mulai' => 75, 'ist_selesai' => 78,
            'jumat_mulai' => 69, 'jumat_selesai' => 78, 'langkah' => 5, 'hindari_sabtu' => true, 'seed' => 0,
            'maks_detik' => 20, 'maks_mundur' => 3000, 'dosen_tidak_bisa' => [], 'dosen_preferensi' => [], 'ruang_tutup' => [],
        ];
    }

    private function acak(int $kelas, int $mkPerKelas, int $dosen, int $ruang, int $seed, array $cfg = []): array
    {
        mt_srand($seed);
        $s = new PenyelesaiJadwal($this->cfg($cfg));
        $vars = [];
        for ($k = 1; $k <= $kelas; $k++) {
            for ($m = 0; $m < $mkPerKelas; $m++) {
                $sks = [2, 3, 3, 4][mt_rand(0, 3)];
                $v = ['id' => count($vars) + 1, 'durasi' => $sks * 5, 'dosen' => mt_rand(1, $dosen), 'kelas' => [$k],
                      'agama' => null, 'ruang' => range(1, $ruang), 'bobot' => 10 + $sks];
                $vars[$s->tambahVariabel($v)] = $v;
            }
        }

        return [$s->selesaikan(), $vars];
    }

    /** Hitung jumlah pelanggaran batasan keras secara independen dari penyelesai. */
    private function pelanggaran(array $hasil, array $vars): int
    {
        $salah = 0;
        $pakai = [];
        foreach ($hasil['assign'] as $i => [$h, $s, $r]) {
            $v = $vars[$i];
            $e = $s + $v['durasi'];
            if ($e > 108 || ($s < 78 && $e > 75) || ($h === 5 && $s < 78 && $e > 69)) {
                $salah++;
            }
            foreach (range($s, $e - 1) as $u) {
                foreach ([['d', $v['dosen']], ['r', $r], ['k', $v['kelas'][0]]] as [$jenis, $id]) {
                    $kunci = "$jenis:$id:$h:$u";
                    isset($pakai[$kunci]) ? $salah++ : $pakai[$kunci] = true;
                }
            }
        }

        return $salah;
    }

    public function test_instans_longgar_terjadwal_seluruhnya_tanpa_pelanggaran(): void
    {
        [$hasil, $vars] = $this->acak(30, 6, 40, 15, 2);

        $this->assertCount(180, $hasil['assign']);
        $this->assertSame([], $hasil['gagal']);
        $this->assertSame(0, $this->pelanggaran($hasil, $vars));
        $this->assertFalse($hasil['serakah']);
    }

    public function test_instans_berskala_prodi_selesai_cepat(): void
    {
        [$hasil, $vars] = $this->acak(110, 6, 97, 39, 3);

        $this->assertCount(660, $hasil['assign']);
        $this->assertSame(0, $this->pelanggaran($hasil, $vars));
        $this->assertLessThan(10, $hasil['detik']);
    }

    public function test_instans_terlalu_ketat_menghasilkan_sebagian_tanpa_pelanggaran(): void
    {
        [$hasil, $vars] = $this->acak(40, 6, 50, 3, 4, ['maks_mundur' => 500]);

        $this->assertGreaterThan(0, count($hasil['assign']));
        $this->assertGreaterThan(0, count($hasil['gagal']));
        $this->assertSame(240, count($hasil['assign']) + count($hasil['gagal']));
        $this->assertSame(0, $this->pelanggaran($hasil, $vars));
        foreach ($hasil['gagal'] as $alasan) {
            $this->assertNotSame('', $alasan);
        }
    }

    public function test_pencarian_habis_tanpa_solusi_lengkap_tetap_menjadwalkan_sebanyak_mungkin(): void
    {
        // Tiga penugasan 4 SKS untuk kelas yang sama dalam satu hari: hanya 2 slot yang tidak saling tumpang.
        $s = new PenyelesaiJadwal($this->cfg(['hari' => [1]]));
        foreach ([1, 2, 3] as $dosen) {
            $s->tambahVariabel(['id' => $dosen, 'durasi' => 20, 'dosen' => $dosen, 'kelas' => [1], 'agama' => null, 'ruang' => [1, 2, 3], 'bobot' => 14]);
        }

        $hasil = $s->selesaikan();

        $this->assertCount(2, $hasil['assign']);
        $this->assertCount(1, $hasil['gagal']);
        $this->assertTrue($hasil['serakah']);
    }

    public function test_hasil_deterministik_untuk_seed_yang_sama(): void
    {
        [$a] = $this->acak(20, 5, 25, 10, 5, ['seed' => 11]);
        [$b] = $this->acak(20, 5, 25, 10, 5, ['seed' => 11]);
        [$c] = $this->acak(20, 5, 25, 10, 5, ['seed' => 0]);

        $this->assertSame($a['assign'], $b['assign']);
        $this->assertNotSame($a['assign'], $c['assign']);
    }

    public function test_hunian_tetap_dihormati(): void
    {
        $s = new PenyelesaiJadwal($this->cfg(['hari' => [1]]));
        $s->tetapkan(1, 1, [1], null, 1, 45, 60, 'f1');   // dosen 1 / ruang 1 / kelas 1 pada 07:30-10:00
        $i = $s->tambahVariabel(['id' => 1, 'durasi' => 15, 'dosen' => 1, 'kelas' => [2], 'agama' => null, 'ruang' => [1], 'bobot' => 13]);

        $hasil = $s->selesaikan();

        [$h, $mulai, $ruang] = $hasil['assign'][$i];
        $this->assertGreaterThanOrEqual(60, $mulai);   // tidak boleh sebelum 10:00
        $this->assertSame(1, $ruang);
    }

    public function test_sabtu_dihindari_bila_ada_pilihan_lain(): void
    {
        $s = new PenyelesaiJadwal($this->cfg());
        $i = $s->tambahVariabel(['id' => 1, 'durasi' => 15, 'dosen' => 1, 'kelas' => [1], 'agama' => null, 'ruang' => [1], 'bobot' => 13]);

        $hasil = $s->selesaikan();

        $this->assertNotSame(6, $hasil['assign'][$i][0]);
    }

    // ---------- Tahap 5: pencarian lokal ----------

    public function test_perbaiki_memindahkan_sesi_dari_sabtu_tanpa_pelanggaran(): void
    {
        $s = new PenyelesaiJadwal($this->cfg());
        $vars = [];
        foreach ([1, 2, 3] as $n) {
            $v = ['id' => $n, 'durasi' => 15, 'dosen' => $n, 'kelas' => [1], 'agama' => null, 'ruang' => [1, 2, 3], 'bobot' => 13];
            $i = $s->tambahVariabel($v);
            $vars[$i] = $v;
            $s->tempatkan($i, 6, [45, 60, 78][$n - 1], $n);   // semuanya di Sabtu
        }

        $hasil = $s->perbaiki(20, 10);

        $this->assertGreaterThan(0, $hasil['pindah']);
        foreach ($hasil['assign'] as [$h]) {
            $this->assertNotSame(6, $h);
        }
        $this->assertSame(0, $this->pelanggaran($hasil, $vars));
    }

    public function test_perbaiki_merapatkan_jam_kosong_satu_kelas(): void
    {
        $s = new PenyelesaiJadwal($this->cfg(['hari' => [1]]));
        foreach ([1, 2] as $n) {
            $s->tambahVariabel(['id' => $n, 'durasi' => 15, 'dosen' => $n, 'kelas' => [1], 'agama' => null, 'ruang' => [1, 2], 'bobot' => 13]);
        }
        $s->tempatkan(0, 1, 45, 1);    // 07:30-10:00
        $s->tempatkan(1, 1, 93, 2);    // 15:30-18:00, jam kosong panjang di antaranya

        $hasil = $s->perbaiki(20, 10);

        $a = $hasil['assign'];
        $urut = [$a[0], $a[1]];
        usort($urut, fn ($x, $y) => $x[1] <=> $y[1]);
        $this->assertSame($urut[0][1] + 15, $urut[1][1], 'Kedua sesi seharusnya bersambung tanpa jam kosong.');
    }

    public function test_perbaiki_tidak_memburuk_pada_susunan_hasil_solver(): void
    {
        [$hasil, $vars] = $this->acak(15, 5, 20, 8, 9);
        $this->assertCount(75, $hasil['assign']);

        $s = new PenyelesaiJadwal($this->cfg());
        mt_srand(9);
        $baru = [];
        foreach ($vars as $v) {
            $baru[$s->tambahVariabel($v)] = $v;
        }
        foreach ($hasil['assign'] as $i => [$h, $st, $r]) {
            $s->tempatkan($i, $h, $st, $r);
        }
        $akhir = $s->perbaiki(10, 10);

        $this->assertSame(0, $this->pelanggaran($akhir, $baru));
        $this->assertCount(75, $akhir['assign']);
    }
}
