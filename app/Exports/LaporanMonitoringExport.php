<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/** Laporan monitoring: satu lembar per bagian. $lembar = [nama => [judul, baris]]. */
class LaporanMonitoringExport implements WithMultipleSheets
{
    public function __construct(private array $lembar)
    {
    }

    public function sheets(): array
    {
        $hasil = [];
        foreach ($this->lembar as $nama => [$judul, $baris]) {
            $hasil[] = new TabelExport($judul, $baris, $nama);
        }

        return $hasil;
    }
}
