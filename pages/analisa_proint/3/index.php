<?php
session_start();
ob_start();

include '../../../koneksi.php';
require_once __DIR__ . '/compare_routing_helper.php';
include '../../../includes/header.php';
include '../../../includes/sidebar.php';

if (!isset($_SESSION['UserName'])) {
    $_SESSION['error'] = 'Silakan login terlebih dahulu!';
    header('Location: /gg_app/login.php');
    exit;
}

date_default_timezone_set('Asia/Jakarta');
$themeColor = $_SESSION['Theme'] ?? 'primary';

$todayYmd = date('Y-m-d');
$defaultBaruStart = COMPARE_LAMA_START_DATE;
$defaultBaruEnd = ($todayYmd >= COMPARE_LAMA_START_DATE) ? $todayYmd : COMPARE_LAMA_END_DATE;

$workcenters = [];
$selectedWcIds = COMPARE_DEFAULT_WORKCENTER_IDS;
$baruStart = $defaultBaruStart;
$baruEnd = $defaultBaruEnd;
$submitted = ($_SERVER['REQUEST_METHOD'] === 'POST');
$queryError = null;
$comparison = [
    'summary_rows' => [],
    'detail_rows' => [],
    'belum_by_rtgname' => [],
    'beban_by_posisi' => [],
    'counts' => [
        'harus_rtg' => 0,
        'harus_cp' => 0,
        'sudah_rtg' => 0,
        'sudah_cp' => 0,
        'sudah_baru_actual_rtg' => 0,
        'identik_cp' => 0,
        'belum_rtg' => 0,
        'belum_cp' => 0,
        'belum_sebagian_cp' => 0,
        'belum_sebagian_rtg_lama' => 0,
        'belum_sebagian_kurang_rtg' => 0,
        'belum_nol_cp' => 0,
        'belum_nol_rtg' => 0,
        'total_rtg_lama' => 0,
        'total_rtg_baru_matched_cps' => 0,
    ],
    'timings_ms' => ['lama' => 0.0, 'baru' => 0.0, 'posisi' => 0.0],
];

try {
    $conns = getDualPgConnections();
    $workcenters = fetchWorkcenterOptions($conns['baru']);
    $allowedWcIds = array_map(static fn (array $wc): int => (int) $wc['workcenterid'], $workcenters);

    if ($submitted) {
        $selectedWcIds = normalizeWorkcenterIds($_POST['workcenter_ids'] ?? [], $allowedWcIds);
        $rawBaruStart = trim((string) ($_POST['baru_start'] ?? $defaultBaruStart));
        $rawBaruEnd = trim((string) ($_POST['baru_end'] ?? $defaultBaruEnd));
        $baruStart = $rawBaruStart !== '' ? $rawBaruStart : $defaultBaruStart;
        $baruEnd = $rawBaruEnd !== '' ? $rawBaruEnd : $defaultBaruEnd;

        if (empty($selectedWcIds)) {
            $queryError = 'Silakan pilih minimal 1 Workcenter terlebih dahulu.';
        } else {
            $range = validateDateRange($baruStart, $baruEnd, 'DB Baru');
            $baruStart = $range['start'];
            $baruEnd = $range['end'];
            $comparison = buildRoutingComparison(
                $conns['lama'],
                $conns['baru'],
                $selectedWcIds,
                $baruStart,
                $baruEnd
            );
        }
    }
} catch (Throwable $e) {
    $queryError = 'Terjadi kesalahan: ' . $e->getMessage();
}

$summaryRows = $comparison['summary_rows'];
$belumByRtgName = $comparison['belum_by_rtgname'] ?? [];
$bebanByPosisi = $comparison['beban_by_posisi'] ?? [];
$counts = $comparison['counts'];
$timings = $comparison['timings_ms'];
$selectedWcSet = array_flip($selectedWcIds);
?>

<style>
    .cmp-theme-btn {
        color: #fff !important;
        border-color: transparent;
    }
    .cmp-theme-btn:hover,
    .cmp-theme-btn:focus {
        color: #fff !important;
        filter: brightness(.92);
    }
    .cmp-lock-box {
        background-color: #f8fafc;
        border: 1px solid #dee2e6;
        border-radius: .25rem;
        padding: .6rem .75rem;
        height: 100%;
    }
    .cmp-kpi-card {
        cursor: pointer;
        transition: transform .12s ease, box-shadow .12s ease;
        border: 2px solid transparent;
    }
    .cmp-kpi-card:hover {
        transform: translateY(-2px);
        box-shadow: 0 .25rem .65rem rgba(0, 0, 0, .12) !important;
    }
    .cmp-kpi-card.active-filter {
        border-color: #1f2937;
    }
    #compareTable tbody tr.cmp-row-match td {
        background-color: #ecfdf5;
    }
    #compareTable tbody tr.cmp-row-diff td {
        background-color: #fffbeb;
    }
    #compareTable tbody tr.cmp-row-only-lama td {
        background-color: #fef2f2;
    }
    #compareTable tbody tr.cmp-row-only-baru td {
        background-color: #eff6ff;
    }
    #compareTable tbody tr:hover td {
        filter: brightness(.97);
    }
    .cmp-detail-table th,
    .cmp-detail-table td {
        font-size: .82rem;
        vertical-align: middle !important;
    }
    .cmp-cell-missing {
        background-color: #f8f9fa;
        color: #9ca3af;
        font-style: italic;
        text-align: center;
    }
    .cmp-pair-diff {
        background-color: #fffbeb;
    }
    .cmp-pair-only-lama {
        background-color: #fef2f2;
    }
    .cmp-pair-only-baru {
        background-color: #eff6ff;
    }
    .cmp-pair-diff-date {
        background-color: #f0f9ff;
    }
    .cmp-subcard-scroll {
        max-height: 265px;
        overflow-y: auto;
        padding: .25rem;
    }
    .cmp-subcard-scroll.is-expanded {
        max-height: none;
        overflow-y: visible;
    }
    .cmp-subcard-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(215px, 1fr));
        gap: .55rem;
    }
    .cmp-rtg-subcard {
        border: 1px solid #e5e7eb;
        border-left: 4px solid #dc3545;
        border-radius: .25rem;
        background: #fff;
        padding: .45rem .6rem;
        cursor: pointer;
        transition: transform .1s ease, box-shadow .1s ease, background-color .1s ease;
    }
    .cmp-rtg-subcard:hover {
        transform: translateY(-1px);
        box-shadow: 0 .15rem .45rem rgba(0, 0, 0, .09);
        background-color: #fef2f2;
    }
    .cmp-rtg-subcard.active-subcard {
        border-color: #dc3545;
        background-color: #fee2e2;
        box-shadow: 0 0 0 1px #dc3545;
    }
    .cmp-rtg-subcard.is-checked {
        border-top: 2px solid #007bff;
        background-color: #f0f9ff;
    }
    .cmp-rtg-subcard.is-checked.active-subcard {
        background-color: #fee2e2;
    }
    .cmp-rtg-header-row {
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        gap: .35rem;
        margin-bottom: .25rem;
    }
    .cmp-rtg-name {
        font-size: .78rem;
        font-weight: 700;
        color: #1f2937;
        line-height: 1.25;
        word-break: break-word;
    }
    .cmp-subcard-chk-wrap {
        flex: 0 0 auto;
        padding: 1px 2px;
        margin: 0;
        cursor: pointer;
        line-height: 1;
    }
    .cmp-subcard-chk {
        width: 15px;
        height: 15px;
        cursor: pointer;
        accent-color: #007bff;
    }
    .cmp-pos-subcard {
        border: 1px solid #e5e7eb;
        border-left: 4px solid #17a2b8;
        border-radius: .25rem;
        background: #fff;
        padding: .45rem .6rem;
        cursor: pointer;
        transition: transform .1s ease, box-shadow .1s ease, background-color .1s ease;
    }
    .cmp-pos-subcard:hover {
        transform: translateY(-1px);
        box-shadow: 0 .15rem .45rem rgba(0, 0, 0, .09);
        background-color: #f0fdfa;
    }
    .cmp-pos-subcard.active-pos-subcard {
        border-color: #17a2b8;
        background-color: #cffafe;
        box-shadow: 0 0 0 1px #17a2b8;
    }
    .cmp-pos-subcard.is-pos-checked {
        border-top: 2px solid #007bff;
        background-color: #f0f9ff;
    }
    .cmp-pos-subcard.is-pos-checked.active-pos-subcard {
        background-color: #cffafe;
    }
    .cmp-pos-chk {
        width: 15px;
        height: 15px;
        cursor: pointer;
        accent-color: #17a2b8;
    }
    .cmp-pos-meta {
        font-size: .71rem;
        color: #6b7280;
        margin-top: .2rem;
    }
    .cmp-export-bar {
        background-color: #f8fafc;
        border: 1px solid #e5e7eb;
        border-radius: .25rem;
        padding: .4rem .6rem;
        margin-bottom: .5rem;
    }
    .cmp-rtg-metrics {
        font-size: .8rem;
        color: #374151;
        display: flex;
        align-items: baseline;
        justify-content: space-between;
        gap: .35rem;
    }
</style>

<div class="content-wrapper">
    <div class="content-header">
        <div class="container-fluid">
            <div class="row mb-2 align-items-center">
                <div class="col-sm-7">
                    <h1 class="m-0">Analisa Perbandingan Routing <code>prdnmbr</code> (DB Lama vs DB Baru)</h1>
                </div>
                <div class="col-sm-5">
                    <ol class="breadcrumb float-sm-right">
                        <li class="breadcrumb-item"><a href="/gg_app/index.php">Beranda</a></li>
                        <li class="breadcrumb-item active">Routing Lama vs Baru</li>
                    </ol>
                </div>
            </div>
        </div>
    </div>

    <div class="content">
        <div class="container-fluid">
            <div class="card card-<?= htmlspecialchars($themeColor, ENT_QUOTES, 'UTF-8') ?> card-outline shadow-sm">
                <div class="card-header bg-<?= htmlspecialchars($themeColor, ENT_QUOTES, 'UTF-8') ?> text-white">
                    <h3 class="card-title">
                        <i class="fas fa-code-branch mr-1"></i> Parameter Filter Perbandingan Dual Database
                    </h3>
                </div>
                <div class="card-body">
                    <form method="post" action="" id="compareFilterForm">
                        <div class="row">
                            <div class="col-lg-12 mb-3">
                                <div class="d-flex justify-content-between align-items-center flex-wrap mb-1" style="gap:.4rem;">
                                    <label for="workcenter_ids" class="mb-0 font-weight-bold">
                                        Workcenter (<code>pdproductionhd.workcenterid</code>)
                                        <small class="text-muted font-weight-normal">— Bisa pilih 1, banyak, atau semua workcenter</small>
                                    </label>
                                    <div class="btn-group btn-group-xs">
                                        <button type="button" id="btnSelectAllWc" class="btn btn-outline-primary btn-xs">
                                            <i class="fas fa-check-double mr-1"></i> Pilih Semua (<?= count($workcenters) ?>)
                                        </button>
                                        <button type="button" id="btnResetDefaultWc" class="btn btn-outline-secondary btn-xs">
                                            <i class="fas fa-industry mr-1"></i> Default WC 111
                                        </button>
                                        <button type="button" id="btnClearWc" class="btn btn-outline-danger btn-xs">
                                            <i class="fas fa-times mr-1"></i> Kosongkan
                                        </button>
                                    </div>
                                </div>
                                <select id="workcenter_ids" name="workcenter_ids[]" class="form-control form-control-sm select2-wc" multiple="multiple" style="width:100%;">
                                    <?php foreach ($workcenters as $wc): ?>
                                        <?php $wcId = (int) $wc['workcenterid']; ?>
                                        <option value="<?= $wcId ?>" <?= isset($selectedWcSet[$wcId]) ? 'selected' : '' ?>>
                                            <?= htmlspecialchars(formatWorkcenterLabel($wc), ENT_QUOTES, 'UTF-8') ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="col-md-6 mb-3">
                                <div class="cmp-lock-box">
                                    <div class="d-flex justify-content-between align-items-center mb-2">
                                        <span class="font-weight-bold text-secondary">
                                            <i class="fas fa-database mr-1"></i> Database Lama (<code>koneksi3lama.php</code>)
                                        </span>
                                        <span class="badge badge-secondary">
                                            <i class="fas fa-lock mr-1"></i> Terkunci
                                        </span>
                                    </div>
                                    <div class="form-row">
                                        <div class="col-sm-6 mb-2 mb-sm-0">
                                            <label class="small text-muted mb-1">Startdate Dari (Terkunci)</label>
                                            <input type="date" class="form-control form-control-sm" value="<?= COMPARE_LAMA_START_DATE ?>" readonly disabled>
                                        </div>
                                        <div class="col-sm-6">
                                            <label class="small text-muted mb-1">Startdate Sampai (Terkunci)</label>
                                            <input type="date" class="form-control form-control-sm" value="<?= COMPARE_LAMA_END_DATE ?>" readonly disabled>
                                        </div>
                                    </div>
                                    <small class="form-text text-muted mt-1 mb-0">
                                        Host: <code>103.93.129.3</code> &bull; Filter kaku <code>10/12/2026</code> s.d. <code>18/12/2026</code> pada <code>pdproductionrtg.startdate</code>.
                                    </small>
                                </div>
                            </div>

                            <div class="col-md-6 mb-3">
                                <div class="cmp-lock-box" style="background-color:#f0fdf4; border-color:#bbf7d0;">
                                    <div class="d-flex justify-content-between align-items-center flex-wrap mb-2" style="gap:.3rem;">
                                        <span class="font-weight-bold text-success">
                                            <i class="fas fa-server mr-1"></i> Database Baru (<code>koneksi3.php</code>)
                                        </span>
                                        <div class="btn-group btn-group-xs">
                                            <button type="button" class="btn btn-outline-success btn-xs btn-date-preset" data-start="2026-12-10" data-end="2026-12-18">
                                                10–18 Des
                                            </button>
                                            <button type="button" class="btn btn-outline-success btn-xs btn-date-preset" data-start="2026-12-10" data-end="<?= htmlspecialchars($todayYmd, ENT_QUOTES, 'UTF-8') ?>">
                                                10 Des – Hari Ini
                                            </button>
                                        </div>
                                    </div>
                                    <div class="form-row">
                                        <div class="col-sm-6 mb-2 mb-sm-0">
                                            <label for="baru_start" class="small text-muted mb-1">Startdate Dari (Dinamis)</label>
                                            <input type="date" id="baru_start" name="baru_start" class="form-control form-control-sm" value="<?= htmlspecialchars($baruStart, ENT_QUOTES, 'UTF-8') ?>" required>
                                        </div>
                                        <div class="col-sm-6">
                                            <label for="baru_end" class="small text-muted mb-1">Startdate Sampai (Dinamis)</label>
                                            <input type="date" id="baru_end" name="baru_end" class="form-control form-control-sm" value="<?= htmlspecialchars($baruEnd, ENT_QUOTES, 'UTF-8') ?>" required>
                                        </div>
                                    </div>
                                    <small class="form-text text-muted mt-1 mb-0">
                                        Host: <code>sumtex-erp.com</code> &bull; Inklusif penuh hingga pukul 23:59:59 (routing <code>enddate NULL</code> tetap masuk).
                                    </small>
                                </div>
                            </div>
                        </div>

                        <div class="d-flex flex-wrap align-items-center justify-content-between" style="gap:.5rem;">
                            <div class="d-flex flex-wrap align-items-center" style="gap:.4rem;">
                                <button type="submit" id="btnRunCompare" class="btn btn-sm bg-<?= htmlspecialchars($themeColor, ENT_QUOTES, 'UTF-8') ?> cmp-theme-btn">
                                    <i class="fas fa-exchange-alt mr-1"></i> Bandingkan Data
                                </button>
                                <a href="index.php" class="btn btn-secondary btn-sm">
                                    <i class="fas fa-sync-alt mr-1"></i> Reset
                                </a>
                            </div>
                            <?php if ($submitted && $queryError === null): ?>
                                <small class="text-muted">
                                    <i class="fas fa-stopwatch mr-1"></i>
                                    Query DB Lama: <strong><?= number_format($timings['lama'], 1) ?> ms</strong> (<?= number_format($counts['total_rtg_lama']) ?> rtg)
                                    &bull; DB Baru (u/ CP Lama): <strong><?= number_format($timings['baru'], 1) ?> ms</strong> (<?= number_format($counts['total_rtg_baru_matched_cps']) ?> rtg)
                                    &bull; Posisi Baru: <strong><?= number_format($timings['posisi'] ?? 0.0, 1) ?> ms</strong>
                                </small>
                            <?php endif; ?>
                        </div>
                    </form>
                </div>
            </div>

            <?php if ($queryError !== null): ?>
                <div class="alert alert-danger shadow-sm">
                    <i class="fas fa-exclamation-triangle mr-1"></i>
                    <?= htmlspecialchars($queryError, ENT_QUOTES, 'UTF-8') ?>
                </div>
            <?php endif; ?>

            <?php if (!$submitted && $queryError === null): ?>
                <div class="alert alert-info shadow-sm">
                    <i class="fas fa-info-circle mr-1"></i>
                    Pilih <strong>Workcenter</strong> dan rentang tanggal <strong>Database Baru</strong>, lalu klik <strong>Bandingkan Data</strong> untuk melihat daftar <code>prdnmbr</code> dan selisih routing antara DB Lama dan DB Baru.
                </div>
            <?php endif; ?>

            <?php if ($submitted && $queryError === null): ?>
                <div class="row">
                    <div class="col-md-4 col-sm-12">
                        <div class="info-box shadow-sm cmp-kpi-card active-filter" data-filter-mode="">
                            <span class="info-box-icon bg-primary"><i class="fas fa-layer-group"></i></span>
                            <div class="info-box-content">
                                <span class="info-box-text font-weight-bold">HARUS DI INPUT ULANG DI PROINT BARU</span>
                                <span class="info-box-number">
                                    <?= number_format($counts['harus_rtg']) ?> <small class="font-weight-normal text-muted">ROUTING</small>
                                    <span class="font-weight-normal text-muted mx-1" style="font-size:.85rem;">dari</span>
                                    <?= number_format($counts['harus_cp']) ?> <small class="font-weight-normal text-muted">CP</small>
                                </span>
                                <span class="small text-muted">
                                    Patokan seluruh data DB Lama (10–18 Des 2026)
                                </span>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4 col-sm-12">
                        <div class="info-box shadow-sm cmp-kpi-card" data-filter-mode="<?= COMPARE_FILTER_SUDAH_INPUT ?>">
                            <span class="info-box-icon bg-success"><i class="fas fa-check-double"></i></span>
                            <div class="info-box-content">
                                <span class="info-box-text font-weight-bold">SUDAH DI INPUT ULANG DI PROINT BARU</span>
                                <span class="info-box-number">
                                    <?= number_format($counts['sudah_rtg']) ?> <small class="font-weight-normal text-muted">ROUTING</small>
                                    <span class="font-weight-normal text-muted mx-1" style="font-size:.85rem;">dari</span>
                                    <?= number_format($counts['sudah_cp']) ?> <small class="font-weight-normal text-muted">CP</small>
                                </span>
                                <span class="small text-muted">
                                    Baru &ge; Lama (<?= number_format($counts['identik_cp']) ?> identik &bull; aktual Baru: <?= number_format($counts['sudah_baru_actual_rtg']) ?> rtg)
                                </span>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4 col-sm-12">
                        <div class="info-box shadow-sm cmp-kpi-card" data-filter-mode="<?= COMPARE_FILTER_BELUM_INPUT ?>">
                            <span class="info-box-icon bg-danger"><i class="fas fa-exclamation-circle"></i></span>
                            <div class="info-box-content">
                                <span class="info-box-text font-weight-bold">BELUM DI INPUT ULANG DI PROINT BARU</span>
                                <span class="info-box-number">
                                    <?= number_format($counts['belum_rtg']) ?> <small class="font-weight-normal text-muted">ROUTING</small>
                                    <span class="font-weight-normal text-muted mx-1" style="font-size:.85rem;">dari</span>
                                    <?= number_format($counts['belum_cp']) ?> <small class="font-weight-normal text-muted">CP</small>
                                </span>
                                <span class="small text-muted">
                                    <?= number_format($counts['belum_sebagian_cp']) ?> CP kurang sebagian (kurang <?= number_format($counts['belum_sebagian_kurang_rtg']) ?> rtg) &bull; <?= number_format($counts['belum_nol_cp']) ?> CP 0 rtg (<?= number_format($counts['belum_nol_rtg']) ?> rtg)
                                </span>
                            </div>
                        </div>
                    </div>
                </div>

                <?php if (!empty($belumByRtgName) || !empty($bebanByPosisi)): ?>
                    <div class="card card-secondary card-outline shadow-sm mb-3">
                        <div class="card-header bg-light pt-2 pb-0 px-3 d-flex flex-wrap align-items-end justify-content-between" style="gap:.5rem;">
                            <ul class="nav nav-tabs border-bottom-0" id="detailBreakdownTabs" role="tablist">
                                <li class="nav-item">
                                    <a class="nav-link active font-weight-bold" id="tab-rtg-lama-link" data-toggle="tab" href="#tabRtgLama" role="tab" aria-controls="tabRtgLama" aria-selected="true">
                                        <i class="fas fa-sitemap mr-1 text-danger"></i>
                                        Rincian Routing DB Lama
                                        <span class="badge badge-danger ml-1"><?= number_format(count($belumByRtgName)) ?> Jenis</span>
                                        <span class="badge badge-light border ml-1"><?= number_format($counts['belum_rtg']) ?> Rtg</span>
                                    </a>
                                </li>
                                <li class="nav-item">
                                    <a class="nav-link font-weight-bold" id="tab-beban-posisi-link" data-toggle="tab" href="#tabBebanPosisi" role="tab" aria-controls="tabBebanPosisi" aria-selected="false">
                                        <i class="fas fa-map-marker-alt mr-1 text-info"></i>
                                        Beban Posisi CP Saat Ini (DB Baru)
                                        <span class="badge badge-info ml-1"><?= number_format(count($bebanByPosisi)) ?> Posisi</span>
                                        <span class="badge badge-light border ml-1"><?= number_format($counts['belum_cp']) ?> CP</span>
                                    </a>
                                </li>
                            </ul>
                            <div class="pb-1">
                                <button type="button" class="btn btn-tool" data-card-widget="collapse" title="Tampilkan / Sembunyikan">
                                    <i class="fas fa-minus"></i>
                                </button>
                            </div>
                        </div>
                        <div class="card-body p-2">
                            <div class="tab-content" id="detailBreakdownTabContent">
                                <div class="tab-pane fade show active" id="tabRtgLama" role="tabpanel" aria-labelledby="tab-rtg-lama-link">
                                    <?php if (!empty($belumByRtgName)): ?>
                                        <div class="d-flex flex-wrap align-items-center justify-content-between mb-2" style="gap:.5rem;">
                                            <div class="small text-muted">
                                                <i class="fas fa-sitemap mr-1 text-danger"></i>
                                                Rincian per Routing pada CP <code>BELUM DI INPUT ULANG</code> di Proint Baru
                                            </div>
                                            <div class="d-flex flex-wrap align-items-center" style="gap:.4rem;">
                                                <input
                                                    type="text"
                                                    id="rtgSubcardSearch"
                                                    class="form-control form-control-sm"
                                                    style="width:180px; height:calc(1.65rem + 2px); font-size:.78rem;"
                                                    placeholder="Cari nama routing...">
                                                <div class="btn-group btn-group-xs" role="group" aria-label="Urutan routing">
                                                    <button type="button" id="btnSortRtgCount" class="btn btn-danger btn-xs active" title="Urutkan jumlah terbanyak">
                                                        <i class="fas fa-sort-amount-down mr-1"></i> Terbanyak
                                                    </button>
                                                    <button type="button" id="btnSortRtgAlpha" class="btn btn-outline-secondary btn-xs" title="Urutkan abjad A-Z">
                                                        <i class="fas fa-sort-alpha-down mr-1"></i> A–Z
                                                    </button>
                                                </div>
                                                <button type="button" id="btnToggleSubcardExpand" class="btn btn-outline-primary btn-xs" aria-pressed="false" title="Tampilkan semua sub-card tanpa scroll">
                                                    <i class="fas fa-expand-alt mr-1"></i> Tampilkan Penuh
                                                </button>
                                                <button type="button" id="btnClearRtgFilter" class="btn btn-outline-dark btn-xs d-none">
                                                    <i class="fas fa-times mr-1"></i> Reset Routing
                                                </button>
                                            </div>
                                        </div>
                                        <div class="cmp-export-bar d-flex flex-wrap align-items-center justify-content-between" style="gap:.4rem;">
                                            <span class="small text-muted">
                                                <i class="fas fa-check-square mr-1 text-primary"></i>
                                                Centang beberapa routing untuk export <strong>1 Sheet = 1 Routing</strong>
                                                (<strong id="checkedRtgCountLabel">0</strong> dipilih)
                                            </span>
                                            <div class="d-flex flex-wrap align-items-center" style="gap:.35rem;">
                                                <button type="button" id="btnCheckVisibleRtg" class="btn btn-outline-primary btn-xs">
                                                    <i class="fas fa-check-double mr-1"></i> Pilih Semua Terlihat
                                                </button>
                                                <button type="button" id="btnUncheckAllRtg" class="btn btn-outline-secondary btn-xs" disabled>
                                                    <i class="fas fa-eraser mr-1"></i> Bersihkan
                                                </button>
                                                <button type="button" id="btnExportMultiRouting" class="btn btn-success btn-xs shadow-sm" disabled>
                                                    <i class="fas fa-file-excel mr-1"></i> Export Per Routing (<span id="checkedRtgCountBadge">0</span>)
                                                </button>
                                            </div>
                                        </div>
                                        <div id="activeRtgBanner" class="alert alert-danger py-1 px-2 mb-2 small d-none">
                                            <div class="d-flex justify-content-between align-items-center flex-wrap" style="gap:.4rem;">
                                                <span>
                                                    <i class="fas fa-filter mr-1"></i>
                                                    Menampilkan CP <strong>BELUM DI INPUT ULANG</strong> yang mengandung routing: <strong id="activeRtgBannerName"></strong>
                                                </span>
                                                <button type="button" id="btnBannerClearRtg" class="btn btn-xs btn-light text-danger font-weight-bold">Tampilkan Semua</button>
                                            </div>
                                        </div>
                                        <div id="rtgSubcardScroll" class="cmp-subcard-scroll">
                                            <div id="rtgSubcardGrid" class="cmp-subcard-grid">
                                                <?php foreach ($belumByRtgName as $rtgItem): ?>
                                                    <?php
                                                    $rtgNameStr = (string) $rtgItem['rtgname'];
                                                    $rtgCount = (int) $rtgItem['rtg_count'];
                                                    $cpCount = (int) $rtgItem['cp_count'];
                                                    $sebRtg = (int) $rtgItem['belum_sebagian_rtg'];
                                                    $nolRtg = (int) $rtgItem['belum_nol_rtg'];
                                                    ?>
                                                    <div
                                                        class="cmp-rtg-subcard"
                                                        role="button"
                                                        tabindex="0"
                                                        title="Klik kartu untuk filter tabel ke <?= htmlspecialchars($rtgNameStr, ENT_QUOTES, 'UTF-8') ?> | Centang kotak di kanan untuk export per routing (Kurang sebagian: <?= $sebRtg ?> rtg | 0 di Baru: <?= $nolRtg ?> rtg)"
                                                        data-rtgname="<?= htmlspecialchars($rtgNameStr, ENT_QUOTES, 'UTF-8') ?>"
                                                        data-rtgname-lc="<?= htmlspecialchars(strtolower($rtgNameStr), ENT_QUOTES, 'UTF-8') ?>"
                                                        data-count="<?= $rtgCount ?>"
                                                        data-cp-count="<?= $cpCount ?>">
                                                        <div class="cmp-rtg-header-row">
                                                            <div class="cmp-rtg-name"><?= htmlspecialchars($rtgNameStr, ENT_QUOTES, 'UTF-8') ?></div>
                                                            <label class="cmp-subcard-chk-wrap" title="Pilih <?= htmlspecialchars($rtgNameStr, ENT_QUOTES, 'UTF-8') ?> untuk Export Per Routing">
                                                                <input
                                                                    type="checkbox"
                                                                    class="cmp-subcard-chk"
                                                                    value="<?= htmlspecialchars($rtgNameStr, ENT_QUOTES, 'UTF-8') ?>"
                                                                    aria-label="Pilih <?= htmlspecialchars($rtgNameStr, ENT_QUOTES, 'UTF-8') ?> untuk export">
                                                            </label>
                                                        </div>
                                                        <div class="cmp-rtg-metrics">
                                                            <span><strong class="text-danger"><?= number_format($rtgCount) ?></strong> <small class="text-muted">Rtg</small></span>
                                                            <span class="badge badge-light border"><?= number_format($cpCount) ?> CP</span>
                                                        </div>
                                                    </div>
                                                <?php endforeach; ?>
                                            </div>
                                            <div id="rtgSubcardEmpty" class="text-center text-muted small py-3 d-none">
                                                Tidak ada nama routing yang cocok dengan pencarian.
                                            </div>
                                        </div>
                                    <?php else: ?>
                                        <div class="text-center text-muted small py-3">
                                            Tidak ada rincian routing yang belum diinput ulang.
                                        </div>
                                    <?php endif; ?>
                                </div>

                                <div class="tab-pane fade" id="tabBebanPosisi" role="tabpanel" aria-labelledby="tab-beban-posisi-link">
                                    <?php if (!empty($bebanByPosisi)): ?>
                                        <div class="d-flex flex-wrap align-items-center justify-content-between mb-2" style="gap:.5rem;">
                                            <div class="small text-muted">
                                                <i class="fas fa-map-marker-alt mr-1 text-info"></i>
                                                Beban <strong>Posisi CP Saat Ini di DB Baru</strong> (<code>MAX(rtgseq WHERE prdqty &gt; 0) + 1</code>) untuk CP <code>BELUM DI INPUT ULANG</code>
                                            </div>
                                            <div class="d-flex flex-wrap align-items-center" style="gap:.4rem;">
                                                <input
                                                    type="text"
                                                    id="posisiSubcardSearch"
                                                    class="form-control form-control-sm"
                                                    style="width:185px; height:calc(1.65rem + 2px); font-size:.78rem;"
                                                    placeholder="Cari posisi CP...">
                                                <div class="btn-group btn-group-xs" role="group" aria-label="Urutan posisi">
                                                    <button type="button" id="btnSortPosCount" class="btn btn-info btn-xs active" title="Urutkan beban CP terbanyak">
                                                        <i class="fas fa-sort-amount-down mr-1"></i> Terbanyak CP
                                                    </button>
                                                    <button type="button" id="btnSortPosAlpha" class="btn btn-outline-secondary btn-xs" title="Urutkan abjad A-Z">
                                                        <i class="fas fa-sort-alpha-down mr-1"></i> A–Z
                                                    </button>
                                                </div>
                                                <button type="button" id="btnTogglePosisiExpand" class="btn btn-outline-primary btn-xs" aria-pressed="false" title="Tampilkan semua kartu posisi tanpa scroll">
                                                    <i class="fas fa-expand-alt mr-1"></i> Tampilkan Penuh
                                                </button>
                                                <button type="button" id="btnClearPosFilter" class="btn btn-outline-dark btn-xs d-none">
                                                    <i class="fas fa-times mr-1"></i> Reset Posisi
                                                </button>
                                            </div>
                                        </div>
                                        <div class="cmp-export-bar d-flex flex-wrap align-items-center justify-content-between" style="gap:.4rem;">
                                            <span class="small text-muted">
                                                <i class="fas fa-check-square mr-1 text-info"></i>
                                                Centang beberapa posisi untuk export <strong>1 Sheet = 1 Posisi CP</strong>
                                                (<strong id="checkedPosCountLabel">0</strong> dipilih)
                                            </span>
                                            <div class="d-flex flex-wrap align-items-center" style="gap:.35rem;">
                                                <button type="button" id="btnCheckVisiblePos" class="btn btn-outline-info btn-xs">
                                                    <i class="fas fa-check-double mr-1"></i> Pilih Semua Terlihat
                                                </button>
                                                <button type="button" id="btnUncheckAllPos" class="btn btn-outline-secondary btn-xs" disabled>
                                                    <i class="fas fa-eraser mr-1"></i> Bersihkan
                                                </button>
                                                <button type="button" id="btnExportMultiPosisi" class="btn btn-success btn-xs shadow-sm" disabled>
                                                    <i class="fas fa-file-excel mr-1"></i> Export Per Posisi (<span id="checkedPosCountBadge">0</span>)
                                                </button>
                                            </div>
                                        </div>
                                        <div id="activePosisiBanner" class="alert alert-info py-1 px-2 mb-2 small d-none">
                                            <div class="d-flex justify-content-between align-items-center flex-wrap" style="gap:.4rem;">
                                                <span>
                                                    <i class="fas fa-filter mr-1"></i>
                                                    Menampilkan CP <strong>BELUM DI INPUT ULANG</strong> dengan posisi saat ini di DB Baru: <strong id="activePosisiBannerName"></strong>
                                                </span>
                                                <button type="button" id="btnBannerClearPos" class="btn btn-xs btn-light text-info font-weight-bold">Tampilkan Semua</button>
                                            </div>
                                        </div>
                                        <div id="posSubcardScroll" class="cmp-subcard-scroll">
                                            <div id="posSubcardGrid" class="cmp-subcard-grid">
                                                <?php foreach ($bebanByPosisi as $posItem): ?>
                                                    <?php
                                                    $posNameStr = (string) $posItem['posisi_name'];
                                                    $posCpCount = (int) $posItem['cp_count'];
                                                    $posKurangRtg = (int) $posItem['total_kurang_rtg'];
                                                    $inProgCp = (int) $posItem['in_progress_cp'];
                                                    $belumStartCp = (int) $posItem['belum_start_cp'];
                                                    $atLastCp = (int) $posItem['at_last_cp'];
                                                    $notInBaruCp = (int) $posItem['not_in_baru_cp'];

                                                    $stateNotes = [];
                                                    if ($inProgCp > 0 && ($belumStartCp > 0 || $atLastCp > 0 || $notInBaruCp > 0)) {
                                                        $stateNotes[] = 'Proses: ' . number_format($inProgCp);
                                                    }
                                                    if ($belumStartCp > 0) {
                                                        $stateNotes[] = 'Belum start: ' . number_format($belumStartCp);
                                                    }
                                                    if ($atLastCp > 0) {
                                                        $stateNotes[] = 'Selesai: ' . number_format($atLastCp);
                                                    }
                                                    if ($notInBaruCp > 0) {
                                                        $stateNotes[] = '0 CP Baru: ' . number_format($notInBaruCp);
                                                    }
                                                    $tooltipDetail = 'Klik kartu untuk filter tabel ke ' . $posNameStr
                                                        . ' | Berjalan: ' . $inProgCp . ' CP, Belum start: ' . $belumStartCp
                                                        . ' CP, Selesai: ' . $atLastCp . ' CP, Belum di Baru: ' . $notInBaruCp . ' CP';
                                                    ?>
                                                    <div
                                                        class="cmp-pos-subcard"
                                                        role="button"
                                                        tabindex="0"
                                                        title="<?= htmlspecialchars($tooltipDetail, ENT_QUOTES, 'UTF-8') ?>"
                                                        data-posisi="<?= htmlspecialchars($posNameStr, ENT_QUOTES, 'UTF-8') ?>"
                                                        data-posisi-lc="<?= htmlspecialchars(strtolower($posNameStr), ENT_QUOTES, 'UTF-8') ?>"
                                                        data-cp-count="<?= $posCpCount ?>"
                                                        data-kurang-rtg="<?= $posKurangRtg ?>">
                                                        <div class="cmp-rtg-header-row">
                                                            <div class="cmp-rtg-name"><?= htmlspecialchars($posNameStr, ENT_QUOTES, 'UTF-8') ?></div>
                                                            <label class="cmp-subcard-chk-wrap" title="Pilih <?= htmlspecialchars($posNameStr, ENT_QUOTES, 'UTF-8') ?> untuk Export Per Posisi">
                                                                <input
                                                                    type="checkbox"
                                                                    class="cmp-pos-chk"
                                                                    value="<?= htmlspecialchars($posNameStr, ENT_QUOTES, 'UTF-8') ?>"
                                                                    aria-label="Pilih <?= htmlspecialchars($posNameStr, ENT_QUOTES, 'UTF-8') ?> untuk export">
                                                            </label>
                                                        </div>
                                                        <div class="cmp-rtg-metrics">
                                                            <span><strong class="text-info"><?= number_format($posCpCount) ?></strong> <small class="text-muted">CP</small></span>
                                                            <span class="badge badge-light border">Kurang <?= number_format($posKurangRtg) ?> Rtg</span>
                                                        </div>
                                                        <?php if (!empty($stateNotes)): ?>
                                                            <div class="cmp-pos-meta"><?= htmlspecialchars(implode(' · ', $stateNotes), ENT_QUOTES, 'UTF-8') ?></div>
                                                        <?php endif; ?>
                                                    </div>
                                                <?php endforeach; ?>
                                            </div>
                                            <div id="posSubcardEmpty" class="text-center text-muted small py-3 d-none">
                                                Tidak ada posisi CP yang cocok dengan pencarian.
                                            </div>
                                        </div>
                                    <?php else: ?>
                                        <div class="text-center text-muted small py-3">
                                            Tidak ada beban posisi CP pada kelompok <code>BELUM DI INPUT ULANG</code>.
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>

                <div class="card shadow-sm">
                    <div class="card-header bg-<?= htmlspecialchars($themeColor, ENT_QUOTES, 'UTF-8') ?> text-white d-flex justify-content-between align-items-center flex-wrap" style="gap:.5rem;">
                        <h3 class="card-title mb-0">
                            <i class="fas fa-table mr-1"></i>
                            Daftar CP Patokan DB Lama (<span id="visibleRowCount"><?= number_format(count($summaryRows)) ?></span> data)
                        </h3>
                        <div class="card-tools ml-auto d-flex flex-wrap align-items-center" style="gap: .4rem;">
                            <select id="statusFilterSelect" class="form-control form-control-sm" style="width: auto; min-width: 245px;">
                                <option value="">Semua Patokan DB Lama (<?= number_format($counts['harus_cp']) ?> CP)</option>
                                <?php foreach (getCompareFilterOptions() as $fCode => $fLabel): ?>
                                    <option value="<?= htmlspecialchars($fCode, ENT_QUOTES, 'UTF-8') ?>">
                                        <?= htmlspecialchars($fLabel, ENT_QUOTES, 'UTF-8') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <?php if (!empty($summaryRows)): ?>
                                <button type="button" id="btnExportExcel" class="btn btn-success btn-sm shadow-sm">
                                    <i class="fas fa-file-excel mr-1"></i> Export Excel (.xlsx)
                                    <span id="exportScopeBadge" class="badge badge-light ml-1">Semua</span>
                                </button>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="card-body">
                        <?php if (!empty($summaryRows)): ?>
                            <div class="table-responsive">
                                <table id="compareTable" class="table table-bordered table-sm">
                                    <thead class="thead-dark">
                                        <tr class="text-center align-middle">
                                            <th style="width: 45px;">No</th>
                                            <th>No. CP (prdnmbr)</th>
                                            <th>Workcenter</th>
                                            <th>Prod Code</th>
                                            <th>Prod Name</th>
                                            <th>Rtg Lama</th>
                                            <th>Rtg Baru</th>
                                            <th>Selisih Kurang</th>
                                            <th>Startdate (Lama | Baru)</th>
                                            <th>Posisi Saat Ini (Baru)</th>
                                            <th>Next Routing (Baru)</th>
                                            <th>Status</th>
                                            <th style="width: 90px;">Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($summaryRows as $idx => $row): ?>
                                            <?php
                                            $status = (string) $row['status'];
                                            $statusMeta = getCompareStatusMeta($status);
                                            $kurangRtg = (int) ($row['kurang_rtg'] ?? 0);
                                            $lebihRtg = (int) ($row['lebih_rtg'] ?? 0);
                                            $posState = (string) ($row['pos_state'] ?? 'NOT_IN_BARU');
                                            $posGroupLabel = (string) ($row['pos_group_label'] ?? '');
                                            $posisiSaatIni = (string) ($row['posisi_saat_ini'] ?? '');
                                            $nextRouting = (string) ($row['next_routing'] ?? '');
                                            ?>
                                            <tr
                                                class="<?= htmlspecialchars($statusMeta['row_class'], ENT_QUOTES, 'UTF-8') ?>"
                                                data-status="<?= htmlspecialchars($status, ENT_QUOTES, 'UTF-8') ?>"
                                                data-rtgnames="<?= htmlspecialchars(implode('||', $row['belum_rtg_names'] ?? []), ENT_QUOTES, 'UTF-8') ?>"
                                                data-posisi="<?= htmlspecialchars($posGroupLabel, ENT_QUOTES, 'UTF-8') ?>">
                                                <td class="text-center align-middle"><?= $idx + 1 ?></td>
                                                <td class="align-middle text-monospace font-weight-bold"><?= htmlspecialchars((string) $row['prdnmbr'], ENT_QUOTES, 'UTF-8') ?></td>
                                                <td class="align-middle small"><?= htmlspecialchars((string) $row['workcenter_display'], ENT_QUOTES, 'UTF-8') ?></td>
                                                <td class="align-middle text-monospace small"><?= htmlspecialchars((string) $row['prodcode'], ENT_QUOTES, 'UTF-8') ?></td>
                                                <td class="align-middle small"><?= htmlspecialchars((string) $row['prodname'], ENT_QUOTES, 'UTF-8') ?></td>
                                                <td class="text-center align-middle font-weight-bold" data-order="<?= (int) $row['rtg_count_lama'] ?>">
                                                    <span class="badge badge-secondary px-2 py-1"><?= (int) $row['rtg_count_lama'] ?></span>
                                                </td>
                                                <td class="text-center align-middle font-weight-bold" data-order="<?= (int) $row['rtg_count_baru'] ?>">
                                                    <span class="badge badge-primary px-2 py-1"><?= (int) $row['rtg_count_baru'] ?></span>
                                                </td>
                                                <td class="text-center align-middle font-weight-bold" data-order="<?= $kurangRtg ?>">
                                                    <?php if ($kurangRtg > 0): ?>
                                                        <span class="badge <?= $status === COMPARE_STATUS_BELUM_NOL ? 'badge-danger' : 'badge-warning' ?> px-2 py-1"><?= $kurangRtg ?></span>
                                                    <?php else: ?>
                                                        <span class="text-muted">0</span>
                                                    <?php endif; ?>
                                                    <?php if ($lebihRtg > 0): ?>
                                                        <div class="small text-success">+<?= $lebihRtg ?> lebih</div>
                                                    <?php endif; ?>
                                                </td>
                                                <td class="align-middle small text-nowrap">
                                                    <div><span class="text-muted">L:</span> <?= htmlspecialchars((string) $row['period_lama'], ENT_QUOTES, 'UTF-8') ?></div>
                                                    <div><span class="text-muted">B:</span> <?= htmlspecialchars((string) $row['period_baru'], ENT_QUOTES, 'UTF-8') ?></div>
                                                </td>
                                                <td class="align-middle small">
                                                    <?php if ($posState === 'IN_PROGRESS'): ?>
                                                        <strong class="text-info"><?= htmlspecialchars($posisiSaatIni, ENT_QUOTES, 'UTF-8') ?></strong>
                                                    <?php elseif ($posState === 'BELUM_START'): ?>
                                                        <strong class="text-warning text-dark"><?= htmlspecialchars($posisiSaatIni, ENT_QUOTES, 'UTF-8') ?></strong>
                                                        <div><span class="badge badge-warning">Belum Start (0 output)</span></div>
                                                    <?php elseif ($posState === 'AT_LAST_STEP'): ?>
                                                        <span class="text-success font-weight-bold"><?= htmlspecialchars($posGroupLabel, ENT_QUOTES, 'UTF-8') ?></span>
                                                        <div><span class="badge badge-success">Selesai</span></div>
                                                    <?php elseif ($posState === 'NO_PLANNED_RTG'): ?>
                                                        <span class="text-muted font-italic"><?= htmlspecialchars($posGroupLabel, ENT_QUOTES, 'UTF-8') ?></span>
                                                    <?php else: ?>
                                                        <span class="text-danger font-italic"><?= htmlspecialchars($posGroupLabel, ENT_QUOTES, 'UTF-8') ?></span>
                                                    <?php endif; ?>
                                                </td>
                                                <td class="align-middle small">
                                                    <?php if ($posState === 'IN_PROGRESS' && $nextRouting === ''): ?>
                                                        <span class="text-muted">- (Akhir)</span>
                                                    <?php elseif ($nextRouting !== ''): ?>
                                                        <?= htmlspecialchars($nextRouting, ENT_QUOTES, 'UTF-8') ?>
                                                    <?php else: ?>
                                                        <span class="text-muted">-</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td class="text-center align-middle">
                                                    <span class="badge <?= htmlspecialchars($statusMeta['badge_class'], ENT_QUOTES, 'UTF-8') ?>">
                                                        <?= htmlspecialchars($statusMeta['label'], ENT_QUOTES, 'UTF-8') ?>
                                                    </span>
                                                    <div class="small text-muted mt-1"><?= htmlspecialchars((string) ($row['sub_note'] ?? ''), ENT_QUOTES, 'UTF-8') ?></div>
                                                </td>
                                                <td class="text-center align-middle">
                                                    <button
                                                        type="button"
                                                        class="btn btn-xs btn-outline-dark btn-detail-cp"
                                                        data-prdnmbr="<?= htmlspecialchars((string) $row['prdnmbr'], ENT_QUOTES, 'UTF-8') ?>">
                                                        <i class="fas fa-search-plus mr-1"></i> Detail
                                                    </button>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php else: ?>
                            <div class="alert alert-warning mb-0">
                                <i class="fas fa-info-circle mr-1"></i>
                                Tidak ada data <code>prdnmbr</code> ditemukan pada DB Lama untuk workcenter yang dipilih.
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Modal Detail Routing prdnmbr -->
<div class="modal fade" id="cpDetailModal" tabindex="-1" role="dialog" aria-labelledby="cpDetailModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable" role="document">
        <div class="modal-content">
            <div class="modal-header bg-dark text-white">
                <h5 class="modal-title" id="cpDetailModalTitle">
                    <i class="fas fa-project-diagram mr-1"></i>
                    Detail Routing <span id="modalPrdnmbrLabel" class="text-monospace"></span>
                    <span id="modalStatusBadge" class="badge ml-2"></span>
                </h5>
                <button type="button" class="close text-white" data-dismiss="modal" aria-label="Tutup">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <div id="modalLoading" class="text-center py-5 d-none">
                    <i class="fas fa-spinner fa-spin fa-2x text-primary mb-2"></i>
                    <div class="text-muted">Mengambil detail routing dari DB Lama &amp; DB Baru...</div>
                </div>

                <div id="modalError" class="alert alert-danger d-none mb-0"></div>

                <div id="modalContent" class="d-none">
                    <div class="row mb-3">
                        <div class="col-md-6 mb-2 mb-md-0">
                            <div class="card border-secondary mb-0 h-100">
                                <div class="card-header bg-light py-2 font-weight-bold">
                                    <i class="fas fa-database mr-1 text-secondary"></i> Header DB Lama
                                    <small class="text-muted font-weight-normal">(Filter: <span id="lblLamaRange"></span>)</small>
                                </div>
                                <div class="card-body py-2 px-3 small" id="modalLamaMeta"></div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="card border-success mb-0 h-100">
                                <div class="card-header bg-light py-2 font-weight-bold">
                                    <i class="fas fa-server mr-1 text-success"></i> Header DB Baru
                                    <small class="text-muted font-weight-normal">(Filter: <span id="lblBaruRange"></span>)</small>
                                </div>
                                <div class="card-body py-2 px-3 small" id="modalBaruMeta"></div>
                            </div>
                        </div>
                    </div>

                    <ul class="nav nav-tabs" id="detailModalTabs" role="tablist">
                        <li class="nav-item">
                            <a class="nav-link active" id="tab-filtered-link" data-toggle="tab" href="#tabFiltered" role="tab">
                                <i class="fas fa-filter mr-1"></i> Sesuai Filter Tanggal
                                <span id="badgeTabFiltered" class="badge badge-primary ml-1">0</span>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" id="tab-all-link" data-toggle="tab" href="#tabAll" role="tab">
                                <i class="fas fa-list mr-1"></i> Seluruh Routing prdnmbr (Semua Tanggal &amp; Belum Start)
                                <span id="badgeTabAll" class="badge badge-secondary ml-1">0</span>
                            </a>
                        </li>
                    </ul>

                    <div class="tab-content border border-top-0 p-2 bg-white">
                        <div class="tab-pane fade show active" id="tabFiltered" role="tabpanel">
                            <div class="table-responsive" id="filteredCompareContainer"></div>
                        </div>
                        <div class="tab-pane fade" id="tabAll" role="tabpanel">
                            <div class="table-responsive" id="allCompareContainer"></div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer py-2">
                <button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal">Tutup</button>
            </div>
        </div>
    </div>
</div>

<?php include '../../../includes/footer.php'; ?>

<link rel="stylesheet" href="/gg_app/plugins/AdminLTE-3.2.0/plugins/datatables-bs4/css/dataTables.bootstrap4.min.css">
<link rel="stylesheet" href="/gg_app/plugins/AdminLTE-3.2.0/plugins/datatables-responsive/css/responsive.bootstrap4.min.css">
<link rel="stylesheet" href="/gg_app/plugins/AdminLTE-3.2.0/plugins/sweetalert2-theme-bootstrap-4/bootstrap-4.min.css">

<script src="/gg_app/plugins/AdminLTE-3.2.0/plugins/datatables/jquery.dataTables.min.js"></script>
<script src="/gg_app/plugins/AdminLTE-3.2.0/plugins/datatables-bs4/js/dataTables.bootstrap4.min.js"></script>
<script src="/gg_app/plugins/AdminLTE-3.2.0/plugins/datatables-responsive/js/dataTables.responsive.min.js"></script>
<script src="/gg_app/plugins/AdminLTE-3.2.0/plugins/datatables-responsive/js/responsive.bootstrap4.min.js"></script>
<script src="/gg_app/plugins/AdminLTE-3.2.0/plugins/sweetalert2/sweetalert2.all.min.js"></script>

<script>
$(function () {
    const activeWcIds = <?= json_encode(array_values($selectedWcIds)) ?>;
    const activeBaruStart = <?= json_encode($baruStart, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    const activeBaruEnd = <?= json_encode($baruEnd, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    const statusLabels = <?= json_encode(getCompareFilterOptions(), JSON_UNESCAPED_UNICODE) ?>;

    $('.select2-wc').select2({
        theme: 'bootstrap4',
        placeholder: 'Pilih 1 atau lebih Workcenter...',
        closeOnSelect: false,
        width: '100%'
    });

    $('#btnSelectAllWc').on('click', function () {
        const allVals = [];
        $('#workcenter_ids option').each(function () {
            allVals.push($(this).val());
        });
        $('#workcenter_ids').val(allVals).trigger('change');
    });

    $('#btnResetDefaultWc').on('click', function () {
        $('#workcenter_ids').val(['111']).trigger('change');
    });

    $('#btnClearWc').on('click', function () {
        $('#workcenter_ids').val([]).trigger('change');
    });

    $('.btn-date-preset').on('click', function () {
        $('#baru_start').val($(this).data('start'));
        $('#baru_end').val($(this).data('end'));
    });

    $('#compareFilterForm').on('submit', function () {
        const $btn = $('#btnRunCompare');
        setTimeout(function () {
            $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin mr-1"></i> Membandingkan...');
        }, 0);
    });

    function escapeHtml(value) {
        if (value === null || value === undefined) {
            return '';
        }
        return String(value)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function formatDisplayDate(ymd) {
        if (!ymd || ymd.length !== 10) {
            return ymd || '-';
        }
        const parts = ymd.split('-');
        return parts[2] + '/' + parts[1] + '/' + parts[0];
    }

    let currentStatusFilter = '';
    let currentRtgNameFilter = '';
    let currentPosisiFilter = '';

    if ($('#compareTable').length > 0) {
        $.fn.dataTable.ext.search.push(function (settings, data, dataIndex) {
            if (settings.nTable.id !== 'compareTable') {
                return true;
            }
            const $tr = $(settings.aoData[dataIndex].nTr);
            const status = $tr.attr('data-status') || '';

            if (currentStatusFilter === 'SUDAH_INPUT' && status !== 'SUDAH_INPUT') {
                return false;
            }
            if (currentStatusFilter === 'BELUM_INPUT' && status !== 'BELUM_SEBAGIAN' && status !== 'BELUM_NOL') {
                return false;
            }
            if (currentStatusFilter && currentStatusFilter !== 'SUDAH_INPUT' && currentStatusFilter !== 'BELUM_INPUT' && status !== currentStatusFilter) {
                return false;
            }
            if (currentRtgNameFilter) {
                if (status === 'SUDAH_INPUT') {
                    return false;
                }
                const rowRtgNames = ($tr.attr('data-rtgnames') || '').split('||');
                if (!rowRtgNames.includes(currentRtgNameFilter)) {
                    return false;
                }
            }
            if (currentPosisiFilter) {
                if (status === 'SUDAH_INPUT') {
                    return false;
                }
                const rowPosisi = $tr.attr('data-posisi') || '';
                if (rowPosisi !== currentPosisiFilter) {
                    return false;
                }
            }
            return true;
        });

        const dataTable = $('#compareTable').DataTable({
            responsive: false,
            autoWidth: false,
            pageLength: 25,
            lengthMenu: [[10, 25, 50, 100, 250, -1], [10, 25, 50, 100, 250, 'Semua']],
            order: [[1, 'asc']],
            columnDefs: [
                { orderable: false, searchable: false, targets: [0, 12] }
            ],
            language: {
                processing: 'Memproses...',
                lengthMenu: 'Tampilkan _MENU_ data per halaman',
                zeroRecords: 'Tidak ada data ditemukan',
                info: 'Menampilkan _START_ - _END_ dari _TOTAL_ data',
                infoEmpty: 'Tidak ada data tersedia',
                infoFiltered: '(disaring dari _MAX_ total data)',
                search: 'Cari:',
                paginate: {
                    first: 'Pertama',
                    last: 'Terakhir',
                    next: 'Selanjutnya',
                    previous: 'Sebelumnya'
                }
            }
        });

        function syncFilterUiBadges() {
            $('.cmp-kpi-card').removeClass('active-filter');
            $('.cmp-kpi-card[data-filter-mode="' + currentStatusFilter + '"]').addClass('active-filter');

            $('.cmp-rtg-subcard').removeClass('active-subcard');
            if (currentRtgNameFilter) {
                $('.cmp-rtg-subcard').filter(function () {
                    return $(this).attr('data-rtgname') === currentRtgNameFilter;
                }).addClass('active-subcard');
                $('#btnClearRtgFilter').removeClass('d-none');
                $('#activeRtgBannerName').text(currentRtgNameFilter);
                $('#activeRtgBanner').removeClass('d-none');
            } else {
                $('#btnClearRtgFilter').addClass('d-none');
                $('#activeRtgBanner').addClass('d-none');
            }

            $('.cmp-pos-subcard').removeClass('active-pos-subcard');
            if (currentPosisiFilter) {
                $('.cmp-pos-subcard').filter(function () {
                    return $(this).attr('data-posisi') === currentPosisiFilter;
                }).addClass('active-pos-subcard');
                $('#btnClearPosFilter').removeClass('d-none');
                $('#activePosisiBannerName').text(currentPosisiFilter);
                $('#activePosisiBanner').removeClass('d-none');
            } else {
                $('#btnClearPosFilter').addClass('d-none');
                $('#activePosisiBanner').addClass('d-none');
            }

            let badgeLabel = currentStatusFilter ? (statusLabels[currentStatusFilter] || currentStatusFilter) : 'Semua';
            if (currentRtgNameFilter && currentPosisiFilter) {
                badgeLabel = 'Routing: ' + currentRtgNameFilter + ' | Posisi: ' + currentPosisiFilter;
            } else if (currentRtgNameFilter) {
                badgeLabel = 'Routing: ' + currentRtgNameFilter;
            } else if (currentPosisiFilter) {
                badgeLabel = 'Posisi: ' + currentPosisiFilter;
            }
            $('#exportScopeBadge').text(badgeLabel);
        }

        function applyStatusFilter(filterCode, preserveSubFilter) {
            currentStatusFilter = filterCode || '';
            if (!preserveSubFilter || currentStatusFilter === 'SUDAH_INPUT' || currentStatusFilter === '') {
                currentRtgNameFilter = '';
                currentPosisiFilter = '';
            }
            $('#statusFilterSelect').val(currentStatusFilter);
            syncFilterUiBadges();
            dataTable.draw();
        }

        function applyRtgNameFilter(rtgName) {
            if (currentRtgNameFilter === rtgName) {
                currentRtgNameFilter = '';
            } else {
                currentRtgNameFilter = rtgName || '';
                if (currentRtgNameFilter) {
                    currentPosisiFilter = '';
                    if (currentStatusFilter === '' || currentStatusFilter === 'SUDAH_INPUT') {
                        currentStatusFilter = 'BELUM_INPUT';
                        $('#statusFilterSelect').val(currentStatusFilter);
                    }
                }
            }
            syncFilterUiBadges();
            dataTable.draw();
        }

        function applyPosisiFilter(posName) {
            if (currentPosisiFilter === posName) {
                currentPosisiFilter = '';
            } else {
                currentPosisiFilter = posName || '';
                if (currentPosisiFilter) {
                    currentRtgNameFilter = '';
                    if (currentStatusFilter === '' || currentStatusFilter === 'SUDAH_INPUT') {
                        currentStatusFilter = 'BELUM_INPUT';
                        $('#statusFilterSelect').val(currentStatusFilter);
                    }
                }
            }
            syncFilterUiBadges();
            dataTable.draw();
        }

        $('.cmp-kpi-card').on('click', function () {
            const clicked = String($(this).attr('data-filter-mode') || '');
            applyStatusFilter(clicked === currentStatusFilter && !currentRtgNameFilter && !currentPosisiFilter ? '' : clicked, false);
        });

        $('#statusFilterSelect').on('change', function () {
            const nextStatus = $(this).val();
            applyStatusFilter(nextStatus, nextStatus === 'BELUM_INPUT' || nextStatus === 'BELUM_SEBAGIAN' || nextStatus === 'BELUM_NOL');
        });

        $(document).on('click', '.cmp-rtg-subcard', function () {
            applyRtgNameFilter(String($(this).attr('data-rtgname') || ''));
        });

        $(document).on('keydown', '.cmp-rtg-subcard', function (e) {
            if (e.key === 'Enter' || e.key === ' ') {
                e.preventDefault();
                applyRtgNameFilter(String($(this).attr('data-rtgname') || ''));
            }
        });

        $('#btnClearRtgFilter, #btnBannerClearRtg').on('click', function () {
            currentRtgNameFilter = '';
            syncFilterUiBadges();
            dataTable.draw();
        });

        $(document).on('click', '.cmp-pos-subcard', function () {
            applyPosisiFilter(String($(this).attr('data-posisi') || ''));
        });

        $(document).on('keydown', '.cmp-pos-subcard', function (e) {
            if (e.key === 'Enter' || e.key === ' ') {
                e.preventDefault();
                applyPosisiFilter(String($(this).attr('data-posisi') || ''));
            }
        });

        $('#btnClearPosFilter, #btnBannerClearPos').on('click', function () {
            currentPosisiFilter = '';
            syncFilterUiBadges();
            dataTable.draw();
        });

        $('#rtgSubcardSearch').on('input', function () {
            const q = ($(this).val() || '').trim().toLowerCase();
            let visible = 0;
            $('#rtgSubcardGrid .cmp-rtg-subcard').each(function () {
                const nameLc = $(this).attr('data-rtgname-lc') || '';
                const matched = !q || nameLc.indexOf(q) !== -1;
                $(this).toggleClass('d-none', !matched);
                if (matched) {
                    visible++;
                }
            });
            $('#rtgSubcardEmpty').toggleClass('d-none', visible > 0);
        });

        function sortRtgSubcards(mode) {
            const $grid = $('#rtgSubcardGrid');
            const $cards = $grid.children('.cmp-rtg-subcard').get();
            $cards.sort(function (a, b) {
                if (mode === 'alpha') {
                    return ($(a).attr('data-rtgname') || '').localeCompare($(b).attr('data-rtgname') || '');
                }
                const diff = Number($(b).attr('data-count') || 0) - Number($(a).attr('data-count') || 0);
                if (diff !== 0) {
                    return diff;
                }
                return ($(a).attr('data-rtgname') || '').localeCompare($(b).attr('data-rtgname') || '');
            });
            $.each($cards, function (_, card) {
                $grid.append(card);
            });
            if (mode === 'alpha') {
                $('#btnSortRtgAlpha').addClass('btn-danger active').removeClass('btn-outline-secondary');
                $('#btnSortRtgCount').removeClass('btn-danger active').addClass('btn-outline-secondary');
            } else {
                $('#btnSortRtgCount').addClass('btn-danger active').removeClass('btn-outline-secondary');
                $('#btnSortRtgAlpha').removeClass('btn-danger active').addClass('btn-outline-secondary');
            }
        }

        $('#btnSortRtgCount').on('click', function () { sortRtgSubcards('count'); });
        $('#btnSortRtgAlpha').on('click', function () { sortRtgSubcards('alpha'); });

        $('#btnToggleSubcardExpand').on('click', function () {
            const $container = $('#rtgSubcardScroll');
            const expanded = !$container.hasClass('is-expanded');
            $container.toggleClass('is-expanded', expanded);
            $(this)
                .toggleClass('btn-primary', expanded)
                .toggleClass('btn-outline-primary', !expanded)
                .attr('aria-pressed', expanded ? 'true' : 'false')
                .html(expanded
                    ? '<i class="fas fa-compress-alt mr-1"></i> Mode Scroll'
                    : '<i class="fas fa-expand-alt mr-1"></i> Tampilkan Penuh');
        });

        function syncCheckedRtgState() {
            const checkedCount = $('#rtgSubcardGrid .cmp-subcard-chk:checked').length;
            $('#checkedRtgCountLabel').text(checkedCount);
            $('#checkedRtgCountBadge').text(checkedCount);
            $('#btnUncheckAllRtg, #btnExportMultiRouting').prop('disabled', checkedCount === 0);
        }

        $(document).on('click', '.cmp-subcard-chk-wrap, .cmp-subcard-chk', function (e) {
            e.stopPropagation();
        });

        $(document).on('change', '.cmp-subcard-chk', function () {
            $(this).closest('.cmp-rtg-subcard').toggleClass('is-checked', this.checked);
            syncCheckedRtgState();
        });

        $('#btnCheckVisibleRtg').on('click', function () {
            $('#rtgSubcardGrid .cmp-rtg-subcard:not(.d-none)').each(function () {
                $(this).addClass('is-checked').find('.cmp-subcard-chk').prop('checked', true);
            });
            syncCheckedRtgState();
        });

        $('#btnUncheckAllRtg').on('click', function () {
            $('#rtgSubcardGrid .cmp-rtg-subcard').removeClass('is-checked').find('.cmp-subcard-chk').prop('checked', false);
            syncCheckedRtgState();
        });

        $('#posisiSubcardSearch').on('input', function () {
            const q = ($(this).val() || '').trim().toLowerCase();
            let visible = 0;
            $('#posSubcardGrid .cmp-pos-subcard').each(function () {
                const posLc = $(this).attr('data-posisi-lc') || '';
                const matched = !q || posLc.indexOf(q) !== -1;
                $(this).toggleClass('d-none', !matched);
                if (matched) {
                    visible++;
                }
            });
            $('#posSubcardEmpty').toggleClass('d-none', visible > 0);
        });

        function sortPosSubcards(mode) {
            const $grid = $('#posSubcardGrid');
            const $cards = $grid.children('.cmp-pos-subcard').get();
            $cards.sort(function (a, b) {
                if (mode === 'alpha') {
                    return ($(a).attr('data-posisi') || '').localeCompare($(b).attr('data-posisi') || '');
                }
                const diffCp = Number($(b).attr('data-cp-count') || 0) - Number($(a).attr('data-cp-count') || 0);
                if (diffCp !== 0) {
                    return diffCp;
                }
                const diffKurang = Number($(b).attr('data-kurang-rtg') || 0) - Number($(a).attr('data-kurang-rtg') || 0);
                if (diffKurang !== 0) {
                    return diffKurang;
                }
                return ($(a).attr('data-posisi') || '').localeCompare($(b).attr('data-posisi') || '');
            });
            $.each($cards, function (_, card) {
                $grid.append(card);
            });
            if (mode === 'alpha') {
                $('#btnSortPosAlpha').addClass('btn-info active').removeClass('btn-outline-secondary');
                $('#btnSortPosCount').removeClass('btn-info active').addClass('btn-outline-secondary');
            } else {
                $('#btnSortPosCount').addClass('btn-info active').removeClass('btn-outline-secondary');
                $('#btnSortPosAlpha').removeClass('btn-info active').addClass('btn-outline-secondary');
            }
        }

        $('#btnSortPosCount').on('click', function () { sortPosSubcards('count'); });
        $('#btnSortPosAlpha').on('click', function () { sortPosSubcards('alpha'); });

        $('#btnTogglePosisiExpand').on('click', function () {
            const $container = $('#posSubcardScroll');
            const expanded = !$container.hasClass('is-expanded');
            $container.toggleClass('is-expanded', expanded);
            $(this)
                .toggleClass('btn-primary', expanded)
                .toggleClass('btn-outline-primary', !expanded)
                .attr('aria-pressed', expanded ? 'true' : 'false')
                .html(expanded
                    ? '<i class="fas fa-compress-alt mr-1"></i> Mode Scroll'
                    : '<i class="fas fa-expand-alt mr-1"></i> Tampilkan Penuh');
        });

        function syncCheckedPosState() {
            const checkedCount = $('#posSubcardGrid .cmp-pos-chk:checked').length;
            $('#checkedPosCountLabel').text(checkedCount);
            $('#checkedPosCountBadge').text(checkedCount);
            $('#btnUncheckAllPos, #btnExportMultiPosisi').prop('disabled', checkedCount === 0);
        }

        $(document).on('click', '.cmp-pos-chk', function (e) {
            e.stopPropagation();
        });

        $(document).on('change', '.cmp-pos-chk', function () {
            $(this).closest('.cmp-pos-subcard').toggleClass('is-pos-checked', this.checked);
            syncCheckedPosState();
        });

        $('#btnCheckVisiblePos').on('click', function () {
            $('#posSubcardGrid .cmp-pos-subcard:not(.d-none)').each(function () {
                $(this).addClass('is-pos-checked').find('.cmp-pos-chk').prop('checked', true);
            });
            syncCheckedPosState();
        });

        $('#btnUncheckAllPos').on('click', function () {
            $('#posSubcardGrid .cmp-pos-subcard').removeClass('is-pos-checked').find('.cmp-pos-chk').prop('checked', false);
            syncCheckedPosState();
        });

        dataTable.on('draw.dt', function () {
            const info = dataTable.page.info();
            $('#visibleRowCount').text(info.recordsDisplay.toLocaleString('id-ID'));
            $('#compareTable tbody tr').each(function (idx) {
                const $firstCell = $(this).find('td').eq(0);
                if (!$firstCell.hasClass('dataTables_empty')) {
                    $firstCell.text(info.start + idx + 1);
                }
            });
        });
    }

    function submitExcelExport(extraFields) {
        if (!activeWcIds || activeWcIds.length === 0) {
            return;
        }
        const $form = $('<form>', {
            action: 'export_excel.php',
            method: 'post',
            target: '_blank',
            style: 'display:none;'
        });
        activeWcIds.forEach(function (wcId) {
            $form.append($('<input>', { type: 'hidden', name: 'workcenter_ids[]', value: wcId }));
        });
        $form.append($('<input>', { type: 'hidden', name: 'baru_start', value: activeBaruStart }));
        $form.append($('<input>', { type: 'hidden', name: 'baru_end', value: activeBaruEnd }));
        extraFields.forEach(function (field) {
            $form.append($('<input>', { type: 'hidden', name: field.name, value: field.value }));
        });
        $('body').append($form);
        $form.submit();
        $form.remove();
    }

    $('#btnExportExcel').on('click', function () {
        submitExcelExport([
            { name: 'export_mode', value: 'summary' },
            { name: 'status_filter', value: currentStatusFilter },
            { name: 'rtgname_filter', value: currentRtgNameFilter },
            { name: 'posisi_filter', value: currentPosisiFilter }
        ]);
    });

    $('#btnExportMultiRouting').on('click', function () {
        const fields = [{ name: 'export_mode', value: 'per_routing' }];
        $('#rtgSubcardGrid .cmp-subcard-chk:checked').each(function () {
            fields.push({ name: 'selected_rtgnames[]', value: $(this).val() });
        });
        if (fields.length <= 1) {
            return;
        }
        submitExcelExport(fields);
    });

    $('#btnExportMultiPosisi').on('click', function () {
        const fields = [{ name: 'export_mode', value: 'per_posisi' }];
        $('#posSubcardGrid .cmp-pos-chk:checked').each(function () {
            fields.push({ name: 'selected_positions[]', value: $(this).val() });
        });
        if (fields.length <= 1) {
            return;
        }
        submitExcelExport(fields);
    });

    function renderHeaderMetaHtml(header, stats) {
        if (!header) {
            return '<div class="text-danger font-weight-bold"><i class="fas fa-times-circle mr-1"></i> prdnmbr tidak ditemukan di pdproductionhd database ini.</div>';
        }
        return ''
            + '<div><strong>Prod:</strong> <code>' + escapeHtml(header.prodcode) + '</code> — ' + escapeHtml(header.prodname) + '</div>'
            + '<div><strong>Workcenter:</strong> ' + escapeHtml(header.workcenter_display)
            + ' &bull; <strong>Status HD:</strong> <code>' + escapeHtml(header.fgstatus || '-') + '</code>'
            + ' &bull; <strong>Qty:</strong> ' + escapeHtml(header.prdqty_disp) + '</div>'
            + '<div class="mt-1">'
            + '<span class="badge badge-dark mr-1">Total Planned: ' + Number(stats.total || 0) + '</span>'
            + '<span class="badge badge-primary mr-1">Masuk Filter: ' + Number(stats.in_filter || 0) + '</span>'
            + '<span class="badge badge-info mr-1">Sudah Start: ' + Number(stats.started || 0) + '</span>'
            + '<span class="badge badge-secondary">Belum Start: ' + Number(stats.unstarted || 0) + '</span>'
            + '</div>';
    }

    function renderSideCellHtml(row, showFilterBadge) {
        if (!row) {
            return '<td colspan="5" class="cmp-cell-missing">Tidak ada pada urutan ini</td>';
        }
        let extraBadge = '';
        if (showFilterBadge) {
            if (row.in_filter) {
                extraBadge = ' <span class="badge badge-primary">Filter</span>';
            } else if (row.state === 'BELUM_START') {
                extraBadge = ' <span class="badge badge-secondary">Belum Start</span>';
            } else {
                extraBadge = ' <span class="badge badge-light border">Luar Tgl</span>';
            }
        } else if (row.state === 'AKTIF') {
            extraBadge = ' <span class="badge badge-warning">End Kosong</span>';
        }
        return ''
            + '<td class="text-monospace small">' + escapeHtml(row.rtgmsid) + '</td>'
            + '<td class="small"><strong>' + escapeHtml(row.rtgname || ('RTG #' + row.rtgmsid)) + '</strong>' + extraBadge + '</td>'
            + '<td class="text-nowrap small">' + escapeHtml(row.startdate_disp) + '</td>'
            + '<td class="text-nowrap small">' + escapeHtml(row.enddate_disp) + '</td>'
            + '<td class="text-right text-monospace small">' + escapeHtml(row.prdqty_disp) + (row.fgresult ? ' <span class="badge badge-light border">' + escapeHtml(row.fgresult) + '</span>' : '') + '</td>';
    }

    function renderPairBadge(pairStatus, pairLabel) {
        const map = {
            EXACT: 'badge-success',
            DIFF_DATE: 'badge-info',
            DIFF_RTG: 'badge-warning',
            ONLY_LAMA: 'badge-danger',
            ONLY_BARU: 'badge-primary'
        };
        const cls = map[pairStatus] || 'badge-secondary';
        return '<span class="badge ' + cls + '">' + escapeHtml(pairLabel) + '</span>';
    }

    function renderAlignedTableHtml(alignedRows, showFilterBadge) {
        if (!alignedRows || alignedRows.length === 0) {
            return '<div class="alert alert-light border text-muted mb-0">Tidak ada baris routing pada tampilan ini.</div>';
        }

        const rowClassMap = {
            DIFF_RTG: 'cmp-pair-diff',
            ONLY_LAMA: 'cmp-pair-only-lama',
            ONLY_BARU: 'cmp-pair-only-baru',
            DIFF_DATE: 'cmp-pair-diff-date'
        };

        let html = ''
            + '<table class="table table-bordered table-sm cmp-detail-table mb-0">'
            + '<thead class="thead-light">'
            + '<tr class="text-center">'
            + '<th rowspan="2" style="width:45px;">Seq</th>'
            + '<th colspan="5" class="bg-secondary text-white">DB LAMA (103.93.129.3)</th>'
            + '<th colspan="5" class="bg-success text-white">DB BARU (sumtex-erp.com)</th>'
            + '<th rowspan="2" style="width:120px;">Keterangan</th>'
            + '</tr>'
            + '<tr class="text-center">'
            + '<th>ID</th><th>Routing</th><th>Start</th><th>End</th><th>Qty / Res</th>'
            + '<th>ID</th><th>Routing</th><th>Start</th><th>End</th><th>Qty / Res</th>'
            + '</tr>'
            + '</thead><tbody>';

        alignedRows.forEach(function (pair) {
            const trClass = rowClassMap[pair.pair_status] || '';
            html += '<tr class="' + trClass + '">';
            html += '<td class="text-center font-weight-bold text-monospace">' + escapeHtml(pair.seq) + '</td>';
            html += renderSideCellHtml(pair.lama, showFilterBadge);
            html += renderSideCellHtml(pair.baru, showFilterBadge);
            html += '<td class="text-center">' + renderPairBadge(pair.pair_status, pair.pair_label) + '</td>';
            html += '</tr>';
        });

        html += '</tbody></table>';
        return html;
    }

    $(document).on('click', '.btn-detail-cp', function () {
        const prdnmbr = String($(this).data('prdnmbr') || '');
        if (!prdnmbr) {
            return;
        }

        $('#modalPrdnmbrLabel').text(prdnmbr);
        $('#modalStatusBadge').removeClass().addClass('badge ml-2').text('');
        $('#modalError').addClass('d-none').text('');
        $('#modalContent').addClass('d-none');
        $('#modalLoading').removeClass('d-none');
        $('#detailModalTabs a:first').tab('show');
        $('#cpDetailModal').modal('show');

        $.ajax({
            url: 'detail_ajax.php',
            method: 'POST',
            dataType: 'json',
            data: {
                prdnmbr: prdnmbr,
                baru_start: activeBaruStart,
                baru_end: activeBaruEnd
            }
        }).done(function (res) {
            if (!res || !res.ok || !res.data) {
                $('#modalError').removeClass('d-none').text((res && res.error) ? res.error : 'Gagal memuat detail routing.');
                return;
            }
            const d = res.data;
            $('#modalStatusBadge')
                .removeClass()
                .addClass('badge ml-2 ' + (d.status_badge_class || 'badge-secondary'))
                .text(d.status_label || d.status);

            $('#lblLamaRange').text(formatDisplayDate(d.filter.lama_start) + ' - ' + formatDisplayDate(d.filter.lama_end));
            $('#lblBaruRange').text(formatDisplayDate(d.filter.baru_start) + ' - ' + formatDisplayDate(d.filter.baru_end));

            $('#modalLamaMeta').html(renderHeaderMetaHtml(d.lama.header, d.lama.stats));
            $('#modalBaruMeta').html(renderHeaderMetaHtml(d.baru.header, d.baru.stats));

            $('#badgeTabFiltered').text((d.aligned_filtered || []).length);
            $('#badgeTabAll').text((d.aligned_all || []).length);

            $('#filteredCompareContainer').html(renderAlignedTableHtml(d.aligned_filtered, false));
            $('#allCompareContainer').html(renderAlignedTableHtml(d.aligned_all, true));
            $('#modalContent').removeClass('d-none');
        }).fail(function (xhr) {
            let msg = 'Gagal mengambil detail routing dari server.';
            if (xhr.responseJSON && xhr.responseJSON.error) {
                msg = xhr.responseJSON.error;
            }
            $('#modalError').removeClass('d-none').text(msg);
        }).always(function () {
            $('#modalLoading').addClass('d-none');
        });
    });
});
</script>
