<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Penugasan extends Model
{
    protected $table = 'penugasan';
    protected $guarded = ['id'];

    public function tahunAkademik(): BelongsTo { return $this->belongsTo(TahunAkademik::class); }
    public function mataKuliah(): BelongsTo    { return $this->belongsTo(MataKuliah::class); }
    public function dosen(): BelongsTo         { return $this->belongsTo(Dosen::class); }
    public function jadwal(): HasMany          { return $this->hasMany(Jadwal::class); }

    public function kelas(): BelongsToMany
    {
        return $this->belongsToMany(Kelas::class, 'penugasan_kelas', 'penugasan_id', 'kelas_id');
    }

    /** SKS efektif: override jika diisi admin, selain itu SKS mata kuliah. */
    public function getSksEfektifAttribute(): int
    {
        return (int) ($this->sks_override ?? $this->mataKuliah->sks);
    }
}
