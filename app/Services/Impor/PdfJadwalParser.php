<?php

namespace App\Services\Impor;

/**
 * Membaca teks hasil ekstraksi PDF jadwal (dipisah per baris) menjadi baris jadwal terstruktur.
 * Murni logika, tanpa database, sehingga mudah diuji.
 *
 * Prinsip: hanya baris yang SEMUA kolomnya terbaca jelas yang diterima. Baris yang jamnya rusak,
 * atau yang kelasnya tidak dapat dipastikan, dilaporkan di 'gagal' dan TIDAK ditebak.
 *
 * Format yang dikenali:
 *  A) Nama MK | SKS | Jam | Hari | Ruang | Dosen, dikelompokkan per blok kelas (label kelas di tengah blok / di baris sendiri).
 *  B) Kelas | Hari | Jam | Nama MK | SKS | Ruang | Dosen (kelas tertulis di setiap baris).
 *  C) Hari | Jam | Nama MK | SKS | Ruang | Dosen (kelas hanya di baris tertentu; dipakai bila batas blok jelas).
 */
class PdfJadwalParser
{
    private const HARI = 'Senin|Selasa|Rabu|Kamis|Jumat|Jum\'at|Sabtu';
    private const JAM = '\d{1,2}[.:]\d{2}';
    private const RUANG = 'LAB\s?\d+|[A-Z]\d{1,2}';
    private const LABEL = '\d\s?[A-Z]{3}\s\d+|\d\sGAB\s\d+\s[A-Z]{3}|\d[A-Z]';

    private const NOMOR_HARI = ['senin' => 1, 'selasa' => 2, 'rabu' => 3, 'kamis' => 4, 'jumat' => 5, "jum'at" => 5, 'sabtu' => 6];

    /**
     * @param  string[]  $baris
     * @return array{baris: array<int,array>, gagal: array<int,array{no:int,teks:string,alasan:string}>}
     */
    public function parse(array $baris): array
    {
        $hasil = [];
        $gagal = [];
        $tunda = [];        // baris menunggu label kelas blok
        $labelBlok = null;
        $ambigu = false;    // setelah konflik label, sisa baris blok tidak dapat diberi kelas

        $tutupBlok = function () use (&$tunda, &$labelBlok, &$hasil, &$gagal, &$ambigu) {
            foreach ($tunda as $r) {
                if ($labelBlok !== null) {
                    $hasil[] = ['kelas' => $labelBlok] + $r;
                } else {
                    $gagal[] = ['no' => $r['no'], 'teks' => $r['teks'], 'alasan' => 'Kelas tidak dapat ditentukan dari PDF.'];
                }
            }
            $tunda = [];
            $labelBlok = null;
            $ambigu = false;
        };

        foreach ($baris as $i => $teks) {
            $no = $i + 1;
            $t = rtrim((string) $teks);
            if (trim($t) === '') {
                continue;
            }

            // Pembatas blok
            if (preg_match('/^\s*KELAS\b/i', $t) && ! preg_match('/' . self::HARI . '/i', $t)) {
                $tutupBlok();
                continue;
            }
            if (preg_match('/^\s*SEMESTER\b/i', $t) || preg_match('/^\s*\d{1,2}\s*$/', $t)) {
                $tutupBlok();
                continue;
            }

            // Label kelas di barisnya sendiri ("4 GAB 1 JAR", "2B")
            if (preg_match('/^\s*(' . self::LABEL . ')\s*$/', $t, $m)) {
                $this->setLabel($m[1], $labelBlok, $tunda, $gagal, $ambigu);
                continue;
            }

            $r = $this->bacaBaris($t, $no);
            if ($r === null) {
                if ($this->miripBaris($t)) {
                    // Label kelas di awal baris yang rusak tetap dipakai sebagai label blok
                    if (preg_match('/^\s*(' . self::LABEL . ')(?:\s{2,}|\t)\S/', $t, $lm)) {
                        $this->setLabel($lm[1], $labelBlok, $tunda, $gagal, $ambigu);
                    }
                    $gagal[] = ['no' => $no, 'teks' => trim($t), 'alasan' => 'Format baris tidak dikenali (jam atau kolom lain tidak terbaca).'];
                }
                continue;
            }
            if (isset($r['galat'])) {
                $gagal[] = ['no' => $no, 'teks' => trim($t), 'alasan' => $r['galat']];
                continue;
            }

            if ($r['kelas'] !== null) {            // format B, atau label di awal baris format A/C
                if ($r['format'] === 'B') {
                    $hasil[] = $r;
                    continue;
                }
                $this->setLabel($r['kelas'], $labelBlok, $tunda, $gagal, $ambigu);
            }
            unset($r['kelas']);
            if ($ambigu) {
                $gagal[] = ['no' => $r['no'], 'teks' => $r['teks'], 'alasan' => 'Batas blok kelas tidak jelas (ada lebih dari satu label kelas tanpa pemisah).'];
                continue;
            }
            $tunda[] = $r;
        }
        $tutupBlok();

        usort($hasil, fn ($a, $b) => $a['no'] <=> $b['no']);
        usort($gagal, fn ($a, $b) => $a['no'] <=> $b['no']);

        return ['baris' => array_map(fn ($r) => array_diff_key($r, ['format' => 1]), $hasil), 'gagal' => $gagal];
    }

    /** Label kedua pada blok yang sama berarti batas blok tidak jelas: semua baris tertunda dilaporkan. */
    private function setLabel(string $label, ?string &$labelBlok, array &$tunda, array &$gagal, bool &$ambigu): void
    {
        $label = trim(preg_replace('/\s+/', ' ', $label));
        if ($labelBlok !== null && $labelBlok !== $label) {
            foreach ($tunda as $r) {
                $gagal[] = ['no' => $r['no'], 'teks' => $r['teks'], 'alasan' => 'Batas blok kelas tidak jelas (ada lebih dari satu label kelas tanpa pemisah).'];
            }
            $tunda = [];
            $ambigu = true;
        }
        $labelBlok = $label;
    }

    private function miripBaris(string $t): bool
    {
        return (bool) preg_match('/\b(' . self::HARI . ')\b/i', $t)
            && ! preg_match('/\b(Hari|Waktu|Mata Kuliah|SKS|Nama Dosen)\b.*\b(Hari|Waktu|Mata Kuliah|SKS|Nama Dosen)\b/i', $t)
            && ! preg_match('/Ketua|Dekan|Mengetahui|Palopo,/i', $t);
    }

    /** @return array|null  null = bukan baris jadwal; ['galat'=>..] = baris jadwal dengan isi tidak valid */
    private function bacaBaris(string $t, int $no): ?array
    {
        $jam = self::JAM;
        $hari = self::HARI;
        $ruang = self::RUANG;
        $label = self::LABEL;

        // A: [label] nama sks jam - jam hari ruang dosen
        if (preg_match("/^\s*(?:(?<k>$label)(?:\s{2,}|\t))?(?<nama>\S.*?)\s+(?<sks>[1-6])\s+(?<m>$jam)\s*-\s*(?<s>$jam)\s+(?<h>$hari)\s+(?<r>$ruang)\s+(?<d>\S.*)$/i", $t, $m)) {
            return $this->susun('A', $m['k'] ?: null, $m, $t, $no);
        }
        // B: kelas hari jam - jam nama sks ruang dosen
        if (preg_match("/^\s*(?<k>(?!(?:$hari)\b)\S.*?)\s+(?<h>$hari)\s+(?<m>$jam)\s*-\s*(?<s>$jam)\s+(?<nama>\S.*?)\s+(?<sks>[1-6])\s+(?<r>$ruang)\s+(?<d>\S.*)$/i", $t, $m)) {
            return $this->susun('B', $m['k'], $m, $t, $no);
        }
        // D: [label] nama sks hari jam - jam ruang dosen
        if (preg_match("/^\s*(?:(?<k>$label)(?:\s{2,}|\t))?(?<nama>\S.*?)\s+(?<sks>[1-6])\s+(?<h>$hari)\s+(?<m>$jam)\s*-\s*(?<s>$jam)\s+(?<r>$ruang)\s+(?<d>\S.*)$/i", $t, $m)) {
            return $this->susun('D', $m['k'] ?: null, $m, $t, $no);
        }
        // C: [label] hari jam - jam nama sks ruang dosen
        if (preg_match("/^\s*(?:(?<k>$label)(?:\s{2,}|\t))?(?<h>$hari)\s+(?<m>$jam)\s*-\s*(?<s>$jam)\s+(?<nama>\S.*?)\s+(?<sks>[1-6])\s+(?<r>$ruang)\s+(?<d>\S.*)$/i", $t, $m)) {
            return $this->susun('C', $m['k'] ?: null, $m, $t, $no);
        }

        return null;
    }

    private function susun(string $format, ?string $kelas, array $m, string $teks, int $no): array
    {
        $mulai = $this->jam($m['m']);
        $selesai = $this->jam($m['s']);
        if ($mulai === null || $selesai === null) {
            return ['galat' => 'Jam tidak valid pada PDF.'];
        }
        if ($selesai <= $mulai) {
            return ['galat' => 'Jam selesai tidak lebih besar dari jam mulai.'];
        }

        return [
            'format'       => $format,
            'no'           => $no,
            'teks'         => trim($teks),
            'kelas'        => $kelas !== null ? trim(preg_replace('/\s+/', ' ', $kelas)) : null,
            'mata_kuliah'  => trim(preg_replace('/\s+/', ' ', $m['nama'])),
            'sks'          => (int) $m['sks'],
            'hari'         => self::NOMOR_HARI[mb_strtolower($m['h'])],
            'jam_mulai'    => $mulai,
            'jam_selesai'  => $selesai,
            'ruangan'      => strtoupper(preg_replace('/\s+/', '', $m['r'])),
            'dosen'        => trim(preg_replace('/\s+/', ' ', $m['d'])),
        ];
    }

    private function jam(string $j): ?string
    {
        [$h, $mnt] = array_map('intval', preg_split('/[.:]/', $j));

        return ($h <= 23 && $mnt <= 59) ? sprintf('%02d:%02d', $h, $mnt) : null;
    }
}
