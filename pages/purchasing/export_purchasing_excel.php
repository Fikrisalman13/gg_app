<?php
/**
 * Export Serah Terima Purchasing (Accounting) ke Excel (.xlsx)
 * Menggunakan PhpOffice\PhpSpreadsheet
 * - Struktur 1 Dokumen = 1 Baris (mendukung Dokumen Standar & Multi-PO / Purchase Return)
 * - Memiliki 2 kolom terpisah: Menunggu Tanda Tangan (✓) dan Sudah Ditandatangani (✓)
 * - Dilengkapi blok Ringkasan Total atas & baris TOTAL bawah dengan formula dinamis Excel
 */

$rootPath = dirname(__DIR__, 2);
require_once $rootPath . '/vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Conditional;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Style;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

date_default_timezone_set('Asia/Jakarta');

/**
 * Parsing dan normalisasi parameter filter & sorting export.
 */
function parsePurchasingExportParams(array $input): array
{
    $dateFrom = trim((string)($input['date_from'] ?? ''));
    $dateTo   = trim((string)($input['date_to'] ?? ''));

    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
        $dateFrom = '';
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
        $dateTo = '';
    }
    if ($dateFrom !== '' && $dateTo !== '' && $dateFrom > $dateTo) {
        $tmp      = $dateFrom;
        $dateFrom = $dateTo;
        $dateTo   = $tmp;
    }

    $sortMode = trim((string)($input['sort_mode'] ?? 'table'));
    if (!in_array($sortMode, ['table', 'tanggal_desc', 'tanggal_asc'], true)) {
        $sortMode = 'table';
    }

    $orderCol = trim((string)($input['order_col'] ?? 'tanggal'));
    $orderDir = strtolower(trim((string)($input['order_dir'] ?? 'desc'))) === 'asc' ? 'ASC' : 'DESC';

    return [
        'date_from'     => $dateFrom,
        'date_to'       => $dateTo,
        'filter_type'   => trim((string)($input['filter_type'] ?? '')),
        'filter_status' => trim((string)($input['filter_status'] ?? '')),
        'search'        => trim((string)($input['search'] ?? '')),
        'sort_mode'     => $sortMode,
        'order_col'     => $orderCol,
        'order_dir'     => $orderDir,
    ];
}

/**
 * Memetakan opsi sorting ke klausa ORDER BY SQL Server yang aman (whitelist).
 */
function resolvePurchasingOrderBySql(array $params): string
{
    if ($params['sort_mode'] === 'tanggal_asc') {
        return 'h.tanggal ASC, h.id ASC';
    }
    if ($params['sort_mode'] === 'tanggal_desc') {
        return 'h.tanggal DESC, h.id DESC';
    }

    $dir = $params['order_dir'];
    switch ($params['order_col']) {
        case 'tanggal':
            return "h.tanggal {$dir}, h.id {$dir}";
        case 'type':
            return "h.type {$dir}, h.type_keterangan {$dir}, h.tanggal DESC, h.id DESC";
        case 'description':
            return "(SELECT TOP 1 d.description FROM dbo.purchasing_detail d WHERE d.header_id = h.id ORDER BY d.row_order ASC) {$dir}, h.tanggal DESC, h.id DESC";
        case 'vendor':
            return "h.vendor {$dir}, h.tanggal DESC, h.id DESC";
        case 'no_po':
            return "h.no_po {$dir}, h.tanggal DESC, h.id DESC";
        case 'no_grn':
            return "h.no_grn {$dir}, h.tanggal DESC, h.id DESC";
        case 'tanda_tangan':
            return "h.status_ttd {$dir}, h.tanggal DESC, h.id DESC";
        case 'tanggal_diterima':
            return "h.signed_at {$dir}, h.tanggal DESC, h.id DESC";
        default:
            return 'h.tanggal DESC, h.id DESC';
    }
}

/**
 * Format tanggal atau datetime dari SQL Server DateTimeInterface maupun string.
 */
function formatPurchasingDateVal($val, string $format = 'd/m/Y'): string
{
    if (empty($val)) {
        return '-';
    }
    if ($val instanceof DateTimeInterface) {
        return $val->format($format);
    }
    $ts = strtotime((string)$val);
    return ($ts !== false && $ts > 0) ? date($format, $ts) : '-';
}

/**
 * Menormalkan satu dokumen serah terima (header + descriptions + po_items) menjadi 1 baris siap ekspor.
 */
function normalizePurchasingExportRow(array $header, array $descList, array $poItems): array
{
    $type    = trim((string)($header['type'] ?? ''));
    $typeKet = trim((string)($header['type_keterangan'] ?? ''));
    $typeDisplay = ($typeKet !== '') ? "{$type} — {$typeKet}" : ($type !== '' ? $type : '-');

    $isMultiPo = !empty($header['is_multi_po']) && !empty($poItems);

    if ($isMultiPo) {
        $descLines   = [];
        $vendorLines = [];
        $poLines     = [];
        $grnLines    = [];
        $subDescSet  = [];

        foreach ($poItems as $idx => $pi) {
            $itemNo  = $pi['no'] ?? ($idx + 1);
            $piDesc  = trim((string)($pi['desc'] ?? ''));
            $piVend  = strtoupper(trim((string)($pi['vendor'] ?? '')));
            $piPo    = trim((string)($pi['no_po'] ?? ''));
            $piGrn   = trim((string)($pi['no_grn'] ?? '-')) ?: '-';

            $descLines[]   = "{$itemNo}. " . ($piDesc !== '' ? $piDesc : '-');
            $vendorLines[] = $piVend !== '' ? $piVend : '-';
            $poLines[]     = $piPo !== '' ? $piPo : '-';
            $grnLines[]    = $piGrn;

            if ($piDesc !== '') {
                $subDescSet[strtolower($piDesc)] = true;
            }
        }

        // Sertakan uraian berkas lampiran tambahan dari purchasing_detail jika ada
        $extraLines = [];
        foreach ($descList as $dVal) {
            $cleanDesc = trim((string)$dVal);
            if ($cleanDesc !== '' && !isset($subDescSet[strtolower($cleanDesc)])) {
                $extraLines[] = '• Lampiran: ' . $cleanDesc;
            }
        }
        $allDescLines = array_merge($descLines, $extraLines);
        $descriptionDisplay = !empty($allDescLines) ? implode("\n", $allDescLines) : '-';

        // Ringkas vendor jika semua item berasal dari vendor yang sama
        $nonEmptyVendors = array_values(array_filter($vendorLines, static fn($v) => $v !== '-'));
        $uniqueVendors   = array_values(array_unique($nonEmptyVendors));
        if (count($uniqueVendors) === 1) {
            $vendorDisplay = $uniqueVendors[0];
        } elseif (!empty($uniqueVendors)) {
            $vendorDisplay = implode("\n", $vendorLines);
        } else {
            $headerVendor  = strtoupper(trim((string)($header['vendor'] ?? '')));
            $vendorDisplay = $headerVendor !== '' ? $headerVendor : '-';
        }

        $noPoDisplay = !empty($poLines) ? implode("\n", $poLines) : (trim((string)($header['no_po'] ?? '')) ?: '-');

        $hasNonDashGrn = false;
        foreach ($grnLines as $gVal) {
            if ($gVal !== '-') {
                $hasNonDashGrn = true;
                break;
            }
        }
        $noGrnDisplay = $hasNonDashGrn ? implode("\n", $grnLines) : '-';
    } else {
        $descLines = [];
        $num = 1;
        foreach ($descList as $dVal) {
            $cleanDesc = trim((string)$dVal);
            if ($cleanDesc !== '') {
                $descLines[] = "{$num}. {$cleanDesc}";
                $num++;
            }
        }
        $descriptionDisplay = !empty($descLines) ? implode("\n", $descLines) : '-';

        $vendorRaw     = strtoupper(trim((string)($header['vendor'] ?? '')));
        $vendorDisplay = $vendorRaw !== '' ? $vendorRaw : '-';

        $noPoRaw     = trim((string)($header['no_po'] ?? ''));
        $noPoDisplay = $noPoRaw !== '' ? $noPoRaw : '-';

        $noGrnRaw     = trim((string)($header['no_grn'] ?? '-'));
        $noGrnDisplay = $noGrnRaw !== '' ? $noGrnRaw : '-';
    }

    $pengirimRaw     = trim((string)($header['pengirim'] ?? ''));
    $pengirimDisplay = $pengirimRaw !== '' ? $pengirimRaw : '-';

    $statusTtd = trim((string)($header['status_ttd'] ?? ($header['status_ttd_raw'] ?? 'Menunggu TTD')));
    $isSigned  = ($statusTtd === 'Sudah Ditandatangani');
    $isWaiting = ($statusTtd === 'Menunggu TTD' || $statusTtd === '');

    $signedByRaw = trim((string)($header['signed_by'] ?? ''));
    $penerimaRaw = trim((string)($header['penerima'] ?? ''));
    $penerimaDisplay = $signedByRaw !== '' ? $signedByRaw : ($penerimaRaw !== '' ? $penerimaRaw : '-');

    return [
        'tanggal_display'          => formatPurchasingDateVal($header['tanggal'] ?? null, 'd/m/Y'),
        'type_display'             => $typeDisplay,
        'description_display'      => $descriptionDisplay,
        'vendor_display'           => $vendorDisplay,
        'no_po_display'            => $noPoDisplay,
        'no_grn_display'           => $noGrnDisplay,
        'pengirim_display'         => $pengirimDisplay,
        'status_ttd_raw'           => $statusTtd,
        'mark_menunggu'            => $isWaiting ? '✓' : '',
        'mark_sudah'               => $isSigned ? '✓' : '',
        'tanggal_diterima_display' => formatPurchasingDateVal($header['signed_at'] ?? null, 'd/m/Y H:i'),
        'penerima_display'         => $penerimaDisplay,
    ];
}

/**
 * Mengambil seluruh data terfilter dari SQL Server dengan batch-fetching detail & multi-PO (chunk 500).
 */
function fetchPurchasingExportRowsFromDb($conn, array $params): array
{
    $whereClauses = ['h.is_deleted = 0'];
    $queryParams  = [];

    if ($params['date_from'] !== '' && $params['date_to'] !== '') {
        $whereClauses[] = 'h.tanggal BETWEEN ? AND ?';
        $queryParams[]  = $params['date_from'];
        $queryParams[]  = $params['date_to'];
    } elseif ($params['date_from'] !== '') {
        $whereClauses[] = 'h.tanggal >= ?';
        $queryParams[]  = $params['date_from'];
    } elseif ($params['date_to'] !== '') {
        $whereClauses[] = 'h.tanggal <= ?';
        $queryParams[]  = $params['date_to'];
    }

    if ($params['filter_type'] !== '') {
        $whereClauses[] = 'h.type = ?';
        $queryParams[]  = $params['filter_type'];
    }

    if ($params['filter_status'] !== '') {
        $whereClauses[] = 'h.status_ttd = ?';
        $queryParams[]  = $params['filter_status'];
    }

    if ($params['search'] !== '') {
        $whereClauses[] = '(h.no_po LIKE ? OR h.vendor LIKE ? OR h.pengirim LIKE ? OR h.penerima LIKE ? OR h.type LIKE ? OR h.type_keterangan LIKE ?)';
        $sParam         = '%' . $params['search'] . '%';
        array_push($queryParams, $sParam, $sParam, $sParam, $sParam, $sParam, $sParam);
    }

    $whereSql   = implode(' AND ', $whereClauses);
    $orderBySql = resolvePurchasingOrderBySql($params);

    $sqlHeaders = "SELECT h.id, h.tanggal, h.type, h.type_keterangan, h.is_multi_po,
                          h.no_po, h.vendor, h.no_grn, h.pengirim, h.penerima,
                          h.status_ttd, h.signed_by, h.signed_at
                   FROM dbo.purchasing_header h
                   WHERE {$whereSql}
                   ORDER BY {$orderBySql}";

    $stmtHeaders = sqlsrv_query($conn, $sqlHeaders, $queryParams);
    if ($stmtHeaders === false) {
        throw new RuntimeException('Gagal mengeksekusi query data serah terima purchasing.');
    }

    $headers          = [];
    $allHeaderIds     = [];
    $multiPoHeaderIds = [];

    while ($row = sqlsrv_fetch_array($stmtHeaders, SQLSRV_FETCH_ASSOC)) {
        $hId = (int)$row['id'];
        $headers[]      = $row;
        $allHeaderIds[] = $hId;
        if ((int)$row['is_multi_po'] === 1) {
            $multiPoHeaderIds[] = $hId;
        }
    }
    sqlsrv_free_stmt($stmtHeaders);

    if (empty($headers)) {
        return [];
    }

    // Batch-fetch purchasing_detail (chunk 500 ID untuk menghindari batas parameter SQL Server 2100)
    $descMap = [];
    foreach (array_chunk($allHeaderIds, 500) as $idChunk) {
        $placeholders = implode(',', array_fill(0, count($idChunk), '?'));
        $sqlDesc      = "SELECT header_id, description
                         FROM dbo.purchasing_detail
                         WHERE header_id IN ({$placeholders})
                         ORDER BY header_id ASC, row_order ASC";
        $stmtDesc = sqlsrv_query($conn, $sqlDesc, $idChunk);
        if ($stmtDesc) {
            while ($dRow = sqlsrv_fetch_array($stmtDesc, SQLSRV_FETCH_ASSOC)) {
                $descMap[(int)$dRow['header_id']][] = $dRow['description'];
            }
            sqlsrv_free_stmt($stmtDesc);
        }
    }

    // Batch-fetch purchasing_po_items untuk dokumen Multi-PO / Purchase Return
    $poItemsMap = [];
    if (!empty($multiPoHeaderIds)) {
        foreach (array_chunk($multiPoHeaderIds, 500) as $idChunk) {
            $placeholders = implode(',', array_fill(0, count($idChunk), '?'));
            $sqlPo        = "SELECT header_id, item_no, no_po, description, vendor, no_grn
                             FROM dbo.purchasing_po_items
                             WHERE header_id IN ({$placeholders})
                             ORDER BY header_id ASC, item_no ASC";
            $stmtPo = sqlsrv_query($conn, $sqlPo, $idChunk);
            if ($stmtPo) {
                while ($pRow = sqlsrv_fetch_array($stmtPo, SQLSRV_FETCH_ASSOC)) {
                    $poItemsMap[(int)$pRow['header_id']][] = [
                        'no'     => $pRow['item_no'],
                        'desc'   => $pRow['description'],
                        'vendor' => $pRow['vendor'],
                        'no_po'  => $pRow['no_po'],
                        'no_grn' => $pRow['no_grn'],
                    ];
                }
                sqlsrv_free_stmt($stmtPo);
            }
        }
    }

    $exportRows = [];
    foreach ($headers as $hRow) {
        $hId          = (int)$hRow['id'];
        $exportRows[] = normalizePurchasingExportRow(
            $hRow,
            $descMap[$hId] ?? [],
            $poItemsMap[$hId] ?? []
        );
    }

    return $exportRows;
}

/**
 * Fallback query dari $_SESSION['purchasing_data'] jika tabel SQL Server belum tersedia.
 */
function fetchPurchasingExportRowsFromSession(array $sessionData, array $params): array
{
    $filtered = array_filter($sessionData, static function ($item) use ($params) {
        $tgl = trim((string)($item['tanggal'] ?? ''));
        if ($params['date_from'] !== '' && $tgl < $params['date_from']) {
            return false;
        }
        if ($params['date_to'] !== '' && $tgl > $params['date_to']) {
            return false;
        }
        if ($params['filter_type'] !== '' && ($item['type'] ?? '') !== $params['filter_type']) {
            return false;
        }
        if ($params['filter_status'] !== '' && ($item['status_ttd_raw'] ?? '') !== $params['filter_status']) {
            return false;
        }
        if ($params['search'] !== '') {
            $fields = [
                $item['vendor'] ?? '',
                $item['no_po'] ?? '',
                $item['type'] ?? '',
                $item['type_keterangan'] ?? '',
                $item['pengirim'] ?? '',
                $item['penerima'] ?? '',
            ];
            if (!empty($item['descriptions']) && is_array($item['descriptions'])) {
                $fields = array_merge($fields, $item['descriptions']);
            }
            if (!empty($item['po_items']) && is_array($item['po_items'])) {
                foreach ($item['po_items'] as $pi) {
                    $fields[] = $pi['desc'] ?? '';
                    $fields[] = $pi['vendor'] ?? '';
                    $fields[] = $pi['no_po'] ?? '';
                }
            }
            $matched = false;
            foreach ($fields as $f) {
                if (stripos((string)$f, $params['search']) !== false) {
                    $matched = true;
                    break;
                }
            }
            if (!$matched) {
                return false;
            }
        }
        return true;
    });

    $filtered = array_values($filtered);
    usort($filtered, static function ($a, $b) use ($params) {
        if ($params['sort_mode'] === 'tanggal_asc') {
            $dir  = 'ASC';
            $key  = 'tanggal';
        } elseif ($params['sort_mode'] === 'tanggal_desc') {
            $dir  = 'DESC';
            $key  = 'tanggal';
        } else {
            $dir = $params['order_dir'];
            $col = $params['order_col'];
            if ($col === 'tanggal_diterima') {
                $key = 'signed_at';
            } elseif ($col === 'tanda_tangan') {
                $key = 'status_ttd_raw';
            } else {
                $key = $col !== '' ? $col : 'tanggal';
            }
        }

        $valA = $a[$key] ?? ($a['tanggal'] ?? '');
        $valB = $b[$key] ?? ($b['tanggal'] ?? '');
        if ($valA == $valB) {
            $idA = (int)($a['id'] ?? 0);
            $idB = (int)($b['id'] ?? 0);
            return $dir === 'ASC' ? ($idA <=> $idB) : ($idB <=> $idA);
        }
        return $dir === 'ASC' ? ($valA <=> $valB) : ($valB <=> $valA);
    });

    $exportRows = [];
    foreach ($filtered as $row) {
        $exportRows[] = normalizePurchasingExportRow(
            $row,
            $row['descriptions'] ?? [],
            $row['po_items'] ?? []
        );
    }
    return $exportRows;
}

/**
 * Mengestimasi jumlah baris teks yang membungkus agar tinggi baris di Excel tidak terpotong.
 */
function estimateWrappedLineCount(string $text, int $colCharWidth): int
{
    if ($text === '' || $text === '-') {
        return 1;
    }
    $lines    = explode("\n", str_replace("\r\n", "\n", $text));
    $total    = 0;
    $maxChars = max(10, $colCharWidth - 3);

    foreach ($lines as $line) {
        $len = function_exists('mb_strlen') ? mb_strlen($line, 'UTF-8') : strlen($line);
        $total += max(1, (int)ceil($len / $maxChars));
    }
    return max(1, $total);
}

/**
 * Membangun objek Spreadsheet (.xlsx) dari baris terformat dan metadata laporan.
 */
function buildPurchasingSpreadsheet(array $rows, array $meta): Spreadsheet
{
    $spreadsheet = new Spreadsheet();
    $sheet       = $spreadsheet->getActiveSheet();
    $sheet->setShowGridLines(true);
    $sheet->setTitle('Serah Terima Purchasing');

    // Konfigurasi kolom A..L (12 kolom)
    $columns = [
        'A' => ['title' => 'No',                      'width' => 6,  'align' => Alignment::HORIZONTAL_CENTER, 'wrap' => false],
        'B' => ['title' => 'Tanggal',                 'width' => 13, 'align' => Alignment::HORIZONTAL_CENTER, 'wrap' => false],
        'C' => ['title' => 'Type & Keterangan',       'width' => 24, 'align' => Alignment::HORIZONTAL_CENTER, 'wrap' => true],
        'D' => ['title' => 'Description',             'width' => 48, 'align' => Alignment::HORIZONTAL_LEFT,   'wrap' => true],
        'E' => ['title' => 'Nama Vendor',             'width' => 26, 'align' => Alignment::HORIZONTAL_LEFT,   'wrap' => true],
        'F' => ['title' => 'No PO / Ref',             'width' => 22, 'align' => Alignment::HORIZONTAL_CENTER, 'wrap' => true],
        'G' => ['title' => 'No GRN / CN-DN',          'width' => 20, 'align' => Alignment::HORIZONTAL_CENTER, 'wrap' => true],
        'H' => ['title' => 'Pengirim',                'width' => 28, 'align' => Alignment::HORIZONTAL_LEFT,   'wrap' => true],
        'I' => ['title' => 'Menunggu Tanda Tangan',   'width' => 16, 'align' => Alignment::HORIZONTAL_CENTER, 'wrap' => false],
        'J' => ['title' => 'Sudah Ditandatangani',    'width' => 16, 'align' => Alignment::HORIZONTAL_CENTER, 'wrap' => false],
        'K' => ['title' => 'Tanggal Diterima',        'width' => 18, 'align' => Alignment::HORIZONTAL_CENTER, 'wrap' => false],
        'L' => ['title' => 'Penerima / Penandatangan','width' => 28, 'align' => Alignment::HORIZONTAL_LEFT,   'wrap' => true],
    ];

    $lastColLetter = 'L';
    $rowCount      = count($rows);
    $headerRowNum  = 7;
    $firstDataRow  = 8;
    $lastDataRow   = $rowCount > 0 ? ($firstDataRow + $rowCount - 1) : $firstDataRow;

    // -------------------------------------------------------------------------
    // 1. JUDUL & METADATA LAPORAN (Baris 1-3)
    // -------------------------------------------------------------------------
    $sheet->setCellValue('A1', 'LAPORAN SERAH TERIMA DOKUMEN PURCHASING (ACCOUNTING)');
    $sheet->mergeCells("A1:{$lastColLetter}1");
    $sheet->getStyle('A1')->applyFromArray([
        'font'      => ['bold' => true, 'size' => 14, 'color' => ['argb' => 'FF1E3A8A']],
        'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
    ]);
    $sheet->getRowDimension(1)->setRowHeight(24);

    $printedBy  = $meta['printed_by'] ?? 'User';
    $printedAt  = $meta['printed_at'] ?? date('d/m/Y H:i:s');
    $sheet->setCellValue('A2', "Tanggal Cetak: {$printedAt} WIB | Dicetak Oleh: {$printedBy}");
    $sheet->mergeCells("A2:{$lastColLetter}2");
    $sheet->getStyle('A2')->applyFromArray([
        'font' => ['italic' => true, 'size' => 9, 'color' => ['argb' => 'FF64748B']],
    ]);
    $sheet->getRowDimension(2)->setRowHeight(16);

    $filterInfo = sprintf(
        'Periode: %s | Type: %s | Status TTD: %s | Pencarian: %s | Urutan: %s | Total Data: %s',
        $meta['periode_label'] ?? 'Semua Tanggal',
        $meta['type_label'] ?? 'Semua Type',
        $meta['status_label'] ?? 'Semua Status',
        $meta['search_label'] ?? '-',
        $meta['sort_label'] ?? 'Terbaru ke Terlama',
        number_format($rowCount, 0, ',', '.')
    );
    $sheet->setCellValue('A3', $filterInfo);
    $sheet->mergeCells("A3:{$lastColLetter}3");
    $sheet->getStyle('A3')->applyFromArray([
        'font' => ['size' => 9, 'color' => ['argb' => 'FF334155']],
    ]);
    $sheet->getRowDimension(3)->setRowHeight(16);

    // -------------------------------------------------------------------------
    // 2. BLOK RINGKASAN SUMMARY CARDS (Baris 4-5)
    // -------------------------------------------------------------------------
    $summaryBoxes = [
        'A' => [
            'label'   => 'Total Dokumen',
            'formula' => $rowCount > 0 ? "=COUNTA(B{$firstDataRow}:B{$lastDataRow})" : 0,
            'hdrBg'   => 'FFE2E8F0',
            'hdrTxt'  => 'FF1E293B',
            'valTxt'  => 'FF0F172A',
        ],
        'B' => [
            'label'   => 'Menunggu Tanda Tangan',
            'formula' => $rowCount > 0 ? "=COUNTIF(I{$firstDataRow}:I{$lastDataRow},\"✓\")" : 0,
            'hdrBg'   => 'FFFEF3C7',
            'hdrTxt'  => 'FF92400E',
            'valTxt'  => 'FFB45309',
        ],
        'C' => [
            'label'   => 'Sudah Ditandatangani',
            'formula' => $rowCount > 0 ? "=COUNTIF(J{$firstDataRow}:J{$lastDataRow},\"✓\")" : 0,
            'hdrBg'   => 'FFDCFCE7',
            'hdrTxt'  => 'FF166534',
            'valTxt'  => 'FF15803D',
        ],
    ];

    foreach ($summaryBoxes as $sCol => $sDef) {
        $sheet->setCellValue($sCol . '4', $sDef['label']);
        $sheet->getStyle($sCol . '4')->applyFromArray([
            'font'      => ['bold' => true, 'size' => 10, 'color' => ['argb' => $sDef['hdrTxt']]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
            'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => $sDef['hdrBg']]],
        ]);

        $sheet->setCellValue($sCol . '5', $sDef['formula']);
        $sheet->getStyle($sCol . '5')->applyFromArray([
            'font'         => ['bold' => true, 'size' => 12, 'color' => ['argb' => $sDef['valTxt']]],
            'alignment'    => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
            'fill'         => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FFFFFFFF']],
            'numberFormat' => ['formatCode' => '#,##0'],
        ]);
    }
    $sheet->getStyle('A4:C5')->getBorders()->getAllBorders()
        ->setBorderStyle(Border::BORDER_THIN)
        ->getColor()->setARGB('FF94A3B8');
    $sheet->getRowDimension(4)->setRowHeight(26);
    $sheet->getRowDimension(5)->setRowHeight(24);
    $sheet->getRowDimension(6)->setRowHeight(12);

    // -------------------------------------------------------------------------
    // 3. HEADER TABEL UTAMA (Baris 7)
    // -------------------------------------------------------------------------
    foreach ($columns as $colLetter => $colDef) {
        $sheet->setCellValue($colLetter . $headerRowNum, $colDef['title']);
        $sheet->getColumnDimension($colLetter)->setWidth($colDef['width']);
    }
    $sheet->getStyle("A{$headerRowNum}:{$lastColLetter}{$headerRowNum}")->applyFromArray([
        'font'      => ['bold' => true, 'size' => 10, 'color' => ['argb' => 'FFFFFFFF']],
        'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
        'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF1E3A8A']],
        'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF1E3A8A']]],
    ]);
    $sheet->getRowDimension($headerRowNum)->setRowHeight(30);
    $sheet->freezePane('A8');

    // -------------------------------------------------------------------------
    // 4. ISI BARIS DATA (Mulai Baris 8)
    // -------------------------------------------------------------------------
    if ($rowCount === 0) {
        $sheet->setCellValue('A8', 'Tidak ada data serah terima purchasing yang sesuai dengan kriteria filter.');
        $sheet->mergeCells("A8:{$lastColLetter}8");
        $sheet->getStyle("A8:{$lastColLetter}8")->applyFromArray([
            'font'      => ['italic' => true, 'size' => 10, 'color' => ['argb' => 'FF64748B']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
            'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FFCBD5E1']]],
        ]);
        $sheet->getRowDimension(8)->setRowHeight(28);
    } else {
        $currentRowNum = $firstDataRow;
        $no            = 1;

        // Terapkan range-level styling TERLEBIH DAHULU sebelum mengisi cell (jauh lebih cepat untuk ribuan baris)
        $sheet->getStyle("A{$firstDataRow}:{$lastColLetter}{$lastDataRow}")->applyFromArray([
            'font'      => ['size' => 9.5, 'color' => ['argb' => 'FF0F172A']],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
            'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FFCBD5E1']]],
        ]);

        foreach ($columns as $colLetter => $colDef) {
            $colRangeStyle = $sheet->getStyle("{$colLetter}{$firstDataRow}:{$colLetter}{$lastDataRow}");
            $colRangeStyle->getAlignment()->setHorizontal($colDef['align']);
            if ($colDef['wrap']) {
                $colRangeStyle->getAlignment()->setWrapText(true);
            }
        }

        // Pre-build shared Style objects untuk badge ✓ (O(1) per sel via duplicateStyle)
        $styleBadgeWait = new Style();
        $styleBadgeWait->applyFromArray([
            'font'      => ['bold' => true, 'size' => 11, 'color' => ['argb' => 'FFB45309']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
            'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FFFEF3C7']],
            'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FFCBD5E1']]],
        ]);

        $styleBadgeSigned = new Style();
        $styleBadgeSigned->applyFromArray([
            'font'      => ['bold' => true, 'size' => 11, 'color' => ['argb' => 'FF15803D']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
            'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FFDCFCE7']],
            'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FFCBD5E1']]],
        ]);

        foreach ($rows as $row) {
            $sheet->setCellValue('A' . $currentRowNum, $no);
            $sheet->setCellValueExplicit('B' . $currentRowNum, $row['tanggal_display'], DataType::TYPE_STRING);
            $sheet->setCellValueExplicit('C' . $currentRowNum, $row['type_display'], DataType::TYPE_STRING);
            $sheet->setCellValueExplicit('D' . $currentRowNum, $row['description_display'], DataType::TYPE_STRING);
            $sheet->setCellValueExplicit('E' . $currentRowNum, $row['vendor_display'], DataType::TYPE_STRING);
            $sheet->setCellValueExplicit('F' . $currentRowNum, $row['no_po_display'], DataType::TYPE_STRING);
            $sheet->setCellValueExplicit('G' . $currentRowNum, $row['no_grn_display'], DataType::TYPE_STRING);
            $sheet->setCellValueExplicit('H' . $currentRowNum, $row['pengirim_display'], DataType::TYPE_STRING);
            $sheet->setCellValueExplicit('I' . $currentRowNum, $row['mark_menunggu'], DataType::TYPE_STRING);
            $sheet->setCellValueExplicit('J' . $currentRowNum, $row['mark_sudah'], DataType::TYPE_STRING);
            $sheet->setCellValueExplicit('K' . $currentRowNum, $row['tanggal_diterima_display'], DataType::TYPE_STRING);
            $sheet->setCellValueExplicit('L' . $currentRowNum, $row['penerima_display'], DataType::TYPE_STRING);

            if ($row['mark_menunggu'] === '✓') {
                $sheet->duplicateStyle($styleBadgeWait, 'I' . $currentRowNum);
            }
            if ($row['mark_sudah'] === '✓') {
                $sheet->duplicateStyle($styleBadgeSigned, 'J' . $currentRowNum);
            }

            // Estimasi tinggi baris agar cell wrapText tidak terpotong
            $maxLines = max(
                estimateWrappedLineCount($row['type_display'], $columns['C']['width']),
                estimateWrappedLineCount($row['description_display'], $columns['D']['width']),
                estimateWrappedLineCount($row['vendor_display'], $columns['E']['width']),
                estimateWrappedLineCount($row['no_po_display'], $columns['F']['width']),
                estimateWrappedLineCount($row['no_grn_display'], $columns['G']['width']),
                estimateWrappedLineCount($row['pengirim_display'], $columns['H']['width']),
                estimateWrappedLineCount($row['penerima_display'], $columns['L']['width'])
            );
            $sheet->getRowDimension($currentRowNum)->setRowHeight(max(22, min(220, $maxLines * 14 + 8)));

            $no++;
            $currentRowNum++;
        }

        // Zebra striping menggunakan Conditional Formatting (instan untuk ribuan baris)
        $zebraCond = new Conditional();
        $zebraCond->setConditionType(Conditional::CONDITION_EXPRESSION);
        $zebraCond->addCondition('MOD(ROW(),2)=0');
        $zebraCond->getStyle()->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FFF8FAFC');

        foreach (["A{$firstDataRow}:H{$lastDataRow}", "K{$firstDataRow}:L{$lastDataRow}"] as $condRange) {
            $condStyles   = $sheet->getStyle($condRange)->getConditionalStyles();
            $condStyles[] = $zebraCond;
            $sheet->getStyle($condRange)->setConditionalStyles($condStyles);
        }

        // AutoFilter tepat pada header + baris data (tidak menyertakan baris TOTAL)
        $sheet->setAutoFilter("A{$headerRowNum}:{$lastColLetter}{$lastDataRow}");

        // ---------------------------------------------------------------------
        // 5. BARIS TOTAL BAWAH (Row N+1)
        // ---------------------------------------------------------------------
        $totalRowNum = $lastDataRow + 1;
        $sheet->setCellValue("A{$totalRowNum}", 'TOTAL KESELURUHAN');
        $sheet->mergeCells("A{$totalRowNum}:H{$totalRowNum}");

        $sheet->setCellValue("I{$totalRowNum}", "=COUNTIF(I{$firstDataRow}:I{$lastDataRow},\"✓\")");
        $sheet->setCellValue("J{$totalRowNum}", "=COUNTIF(J{$firstDataRow}:J{$lastDataRow},\"✓\")");

        $sheet->setCellValue("K{$totalRowNum}", "=\"Total: \" & COUNTA(B{$firstDataRow}:B{$lastDataRow}) & \" Dokumen\"");
        $sheet->mergeCells("K{$totalRowNum}:{$lastColLetter}{$totalRowNum}");

        $sheet->getStyle("A{$totalRowNum}:{$lastColLetter}{$totalRowNum}")->applyFromArray([
            'font'      => ['bold' => true, 'size' => 10, 'color' => ['argb' => 'FF0F172A']],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
            'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FFE2E8F0']],
            'borders'   => [
                'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF94A3B8']],
                'top'        => ['borderStyle' => Border::BORDER_MEDIUM, 'color' => ['argb' => 'FF475569']],
            ],
        ]);
        $sheet->getStyle("A{$totalRowNum}:H{$totalRowNum}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        $sheet->getStyle("I{$totalRowNum}")->applyFromArray([
            'font'         => ['bold' => true, 'size' => 11, 'color' => ['argb' => 'FFB45309']],
            'fill'         => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FFFEF3C7']],
            'alignment'    => ['horizontal' => Alignment::HORIZONTAL_CENTER],
            'numberFormat' => ['formatCode' => '#,##0'],
        ]);
        $sheet->getStyle("J{$totalRowNum}")->applyFromArray([
            'font'         => ['bold' => true, 'size' => 11, 'color' => ['argb' => 'FF15803D']],
            'fill'         => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FFDCFCE7']],
            'alignment'    => ['horizontal' => Alignment::HORIZONTAL_CENTER],
            'numberFormat' => ['formatCode' => '#,##0'],
        ]);
        $sheet->getStyle("K{$totalRowNum}:{$lastColLetter}{$totalRowNum}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getRowDimension($totalRowNum)->setRowHeight(26);
    }

    // Pengaturan halaman cetak Landscape A4
    $sheet->getPageSetup()->setOrientation(PageSetup::ORIENTATION_LANDSCAPE);
    $sheet->getPageSetup()->setPaperSize(PageSetup::PAPERSIZE_A4);
    $sheet->getPageSetup()->setFitToWidth(1);
    $sheet->getPageSetup()->setFitToHeight(0);

    return $spreadsheet;
}

// =========================================================================
// HTTP ENDPOINT EXECUTION
// =========================================================================
if (!defined('PURCHASING_EXPORT_LIB_ONLY')) {
    @set_time_limit(300);
    @ini_set('memory_limit', '512M');

    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }

    require_once $rootPath . '/koneksi.php';
    require_once $rootPath . '/includes/permissions.php';

    $currentUserName = trim($_SESSION['UserName'] ?? '');
    if ($currentUserName === '') {
        http_response_code(403);
        header('Content-Type: text/plain; charset=utf-8');
        exit('Akses ditolak: Silakan login terlebih dahulu.');
    }

    $menuId = 1330;
    if (!empty($_SESSION['GroupId']) && !empty($conn) && function_exists('getPermissions')) {
        $perm = getPermissions($conn, $_SESSION['GroupId'], $menuId);
        if (!empty($perm) && (int)($perm['CanView'] ?? 0) !== 1) {
            http_response_code(403);
            header('Content-Type: text/plain; charset=utf-8');
            exit('Akses ditolak: Anda tidak memiliki hak untuk melihat atau mengekspor data Serah Terima Purchasing.');
        }
    }

    $currentNamaLengkap = trim($_SESSION['NamaLengkap'] ?? '');
    $currentDeptName    = '';
    if (!empty($conn)) {
        $qUser = sqlsrv_query($conn, "SELECT e.nama_lengkap, d.dept
            FROM dbo.SMUserMs u
            LEFT JOIN dbo.m_emp e ON u.EmpId = e.id_emp
            LEFT JOIN dbo.m_subbag sb ON e.id_subbag = sb.id_subbag
            LEFT JOIN dbo.m_bag b ON sb.id_bag = b.id_bag
            LEFT JOIN dbo.m_dept d ON b.id_dept = d.id_dept
            WHERE u.UserName = ?", [$currentUserName]);
        if ($qUser && ($uRow = sqlsrv_fetch_array($qUser, SQLSRV_FETCH_ASSOC))) {
            if (!empty($uRow['nama_lengkap'])) {
                $currentNamaLengkap = trim($uRow['nama_lengkap']);
            }
            if (!empty($uRow['dept'])) {
                $currentDeptName = trim($uRow['dept']);
            }
        }
        if ($qUser) {
            sqlsrv_free_stmt($qUser);
        }
    }
    if ($currentNamaLengkap === '') {
        $currentNamaLengkap = $currentUserName;
    }

    $rawInput = !empty($_POST) ? $_POST : $_GET;
    $params   = parsePurchasingExportParams($rawInput);

    $tableReady = false;
    if (!empty($conn)) {
        $qCheck = sqlsrv_query($conn, "SELECT 1 FROM sys.tables WHERE name = 'purchasing_header'");
        if ($qCheck && sqlsrv_has_rows($qCheck)) {
            $tableReady = true;
        }
        if ($qCheck) {
            sqlsrv_free_stmt($qCheck);
        }
    }

    try {
        if ($tableReady) {
            $exportRows = fetchPurchasingExportRowsFromDb($conn, $params);
        } else {
            $exportRows = fetchPurchasingExportRowsFromSession($_SESSION['purchasing_data'] ?? [], $params);
        }
    } catch (Throwable $e) {
        http_response_code(500);
        header('Content-Type: text/plain; charset=utf-8');
        error_log('Export purchasing excel error: ' . $e->getMessage());
        exit('Gagal menyiapkan file Excel: ' . $e->getMessage());
    }

    $periodeLabel = 'Semua Tanggal';
    if ($params['date_from'] !== '' && $params['date_to'] !== '') {
        $periodeLabel = ($params['date_from'] === $params['date_to'])
            ? date('d/m/Y', strtotime($params['date_from']))
            : date('d/m/Y', strtotime($params['date_from'])) . ' s/d ' . date('d/m/Y', strtotime($params['date_to']));
    } elseif ($params['date_from'] !== '') {
        $periodeLabel = 'Mulai ' . date('d/m/Y', strtotime($params['date_from']));
    } elseif ($params['date_to'] !== '') {
        $periodeLabel = 'Sampai ' . date('d/m/Y', strtotime($params['date_to']));
    }

    $sortLabels = [
        'tanggal_desc' => 'Tanggal Terbaru → Terlama',
        'tanggal_asc'  => 'Tanggal Terlama → Terbaru',
        'table'        => 'Sesuai Tabel (' . ($params['order_col'] ?: 'tanggal') . ' ' . $params['order_dir'] . ')',
    ];

    $meta = [
        'printed_at'    => date('d/m/Y H:i:s'),
        'printed_by'    => $currentNamaLengkap . ($currentDeptName !== '' ? " ({$currentDeptName})" : ''),
        'periode_label' => $periodeLabel,
        'type_label'    => $params['filter_type'] !== '' ? $params['filter_type'] : 'Semua Type',
        'status_label'  => $params['filter_status'] !== '' ? $params['filter_status'] : 'Semua Status',
        'search_label'  => $params['search'] !== '' ? $params['search'] : '-',
        'sort_label'    => $sortLabels[$params['sort_mode']] ?? $sortLabels['table'],
    ];

    $spreadsheet = buildPurchasingSpreadsheet($exportRows, $meta);
    $filename    = 'Serah_Terima_Purchasing_' . date('Ymd_His') . '.xlsx';

    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Access-Control-Expose-Headers: Content-Disposition');
    header('Cache-Control: max-age=0');
    header('Pragma: public');

    $writer = new Xlsx($spreadsheet);
    $writer->save('php://output');
    exit;
}
