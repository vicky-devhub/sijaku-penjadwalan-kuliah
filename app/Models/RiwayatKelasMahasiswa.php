<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Kelas seorang mahasiswa pada satu tahun akademik (utama atau tambahan). */
class RiwayatKelasMahasiswa extends Model
{
    protected $table = 'mahasiswa_kelas_periode';
    protected $guarded = ['id'];

    public function mahasiswa(): BelongsTo     { return $this->belongsTo(Mahasiswa::class); }
    public function tahunAkademik(): BelongsTo { return $this->belongsTo(TahunAkademik::class); }
    public function kelas(): BelongsTo         { return $this->belongsTo(Kelas::class); }
}
