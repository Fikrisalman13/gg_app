<?php

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}
ob_start();

require_once __DIR__ . '/../../../vendor/autoload.php';
include __DIR__ . '/../../../koneksi3.php';
require_once __DIR__ . '/cp_routing_helper.php';
require_once __DIR__ . '/export_excel_helper.php';

use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

if (!$conn3) {
    http_response_code(500);
    die('Koneksi ke database PostgreSQL gagal.');
}

date_default_timezone_set('Asia/Jakarta');

try {
    $rows = resolveCpExportRowsFromRequest($conn3);
    $spreadsheet = buildCpRoutingSpreadsheet($rows);

    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    $filename = 'Status_CP_Verpacking_' . date('Ymd_His') . '.xlsx';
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
