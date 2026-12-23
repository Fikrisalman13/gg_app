<?php

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

header('Content-Type: application/json; charset=utf-8');
date_default_timezone_set('Asia/Jakarta');

require_once __DIR__ . '/compare_routing_helper.php';

if (!isset($_SESSION['UserName'])) {
    http_response_code(401);
    echo json_encode([
        'ok' => false,
        'error' => 'Sesi login telah berakhir. Silakan login kembali.',
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$prdnmbr = trim((string) ($_POST['prdnmbr'] ?? $_GET['prdnmbr'] ?? ''));
$rawBaruStart = trim((string) ($_POST['baru_start'] ?? $_GET['baru_start'] ?? ''));
$rawBaruEnd = trim((string) ($_POST['baru_end'] ?? $_GET['baru_end'] ?? ''));

if ($prdnmbr === '') {
    http_response_code(422);
    echo json_encode([
        'ok' => false,
        'error' => 'Parameter prdnmbr wajib diisi.',
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    $baruRange = validateDateRange($rawBaruStart, $rawBaruEnd, 'DB Baru');
    $conns = getDualPgConnections();
    $detail = fetchPrdnmbrFullDetail(
        $conns['lama'],
        $conns['baru'],
        $prdnmbr,
        $baruRange['start'],
        $baruRange['end']
    );

    echo json_encode([
        'ok' => true,
        'data' => $detail,
    ], JSON_UNESCAPED_UNICODE);
} catch (InvalidArgumentException $e) {
    http_response_code(422);
    echo json_encode([
        'ok' => false,
        'error' => $e->getMessage(),
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'ok' => false,
        'error' => 'Gagal mengambil detail routing: ' . $e->getMessage(),
    ], JSON_UNESCAPED_UNICODE);
}
