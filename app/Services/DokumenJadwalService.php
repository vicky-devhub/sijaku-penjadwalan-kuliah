<?php

namespace App\Services;

use App\Models\Jadwal;
use Illuminate\Support\Collection;

/**
 * Menyusun dokumen jadwal resmi dalam dua format:
 *  - mahasiswa : per semester, per kelas (blok), diurutkan menurut nama mata kuliah, dengan total SKS per kelas;
 *                mata kuliah Pendidikan Agama (kelas ISLAM/PROTESTAN/KATOLIK/HINDU) dipisah di bagian tersendiri.
 *  - dosen     : rekap per dosen (urut abjad), dua susunan kolom mengikuti contoh PDF prodi.
 *
 * Fungsi susun* murni (tanpa database) agar mudah diuji; dariJadwal() mengubah model menjadi baris datar.
 */
class DokumenJadwalService
{
    public const HARI = [1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu'];

    /** Kelas Pendidikan Agama: awalan kode kelas. */
    private const POLA_AGAMA = '/^(ISLAM|PROTESTAN|KATOLIK|HINDU)\b/i';

    public const JUDUL_MAHASISWA = ['KELAS', 'Nama Mata Kuliah', 'SKS', 'JAM', 'HARI', 'RUANGAN', 'NAMA DOSEN'];

    /** Susunan dosen: 'hari' = HARI JAM KELAS MATA KULIAH DOSEN RUANGAN SKS; 'kelas' = KELAS Mata Kuliah SKS JAM HARI RUANGAN DOSEN. */
    public const SUSUNAN_DOSEN = [
        'hari'  => ['HARI', 'JAM', 'KELAS', 'MATA KULIAH', 'DOSEN', 'RUANGAN', 'SKS'],
        'kelas' => ['KELAS', 'Nama Mata Kuliah', 'SKS', 'JAM', 'HARI', 'RUANGAN', 'NAMA DOSEN'],
    ];

    /** Susunan bawaan: mengikuti kebiasaan prodi (genap = hari dulu, ganjil = kelas dulu). */
    public static function susunanBawaan(string $periode): string
    {
        return $periode === 'genap' ? 'hari' : 'kelas';
    }

    /**
     * @param  Collection<int,Jadwal>  $jadwal  relasi kelas.semester, mataKuliah, dosen, ruangan, penugasan.mataKuliah harus dimuat
     * @return array<int,array>
     */
    public function dariJadwal(Collection $jadwal): array
    {
        return $jadwal->map(fn (Jadwal $j) => [
            'kelas'   => $j->kelas->map(fn ($k) => ['kode' => $k->kode, 'semester' => (int) ($k->semester->angka ?? 0)])->sortBy('kode', SORT_NATURAL | SORT_FLAG_CASE)->values()->all(),
            'mk'      => $j->mataKuliah->nama,
            'agama'   => $j->mataKuliah->agama_khusus,
            'sks'     => $j->penugasan->sks_efektif,
            'hari'    => (int) $j->hari,
            'mulai'   => substr($j->jam_mulai, 0, 5),
            'selesai' => substr($j->jam_selesai, 0, 5),
            'ruang'   => $j->ruangan?->kode ?? '',
            'dosen'   => $j->dosen?->nama_lengkap ?? '',
        ])->all();
    }

    public static function jam(string $mulai, string $selesai): string
    {
        return str_replace(':', '.', $mulai) . ' - ' . str_replace(':', '.', $selesai);
    }

    // ---------------------------------------------------------------- mahasiswa

    /**
     * @param  array<int,array>  $baris  hasil dariJadwal()
     * @return array{semester:array<int,array<int,array{kelas:string,baris:array,total:int}>>,agama:array<int,array>}
     */
    public function susunMahasiswa(array $baris): array
    {
        $blok = [];     // semester => kode kelas => baris
        $agama = [];

        foreach ($baris as $r) {
            $kodeAgama = (bool) array_filter(array_column($r['kelas'], 'kode'), fn ($k) => preg_match(self::POLA_AGAMA, $k));
            $tampil = [
                'mk' => $r['mk'], 'sks' => $r['sks'], 'jam' => self::jam($r['mulai'], $r['selesai']), 'hari' => self::HARI[$r['hari']] ?? '-',
                'ruang' => $r['ruang'], 'dosen' => $r['dosen'], '_urut' => [mb_strtolower($r['mk']), $r['mulai']],
            ];

            if ($r['agama'] && $kodeAgama) {
                $agama[] = $tampil + ['kelas' => implode(', ', array_column($r['kelas'], 'kode')), '_kelas' => $r['kelas'][0]['kode'] ?? ''];
                continue;
            }
            foreach ($r['kelas'] as $k) {
                $blok[$k['semester']][$k['kode']][] = $tampil;
            }
        }

        ksort($blok);
        $semester = [];
        foreach ($blok as $angka => $daftarKelas) {
            uksort($daftarKelas, fn ($a, $b) => strnatcasecmp($a, $b));
            foreach ($daftarKelas as $kode => $isi) {
                usort($isi, fn ($a, $b) => $a['_urut'] <=> $b['_urut']);
                $semester[$angka][] = [
                    'kelas' => $kode,
                    'baris' => array_map(fn ($x) => array_diff_key($x, ['_urut' => 1]), $isi),
                    'total' => array_sum(array_column($isi, 'sks')),
                ];
            }
        }

        usort($agama, fn ($a, $b) => strnatcasecmp($a['_kelas'], $b['_kelas']) ?: $a['_urut'] <=> $b['_urut']);
        $agama = array_map(fn ($x) => array_diff_key($x, ['_urut' => 1, '_kelas' => 1]), $agama);

        return ['semester' => $semester, 'agama' => $agama];
    }

    /** Baris untuk Excel: judul semester, baris kelas (label hanya di baris pertama), total SKS, dan bagian agama. */
    public function barisExcelMahasiswa(array $susun): array
    {
        $hasil = [];
        foreach ($susun['semester'] as $angka => $daftar) {
            $hasil[] = ["SEMESTER $angka", '', '', '', '', '', ''];
            foreach ($daftar as $blok) {
                foreach ($blok['baris'] as $i => $b) {
                    $hasil[] = [$i === 0 ? $blok['kelas'] : '', $b['mk'], $b['sks'], $b['jam'], $b['hari'], $b['ruang'], $b['dosen']];
                }
                $hasil[] = ['', 'Total SKS', $blok['total'], '', '', '', ''];
            }
            $hasil[] = array_fill(0, 7, '');
        }
        if ($susun['agama']) {
            $hasil[] = ['MATA KULIAH PENDIDIKAN AGAMA', '', '', '', '', '', ''];
            foreach ($susun['agama'] as $b) {
                $hasil[] = [$b['kelas'], $b['mk'], $b['sks'], $b['jam'], $b['hari'], $b['ruang'], $b['dosen']];
            }
        }

        return $hasil;
    }

    // ---------------------------------------------------------------- dosen

    /**
     * @param  array<int,array>  $baris
     * @return array<int,array{dosen:string,hari:string,jam:string,kelas:string,mk:string,ruang:string,sks:int}>
     */
    public function susunDosen(array $baris): array
    {
        $daftar = array_map(fn ($r) => [
            'dosen' => $r['dosen'], 'hari' => self::HARI[$r['hari']] ?? '-', 'jam' => self::jam($r['mulai'], $r['selesai']),
            'kelas' => implode(', ', array_column($r['kelas'], 'kode')), 'mk' => $r['mk'], 'ruang' => $r['ruang'], 'sks' => $r['sks'],
            '_hari' => $r['hari'], '_mulai' => $r['mulai'],
        ], $baris);

        usort($daftar, function ($a, $b) {
            // dosen kosong ditaruh paling akhir
            return [$a['dosen'] === '' ? 1 : 0, mb_strtolower($a['dosen']), $a['_hari'], $a['_mulai'], $a['kelas']]
                <=> [$b['dosen'] === '' ? 1 : 0, mb_strtolower($b['dosen']), $b['_hari'], $b['_mulai'], $b['kelas']];
        });

        return array_map(fn ($x) => array_diff_key(['dosen' => $x['dosen'] !== '' ? $x['dosen'] : '(Tanpa dosen)'] + $x, ['_hari' => 1, '_mulai' => 1]), $daftar);
    }

    /** Ubah hasil susunDosen() menjadi baris kolom sesuai susunan ('hari' atau 'kelas'). */
    public function barisDosen(array $susun, string $susunan): array
    {
        return array_map(fn ($r) => $susunan === 'hari'
            ? [$r['hari'], $r['jam'], $r['kelas'], $r['mk'], $r['dosen'], $r['ruang'], $r['sks']]
            : [$r['kelas'], $r['mk'], $r['sks'], $r['jam'], $r['hari'], $r['ruang'], $r['dosen']], $susun);
    }

    public static function tanggalIndonesia(\DateTimeInterface $t): string
    {
        $bulan = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

        return (int) $t->format('j') . ' ' . $bulan[(int) $t->format('n')] . ' ' . $t->format('Y');
    }
}
