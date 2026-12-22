<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class KetersediaanRuangan extends Model
{
    protected $table = 'ketersediaan_ruangan';
    protected $guarded = ['id'];

    public function ruangan(): BelongsTo { return $this->belongsTo(Ruangan::class); }
}
