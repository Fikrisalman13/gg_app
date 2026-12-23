<?php

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}
ob_start();

require_once __DIR__ . '/../../../vendor/autoload.php';
include __DIR__ . '/../../../koneksi.php';
include __DIR__ . '/../../../koneksi3.php';
require_once __DIR__ . '/whstockbatch_helper.php';
require_once __DIR__ . '/export_excel_helper.php';

use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

if (!isset($_SESSION['UserName'])) {
    http_response_code(401);
    die('Silakan login terlebih dahulu!');
}

if (!$conn || !$conn3) {
    http_response_code(500);
    die('Koneksi ke database gagal.');
}

date_default_timezone_set('Asia/Jakarta');

assertStockBatchMenuAccess($conn);

$rawBatchInput = (string) ($_POST['batchnos'] ?? '');
$exportMode = ((string) ($_POST['export_mode'] ?? 'all') === 'selected') ? 'selected' : 'all';
$rawSelectedIds = (string) ($_POST['selected_ids'] ?? '');
$selectedIds = array_filter(preg_split('/[\s,]+/', trim($rawSelectedIds), -1, PREG_SPLIT_NO_EMPTY) ?: [], 'ctype_digit');

$parsedBatchNos = parseBatchNumbers($rawBatchInput);
if (empty($parsedBatchNos)) {
    http_response_code(422);
    die('Daftar Batch No tidak boleh kosong.');
}

try {
    $summary = fetchStockBatchSummary($conn3, $parsedBatchNos);
    $exportRows = filterExportRows($summary['rows'], $exportMode, $selectedIds, $parsedBatchNos);

    if ($exportMode === 'selected' && empty($exportRows)) {
        http_response_code(422);
        die('Tidak ada baris terpilih yang valid untuk diekspor.');
    }

    $meta = [
        'total_input' => count($parsedBatchNos),
        'mode_label' => $exportMode === 'selected' ? 'Terpilih (' . count($exportRows) . ' data)' : 'Semua Hasil',
        'exported_at' => date('d/m/Y H:i:s'),
        'exported_by' => (string) ($_SESSION['NamaLengkap'] ?? $_SESSION['UserName'] ?? '-'),
    ];

    $spreadsheet = buildStockBatchSpreadsheet($summary, $exportRows, $meta);

    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    $suffix = $exportMode === 'selected' ? 'Terpilih_' : 'Semua_';
    $filename = 'StockBatch_NonZero_' . $suffix . date('Ymd_His') . '.xlsx';

    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Cache-Control: max-age=0');
    header('Pragma: public');

    $writer = new Xlsx($spreadsheet);
    $writer->save('php://output');
    $spreadsheet->disconnectWorksheets();
    exit;
} catch (Throwable $e) {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    http_response_code(500);
    die('Gagal membuat file Excel: ' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8'));
}
