<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SaranBalasan extends Model
{
    protected $table = 'saran_balasan';
    protected $guarded = ['id'];

    public function saran(): BelongsTo { return $this->belongsTo(Saran::class); }
    public function pembalas(): BelongsTo { return $this->belongsTo(User::class, 'user_id'); }
}
