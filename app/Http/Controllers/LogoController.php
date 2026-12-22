<?php

namespace App\Http\Controllers;

use App\Services\LatarLoginService;
use App\Services\LogoService;

/** Menyajikan logo dan gambar latar halaman masuk. Publik karena dipakai halaman masuk; hanya melayani berkas yang diunggah admin. */
class LogoController extends Controller
{
    public function logo()
    {
        return $this->sajikan(LogoService::pathLengkap());
    }

    public function latar()
    {
        return $this->sajikan(LatarLoginService::pathLengkap());
    }

    private function sajikan(?string $path)
    {
        abort_unless($path, 404);

        $mime = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'webp' => 'image/webp'][pathinfo($path, PATHINFO_EXTENSION)];

        return response()->file($path, ['Content-Type' => $mime, 'Cache-Control' => 'public, max-age=86400']);
    }
}
