<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Jadwal extends Model
{
    protected $table = 'jadwal';
    protected $guarded = ['id'];

    public const HARI = [1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu'];

    public const STATUS = [
        'draft'        => 'Draft',
        'under_review' => 'Under Review',
        'approved'     => 'Approved',
        'published'    => 'Published',
        'revised'      => 'Revised',
        'archived'     => 'Archived',
    ];

    protected function casts(): array
    {
        return ['is_terkunci' => 'boolean'];
    }

    public function tahunAkademik(): BelongsTo { return $this->belongsTo(TahunAkademik::class); }
    public function penugasan(): BelongsTo     { return $this->belongsTo(Penugasan::class); }
    public function mataKuliah(): BelongsTo    { return $this->belongsTo(MataKuliah::class); }
    public function dosen(): BelongsTo         { return $this->belongsTo(Dosen::class); }
    public function ruangan(): BelongsTo       { return $this->belongsTo(Ruangan::class); }
    public function simulasi(): BelongsTo      { return $this->belongsTo(SimulasiJadwal::class, 'simulasi_id'); }

    public function kelas(): BelongsToMany
    {
        return $this->belongsToMany(Kelas::class, 'jadwal_kelas', 'jadwal_id', 'kelas_id');
    }

    /** Hanya jadwal resmi (bukan hasil simulasi). */
    public function scopeResmi(Builder $q): Builder       { return $q->whereNull('simulasi_id'); }
    public function scopeDipublikasi(Builder $q): Builder { return $q->where('status', 'published'); }

    public function getNamaHariAttribute(): string
    {
        return self::HARI[$this->hari] ?? '-';
    }

    public function getLabelStatusAttribute(): string
    {
        return self::STATUS[$this->status] ?? $this->status;
    }
}
