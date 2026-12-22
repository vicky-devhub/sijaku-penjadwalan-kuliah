<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class KonfigurasiPenjadwalan extends Model
{
    protected $table = 'konfigurasi_penjadwalan';
    protected $guarded = ['id'];

    /** Ambil satu nilai konfigurasi. Contoh: KonfigurasiPenjadwalan::nilai('menit_per_sks', 50) */
    public static function nilai(string $kunci, mixed $default = null): mixed
    {
        return static::where('kunci', $kunci)->value('nilai') ?? $default;
    }
}
