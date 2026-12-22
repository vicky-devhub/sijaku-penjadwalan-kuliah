<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class ActivityLog extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'activity_logs';
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['data_lama' => 'array', 'data_baru' => 'array'];
    }

    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    public function subjek(): MorphTo { return $this->morphTo('subjek'); }

    /**
     * Catat aktivitas. Contoh:
     * ActivityLog::catat('ubah', $jadwal, 'Mengubah ruangan', $lama, $baru);
     */
    public static function catat(
        string $aksi,
        ?Model $subjek = null,
        ?string $deskripsi = null,
        ?array $lama = null,
        ?array $baru = null,
    ): self {
        return static::create([
            'user_id'     => auth()->id(),
            'aksi'        => $aksi,
            'subjek_type' => $subjek?->getMorphClass(),
            'subjek_id'   => $subjek?->getKey(),
            'deskripsi'   => $deskripsi,
            'data_lama'   => $lama,
            'data_baru'   => $baru,
            'ip_address'  => request()?->ip(),
        ]);
    }
}
