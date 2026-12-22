<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TokenResetSandi extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'token_reset_sandi';
    protected $guarded = ['id'];

    public function user(): BelongsTo { return $this->belongsTo(User::class); }
}
