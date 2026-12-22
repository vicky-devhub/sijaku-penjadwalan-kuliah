<?php

namespace App\Support;

/**
 * Tata letak lembar "Rekap SKS Dosen", mengikuti berkas REKAP SKS DOSEN INFORMATIKA:
 * judul di baris 1-2, judul kolom di baris 4, lalu satu blok per dosen
 * (baris mata kuliah + satu baris TOTAL). Kelas ini murni (tanpa database/Excel) sehingga mudah diuji.
 *
 * Nilai sel: [nilai, jenis] dengan jenis 'teks' | 'angka' | 'rumus'. Teks tidak pernah dianggap rumus.
 */
final class TataRekapSks
{
    public const KOLOM = ['NO', 'NAMA DOSEN', 'KUALIFIKASI', 'STATUS', 'JABATAN FUNGSIONAL', 'JABATAN STRUKTURAL', 'SKS WAJIB',
        'MATA KULIAH YANG DIAMPUH', 'KELAS', 'JUMLAH PESERTA', 'SKS MK', 'PRODI', 'TOTAL SKS', 'BEBAN LEBIH'];

    /** Urutan dan label kelompok dosen (kunci sama dengan Dosen::KATEGORI). */
    public const KELOMPOK = [
        'tetap_prodi'      => 'DOSEN TETAP PRODI',
        'tetap_luar_prodi' => 'DOSEN TETAP DI LUAR PRODI',
        'luar_biasa'       => 'DOSEN LUAR BIASA',
    ];

    /** Kelompok dosen yang kategorinya belum diisi (selalu paling akhir). */
    public const LABEL_KOSONG = 'KATEGORI BELUM DIISI';

    public const BARIS_JUDUL_KOLOM = 4;
    public const BARIS_AWAL = 5;

    /** Kolom yang digabung sepanjang baris mata kuliah satu dosen. */
    private const KOLOM_GABUNG = ['A', 'B', 'C', 'D', 'E', 'F', 'G', 'M', 'N'];

    /** Kunci kelompok baku: kategori dikenal apa adanya, selain itu null. */
    public static function kelompokDari(mixed $kategori): ?string
    {
        return is_string($kategori) && isset(self::KELOMPOK[$kategori]) ? $kategori : null;
    }

    public static function labelKelompok(?string $kategori): string
    {
        return $kategori !== null && isset(self::KELOMPOK[$kategori]) ? self::KELOMPOK[$kategori] : self::LABEL_KOSONG;
    }

    /** Label kelompok hanya dipakai bila minimal satu dosen sudah berkategori. */
    public static function berlabel(array $dosen): bool
    {
        foreach ($dosen as $d) {
            if (self::kelompokDari($d['kategori'] ?? null) !== null) {
                return true;
            }
        }

        return false;
    }

    /**
     * Urutkan per kelompok (Tetap Prodi, Tetap Luar Prodi, Luar Biasa, belum diisi); urutan di dalam kelompok tetap.
     *
     * @param  list<array<string,mixed>>  $dosen
     * @return list<array<string,mixed>>
     */
    public static function urutkan(array $dosen): array
    {
        $peringkat = array_flip(array_keys(self::KELOMPOK));
        $dosen = array_values($dosen);
        $indeks = array_keys($dosen);
        usort($indeks, function ($a, $b) use ($dosen, $peringkat) {
            $ra = $peringkat[self::kelompokDari($dosen[$a]['kategori'] ?? null)] ?? count($peringkat);
            $rb = $peringkat[self::kelompokDari($dosen[$b]['kategori'] ?? null)] ?? count($peringkat);

            return $ra <=> $rb ?: $a <=> $b;           // stabil
        });

        return array_map(fn ($i) => $dosen[$i], $indeks);
    }

    /**
     * @param  list<array{nama:string,kualifikasi:string,status:string,fungsional:string,struktural:string,wajib:int,
     *                    baris:list<array{mk:string,kelas:string,peserta:?int,sks:int,prodi:string}>}>  $dosen
     * Dosen diharapkan sudah berurutan (lihat urutkan()). Bila ada yang berkategori, tiap kelompok diawali satu baris label
     * (digabung A:N) dan nomor urut dimulai dari 1 lagi di setiap kelompok.
     *
     * @return array{sel:array<string,array{0:mixed,1:string}>,gabung:list<string>,blok:list<array{awal:int,akhir:int,total:int}>,label:list<int>,terakhir:int}
     */
    public static function rencana(string $judul, string $subjudul, array $dosen): array
    {
        $sel = ['A1' => [$judul, 'teks'], 'A2' => [$subjudul, 'teks']];
        $gabung = ['A1:N1', 'A2:N2'];

        foreach (self::KOLOM as $i => $nama) {
            $sel[chr(65 + $i) . self::BARIS_JUDUL_KOLOM] = [$nama, 'teks'];
        }

        $blok = [];
        $label = [];
        $berlabel = self::berlabel($dosen);
        $kelompokSaatIni = false;                    // false = belum ada kelompok; null = kelompok "belum diisi"
        $no = 0;
        $r = self::BARIS_AWAL;
        foreach (array_values($dosen) as $d) {
            if ($berlabel) {
                $kelompok = self::kelompokDari($d['kategori'] ?? null);
                if ($kelompok !== $kelompokSaatIni) {
                    $kelompokSaatIni = $kelompok;
                    $sel["A$r"] = [self::labelKelompok($kelompok), 'teks'];
                    $gabung[] = "A$r:N$r";
                    $label[] = $r;
                    $r++;
                    $no = 0;
                }
            }
            $no++;

            $baris = $d['baris'] ?: [null];           // dosen tanpa beban tetap satu baris kosong
            $awal = $r;
            $akhir = $r + count($baris) - 1;
            $total = $akhir + 1;

            $sel["A$awal"] = [$no, 'angka'];
            $sel["B$awal"] = [$d['nama'], 'teks'];
            $sel["C$awal"] = [$d['kualifikasi'], 'teks'];
            $sel["D$awal"] = [$d['status'], 'teks'];
            $sel["E$awal"] = [$d['fungsional'], 'teks'];
            $sel["F$awal"] = [$d['struktural'], 'teks'];
            $sel["G$awal"] = [$d['wajib'], 'angka'];
            $sel["M$awal"] = ["=K$total", 'rumus'];
            $sel["N$awal"] = ["=M$awal-G$awal", 'rumus'];

            foreach ($baris as $k => $b) {
                if ($b === null) {
                    continue;
                }
                $n = $awal + $k;
                $sel["H$n"] = [$b['mk'], 'teks'];
                $sel["I$n"] = [$b['kelas'], 'teks'];
                if ($b['peserta'] !== null) {
                    $sel["J$n"] = [$b['peserta'], 'angka'];
                }
                $sel["K$n"] = [$b['sks'], 'angka'];
                $sel["L$n"] = [$b['prodi'], 'teks'];
            }

            $jumlahMk = count(array_unique(array_map(fn ($b) => mb_strtolower($b['mk']), array_filter($baris))));
            $sel["G$total"] = ['TOTAL ', 'teks'];
            $sel["H$total"] = [$jumlahMk . ' Mata kuliah', 'teks'];
            $sel["I$total"] = ["=COUNTA(I$awal:I$akhir) & \" Kelas\"", 'rumus'];
            $sel["J$total"] = ["=SUM(J$awal:J$akhir)", 'rumus'];
            $sel["K$total"] = ["=SUM(K$awal:K$akhir)", 'rumus'];

            if ($akhir > $awal) {
                foreach (self::KOLOM_GABUNG as $kol) {
                    $gabung[] = "$kol$awal:$kol$akhir";
                }
            }

            $blok[] = ['awal' => $awal, 'akhir' => $akhir, 'total' => $total];
            $r = $total + 1;
        }

        return ['sel' => $sel, 'gabung' => $gabung, 'blok' => $blok, 'label' => $label, 'terakhir' => max($r - 1, self::BARIS_JUDUL_KOLOM)];
    }
}
