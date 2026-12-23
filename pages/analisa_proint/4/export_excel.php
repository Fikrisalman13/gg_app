<?php
session_start();
ob_start();

if (!isset($_SESSION['UserId'])) {
    http_response_code(401);
    header('Content-Type: text/plain; charset=UTF-8');
    echo 'Session berakhir. Silakan login kembali.';
    exit;
}

require_once __DIR__ . '/../../../vendor/autoload.php';
require_once __DIR__ . '/../../../koneksi.php';
require_once __DIR__ . '/obat_routing_helper.php';
require_once __DIR__ . '/export_excel_helper.php';

assertObatMenuAccess($conn, false);
@set_time_limit(120);

$prdnmbrFilter = isset($_GET['prdnmbr']) ? trim((string)$_GET['prdnmbr']) : '';
$fgstatusMode = isset($_GET['fgstatus']) ? trim((string)$_GET['fgstatus']) : OBAT_FGSTATUS_ALL;
$issueFilter = isset($_GET['issue']) ? trim((string)$_GET['issue']) : OBAT_ISSUE_FILTER_ALL;

$fgstatusOptions = getObatFgstatusOptions();
if (!isset($fgstatusOptions[$fgstatusMode])) {
    $fgstatusMode = OBAT_FGSTATUS_ALL;
}

$issueOptions = getObatIssueFilterOptions();
if (!isset($issueOptions[$issueFilter])) {
    $issueFilter = OBAT_ISSUE_FILTER_ALL;
}

try {
    $connBaru = getObatBaruPgConnection();
    $lamaConnState = tryGetObatLamaPgConnection();
    $connLama = $lamaConnState['conn'];
    if (!($connLama instanceof PDO)) {
        http_response_code(503);
        header('Content-Type: text/plain; charset=UTF-8');
        echo 'Koneksi DB Lama (acuan wajib) gagal: ' . (string)($lamaConnState['warning'] ?? 'Unknown error');
        exit;
    }

    $auditResult = buildMaterialUsageDiffAudit(
        $connLama,
        $connBaru,
        $prdnmbrFilter,
        $fgstatusMode,
        $issueFilter
    );

    $filename = sprintf(
        'audit_obat_db_lama_%s_%s_vs_baru_%s.xlsx',
        OBAT_LAMA_REF_START_DATE,
        OBAT_LAMA_REF_END_DATE,
        date('His')
    );

    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Cache-Control: max-age=0');

    writeMaterialUsageAuditExcel('php://output', $auditResult, [
        'prdnmbr'        => $prdnmbrFilter,
        'fgstatus_label' => $fgstatusOptions[$fgstatusMode],
        'issue_label'    => $issueOptions[$issueFilter],
        'exported_at'    => date('d/m/Y H:i:s'),
    ]);
    exit;
} catch (Throwable $e) {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    http_response_code(500);
    header('Content-Type: text/plain; charset=UTF-8');
    echo 'Gagal mengekspor Excel: ' . $e->getMessage();
    exit;
}
