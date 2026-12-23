<?php
session_start();
ob_start();
include '../../../koneksi.php';
include '../../../koneksi3.php';
require_once __DIR__ . '/whstockbatch_helper.php';
include '../../../includes/header.php';
include '../../../includes/sidebar.php';

if (!isset($_SESSION['UserName'])) {
    $_SESSION['error'] = 'Silakan login terlebih dahulu!';
    header('Location: /gg_app/login.php');
    exit;
}

$themeColor = $_SESSION['Theme'] ?? 'primary';
if (!$conn || !$conn3) {
    die('Koneksi ke database gagal.');
}

date_default_timezone_set('Asia/Jakarta');

assertStockBatchMenuAccess($conn);

$rawBatchInput = (string) ($_POST['batchnos'] ?? '');
$submitted = ($_SERVER['REQUEST_METHOD'] === 'POST');
$parsedBatchNos = $submitted ? parseBatchNumbers($rawBatchInput) : [];
$summary = [
    'rows' => [],
    'zero_diff_batches' => [],
    'not_found_batches' => [],
];
$queryError = null;

if ($submitted) {
    if (empty($parsedBatchNos)) {
        $queryError = 'Silakan masukkan minimal 1 Batch No terlebih dahulu.';
    } else {
        try {
            $summary = fetchStockBatchSummary($conn3, $parsedBatchNos);
        } catch (Throwable $e) {
            $queryError = 'Gagal mengambil data whstockbatch: ' . $e->getMessage();
        }
    }
}

$rows = $summary['rows'];
$zeroDiffBatches = $summary['zero_diff_batches'];
$notFoundBatches = $summary['not_found_batches'];

$rowDetailsMap = [];
foreach ($rows as $row) {
    $idKey = (string) $row['stockbatchid'];
    $rowDetailsMap[$idKey] = [
        'stockbatchid' => (int) $row['stockbatchid'],
        'compid' => $row['compid'],
        'compcode' => $row['compcode'] ?? '',
        'compname' => $row['compname'] ?? '',
        'wrhsid' => $row['wrhsid'],
        'wrhscode' => $row['wrhscode'] ?? '',
        'wrhsname' => $row['wrhsname'] ?? '',
        'wrhslocid' => $row['wrhslocid'],
        'wrhslocationcode' => $row['wrhslocationcode'] ?? '',
        'wrhslocationname' => $row['wrhslocationname'] ?? '',
        'prodid' => $row['prodid'],
        'prodcode' => $row['prodcode'] ?? '',
        'prodname' => $row['prodname'] ?? '',
        'batchno' => (string) $row['batchno'],
        'expdate' => $row['expdate'],
        'stockinqty' => (string) $row['stockinqty'],
        'stockoutqty' => (string) $row['stockoutqty'],
        'diff_qty' => (string) $row['diff_qty'],
        'stduomid' => $row['stduomid'],
        'uomcode' => $row['uomcode'] ?? '',
        'uomname' => $row['uomname'] ?? '',
        'balance' => (string) $row['balance'],
        'upddate' => (string) ($row['upddate'] ?? ''),
        'upduser' => (string) ($row['upduser'] ?? ''),
        'updflag' => (string) ($row['updflag'] ?? ''),
        'lot' => $row['lot'],
    ];
}
?>

<style>
    .batch-theme-btn {
        color: #fff !important;
        border-color: transparent;
    }
    .batch-theme-btn:hover,
    .batch-theme-btn:focus {
        color: #fff !important;
        filter: brightness(.92);
    }
    .selection-toolbar {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: .5rem;
        padding: .65rem .85rem;
        border: 1px solid #dee2e6;
        border-radius: .25rem;
        background-color: #f8f9fa;
        margin-bottom: .85rem;
    }
    .selection-actions {
        display: flex;
        flex-wrap: wrap;
        gap: .4rem;
    }
    .unmatched-list-box {
        max-height: 150px;
        overflow-y: auto;
        font-family: SFMono-Regular, Menlo, Monaco, Consolas, "Liberation Mono", "Courier New", monospace;
        font-size: .82rem;
        background: #fff;
        border: 1px solid rgba(0, 0, 0, .125);
        border-radius: .25rem;
        padding: .5rem .65rem;
        white-space: pre-wrap;
        word-break: break-all;
    }
    #stockBatchTable tbody tr.row-selected {
        background-color: rgba(0, 123, 255, .08);
    }
    .detail-kpi-card {
        border: 1px solid #dee2e6;
        border-radius: .25rem;
        padding: .55rem .75rem;
        background: #f8f9fa;
    }
    .detail-kpi-label {
        font-size: .74rem;
        text-transform: uppercase;
        color: #6c757d;
        margin-bottom: .15rem;
    }
    .detail-kpi-value {
        font-size: 1.05rem;
        font-weight: 700;
        font-family: SFMono-Regular, Menlo, Monaco, Consolas, "Liberation Mono", "Courier New", monospace;
    }
</style>

<div class="content-wrapper">
        <div class="content-header">
            <div class="container-fluid">
                <div class="row mb-2 align-items-center">
                    <div class="col-sm-6">
                        <h1 class="m-0">Cek Stock Batch (Non-Zero)</h1>
                    </div>
                    <div class="col-sm-6">
                        <ol class="breadcrumb float-sm-right">
                            <li class="breadcrumb-item"><a href="/gg_app/index.php">Beranda</a></li>
                            <li class="breadcrumb-item active">Cek Stock Batch</li>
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
                            <i class="fas fa-boxes mr-1"></i> Input Batch No (<code>whstockbatch</code>)
                        </h3>
                    </div>
                    <div class="card-body">
                        <form method="post" action="">
                            <div class="form-group mb-2">
                                <div class="d-flex justify-content-between align-items-center mb-1">
                                    <label for="batchnos" class="mb-0">
                                        Daftar Batch No
                                        <small class="text-muted font-weight-normal">(Bisa paste banyak sekaligus dari Excel; dipisah baris baru, koma, atau spasi)</small>
                                    </label>
                                    <span class="badge badge-info">
                                        Terdeteksi: <span id="inputBatchCount"><?= count(parseBatchNumbers($rawBatchInput)) ?></span> batch unik
                                    </span>
                                </div>
                                <textarea
                                    id="batchnos"
                                    name="batchnos"
                                    class="form-control form-control-sm text-monospace"
                                    rows="5"
                                    placeholder="Contoh:&#10;D26J0536.01.0101.040&#10;D26A0142.01.1010.001"><?= htmlspecialchars($rawBatchInput, ENT_QUOTES, 'UTF-8') ?></textarea>
                                <small class="form-text text-muted">
                                    Menampilkan 1 baris terbaru per <code>batchno</code> di mana <code>stockinqty - stockoutqty &lt;&gt; 0</code>.
                                </small>
                            </div>
                            <div class="d-flex flex-wrap align-items-center" style="gap: .4rem;">
                                <button type="submit" class="btn btn-sm bg-<?= htmlspecialchars($themeColor, ENT_QUOTES, 'UTF-8') ?> batch-theme-btn">
                                    <i class="fas fa-search mr-1"></i> Cari Data
                                </button>
                                <a href="index.php" class="btn btn-secondary btn-sm">
                                    <i class="fas fa-sync-alt mr-1"></i> Reset
                                </a>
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

                <?php if ($submitted && $queryError === null): ?>
                    <div class="row">
                        <div class="col-md-3 col-sm-6 col-12">
                            <div class="info-box shadow-sm">
                                <span class="info-box-icon bg-info"><i class="fas fa-list-ol"></i></span>
                                <div class="info-box-content">
                                    <span class="info-box-text">Total Input Unik</span>
                                    <span class="info-box-number"><?= number_format(count($parsedBatchNos)) ?></span>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3 col-sm-6 col-12">
                            <div class="info-box shadow-sm">
                                <span class="info-box-icon bg-success"><i class="fas fa-check-circle"></i></span>
                                <div class="info-box-content">
                                    <span class="info-box-text">Aktif (Selisih ≠ 0)</span>
                                    <span class="info-box-number"><?= number_format(count($rows)) ?></span>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3 col-sm-6 col-12">
                            <div class="info-box shadow-sm">
                                <span class="info-box-icon bg-warning"><i class="fas fa-equals"></i></span>
                                <div class="info-box-content">
                                    <span class="info-box-text">Selisih = 0</span>
                                    <span class="info-box-number"><?= number_format(count($zeroDiffBatches)) ?></span>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3 col-sm-6 col-12">
                            <div class="info-box shadow-sm">
                                <span class="info-box-icon bg-danger"><i class="fas fa-question-circle"></i></span>
                                <div class="info-box-content">
                                    <span class="info-box-text">Tidak Ditemukan</span>
                                    <span class="info-box-number"><?= number_format(count($notFoundBatches)) ?></span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <?php if (!empty($zeroDiffBatches) || !empty($notFoundBatches)): ?>
                        <div class="card card-warning card-outline shadow-sm collapsed-card">
                            <div class="card-header">
                                <h3 class="card-title">
                                    <i class="fas fa-info-circle mr-1 text-warning"></i>
                                    Batch Tidak Masuk Tabel Utama (Selisih 0: <?= count($zeroDiffBatches) ?>, Tidak Ditemukan: <?= count($notFoundBatches) ?>)
                                </h3>
                                <div class="card-tools">
                                    <button type="button" class="btn btn-tool" data-card-widget="collapse" title="Tampilkan / Sembunyikan">
                                        <i class="fas fa-plus"></i>
                                    </button>
                                </div>
                            </div>
                            <div class="card-body">
                                <div class="row">
                                    <?php if (!empty($zeroDiffBatches)): ?>
                                        <div class="col-md-6 mb-3 mb-md-0">
                                            <div class="d-flex justify-content-between align-items-center mb-1">
                                                <strong><span class="badge badge-warning mr-1"><?= count($zeroDiffBatches) ?></span> Ada di tabel, semua selisih = 0</strong>
                                                <button type="button" class="btn btn-outline-secondary btn-xs btn-copy-list" data-copy-target="zeroDiffList">
                                                    <i class="fas fa-copy mr-1"></i> Copy
                                                </button>
                                            </div>
                                            <div id="zeroDiffList" class="unmatched-list-box"><?= htmlspecialchars(implode("\n", $zeroDiffBatches), ENT_QUOTES, 'UTF-8') ?></div>
                                        </div>
                                    <?php endif; ?>
                                    <?php if (!empty($notFoundBatches)): ?>
                                        <div class="col-md-6">
                                            <div class="d-flex justify-content-between align-items-center mb-1">
                                                <strong><span class="badge badge-danger mr-1"><?= count($notFoundBatches) ?></span> Tidak ditemukan di whstockbatch</strong>
                                                <button type="button" class="btn btn-outline-secondary btn-xs btn-copy-list" data-copy-target="notFoundList">
                                                    <i class="fas fa-copy mr-1"></i> Copy
                                                </button>
                                            </div>
                                            <div id="notFoundList" class="unmatched-list-box"><?= htmlspecialchars(implode("\n", $notFoundBatches), ENT_QUOTES, 'UTF-8') ?></div>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>

                    <div class="card shadow-sm">
                        <div class="card-header bg-<?= htmlspecialchars($themeColor, ENT_QUOTES, 'UTF-8') ?> text-white d-flex justify-content-between align-items-center flex-wrap">
                            <h3 class="card-title mb-0"><i class="fas fa-table mr-1"></i> Data Stock Batch (Selisih ≠ 0)</h3>
                            <div class="card-tools ml-auto">
                                <button type="button" id="btnExportAll" class="btn btn-success btn-xs shadow-sm">
                                    <i class="fas fa-file-excel mr-1"></i> Export Excel (Semua)
                                </button>
                            </div>
                        </div>
                        <div class="card-body">
                            <?php if (!empty($rows)): ?>
                                <div class="selection-toolbar">
                                    <div>
                                        <span class="font-weight-bold mr-2">
                                            Dipilih: <span id="selectedCount" class="badge badge-primary">0</span> dari <?= count($rows) ?> data
                                        </span>
                                        <button type="button" id="btnSelectAll" class="btn btn-outline-primary btn-xs mr-1">
                                            <i class="fas fa-check-double mr-1"></i> Pilih Semua (Terfilter)
                                        </button>
                                        <button type="button" id="btnClearSelection" class="btn btn-outline-secondary btn-xs" disabled>
                                            <i class="fas fa-times mr-1"></i> Reset Pilihan
                                        </button>
                                    </div>
                                    <div class="selection-actions">
                                        <button type="button" id="btnExportSelected" class="btn btn-success btn-xs selection-required" disabled>
                                            <i class="fas fa-file-excel mr-1"></i> Export Excel Terpilih (<span id="exportSelectedCount">0</span>)
                                        </button>
                                        <button type="button" id="btnCopyIdsComma" class="btn btn-primary btn-xs selection-required" disabled>
                                            <i class="fas fa-copy mr-1"></i> Copy stockbatchid (Koma)
                                        </button>
                                        <button type="button" id="btnCopyIdsLine" class="btn btn-info btn-xs selection-required" disabled>
                                            <i class="fas fa-copy mr-1"></i> Copy stockbatchid (Per Baris)
                                        </button>
                                        <button type="button" id="btnCopyBatchLine" class="btn btn-dark btn-xs selection-required" disabled>
                                            <i class="fas fa-copy mr-1"></i> Copy batchno (Per Baris)
                                        </button>
                                    </div>
                                </div>

                                <div class="table-responsive">
                                    <table id="stockBatchTable" class="table table-hover table-bordered table-sm">
                                        <thead class="thead-light">
                                            <tr class="text-center align-middle">
                                                <th style="width: 38px;">
                                                    <input type="checkbox" id="selectPageCheckbox" title="Pilih semua baris di halaman ini">
                                                </th>
                                                <th style="width: 48px;">No</th>
                                                <th>batchno</th>
                                                <th>stockbatchid</th>
                                                <th>upddate</th>
                                                <th style="width: 95px;">Aksi</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($rows as $idx => $row): ?>
                                                <?php
                                                $stockBatchId = (int) $row['stockbatchid'];
                                                $rawUpdDate = (string) ($row['upddate'] ?? '');
                                                $formattedUpdDate = formatStockBatchDateTime($rawUpdDate);
                                                ?>
                                                <tr data-id="<?= $stockBatchId ?>">
                                                    <td class="text-center align-middle">
                                                        <input
                                                            type="checkbox"
                                                            class="row-checkbox"
                                                            value="<?= $stockBatchId ?>"
                                                            data-id="<?= $stockBatchId ?>">
                                                    </td>
                                                    <td class="text-center align-middle"><?= $idx + 1 ?></td>
                                                    <td class="align-middle text-monospace font-weight-bold"><?= htmlspecialchars((string) $row['batchno'], ENT_QUOTES, 'UTF-8') ?></td>
                                                    <td class="text-center align-middle text-monospace"><?= $stockBatchId ?></td>
                                                    <td class="text-center align-middle text-monospace" data-order="<?= htmlspecialchars($rawUpdDate, ENT_QUOTES, 'UTF-8') ?>" title="<?= htmlspecialchars($rawUpdDate, ENT_QUOTES, 'UTF-8') ?>">
                                                        <?= htmlspecialchars($formattedUpdDate, ENT_QUOTES, 'UTF-8') ?>
                                                    </td>
                                                    <td class="text-center align-middle">
                                                        <button
                                                            type="button"
                                                            class="btn btn-info btn-xs btn-detail"
                                                            data-id="<?= $stockBatchId ?>">
                                                            <i class="fas fa-eye mr-1"></i> Detail
                                                        </button>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php else: ?>
                                <div class="alert alert-info mb-0">
                                    <i class="fas fa-info-circle mr-1"></i>
                                    Tidak ada baris dengan <code>stockinqty - stockoutqty &lt;&gt; 0</code> untuk daftar <code>batchno</code> yang dimasukkan.
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

<!-- Modal Detail Stock Batch -->
<div class="modal fade" id="detailModal" tabindex="-1" role="dialog" aria-labelledby="detailModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable" role="document">
        <div class="modal-content">
            <div class="modal-header bg-<?= htmlspecialchars($themeColor, ENT_QUOTES, 'UTF-8') ?> text-white">
                <h5 class="modal-title" id="detailModalLabel">
                    <i class="fas fa-layer-group mr-1"></i> Detail Stock Batch
                </h5>
                <button type="button" class="close text-white" data-dismiss="modal" aria-label="Tutup">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <div class="row mb-3">
                    <div class="col-md-3 col-6 mb-2 mb-md-0">
                        <div class="detail-kpi-card">
                            <div class="detail-kpi-label">Stock In Qty</div>
                            <div class="detail-kpi-value text-primary" id="mdStockInQty">-</div>
                        </div>
                    </div>
                    <div class="col-md-3 col-6 mb-2 mb-md-0">
                        <div class="detail-kpi-card">
                            <div class="detail-kpi-label">Stock Out Qty</div>
                            <div class="detail-kpi-value text-secondary" id="mdStockOutQty">-</div>
                        </div>
                    </div>
                    <div class="col-md-3 col-6">
                        <div class="detail-kpi-card">
                            <div class="detail-kpi-label">Selisih (In - Out)</div>
                            <div class="detail-kpi-value text-success" id="mdDiffQty">-</div>
                        </div>
                    </div>
                    <div class="col-md-3 col-6">
                        <div class="detail-kpi-card">
                            <div class="detail-kpi-label">Balance</div>
                            <div class="detail-kpi-value text-dark" id="mdBalance">-</div>
                        </div>
                    </div>
                </div>

                <div class="table-responsive">
                    <table class="table table-sm table-bordered mb-0">
                        <tbody>
                            <tr>
                                <th class="bg-light" style="width: 28%;">stockbatchid</th>
                                <td class="text-monospace font-weight-bold" id="mdStockBatchId">-</td>
                            </tr>
                            <tr>
                                <th class="bg-light">batchno</th>
                                <td class="text-monospace font-weight-bold" id="mdBatchNo">-</td>
                            </tr>
                            <tr>
                                <th class="bg-light">lot</th>
                                <td class="text-monospace" id="mdLot">-</td>
                            </tr>
                            <tr>
                                <th class="bg-light">compid / Perusahaan</th>
                                <td id="mdCompany">-</td>
                            </tr>
                            <tr>
                                <th class="bg-light">wrhsid / Gudang</th>
                                <td id="mdWarehouse">-</td>
                            </tr>
                            <tr>
                                <th class="bg-light">wrhslocid / Lokasi</th>
                                <td id="mdLocation">-</td>
                            </tr>
                            <tr>
                                <th class="bg-light">prodid / Produk</th>
                                <td id="mdProduct">-</td>
                            </tr>
                            <tr>
                                <th class="bg-light">stduomid / Satuan</th>
                                <td id="mdUom">-</td>
                            </tr>
                            <tr>
                                <th class="bg-light">expdate</th>
                                <td class="text-monospace" id="mdExpDate">-</td>
                            </tr>
                            <tr>
                                <th class="bg-light">upddate</th>
                                <td class="text-monospace" id="mdUpdDate">-</td>
                            </tr>
                            <tr>
                                <th class="bg-light">upduser</th>
                                <td class="text-monospace" id="mdUpdUser">-</td>
                            </tr>
                            <tr>
                                <th class="bg-light">updflag</th>
                                <td class="text-monospace" id="mdUpdFlag">-</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer justify-content-between">
                <div>
                    <button type="button" id="btnModalToggleCheck" class="btn btn-outline-primary btn-sm">
                        <i class="fas fa-check-square mr-1"></i> <span>Tandai / Ceklist</span>
                    </button>
                    <button type="button" id="btnModalCopyId" class="btn btn-outline-secondary btn-sm">
                        <i class="fas fa-copy mr-1"></i> Copy stockbatchid
                    </button>
                </div>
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
    const rowDetailsMap = <?= json_encode($rowDetailsMap, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;
    const searchedBatchInput = <?= json_encode($rawBatchInput, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;
    const selectedIds = new Map();
    let activeModalId = null;

    function countUniqueBatches(rawText) {
        const trimmed = (rawText || '').trim();
        if (!trimmed) {
            return 0;
        }
        const tokens = trimmed.split(/[\s,]+/).filter(Boolean);
        return new Set(tokens).size;
    }

    $('#batchnos').on('input', function () {
        $('#inputBatchCount').text(countUniqueBatches(this.value));
    });

    function showToast(icon, title) {
        if (typeof Swal !== 'undefined') {
            Swal.fire({
                toast: true,
                position: 'top-end',
                icon: icon,
                title: title,
                showConfirmButton: false,
                timer: 2000
            });
        }
    }

    function copyTextToClipboard(text, label) {
        if (!text) {
            showToast('warning', 'Tidak ada data untuk disalin.');
            return;
        }

        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(text).then(function () {
                showToast('success', label + ' disalin ke clipboard.');
            }).catch(function () {
                fallbackCopy(text, label);
            });
            return;
        }

        fallbackCopy(text, label);
    }

    function fallbackCopy(text, label) {
        const $temp = $('<textarea>');
        $temp.css({ position: 'fixed', left: '-9999px', top: '0' }).val(text);
        $('body').append($temp);
        $temp[0].select();
        let copied = false;
        try {
            copied = document.execCommand('copy');
        } catch (err) {
            copied = false;
        }
        $temp.remove();

        if (copied) {
            showToast('success', label + ' disalin ke clipboard.');
        } else {
            showToast('error', 'Gagal menyalin ke clipboard.');
        }
    }

    $('.btn-copy-list').on('click', function () {
        const targetId = $(this).data('copy-target');
        const text = $('#' + targetId).text().trim();
        copyTextToClipboard(text, 'Daftar batch');
    });

    let dataTable = null;
    if ($('#stockBatchTable').length > 0) {
        dataTable = $('#stockBatchTable').DataTable({
            responsive: false,
            autoWidth: false,
            pageLength: 25,
            lengthMenu: [[10, 25, 50, 100, 250, -1], [10, 25, 50, 100, 250, 'Semua']],
            order: [[4, 'desc']],
            columnDefs: [
                { orderable: false, searchable: false, targets: [0, 1, 5] }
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

        dataTable.on('draw.dt', function () {
            // Renumber visible rows sequentially while preserving cross-page selection state.
            const info = dataTable.page.info();
            $('#stockBatchTable tbody tr').each(function (idx) {
                const $row = $(this);
                const $checkbox = $row.find('.row-checkbox');
                if ($checkbox.length === 0) {
                    return;
                }
                const id = String($checkbox.data('id'));
                const isChecked = selectedIds.has(id);
                $checkbox.prop('checked', isChecked);
                $row.toggleClass('row-selected', isChecked);
                $row.find('td').eq(1).text(info.start + idx + 1);
            });
            syncPageHeaderCheckbox();
        });
    }

    function updateSelectionUi() {
        const count = selectedIds.size;
        $('#selectedCount').text(count);
        $('#exportSelectedCount').text(count);
        $('.selection-required').prop('disabled', count === 0);
        $('#btnClearSelection').prop('disabled', count === 0);
        syncPageHeaderCheckbox();
        updateModalCheckButton();
    }

    function syncPageHeaderCheckbox() {
        const $visibleCheckboxes = $('#stockBatchTable tbody .row-checkbox');
        if ($visibleCheckboxes.length === 0) {
            $('#selectPageCheckbox').prop('checked', false).prop('indeterminate', false);
            return;
        }
        const checkedOnPage = $visibleCheckboxes.filter(':checked').length;
        const allChecked = checkedOnPage === $visibleCheckboxes.length;
        $('#selectPageCheckbox')
            .prop('checked', allChecked)
            .prop('indeterminate', checkedOnPage > 0 && !allChecked);
    }

    function setRowSelected(id, checked) {
        const key = String(id);
        const detail = rowDetailsMap[key];
        if (!detail) {
            return;
        }
        if (checked) {
            selectedIds.set(key, detail);
        } else {
            selectedIds.delete(key);
        }
        const $checkbox = $('#stockBatchTable tbody .row-checkbox[data-id="' + key + '"]');
        if ($checkbox.length > 0) {
            $checkbox.prop('checked', checked);
            $checkbox.closest('tr').toggleClass('row-selected', checked);
        }
    }

    $(document).on('change', '.row-checkbox', function () {
        setRowSelected($(this).data('id'), this.checked);
        updateSelectionUi();
    });

    $('#selectPageCheckbox').on('change', function () {
        const checkAll = this.checked;
        $('#stockBatchTable tbody .row-checkbox').each(function () {
            setRowSelected($(this).data('id'), checkAll);
        });
        updateSelectionUi();
    });

    $('#btnSelectAll').on('click', function () {
        if (!dataTable) {
            return;
        }
        dataTable.rows({ search: 'applied' }).nodes().to$().each(function () {
            const id = $(this).data('id');
            if (id !== undefined) {
                setRowSelected(id, true);
            }
        });
        updateSelectionUi();
    });

    $('#btnClearSelection').on('click', function () {
        selectedIds.clear();
        $('#stockBatchTable tbody .row-checkbox').prop('checked', false);
        $('#stockBatchTable tbody tr').removeClass('row-selected');
        updateSelectionUi();
    });

    function getSelectedList() {
        return Array.from(selectedIds.values());
    }

    $('#btnCopyIdsComma').on('click', function () {
        const ids = getSelectedList().map(function (item) { return item.stockbatchid; });
        copyTextToClipboard(ids.join(', '), ids.length + ' stockbatchid');
    });

    $('#btnCopyIdsLine').on('click', function () {
        const ids = getSelectedList().map(function (item) { return item.stockbatchid; });
        copyTextToClipboard(ids.join('\n'), ids.length + ' stockbatchid');
    });

    $('#btnCopyBatchLine').on('click', function () {
        const batches = getSelectedList().map(function (item) { return item.batchno; });
        copyTextToClipboard(batches.join('\n'), batches.length + ' batchno');
    });

    function submitExcelExport(mode) {
        if (!searchedBatchInput || !searchedBatchInput.trim()) {
            showToast('warning', 'Tidak ada data pencarian untuk diekspor.');
            return;
        }
        if (mode === 'selected' && selectedIds.size === 0) {
            showToast('warning', 'Pilih minimal 1 baris terlebih dahulu.');
            return;
        }

        const $form = $('<form>', {
            action: 'export_excel.php',
            method: 'post',
            target: '_blank',
            style: 'display:none;'
        });
        $form.append($('<textarea>', { name: 'batchnos' }).val(searchedBatchInput));
        $form.append($('<input>', { type: 'hidden', name: 'export_mode' }).val(mode));
        if (mode === 'selected') {
            const ids = getSelectedList().map(function (item) { return item.stockbatchid; });
            $form.append($('<input>', { type: 'hidden', name: 'selected_ids' }).val(ids.join(',')));
        }
        $('body').append($form);
        $form.submit();
        $form.remove();
    }

    $('#btnExportAll').on('click', function () {
        submitExcelExport('all');
    });

    $('#btnExportSelected').on('click', function () {
        submitExcelExport('selected');
    });

    function formatIdWithLabel(id, code, name) {
        if (id === null || id === undefined || id === '') {
            return '-';
        }
        const parts = [];
        if (code) {
            parts.push(code);
        }
        if (name) {
            parts.push(name);
        }
        return parts.length > 0 ? id + ' — ' + parts.join(' - ') : String(id);
    }

    function updateModalCheckButton() {
        if (activeModalId === null) {
            return;
        }
        const isSelected = selectedIds.has(String(activeModalId));
        const $btn = $('#btnModalToggleCheck');
        $btn.toggleClass('btn-outline-primary', !isSelected).toggleClass('btn-success', isSelected);
        $btn.find('span').text(isSelected ? 'Sudah Diceklist (Klik untuk Batal)' : 'Tandai / Ceklist');
    }

    $(document).on('click', '.btn-detail', function () {
        const id = String($(this).data('id'));
        const d = rowDetailsMap[id];
        if (!d) {
            return;
        }

        activeModalId = id;
        $('#mdStockInQty').text(d.stockinqty ?? '-');
        $('#mdStockOutQty').text(d.stockoutqty ?? '-');
        $('#mdDiffQty').text(d.diff_qty ?? '-');
        $('#mdBalance').text(d.balance ?? '-');

        $('#mdStockBatchId').text(d.stockbatchid);
        $('#mdBatchNo').text(d.batchno || '-');
        $('#mdLot').text(d.lot !== null && d.lot !== '' ? d.lot : '-');
        $('#mdCompany').text(formatIdWithLabel(d.compid, d.compcode, d.compname));
        $('#mdWarehouse').text(formatIdWithLabel(d.wrhsid, d.wrhscode, d.wrhsname));
        $('#mdLocation').text(formatIdWithLabel(d.wrhslocid, d.wrhslocationcode, d.wrhslocationname));
        $('#mdProduct').text(formatIdWithLabel(d.prodid, d.prodcode, d.prodname));
        $('#mdUom').text(formatIdWithLabel(d.stduomid, d.uomcode, d.uomname));
        $('#mdExpDate').text(d.expdate || '-');
        $('#mdUpdDate').text(d.upddate || '-');
        $('#mdUpdUser').text(d.upduser || '-');
        $('#mdUpdFlag').text(d.updflag || '-');

        updateModalCheckButton();
        $('#detailModal').modal('show');
    });

    $('#btnModalToggleCheck').on('click', function () {
        if (activeModalId === null) {
            return;
        }
        const nextState = !selectedIds.has(String(activeModalId));
        setRowSelected(activeModalId, nextState);
        updateSelectionUi();
    });

    $('#btnModalCopyId').on('click', function () {
        if (activeModalId === null) {
            return;
        }
        copyTextToClipboard(String(activeModalId), 'stockbatchid ' + activeModalId);
    });
});
</script>
