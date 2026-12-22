<?php

namespace App\Models;

use App\Services\PengaturanService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Dosen extends Model
{
    protected $table = 'dosen';
    protected $guarded = ['id'];

    public const KATEGORI = [
        'tetap_prodi'      => 'Dosen Tetap Prodi',
        'tetap_luar_prodi' => 'Dosen Tetap di Luar Prodi',
        'luar_biasa'       => 'Dosen Luar Biasa',
    ];

    public const KUALIFIKASI = ['S1' => 'S1', 'S2' => 'S2', 'S3' => 'S3'];

    public const FUNGSIONAL = [
        'Tenaga Pengajar' => 'Tenaga Pengajar',
        'Asisten Ahli'    => 'Asisten Ahli',
        'Lektor'          => 'Lektor',
        'Lektor Kepala'   => 'Lektor Kepala',
        'Guru Besar'      => 'Guru Besar',
    ];

    protected function casts(): array
    {
        return ['sks_wajib_khusus' => 'integer', 'jabatan_struktural_id' => 'integer'];
    }

    public function user(): BelongsTo             { return $this->belongsTo(User::class); }
    public function penugasan(): HasMany          { return $this->hasMany(Penugasan::class); }
    public function jadwal(): HasMany             { return $this->hasMany(Jadwal::class); }
    public function ketersediaan(): HasMany       { return $this->hasMany(KetersediaanDosen::class); }
    public function jabatanStruktural(): BelongsTo { return $this->belongsTo(JabatanStruktural::class); }
    public function bebanTambahan(): HasMany      { return $this->hasMany(BebanTambahan::class); }

    public function getLabelKategoriAttribute(): ?string
    {
        return self::KATEGORI[$this->kategori] ?? null;
    }

    /**
     * SKS wajib, urutan: pengecualian per dosen, SKS jabatan struktural, nilai dasar kategori
     * (Pengaturan > SKS Wajib Dosen), lalu nilai bila kategori belum diisi.
     */
    public function getSksWajibAttribute(): int
    {
        if ($this->sks_wajib_khusus !== null) {
            return (int) $this->sks_wajib_khusus;
        }
        if ($this->jabatanStruktural) {
            return (int) $this->jabatanStruktural->sks_wajib;
        }

        return (int) PengaturanService::nilai($this->kategori ? 'sks_wajib_' . $this->kategori : 'sks_wajib_standar');
    }

    /** Kunci pembanding nama: huruf kecil, tanpa gelar dan tanda baca. Dipakai impor PDF/Excel. */
    public static function buatNamaKunci(string $nama): string
    {
        $nama = mb_strtolower($nama);
        $nama = preg_replace('/\b(prof|dr|drs|dra|h|hj|ir)\b\.?/u', ' ', $nama);
        $nama = explode(',', $nama)[0];                    // buang gelar belakang setelah koma pertama
        // Kasus titik sebagai pengganti koma: "Bojqf Hot Kpaysot. S.Kom."
        $nama = preg_replace('/(?<=[a-z])[.\s]\s*(s|m)\.\s*[a-z]{1,5}\b.*$/u', '', $nama);
        $nama = preg_replace('/[^a-z\s]/u', ' ', $nama);
        return trim(preg_replace('/\s+/', ' ', $nama));
    }
}
