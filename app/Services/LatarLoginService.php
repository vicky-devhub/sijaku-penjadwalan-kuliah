<?php

namespace App\Services;

/** Gambar latar panel halaman masuk. Aturan penyimpanan sama dengan logo (lihat LogoService), batas ukuran lebih besar. */
class LatarLoginService extends LogoService
{
    public const NAMA = 'latar-login';
    public const RUTE = 'latar-login';
    public const MAKS_KB = 2048;
}
