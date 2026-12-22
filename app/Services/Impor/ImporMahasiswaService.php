<?php

namespace App\Services\Impor;

use App\Models\ActivityLog;
use App\Models\Kelas;
use App\Models\Mahasiswa;
use App\Models\Role;
use App\Models\TahunAkademik;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Impor data mahasiswa. Tahap penilaian tidak menulis apa pun (dipakai untuk pratinjau);
 * penyimpanan memakai hasil penilaian yang sama di dalam satu transaksi.
 */
class ImporMahasiswaService
{
    public const DUPLIKAT = ['lewati', 'perbarui'];

    private const AGAMA = [
        'islam' => 'islam', 'muslim' => 'islam',
        'protestan' => 'protestan', 'kristen' => 'protestan', 'kristen protestan' => 'protestan',
        'katolik' => 'katolik', 'katholik' => 'katolik', 'kristen katolik' => 'katolik',
        'hindu' => 'hindu',
        'lainnya' => 'lainnya', 'budha' => 'lainnya', 'buddha' => 'lainnya', 'konghucu' => 'lainnya', 'khonghucu' => 'lainnya',
    ];

    private const JENIS_KELAMIN = [
        'l' => 'L', 'laki-laki' => 'L', 'laki laki' => 'L', 'lakilaki' => 'L', 'pria' => 'L',
        'p' => 'P', 'perempuan' => 'P', 'wanita' => 'P',
    ];

    /**
     * @param  array<int,array>  $baris  baris baku dari PembacaMahasiswa
     * @param  array{duplikat?:string,buat_akun?:bool,password?:?string}  $opsi
     * @return array{baris:array<int,array>, ringkasan:array<string,int>}
     */
    public function jalankan(array $baris, TahunAkademik $ta, array $opsi, bool $simpan): array
    {
        $duplikat = in_array($opsi['duplikat'] ?? 'lewati', self::DUPLIKAT, true) ? ($opsi['duplikat'] ?? 'lewati') : 'lewati';
        $akunDiminta = ! empty($opsi['buat_akun']) && filled($opsi['password'] ?? null);
        $password = $opsi['password'] ?? null;

        $peta = $this->petaKelas($ta);
        $ada = Mahasiswa::whereIn('nim', array_column($baris, 'nim'))->get()->keyBy('nim');
        $usernameTerpakai = $akunDiminta
            ? User::whereIn('username', array_column($baris, 'nim'))->pluck('username')->flip()->all()
            : [];

        $hasil = [];
        $terlihat = [];
        $ringkasan = ['baru' => 0, 'perbarui' => 0, 'lewati' => 0, 'galat' => 0, 'akun' => 0];

        foreach ($baris as $r) {
            $h = ['no' => $r['no'], 'nim' => $r['nim'], 'nama' => $r['nama'], 'jenis_kelamin' => $r['jenis_kelamin'] ?? null, 'kelas' => $r['kelas'], 'status' => 'baru', 'pesan' => [], 'akun' => false, 'data' => null];
            $galat = function (string $p) use (&$h) {
                $h['pesan'][] = $p;
            };

            if (! preg_match('/^\d{5,20}$/', $r['nim'])) {
                $galat('NIM harus 5 sampai 20 digit angka.');
            }
            if (isset($terlihat[$r['nim']])) {
                $galat("NIM ganda dalam berkas (sudah muncul pada baris {$terlihat[$r['nim']]}).");
            } else {
                $terlihat[$r['nim']] = $r['no'];
            }
            if (mb_strlen($r['nama']) > 120) {
                $galat('Nama lebih dari 120 karakter.');
            }

            $mhs = $ada[$r['nim']] ?? null;
            if (! $h['pesan'] && $mhs && $duplikat === 'lewati') {
                $h['status'] = 'lewati';
                $h['pesan'][] = 'NIM sudah terdaftar; data lama tidak diubah.';
                $ringkasan['lewati']++;
                $hasil[] = $h;
                continue;
            }

            $data = ['nim' => $r['nim'], 'nama' => $r['nama']];

            // Jenis kelamin (boleh kosong; sel kosong tidak mengubah data lama)
            $jk = $r['jenis_kelamin'] ?? null;
            if ($jk !== null && trim((string) $jk) !== '') {
                $kunciJk = mb_strtolower(trim((string) $jk));
                if (isset(self::JENIS_KELAMIN[$kunciJk])) {
                    $data['jenis_kelamin'] = self::JENIS_KELAMIN[$kunciJk];
                } else {
                    $galat("Jenis kelamin \"$jk\" tidak dikenali (L/Laki-laki atau P/Perempuan).");
                }
            }

            // Kelas utama dan tambahan
            if ($r['kelas'] !== null) {
                $k = $this->cariKelas($r['kelas'], $peta, $galat);
                if ($k) {
                    $data['kelas_id'] = $k->id;
                }
            }
            $tambahan = [];
            foreach (preg_split('/\s*[,;]\s*/', (string) $r['kelas_tambahan'], -1, PREG_SPLIT_NO_EMPTY) as $label) {
                $k = $this->cariKelas($label, $peta, $galat);
                if ($k && $k->id !== ($data['kelas_id'] ?? null)) {
                    $tambahan[$k->id] = $k->id;
                }
            }
            $adaTambahan = $r['kelas_tambahan'] !== null;

            // Agama
            if ($r['agama'] !== null) {
                $kunci = mb_strtolower(trim($r['agama']));
                if (isset(self::AGAMA[$kunci])) {
                    $data['agama'] = self::AGAMA[$kunci];
                } else {
                    $galat("Agama \"{$r['agama']}\" tidak dikenali (Islam, Kristen Protestan, Katolik, Hindu, Lainnya).");
                }
            }

            // Angkatan
            $ang = $r['angkatan'];
            if ($ang !== null && trim((string) $ang) !== '') {
                if (is_numeric($ang) && (int) $ang == $ang && (int) $ang >= 2000 && (int) $ang <= (int) date('Y') + 1) {
                    $data['angkatan'] = (int) $ang;
                } else {
                    $galat('Angkatan harus tahun antara 2000 dan ' . ((int) date('Y') + 1) . '.');
                }
            }

            if ($h['pesan']) {
                $h['status'] = 'galat';
                $ringkasan['galat']++;
                $hasil[] = $h;
                continue;
            }

            $h['status'] = $mhs ? 'perbarui' : 'baru';
            $h['data'] = $data;
            $h['tambahan'] = array_values($tambahan);
            $h['ganti_tambahan'] = $adaTambahan;
            $h['id'] = $mhs?->id;

            if ($akunDiminta && (! $mhs || ! $mhs->user_id)) {
                if (isset($usernameTerpakai[$r['nim']])) {
                    $h['pesan'][] = 'Akun tidak dibuat: username (NIM) sudah dipakai akun lain.';
                } else {
                    $h['akun'] = true;
                    $ringkasan['akun']++;
                    $usernameTerpakai[$r['nim']] = true;
                }
            }
            $ringkasan[$h['status']]++;
            $hasil[] = $h;
        }

        if ($simpan) {
            $this->terapkan($hasil, $password, $ringkasan);
        }

        foreach ($hasil as &$h) {
            unset($h['data'], $h['tambahan'], $h['ganti_tambahan'], $h['id']);
        }

        return ['baris' => $hasil, 'ringkasan' => $ringkasan];
    }

    private function terapkan(array $hasil, ?string $password, array $ringkasan): void
    {
        DB::transaction(function () use ($hasil, $password, $ringkasan) {
            $idRole = Role::where('nama', 'mahasiswa')->value('id');

            foreach ($hasil as $h) {
                if (! in_array($h['status'], ['baru', 'perbarui'], true)) {
                    continue;
                }

                if ($h['status'] === 'baru') {
                    $mhs = Mahasiswa::create($h['data']);
                } else {
                    $mhs = Mahasiswa::findOrFail($h['id']);
                    $mhs->update($h['data']);   // hanya kolom yang terisi di berkas; sel kosong tidak menghapus data lama
                }
                if ($h['status'] === 'baru' || $h['ganti_tambahan']) {
                    $mhs->kelasTambahan()->sync($h['tambahan']);
                }
                $mhs->sinkronRiwayatKelas();
                if ($h['akun']) {
                    $akun = User::create([
                        'name' => $h['nama'], 'username' => $h['nim'], 'password' => $password,
                        'role_id' => $idRole, 'is_aktif' => true, 'wajib_ganti_sandi' => true,
                    ]);
                    $mhs->update(['user_id' => $akun->id]);
                }
            }

            ActivityLog::catat('impor', null, "Impor mahasiswa: {$ringkasan['baru']} baru, {$ringkasan['perbarui']} diperbarui, {$ringkasan['lewati']} dilewati, {$ringkasan['galat']} ditolak, {$ringkasan['akun']} akun dibuat.");
        });
    }

    /** @return array<string,Kelas[]> */
    private function petaKelas(TahunAkademik $ta): array
    {
        $peta = [];
        foreach (Kelas::whereHas('semester', fn ($q) => $q->where('tahun_akademik_id', $ta->id))->get() as $k) {
            $peta[ImporJadwalService::kunciKelas($k->kode)][] = $k;
        }

        return $peta;
    }

    private function cariKelas(string $label, array $peta, callable $galat): ?Kelas
    {
        $kandidat = $peta[ImporJadwalService::kunciKelas($label)] ?? [];
        if (count($kandidat) === 1) {
            return $kandidat[0];
        }
        $galat(count($kandidat) === 0
            ? "Kelas \"$label\" tidak ditemukan pada tahun akademik aktif. Tambahkan dahulu di Data Kelas."
            : "Kelas \"$label\" ambigu (lebih dari satu kelas cocok).");

        return null;
    }
}
