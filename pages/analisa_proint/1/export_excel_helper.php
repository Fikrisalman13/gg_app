<?php

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Filter active stock batch rows to selected IDs (if any) and sort by input batch order.
 */
function filterExportRows(array $activeRows, string $exportMode, array $selectedIds, array $batchOrder = []): array
{
    $filtered = $activeRows;

    if ($exportMode === 'selected') {
        $idMap = [];
        foreach ($selectedIds as $id) {
            $intId = (int) $id;
            if ($intId > 0) {
                $idMap[$intId] = true;
            }
        }

        if (empty($idMap)) {
            return [];
        }

        $filtered = array_values(array_filter($activeRows, static function (array $row) use ($idMap): bool {
            return isset($idMap[(int) ($row['stockbatchid'] ?? 0)]);
        }));
    }

    return orderRowsByBatchInput($filtered, $batchOrder);
}

/**
 * Order stock batch rows according to the user's batchno input sequence.
 */
function orderRowsByBatchInput(array $rows, array $batchOrder): array
{
    if (empty($batchOrder) || count($rows) <= 1) {
        return $rows;
    }

    $rank = array_flip(array_values($batchOrder));
    usort($rows, static function (array $a, array $b) use ($rank): int {
        $rankA = $rank[(string) ($a['batchno'] ?? '')] ?? PHP_INT_MAX;
        $rankB = $rank[(string) ($b['batchno'] ?? '')] ?? PHP_INT_MAX;
        if ($rankA !== $rankB) {
            return $rankA <=> $rankB;
        }
        return ((int) ($b['stockbatchid'] ?? 0)) <=> ((int) ($a['stockbatchid'] ?? 0));
    });

    return $rows;
}

/**
 * Build a styled PhpSpreadsheet workbook for active whstockbatch rows and unmatched summary.
 */
function buildStockBatchSpreadsheet(array $summary, array $exportRows, array $meta): Spreadsheet
{
    $spreadsheet = new Spreadsheet();
    $spreadsheet->getProperties()
        ->setCreator((string) ($meta['exported_by'] ?? 'gg_app'))
        ->setTitle('Laporan Data Stock Batch (Non-Zero)')
        ->setSubject('whstockbatch');

    $dataSheet = $spreadsheet->getActiveSheet();
    populateActiveBatchSheet($dataSheet, $summary, $exportRows, $meta);

    $summarySheet = $spreadsheet->createSheet();
    populateSummarySheet($summarySheet, $summary, $exportRows, $meta);

    $spreadsheet->setActiveSheetIndex(0);

    return $spreadsheet;
}

/**
 * Populate Sheet 1 with direct tabular data starting at row 1 and batchno in column A.
 */
function populateActiveBatchSheet(Worksheet $sheet, array $summary, array $exportRows, array $meta): void
{
    $sheet->setTitle('Data Stock Batch');
    $sheet->setShowGridlines(true);
    $sheet->getPageSetup()->setOrientation(PageSetup::ORIENTATION_LANDSCAPE);
    $sheet->getPageSetup()->setPaperSize(PageSetup::PAPERSIZE_A4);
    $sheet->getPageSetup()->setFitToWidth(1);
    $sheet->getPageSetup()->setFitToHeight(0);

    $lastCol = 'O';

    // batchno in column A, followed by the remaining whstockbatch columns in database order
    $headers = [
        'batchno',
        'stockbatchid',
        'compid',
        'wrhsid',
        'wrhslocid',
        'prodid',
        'expdate',
        'stockinqty',
        'stockoutqty',
        'stduomid',
        'balance',
        'upddate',
        'upduser',
        'updflag',
        'lot',
    ];

    $headerRow = 1;
    $sheet->fromArray($headers, null, "A{$headerRow}");
    $sheet->getStyle("A{$headerRow}:{$lastCol}{$headerRow}")->applyFromArray(getExcelHeaderStyle());
    $sheet->getRowDimension($headerRow)->setRowHeight(24);
    $sheet->freezePane('A2');

    // Reserve extra width on headers so AutoFilter dropdown arrows never overlap header text.
    $colWidths = array_map(static function (string $header): int {
        return mb_strlen($header) + 4;
    }, $headers);

    $dataStartRow = 2;
    $rowNum = $dataStartRow;
    if (empty($exportRows)) {
        $sheet->mergeCells("A{$rowNum}:{$lastCol}{$rowNum}");
        $sheet->setCellValue("A{$rowNum}", 'Tidak ada data aktif untuk kriteria ekspor ini. Lihat sheet "Ringkasan & Tidak Tampil" untuk rincian batch.');
        $sheet->getStyle("A{$rowNum}:{$lastCol}{$rowNum}")->applyFromArray([
            'font' => ['name' => 'Calibri', 'italic' => true, 'size' => 10, 'color' => ['rgb' => '6B7280']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'CBD5E1']]],
        ]);
        $sheet->getRowDimension($rowNum)->setRowHeight(24);
    } else {
        // String columns (0-based indices): batchno(0), expdate(6), upddate(11), upduser(12), updflag(13), lot(14)
        $textColumns = [0 => true, 6 => true, 11 => true, 12 => true, 13 => true, 14 => true];

        foreach ($exportRows as $idx => $row) {
            $stockIn = (float) ($row['stockinqty'] ?? 0);
            $stockOut = (float) ($row['stockoutqty'] ?? 0);
            $balance = (float) ($row['balance'] ?? 0);

            $values = [
                (string) ($row['batchno'] ?? ''),
                (int) ($row['stockbatchid'] ?? 0),
                (int) ($row['compid'] ?? 0),
                (int) ($row['wrhsid'] ?? 0),
                $row['wrhslocid'] !== null && $row['wrhslocid'] !== '' ? (int) $row['wrhslocid'] : null,
                (int) ($row['prodid'] ?? 0),
                $row['expdate'] !== null ? (string) $row['expdate'] : '',
                $stockIn,
                $stockOut,
                $row['stduomid'] !== null && $row['stduomid'] !== '' ? (int) $row['stduomid'] : null,
                $balance,
                (string) ($row['upddate'] ?? ''),
                (string) ($row['upduser'] ?? ''),
                (string) ($row['updflag'] ?? ''),
                $row['lot'] !== null ? (string) $row['lot'] : '',
            ];

            foreach ($values as $colIndex => $val) {
                $colLetter = Coordinate::stringFromColumnIndex($colIndex + 1);
                $cellCoord = "{$colLetter}{$rowNum}";
                if (isset($textColumns[$colIndex])) {
                    $sheet->setCellValueExplicit($cellCoord, (string) $val, DataType::TYPE_STRING);
                } elseif ($val !== null) {
                    $sheet->setCellValue($cellCoord, $val);
                }

                $displayLen = is_float($val) ? mb_strlen(number_format($val, 4, '.', ',')) : mb_strlen((string) ($val ?? ''));
                if ($displayLen > $colWidths[$colIndex]) {
                    $colWidths[$colIndex] = $displayLen;
                }
            }

            $fillColor = ($idx % 2 === 1) ? 'F8FAFC' : 'FFFFFF';
            $sheet->getStyle("A{$rowNum}:{$lastCol}{$rowNum}")->applyFromArray([
                'font' => ['name' => 'Calibri', 'size' => 10],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $fillColor]],
                'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'D1D5DB']]],
                'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
            ]);

            $sheet->getRowDimension($rowNum)->setRowHeight(20);
            $rowNum++;
        }

        $dataEndRow = $rowNum - 1;
        $sheet->setAutoFilter("A{$headerRow}:{$lastCol}{$dataEndRow}");

        // Column alignments and number formatting matching whstockbatch types
        $sheet->getStyle("A{$dataStartRow}:A{$dataEndRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
        $sheet->getStyle("B{$dataStartRow}:F{$dataEndRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle("B{$dataStartRow}:F{$dataEndRow}")->getNumberFormat()->setFormatCode('0');
        $sheet->getStyle("G{$dataStartRow}:G{$dataEndRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle("H{$dataStartRow}:I{$dataEndRow}")->getNumberFormat()->setFormatCode('#,##0.0000');
        $sheet->getStyle("H{$dataStartRow}:I{$dataEndRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        $sheet->getStyle("J{$dataStartRow}:J{$dataEndRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle("J{$dataStartRow}:J{$dataEndRow}")->getNumberFormat()->setFormatCode('0');
        $sheet->getStyle("K{$dataStartRow}:K{$dataEndRow}")->getNumberFormat()->setFormatCode('#,##0.0000');
        $sheet->getStyle("K{$dataStartRow}:K{$dataEndRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        $sheet->getStyle("L{$dataStartRow}:O{$dataEndRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
    }

    applySmartColumnWidths($sheet, $colWidths, 11, 42);
}

/**
 * Populate Sheet 2 with search summary counts and lists of zero-diff and not-found batches.
 */
function populateSummarySheet(Worksheet $sheet, array $summary, array $exportRows, array $meta): void
{
    $sheet->setTitle('Ringkasan & Tidak Tampil');
    $sheet->setShowGridlines(true);

    $zeroBatches = $summary['zero_diff_batches'] ?? [];
    $notFoundBatches = $summary['not_found_batches'] ?? [];

    $sheet->mergeCells('A1:E1');
    $sheet->setCellValue('A1', 'RINGKASAN PENCARIAN & DAFTAR BATCH TIDAK MASUK TABEL UTAMA');
    $sheet->getStyle('A1:E1')->applyFromArray([
        'font' => ['name' => 'Calibri', 'bold' => true, 'size' => 12, 'color' => ['rgb' => 'FFFFFF']],
        'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '1F4E78']],
        'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
    ]);
    $sheet->getRowDimension(1)->setRowHeight(26);
    $sheet->getRowDimension(2)->setRowHeight(8);

    // Summary Table (merge A:B for category label so column A stays narrow for No below)
    $sheet->mergeCells('A3:B3');
    $sheet->setCellValue('A3', 'Kategori Ringkasan');
    $sheet->setCellValue('C3', 'Jumlah');
    $sheet->getStyle('A3:C3')->applyFromArray(getExcelHeaderStyle());
    $sheet->getRowDimension(3)->setRowHeight(22);

    $summaryRows = [
        ['Total Batch Input (Unik)', (int) ($meta['total_input'] ?? 0)],
        ['Ditemukan Aktif (StockIn - StockOut <> 0)', count($summary['rows'] ?? [])],
        ['Diekspor di Sheet Utama (' . ($meta['mode_label'] ?? 'Semua Hasil') . ')', count($exportRows)],
        ['Ada di whstockbatch, Semua Selisih = 0', count($zeroBatches)],
        ['Tidak Ditemukan di whstockbatch', count($notFoundBatches)],
    ];

    $r = 4;
    foreach ($summaryRows as $item) {
        $sheet->mergeCells("A{$r}:B{$r}");
        $sheet->setCellValueExplicit("A{$r}", $item[0], DataType::TYPE_STRING);
        $sheet->setCellValue("C{$r}", $item[1]);
        $sheet->getStyle("A{$r}:C{$r}")->applyFromArray([
            'font' => ['name' => 'Calibri', 'size' => 10],
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'D1D5DB']]],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getStyle("C{$r}")->getNumberFormat()->setFormatCode('#,##0');
        $sheet->getStyle("C{$r}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        $sheet->getRowDimension($r)->setRowHeight(19);
        $r++;
    }

    // Side-by-side lists starting row 10: A-B = Zero Diff, D-E = Not Found
    $listHeaderRow = 10;
    $sheet->fromArray(['No', 'Batch No (Selisih = 0)'], null, "A{$listHeaderRow}");
    $sheet->fromArray(['No', 'Batch No (Tidak Ditemukan)'], null, "D{$listHeaderRow}");
    $sheet->getStyle("A{$listHeaderRow}:B{$listHeaderRow}")->applyFromArray(getExcelHeaderStyle('B45309'));
    $sheet->getStyle("D{$listHeaderRow}:E{$listHeaderRow}")->applyFromArray(getExcelHeaderStyle('991B1B'));
    $sheet->getRowDimension($listHeaderRow)->setRowHeight(22);

    $maxListCount = max(count($zeroBatches), count($notFoundBatches), 1);
    for ($i = 0; $i < $maxListCount; $i++) {
        $curRow = $listHeaderRow + 1 + $i;
        if (isset($zeroBatches[$i])) {
            $sheet->setCellValue("A{$curRow}", $i + 1);
            $sheet->setCellValueExplicit("B{$curRow}", (string) $zeroBatches[$i], DataType::TYPE_STRING);
        } elseif ($i === 0 && empty($zeroBatches)) {
            $sheet->setCellValue("A{$curRow}", '-');
            $sheet->setCellValue("B{$curRow}", 'Tidak ada');
        }

        if (isset($notFoundBatches[$i])) {
            $sheet->setCellValue("D{$curRow}", $i + 1);
            $sheet->setCellValueExplicit("E{$curRow}", (string) $notFoundBatches[$i], DataType::TYPE_STRING);
        } elseif ($i === 0 && empty($notFoundBatches)) {
            $sheet->setCellValue("D{$curRow}", '-');
            $sheet->setCellValue("E{$curRow}", 'Tidak ada');
        }

        if (isset($zeroBatches[$i]) || ($i === 0 && empty($zeroBatches))) {
            $sheet->getStyle("A{$curRow}:B{$curRow}")->applyFromArray([
                'font' => ['name' => 'Calibri', 'size' => 10],
                'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'D1D5DB']]],
            ]);
            $sheet->getStyle("A{$curRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        }
        if (isset($notFoundBatches[$i]) || ($i === 0 && empty($notFoundBatches))) {
            $sheet->getStyle("D{$curRow}:E{$curRow}")->applyFromArray([
                'font' => ['name' => 'Calibri', 'size' => 10],
                'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'D1D5DB']]],
            ]);
            $sheet->getStyle("D{$curRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        }
        $sheet->getRowDimension($curRow)->setRowHeight(19);
    }

    $sheet->getColumnDimension('A')->setWidth(8);
    $sheet->getColumnDimension('B')->setWidth(36);
    $sheet->getColumnDimension('C')->setWidth(14);
    $sheet->getColumnDimension('D')->setWidth(8);
    $sheet->getColumnDimension('E')->setWidth(32);
}

/**
 * Shared table header style configuration.
 */
function getExcelHeaderStyle(string $rgbHex = '2F5597'): array
{
    return [
        'font' => ['name' => 'Calibri', 'bold' => true, 'size' => 10, 'color' => ['rgb' => 'FFFFFF']],
        'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $rgbHex]],
        'alignment' => [
            'horizontal' => Alignment::HORIZONTAL_CENTER,
            'vertical' => Alignment::VERTICAL_CENTER,
            'wrapText' => true,
        ],
        'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '1E3A5F']]],
    ];
}

/**
 * Apply clamped column widths based on measured content length plus comfortable padding.
 */
function applySmartColumnWidths(Worksheet $sheet, array $colWidths, int $minWidth = 8, int $maxWidth = 40): void
{
    foreach ($colWidths as $colIndex => $len) {
        $colLetter = Coordinate::stringFromColumnIndex($colIndex + 1);
        $width = max($minWidth, min($maxWidth, $len + 4));
        $sheet->getColumnDimension($colLetter)->setWidth($width);
    }
}
