<?php

namespace App\Support;

/**
 * Menggabungkan variasi penulisan nama dosen hasil baca PDF.
 * Variasi yang kunci namanya sama dianggap satu orang; penulisan yang paling sering muncul dipilih.
 * Kunci yang berbeda tetapi sangat mirip (mis. Hedi/Hedy) TIDAK digabung otomatis, hanya diberi catatan.
 *
 * Murni logika (tanpa database) agar mudah diuji.
 *
 * @param  array<int, array{0:string,1:int}>  $mentah  daftar [nama seperti di PDF, jumlah kemunculan]
 * @param  callable(string):string            $buatKunci  mis. [Dosen::class, 'buatNamaKunci']
 * @return array<int, array{nama_lengkap:string,nama_kunci:string,catatan:?string}>
 */
class PengelompokDosen
{
    public static function kelompokkan(array $mentah, callable $buatKunci): array
    {
        $grup = [];
        foreach ($mentah as [$nama, $jumlah]) {
            $rapi  = self::rapikan($nama);
            $kunci = $buatKunci($rapi);
            if ($kunci === '') {
                continue;
            }
            $grup[$kunci][] = ['asli' => $nama, 'rapi' => $rapi, 'jumlah' => $jumlah];
        }

        $hasil = [];
        foreach ($grup as $kunci => $varian) {
            usort($varian, fn ($a, $b) => [$b['jumlah'], self::skorBuruk($a['rapi']), -strlen($a['rapi'])]
                <=> [$a['jumlah'], self::skorBuruk($b['rapi']), -strlen($b['rapi'])]);

            $terpilih = $varian[0]['rapi'];
            $catatan  = [];

            // Perbedaan yang hanya titik akhir / huruf besar-kecil tidak perlu dicatat
            $polos = fn (string $t) => mb_strtolower(rtrim($t, '.'));
            $lain = array_values(array_unique(array_filter(
                array_map(fn ($v) => $v['rapi'], $varian),
                fn ($r) => $polos($r) !== $polos($terpilih)
            )));
            if ($lain) {
                $catatan[] = 'Penulisan lain di PDF (digabung): ' . implode(' | ', $lain);
            }
            if (preg_match('/,\.|[A-Za-z],[A-Za-z]/', $varian[0]['asli'])) {
                $catatan[] = 'Penulisan gelar pada PDF tampak tidak lazim: ' . $varian[0]['asli'];
            }

            $hasil[$kunci] = ['nama_lengkap' => $terpilih, 'nama_kunci' => $kunci, 'catatan' => $catatan ? implode('; ', $catatan) : null];
        }

        // Tandai pasangan kunci yang sangat mirip
        $kunciList = array_keys($hasil);
        foreach ($kunciList as $i => $a) {
            foreach (array_slice($kunciList, $i + 1) as $b) {
                if (strlen($a) <= 255 && strlen($b) <= 255 && abs(strlen($a) - strlen($b)) <= 2 && levenshtein($a, $b) <= 2) {
                    $hasil[$a]['catatan'] = trim(($hasil[$a]['catatan'] ? $hasil[$a]['catatan'] . '; ' : '') . 'Dugaan duplikat dengan: ' . $hasil[$b]['nama_lengkap']);
                    $hasil[$b]['catatan'] = trim(($hasil[$b]['catatan'] ? $hasil[$b]['catatan'] . '; ' : '') . 'Dugaan duplikat dengan: ' . $hasil[$a]['nama_lengkap']);
                }
            }
        }

        ksort($hasil);

        return array_values($hasil);
    }

    /** Rapikan spasi dan koma: "Hiyyi Nixkoete,S.S.,M.Hum." menjadi "Hiyyi Nixkoete, S.S., M.Hum." */
    public static function rapikan(string $nama): string
    {
        $nama = trim(preg_replace('/\s+/', ' ', $nama));
        $nama = rtrim($nama, ',');
        $nama = preg_replace('/\bS,\s*Pd,\./', 'S.Pd.,', $nama);        // "S,Pd,. M.Pd." -> "S.Pd., M.Pd."
        $nama = preg_replace('/\bS,\s*Pd\b/', 'S.Pd', $nama);           // "S,Pd." -> "S.Pd."
        $nama = preg_replace('/(?<=[a-z])\.\s(?=S\.)/', ', ', $nama);   // "Feyox. S.Kom." -> "Feyox, S.Kom."
        $nama = preg_replace('/,(?=\S)/', ', ', $nama);

        return $nama;
    }

    /** Semakin besar semakin tidak lazim (dipakai memilih penulisan terbaik saat jumlah kemunculan sama). */
    private static function skorBuruk(string $nama): int
    {
        $skor = 0;
        $skor += preg_match('/[a-z]\. S\./', $nama) ? 2 : 0;     // "Feyox. S.Kom."
        $skor += preg_match('/,\.|S,Pd/', $nama) ? 2 : 0;
        $skor += str_ends_with($nama, '.') ? 0 : 1;               // gelar biasanya diakhiri titik
        return $skor;
    }
}
