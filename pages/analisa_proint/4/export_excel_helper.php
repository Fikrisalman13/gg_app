<?php
/**
 * OpenSpout Excel builder for Audit Pemakaian Obat (DB Lama Acuan vs DB Baru).
 * Pure builder without side effects on import so it can run in HTTP or CLI tests.
 */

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

function buildObatExcelThinBorder(string $color = 'CBD5E1'): Border
{
    return new Border(
        new BorderPart(Border::TOP, $color, Border::WIDTH_THIN, Border::STYLE_SOLID),
        new BorderPart(Border::RIGHT, $color, Border::WIDTH_THIN, Border::STYLE_SOLID),
        new BorderPart(Border::BOTTOM, $color, Border::WIDTH_THIN, Border::STYLE_SOLID),
        new BorderPart(Border::LEFT, $color, Border::WIDTH_THIN, Border::STYLE_SOLID)
    );
}

/**
 * Normalize Excel cell value: numeric values cast to float when non-empty.
 *
 * @param mixed $value
 * @return float|string|null
 */
function normalizeObatExcelFloat($value)
{
    if ($value === null || $value === '') {
        return null;
    }
    return is_numeric($value) ? (float)$value : (string)$value;
}

/**
 * Normalize integer-like cell values cleanly.
 *
 * @param mixed $value
 * @return int|string|null
 */
function normalizeObatExcelInt($value)
{
    if ($value === null || $value === '') {
        return null;
    }
    return is_numeric($value) ? (int)$value : (string)$value;
}

/**
 * Write the Audit Pemakaian Obat workbook to a file path or php://output.
 */
function writeMaterialUsageAuditExcel(string $targetPath, array $auditResult, array $meta = []): void
{
    $options = new Options();
    $colWidths = [
        1  => 6,   // No
        2  => 24,  // Temuan
        3  => 15,  // Update Date
        4  => 15,  // Start Date Rtg
        5  => 21,  // CP Number
        6  => 20,  // Product Code
        7  => 34,  // Product Name
        8  => 26,  // Label Jual
        9  => 22,  // Customer Color
        10 => 18,  // Color Code
        11 => 24,  // Color Name
        12 => 14,  // Routing Code
        13 => 28,  // Routing Name
        14 => 18,  // Material Code
        15 => 34,  // Material Name
        16 => 14,  // PRD Qty
        17 => 14,  // PRD Std Qty
        18 => 14,  // Routing Qty
        19 => 14,  // Material Qty
        20 => 10,  // UOM
        21 => 12,  // PRODCF
        22 => 14,  // BON Weight
        23 => 14,  // BOM Code
        24 => 14,  // VLOT
        25 => 18,  // Update User
        26 => 22,  // Jenis Material (fgusedtype)
        27 => 14,  // Tgl Prd Lama
        28 => 13,  // Status Lama
        29 => 13,  // Status Baru
        30 => 12,  // accmsid
    ];
    $pageSetup = new PageSetup(PageOrientation::LANDSCAPE, PaperSize::A4);
    $options->setPageSetup($pageSetup);

    $writer = new Writer($options);
    $writer->openToFile($targetPath);

    $sheet = $writer->getCurrentSheet();
    $sheet->setName('Audit Obat DB Lama vs Baru');
    foreach ($colWidths as $colIdx => $width) {
        $sheet->setColumnWidth($width, $colIdx);
    }

    $thinBorder = buildObatExcelThinBorder('CBD5E1');
    $headerBorder = buildObatExcelThinBorder('1E293B');

    $titleStyle = (new Style())
        ->setFontBold()
        ->setFontSize(13)
        ->setFontColor(Color::WHITE)
        ->setBackgroundColor('0F172A')
        ->setCellAlignment(CellAlignment::LEFT)
        ->setCellVerticalAlignment(CellVerticalAlignment::CENTER);

    $metaStyle = (new Style())
        ->setFontSize(10)
        ->setFontColor('1E293B')
        ->setBackgroundColor('F1F5F9')
        ->setBorder($thinBorder)
        ->setCellAlignment(CellAlignment::LEFT)
        ->setCellVerticalAlignment(CellVerticalAlignment::CENTER);

    $headerStyle = (new Style())
        ->setFontBold()
        ->setFontSize(10)
        ->setFontColor(Color::WHITE)
        ->setBackgroundColor('1E3A8A')
        ->setBorder($headerBorder)
        ->setCellAlignment(CellAlignment::CENTER)
        ->setCellVerticalAlignment(CellVerticalAlignment::CENTER)
        ->setShouldWrapText(true);

    $baseRowText = (new Style())
        ->setFontSize(9)
        ->setFontColor('0F172A')
        ->setBorder($thinBorder)
        ->setCellAlignment(CellAlignment::LEFT)
        ->setCellVerticalAlignment(CellVerticalAlignment::CENTER)
        ->setShouldWrapText(true);

    $baseRowCenter = (new Style())
        ->setFontSize(9)
        ->setFontColor('0F172A')
        ->setBorder($thinBorder)
        ->setCellAlignment(CellAlignment::CENTER)
        ->setCellVerticalAlignment(CellVerticalAlignment::CENTER);

    $baseRowNum = (new Style())
        ->setFontSize(9)
        ->setFontColor('0F172A')
        ->setBorder($thinBorder)
        ->setFormat('#,##0.####')
        ->setCellAlignment(CellAlignment::RIGHT)
        ->setCellVerticalAlignment(CellVerticalAlignment::CENTER);

    $altBg = 'F8FAFC';
    $altRowText = clone $baseRowText;
    $altRowText->setBackgroundColor($altBg);
    $altRowCenter = clone $baseRowCenter;
    $altRowCenter->setBackgroundColor($altBg);
    $altRowNum = clone $baseRowNum;
    $altRowNum->setBackgroundColor($altBg);

    $issueStyleMap = [];
    foreach (getObatDiffStatusCatalog() as $code => $statusMeta) {
        $issueStyleMap[$code] = (new Style())
            ->setFontBold()
            ->setFontSize(9)
            ->setFontColor($statusMeta['excel_fg'])
            ->setBackgroundColor($statusMeta['excel_bg'])
            ->setBorder($thinBorder)
            ->setCellAlignment(CellAlignment::CENTER)
            ->setCellVerticalAlignment(CellVerticalAlignment::CENTER)
            ->setShouldWrapText(true);
    }

    $counts = $auditResult['counts'] ?? [];
    $periodLabel = (string)($auditResult['period_label'] ?? (OBAT_LAMA_REF_START_DATE . ' s.d. ' . OBAT_LAMA_REF_END_DATE));
    $prdnmbrFilter = trim((string)($meta['prdnmbr'] ?? ''));
    $fgstatusLabel = (string)($meta['fgstatus_label'] ?? 'Semua Status');
    $issueLabel = (string)($meta['issue_label'] ?? 'Semua Temuan Hilang');
    $exportedAt = (string)($meta['exported_at'] ?? date('d/m/Y H:i:s'));

    $totalCols = count($colWidths);
    $padToCols = static function (array $cells) use ($totalCols): array {
        while (count($cells) < $totalCols) {
            $cells[] = '';
        }
        return array_slice($cells, 0, $totalCols);
    };

    $rowNum = 0;

    $writer->addRow(Row::fromValues(
        $padToCols(['AUDIT PEMAKAIAN OBAT (fgusedtype = G) — ACUAN DB LAMA VS DB BARU']),
        $titleStyle
    ));
    $rowNum++;

    $writer->addRow(Row::fromValues(
        $padToCols([
            'Acuan DB Lama rt.startdate (Terkunci): ' . $periodLabel
            . ' | Prdcenter: ' . OBAT_PRDCENTER_ID . ' (511 - DYEING)'
            . ' | No. CP: ' . ($prdnmbrFilter !== '' ? $prdnmbrFilter : 'Semua')
            . ' | Status CP: ' . $fgstatusLabel
            . ' | Temuan: ' . $issueLabel
            . ' | Diekspor: ' . $exportedAt,
        ]),
        $metaStyle
    ));
    $rowNum++;

    $writer->addRow(Row::fromValues(
        $padToCols([
            'Ringkasan: DB Lama = ' . (int)($counts['lama_rows'] ?? 0) . ' item (' . (int)($counts['lama_cps'] ?? 0) . ' CP)'
            . ' | CP Cocok di DB Baru = ' . (int)($counts['matched_cps'] ?? 0) . ' CP'
            . ' | CP Tidak Ada di DB Baru = ' . (int)($counts['unmatched_cps'] ?? 0) . ' CP'
            . ' | Obat Sama (Lolos) = ' . (int)($counts['baru_matched_rows'] ?? 0) . ' item'
            . ' | Rtg Blm Jalan (Dilewati) = ' . (int)($counts['skipped_unstarted_rows'] ?? 0) . ' item'
            . ' | Temuan = ' . (int)($counts['missing_rows'] ?? 0) . ' item (' . (int)($counts['missing_cps'] ?? 0) . ' CP: '
            . 'Kosong ' . (int)($counts['cp_kosong_rows'] ?? 0)
            . ', Hilang ' . (int)($counts['item_hilang_rows'] ?? 0)
            . ', Rtg Dilewat ' . (int)($counts['rtg_dilewat_rows'] ?? 0) . ')',
        ]),
        $metaStyle
    ));
    $rowNum++;

    // Blank separator row (row 4)
    $writer->addRow(Row::fromValues($padToCols([])));
    $rowNum++;

    $headers = [
        'No',
        'Temuan',
        'Update Date',
        'Start Date Rtg',
        'CP Number',
        'Product Code',
        'Product Name',
        'Label Jual',
        'Customer Color',
        'Color Code',
        'Color Name',
        'Routing Code',
        'Routing Name',
        'Material Code',
        'Material Name',
        'PRD Qty',
        'PRD Std Qty',
        'Routing Qty',
        'Material Qty',
        'UOM',
        'PRODCF',
        'BON Weight',
        'BOM Code',
        'VLOT',
        'Update User',
        'Jenis Material (fgusedtype)',
        'Tgl Prd Lama',
        'Status Lama',
        'Status Baru',
        'accmsid',
    ];
    $headerRowIndex = $rowNum + 1;
    $writer->addRow(Row::fromValues($headers, $headerStyle));
    $rowNum++;

    $rows = $auditResult['rows'] ?? [];
    $seq = 0;
    foreach ($rows as $item) {
        $seq++;
        $isAlt = ($seq % 2 === 0);
        $sText = $isAlt ? $altRowText : $baseRowText;
        $sCenter = $isAlt ? $altRowCenter : $baseRowCenter;
        $sNum = $isAlt ? $altRowNum : $baseRowNum;

        $issueCode = (string)($item['issue_code'] ?? OBAT_DIFF_ITEM_HILANG);
        $sIssue = $issueStyleMap[$issueCode] ?? $sCenter;

        $values = [
            $seq,
            (string)($item['issue_label'] ?? ''),
            (string)($item['upddate_disp'] ?? ''),
            (string)($item['rtg_startdate_disp'] ?? ''),
            (string)($item['prdnmbr'] ?? ''),
            (string)($item['prodcode'] ?? ''),
            (string)($item['prodname'] ?? ''),
            (string)($item['labeljual'] ?? ''),
            (string)($item['cuscolor'] ?? ''),
            (string)($item['colorcode'] ?? ''),
            (string)($item['colorname'] ?? ''),
            (string)($item['rtgcode'] ?? ''),
            (string)($item['rtgname'] ?? ''),
            (string)($item['material_code'] ?? ''),
            (string)($item['material_name'] ?? ''),
            normalizeObatExcelFloat($item['prdqty'] ?? null),
            normalizeObatExcelFloat($item['prdstdqty'] ?? null),
            normalizeObatExcelFloat($item['routing_qty'] ?? null),
            normalizeObatExcelFloat($item['matqty'] ?? null),
            (string)($item['uomcode'] ?? ''),
            normalizeObatExcelFloat($item['prodcf'] ?? null),
            normalizeObatExcelFloat($item['bonweight'] ?? null),
            (string)($item['bomcode'] ?? ''),
            normalizeObatExcelFloat($item['vlot'] ?? null),
            (string)($item['upduser'] ?? ''),
            'Obat (' . (string)($item['fgusedtype'] ?? 'G') . ')',
            (string)($item['prddate_disp'] ?? ''),
            (string)($item['fgstatus'] ?? ''),
            (string)($item['baru_fgstatus'] ?? ''),
            normalizeObatExcelInt($item['accmsid'] ?? null),
        ];

        $styles = [
            0  => $sCenter, // No
            1  => $sIssue,  // Temuan
            2  => $sCenter, // Update Date
            3  => $sCenter, // Start Date Rtg
            4  => $sText,   // CP Number
            5  => $sText,   // Product Code
            6  => $sText,   // Product Name
            7  => $sText,   // Label Jual
            8  => $sText,   // Customer Color
            9  => $sText,   // Color Code
            10 => $sText,   // Color Name
            11 => $sCenter, // Routing Code
            12 => $sText,   // Routing Name
            13 => $sText,   // Material Code
            14 => $sText,   // Material Name
            15 => $sNum,    // PRD Qty
            16 => $sNum,    // PRD Std Qty
            17 => $sNum,    // Routing Qty
            18 => $sNum,    // Material Qty
            19 => $sCenter, // UOM
            20 => $sCenter, // PRODCF
            21 => $sNum,    // BON Weight
            22 => $sText,   // BOM Code
            23 => $sNum,    // VLOT
            24 => $sText,   // Update User
            25 => $sCenter, // Jenis Material
            26 => $sCenter, // Tgl Prd Lama
            27 => $sCenter, // Status Lama
            28 => $sCenter, // Status Baru
            29 => $sCenter, // accmsid
        ];

        $writer->addRow(Row::fromValuesWithStyles($values, null, $styles));
        $rowNum++;
    }

    $sheetView = new SheetView();
    $sheetView->setFreezeRow($headerRowIndex + 1);
    $sheet->setSheetView($sheetView);

    $lastDataRow = max($headerRowIndex, $rowNum);
    $sheet->setAutoFilter(new AutoFilter(0, $headerRowIndex, $totalCols - 1, $lastDataRow));

    // Sheet 2: Rekap Total Qty per Material
    $summaryRows = $auditResult['material_summary'] ?? aggregateMissingMaterialSummary($rows);
    $summaryColWidths = [
        1 => 6,   // No
        2 => 20,  // Material Code
        3 => 36,  // Material Name
        4 => 18,  // Total Material Qty
        5 => 10,  // UOM
        6 => 10,  // Jml CP
        7 => 11,  // Jml Item
        8 => 46,  // Routing Terkait
    ];

    $sheet2 = $writer->addNewSheetAndMakeItCurrent();
    $sheet2->setName('Rekap per Material');
    foreach ($summaryColWidths as $colIdx => $width) {
        $sheet2->setColumnWidth($width, $colIdx);
    }

    $sumCols = count($summaryColWidths);
    $padSumCols = static function (array $cells) use ($sumCols): array {
        while (count($cells) < $sumCols) {
            $cells[] = '';
        }
        return array_slice($cells, 0, $sumCols);
    };

    $baseRowNumBold = clone $baseRowNum;
    $baseRowNumBold->setFontBold();
    $altRowNumBold = clone $altRowNum;
    $altRowNumBold->setFontBold();

    $sumRowNum = 0;

    $writer->addRow(Row::fromValues(
        $padSumCols(['REKAP TOTAL QTY OBAT HILANG PER MATERIAL — ACUAN DB LAMA VS DB BARU']),
        $titleStyle
    ));
    $sumRowNum++;

    $writer->addRow(Row::fromValues(
        $padSumCols([
            'Acuan DB Lama rt.startdate (Terkunci): ' . $periodLabel
            . ' | Prdcenter: ' . OBAT_PRDCENTER_ID . ' (511 - DYEING)'
            . ' | No. CP: ' . ($prdnmbrFilter !== '' ? $prdnmbrFilter : 'Semua')
            . ' | Status CP: ' . $fgstatusLabel
            . ' | Temuan: ' . $issueLabel
            . ' | Diekspor: ' . $exportedAt,
        ]),
        $metaStyle
    ));
    $sumRowNum++;

    $writer->addRow(Row::fromValues(
        $padSumCols([
            'Ringkasan Rekap: ' . count($summaryRows) . ' jenis material unik (Material Code + UOM)'
            . ' | Dari total ' . (int)($counts['missing_rows'] ?? count($rows)) . ' item temuan pada '
            . (int)($counts['missing_cps'] ?? 0) . ' CP (Qty sesuai UOM asli database, urut terbesar ke terkecil)',
        ]),
        $metaStyle
    ));
    $sumRowNum++;

    $writer->addRow(Row::fromValues($padSumCols([])));
    $sumRowNum++;

    $summaryHeaders = [
        'No',
        'Material Code',
        'Material Name',
        'Total Material Qty',
        'UOM',
        'Jml CP',
        'Jml Item',
        'Routing Terkait',
    ];
    $sumHeaderRowIndex = $sumRowNum + 1;
    $writer->addRow(Row::fromValues($summaryHeaders, $headerStyle));
    $sumRowNum++;

    $sSeq = 0;
    foreach ($summaryRows as $sItem) {
        $sSeq++;
        $isAlt = ($sSeq % 2 === 0);
        $sText = $isAlt ? $altRowText : $baseRowText;
        $sCenter = $isAlt ? $altRowCenter : $baseRowCenter;
        $sNumBold = $isAlt ? $altRowNumBold : $baseRowNumBold;

        $sValues = [
            $sSeq,
            (string)($sItem['material_code'] ?? ''),
            (string)($sItem['material_name'] ?? ''),
            normalizeObatExcelFloat($sItem['total_qty'] ?? 0),
            (string)($sItem['uomcode'] ?? ''),
            (int)($sItem['cp_count'] ?? 0),
            (int)($sItem['item_count'] ?? 0),
            (string)($sItem['routings_text'] ?? ''),
        ];

        $sStyles = [
            0 => $sCenter,  // No
            1 => $sText,    // Material Code
            2 => $sText,    // Material Name
            3 => $sNumBold, // Total Material Qty
            4 => $sCenter,  // UOM
            5 => $sCenter,  // Jml CP
            6 => $sCenter,  // Jml Item
            7 => $sText,    // Routing Terkait
        ];

        $writer->addRow(Row::fromValuesWithStyles($sValues, null, $sStyles));
        $sumRowNum++;
    }

    $sheetView2 = new SheetView();
    $sheetView2->setFreezeRow($sumHeaderRowIndex + 1);
    $sheet2->setSheetView($sheetView2);

    $lastSumDataRow = max($sumHeaderRowIndex, $sumRowNum);
    $sheet2->setAutoFilter(new AutoFilter(0, $sumHeaderRowIndex, $sumCols - 1, $lastSumDataRow));

    $writer->close();
}
