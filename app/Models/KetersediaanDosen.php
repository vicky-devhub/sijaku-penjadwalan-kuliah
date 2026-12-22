<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class KetersediaanDosen extends Model
{
    protected $table = 'ketersediaan_dosen';
    protected $guarded = ['id'];

    public function dosen(): BelongsTo { return $this->belongsTo(Dosen::class); }
}
