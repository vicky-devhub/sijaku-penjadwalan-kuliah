<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MataKuliah extends Model
{
    protected $table = 'mata_kuliah';
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['wajib' => 'boolean'];
    }

    public function penugasan(): HasMany { return $this->hasMany(Penugasan::class); }
    public function jadwal(): HasMany    { return $this->hasMany(Jadwal::class); }

    public static function buatNamaKunci(string $nama): string
    {
        return trim(preg_replace('/\s+/', ' ', mb_strtolower($nama)));
    }
}
