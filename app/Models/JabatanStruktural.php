<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class JabatanStruktural extends Model
{
    protected $table = 'jabatan_struktural';
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['sks_wajib' => 'integer'];
    }

    public function dosen(): HasMany { return $this->hasMany(Dosen::class); }
}
