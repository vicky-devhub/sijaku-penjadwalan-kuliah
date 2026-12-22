<?php

namespace App\Http\Controllers\Pimpinan;

use App\Http\Controllers\Admin\SaranController as KotakMasukAdmin;
use App\Models\Saran;
use Illuminate\Database\Eloquent\Builder;

/**
 * Kotak masuk saran untuk pimpinan berjabatan penerima (Ketua Program Studi, Direktur Akademik, Direktur Sistem Informasi).
 * Hanya saran yang ditujukan ke jabatan pengguna yang terlihat. Penerima dapat membaca, membalas, dan mengubah status, tidak menghapus.
 */
class SaranMasukController extends KotakMasukAdmin
{
    protected function awalan(): string
    {
        return 'pimpinan.saran-masuk';
    }

    protected function dasar(): Builder
    {
        return Saran::query()->whereRaw('lower(tujuan) = ?', [mb_strtolower(trim((string) auth()->user()->jabatan))]);
    }

    protected function bolehHapus(): bool
    {
        return false;
    }

    protected function judul(): string
    {
        return 'Saran Masuk';
    }
}
