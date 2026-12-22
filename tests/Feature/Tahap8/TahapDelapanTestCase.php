<?php

namespace Tests\Feature\Tahap8;

use App\Models\Dosen;
use App\Models\Kelas;
use App\Models\Mahasiswa;
use App\Models\User;
use Tests\Feature\Tahap7\TahapTujuhTestCase;

/** Dasar Tahap 8: memakai periode, kelas, dosen, dan admin dari Tahap 7, ditambah akun dosen dan mahasiswa. */
abstract class TahapDelapanTestCase extends TahapTujuhTestCase
{
    private int $urut = 0;

    /** Dosen dengan akun login. Dosen bawaan dasar (tanpa akun) tidak dipakai di sini. */
    protected function dosenAkun(string $nama = 'Dosen Akun, S.Kom.'): array
    {
        $user = $this->akun('dosen', 'dsn' . ++$this->urut);
        $dosen = Dosen::create(['nama_lengkap' => $nama, 'nama_kunci' => strtolower($nama) . $this->urut, 'user_id' => $user->id]);

        return [$dosen, $user];
    }

    /** Mahasiswa dengan akun login pada kelas utama tertentu. */
    protected function mahasiswaAkun(?Kelas $kelas, ?string $agama = 'islam', array $tambahan = []): array
    {
        $user = $this->akun('mahasiswa', 'mhs' . ++$this->urut);
        $m = Mahasiswa::create(['nim' => '2024' . str_pad((string) $this->urut, 4, '0', STR_PAD_LEFT), 'nama' => 'Mhs ' . $this->urut, 'kelas_id' => $kelas?->id, 'agama' => $agama, 'user_id' => $user->id]);
        if ($tambahan) {
            $m->kelasTambahan()->sync(array_map(fn ($k) => $k->id, $tambahan));
        }

        return [$m, $user];
    }

    protected function jumlahNotifikasi(User $u): int
    {
        return $u->notifications()->count();
    }
}
