<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Saran extends Model
{
    protected $table = 'saran';
    protected $guarded = ['id'];

    public const KATEGORI = [
        'jadwal'    => 'Jadwal perkuliahan',
        'beban_sks' => 'Beban SKS dosen',
        'data'      => 'Data dosen, mata kuliah, atau kelas',
        'fitur'     => 'Fitur atau tampilan sistem',
        'lainnya'   => 'Lainnya',
    ];

    public const STATUS = ['baru' => 'Baru', 'dibaca' => 'Dibaca', 'ditindaklanjuti' => 'Ditindaklanjuti'];

    public const WARNA_STATUS = ['baru' => 'kuning', 'dibaca' => 'biru', 'ditindaklanjuti' => 'hijau'];

    /** Tujuan 'admin' atau nama jabatan penerima. */
    public const TUJUAN_ADMIN = 'admin';

    /**
     * Pilihan tujuan untuk formulir: Admin Program Studi dan jabatan penerima (tanpa jabatan pengirim sendiri).
     *
     * @return array<string,string>
     */
    public static function opsiTujuan(?User $pengirim = null): array
    {
        $opsi = [self::TUJUAN_ADMIN => config('saran.label_admin', 'Admin Program Studi')];
        foreach (config('saran.jabatan_penerima', []) as $jabatan) {
            if (! $pengirim || mb_strtolower(trim((string) $pengirim->jabatan)) !== mb_strtolower($jabatan)) {
                $opsi[$jabatan] = $jabatan;
            }
        }

        return $opsi;
    }

    public static function labelTujuan(?string $tujuan): string
    {
        return $tujuan === null || $tujuan === self::TUJUAN_ADMIN ? config('saran.label_admin', 'Admin Program Studi') : $tujuan;
    }

    public function getLabelTujuanAttribute(): string { return self::labelTujuan($this->tujuan); }

    public function pengirim(): BelongsTo   { return $this->belongsTo(User::class, 'user_id'); }
    public function dosen(): BelongsTo      { return $this->belongsTo(Dosen::class); }
    public function mataKuliah(): BelongsTo { return $this->belongsTo(MataKuliah::class); }
    public function balasan(): HasMany      { return $this->hasMany(SaranBalasan::class)->oldest(); }

    public function getLabelKategoriAttribute(): string { return self::KATEGORI[$this->kategori] ?? $this->kategori; }
    public function getLabelStatusAttribute(): string   { return self::STATUS[$this->status] ?? $this->status; }
    public function getWarnaStatusAttribute(): string   { return self::WARNA_STATUS[$this->status] ?? 'abu'; }
}
