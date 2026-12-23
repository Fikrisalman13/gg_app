<?php

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}
ob_start();

require_once __DIR__ . '/../../../vendor/autoload.php';
include __DIR__ . '/../../../koneksi3.php';
require_once __DIR__ . '/cp_routing_helper.php';
require_once __DIR__ . '/export_pdf_helper.php';

if (!$conn3) {
    http_response_code(500);
    die('Koneksi ke database PostgreSQL gagal.');
}

date_default_timezone_set('Asia/Jakarta');

try {
    $rows = resolveCpExportRowsFromRequest($conn3);
    $pdfBytes = renderCpRoutingPdfBinary($rows);

    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    $filename = 'Status_CP_Verpacking_' . date('Ymd_His') . '.pdf';
    header('Content-Type: application/pdf');
    header('Content-Disposition: inline; filename="' . $filename . '"');
    header('Content-Length: ' . strlen($pdfBytes));
    header('Cache-Control: private, max-age=0, must-revalidate');
    header('Pragma: public');

    echo $pdfBytes;
    exit;
} catch (Throwable $e) {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    http_response_code(500);
    die('Gagal membuat file PDF: ' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8'));
}
