<?php
/**
 * Endpoint streaming PDF Packing List & Surat Jalan (Sumber Agung).
 * Mengirimkan header Content-Disposition sesuai No DO (mis. PL_DOL.2612.0641.pdf)
 * sehingga berlaku untuk preview iframe, tab baru, maupun tombol download.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$rootPath = dirname(__DIR__, 2);
require_once $rootPath . '/koneksi.php';
require_once __DIR__ . '/sa_pdf_helper.php';

$userId = $_SESSION['UserId'] ?? null;
$userName = trim($_SESSION['UserName'] ?? '');

if (empty($userId) && empty($userName)) {
    http_response_code(401);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Sesi login tidak valid. Silakan login kembali.';
    exit;
}

if (empty($conn)) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Koneksi database tidak tersedia.';
    exit;
}

// Deteksi apakah user berasal dari grup Web Portal
$isPortal = isSAWebPortalUser($conn);

$id = (int)($_GET['id'] ?? 0);
$docType = trim($_GET['type'] ?? '');
$mode = trim($_GET['mode'] ?? 'inline');

if ($id <= 0 || !in_array($docType, ['packinglist', 'suratjalan'], true)) {
    http_response_code(400);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Parameter dokumen tidak valid.';
    exit;
}

$sql = "SELECT id, no_do, no_bale, no_titipan,
               packinglist_file, packinglist_type,
               suratjalan_file, suratjalan_type,
               is_published
        FROM dbo.sa_titipan
        WHERE id = ? AND is_deleted = 0";
$stmt = sqlsrv_query($conn, $sql, [$id]);
$row = $stmt ? sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC) : null;

if (!$row) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Data dokumen tidak ditemukan.';
    exit;
}

if ($isPortal && empty($row['is_published'])) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Dokumen belum dipublikasikan.';
    exit;
}

$storedPath = trim((string)($row[$docType === 'packinglist' ? 'packinglist_file' : 'suratjalan_file'] ?? ''));
$storedType = trim((string)($row[$docType === 'packinglist' ? 'packinglist_type' : 'suratjalan_type'] ?? ''));

if ($storedPath === '') {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Berkas PDF belum tersedia.';
    exit;
}

if (isSAExternalDocUrl($storedPath, $storedType)) {
    if (filter_var($storedPath, FILTER_VALIDATE_URL) && preg_match('/^https?:\/\//i', $storedPath)) {
        header('Location: ' . $storedPath);
        exit;
    }
    http_response_code(400);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'URL dokumen tidak valid.';
    exit;
}

$realFile = resolveSALocalDocPath($rootPath, $storedPath);
if ($realFile === null) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'File fisik PDF tidak ditemukan di server.';
    exit;
}

$downloadName = buildSADocFilename($docType, $row);
$disposition = ($mode === 'download') ? 'attachment' : 'inline';

while (ob_get_level() > 0) {
    ob_end_clean();
}

header('Content-Type: application/pdf');
header('Content-Disposition: ' . $disposition . '; filename="' . $downloadName . '"; filename*=UTF-8\'\'' . rawurlencode($downloadName));
header('Content-Length: ' . filesize($realFile));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, must-revalidate, max-age=0');
header('Pragma: private');

readfile($realFile);
exit;
