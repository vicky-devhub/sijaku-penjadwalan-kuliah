<?php

namespace App\Exports;

use App\Support\AmanSpreadsheet;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;

/** Ekspor tabel sederhana: judul kolom + baris. */
class TabelExport implements FromArray, WithHeadings, WithTitle, ShouldAutoSize
{
    public function __construct(private array $judul, private array $baris, private string $namaLembar = 'Jadwal')
    {
    }

    /** Sel teks yang berawalan rumus dinetralkan agar tidak dijalankan saat berkas dibuka di Excel. */
    public function array(): array   { return array_map(fn ($baris) => array_map([AmanSpreadsheet::class, 'bersihkan'], $baris), $this->baris); }
    public function headings(): array { return $this->judul; }
    public function title(): string  { return $this->namaLembar; }
}
