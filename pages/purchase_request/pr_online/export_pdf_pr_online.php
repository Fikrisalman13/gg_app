<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$rootPath = dirname(__DIR__, 3);
require_once $rootPath . '/vendor/autoload.php';
require_once $rootPath . '/koneksi.php';
require_once $rootPath . '/koneksi3.php';
require_once __DIR__ . '/pr_online_sync_helper.php';

use Mpdf\Mpdf;
use Mpdf\Output\Destination;

date_default_timezone_set('Asia/Jakarta');

// Validasi autentikasi login
if (empty($_SESSION['UserName'])) {
    http_response_code(403);
    die('Akses ditolak: Silakan login terlebih dahulu untuk mengekspor data.');
}

$groupId = (int)($_SESSION['GroupId'] ?? 0);
$menuId  = 1355; // PR Online

// Cek hak akses lihat
$permStmt = sqlsrv_query(
    $conn,
    'SELECT TOP 1 CanView FROM dbo.SMGroupTrustee WHERE GroupId = ? AND MenuId = ?',
    [$groupId, $menuId]
);
$permissions = $permStmt ? sqlsrv_fetch_array($permStmt, SQLSRV_FETCH_ASSOC) : [];
$canView = !empty($permissions['CanView']) || $groupId === 1;
if (!$canView) {
    http_response_code(403);
    die('Akses ditolak: Anda tidak memiliki hak akses untuk melihat laporan ini.');
}

// Pastikan schema & sinkronisasi No PO terbaru dari ERP
ensurePrOnlinePoSchema($conn);
syncPoFromErp($conn, $conn3);

// Parameter filter (mengikuti form filter pr_online.php)
$dateFrom     = trim($_GET['date_from'] ?? '');
$dateTo       = trim($_GET['date_to'] ?? '');
$filterStatus = trim($_GET['filter_status'] ?? '');

$whereClauses = [];
$queryParams  = [];

if ($dateFrom !== '') {
    $whereClauses[] = 'h.ppdate >= ?';
    $queryParams[]  = $dateFrom;
}
if ($dateTo !== '') {
    $whereClauses[] = 'h.ppdate <= ?';
    $queryParams[]  = $dateTo;
}
if ($filterStatus !== '') {
    $whereClauses[] = "ISNULL(h.status_pengerjaan, 'Belum Dikerjakan') = ?";
    $queryParams[]  = $filterStatus;
}

$whereSql = !empty($whereClauses) ? ('WHERE ' . implode(' AND ', $whereClauses)) : '';

$sql = "SELECT
            h.ppnmbr,
            h.ppdate,
            ISNULL(h.status_pengerjaan, 'Belum Dikerjakan') AS header_status,
            h.pic_name,
            d.ppprodname,
            d.ppqty,
            d.uomname,
            d.ppproddesc,
            d.no_po,
            d.po_date
        FROM dbo.pr_online_detail d
        INNER JOIN dbo.pr_online_header h ON d.header_id = h.id
        $whereSql
        ORDER BY h.id DESC, d.ppdtseq ASC, d.id ASC";

$stmt = sqlsrv_query($conn, $sql, $queryParams);
if ($stmt === false) {
    die('Gagal mengambil data PR Online: ' . htmlspecialchars(print_r(sqlsrv_errors(), true)));
}

$rows = [];
while ($r = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
    $rows[] = $r;
}
sqlsrv_free_stmt($stmt);

$e = static fn($v) => htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');

$formatDateId = static function ($val): string {
    if (empty($val)) {
        return '-';
    }
    if ($val instanceof DateTime) {
        return $val->format('d/m/Y');
    }
    $ts = strtotime((string)$val);
    return $ts ? date('d/m/Y', $ts) : '-';
};

$formatQtyWithUnit = static function ($qtyVal, $uomVal): string {
    $qty = (float)($qtyVal ?? 0);
    $qtyStr = (floor($qty) == $qty)
        ? number_format($qty, 0, ',', '.')
        : number_format($qty, 2, ',', '.');
    $uom = trim((string)($uomVal ?? ''));
    return ($uom !== '' && $uom !== '-') ? ($qtyStr . ' ' . $uom) : $qtyStr;
};

// Info filter untuk header laporan
$periodeText = 'Semua Tanggal';
if ($dateFrom !== '' && $dateTo !== '') {
    $periodeText = $formatDateId($dateFrom) . ' s/d ' . $formatDateId($dateTo);
} elseif ($dateFrom !== '') {
    $periodeText = 'Mulai ' . $formatDateId($dateFrom);
} elseif ($dateTo !== '') {
    $periodeText = 'Sampai ' . $formatDateId($dateTo);
}

$statusFilterLabel = 'Semua Status';
if ($filterStatus === 'Belum Dikerjakan') {
    $statusFilterLabel = 'Menunggu Approval Checkout';
} elseif ($filterStatus !== '') {
    $statusFilterLabel = $filterStatus;
}

$printedAt = date('d/m/Y H:i');

$statusCounts = [
    'Menunggu Approval Checkout' => 0,
    'Sedang Dikerjakan'          => 0,
    'Selesai'                    => 0,
];

$rowsHtml = '';
if (empty($rows)) {
    $rowsHtml = '<tr><td colspan="9" class="text-center" style="padding: 14px;">Tidak ada data PR Online yang sesuai dengan filter.</td></tr>';
} else {
    $no = 1;
    foreach ($rows as $row) {
        $itemNoPo = trim((string)($row['no_po'] ?? ''));
        $hdrStatus = trim((string)($row['header_status'] ?? 'Belum Dikerjakan'));

        if ($itemNoPo !== '') {
            $rowStatus = 'Selesai';
        } elseif ($hdrStatus === 'Sedang Dikerjakan') {
            $rowStatus = 'Sedang Dikerjakan';
        } else {
            $rowStatus = 'Menunggu Approval Checkout';
        }
        $statusCounts[$rowStatus]++;

        $noPr    = trim((string)($row['ppnmbr'] ?? '-'));
        $prod    = trim((string)($row['ppprodname'] ?? '-'));
        $qtyText = $formatQtyWithUnit($row['ppqty'] ?? 0, $row['uomname'] ?? '');
        $ket     = trim((string)($row['ppproddesc'] ?? ''));
        $ketHtml = $ket !== '' ? nl2br($e($ket)) : '-';
        $noPoOut = $itemNoPo !== '' ? $itemNoPo : '-';
        $tglPo   = $itemNoPo !== '' ? $formatDateId($row['po_date'] ?? null) : '-';
        $pic     = trim((string)($row['pic_name'] ?? ''));
        $picOut  = $pic !== '' ? $pic : '-';

        $rowsHtml .= '
            <tr>
                <td class="text-center">' . ($no++) . '</td>
                <td class="text-center nowrap">' . $e($noPr) . '</td>
                <td class="text-center">' . $e($rowStatus) . '</td>
                <td>' . $e($prod) . '</td>
                <td class="text-right nowrap">' . $e($qtyText) . '</td>
                <td>' . $ketHtml . '</td>
                <td class="text-center nowrap">' . $e($noPoOut) . '</td>
                <td class="text-center nowrap">' . $e($tglPo) . '</td>
                <td class="text-center">' . $e($picOut) . '</td>
            </tr>
        ';
    }
}

$html = '
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <style>
        body {
            font-family: sans-serif;
            font-size: 9pt;
            color: #000000;
            background-color: #ffffff;
        }
        .header-wrap {
            border-bottom: 1px solid #000000;
            padding-bottom: 6px;
            margin-bottom: 8px;
        }
        .report-title {
            font-size: 13pt;
            font-weight: bold;
            text-align: center;
            color: #000000;
            margin: 0 0 6px 0;
        }
        .meta-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 8.5pt;
            color: #000000;
        }
        .meta-table td {
            border: none;
            padding: 1px 0;
        }
        .data-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 8.5pt;
            color: #000000;
        }
        .data-table th,
        .data-table td {
            border: 1px solid #000000;
            padding: 4px 6px;
            vertical-align: top;
            color: #000000;
        }
        .data-table thead th {
            background-color: #ffffff;
            color: #000000;
            font-weight: bold;
            text-align: center;
            vertical-align: middle;
        }
        .text-center { text-align: center; }
        .text-right  { text-align: right; }
        .nowrap      { white-space: nowrap; }
        .summary-wrap {
            margin-top: 12px;
            page-break-inside: avoid;
        }
        .summary-title {
            font-size: 9pt;
            font-weight: bold;
            margin-bottom: 4px;
            color: #000000;
        }
        .summary-table {
            width: 320px;
            border-collapse: collapse;
            font-size: 8.5pt;
            color: #000000;
        }
        .summary-table th,
        .summary-table td {
            border: 1px solid #000000;
            padding: 4px 6px;
            color: #000000;
            background-color: #ffffff;
        }
        .summary-table th {
            font-weight: bold;
            text-align: center;
        }
        .summary-total td {
            font-weight: bold;
        }
    </style>
</head>
<body>
    <div class="header-wrap">
        <div class="report-title">LAPORAN PENGERJAAN PR ONLINE</div>
        <table class="meta-table">
            <tr>
                <td style="width: 100%;"><strong>Periode Tgl PR:</strong> ' . $e($periodeText) . ' &nbsp;|&nbsp; <strong>Filter Status:</strong> ' . $e($statusFilterLabel) . '</td>
            </tr>
        </table>
    </div>

    <table class="data-table">
        <thead>
            <tr>
                <th style="width: 28px;">No</th>
                <th style="width: 92px;">No PR</th>
                <th style="width: 112px;">Status Pengerjaan</th>
                <th style="width: 175px;">Nama Product</th>
                <th style="width: 65px;">Qty</th>
                <th>Keterangan Product</th>
                <th style="width: 95px;">No PO</th>
                <th style="width: 68px;">Tgl PO</th>
                <th style="width: 88px;">PIC</th>
            </tr>
        </thead>
        <tbody>
            ' . $rowsHtml . '
        </tbody>
    </table>

    <div class="summary-wrap">
        <div class="summary-title">Summary Status Pengerjaan</div>
        <table class="summary-table">
            <thead>
                <tr>
                    <th>Status Pengerjaan</th>
                    <th style="width: 75px;">Total</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td>Menunggu Approval Checkout</td>
                    <td class="text-right">' . number_format($statusCounts['Menunggu Approval Checkout'], 0, ',', '.') . '</td>
                </tr>
                <tr>
                    <td>Sedang Dikerjakan</td>
                    <td class="text-right">' . number_format($statusCounts['Sedang Dikerjakan'], 0, ',', '.') . '</td>
                </tr>
                <tr>
                    <td>Selesai</td>
                    <td class="text-right">' . number_format($statusCounts['Selesai'], 0, ',', '.') . '</td>
                </tr>
                <tr class="summary-total">
                    <td>Total Keseluruhan</td>
                    <td class="text-right">' . number_format(count($rows), 0, ',', '.') . '</td>
                </tr>
            </tbody>
        </table>
    </div>
</body>
</html>
';

$mpdf = new Mpdf([
    'mode'          => 'utf-8',
    'format'        => 'A4-L',
    'margin_left'   => 10,
    'margin_right'  => 10,
    'margin_top'    => 10,
    'margin_bottom' => 14,
]);
$mpdf->SetTitle('LAPORAN PENGERJAAN PR ONLINE');
$mpdf->SetFooter('LAPORAN PENGERJAAN PR ONLINE|Dicetak: ' . $printedAt . '|Halaman {PAGENO} dari {nbpg}');
$mpdf->WriteHTML($html);

while (ob_get_level() > 0) {
    ob_end_clean();
}

$mpdf->Output('Laporan_Pengerjaan_PR_Online_' . date('Ymd_His') . '.pdf', Destination::INLINE);
exit;
