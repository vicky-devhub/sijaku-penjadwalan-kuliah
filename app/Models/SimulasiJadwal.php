<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SimulasiJadwal extends Model
{
    protected $table = 'simulasi_jadwal';
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['parameter' => 'array', 'metrik' => 'array'];
    }

    public function tahunAkademik(): BelongsTo { return $this->belongsTo(TahunAkademik::class); }
    public function pembuat(): BelongsTo       { return $this->belongsTo(User::class, 'dibuat_oleh'); }
    public function jadwal(): HasMany          { return $this->hasMany(Jadwal::class, 'simulasi_id'); }
}
