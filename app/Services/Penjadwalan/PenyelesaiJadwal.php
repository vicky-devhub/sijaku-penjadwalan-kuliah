<?php

namespace App\Services\Penjadwalan;

/**
 * Penyelesai CSP (Constraint Satisfaction Problem) untuk penjadwalan otomatis.
 * Kelas ini murni PHP: tidak menyentuh database, sehingga mudah diuji.
 *
 * Variabel : satu penugasan (mata kuliah + dosen + kelas-kelas) yang belum dijadwalkan.
 * Domain   : pasangan (hari, jam mulai) pada grid waktu, ditambah satu ruangan yang kosong.
 * Batasan keras:
 *   - dosen, ruangan, dan kelas tidak boleh dipakai ganda (dua MK Agama berbeda pada kelas sama dikecualikan);
 *   - di dalam jam operasional, tidak menyentuh istirahat, tidak menyentuh jeda Jumat;
 *   - dosen tidak boleh dijadwalkan pada waktu "tidak bisa"; ruangan tidak boleh pada waktu tertutup.
 * Batasan lunak (biaya/penalti, dipakai untuk mengurutkan nilai): hindari Sabtu, sebar beban per hari,
 *   jam lebih pagi, preferensi dosen.
 *
 * Strategi: MRV (variabel dengan sisa nilai paling sedikit dipilih lebih dulu, seri dipecah dengan bobot),
 * forward checking (sisa nilai dihitung ulang terhadap hunian terkini), backtracking kronologis dengan
 * anggaran mundur dan batas waktu. Bila anggaran habis, variabel yang buntu dilewati (dilaporkan gagal)
 * dan pencarian dilanjutkan secara serakah agar sisa penugasan tetap terjadwal.
 *
 * Satuan waktu internal: unit 10 menit (07:30 = 45).
 */
final class PenyelesaiJadwal
{
    public const UNIT = 10;

    private array $vars = [];
    private array $domain = [];
    private array $belum = [];
    private array $gagal = [];
    private array $assign = [];
    private array $cache = [];
    private array $tetangga = [];

    private array $dosenOcc = [];
    private array $ruangOcc = [];
    private array $kelasOcc = [];
    private array $bebanKelas = [];
    private array $bebanDosen = [];
    private array $sesiKelas = [];
    private array $grid = [];

    private int $node = 0;
    private int $sisaMundur;
    private int $mundurTerpakai = 0;
    private bool $menyerah = false;
    private bool $waktuHabis = false;
    private bool $serakah = false;
    private float $batas = 0.0;
    private float $mulaiWaktu = 0.0;

    /**
     * @param array{hari:int[],buka:int,tutup:int,ist_mulai:int,ist_selesai:int,jumat_mulai:int,jumat_selesai:int,langkah:int,
     *              hindari_sabtu:bool,seed:int,maks_detik:int,maks_mundur:int,
     *              dosen_tidak_bisa:array,dosen_preferensi:array,ruang_tutup:array} $cfg
     */
    public function __construct(private array $cfg)
    {
        $this->sisaMundur = (int) $cfg['maks_mundur'];
        $grid = [];
        for ($u = $cfg['buka']; $u < $cfg['tutup']; $u += $cfg['langkah']) {
            $grid[$u] = true;
        }
        for ($u = $cfg['ist_selesai']; $u < $cfg['tutup']; $u += $cfg['langkah']) {
            $grid[$u] = true;
        }
        ksort($grid);
        $this->grid = array_keys($grid);
    }

    /** Daftarkan jadwal yang sudah ada sebagai hunian tetap. */
    public function tetapkan(?int $dosen, ?int $ruang, array $kelas, ?string $agama, int $hari, int $mulai, int $selesai, string $kunci): void
    {
        $this->tempati($dosen, $ruang, $kelas, $agama, $hari, $mulai, $selesai, $kunci, 1);
    }

    /**
     * @param array{id:int,durasi:int,dosen:?int,kelas:int[],agama:?string,ruang:int[],bobot:int} $v
     * @return int indeks variabel
     */
    public function tambahVariabel(array $v): int
    {
        $this->vars[] = $v;

        return array_key_last($this->vars);
    }

    /** @return array{assign:array,gagal:array,node:int,mundur:int,menyerah:bool,waktu_habis:bool,serakah:bool,detik:float} */
    public function selesaikan(): array
    {
        $this->mulaiWaktu = microtime(true);
        $this->batas = $this->mulaiWaktu + max(1, (int) $this->cfg['maks_detik']);

        foreach ($this->vars as $i => $v) {
            $this->domain[$i] = $this->bangunDomain($v);
            $this->belum[$i] = true;
        }
        $this->bangunTetangga();

        if (! $this->cari()) {
            // Seluruh ruang pencarian habis diperiksa: tidak ada susunan yang memuat semua penugasan.
            // Ulangi tanpa mundur agar sebanyak mungkin penugasan tetap terjadwal.
            $this->serakah = true;
            $this->cari();
        }

        foreach (array_keys($this->gagal) as $i) {
            $this->gagal[$i] = $this->alasan($i);
        }
        foreach (array_keys($this->belum) as $i) {   // tersisa bila pencarian terhenti
            $this->gagal[$i] = $this->alasan($i);
        }

        return [
            'assign'      => $this->assign,
            'gagal'       => $this->gagal,
            'node'        => $this->node,
            'mundur'      => $this->mundurTerpakai,
            'menyerah'    => $this->menyerah,
            'waktu_habis' => $this->waktuHabis,
            'serakah'     => $this->serakah,
            'detik'       => round(microtime(true) - $this->mulaiWaktu, 2),
        ];
    }

    /**
     * Pasang susunan yang sudah ada (mis. isi simulasi) sebagai titik awal perbaikan.
     * Harus dipanggil setelah semua variabel terdaftar dan sebelum perbaiki().
     */
    public function tempatkan(int $i, int $hari, int $mulai, int $ruang): void
    {
        $this->domain[$i] ??= $this->bangunDomain($this->vars[$i]);
        $this->pasang($i, $hari, $mulai, $ruang);
    }

    /**
     * Pencarian lokal: tiap penugasan dicabut lalu dipasang kembali pada posisi berpenalti terendah.
     * Hanya berpindah bila penalti benar-benar turun, sehingga batasan keras tidak pernah dilanggar.
     * @return array{assign:array,pindah:int,putaran:int,detik:float}
     */
    public function perbaiki(int $maksPutaran = 20, int $maksDetik = 20): array
    {
        $mulai = microtime(true);
        $batas = $mulai + max(1, $maksDetik);
        $pindah = 0;
        $putaran = 0;

        for ($p = 1; $p <= $maksPutaran; $p++) {
            $putaran = $p;
            $gerak = 0;
            foreach (array_keys($this->assign) as $i) {
                if (microtime(true) > $batas) {
                    break 2;
                }
                [$h, $s, $r] = $this->assign[$i];
                $v = $this->vars[$i];
                $this->lepas($i);
                unset($this->belum[$i]);
                $lama = $this->penalti($v, $h, $s, $i);
                $nilai = $this->nilai($i);
                if ($nilai && $nilai[0][0] < $lama - 0.001) {
                    $this->pasang($i, $nilai[0][1], $nilai[0][2], $nilai[0][3]);
                    $gerak++;
                } else {
                    $this->pasang($i, $h, $s, $r);
                }
            }
            $pindah += $gerak;
            if ($gerak === 0) {
                break;
            }
        }

        return ['assign' => $this->assign, 'pindah' => $pindah, 'putaran' => $putaran, 'detik' => round(microtime(true) - $mulai, 2)];
    }

    // ------------------------------------------------------------------ pencarian

    private function cari(): bool
    {
        if (microtime(true) > $this->batas) {
            $this->menyerah = true;
            $this->waktuHabis = true;
        }
        if (! $this->belum) {
            return true;
        }

        // MRV: sisa nilai paling sedikit; seri -> bobot terbesar; seri -> indeks terkecil
        $pilih = null;
        $minC = PHP_INT_MAX;
        $minB = -1;
        foreach (array_keys($this->belum) as $i) {
            $c = $this->cache[$i] ??= $this->hitung($i);
            $b = $this->vars[$i]['bobot'];
            if ($c < $minC || ($c === $minC && ($b > $minB || ($b === $minB && $i < $pilih)))) {
                $pilih = $i;
                $minC = $c;
                $minB = $b;
            }
        }

        if ($minC === 0) {
            if ($this->bolehMundur()) {
                return false;
            }
            $this->lewati($pilih);

            return $this->cari();
        }

        foreach ($this->nilai($pilih) as [, $hari, $mulai, $ruang]) {
            $this->pasang($pilih, $hari, $mulai, $ruang);
            $this->node++;
            if ($this->cari()) {
                return true;
            }
            $this->lepas($pilih);
        }

        // semua nilai buntu (misalnya semua ruangan terpakai)
        if ($this->bolehMundur()) {
            return false;
        }
        $this->lewati($pilih);

        return $this->cari();
    }

    private function bolehMundur(): bool
    {
        if ($this->menyerah || $this->serakah) {
            return false;
        }
        if ($this->sisaMundur <= 0) {
            $this->menyerah = true;

            return false;
        }
        $this->sisaMundur--;
        $this->mundurTerpakai++;

        return true;
    }

    private function lewati(int $i): void
    {
        unset($this->belum[$i], $this->cache[$i]);
        $this->gagal[$i] = '';
    }

    /** Nilai yang masih layak untuk variabel $i, terurut dari penalti terendah. */
    private function nilai(int $i): array
    {
        $v = $this->vars[$i];
        $hasil = [];
        foreach ($this->domain[$i] as [$h, $s]) {
            $e = $s + $v['durasi'];
            if (! $this->dosenBebas($v['dosen'], $h, $s, $e) || ! $this->kelasBebas($v['kelas'], $v['agama'], $h, $s, $e)) {
                continue;
            }
            $r = $this->pilihRuang($v['ruang'], $h, $s, $e);
            if ($r === null) {
                continue;
            }
            $hasil[] = [$this->penalti($v, $h, $s, $i), $h, $s, $r];
        }
        usort($hasil, fn ($a, $b) => [$a[0], $a[1], $a[2]] <=> [$b[0], $b[1], $b[2]]);

        return $hasil;
    }

    /** Jumlah (hari, jam) yang masih bebas bagi dosen dan kelas (ruangan diperiksa saat memilih nilai). */
    private function hitung(int $i): int
    {
        $v = $this->vars[$i];
        if (! $v['ruang']) {
            return 0;
        }
        $n = 0;
        foreach ($this->domain[$i] as [$h, $s]) {
            $e = $s + $v['durasi'];
            if ($this->dosenBebas($v['dosen'], $h, $s, $e) && $this->kelasBebas($v['kelas'], $v['agama'], $h, $s, $e)) {
                $n++;
            }
        }

        return $n;
    }

    private function penalti(array $v, int $h, int $s, int $i): float
    {
        $p = 0.0;
        if ($h === 6 && $this->cfg['hindari_sabtu']) {
            $p += 50;
        }
        if ($h === 5) {
            $p += 4;
        }
        foreach ($v['kelas'] as $k) {
            $beban = $this->bebanKelas[$k][$h] ?? 0;
            $p += 10 * $beban + 30 * max(0, $beban - 2);
        }
        if ($v['dosen']) {
            $p += 5 * ($this->bebanDosen[$v['dosen']][$h] ?? 0);
            $e = $s + $v['durasi'];
            foreach ($this->cfg['dosen_preferensi'][$v['dosen']][$h] ?? [] as [$ps, $pe]) {
                if ($s >= $ps && $e <= $pe) {
                    $p -= 6;
                    break;
                }
            }
        }
        $p += $this->penaltiCelah($v['kelas'], $h, $s, $s + $v['durasi']);   // kuliah kelas dirapatkan, tanpa jam kosong
        $p += (($s - $this->cfg['buka']) * self::UNIT / 60) * 0.5;   // lebih pagi lebih disukai
        if ($this->cfg['seed'] !== 0) {
            $p += (crc32($this->cfg['seed'] . ":$i:$h:$s") % 100) / 1000;
        }

        return $p;
    }

    /** 2 poin per jam kosong (di luar istirahat) antara sesi ini dan sesi terdekat kelas yang sama pada hari itu. */
    private function penaltiCelah(array $kelas, int $h, int $s, int $e): float
    {
        $p = 0.0;
        foreach ($kelas as $k) {
            $terdekat = null;
            foreach ($this->sesiKelas[$k][$h] ?? [] as [$s2, $e2]) {
                if ($s2 >= $e) {
                    [$a, $b] = [$e, $s2];
                } elseif ($s >= $e2) {
                    [$a, $b] = [$e2, $s];
                } else {
                    $terdekat = 0;
                    break;
                }
                $celah = ($b - $a) - max(0, min($b, $this->cfg['ist_selesai']) - max($a, $this->cfg['ist_mulai']));
                $terdekat = $terdekat === null ? $celah : min($terdekat, $celah);
            }
            if ($terdekat) {
                $p += $terdekat * self::UNIT / 60 * 2;
            }
        }

        return $p;
    }

    // ------------------------------------------------------------------ pasang / lepas

    private function pasang(int $i, int $h, int $s, int $r): void
    {
        $v = $this->vars[$i];
        $this->tempati($v['dosen'], $r, $v['kelas'], $v['agama'], $h, $s, $s + $v['durasi'], "v$i", 1);
        foreach ($v['kelas'] as $k) {
            $this->bebanKelas[$k][$h] = ($this->bebanKelas[$k][$h] ?? 0) + 1;
        }
        if ($v['dosen']) {
            $this->bebanDosen[$v['dosen']][$h] = ($this->bebanDosen[$v['dosen']][$h] ?? 0) + 1;
        }
        $this->assign[$i] = [$h, $s, $r];
        unset($this->belum[$i]);
        $this->batalkanCache($i);
    }

    private function lepas(int $i): void
    {
        [$h, $s, $r] = $this->assign[$i];
        $v = $this->vars[$i];
        $this->tempati($v['dosen'], $r, $v['kelas'], $v['agama'], $h, $s, $s + $v['durasi'], "v$i", -1);
        foreach ($v['kelas'] as $k) {
            $this->bebanKelas[$k][$h]--;
        }
        if ($v['dosen']) {
            $this->bebanDosen[$v['dosen']][$h]--;
        }
        unset($this->assign[$i]);
        $this->belum[$i] = true;
        $this->batalkanCache($i);
    }

    private function batalkanCache(int $i): void
    {
        unset($this->cache[$i]);
        foreach ($this->tetangga[$i] ?? [] as $j) {
            unset($this->cache[$j]);
        }
    }

    private function tempati(?int $dosen, ?int $ruang, array $kelas, ?string $agama, int $h, int $s, int $e, string $kunci, int $arah): void
    {
        for ($u = $s; $u < $e; $u++) {
            if ($dosen) {
                $n = ($this->dosenOcc[$dosen][$h][$u] ?? 0) + $arah;
                $n > 0 ? $this->dosenOcc[$dosen][$h][$u] = $n : $this->hapusKunci($this->dosenOcc[$dosen][$h], $u);
            }
            if ($ruang) {
                $n = ($this->ruangOcc[$ruang][$h][$u] ?? 0) + $arah;
                $n > 0 ? $this->ruangOcc[$ruang][$h][$u] = $n : $this->hapusKunci($this->ruangOcc[$ruang][$h], $u);
            }
            foreach ($kelas as $k) {
                if ($arah > 0) {
                    $this->kelasOcc[$k][$h][$u][$kunci] = $agama ?? '';
                } else {
                    unset($this->kelasOcc[$k][$h][$u][$kunci]);
                }
            }
        }
        foreach ($kelas as $k) {
            if ($arah > 0) {
                $this->sesiKelas[$k][$h][$kunci] = [$s, $e];
            } else {
                unset($this->sesiKelas[$k][$h][$kunci]);
            }
        }
    }

    private function hapusKunci(array &$arr, int $k): void
    {
        unset($arr[$k]);
    }

    // ------------------------------------------------------------------ pemeriksaan

    private function dosenBebas(?int $d, int $h, int $s, int $e): bool
    {
        if (! $d || empty($this->dosenOcc[$d][$h])) {
            return true;
        }
        for ($u = $s; $u < $e; $u++) {
            if (isset($this->dosenOcc[$d][$h][$u])) {
                return false;
            }
        }

        return true;
    }

    private function ruangBebas(int $r, int $h, int $s, int $e): bool
    {
        foreach ($this->cfg['ruang_tutup'][$r][$h] ?? [] as [$ts, $te]) {
            if ($s < $te && $e > $ts) {
                return false;
            }
        }
        if (empty($this->ruangOcc[$r][$h])) {
            return true;
        }
        for ($u = $s; $u < $e; $u++) {
            if (isset($this->ruangOcc[$r][$h][$u])) {
                return false;
            }
        }

        return true;
    }

    private function kelasBebas(array $kelas, ?string $agama, int $h, int $s, int $e): bool
    {
        foreach ($kelas as $k) {
            if (empty($this->kelasOcc[$k][$h])) {
                continue;
            }
            for ($u = $s; $u < $e; $u++) {
                foreach ($this->kelasOcc[$k][$h][$u] ?? [] as $tag) {
                    // dua MK agama berbeda tidak diikuti mahasiswa yang sama
                    if (! ($agama && $tag !== '' && $tag !== $agama)) {
                        return false;
                    }
                }
            }
        }

        return true;
    }

    private function pilihRuang(array $daftar, int $h, int $s, int $e): ?int
    {
        foreach ($daftar as $r) {
            if ($this->ruangBebas($r, $h, $s, $e)) {
                return $r;
            }
        }

        return null;
    }

    // ------------------------------------------------------------------ persiapan

    private function bangunDomain(array $v): array
    {
        $c = $this->cfg;
        $dom = [];
        foreach ($c['hari'] as $h) {
            foreach ($this->grid as $s) {
                $e = $s + $v['durasi'];
                if ($e > $c['tutup'] || ($s < $c['ist_selesai'] && $e > $c['ist_mulai'])) {
                    continue;
                }
                if ($h === 5 && $s < $c['jumat_selesai'] && $e > $c['jumat_mulai']) {
                    continue;
                }
                foreach ($c['dosen_tidak_bisa'][$v['dosen']][$h] ?? [] as [$ts, $te]) {
                    if ($s < $te && $e > $ts) {
                        continue 2;
                    }
                }
                $dom[] = [$h, $s];
            }
        }

        return $dom;
    }

    private function bangunTetangga(): void
    {
        $perDosen = [];
        $perKelas = [];
        foreach ($this->vars as $i => $v) {
            if ($v['dosen']) {
                $perDosen[$v['dosen']][] = $i;
            }
            foreach ($v['kelas'] as $k) {
                $perKelas[$k][] = $i;
            }
        }
        foreach ($this->vars as $i => $v) {
            $t = [];
            foreach ($perDosen[$v['dosen']] ?? [] as $j) {
                $t[$j] = true;
            }
            foreach ($v['kelas'] as $k) {
                foreach ($perKelas[$k] as $j) {
                    $t[$j] = true;
                }
            }
            unset($t[$i]);
            $this->tetangga[$i] = array_keys($t);
        }
    }

    private function alasan(int $i): string
    {
        $v = $this->vars[$i];
        if (! $v['ruang']) {
            return 'Tidak ada ruangan aktif yang dapat dipakai.';
        }
        if (! $this->domain[$i]) {
            return 'Tidak ada slot waktu yang valid (durasi terlalu panjang, bertabrakan dengan istirahat, atau dosen tidak tersedia pada seluruh jam kuliah).';
        }
        $dosen = $kelas = $ruang = 0;
        foreach ($this->domain[$i] as [$h, $s]) {
            $e = $s + $v['durasi'];
            if (! $this->dosenBebas($v['dosen'], $h, $s, $e)) {
                $dosen++;
            } elseif (! $this->kelasBebas($v['kelas'], $v['agama'], $h, $s, $e)) {
                $kelas++;
            } else {
                $ruang++;
            }
        }

        return sprintf(
            'Dari %d slot yang mungkin: %d terbentur jadwal dosen, %d terbentur jadwal kelas, %d tidak memiliki ruangan kosong.',
            count($this->domain[$i]), $dosen, $kelas, $ruang
        );
    }
}
