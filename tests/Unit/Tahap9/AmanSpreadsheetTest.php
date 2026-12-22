<?php

namespace Tests\Unit\Tahap9;

use App\Support\AmanSpreadsheet;
use PHPUnit\Framework\TestCase;

class AmanSpreadsheetTest extends TestCase
{
    public function test_teks_berawalan_rumus_diberi_apostrof(): void
    {
        foreach (['=1+1', '=HYPERLINK("http://x","klik")', '+cmd|calc', '-2+3', '@SUM(A1)', "\t=1", "\r=1"] as $teks) {
            $this->assertSame("'" . $teks, AmanSpreadsheet::bersihkan($teks), json_encode($teks));
        }
    }

    public function test_teks_biasa_angka_dan_kosong_tidak_berubah(): void
    {
        foreach (['Budi Uji, S.Kom.', 'Senin', '07:30', '3A, 3B', '', '-', 'a=b', ' =spasi di depan'] as $teks) {
            $this->assertSame($teks, AmanSpreadsheet::bersihkan($teks), json_encode($teks));
        }
        $this->assertSame(3, AmanSpreadsheet::bersihkan(3));
        $this->assertSame(-2.5, AmanSpreadsheet::bersihkan(-2.5));
        $this->assertNull(AmanSpreadsheet::bersihkan(null));
        $this->assertSame(true, AmanSpreadsheet::bersihkan(true));
    }
}
