<?php

namespace App\Support;

use App\Services\LogoService;

/** Bantuan tampilan email: logo institusi hanya ikut bila alamatnya dapat dijangkau penerima (bukan localhost). */
class TataSurel
{
    public static function urlLogo(): ?string
    {
        $url = LogoService::url();
        if (! $url) {
            return null;
        }
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        if (self::hostLokal($host)) {
            return null;        // email client penerima tidak dapat membuka alamat lokal; yang tampil cukup nama sistem
        }

        return $url;
    }

    /** Host yang tidak dapat dijangkau penerima di luar jaringan: localhost, IP pribadi/khusus (10.x, 192.168.x, 172.16-31.x, 127.x), nama tanpa titik, atau .test/.local. */
    public static function hostLokal(string $host): bool
    {
        $host = trim(strtolower($host), '[]');
        if ($host === '' || $host === 'localhost' || preg_match('/\.(test|local|localhost)$/', $host)) {
            return true;
        }
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false;
        }

        return ! str_contains($host, '.');
    }
}
