<?php
session_start();
ob_start();

include '../../../koneksi.php';
require_once __DIR__ . '/obat_routing_helper.php';
include '../../../includes/header.php';
include '../../../includes/sidebar.php';

if (!isset($_SESSION['UserId'])) {
    header('Location: /gg_app/login.php');
    exit;
}

if (!hasObatMenuViewAccess($conn)) {
    http_response_code(403);
    ?>
    <div class="content-wrapper">
        <section class="content pt-4">
            <div class="container-fluid">
                <div class="alert alert-danger shadow-sm">
                    <h5 class="mb-1"><i class="fas fa-ban mr-2"></i>Akses Ditolak (MenuId <?= OBAT_MENU_ID ?>)</h5>
                    <p class="mb-0">Anda tidak memiliki hak akses untuk membuka halaman <strong>Analisa CP Tanpa Pemakaian Obat</strong>.</p>
                </div>
            </div>
        </section>
    </div>
    <?php
    include '../../../includes/footer.php';
    exit;
}

@set_time_limit(120);

/**
 * HTML-escape helper.
 */
function eObat($val): string
{
    return htmlspecialchars((string)$val, ENT_QUOTES, 'UTF-8');
}

/**
 * Format numeric quantities cleanly or show dash if null/empty.
 */
function fmtObatOptionalQty($val, int $decimals = 4): string
{
    if ($val === null || $val === '') {
        return '-';
    }
    if (is_numeric($val)) {
        return formatObatQty($val, $decimals);
    }
    return eObat($val);
}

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

$auditResult = null;
$errorMessage = '';

try {
    $connBaru = getObatBaruPgConnection();
    $lamaConnState = tryGetObatLamaPgConnection();
    $connLama = $lamaConnState['conn'];

    if (!($connLama instanceof PDO)) {
        $errorMessage = 'Koneksi ke DB Lama (acuan wajib) gagal: '
            . (string)($lamaConnState['warning'] ?? 'Tidak dapat terhubung ke server 103.93.129.3.');
    } else {
        $auditResult = buildMaterialUsageDiffAudit(
            $connLama,
            $connBaru,
            $prdnmbrFilter,
            $fgstatusMode,
            $issueFilter
        );
    }
} catch (Throwable $e) {
    $errorMessage = 'Gagal menjalankan audit pemakaian obat: ' . $e->getMessage();
}

$counts = $auditResult['counts'] ?? [
    'lama_rows'              => 0,
    'lama_cps'               => 0,
    'matched_cps'            => 0,
    'unmatched_cps'          => 0,
    'baru_matched_rows'      => 0,
    'skipped_unstarted_rows' => 0,
    'missing_rows'           => 0,
    'missing_cps'            => 0,
    'cp_kosong_rows'         => 0,
    'item_hilang_rows'       => 0,
    'rtg_dilewat_rows'       => 0,
    'distinct_materials'     => 0,
];
$rows = $auditResult['rows'] ?? [];
$materialSummary = $auditResult['material_summary'] ?? [];
$periodLabel = (string)($auditResult['period_label'] ?? '10/12/2026 s.d. 18/12/2026');
$timings = $auditResult['timings_ms'] ?? ['lama' => 0.0, 'baru' => 0.0];

$exportQuery = http_build_query([
    'prdnmbr'  => $prdnmbrFilter,
    'fgstatus' => $fgstatusMode,
    'issue'    => $issueFilter,
]);
?>

<link rel="stylesheet" href="/gg_app/plugins/AdminLTE-3.2.0/plugins/datatables-bs4/css/dataTables.bootstrap4.min.css">
<link rel="stylesheet" href="/gg_app/plugins/AdminLTE-3.2.0/plugins/datatables-responsive/css/responsive.bootstrap4.min.css">

<style>
    .audit-kpi-card {
        border-radius: 6px;
        border: 1px solid #e2e8f0;
        background: #ffffff;
        padding: 10px 14px;
        height: 100%;
    }
    .audit-kpi-label {
        font-size: 0.74rem;
        text-transform: uppercase;
        letter-spacing: 0.03em;
        color: #64748b;
        font-weight: 600;
        margin-bottom: 2px;
    }
    .audit-kpi-value {
        font-size: 1.35rem;
        font-weight: 700;
        color: #0f172a;
        line-height: 1.2;
    }
    .audit-kpi-sub {
        font-size: 0.78rem;
        color: #475569;
        margin-top: 2px;
    }
    #materialAuditTable th,
    #materialAuditTable td,
    #materialSummaryTable th,
    #materialSummaryTable td {
        font-size: 0.85rem;
        vertical-align: middle;
    }
    .card-outline-tabs .nav-tabs .nav-link {
        font-weight: 600;
        font-size: 0.9rem;
    }
</style>

<?php
$fgstatusUiLabels = [
    OBAT_FGSTATUS_ALL        => 'Semua Status (U / X / F / V / C)',
    OBAT_FGSTATUS_NON_CANCEL => 'Non-Cancel (Selain C)',
    OBAT_FGSTATUS_CLOSE_ONLY => 'Hanya Close (X)',
];
$issueUiLabels = [
    OBAT_ISSUE_FILTER_ALL => 'Semua Temuan',
    OBAT_DIFF_CP_KOSONG   => 'CP Kosong Obat',
    OBAT_DIFF_ITEM_HILANG => 'Item Obat Hilang',
    OBAT_DIFF_RTG_DILEWAT => 'Rtg Dilewat (Verpacking)',
];
$badgeUiShortLabels = [
    OBAT_DIFF_CP_KOSONG   => 'CP Kosong',
    OBAT_DIFF_ITEM_HILANG => 'Item Hilang',
    OBAT_DIFF_RTG_DILEWAT => 'Rtg Dilewat',
];
?>
<div class="content-wrapper">
    <section class="content-header pb-1">
        <div class="container-fluid">
            <div class="d-flex flex-wrap justify-content-between align-items-center">
                <h4 class="mb-0 font-weight-bold text-dark">
                    <i class="fas fa-flask mr-2 text-primary"></i>Analisa CP Tanpa Pemakaian Obat
                </h4>
                <div class="d-flex align-items-center mt-1 mt-sm-0">
                    <span class="badge badge-light border px-2 py-1 text-dark">
                        <i class="fas fa-lock text-primary mr-1"></i>Acuan DB Lama: <strong><?= eObat($periodLabel) ?></strong>
                    </span>
                    <button type="button"
                            class="btn btn-link btn-sm text-muted p-0 ml-2"
                            data-toggle="tooltip"
                            data-placement="left"
                            title="Acuan DB Lama terkunci rt.startdate <?= eObat($periodLabel) ?> (DYEING / Obat). Mengaudit routing DB Baru yang sudah selesai (startdate/starttime/enddate/endtime terisi), serta routing yang dilewat pada CP yang PEMARTAIAN &amp; VERPACKING-nya sudah start jika obat belum tercatat di CP tersebut.">
                        <i class="fas fa-question-circle"></i>
                    </button>
                </div>
            </div>
        </div>
    </section>

    <section class="content pt-2">
        <div class="container-fluid">

            <div class="card shadow-sm mb-2">
                <div class="card-body py-2 px-3">
                    <form method="GET" action="index.php" class="form-row align-items-end">
                        <div class="col-md-4 col-sm-6 mb-1">
                            <label for="prdnmbr" class="small font-weight-bold mb-1">No. CP (Opsional)</label>
                            <input type="text"
                                   id="prdnmbr"
                                   name="prdnmbr"
                                   class="form-control form-control-sm"
                                   placeholder="Contoh: D26L0113.01.0202"
                                   value="<?= eObat($prdnmbrFilter) ?>">
                        </div>

                        <div class="col-md-3 col-sm-6 mb-1">
                            <label for="fgstatus" class="small font-weight-bold mb-1">Status CP (DB Lama)</label>
                            <select id="fgstatus" name="fgstatus" class="form-control form-control-sm">
                                <?php foreach ($fgstatusOptions as $optKey => $optLabel): ?>
                                    <option value="<?= eObat($optKey) ?>" <?= $fgstatusMode === $optKey ? 'selected' : '' ?>>
                                        <?= eObat($fgstatusUiLabels[$optKey] ?? $optLabel) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-md-3 col-sm-6 mb-1">
                            <label for="issue" class="small font-weight-bold mb-1">Jenis Temuan</label>
                            <select id="issue" name="issue" class="form-control form-control-sm">
                                <?php foreach ($issueOptions as $optKey => $optLabel): ?>
                                    <option value="<?= eObat($optKey) ?>" <?= $issueFilter === $optKey ? 'selected' : '' ?>>
                                        <?= eObat($issueUiLabels[$optKey] ?? $optLabel) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-md-2 col-sm-6 mb-1 d-flex" style="gap: 6px;">
                            <button type="submit" class="btn btn-primary btn-sm flex-fill font-weight-bold">
                                <i class="fas fa-search mr-1"></i>Audit
                            </button>
                            <a href="index.php" class="btn btn-outline-secondary btn-sm" title="Reset Filter">
                                <i class="fas fa-undo"></i>
                            </a>
                        </div>
                    </form>
                </div>
            </div>

            <?php if ($errorMessage !== ''): ?>
                <div class="alert alert-danger shadow-sm">
                    <i class="fas fa-exclamation-triangle mr-2"></i><?= eObat($errorMessage) ?>
                </div>
            <?php else: ?>

                <div class="row mb-2">
                    <div class="col-lg-3 col-sm-6 mb-2">
                        <div class="audit-kpi-card shadow-sm">
                            <div class="audit-kpi-label">Acuan DB Lama</div>
                            <div class="audit-kpi-value"><?= number_format((int)$counts['lama_rows']) ?> <small class="text-muted font-weight-normal" style="font-size:0.82rem;">item</small></div>
                            <div class="audit-kpi-sub">Dari <strong><?= number_format((int)$counts['lama_cps']) ?></strong> CP</div>
                        </div>
                    </div>
                    <div class="col-lg-3 col-sm-6 mb-2">
                        <div class="audit-kpi-card shadow-sm">
                            <div class="audit-kpi-label">CP Cocok di DB Baru</div>
                            <div class="audit-kpi-value text-primary"><?= number_format((int)$counts['matched_cps']) ?> <small class="text-muted font-weight-normal" style="font-size:0.82rem;">CP</small></div>
                            <div class="audit-kpi-sub">Dilewati: <strong><?= number_format((int)$counts['unmatched_cps']) ?></strong> CP</div>
                        </div>
                    </div>
                    <div class="col-lg-3 col-sm-6 mb-2">
                        <div class="audit-kpi-card shadow-sm">
                            <div class="audit-kpi-label">Obat Sama (Lolos)</div>
                            <div class="audit-kpi-value text-success"><?= number_format((int)$counts['baru_matched_rows']) ?> <small class="text-muted font-weight-normal" style="font-size:0.82rem;">item</small></div>
                            <div class="audit-kpi-sub text-nowrap">Rtg blm jalan: <strong><?= number_format((int)($counts['skipped_unstarted_rows'] ?? 0)) ?></strong> item</div>
                        </div>
                    </div>
                    <div class="col-lg-3 col-sm-6 mb-2">
                        <div class="audit-kpi-card shadow-sm" style="border-left: 4px solid #dc2626;">
                            <div class="audit-kpi-label">Temuan Obat Hilang</div>
                            <div class="audit-kpi-value text-danger"><?= number_format((int)$counts['missing_rows']) ?> <small class="text-muted font-weight-normal" style="font-size:0.82rem;">item</small></div>
                            <div class="audit-kpi-sub">
                                <strong><?= (int)$counts['missing_cps'] ?></strong> CP &middot;
                                <strong><?= (int)($counts['distinct_materials'] ?? count($materialSummary)) ?></strong> mat &middot;
                                <span class="text-danger">Kosong <?= (int)$counts['cp_kosong_rows'] ?></span> /
                                <span style="color:#b45309;">Hilang <?= (int)$counts['item_hilang_rows'] ?></span> /
                                <span class="text-primary">Dilewat <?= (int)($counts['rtg_dilewat_rows'] ?? 0) ?></span>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card card-primary card-outline card-outline-tabs shadow-sm">
                    <div class="card-header p-0 border-bottom-0">
                        <div class="d-flex flex-wrap align-items-center pr-3">
                            <ul class="nav nav-tabs border-bottom-0" id="auditModeTabs" role="tablist">
                                <li class="nav-item">
                                    <a class="nav-link active"
                                       id="tab-detail-link"
                                       data-toggle="tab"
                                       href="#tab-detail"
                                       role="tab"
                                       aria-controls="tab-detail"
                                       aria-selected="true">
                                        <i class="fas fa-list mr-1 text-danger"></i>Detail Temuan
                                        <span class="badge badge-secondary ml-1"><?= number_format(count($rows)) ?></span>
                                    </a>
                                </li>
                                <li class="nav-item">
                                    <a class="nav-link"
                                       id="tab-rekap-link"
                                       data-toggle="tab"
                                       href="#tab-rekap"
                                       role="tab"
                                       aria-controls="tab-rekap"
                                       aria-selected="false">
                                        <i class="fas fa-cubes mr-1 text-primary"></i>Rekap per Material
                                        <span class="badge badge-primary ml-1"><?= number_format(count($materialSummary)) ?></span>
                                    </a>
                                </li>
                            </ul>
                            <div class="ml-auto py-1 mt-1 mt-sm-0">
                                <a href="export_excel.php?<?= eObat($exportQuery) ?>"
                                   class="btn btn-success btn-sm font-weight-bold"
                                   title="Ekspor Detail Temuan &amp; Rekap per Material (2 Sheet)">
                                    <i class="fas fa-file-excel mr-1"></i>Export Excel (.xlsx)
                                </a>
                            </div>
                        </div>
                    </div>

                    <div class="card-body pt-3">
                        <?php if (empty($rows)): ?>
                            <div class="alert alert-success mb-0 text-center py-4">
                                <i class="fas fa-check-circle fa-2x mb-2 d-block"></i>
                                <strong>Tidak ada temuan obat hilang pada filter ini.</strong>
                            </div>
                        <?php else: ?>
                            <div class="tab-content" id="auditModeTabContent">
                                <div class="tab-pane fade show active" id="tab-detail" role="tabpanel" aria-labelledby="tab-detail-link">
                                    <div class="table-responsive" style="overflow-x: auto;">
                                        <table id="materialAuditTable" class="table table-hover table-sm" style="width:100%;">
                                            <thead class="thead-light">
                                                <tr class="text-center align-middle">
                                                    <th>No</th>
                                                    <th>Temuan</th>
                                                    <th>Update Date</th>
                                                    <th>Start Date Rtg</th>
                                                    <th>CP Number</th>
                                                    <th>Product Code</th>
                                                    <th>Product Name</th>
                                                    <th>Label Jual</th>
                                                    <th>Customer Color</th>
                                                    <th>Color Code</th>
                                                    <th>Color Name</th>
                                                    <th>Routing Code</th>
                                                    <th>Routing Name</th>
                                                    <th>Material Code</th>
                                                    <th>Material Name</th>
                                                    <th>PRD Qty</th>
                                                    <th>PRD Std Qty</th>
                                                    <th>Routing Qty</th>
                                                    <th>Material Qty</th>
                                                    <th>UOM</th>
                                                    <th>PRODCF</th>
                                                    <th>BON Weight</th>
                                                    <th>BOM Code</th>
                                                    <th>VLOT</th>
                                                    <th>Update User</th>
                                                    <th>Jenis Material</th>
                                                    <th>Tgl Prd Lama</th>
                                                    <th>Status Lama</th>
                                                    <th>Status Baru</th>
                                                    <th>accmsid</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php $no = 1; ?>
                                                <?php foreach ($rows as $row): ?>
                                                    <?php
                                                    $issueCode = (string)($row['issue_code'] ?? '');
                                                    $meta = getObatDiffStatusMeta($issueCode);
                                                    $shortBadgeLabel = $badgeUiShortLabels[$issueCode] ?? $meta['short_label'];
                                                    ?>
                                                    <tr>
                                                        <td class="text-center"><?= $no++ ?></td>
                                                        <td class="text-center">
                                                            <span class="badge <?= eObat($meta['badge_class']) ?>" title="<?= eObat($meta['label']) ?>">
                                                                <?= eObat($shortBadgeLabel) ?>
                                                            </span>
                                                        </td>
                                                        <td class="text-center"><?= eObat($row['upddate_disp'] ?? '') ?></td>
                                                        <td class="text-center"><?= eObat($row['rtg_startdate_disp'] ?? '') ?></td>
                                                        <td><?= eObat($row['prdnmbr'] ?? '') ?></td>
                                                        <td><?= eObat($row['prodcode'] ?? '') ?></td>
                                                        <td><?= eObat($row['prodname'] ?? '') ?></td>
                                                        <td><?= eObat($row['labeljual'] ?? '') ?></td>
                                                        <td><?= eObat($row['cuscolor'] ?? '') ?></td>
                                                        <td><?= eObat($row['colorcode'] ?? '') ?></td>
                                                        <td><?= eObat($row['colorname'] ?? '') ?></td>
                                                        <td><?= eObat($row['rtgcode'] ?? '') ?></td>
                                                        <td><?= eObat($row['rtgname'] ?? '') ?></td>
                                                        <td><?= eObat($row['material_code'] ?? '') ?></td>
                                                        <td><?= eObat($row['material_name'] ?? '') ?></td>
                                                        <td class="text-right"><?= is_numeric($row['prdqty'] ?? null) ? number_format((float)$row['prdqty'], 2) : '-' ?></td>
                                                        <td class="text-right"><?= is_numeric($row['prdstdqty'] ?? null) ? number_format((float)$row['prdstdqty'], 2) : '-' ?></td>
                                                        <td class="text-right"><?= ($row['routing_qty'] !== null && $row['routing_qty'] !== '' && is_numeric($row['routing_qty'])) ? number_format((float)$row['routing_qty'], 2) : '-' ?></td>
                                                        <td class="text-right font-weight-bold"><?= is_numeric($row['matqty'] ?? null) ? number_format((float)$row['matqty'], 4) : '-' ?></td>
                                                        <td class="text-center"><?= eObat($row['uomcode'] ?? '') ?></td>
                                                        <td class="text-center"><?= fmtObatOptionalQty($row['prodcf'] ?? null) ?></td>
                                                        <td class="text-right"><?= ($row['bonweight'] !== null && $row['bonweight'] !== '' && is_numeric($row['bonweight'])) ? number_format((float)$row['bonweight'], 4) : '-' ?></td>
                                                        <td><?= eObat($row['bomcode'] ?? '') ?></td>
                                                        <td><?= fmtObatOptionalQty($row['vlot'] ?? null) ?></td>
                                                        <td><?= eObat($row['upduser'] ?? '') ?></td>
                                                        <td class="text-center"><span class="badge badge-primary">Obat (<?= eObat($row['fgusedtype'] ?? 'G') ?>)</span></td>
                                                        <td class="text-center"><?= eObat($row['prddate_disp'] ?? '') ?></td>
                                                        <td class="text-center"><span class="badge badge-light border"><?= eObat($row['fgstatus'] ?? '-') ?></span></td>
                                                        <td class="text-center"><span class="badge badge-info"><?= eObat($row['baru_fgstatus'] ?? '-') ?></span></td>
                                                        <td class="text-center"><?= ($row['accmsid'] !== null && $row['accmsid'] !== '') ? eObat($row['accmsid']) : '-' ?></td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>

                                <div class="tab-pane fade" id="tab-rekap" role="tabpanel" aria-labelledby="tab-rekap-link">
                                    <div class="table-responsive" style="overflow-x: auto;">
                                        <table id="materialSummaryTable" class="table table-hover table-sm" style="width:100%;">
                                            <thead class="thead-light">
                                                <tr class="text-center align-middle">
                                                    <th>No</th>
                                                    <th>Material Code</th>
                                                    <th>Material Name</th>
                                                    <th>Total Material Qty</th>
                                                    <th>UOM</th>
                                                    <th>Jml CP</th>
                                                    <th>Jml Item</th>
                                                    <th>Aksi</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php $sNo = 1; ?>
                                                <?php foreach ($materialSummary as $sRow): ?>
                                                    <?php
                                                    $groupKey = strtoupper(trim((string)($sRow['material_code'] ?? ''))) . '|' . strtoupper(trim((string)($sRow['uomcode'] ?? '')));
                                                    ?>
                                                    <tr>
                                                        <td class="text-center"><?= $sNo++ ?></td>
                                                        <td><?= eObat($sRow['material_code'] ?? '') ?></td>
                                                        <td><?= eObat($sRow['material_name'] ?? '') ?></td>
                                                        <td class="text-right font-weight-bold" data-order="<?= (float)($sRow['total_qty'] ?? 0) ?>">
                                                            <?= number_format((float)($sRow['total_qty'] ?? 0), 4) ?>
                                                        </td>
                                                        <td class="text-center"><?= eObat($sRow['uomcode'] ?? '') ?></td>
                                                        <td class="text-center">
                                                            <span class="badge badge-info"><?= (int)($sRow['cp_count'] ?? 0) ?> CP</span>
                                                        </td>
                                                        <td class="text-center"><?= (int)($sRow['item_count'] ?? 0) ?></td>
                                                        <td class="text-center">
                                                            <button type="button"
                                                                    class="btn btn-outline-primary btn-xs js-open-material-modal"
                                                                    data-group-key="<?= eObat($groupKey) ?>"
                                                                    title="Lihat rincian No. CP &amp; routing">
                                                                <i class="fas fa-list-ul mr-1"></i>Detail
                                                            </button>
                                                        </td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

            <?php endif; ?>
        </div>
    </section>
</div>

<!-- Popup Detail Material (CP & Routing) -->
<div class="modal fade" id="materialDetailModal" tabindex="-1" role="dialog" aria-labelledby="materialDetailModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable" role="document">
        <div class="modal-content">
            <div class="modal-header py-2 bg-light">
                <h5 class="modal-title font-weight-bold text-dark" id="materialDetailModalLabel" style="font-size: 1rem;">
                    <i class="fas fa-flask mr-2 text-primary"></i>
                    <span id="mdlMatCode"></span> &mdash; <span id="mdlMatName"></span>
                </h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Tutup">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body p-3">
                <div class="d-flex flex-wrap justify-content-between align-items-center mb-2 pb-2 border-bottom">
                    <div class="small">
                        <span class="mr-3">Total Qty: <strong id="mdlTotalQty" class="text-primary"></strong></span>
                        <span id="mdlCounts" class="text-muted"></span>
                        <div id="mdlRoutingBadges" class="mt-1"></div>
                    </div>
                    <div class="mt-2 mt-sm-0" style="min-width: 240px;">
                        <input type="text" id="mdlCpSearch" class="form-control form-control-sm" placeholder="Cari No. CP / Routing / Status...">
                    </div>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover table-sm mb-0" style="width:100%;">
                        <thead class="thead-light">
                            <tr class="text-center align-middle">
                                <th>No</th>
                                <th>No. CP</th>
                                <th>Start Date Rtg</th>
                                <th>Tgl Prd Lama</th>
                                <th>Routing</th>
                                <th>Material Qty</th>
                                <th>UOM</th>
                                <th>Temuan</th>
                            </tr>
                        </thead>
                        <tbody id="mdlDetailBody"></tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer py-2 d-flex justify-content-between align-items-center">
                <small id="mdlRowCount" class="text-muted"></small>
                <div>
                    <button type="button" class="btn btn-outline-primary btn-sm" id="mdlJumpDetailBtn">
                        <i class="fas fa-filter mr-1"></i>Filter di Tab Detail Temuan
                    </button>
                    <button type="button" class="btn btn-secondary btn-sm ml-1" data-dismiss="modal">Tutup</button>
                </div>
            </div>
        </div>
    </div>
</div>

<?php
$materialDetailMap = [];
foreach ($materialSummary as $sRow) {
    $gKey = strtoupper(trim((string)($sRow['material_code'] ?? ''))) . '|' . strtoupper(trim((string)($sRow['uomcode'] ?? '')));
    $materialDetailMap[$gKey] = [
        'material_code' => (string)($sRow['material_code'] ?? ''),
        'material_name' => (string)($sRow['material_name'] ?? ''),
        'total_qty'     => (float)($sRow['total_qty'] ?? 0),
        'uomcode'       => (string)($sRow['uomcode'] ?? ''),
        'cp_count'      => (int)($sRow['cp_count'] ?? 0),
        'item_count'    => (int)($sRow['item_count'] ?? 0),
        'routings'      => $sRow['routings'] ?? [],
        'cp_details'    => $sRow['cp_details'] ?? [],
    ];
}
?>

<?php include '../../../includes/footer.php'; ?>

<script src="/gg_app/plugins/AdminLTE-3.2.0/plugins/datatables/jquery.dataTables.min.js"></script>
<script src="/gg_app/plugins/AdminLTE-3.2.0/plugins/datatables-bs4/js/dataTables.bootstrap4.min.js"></script>
<script src="/gg_app/plugins/AdminLTE-3.2.0/plugins/datatables-responsive/js/dataTables.responsive.min.js"></script>
<script src="/gg_app/plugins/AdminLTE-3.2.0/plugins/datatables-responsive/js/responsive.bootstrap4.min.js"></script>
<script>
window.materialSummaryDetails = <?= json_encode($materialDetailMap, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;

$(document).ready(function () {
    $('[data-toggle="tooltip"]').tooltip();

    function escHtml(str) {
        return String(str === null || str === undefined ? '' : str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function fmtQty4(num) {
        return Number(num || 0).toLocaleString('en-US', {
            minimumFractionDigits: 4,
            maximumFractionDigits: 4
        });
    }

    var dtLang = {
        processing: 'Memproses...',
        search: 'Cari:',
        lengthMenu: 'Tampilkan _MENU_ data per halaman',
        info: 'Menampilkan _START_ - _END_ dari _TOTAL_ data',
        infoEmpty: 'Tidak ada data tersedia',
        infoFiltered: '(disaring dari _MAX_ total data)',
        zeroRecords: 'Tidak ada data ditemukan',
        paginate: {
            first: 'Pertama',
            last: 'Akhir',
            next: 'Selanjutnya',
            previous: 'Sebelumnya'
        }
    };

    var auditTable = null;
    var summaryTable = null;

    var $tbl = $('#materialAuditTable');
    if ($tbl.length) {
        auditTable = $tbl.DataTable({
            responsive: true,
            autoWidth: false,
            deferRender: true,
            pageLength: 50,
            lengthMenu: [[25, 50, 100, 250, -1], [25, 50, 100, 250, 'Semua']],
            order: [],
            columnDefs: [
                { targets: [0], orderable: false, responsivePriority: 1 },
                { targets: [1, 2, 3, 4, 12, 14, 18, 19], responsivePriority: 2 },
                { targets: [15, 16, 17, 18, 21], className: 'text-right' },
                { targets: [0, 1, 2, 3, 19, 20, 25, 26, 27, 28, 29], className: 'text-center' }
            ],
            language: dtLang
        });
    }

    var $sumTbl = $('#materialSummaryTable');
    if ($sumTbl.length) {
        summaryTable = $sumTbl.DataTable({
            responsive: true,
            autoWidth: false,
            pageLength: 50,
            lengthMenu: [[25, 50, 100, 250, -1], [25, 50, 100, 250, 'Semua']],
            order: [],
            columnDefs: [
                { targets: [0], orderable: false, responsivePriority: 1 },
                { targets: [7], orderable: false, responsivePriority: 2 },
                { targets: [1, 2, 3, 4, 5], responsivePriority: 2 },
                { targets: [3], className: 'text-right' },
                { targets: [0, 4, 5, 6, 7], className: 'text-center' }
            ],
            language: dtLang
        });
    }

    $('a[data-toggle="tab"]').on('shown.bs.tab', function () {
        if (auditTable) {
            auditTable.columns.adjust();
            if (auditTable.responsive) {
                auditTable.responsive.recalc();
            }
        }
        if (summaryTable) {
            summaryTable.columns.adjust();
            if (summaryTable.responsive) {
                summaryTable.responsive.recalc();
            }
        }
    });

    var activeModalItem = null;

    function renderModalRows(filterText) {
        var $tbody = $('#mdlDetailBody');
        if (!activeModalItem) {
            $tbody.empty();
            $('#mdlRowCount').text('');
            return;
        }
        var details = activeModalItem.cp_details || [];
        var q = String(filterText || '').trim().toLowerCase();
        var filtered = q === '' ? details : details.filter(function (d) {
            var hay = [
                d.prdnmbr,
                d.rtgcode,
                d.rtgname,
                d.rtg_startdate_disp,
                d.prddate_disp,
                d.issue_label
            ].join(' ').toLowerCase();
            return hay.indexOf(q) !== -1;
        });

        if (filtered.length === 0) {
            $tbody.html('<tr><td colspan="8" class="text-center text-muted py-3">Tidak ada baris yang cocok dengan pencarian.</td></tr>');
        } else {
            var html = '';
            for (var i = 0; i < filtered.length; i++) {
                var d = filtered[i];
                var badgeCls = 'badge-warning';
                var badgeTxt = 'Item Hilang';
                if (d.issue_code === 'CP_KOSONG_BARU') {
                    badgeCls = 'badge-danger';
                    badgeTxt = 'CP Kosong';
                } else if (d.issue_code === 'RTG_DILEWAT_BARU') {
                    badgeCls = 'badge-primary';
                    badgeTxt = 'Rtg Dilewat';
                }
                var rtgLabel = (d.rtgcode ? d.rtgcode + ' — ' : '') + (d.rtgname || '');
                html += '<tr>'
                    + '<td class="text-center">' + (i + 1) + '</td>'
                    + '<td class="font-weight-bold">' + escHtml(d.prdnmbr) + '</td>'
                    + '<td class="text-center">' + escHtml(d.rtg_startdate_disp || '-') + '</td>'
                    + '<td class="text-center">' + escHtml(d.prddate_disp || '-') + '</td>'
                    + '<td>' + escHtml(rtgLabel) + '</td>'
                    + '<td class="text-right font-weight-bold">' + escHtml(fmtQty4(d.matqty)) + '</td>'
                    + '<td class="text-center">' + escHtml(d.uomcode) + '</td>'
                    + '<td class="text-center"><span class="badge ' + badgeCls + '">' + badgeTxt + '</span></td>'
                    + '</tr>';
            }
            $tbody.html(html);
        }
        $('#mdlRowCount').text('Menampilkan ' + filtered.length + ' dari ' + details.length + ' baris');
    }

    $(document).on('click', '.js-open-material-modal', function () {
        var key = String($(this).data('group-key') || '');
        var entry = (window.materialSummaryDetails && window.materialSummaryDetails[key]) || null;
        if (!entry) {
            return;
        }
        activeModalItem = entry;
        $('#mdlMatCode').text(entry.material_code);
        $('#mdlMatName').text(entry.material_name);
        $('#mdlTotalQty').text(fmtQty4(entry.total_qty) + ' ' + entry.uomcode);
        $('#mdlCounts').text('Dari ' + entry.cp_count + ' CP (' + entry.item_count + ' item)');

        var rtgs = entry.routings || [];
        var badgesHtml = '';
        for (var i = 0; i < rtgs.length; i++) {
            badgesHtml += '<span class="badge badge-light border mr-1 mt-1">' + escHtml(rtgs[i]) + '</span>';
        }
        $('#mdlRoutingBadges').html(badgesHtml);
        $('#mdlCpSearch').val('');
        renderModalRows('');
        $('#materialDetailModal').modal('show');
    });

    $('#mdlCpSearch').on('input', function () {
        renderModalRows($(this).val());
    });

    $('#mdlJumpDetailBtn').on('click', function () {
        if (!activeModalItem) {
            return;
        }
        var matCode = String(activeModalItem.material_code || '');
        $('#materialDetailModal').modal('hide');
        $('#tab-detail-link').tab('show');
        if (auditTable) {
            auditTable.search(matCode).draw();
        }
    });
});
</script>
