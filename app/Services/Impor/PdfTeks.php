<?php

namespace App\Services\Impor;

use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * Mengambil teks per baris dari berkas PDF.
 * Pilihan utama: perintah `pdftotext -layout` (poppler), karena mempertahankan tata letak kolom.
 * Cadangan: pustaka smalot/pdfparser bila terpasang (tata letak kolom bisa kurang rapi).
 */
class PdfTeks
{
    /** @return string[] */
    public function baris(string $pathAbsolut): array
    {
        $teks = $this->denganPdftotext($pathAbsolut) ?? $this->denganSmalot($pathAbsolut);

        if ($teks === null) {
            throw new RuntimeException(
                'Tidak ada pembaca PDF yang tersedia. Pasang poppler (brew install poppler) atau jalankan: composer require smalot/pdfparser.'
            );
        }

        return preg_split('/\R/u', $teks) ?: [];
    }

    private function denganPdftotext(string $path): ?string
    {
        $kandidat = array_filter([
            env('PDFTOTEXT_PATH'), '/usr/local/bin/pdftotext', '/opt/homebrew/bin/pdftotext', '/usr/bin/pdftotext',
        ]);

        foreach ($kandidat as $bin) {
            if (! is_executable($bin)) {
                continue;
            }
            $proses = new Process([$bin, '-layout', '-enc', 'UTF-8', $path, '-']);
            $proses->setTimeout(60);
            $proses->run();
            if ($proses->isSuccessful() && trim($proses->getOutput()) !== '') {
                return $proses->getOutput();
            }
        }

        return null;
    }

    private function denganSmalot(string $path): ?string
    {
        if (! class_exists(\Smalot\PdfParser\Parser::class)) {
            return null;
        }
        try {
            $teks = (new \Smalot\PdfParser\Parser())->parseFile($path)->getText();
        } catch (\Throwable) {
            return null;
        }

        return trim($teks) === '' ? null : $teks;
    }
}
