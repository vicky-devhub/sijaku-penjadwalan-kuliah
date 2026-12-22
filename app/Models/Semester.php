<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Semester extends Model
{
    protected $table = 'semester';
    protected $guarded = ['id'];

    public function tahunAkademik(): BelongsTo { return $this->belongsTo(TahunAkademik::class); }
    public function kelas(): HasMany           { return $this->hasMany(Kelas::class); }
}
