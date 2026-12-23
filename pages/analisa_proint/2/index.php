<?php
session_start();
ob_start();
include '../../../koneksi.php';
include '../../../koneksi3.php';
require_once __DIR__ . '/cp_routing_helper.php';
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

$rawCpInput = (string) ($_POST['cpnos'] ?? '');
$submitted = ($_SERVER['REQUEST_METHOD'] === 'POST');
$parsedCpNos = $submitted ? parseCpNumbers($rawCpInput) : [];
$summary = [
    'rows' => [],
    'not_found_cps' => [],
    'counts' => [
        'total_input' => 0,
        'found' => 0,
        'sudah_vpk' => 0,
        'belum_vpk' => 0,
        'not_found' => 0,
    ],
];
$queryError = null;

if ($submitted) {
    if (empty($parsedCpNos)) {
        $queryError = 'Silakan masukkan minimal 1 No.CP terlebih dahulu.';
    } else {
        try {
            $summary = fetchCpRoutingSummary($conn3, $parsedCpNos);
        } catch (Throwable $e) {
            $queryError = 'Gagal mengambil data status CP: ' . $e->getMessage();
        }
    }
}

$rows = $summary['rows'];
$notFoundCps = $summary['not_found_cps'];
$counts = $summary['counts'];
?>

<style>
    .cp-theme-btn {
        color: #fff !important;
        border-color: transparent;
    }
    .cp-theme-btn:hover,
    .cp-theme-btn:focus {
        color: #fff !important;
        filter: brightness(.92);
    }
    .cp-not-found-box {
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
    #cpRoutingTable tbody tr.cp-row-done td {
        background-color: #d1fae5 !important;
        color: #111827;
    }
    #cpRoutingTable tbody tr.cp-row-done:hover td {
        background-color: #a7f3d0 !important;
    }
    #cpRoutingTable tbody tr.cp-row-pending td {
        background-color: #fee2e2 !important;
        color: #111827;
    }
    #cpRoutingTable tbody tr.cp-row-pending:hover td {
        background-color: #fecaca !important;
    }
</style>

<div class="content-wrapper">
    <div class="content-header">
        <div class="container-fluid">
            <div class="row mb-2 align-items-center">
                <div class="col-sm-6">
                    <h1 class="m-0">Cek Posisi Routing CP &amp; Result Verpacking</h1>
                </div>
                <div class="col-sm-6">
                    <ol class="breadcrumb float-sm-right">
                        <li class="breadcrumb-item"><a href="/gg_app/index.php">Beranda</a></li>
                        <li class="breadcrumb-item active">Cek Status CP</li>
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
                        <i class="fas fa-search mr-1"></i> Input Banyak No.CP (<code>prdnmbr</code>)
                    </h3>
                </div>
                <div class="card-body">
                    <form method="post" action="" id="cpSearchForm">
                        <div class="form-group mb-2">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <label for="cpnos" class="mb-0">
                                    Daftar No.CP
                                    <small class="text-muted font-weight-normal">(Bisa paste banyak sekaligus dari Excel; dipisah baris baru, koma, atau spasi)</small>
                                </label>
                                <span class="badge badge-info">
                                    Terdeteksi: <span id="inputCpCount"><?= count(parseCpNumbers($rawCpInput)) ?></span> No.CP unik
                                </span>
                            </div>
                            <textarea
                                id="cpnos"
                                name="cpnos"
                                class="form-control form-control-sm text-monospace"
                                rows="6"
                                placeholder="Contoh:&#10;D26K0751.01.0102&#10;D26K0385.01.0303&#10;D26L0249.01.0303"><?= htmlspecialchars($rawCpInput, ENT_QUOTES, 'UTF-8') ?></textarea>
                            <small class="form-text text-muted">
                                Workcenter: <code>111</code>. Status <strong>Sudah Result VPK</strong> (hijau) jika <em>Sudah Ditembak di</em> dan <em>Posisi</em> keduanya <code>VERPACKING</code>; selain itu <strong>Belum Result VPK</strong> (merah).
                            </small>
                        </div>
                        <div class="d-flex flex-wrap align-items-center" style="gap: .4rem;">
                            <button type="submit" id="btnSubmitSearch" class="btn btn-sm bg-<?= htmlspecialchars($themeColor, ENT_QUOTES, 'UTF-8') ?> cp-theme-btn">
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
                                <span class="info-box-number"><?= number_format($counts['total_input']) ?></span>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3 col-sm-6 col-12">
                        <div class="info-box shadow-sm">
                            <span class="info-box-icon bg-success"><i class="fas fa-check-circle"></i></span>
                            <div class="info-box-content">
                                <span class="info-box-text">Sudah Result VPK</span>
                                <span class="info-box-number"><?= number_format($counts['sudah_vpk']) ?></span>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3 col-sm-6 col-12">
                        <div class="info-box shadow-sm">
                            <span class="info-box-icon bg-danger"><i class="fas fa-clock"></i></span>
                            <div class="info-box-content">
                                <span class="info-box-text">Belum Result VPK</span>
                                <span class="info-box-number"><?= number_format($counts['belum_vpk']) ?></span>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3 col-sm-6 col-12">
                        <div class="info-box shadow-sm">
                            <span class="info-box-icon bg-warning"><i class="fas fa-question-circle"></i></span>
                            <div class="info-box-content">
                                <span class="info-box-text">Tidak Ditemukan</span>
                                <span class="info-box-number"><?= number_format($counts['not_found']) ?></span>
                            </div>
                        </div>
                    </div>
                </div>

                <?php if (!empty($notFoundCps)): ?>
                    <div class="card card-warning card-outline shadow-sm collapsed-card">
                        <div class="card-header">
                            <h3 class="card-title">
                                <i class="fas fa-exclamation-circle mr-1 text-warning"></i>
                                No.CP Tidak Ditemukan (<?= count($notFoundCps) ?>)
                            </h3>
                            <div class="card-tools">
                                <button type="button" class="btn btn-tool" data-card-widget="collapse" title="Tampilkan / Sembunyikan">
                                    <i class="fas fa-plus"></i>
                                </button>
                            </div>
                        </div>
                        <div class="card-body">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <span class="text-muted small">Daftar No.CP tidak ditemukan pada workcenter 111:</span>
                                <button type="button" id="btnCopyNotFound" class="btn btn-outline-secondary btn-xs">
                                    <i class="fas fa-copy mr-1"></i> Copy
                                </button>
                            </div>
                            <div id="notFoundCpList" class="cp-not-found-box"><?= htmlspecialchars(implode("\n", $notFoundCps), ENT_QUOTES, 'UTF-8') ?></div>
                        </div>
                    </div>
                <?php endif; ?>

                <div class="card shadow-sm">
                    <div class="card-header bg-<?= htmlspecialchars($themeColor, ENT_QUOTES, 'UTF-8') ?> text-white d-flex justify-content-between align-items-center flex-wrap">
                        <h3 class="card-title mb-0">
                            <i class="fas fa-table mr-1"></i> Hasil Status Routing CP (<?= count($rows) ?> data)
                        </h3>
                        <?php if (!empty($rows)): ?>
                            <div class="card-tools ml-auto d-flex flex-wrap" style="gap: .35rem;">
                                <button type="button" id="btnExportExcel" class="btn btn-success btn-xs shadow-sm">
                                    <i class="fas fa-file-excel mr-1"></i> Export Excel (.xlsx)
                                </button>
                                <button type="button" id="btnExportPdf" class="btn btn-danger btn-xs shadow-sm">
                                    <i class="fas fa-file-pdf mr-1"></i> Export PDF (.pdf)
                                </button>
                            </div>
                        <?php endif; ?>
                    </div>
                    <div class="card-body">
                        <?php if (!empty($rows)): ?>
                            <div class="table-responsive">
                                <table id="cpRoutingTable" class="table table-bordered table-sm">
                                    <thead class="thead-dark">
                                        <tr class="text-center align-middle">
                                            <th style="width: 45px;">No</th>
                                            <th>No.CP</th>
                                            <th>Label</th>
                                            <th>Cust Color</th>
                                            <th>Kode Lab</th>
                                            <th>Color Name</th>
                                            <th>Qty</th>
                                            <th>Sudah Ditembak di</th>
                                            <th>Posisi</th>
                                            <th>Keterangan</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($rows as $idx => $row): ?>
                                            <?php
                                            $isDone = isCpResultVpk($row);
                                            $rowClass = $isDone ? 'cp-row-done' : 'cp-row-pending';
                                            $badgeClass = $isDone ? 'badge-success' : 'badge-danger';
                                            $qtyDisplay = formatCpQty($row['qty'] ?? null);
                                            $qtyRawSort = ($row['qty'] !== null && $row['qty'] !== '') ? (string) $row['qty'] : '-1';
                                            ?>
                                            <tr class="<?= $rowClass ?>">
                                                <td class="text-center align-middle"><?= $idx + 1 ?></td>
                                                <td class="align-middle text-monospace font-weight-bold"><?= htmlspecialchars((string) ($row['no_cp'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                                                <td class="align-middle"><?= htmlspecialchars((string) ($row['label'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                                                <td class="align-middle text-monospace"><?= htmlspecialchars((string) ($row['cust_color'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                                                <td class="align-middle text-monospace"><?= htmlspecialchars((string) ($row['kode_lab'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                                                <td class="align-middle"><?= htmlspecialchars((string) ($row['color_name'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                                                <td class="text-right align-middle text-monospace" data-order="<?= htmlspecialchars($qtyRawSort, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($qtyDisplay, ENT_QUOTES, 'UTF-8') ?></td>
                                                <td class="align-middle"><?= htmlspecialchars((string) ($row['sudah_ditembak_di'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                                                <td class="align-middle"><?= htmlspecialchars((string) ($row['posisi'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                                                <td class="text-center align-middle">
                                                    <span class="badge <?= $badgeClass ?>"><?= htmlspecialchars((string) ($row['keterangan'] ?? ''), ENT_QUOTES, 'UTF-8') ?></span>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php else: ?>
                            <div class="alert alert-info mb-0">
                                <i class="fas fa-info-circle mr-1"></i>
                                Tidak ada data ditemukan untuk daftar <code>No.CP</code> yang dimasukkan.
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>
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
    const searchedCpInput = <?= json_encode($rawCpInput, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;

    function countUniqueCps(rawText) {
        const trimmed = (rawText || '').trim();
        if (!trimmed) {
            return 0;
        }
        return new Set(trimmed.split(/[\s,]+/).filter(Boolean)).size;
    }

    $('#cpnos').on('input', function () {
        $('#inputCpCount').text(countUniqueCps(this.value));
    });

    $('#cpSearchForm').on('submit', function () {
        const $btn = $('#btnSubmitSearch');
        setTimeout(function () {
            $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin mr-1"></i> Memproses...');
        }, 0);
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
        let ok = false;
        try {
            ok = document.execCommand('copy');
        } catch (err) {
            ok = false;
        }
        $temp.remove();
        showToast(ok ? 'success' : 'error', ok ? label + ' disalin ke clipboard.' : 'Gagal menyalin.');
    }

    $('#btnCopyNotFound').on('click', function () {
        copyTextToClipboard($('#notFoundCpList').text().trim(), 'Daftar No.CP tidak ditemukan');
    });

    function submitExportForm(endpointUrl) {
        if (!searchedCpInput || !searchedCpInput.trim()) {
            showToast('warning', 'Tidak ada data untuk diekspor.');
            return;
        }
        const $form = $('<form>', {
            action: endpointUrl,
            method: 'post',
            target: '_blank',
            style: 'display:none;'
        });
        $form.append($('<textarea>', { name: 'cpnos' }).val(searchedCpInput));
        $('body').append($form);
        $form.submit();
        $form.remove();
    }

    $('#btnExportExcel').on('click', function () {
        submitExportForm('export_excel.php');
    });

    $('#btnExportPdf').on('click', function () {
        submitExportForm('export_pdf.php');
    });

    if ($('#cpRoutingTable').length > 0) {
        const dataTable = $('#cpRoutingTable').DataTable({
            responsive: false,
            autoWidth: false,
            pageLength: 25,
            lengthMenu: [[10, 25, 50, 100, 250, -1], [10, 25, 50, 100, 250, 'Semua']],
            order: [],
            columnDefs: [
                { orderable: false, searchable: false, targets: [0] }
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
            const info = dataTable.page.info();
            $('#cpRoutingTable tbody tr').each(function (idx) {
                $(this).find('td').eq(0).text(info.start + idx + 1);
            });
        });
    }
});
</script>
