<?php

namespace App\Services;

use App\Support\TataRekapSks;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Menulis rencana lembar Rekap SKS Dosen ke berkas Excel dengan tampilan mengikuti berkas acuan. */
class RekapSksExcel
{
    private const LEBAR = ['A' => 8.8, 'B' => 39, 'C' => 17.7, 'D' => 11, 'E' => 20, 'F' => 24, 'G' => 11.3, 'H' => 36, 'I' => 21, 'J' => 13.5, 'K' => 9, 'L' => 16, 'M' => 16, 'N' => 12.5];

    /** @param array{sel:array,gabung:list<string>,blok:list<array>,terakhir:int} $rencana */
    public function buat(array $rencana): Spreadsheet
    {
        $buku = new Spreadsheet();
        $lembar = $buku->getActiveSheet();
        $lembar->setTitle('Rekap SKS Dosen');
        $buku->getDefaultStyle()->getFont()->setName('Calibri')->setSize(12);

        foreach ($rencana['sel'] as $koordinat => [$nilai, $jenis]) {
            $lembar->setCellValueExplicit($koordinat, $nilai, match ($jenis) {
                'rumus' => DataType::TYPE_FORMULA,
                'angka' => DataType::TYPE_NUMERIC,
                default => DataType::TYPE_STRING,
            });
        }
        foreach ($rencana['gabung'] as $rentang) {
            $lembar->mergeCells($rentang);
        }
        foreach (self::LEBAR as $kolom => $lebar) {
            $lembar->getColumnDimension($kolom)->setWidth($lebar);
        }

        $terakhir = $rencana['terakhir'];
        $judulKolom = TataRekapSks::BARIS_JUDUL_KOLOM;
        $tengah = ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true];

        $lembar->getStyle('A1:A2')->getFont()->setBold(true)->setSize(14);
        $lembar->getStyle('A1:N2')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $tabel = "A$judulKolom:N$terakhir";
        $lembar->getStyle($tabel)->getAlignment()->applyFromArray($tengah);
        $lembar->getStyle($tabel)->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
        $lembar->getStyle("A$judulKolom:N$judulKolom")->getFont()->setBold(true);
        $lembar->getRowDimension($judulKolom)->setRowHeight(40);

        foreach ($rencana['blok'] as $b) {
            $lembar->getStyle("B{$b['awal']}:B{$b['akhir']}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
            $lembar->getStyle("H{$b['awal']}:H{$b['akhir']}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
            $lembar->getStyle("M{$b['awal']}:N{$b['akhir']}")->getFont()->setBold(true)->setSize(18);
            $lembar->getStyle("G{$b['total']}:K{$b['total']}")->getFont()->setBold(true);
        }

        foreach ($rencana['label'] ?? [] as $r) {
            $lembar->getStyle("A$r:N$r")->getFont()->setBold(true);
            $lembar->getStyle("A$r:N$r")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('D9E2F3');
            $lembar->getStyle("A$r:N$r")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
            $lembar->getRowDimension($r)->setRowHeight(24);
        }

        $lembar->freezePane('A' . TataRekapSks::BARIS_AWAL);
        $lembar->getPageSetup()->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)->setPaperSize(PageSetup::PAPERSIZE_A4)
            ->setFitToWidth(1)->setFitToHeight(0);
        $lembar->getSheetView()->setZoomScale(90);
        $lembar->getPageSetup()->setRowsToRepeatAtTopByStartAndEnd($judulKolom, $judulKolom);

        return $buku;
    }

    public function unduh(Spreadsheet $buku, string $namaBerkas): StreamedResponse
    {
        return response()->streamDownload(function () use ($buku) {
            (new Xlsx($buku))->save('php://output');
        }, $namaBerkas, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }
}
