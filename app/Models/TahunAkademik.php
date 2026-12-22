<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TahunAkademik extends Model
{
    protected $table = 'tahun_akademik';
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_aktif' => 'boolean', 'tanggal_mulai' => 'date', 'tanggal_selesai' => 'date'];
    }

    public function semester(): HasMany  { return $this->hasMany(Semester::class); }
    public function penugasan(): HasMany { return $this->hasMany(Penugasan::class); }
    public function jadwal(): HasMany    { return $this->hasMany(Jadwal::class); }

    public function getNamaLengkapAttribute(): string
    {
        return $this->kode . ' ' . ucfirst($this->periode);
    }

    public static function aktif(): ?self
    {
        return static::where('is_aktif', true)->first();
    }
}
