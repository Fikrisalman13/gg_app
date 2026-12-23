<?php

use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Border;
use OpenSpout\Common\Entity\Style\BorderPart;
use OpenSpout\Common\Entity\Style\CellAlignment;
use OpenSpout\Common\Entity\Style\CellVerticalAlignment;
use OpenSpout\Common\Entity\Style\Color;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\AutoFilter;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Options\PageOrientation;
use OpenSpout\Writer\XLSX\Options\PageSetup;
use OpenSpout\Writer\XLSX\Options\PaperSize;
use OpenSpout\Writer\XLSX\Writer;

/**
 * Create a thin all-around border using an RGB color code.
 */
function buildThinAllBorder(string $rgbColor = 'CBD5E1'): Border
{
    return new Border(
        new BorderPart(Border::TOP, $rgbColor, Border::WIDTH_THIN, Border::STYLE_SOLID),
        new BorderPart(Border::RIGHT, $rgbColor, Border::WIDTH_THIN, Border::STYLE_SOLID),
        new BorderPart(Border::BOTTOM, $rgbColor, Border::WIDTH_THIN, Border::STYLE_SOLID),
        new BorderPart(Border::LEFT, $rgbColor, Border::WIDTH_THIN, Border::STYLE_SOLID)
    );
}

/**
 * Build reusable OpenSpout styles once so large multi-sheet exports remain fast and memory-light.
 *
 * @return array<string, mixed>
 */
function buildComparisonExcelStylePalette(): array
{
    $cellBorder = buildThinAllBorder('CBD5E1');
    $headerBorder = buildThinAllBorder('1E3A5F');

    $titleStyle = (new Style())
        ->setFontName('Calibri')
        ->setFontSize(13)
        ->setFontBold()
        ->setFontColor('1F4E78')
        ->setCellVerticalAlignment(CellVerticalAlignment::CENTER);

    $metaLabelStyle = (new Style())
        ->setFontName('Calibri')
        ->setFontSize(10)
        ->setFontBold()
        ->setFontColor('1F2937')
        ->setBackgroundColor(Color::toARGB('F8FAFC'))
        ->setBorder($cellBorder)
        ->setCellVerticalAlignment(CellVerticalAlignment::CENTER);

    $metaValueStyle = (new Style())
        ->setFontName('Calibri')
        ->setFontSize(10)
        ->setFontColor('1F2937')
        ->setBackgroundColor(Color::toARGB('F8FAFC'))
        ->setBorder($cellBorder)
        ->setCellVerticalAlignment(CellVerticalAlignment::CENTER);

    $headerStyle = (new Style())
        ->setFontName('Calibri')
        ->setFontSize(10)
        ->setFontBold()
        ->setFontColor('FFFFFF')
        ->setBackgroundColor(Color::toARGB('1F4E78'))
        ->setBorder($headerBorder)
        ->setCellAlignment(CellAlignment::CENTER)
        ->setCellVerticalAlignment(CellVerticalAlignment::CENTER)
        ->setShouldWrapText();

    $emptyRowStyle = (new Style())
        ->setFontName('Calibri')
        ->setFontSize(10)
        ->setFontItalic()
        ->setFontColor('6B7280')
        ->setBorder($cellBorder)
        ->setCellAlignment(CellAlignment::CENTER)
        ->setCellVerticalAlignment(CellVerticalAlignment::CENTER);

    $baseDataStyle = (new Style())
        ->setFontName('Calibri')
        ->setFontSize(10)
        ->setFontColor('111827')
        ->setBorder($cellBorder)
        ->setCellVerticalAlignment(CellVerticalAlignment::CENTER);

    $centerStyle = (new Style())->setCellAlignment(CellAlignment::CENTER);
    $intStyle = (new Style())->setCellAlignment(CellAlignment::RIGHT)->setFormat('#,##0');
    $diffStyle = (new Style())->setCellAlignment(CellAlignment::RIGHT)->setFormat('+#,##0;-#,##0;0');
    $qtyStyle = (new Style())->setCellAlignment(CellAlignment::RIGHT)->setFormat('#,##0.##');
    $wrapStyle = (new Style())->setShouldWrapText();

    $statusRowStyles = [];
    $statusBadgeStyles = [];
    foreach (getCompareStatusCatalog() as $code => $meta) {
        $bgArgb = Color::toARGB($meta['excel_bg']);
        $statusRowStyles[$code] = (new Style())
            ->setFontName('Calibri')
            ->setFontSize(10)
            ->setFontColor('111827')
            ->setBackgroundColor($bgArgb)
            ->setBorder($cellBorder)
            ->setCellVerticalAlignment(CellVerticalAlignment::CENTER);

        $statusBadgeStyles[$code] = (new Style())
            ->setFontName('Calibri')
            ->setFontSize(10)
            ->setFontBold()
            ->setFontColor($meta['excel_fg'])
            ->setBackgroundColor($bgArgb)
            ->setBorder($cellBorder)
            ->setCellAlignment(CellAlignment::CENTER)
            ->setCellVerticalAlignment(CellVerticalAlignment::CENTER);
    }

    $makeBadgeStyle = static function (string $fgRgb, string $bgRgb) use ($cellBorder): Style {
        return (new Style())
            ->setFontName('Calibri')
            ->setFontSize(10)
            ->setFontBold()
            ->setFontColor($fgRgb)
            ->setBackgroundColor(Color::toARGB($bgRgb))
            ->setBorder($cellBorder)
            ->setCellAlignment(CellAlignment::CENTER)
            ->setCellVerticalAlignment(CellVerticalAlignment::CENTER);
    };

    $dbBadgeStyles = [
        'DB LAMA' => $makeBadgeStyle('075985', 'E0F2FE'),
        'DB BARU' => $makeBadgeStyle('166534', 'DCFCE7'),
    ];

    $rtgBaruBadgeStyles = [
        'BELUM' => $makeBadgeStyle('991B1B', 'FEE2E2'),
        'KURANG' => $makeBadgeStyle('92400E', 'FEF3C7'),
        'SUDAH' => $makeBadgeStyle('065F46', 'D1FAE5'),
    ];

    $totalRowStyle = (new Style())
        ->setFontName('Calibri')
        ->setFontSize(10)
        ->setFontBold()
        ->setFontColor('1F2937')
        ->setBackgroundColor(Color::toARGB('E2E8F0'))
        ->setBorder($cellBorder)
        ->setCellVerticalAlignment(CellVerticalAlignment::CENTER);

    return [
        'title' => $titleStyle,
        'meta_label' => $metaLabelStyle,
        'meta_value' => $metaValueStyle,
        'header' => $headerStyle,
        'empty' => $emptyRowStyle,
        'base' => $baseDataStyle,
        'center' => $centerStyle,
        'int' => $intStyle,
        'diff' => $diffStyle,
        'qty' => $qtyStyle,
        'wrap' => $wrapStyle,
        'status_row' => $statusRowStyles,
        'status_badge' => $statusBadgeStyles,
        'db_badge' => $dbBadgeStyles,
        'rtg_baru_badge' => $rtgBaruBadgeStyles,
        'total_row' => $totalRowStyle,
    ];
}

/**
 * Configure Sheet 1 metadata merges before opening the OpenSpout writer.
 */
function configureComparisonExcelOptions(): Options
{
    $options = new Options();
    $defaultStyle = (new Style())->setFontName('Calibri')->setFontSize(10);
    $options->DEFAULT_ROW_STYLE = $defaultStyle;
    $options->setPageSetup(new PageSetup(PageOrientation::LANDSCAPE, PaperSize::A4, 0, 1));

    // Sheet 0 (Ringkasan prdnmbr): title and filter metadata merges across 16 columns (A..P)
    $options->mergeCells(0, 1, 15, 1, 0);
    $options->mergeCells(1, 2, 7, 2, 0);
    $options->mergeCells(9, 2, 15, 2, 0);
    $options->mergeCells(1, 3, 7, 3, 0);
    $options->mergeCells(9, 3, 15, 3, 0);
    $options->mergeCells(1, 4, 7, 4, 0);
    $options->mergeCells(9, 4, 15, 4, 0);

    return $options;
}

/**
 * Write Sheet 1 ('Ringkasan prdnmbr') rows and sheet view configuration.
 */
function writeComparisonSummarySheet(Writer $writer, array $comparison, array $meta, array $palette): void
{
    $sheet = $writer->getCurrentSheet();
    $sheet->setName('Ringkasan prdnmbr');

    $counts = $comparison['counts'];
    $rows = $comparison['summary_rows'];

    // Row 1: Title
    $writer->addRow(Row::fromValues(
        ['LAPORAN PERBANDINGAN ROUTING PRODUKSI (DB LAMA vs DB BARU)'],
        $palette['title']
    ));

    // Rows 2..4: Filter metadata
    $metaColStyles = [
        0 => $palette['meta_label'],
        8 => $palette['meta_label'],
    ];
    $writer->addRow(Row::fromValuesWithStyles([
        'Workcenter',
        (string) ($meta['workcenter_label'] ?? '-'),
        '', '', '', '', '', '',
        'Filter Status',
        (string) ($meta['status_filter_label'] ?? 'Semua (Patokan DB Lama)'),
        '', '', '', '', '', '',
    ], $palette['meta_value'], $metaColStyles));

    $writer->addRow(Row::fromValuesWithStyles([
        'Periode DB Lama',
        (string) ($meta['lama_period'] ?? '10/12/2026 - 18/12/2026 (Terkunci)'),
        '', '', '', '', '', '',
        'Periode DB Baru',
        (string) ($meta['baru_period'] ?? '-'),
        '', '', '', '', '', '',
    ], $palette['meta_value'], $metaColStyles));

    $summaryText = sprintf(
        'HARUS: %d Rtg (%d CP) | SUDAH: %d Rtg (%d CP) | BELUM: %d Rtg (%d CP)',
        $counts['harus_rtg'] ?? 0,
        $counts['harus_cp'] ?? 0,
        $counts['sudah_rtg'] ?? 0,
        $counts['sudah_cp'] ?? 0,
        $counts['belum_rtg'] ?? 0,
        $counts['belum_cp'] ?? 0
    );
    $writer->addRow(Row::fromValuesWithStyles([
        'Ringkasan',
        $summaryText,
        '', '', '', '', '', '',
        'Diekspor',
        (string) (($meta['exported_at'] ?? '-') . ' oleh ' . ($meta['exported_by'] ?? '-')),
        '', '', '', '', '', '',
    ], $palette['meta_value'], $metaColStyles));

    // Row 5: Blank spacer
    $writer->addRow(Row::fromValues(['']));

    // Row 6: Table Header
    $headers = [
        'No',
        'No. CP (prdnmbr)',
        'Workcenter',
        'Prod Code',
        'Prod Name',
        'Jml Rtg Lama',
        'Jml Rtg Baru',
        'Selisih Kurang',
        'Keterangan',
        'Posisi Saat Ini (Baru)',
        'Next Routing (Baru)',
        'Periode Startdate Lama',
        'Periode Startdate Baru',
        'Daftar Routing Lama (Terfilter)',
        'Daftar Routing Baru (Terfilter)',
        'Status',
    ];
    $writer->addRow(Row::fromValues($headers, $palette['header']));

    $sheet->setSheetView((new SheetView())->setFreezeRow(7));

    $colWidths = [7, 21, 24, 18, 32, 13, 13, 14, 24, 28, 28, 22, 22, 44, 44, 24];
    foreach ($colWidths as $idx => $w) {
        $sheet->setColumnWidth($w, $idx + 1);
    }

    if (empty($rows)) {
        $writer->addRow(Row::fromValues(['Tidak ada data prdnmbr yang sesuai filter.'], $palette['empty']));
        return;
    }

    foreach ($rows as $idx => $row) {
        $statusCode = (string) ($row['status'] ?? '');
        $rowStyle = $palette['status_row'][$statusCode] ?? $palette['base'];
        $statusCellStyle = $palette['status_badge'][$statusCode] ?? $rowStyle;

        $colStyles = [
            0 => $palette['center'],
            5 => $palette['int'],
            6 => $palette['int'],
            7 => $palette['int'],
            13 => $palette['wrap'],
            14 => $palette['wrap'],
            15 => $statusCellStyle,
        ];

        $values = [
            $idx + 1,
            (string) ($row['prdnmbr'] ?? ''),
            (string) ($row['workcenter_display'] ?? ''),
            (string) ($row['prodcode'] ?? ''),
            (string) ($row['prodname'] ?? ''),
            (int) ($row['rtg_count_lama'] ?? 0),
            (int) ($row['rtg_count_baru'] ?? 0),
            (int) ($row['kurang_rtg'] ?? 0),
            (string) ($row['sub_note'] ?? '-'),
            (string) ($row['posisi_saat_ini'] ?? '-'),
            (string) ($row['next_routing'] ?? '-'),
            (string) ($row['period_lama'] ?? '-'),
            (string) ($row['period_baru'] ?? '-'),
            (string) ($row['rtg_summary_lama'] ?? '-'),
            (string) ($row['rtg_summary_baru'] ?? '-'),
            (string) ($row['status_label'] ?? ''),
        ];

        $writer->addRow(Row::fromValuesWithStyles($values, $rowStyle, $colStyles));
    }

    $sheet->setAutoFilter(new AutoFilter(0, 6, 15, 6 + count($rows)));
}

/**
 * Write Sheet 2 ('Detail Routing Terfilter') rows and sheet view configuration.
 */
function writeComparisonDetailSheet(Writer $writer, array $detailRows, array $palette): void
{
    $sheet = $writer->addNewSheetAndMakeItCurrent();
    $sheet->setName('Detail Routing Terfilter');

    $headers = [
        'No',
        'No. CP (prdnmbr)',
        'Status prdnmbr',
        'Sumber DB',
        'Workcenter',
        'Prod Code',
        'Prod Name',
        'Seq (rtgseq)',
        'rtgmsid',
        'Nama Routing (rtgname)',
        'Startdate',
        'Enddate',
        'Prd Qty',
        'Fg Result',
        'Fg Rework',
    ];
    $writer->addRow(Row::fromValues($headers, $palette['header']));
    $sheet->setSheetView((new SheetView())->setFreezeRow(2));

    $colWidths = [7, 21, 18, 13, 24, 18, 32, 12, 10, 34, 13, 13, 13, 11, 11];
    foreach ($colWidths as $idx => $w) {
        $sheet->setColumnWidth($w, $idx + 1);
    }

    if (empty($detailRows)) {
        $writer->addRow(Row::fromValues(['Tidak ada baris detail routing.'], $palette['empty']));
        return;
    }

    foreach ($detailRows as $idx => $row) {
        $statusCode = (string) ($row['status'] ?? '');
        $sourceDb = (string) ($row['source_db'] ?? '');
        $qtyRaw = $row['prdqty'] ?? null;

        $colStyles = [
            0 => $palette['center'],
            2 => $palette['status_badge'][$statusCode] ?? $palette['base'],
            3 => $palette['db_badge'][$sourceDb] ?? $palette['base'],
            7 => $palette['int'],
            8 => $palette['int'],
            12 => $palette['qty'],
            13 => $palette['center'],
            14 => $palette['center'],
        ];

        $values = [
            $idx + 1,
            (string) ($row['prdnmbr'] ?? ''),
            (string) ($row['status_label'] ?? ''),
            $sourceDb,
            (string) ($row['workcenter_display'] ?? ''),
            (string) ($row['prodcode'] ?? ''),
            (string) ($row['prodname'] ?? ''),
            $row['rtgseq'] !== null ? (int) $row['rtgseq'] : '',
            $row['rtgmsid'] !== null ? (int) $row['rtgmsid'] : '',
            (string) ($row['rtgname'] ?? ''),
            (string) ($row['startdate'] ?? '-'),
            (string) ($row['enddate'] ?? '-'),
            ($qtyRaw !== null && $qtyRaw !== '') ? (float) $qtyRaw : '',
            (string) ($row['fgresult'] ?? ''),
            (string) ($row['fgrework'] ?? ''),
        ];

        $writer->addRow(Row::fromValuesWithStyles($values, $palette['base'], $colStyles));
    }

    $sheet->setAutoFilter(new AutoFilter(0, 1, 14, 1 + count($detailRows)));
}

/**
 * Write Sheet 3 ('Rekap Routing Belum') summarizing missing-CP routings grouped by rtgname.
 */
function writeComparisonRtgSummarySheet(Writer $writer, array $belumByRtgName, array $palette): void
{
    $sheet = $writer->addNewSheetAndMakeItCurrent();
    $sheet->setName('Rekap Routing Belum');

    $headers = [
        'No',
        'Nama Routing (rtgname)',
        'Total Routing Belum',
        'Jumlah CP',
        'Di CP Kurang Sebagian',
        'Di CP 0 Rtg di Baru',
    ];
    $writer->addRow(Row::fromValues($headers, $palette['header']));
    $sheet->setSheetView((new SheetView())->setFreezeRow(2));

    $colWidths = [7, 38, 20, 14, 22, 22];
    foreach ($colWidths as $idx => $w) {
        $sheet->setColumnWidth($w, $idx + 1);
    }

    if (empty($belumByRtgName)) {
        $writer->addRow(Row::fromValues(['Tidak ada routing yang belum diinput ulang.'], $palette['empty']));
        return;
    }

    $colStyles = [
        0 => $palette['center'],
        2 => $palette['int'],
        3 => $palette['int'],
        4 => $palette['int'],
        5 => $palette['int'],
    ];

    foreach ($belumByRtgName as $idx => $item) {
        $writer->addRow(Row::fromValuesWithStyles([
            $idx + 1,
            (string) ($item['rtgname'] ?? ''),
            (int) ($item['rtg_count'] ?? 0),
            (int) ($item['cp_count'] ?? 0),
            (int) ($item['belum_sebagian_rtg'] ?? 0),
            (int) ($item['belum_nol_rtg'] ?? 0),
        ], $palette['base'], $colStyles));
    }

    $sheet->setAutoFilter(new AutoFilter(0, 1, 5, 1 + count($belumByRtgName)));
}

/**
 * Write Sheet 4 ('Beban Posisi DB Baru') summarizing BELUM_INPUT CP load by current DB Baru position.
 */
function writeComparisonBebanPosisiSheet(Writer $writer, array $bebanByPosisi, array $palette): void
{
    $sheet = $writer->addNewSheetAndMakeItCurrent();
    $sheet->setName('Beban Posisi DB Baru');

    $headers = [
        'No',
        'Posisi Saat Ini (DB Baru)',
        'Jumlah CP',
        'Total Selisih Kurang Rtg',
        'Sedang Jalan (CP)',
        'Belum Start (CP)',
        'Selesai di Baru (CP)',
        'Tidak Ada di DB Baru (CP)',
    ];
    $writer->addRow(Row::fromValues($headers, $palette['header']));
    $sheet->setSheetView((new SheetView())->setFreezeRow(2));

    $colWidths = [7, 38, 14, 22, 18, 18, 20, 24];
    foreach ($colWidths as $idx => $w) {
        $sheet->setColumnWidth($w, $idx + 1);
    }

    if (empty($bebanByPosisi)) {
        $writer->addRow(Row::fromValues(['Tidak ada beban posisi CP saat ini.'], $palette['empty']));
        return;
    }

    $colStyles = [
        0 => $palette['center'],
        2 => $palette['int'],
        3 => $palette['int'],
        4 => $palette['int'],
        5 => $palette['int'],
        6 => $palette['int'],
        7 => $palette['int'],
    ];

    $sumCp = 0;
    $sumKurang = 0;
    $sumInProg = 0;
    $sumBelStart = 0;
    $sumAtLast = 0;
    $sumNotInBaru = 0;

    foreach ($bebanByPosisi as $idx => $item) {
        $cpCnt = (int) ($item['cp_count'] ?? 0);
        $kurang = (int) ($item['total_kurang_rtg'] ?? 0);
        $inProg = (int) ($item['in_progress_cp'] ?? 0);
        $belStart = (int) ($item['belum_start_cp'] ?? 0);
        $atLast = (int) ($item['at_last_cp'] ?? 0);
        $notInBaru = (int) ($item['not_in_baru_cp'] ?? 0);

        $sumCp += $cpCnt;
        $sumKurang += $kurang;
        $sumInProg += $inProg;
        $sumBelStart += $belStart;
        $sumAtLast += $atLast;
        $sumNotInBaru += $notInBaru;

        $writer->addRow(Row::fromValuesWithStyles([
            $idx + 1,
            (string) ($item['posisi_name'] ?? ''),
            $cpCnt,
            $kurang,
            $inProg,
            $belStart,
            $atLast,
            $notInBaru,
        ], $palette['base'], $colStyles));
    }

    $writer->addRow(Row::fromValuesWithStyles([
        '',
        'TOTAL',
        $sumCp,
        $sumKurang,
        $sumInProg,
        $sumBelStart,
        $sumAtLast,
        $sumNotInBaru,
    ], $palette['total_row'], [
        2 => $palette['int'],
        3 => $palette['int'],
        4 => $palette['int'],
        5 => $palette['int'],
        6 => $palette['int'],
        7 => $palette['int'],
    ]));

    $sheet->setAutoFilter(new AutoFilter(0, 1, 7, 1 + count($bebanByPosisi)));
}

/**
 * Stream or save the multi-sheet comparison workbook (.xlsx) via OpenSpout.
 */
function writeComparisonExcel(array $comparison, array $meta, string $target, bool $toBrowser = false): void
{
    $options = configureComparisonExcelOptions();
    $palette = buildComparisonExcelStylePalette();

    $writer = new Writer($options);
    if ($toBrowser) {
        $writer->openToBrowser($target);
    } else {
        $writer->openToFile($target);
    }

    writeComparisonSummarySheet($writer, $comparison, $meta, $palette);
    writeComparisonDetailSheet($writer, $comparison['detail_rows'], $palette);
    writeComparisonRtgSummarySheet($writer, $comparison['belum_by_rtgname'] ?? [], $palette);
    writeComparisonBebanPosisiSheet($writer, $comparison['beban_by_posisi'] ?? [], $palette);

    $writer->close();
}

/**
 * Sanitize and deduplicate an Excel worksheet name within the 31-character limit.
 *
 * @param array<string, bool> $usedLowerNames
 */
function sanitizeExcelSheetName(string $rawName, array &$usedLowerNames): string
{
    $cleaned = preg_replace('/[\\\\\/\?\*\:\[\]]+/', ' ', $rawName) ?? '';
    $cleaned = trim((string) (preg_replace('/\s+/', ' ', $cleaned) ?? ''));
    if ($cleaned === '') {
        $cleaned = 'Routing';
    }

    $candidate = mb_substr($cleaned, 0, 31, 'UTF-8');
    $lower = mb_strtolower($candidate, 'UTF-8');
    if (!isset($usedLowerNames[$lower])) {
        $usedLowerNames[$lower] = true;
        return $candidate;
    }

    $counter = 2;
    while (true) {
        $suffix = " ({$counter})";
        $maxBaseLen = 31 - mb_strlen($suffix, 'UTF-8');
        $base = rtrim(mb_substr($cleaned, 0, $maxBaseLen, 'UTF-8'));
        $candidate = $base . $suffix;
        $lower = mb_strtolower($candidate, 'UTF-8');
        if (!isset($usedLowerNames[$lower])) {
            $usedLowerNames[$lower] = true;
            return $candidate;
        }
        $counter++;
    }
}

/**
 * Assign unique Excel sheet names and configure cell merges for per-routing export.
 *
 * @param array<int, array<string, mixed>> $payloads
 * @return array{options: Options, sheet_names: array<int, string>}
 */
function configurePerRoutingExcelOptions(array $payloads): array
{
    $options = new Options();
    $options->DEFAULT_ROW_STYLE = (new Style())->setFontName('Calibri')->setFontSize(10);
    $options->setPageSetup(new PageSetup(PageOrientation::LANDSCAPE, PaperSize::A4, 0, 1));

    // Sheet 0 ('Rekap Terpilih'): 7 columns (A..G)
    $options->mergeCells(0, 1, 6, 1, 0);
    $options->mergeCells(1, 2, 6, 2, 0);
    $options->mergeCells(1, 3, 3, 3, 0);
    $options->mergeCells(5, 3, 6, 3, 0);
    $options->mergeCells(1, 4, 3, 4, 0);
    $options->mergeCells(5, 4, 6, 4, 0);

    $usedLowerNames = ['rekap terpilih' => true];
    $sheetNames = [];
    foreach ($payloads as $idx => $payload) {
        $sheetIdx = $idx + 1;
        $sheetNames[$idx] = sanitizeExcelSheetName((string) ($payload['rtgname'] ?? ''), $usedLowerNames);

        // Each routing sheet: 13 columns (A..M)
        $options->mergeCells(0, 1, 12, 1, $sheetIdx);
        $options->mergeCells(1, 2, 5, 2, $sheetIdx);
        $options->mergeCells(7, 2, 12, 2, $sheetIdx);
        $options->mergeCells(1, 3, 12, 3, $sheetIdx);
    }

    return [
        'options' => $options,
        'sheet_names' => $sheetNames,
    ];
}

/**
 * Write Sheet 0 ('Rekap Terpilih') summarizing every selected routing sheet.
 *
 * @param array<int, array<string, mixed>> $payloads
 * @param array<int, string> $sheetNames
 */
function writePerRoutingRecapSheet(Writer $writer, array $payloads, array $sheetNames, array $meta, array $palette): void
{
    $sheet = $writer->getCurrentSheet();
    $sheet->setName('Rekap Terpilih');

    $writer->addRow(Row::fromValues(
        ['LAPORAN EXPORT PER ROUTING - BELUM DI INPUT ULANG (1 SHEET = 1 ROUTING)'],
        $palette['title']
    ));

    $writer->addRow(Row::fromValuesWithStyles([
        'Workcenter',
        (string) ($meta['workcenter_label'] ?? '-'),
        '', '', '', '', '',
    ], $palette['meta_value'], [0 => $palette['meta_label']]));

    $writer->addRow(Row::fromValuesWithStyles([
        'Periode DB Lama',
        (string) ($meta['lama_period'] ?? '-'),
        '', '',
        'Periode DB Baru',
        (string) ($meta['baru_period'] ?? '-'),
        '',
    ], $palette['meta_value'], [0 => $palette['meta_label'], 4 => $palette['meta_label']]));

    $writer->addRow(Row::fromValuesWithStyles([
        'Routing Dipilih',
        count($payloads) . ' Jenis Routing',
        '', '',
        'Diekspor',
        (string) (($meta['exported_at'] ?? '-') . ' oleh ' . ($meta['exported_by'] ?? '-')),
        '',
    ], $palette['meta_value'], [0 => $palette['meta_label'], 4 => $palette['meta_label']]));

    $writer->addRow(Row::fromValues(['']));

    $headers = [
        'No',
        'Nama Routing (rtgname)',
        'Nama Sheet',
        'Total Rtg di CP Belum',
        'Jumlah CP',
        'Rtg Ini Belum di Baru (CP)',
        'Rtg Ini Sudah Ada di Baru (CP)',
    ];
    $writer->addRow(Row::fromValues($headers, $palette['header']));
    $sheet->setSheetView((new SheetView())->setFreezeRow(7));

    $colWidths = [7, 38, 32, 22, 14, 26, 28];
    foreach ($colWidths as $idx => $w) {
        $sheet->setColumnWidth($w, $idx + 1);
    }

    $colStyles = [
        0 => $palette['center'],
        3 => $palette['int'],
        4 => $palette['int'],
        5 => $palette['int'],
        6 => $palette['int'],
    ];

    $sumRtgOcc = 0;
    $sumCp = 0;
    $sumBelumCp = 0;
    $sumSudahCp = 0;

    foreach ($payloads as $idx => $payload) {
        $rtgOcc = (int) ($payload['total_rtg_occ'] ?? 0);
        $cpCnt = (int) ($payload['cp_count'] ?? 0);
        $belumCp = (int) ($payload['rtg_belum_di_baru_cp'] ?? 0);
        $sudahCp = (int) ($payload['rtg_sudah_di_baru_cp'] ?? 0);

        $sumRtgOcc += $rtgOcc;
        $sumCp += $cpCnt;
        $sumBelumCp += $belumCp;
        $sumSudahCp += $sudahCp;

        $writer->addRow(Row::fromValuesWithStyles([
            $idx + 1,
            (string) ($payload['rtgname'] ?? ''),
            $sheetNames[$idx] ?? '',
            $rtgOcc,
            $cpCnt,
            $belumCp,
            $sudahCp,
        ], $palette['base'], $colStyles));
    }

    $writer->addRow(Row::fromValuesWithStyles([
        '',
        'TOTAL',
        count($payloads) . ' Sheet Routing',
        $sumRtgOcc,
        $sumCp,
        $sumBelumCp,
        $sumSudahCp,
    ], $palette['total_row'], [
        3 => $palette['int'],
        4 => $palette['int'],
        5 => $palette['int'],
        6 => $palette['int'],
    ]));

    if (!empty($payloads)) {
        $sheet->setAutoFilter(new AutoFilter(0, 6, 6, 6 + count($payloads)));
    }
}

/**
 * Write one worksheet dedicated to a single selected routing (1 row per unique CP).
 */
function writeSingleRoutingSheet(Writer $writer, array $payload, string $sheetName, array $meta, array $palette): void
{
    $sheet = $writer->addNewSheetAndMakeItCurrent();
    $sheet->setName($sheetName);

    $rtgName = (string) ($payload['rtgname'] ?? '');
    $rows = $payload['rows'] ?? [];

    $writer->addRow(Row::fromValues(
        ['DAFTAR CP BELUM DI INPUT ULANG — ROUTING: ' . $rtgName],
        $palette['title']
    ));

    $writer->addRow(Row::fromValuesWithStyles([
        'Workcenter',
        (string) ($meta['workcenter_label'] ?? '-'),
        '', '', '', '',
        'Periode Filter',
        'Lama: ' . ($meta['lama_period'] ?? '-') . ' | Baru: ' . ($meta['baru_period'] ?? '-'),
        '', '', '', '', '',
    ], $palette['meta_value'], [0 => $palette['meta_label'], 6 => $palette['meta_label']]));

    $ringkasan = sprintf(
        'Total: %d Rtg dari %d CP (Routing ini belum ada/kurang di Baru: %d CP | Routing ini sudah ada di Baru: %d CP)',
        (int) ($payload['total_rtg_occ'] ?? 0),
        (int) ($payload['cp_count'] ?? 0),
        (int) ($payload['rtg_belum_di_baru_cp'] ?? 0),
        (int) ($payload['rtg_sudah_di_baru_cp'] ?? 0)
    );
    $writer->addRow(Row::fromValuesWithStyles([
        'Ringkasan',
        $ringkasan,
        '', '', '', '', '', '', '', '', '', '', '',
    ], $palette['meta_value'], [0 => $palette['meta_label']]));

    $writer->addRow(Row::fromValues(['']));

    $headers = [
        'No',
        'No. CP (prdnmbr)',
        'Workcenter',
        'Prod Code',
        'Prod Name',
        'Jml Rtg Lama (CP)',
        'Jml Rtg Baru (CP)',
        'Selisih Kurang (CP)',
        'Status Routing Ini di Baru',
        'Tgl Start Routing Ini (Lama)',
        'Tgl Start Routing Ini (Baru)',
        'Status CP',
        'Keterangan CP',
    ];
    $writer->addRow(Row::fromValues($headers, $palette['header']));
    $sheet->setSheetView((new SheetView())->setFreezeRow(6));

    $colWidths = [7, 21, 24, 18, 32, 16, 16, 17, 23, 24, 24, 23, 22];
    foreach ($colWidths as $idx => $w) {
        $sheet->setColumnWidth($w, $idx + 1);
    }

    if (empty($rows)) {
        $writer->addRow(Row::fromValues(['Tidak ada CP untuk routing ini.'], $palette['empty']));
        return;
    }

    foreach ($rows as $idx => $row) {
        $cpStatusCode = (string) ($row['status'] ?? '');
        $rowStyle = $palette['status_row'][$cpStatusCode] ?? $palette['base'];
        $cpStatusBadge = $palette['status_badge'][$cpStatusCode] ?? $rowStyle;
        $rtgBaruCode = (string) ($row['rtg_baru_status_code'] ?? 'BELUM');
        $rtgBaruBadge = $palette['rtg_baru_badge'][$rtgBaruCode] ?? $rowStyle;

        $colStyles = [
            0 => $palette['center'],
            5 => $palette['int'],
            6 => $palette['int'],
            7 => $palette['int'],
            8 => $rtgBaruBadge,
            11 => $cpStatusBadge,
        ];

        $writer->addRow(Row::fromValuesWithStyles([
            $idx + 1,
            (string) ($row['prdnmbr'] ?? ''),
            (string) ($row['workcenter_display'] ?? ''),
            (string) ($row['prodcode'] ?? ''),
            (string) ($row['prodname'] ?? ''),
            (int) ($row['rtg_count_lama'] ?? 0),
            (int) ($row['rtg_count_baru'] ?? 0),
            (int) ($row['kurang_rtg'] ?? 0),
            (string) ($row['rtg_baru_status_label'] ?? ''),
            (string) ($row['lama_startdates'] ?? '-'),
            (string) ($row['baru_startdates'] ?? '-'),
            (string) ($row['status_label'] ?? ''),
            (string) ($row['sub_note'] ?? ''),
        ], $rowStyle, $colStyles));
    }

    $sheet->setAutoFilter(new AutoFilter(0, 5, 12, 5 + count($rows)));
}

/**
 * Stream or save a per-routing multi-sheet workbook (Sheet 0: Rekap Terpilih, Sheets 1..N: 1 sheet per routing).
 *
 * @param array<int, array<string, mixed>> $payloads
 */
function writePerRoutingComparisonExcel(array $payloads, array $meta, string $target, bool $toBrowser = false): void
{
    $config = configurePerRoutingExcelOptions($payloads);
    $palette = buildComparisonExcelStylePalette();

    $writer = new Writer($config['options']);
    if ($toBrowser) {
        $writer->openToBrowser($target);
    } else {
        $writer->openToFile($target);
    }

    writePerRoutingRecapSheet($writer, $payloads, $config['sheet_names'], $meta, $palette);
    foreach ($payloads as $idx => $payload) {
        writeSingleRoutingSheet($writer, $payload, $config['sheet_names'][$idx], $meta, $palette);
    }

    $writer->close();
}

/**
 * Assign unique Excel sheet names and configure merges for per-position export.
 *
 * @param array<int, array<string, mixed>> $payloads
 * @return array{options: Options, sheet_names: array<int, string>}
 */
function configurePerPosisiExcelOptions(array $payloads): array
{
    $options = new Options();
    $options->DEFAULT_ROW_STYLE = (new Style())->setFontName('Calibri')->setFontSize(10);
    $options->setPageSetup(new PageSetup(PageOrientation::LANDSCAPE, PaperSize::A4, 0, 1));

    // Sheet 0 ('Rekap Posisi Terpilih'): 8 columns (A..H)
    $options->mergeCells(0, 1, 7, 1, 0);
    $options->mergeCells(1, 2, 7, 2, 0);
    $options->mergeCells(1, 3, 3, 3, 0);
    $options->mergeCells(5, 3, 7, 3, 0);
    $options->mergeCells(1, 4, 3, 4, 0);
    $options->mergeCells(5, 4, 7, 4, 0);

    $usedLowerNames = ['rekap posisi terpilih' => true];
    $sheetNames = [];
    foreach ($payloads as $idx => $payload) {
        $sheetIdx = $idx + 1;
        $sheetNames[$idx] = sanitizeExcelSheetName((string) ($payload['posisi_name'] ?? ''), $usedLowerNames);

        // Each position sheet: 12 columns (A..L)
        $options->mergeCells(0, 1, 11, 1, $sheetIdx);
        $options->mergeCells(1, 2, 5, 2, $sheetIdx);
        $options->mergeCells(7, 2, 11, 2, $sheetIdx);
        $options->mergeCells(1, 3, 11, 3, $sheetIdx);
    }

    return [
        'options' => $options,
        'sheet_names' => $sheetNames,
    ];
}

/**
 * Write Sheet 0 ('Rekap Posisi Terpilih') summarizing every selected DB Baru position sheet.
 *
 * @param array<int, array<string, mixed>> $payloads
 * @param array<int, string> $sheetNames
 */
function writePerPosisiRecapSheet(Writer $writer, array $payloads, array $sheetNames, array $meta, array $palette): void
{
    $sheet = $writer->getCurrentSheet();
    $sheet->setName('Rekap Posisi Terpilih');

    $writer->addRow(Row::fromValues(
        ['LAPORAN BEBAN POSISI CP SAAT INI DI DB BARU (1 SHEET = 1 POSISI)'],
        $palette['title']
    ));

    $writer->addRow(Row::fromValuesWithStyles([
        'Workcenter',
        (string) ($meta['workcenter_label'] ?? '-'),
        '', '', '', '', '', '',
    ], $palette['meta_value'], [0 => $palette['meta_label']]));

    $writer->addRow(Row::fromValuesWithStyles([
        'Periode DB Lama',
        (string) ($meta['lama_period'] ?? '-'),
        '', '',
        'Periode DB Baru',
        (string) ($meta['baru_period'] ?? '-'),
        '', '',
    ], $palette['meta_value'], [0 => $palette['meta_label'], 4 => $palette['meta_label']]));

    $writer->addRow(Row::fromValuesWithStyles([
        'Posisi Dipilih',
        count($payloads) . ' Posisi Routing',
        '', '',
        'Diekspor',
        (string) (($meta['exported_at'] ?? '-') . ' oleh ' . ($meta['exported_by'] ?? '-')),
        '', '',
    ], $palette['meta_value'], [0 => $palette['meta_label'], 4 => $palette['meta_label']]));

    $writer->addRow(Row::fromValues(['']));

    $headers = [
        'No',
        'Posisi Saat Ini (DB Baru)',
        'Nama Sheet',
        'Jumlah CP',
        'Total Selisih Kurang Rtg',
        'Sedang Jalan (CP)',
        'Belum Start (CP)',
        'Lainnya (Selesai/Tdk Ada)',
    ];
    $writer->addRow(Row::fromValues($headers, $palette['header']));
    $sheet->setSheetView((new SheetView())->setFreezeRow(7));

    $colWidths = [7, 38, 32, 14, 22, 18, 18, 24];
    foreach ($colWidths as $idx => $w) {
        $sheet->setColumnWidth($w, $idx + 1);
    }

    $colStyles = [
        0 => $palette['center'],
        3 => $palette['int'],
        4 => $palette['int'],
        5 => $palette['int'],
        6 => $palette['int'],
        7 => $palette['int'],
    ];

    $sumCp = 0;
    $sumKurang = 0;
    $sumInProg = 0;
    $sumBelStart = 0;
    $sumOther = 0;

    foreach ($payloads as $idx => $payload) {
        $cpCnt = (int) ($payload['cp_count'] ?? 0);
        $kurang = (int) ($payload['total_kurang_rtg'] ?? 0);
        $inProg = (int) ($payload['in_progress_cp'] ?? 0);
        $belStart = (int) ($payload['belum_start_cp'] ?? 0);
        $other = (int) ($payload['at_last_cp'] ?? 0) + (int) ($payload['not_in_baru_cp'] ?? 0);

        $sumCp += $cpCnt;
        $sumKurang += $kurang;
        $sumInProg += $inProg;
        $sumBelStart += $belStart;
        $sumOther += $other;

        $writer->addRow(Row::fromValuesWithStyles([
            $idx + 1,
            (string) ($payload['posisi_name'] ?? ''),
            $sheetNames[$idx] ?? '',
            $cpCnt,
            $kurang,
            $inProg,
            $belStart,
            $other,
        ], $palette['base'], $colStyles));
    }

    $writer->addRow(Row::fromValuesWithStyles([
        '',
        'TOTAL',
        count($payloads) . ' Sheet Posisi',
        $sumCp,
        $sumKurang,
        $sumInProg,
        $sumBelStart,
        $sumOther,
    ], $palette['total_row'], [
        3 => $palette['int'],
        4 => $palette['int'],
        5 => $palette['int'],
        6 => $palette['int'],
        7 => $palette['int'],
    ]));

    if (!empty($payloads)) {
        $sheet->setAutoFilter(new AutoFilter(0, 6, 7, 6 + count($payloads)));
    }
}

/**
 * Write one worksheet dedicated to CPs currently sitting at one DB Baru position.
 */
function writeSinglePosisiSheet(Writer $writer, array $payload, string $sheetName, array $meta, array $palette): void
{
    $sheet = $writer->addNewSheetAndMakeItCurrent();
    $sheet->setName($sheetName);

    $posisiName = (string) ($payload['posisi_name'] ?? '');
    $rows = $payload['rows'] ?? [];

    $writer->addRow(Row::fromValues(
        ['BEBAN CP BELUM DI INPUT ULANG — POSISI DB BARU: ' . $posisiName],
        $palette['title']
    ));

    $writer->addRow(Row::fromValuesWithStyles([
        'Workcenter',
        (string) ($meta['workcenter_label'] ?? '-'),
        '', '', '', '',
        'Periode Filter',
        'Lama: ' . ($meta['lama_period'] ?? '-') . ' | Baru: ' . ($meta['baru_period'] ?? '-'),
        '', '', '', '',
    ], $palette['meta_value'], [0 => $palette['meta_label'], 6 => $palette['meta_label']]));

    $ringkasan = sprintf(
        'Total Beban: %d CP | Total Selisih Kurang: %d Rtg (Sedang Jalan: %d | Belum Start: %d)',
        (int) ($payload['cp_count'] ?? 0),
        (int) ($payload['total_kurang_rtg'] ?? 0),
        (int) ($payload['in_progress_cp'] ?? 0),
        (int) ($payload['belum_start_cp'] ?? 0)
    );
    $writer->addRow(Row::fromValuesWithStyles([
        'Ringkasan',
        $ringkasan,
        '', '', '', '', '', '', '', '', '', '',
    ], $palette['meta_value'], [0 => $palette['meta_label']]));

    $writer->addRow(Row::fromValues(['']));

    $headers = [
        'No',
        'No. CP (prdnmbr)',
        'Workcenter',
        'Prod Code',
        'Prod Name',
        'Jml Rtg Lama',
        'Jml Rtg Baru',
        'Selisih Kurang',
        'Posisi Saat Ini (Baru)',
        'Next Routing (Baru)',
        'Status CP',
        'Keterangan CP',
    ];
    $writer->addRow(Row::fromValues($headers, $palette['header']));
    $sheet->setSheetView((new SheetView())->setFreezeRow(6));

    $colWidths = [7, 21, 24, 18, 32, 14, 14, 15, 28, 28, 23, 22];
    foreach ($colWidths as $idx => $w) {
        $sheet->setColumnWidth($w, $idx + 1);
    }

    if (empty($rows)) {
        $writer->addRow(Row::fromValues(['Tidak ada CP pada posisi ini.'], $palette['empty']));
        return;
    }

    foreach ($rows as $idx => $row) {
        $cpStatusCode = (string) ($row['status'] ?? '');
        $rowStyle = $palette['status_row'][$cpStatusCode] ?? $palette['base'];
        $cpStatusBadge = $palette['status_badge'][$cpStatusCode] ?? $rowStyle;

        $colStyles = [
            0 => $palette['center'],
            5 => $palette['int'],
            6 => $palette['int'],
            7 => $palette['int'],
            10 => $cpStatusBadge,
        ];

        $writer->addRow(Row::fromValuesWithStyles([
            $idx + 1,
            (string) ($row['prdnmbr'] ?? ''),
            (string) ($row['workcenter_display'] ?? ''),
            (string) ($row['prodcode'] ?? ''),
            (string) ($row['prodname'] ?? ''),
            (int) ($row['rtg_count_lama'] ?? 0),
            (int) ($row['rtg_count_baru'] ?? 0),
            (int) ($row['kurang_rtg'] ?? 0),
            (string) ($row['posisi_saat_ini'] ?? '-'),
            (string) ($row['next_routing'] ?? '-'),
            (string) ($row['status_label'] ?? ''),
            (string) ($row['sub_note'] ?? ''),
        ], $rowStyle, $colStyles));
    }

    $sheet->setAutoFilter(new AutoFilter(0, 5, 11, 5 + count($rows)));
}

/**
 * Stream or save a per-position multi-sheet workbook (Sheet 0: Rekap Posisi Terpilih, Sheets 1..N: 1 sheet per position).
 *
 * @param array<int, array<string, mixed>> $payloads
 */
function writePerPosisiComparisonExcel(array $payloads, array $meta, string $target, bool $toBrowser = false): void
{
    $config = configurePerPosisiExcelOptions($payloads);
    $palette = buildComparisonExcelStylePalette();

    $writer = new Writer($config['options']);
    if ($toBrowser) {
        $writer->openToBrowser($target);
    } else {
        $writer->openToFile($target);
    }

    writePerPosisiRecapSheet($writer, $payloads, $config['sheet_names'], $meta, $palette);
    foreach ($payloads as $idx => $payload) {
        writeSinglePosisiSheet($writer, $payload, $config['sheet_names'][$idx], $meta, $palette);
    }

    $writer->close();
}
