<?php
/**
 * Endpoint Download Massal (ZIP) dokumen Packing List & Surat Jalan (Sumber Agung Internal).
 * Mengemas PDF sesuai filter aktif ke dalam folder Packing_List/ dan Surat_Jalan/.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$rootPath = dirname(__DIR__, 2);
require_once $rootPath . '/koneksi.php';
require_once __DIR__ . '/sa_pdf_helper.php';

function sendZipJsonError(int $statusCode, string $message): void
{
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['status' => 'error', 'message' => $message]);
    exit;
}

$userId = $_SESSION['UserId'] ?? null;
$userName = trim($_SESSION['UserName'] ?? '');

if (empty($userId) && empty($userName)) {
    sendZipJsonError(401, 'Sesi login tidak valid. Silakan login kembali.');
}

if (empty($conn)) {
    sendZipJsonError(500, 'Koneksi database tidak tersedia.');
}

if (isSAWebPortalUser($conn)) {
    sendZipJsonError(403, 'Fitur download massal hanya tersedia untuk halaman internal.');
}

if (!class_exists('ZipArchive')) {
    sendZipJsonError(500, 'Ekstensi PHP ZipArchive belum aktif di server.');
}

$qCheck = sqlsrv_query($conn, "SELECT 1 FROM sys.tables WHERE name = 'sa_titipan'");
if (!$qCheck || !sqlsrv_has_rows($qCheck)) {
    sendZipJsonError(500, 'Tabel sa_titipan belum tersedia.');
}

$dateFrom  = trim($_POST['date_from'] ?? $_GET['date_from'] ?? '');
$dateTo    = trim($_POST['date_to'] ?? $_GET['date_to'] ?? '');
$filterDoc = trim($_POST['filter_doc'] ?? $_GET['filter_doc'] ?? '');
$filterPub = trim($_POST['filter_pub'] ?? $_GET['filter_pub'] ?? '');

$hasIdsParam = array_key_exists('ids', $_POST) || array_key_exists('ids', $_GET);
$rawIds = $_POST['ids'] ?? $_GET['ids'] ?? null;
$rows = [];

$selectCols = "id, no_do, no_bale, no_titipan,
               packinglist_file, packinglist_type,
               suratjalan_file, suratjalan_type";

if ($hasIdsParam) {
    if (is_string($rawIds)) {
        $decoded = json_decode($rawIds, true);
        $rawIds = is_array($decoded) ? $decoded : explode(',', $rawIds);
    }
    $ids = array_values(array_unique(array_filter(array_map('intval', (array)$rawIds), function ($v) {
        return $v > 0;
    })));

    if (empty($ids)) {
        sendZipJsonError(404, 'Tidak ada data yang sesuai dengan filter pencarian.');
    }

    foreach (array_chunk($ids, 500) as $chunk) {
        $placeholders = implode(',', array_fill(0, count($chunk), '?'));
        $sql = "SELECT {$selectCols}
                FROM dbo.sa_titipan
                WHERE is_deleted = 0 AND id IN ({$placeholders})
                ORDER BY COALESCE(tgl_kirim, tgl_titipan) DESC, id DESC";
        $stmt = sqlsrv_query($conn, $sql, $chunk);
        if (!$stmt) {
            sendZipJsonError(500, 'Gagal mengambil data dokumen.');
        }
        while ($r = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
            $rows[] = $r;
        }
    }
} else {
    $where = "is_deleted = 0";
    $params = [];

    if ($dateFrom !== '' && $dateTo !== '') {
        $where .= " AND COALESCE(tgl_kirim, tgl_titipan) BETWEEN ? AND ?";
        $params[] = $dateFrom;
        $params[] = $dateTo;
    } elseif ($dateFrom !== '') {
        $where .= " AND COALESCE(tgl_kirim, tgl_titipan) >= ?";
        $params[] = $dateFrom;
    } elseif ($dateTo !== '') {
        $where .= " AND COALESCE(tgl_kirim, tgl_titipan) <= ?";
        $params[] = $dateTo;
    }

    if ($filterDoc === 'belum_lengkap' || $filterDoc === 'belum_komplit') {
        $where .= " AND (packinglist_file IS NULL OR suratjalan_file IS NULL)";
    } elseif ($filterDoc === 'lengkap' || $filterDoc === 'komplit') {
        $where .= " AND packinglist_file IS NOT NULL AND suratjalan_file IS NOT NULL";
    }

    if ($filterPub === 'belum_publish') {
        $where .= " AND is_published = 0";
    } elseif ($filterPub === 'published') {
        $where .= " AND is_published = 1 AND is_viewed = 0";
    } elseif ($filterPub === 'sudah_dilihat') {
        $where .= " AND is_published = 1 AND is_viewed = 1";
    }

    $sql = "SELECT {$selectCols}
            FROM dbo.sa_titipan
            WHERE {$where}
            ORDER BY COALESCE(tgl_kirim, tgl_titipan) DESC, id DESC";
    $stmt = sqlsrv_query($conn, $sql, $params);
    if (!$stmt) {
        sendZipJsonError(500, 'Gagal mengambil data dokumen.');
    }
    while ($r = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
        $rows[] = $r;
    }
}

if (empty($rows)) {
    sendZipJsonError(404, 'Tidak ada data titipan pada filter aktif.');
}

$tmpZipPath = tempnam(sys_get_temp_dir(), 'sa_zip_');
if ($tmpZipPath === false) {
    sendZipJsonError(500, 'Gagal membuat file arsip sementara.');
}

register_shutdown_function(function () use ($tmpZipPath) {
    if (is_file($tmpZipPath)) {
        @unlink($tmpZipPath);
    }
});

$zip = new ZipArchive();
if ($zip->open($tmpZipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
    sendZipJsonError(500, 'Gagal menginisialisasi arsip ZIP.');
}

$usedEntries = [];
$addedCount = 0;

$docTypes = [
    'packinglist' => ['file' => 'packinglist_file', 'type' => 'packinglist_type'],
    'suratjalan'  => ['file' => 'suratjalan_file',  'type' => 'suratjalan_type'],
];

foreach ($rows as $row) {
    foreach ($docTypes as $docType => $cols) {
        $storedPath = trim((string)($row[$cols['file']] ?? ''));
        $storedType = trim((string)($row[$cols['type']] ?? ''));
        if ($storedPath === '' || isSAExternalDocUrl($storedPath, $storedType)) {
            continue;
        }

        $localFile = resolveSALocalDocPath($rootPath, $storedPath);
        if ($localFile === null) {
            continue;
        }

        $entryName = makeUniqueSAZipEntry($docType, $row, $usedEntries);
        if ($zip->addFile($localFile, $entryName)) {
            $addedCount++;
        }
    }
}

$zip->close();

if ($addedCount === 0 || !is_file($tmpZipPath)) {
    @unlink($tmpZipPath);
    sendZipJsonError(404, 'Tidak ada file PDF lokal yang dapat diunduh pada filter aktif.');
}

$zipFileName = buildSAZipFilename($dateFrom, $dateTo);

while (ob_get_level() > 0) {
    ob_end_clean();
}

header('Content-Type: application/zip');
header('Content-Disposition: attachment; filename="' . $zipFileName . '"; filename*=UTF-8\'\'' . rawurlencode($zipFileName));
header('Content-Length: ' . filesize($tmpZipPath));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

readfile($tmpZipPath);
@unlink($tmpZipPath);
exit;
