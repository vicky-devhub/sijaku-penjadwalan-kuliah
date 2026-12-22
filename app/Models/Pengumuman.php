<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Pengumuman extends Model
{
    protected $table = 'pengumuman';
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['dipublikasikan_pada' => 'datetime'];
    }

    public function kelas(): BelongsTo   { return $this->belongsTo(Kelas::class); }
    public function pembuat(): BelongsTo { return $this->belongsTo(User::class, 'dibuat_oleh'); }
}
