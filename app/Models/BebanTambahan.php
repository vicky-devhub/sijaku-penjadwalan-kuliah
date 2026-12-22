<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BebanTambahan extends Model
{
    protected $table = 'beban_tambahan';
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['sks' => 'integer', 'jumlah_peserta' => 'integer'];
    }

    public function tahunAkademik(): BelongsTo { return $this->belongsTo(TahunAkademik::class); }
    public function dosen(): BelongsTo         { return $this->belongsTo(Dosen::class); }
}
