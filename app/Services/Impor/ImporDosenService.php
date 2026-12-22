<?php

namespace App\Services\Impor;

use App\Models\ActivityLog;
use App\Models\Dosen;
use App\Models\JabatanStruktural;
use App\Support\PengelompokDosen;
use Illuminate\Support\Facades\DB;

/**
 * Menerapkan data dosen hasil PembacaDosen.
 *
 * Aturan:
 *  - Dosen dicocokkan lewat nama tanpa gelar. Yang sudah ada hanya diisi pada field yang masih kosong;
 *    isian yang sudah ada tidak pernah ditimpa.
 *  - Dosen yang belum ada dibuat baru dengan status "perlu verifikasi". Kategori dosen tidak diisi.
 *  - SKS wajib pada berkas tidak disimpan: hanya dibandingkan dengan hitungan sistem dan ditampilkan sebagai selisih.
 *  - Jabatan struktural yang belum ada di daftar tidak dibuat otomatis (SKS-nya tidak diketahui).
 */
class ImporDosenService
{
    /** Ejaan lain jabatan yang ditemukan pada berkas rekap => ejaan pada daftar (keduanya tanpa tanda baca dan spasi). */
    public const ALIAS_JABATAN = [
        'kaprodi'                 => 'ketuaprodi',
        'kepalabiiroadministrasi' => 'kepalabiroadministrasi',
    ];

    private const LABEL = [
        'kualifikasi' => 'Kualifikasi', 'kode_status' => 'Kode status',
        'jabatan_fungsional' => 'Jabatan fungsional', 'jabatan_struktural_id' => 'Jabatan struktural',
    ];

    /**
     * @param  array<int,array<string,mixed>>  $baris  keluaran PembacaDosen
     * @param  array{lewati_mirip?:bool}  $opsi
     * @return array{baris:array<int,array<string,mixed>>,ringkasan:array<string,int>}
     */
    public function jalankan(array $baris, array $opsi, bool $simpan): array
    {
        $lewatiMirip = (bool) ($opsi['lewati_mirip'] ?? false);
        $dosenAda = Dosen::with('jabatanStruktural')->get()->keyBy('nama_kunci');
        $jabatan = JabatanStruktural::all();
        $petaJabatan = $jabatan->keyBy(fn ($j) => self::norm($j->nama));
        $jabatanById = $jabatan->keyBy('id');
        $fungsional = [];
        foreach (Dosen::FUNGSIONAL as $nama) {
            $fungsional[self::norm($nama)] = $nama;
        }

        $hasil = [];
        $terlihat = [];
        $rencana = [];

        foreach ($baris as $r) {
            $kunci = Dosen::buatNamaKunci($r['nama']);
            $item = ['no' => $r['no'], 'nama' => PengelompokDosen::rapikan($r['nama']), 'status' => 'tetap', 'pesan' => $r['catatan'],
                'diisi' => [], 'sks_excel' => $r['sks_wajib'], 'sks_sistem' => null, 'selisih' => null];

            if ($kunci === '') {
                $item['status'] = 'galat';
                $item['pesan'][] = 'Nama dosen tidak dapat dibaca.';
                $hasil[] = $item;
                continue;
            }
            if (isset($terlihat[$kunci])) {
                $item['status'] = 'lewati';
                $item['pesan'][] = "Nama yang sama sudah ada pada baris {$terlihat[$kunci]} berkas ini.";
                $hasil[] = $item;
                continue;
            }
            $terlihat[$kunci] = $r['no'];

            $nilai = ['kualifikasi' => $r['kualifikasi'], 'kode_status' => $r['kode_status'], 'jabatan_fungsional' => null, 'jabatan_struktural_id' => null];

            if ($r['fungsional'] !== null) {
                $nilai['jabatan_fungsional'] = $fungsional[self::norm($r['fungsional'])] ?? null;
                if ($nilai['jabatan_fungsional'] === null) {
                    $item['pesan'][] = "Jabatan fungsional \"{$r['fungsional']}\" tidak dikenal; dilewati.";
                }
            }
            if ($r['struktural'] !== null) {
                $n = self::norm($r['struktural']);
                $j = $petaJabatan[self::ALIAS_JABATAN[$n] ?? $n] ?? null;
                $nilai['jabatan_struktural_id'] = $j?->id;
                if ($j === null) {
                    $item['pesan'][] = "Jabatan struktural \"{$r['struktural']}\" belum ada di daftar (Pengaturan > SKS Wajib Dosen); dilewati. Tambahkan jabatannya lalu impor ulang bila diperlukan.";
                }
            }
            $nilai = array_filter($nilai, fn ($v) => $v !== null);

            $ada = $dosenAda[$kunci] ?? null;
            if ($ada) {
                $isi = [];
                $beda = [];
                foreach ($nilai as $k => $v) {
                    $lama = $ada->$k;
                    if ($lama === null || $lama === '') {
                        $isi[$k] = $v;
                    } elseif ((string) $lama !== (string) $v) {
                        $beda[] = self::LABEL[$k];
                    }
                }
                $item['status'] = $isi ? 'perbarui' : 'tetap';
                if ($beda) {
                    $item['pesan'][] = 'Sudah terisi di sistem dan tidak diubah: ' . implode(', ', $beda) . '.';
                }
            } else {
                $mirip = $dosenAda->first(fn ($d) => self::mirip($kunci, $d->nama_kunci));
                if ($mirip && $lewatiMirip) {
                    $item['status'] = 'lewati';
                    $item['pesan'][] = "Mirip dengan dosen \"{$mirip->nama_lengkap}\"; dilewati sesuai pilihan Anda.";
                    $hasil[] = $item;
                    continue;
                }
                $item['status'] = 'baru';
                if ($mirip) {
                    $item['pesan'][] = "Namanya mirip dengan \"{$mirip->nama_lengkap}\". Periksa kemungkinan duplikat setelah impor.";
                }
                $isi = $nilai;
            }
            $item['diisi'] = array_map(fn ($k) => self::LABEL[$k], array_keys($isi));

            if ($r['sks_wajib'] !== null) {
                $h = $ada ? clone $ada : new Dosen();
                $h->forceFill($isi);
                $idJabatan = $isi['jabatan_struktural_id'] ?? $ada?->jabatan_struktural_id;
                $h->setRelation('jabatanStruktural', $idJabatan ? $jabatanById[$idJabatan] : null);
                $item['sks_sistem'] = $h->sks_wajib;
                $item['selisih'] = $r['sks_wajib'] - $item['sks_sistem'];
                if ($item['selisih'] !== 0) {
                    $item['pesan'][] = "SKS wajib di berkas {$r['sks_wajib']}, di sistem {$item['sks_sistem']}. Tidak diubah; sesuaikan lewat jabatan struktural atau SKS wajib khusus di data dosen.";
                }
            }

            $hasil[] = $item;
            $rencana[count($hasil) - 1] = [$ada, $kunci, $isi];
        }

        $ringkasan = ['baru' => 0, 'perbarui' => 0, 'tetap' => 0, 'lewati' => 0, 'galat' => 0, 'selisih' => 0];
        foreach ($hasil as $item) {
            $ringkasan[$item['status']]++;
            if (($item['selisih'] ?? 0) !== 0 && $item['selisih'] !== null) {
                $ringkasan['selisih']++;
            }
        }

        if ($simpan) {
            DB::transaction(function () use ($hasil, $rencana, $ringkasan) {
                foreach ($rencana as $i => [$ada, $kunci, $isi]) {
                    $status = $hasil[$i]['status'];
                    if ($status === 'baru') {
                        Dosen::create($isi + [
                            'nama_lengkap' => $hasil[$i]['nama'], 'nama_kunci' => $kunci,
                            'status_verifikasi' => 'perlu_verifikasi', 'catatan' => 'Dibuat otomatis dari impor data dosen.',
                        ]);
                    } elseif ($status === 'perbarui') {
                        $ada->update($isi);
                    }
                }
                ActivityLog::catat('impor', null, "Impor data dosen: {$ringkasan['baru']} baru, {$ringkasan['perbarui']} diperbarui, {$ringkasan['tetap']} tanpa perubahan, {$ringkasan['lewati']} dilewati, {$ringkasan['galat']} ditolak.");
            });
        }

        return ['baris' => $hasil, 'ringkasan' => $ringkasan];
    }

    /** Huruf kecil tanpa tanda baca dan spasi: "KA. LAB" dan "Ka Lab" dianggap sama. */
    public static function norm(string $teks): string
    {
        return preg_replace('/[^a-z0-9]+/', '', mb_strtolower($teks));
    }

    private static function mirip(string $a, string $b): bool
    {
        if (strlen($a) > 255 || strlen($b) > 255) {
            return false;
        }

        return abs(strlen($a) - strlen($b)) <= 2 && levenshtein($a, $b) <= 2;
    }
}
