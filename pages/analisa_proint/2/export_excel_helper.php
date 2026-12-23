<?php

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;

/**
 * Build a clean single-sheet, data-only .xlsx workbook for CP routing status.
 */
function buildCpRoutingSpreadsheet(array $rows): Spreadsheet
{
    $spreadsheet = new Spreadsheet();
    $spreadsheet->getProperties()
        ->setTitle('Status CP Verpacking')
        ->setSubject('pdproductionhd');

    $sheet = $spreadsheet->getActiveSheet();
    $sheet->setTitle('Status CP');
    $sheet->setShowGridlines(true);
    $sheet->getPageSetup()->setOrientation(PageSetup::ORIENTATION_LANDSCAPE);
    $sheet->getPageSetup()->setPaperSize(PageSetup::PAPERSIZE_A4);
    $sheet->getPageSetup()->setFitToWidth(1);
    $sheet->getPageSetup()->setFitToHeight(0);

    $headers = getCpExportColumns();
    $lastCol = 'I';

    $sheet->fromArray($headers, null, 'A1');
    $sheet->getStyle("A1:{$lastCol}1")->applyFromArray([
        'font' => ['name' => 'Calibri', 'bold' => true, 'size' => 10, 'color' => ['rgb' => 'FFFFFF']],
        'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '1F4E78']],
        'alignment' => [
            'horizontal' => Alignment::HORIZONTAL_CENTER,
            'vertical' => Alignment::VERTICAL_CENTER,
            'wrapText' => true,
        ],
        'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '1E3A5F']]],
    ]);
    $sheet->getRowDimension(1)->setRowHeight(24);
    $sheet->freezePane('A2');

    // Reserve extra width on headers so AutoFilter dropdown arrows never clip header text.
    $colWidths = array_map(static function (string $header): int {
        return mb_strlen($header) + 4;
    }, $headers);

    $rowNum = 2;
    if (empty($rows)) {
        $sheet->mergeCells("A{$rowNum}:{$lastCol}{$rowNum}");
        $sheet->setCellValue("A{$rowNum}", 'Tidak ada data ditemukan.');
        $sheet->getStyle("A{$rowNum}:{$lastCol}{$rowNum}")->applyFromArray([
            'font' => ['name' => 'Calibri', 'italic' => true, 'size' => 10, 'color' => ['rgb' => '6B7280']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'CBD5E1']]],
        ]);
        $sheet->getRowDimension($rowNum)->setRowHeight(22);
    } else {
        $textColumns = [0 => true, 1 => true, 2 => true, 3 => true, 4 => true, 6 => true, 7 => true, 8 => true];

        foreach ($rows as $row) {
            $qtyRaw = $row['qty'] ?? null;
            $qtyNum = ($qtyRaw !== null && $qtyRaw !== '') ? (float) $qtyRaw : null;

            $values = [
                (string) ($row['no_cp'] ?? ''),
                (string) ($row['label'] ?? ''),
                (string) ($row['cust_color'] ?? ''),
                (string) ($row['kode_lab'] ?? ''),
                (string) ($row['color_name'] ?? ''),
                $qtyNum,
                (string) ($row['sudah_ditembak_di'] ?? ''),
                (string) ($row['posisi'] ?? ''),
                (string) ($row['keterangan'] ?? ''),
            ];

            foreach ($values as $colIndex => $val) {
                $colLetter = Coordinate::stringFromColumnIndex($colIndex + 1);
                $cellCoord = "{$colLetter}{$rowNum}";
                if (isset($textColumns[$colIndex])) {
                    $sheet->setCellValueExplicit($cellCoord, (string) $val, DataType::TYPE_STRING);
                } elseif ($val !== null) {
                    $sheet->setCellValue($cellCoord, $val);
                    $qtyFormat = (fmod($val, 1.0) == 0.0) ? '#,##0' : '#,##0.00##';
                    $sheet->getStyle($cellCoord)->getNumberFormat()->setFormatCode($qtyFormat);
                }

                $displayLen = is_float($val) ? mb_strlen(formatCpQty($val)) : mb_strlen((string) ($val ?? ''));
                if ($displayLen > $colWidths[$colIndex]) {
                    $colWidths[$colIndex] = $displayLen;
                }
            }

            $isVpkDone = isCpResultVpk($row);
            $rowBg = $isVpkDone ? 'D1FAE5' : 'FEE2E2';
            $statusFg = $isVpkDone ? '065F46' : '991B1B';

            $sheet->getStyle("A{$rowNum}:{$lastCol}{$rowNum}")->applyFromArray([
                'font' => ['name' => 'Calibri', 'size' => 10, 'color' => ['rgb' => '111827']],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $rowBg]],
                'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'CBD5E1']]],
                'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
            ]);
            $sheet->getStyle("I{$rowNum}")->getFont()->setBold(true)->getColor()->setRGB($statusFg);
            $sheet->getRowDimension($rowNum)->setRowHeight(20);
            $rowNum++;
        }

        $dataEndRow = $rowNum - 1;
        $sheet->setAutoFilter("A1:{$lastCol}{$dataEndRow}");
        $sheet->getStyle("A2:E{$dataEndRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
        $sheet->getStyle("F2:F{$dataEndRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        $sheet->getStyle("G2:I{$dataEndRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
    }

    foreach ($colWidths as $colIndex => $len) {
        $colLetter = Coordinate::stringFromColumnIndex($colIndex + 1);
        $width = max(11, min(36, $len + 4));
        $sheet->getColumnDimension($colLetter)->setWidth($width);
    }

    return $spreadsheet;
}
