<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PengajuanJadwal extends Model
{
    protected $table = 'pengajuan_jadwal';
    protected $guarded = ['id'];

    public const STATUS = ['menunggu' => 'Menunggu persetujuan', 'disetujui' => 'Disetujui', 'ditolak' => 'Ditolak', 'dibatalkan' => 'Dibatalkan'];

    protected function casts(): array
    {
        return ['diputuskan_pada' => 'datetime', 'rincian' => 'array'];
    }

    public function tahunAkademik(): BelongsTo { return $this->belongsTo(TahunAkademik::class); }
    public function jadwal(): HasMany          { return $this->hasMany(Jadwal::class, 'pengajuan_id'); }

    public function scopeMenunggu(Builder $q): Builder { return $q->where('status', 'menunggu'); }

    public function getLabelStatusAttribute(): string { return self::STATUS[$this->status] ?? $this->status; }
}
