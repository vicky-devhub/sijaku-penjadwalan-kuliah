<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Ruangan extends Model
{
    protected $table = 'ruangan';
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_aktif' => 'boolean'];
    }

    public function jadwal(): HasMany       { return $this->hasMany(Jadwal::class); }
    public function ketersediaan(): HasMany { return $this->hasMany(KetersediaanRuangan::class); }

    /** "LAB 3" / "lab3" -> "LAB3" */
    public static function normalisasiKode(string $kode): string
    {
        return strtoupper(preg_replace('/\s+/', '', trim($kode)));
    }
}
