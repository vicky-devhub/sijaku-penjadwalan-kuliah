<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Logo institusi yang diunggah admin. Disimpan di disk 'local' (storage/app/private/branding), bukan di folder publik,
 * dan disajikan lewat rute /logo sehingga tidak perlu `storage:link` dan jenis berkasnya selalu kita yang menentukan.
 * Hanya PNG, JPG, dan WebP: SVG sengaja tidak diterima karena dapat memuat skrip.
 */
class LogoService
{
    public const FOLDER = 'branding';
    public const EKSTENSI = ['png', 'jpg', 'webp'];
    public const NAMA = 'logo';        // nama berkas tanpa ekstensi; diganti oleh turunan (mis. latar halaman masuk)
    public const RUTE = 'logo';        // nama rute penyaji berkas
    public const MAKS_KB = 1024;

    private static function disk()
    {
        return Storage::disk('local');
    }

    /** Path relatif logo saat ini, atau null bila belum ada. */
    public static function path(): ?string
    {
        foreach (self::EKSTENSI as $ext) {
            if (self::disk()->exists(self::FOLDER . '/' . static::NAMA . ".$ext")) {
                return self::FOLDER . '/' . static::NAMA . ".$ext";
            }
        }

        return null;
    }

    public static function ada(): bool
    {
        return static::path() !== null;
    }

    public static function pathLengkap(): ?string
    {
        $p = static::path();

        return $p ? self::disk()->path($p) : null;
    }

    /** URL logo dengan penanda versi agar browser memuat ulang setelah logo diganti; null bila belum ada. */
    public static function url(): ?string
    {
        $p = static::path();

        return $p ? route(static::RUTE, ['v' => self::disk()->lastModified($p)]) : null;
    }

    /** Untuk PDF: DomPDF tidak perlu mengambil berkas lewat HTTP. */
    public static function dataUri(): ?string
    {
        $lengkap = static::pathLengkap();
        if (! $lengkap) {
            return null;
        }
        $mime = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'webp' => 'image/webp'][pathinfo($lengkap, PATHINFO_EXTENSION)] ?? 'image/png';

        return 'data:' . $mime . ';base64,' . base64_encode((string) file_get_contents($lengkap));
    }

    /** Simpan logo baru (menggantikan yang lama, apa pun ekstensinya). Nama berkas ditentukan sistem, bukan pengunggah. */
    public static function simpan(UploadedFile $berkas): string
    {
        $ext = match ($berkas->getMimeType()) {
            'image/png'  => 'png',
            'image/jpeg' => 'jpg',
            'image/webp' => 'webp',
            default      => throw new \InvalidArgumentException('Jenis gambar tidak didukung.'),
        };

        static::hapus();
        $berkas->storeAs(self::FOLDER, static::NAMA . ".$ext", 'local');

        return $ext;
    }

    public static function hapus(): void
    {
        foreach (self::EKSTENSI as $ext) {
            self::disk()->delete(self::FOLDER . '/' . static::NAMA . ".$ext");
        }
    }
}
