<?php

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}
ob_start();

set_time_limit(180);
ini_set('memory_limit', '512M');
date_default_timezone_set('Asia/Jakarta');

require_once __DIR__ . '/../../../vendor/autoload.php';
require_once __DIR__ . '/compare_routing_helper.php';
require_once __DIR__ . '/export_excel_helper.php';

if (!isset($_SESSION['UserName'])) {
    http_response_code(401);
    die('Silakan login terlebih dahulu!');
}

try {
    $conns = getDualPgConnections();
    $workcenters = fetchWorkcenterOptions($conns['baru']);
    $allowedWcIds = array_map(static fn (array $wc): int => (int) $wc['workcenterid'], $workcenters);

    $selectedWcIds = normalizeWorkcenterIds($_POST['workcenter_ids'] ?? [], $allowedWcIds);
    if (empty($selectedWcIds)) {
        http_response_code(422);
        die('Pilih minimal 1 workcenter untuk diekspor.');
    }

    $baruRange = validateDateRange(
        $_POST['baru_start'] ?? null,
        $_POST['baru_end'] ?? null,
        'DB Baru'
    );

    $exportMode = trim((string) ($_POST['export_mode'] ?? 'summary'));
    $statusFilter = trim((string) ($_POST['status_filter'] ?? ''));
    $rtgNameFilter = trim((string) ($_POST['rtgname_filter'] ?? ''));
    $posisiFilter = trim((string) ($_POST['posisi_filter'] ?? ''));
    $rawSelectedRtgNames = $_POST['selected_rtgnames'] ?? [];
    if (!is_array($rawSelectedRtgNames)) {
        $rawSelectedRtgNames = [];
    }
    $rawSelectedPositions = $_POST['selected_positions'] ?? [];
    if (!is_array($rawSelectedPositions)) {
        $rawSelectedPositions = [];
    }

    $comparison = buildRoutingComparison(
        $conns['lama'],
        $conns['baru'],
        $selectedWcIds,
        $baruRange['start'],
        $baruRange['end']
    );

    $wcMap = [];
    foreach ($workcenters as $wc) {
        $wcMap[(int) $wc['workcenterid']] = formatWorkcenterLabel($wc);
    }
    if (count($selectedWcIds) === count($allowedWcIds)) {
        $wcLabel = 'Semua Workcenter (' . count($selectedWcIds) . ')';
    } else {
        $selectedLabels = array_map(static fn (int $id): string => $wcMap[$id] ?? ("ID {$id}"), $selectedWcIds);
        $wcLabel = count($selectedLabels) > 5
            ? implode(', ', array_slice($selectedLabels, 0, 5)) . ' (+' . (count($selectedLabels) - 5) . ' lainnya)'
            : implode(', ', $selectedLabels);
    }

    $filterOptions = getCompareFilterOptions();
    $statusFilterLabel = $filterOptions[$statusFilter] ?? 'Semua (Patokan DB Lama)';
    if ($rtgNameFilter !== '') {
        $statusFilterLabel .= ' — Routing: ' . $rtgNameFilter;
    }
    if ($posisiFilter !== '') {
        $statusFilterLabel .= ' — Posisi Baru: ' . $posisiFilter;
    }

    $meta = [
        'workcenter_label' => $wcLabel,
        'lama_period' => formatDateDisplay(COMPARE_LAMA_START_DATE) . ' - ' . formatDateDisplay(COMPARE_LAMA_END_DATE) . ' (Terkunci)',
        'baru_period' => formatDateDisplay($baruRange['start']) . ' - ' . formatDateDisplay($baruRange['end']),
        'status_filter_label' => $statusFilterLabel,
        'exported_at' => date('d/m/Y H:i:s'),
        'exported_by' => (string) ($_SESSION['NamaLengkap'] ?? $_SESSION['UserName'] ?? '-'),
    ];

    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    if ($exportMode === 'per_routing') {
        $payloads = buildPerRoutingExportPayloads($comparison, $rawSelectedRtgNames);
        if (empty($payloads)) {
            http_response_code(422);
            die('Pilih minimal 1 routing untuk diekspor per sheet.');
        }
        $filename = 'Perbandingan_Per_Routing_' . date('Ymd_His') . '.xlsx';
        writePerRoutingComparisonExcel($payloads, $meta, $filename, true);
        exit;
    }

    if ($exportMode === 'per_posisi') {
        $payloads = buildPerPosisiExportPayloads($comparison, $rawSelectedPositions);
        if (empty($payloads)) {
            http_response_code(422);
            die('Pilih minimal 1 posisi routing untuk diekspor per sheet.');
        }
        $filename = 'Beban_Posisi_DB_Baru_' . date('Ymd_His') . '.xlsx';
        writePerPosisiComparisonExcel($payloads, $meta, $filename, true);
        exit;
    }

    $comparison = filterComparisonByStatus($comparison, $statusFilter, $rtgNameFilter, $posisiFilter);
    $filename = 'Perbandingan_Routing_Lama_vs_Baru_' . date('Ymd_His') . '.xlsx';
    writeComparisonExcel($comparison, $meta, $filename, true);
    exit;
} catch (Throwable $e) {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    http_response_code(500);
    die('Gagal membuat file Excel: ' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8'));
}
