<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Kelas extends Model
{
    protected $table = 'kelas';
    protected $guarded = ['id'];

    public function semester(): BelongsTo   { return $this->belongsTo(Semester::class); }
    public function ruangTetap(): BelongsTo { return $this->belongsTo(Ruangan::class, 'ruang_tetap_id'); }
    public function mahasiswa(): HasMany    { return $this->hasMany(Mahasiswa::class); }

    public function penugasan(): BelongsToMany
    {
        return $this->belongsToMany(Penugasan::class, 'penugasan_kelas', 'kelas_id', 'penugasan_id');
    }

    public function jadwal(): BelongsToMany
    {
        return $this->belongsToMany(Jadwal::class, 'jadwal_kelas', 'kelas_id', 'jadwal_id');
    }
}
