<?php

use Mpdf\Mpdf;
use Mpdf\Output\Destination;

/**
 * Build data-only HTML table markup for PDF export (no extra title, metadata, or summary).
 */
function buildCpRoutingPdfHtml(array $rows): string
{
    $headers = getCpExportColumns();
    $colWidths = ['14%', '9%', '9%', '12%', '14%', '7%', '12%', '11%', '12%'];

    $theadCells = '';
    foreach ($headers as $idx => $label) {
        $w = $colWidths[$idx] ?? '11%';
        $align = ($idx === 5) ? 'text-align: right;' : 'text-align: center;';
        $theadCells .= '<th style="width: ' . $w . '; ' . $align . '">' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '</th>';
    }

    $tbodyRows = '';
    if (empty($rows)) {
        $tbodyRows = '<tr><td colspan="9" style="text-align: center; color: #6b7280; padding: 10px;">Tidak ada data ditemukan.</td></tr>';
    } else {
        foreach ($rows as $row) {
            $isVpkDone = isCpResultVpk($row);
            $rowStyle = $isVpkDone
                ? 'background-color: #d1fae5; color: #111827;'
                : 'background-color: #fee2e2; color: #111827;';
            $statusStyle = $isVpkDone
                ? 'font-weight: bold; color: #065f46;'
                : 'font-weight: bold; color: #991b1b;';

            $cells = [
                htmlspecialchars((string) ($row['no_cp'] ?? ''), ENT_QUOTES, 'UTF-8'),
                htmlspecialchars((string) ($row['label'] ?? ''), ENT_QUOTES, 'UTF-8'),
                htmlspecialchars((string) ($row['cust_color'] ?? ''), ENT_QUOTES, 'UTF-8'),
                htmlspecialchars((string) ($row['kode_lab'] ?? ''), ENT_QUOTES, 'UTF-8'),
                htmlspecialchars((string) ($row['color_name'] ?? ''), ENT_QUOTES, 'UTF-8'),
                htmlspecialchars(formatCpQty($row['qty'] ?? null), ENT_QUOTES, 'UTF-8'),
                htmlspecialchars((string) ($row['sudah_ditembak_di'] ?? ''), ENT_QUOTES, 'UTF-8'),
                htmlspecialchars((string) ($row['posisi'] ?? ''), ENT_QUOTES, 'UTF-8'),
                htmlspecialchars((string) ($row['keterangan'] ?? ''), ENT_QUOTES, 'UTF-8'),
            ];

            $tbodyRows .= '<tr style="' . $rowStyle . '">';
            foreach ($cells as $idx => $cellHtml) {
                $tdStyle = '';
                if ($idx === 0) {
                    $tdStyle = 'font-weight: bold;';
                } elseif ($idx === 5) {
                    $tdStyle = 'text-align: right;';
                } elseif ($idx === 8) {
                    $tdStyle = $statusStyle;
                }
                $tbodyRows .= '<td style="' . $tdStyle . '">' . $cellHtml . '</td>';
            }
            $tbodyRows .= '</tr>';
        }
    }

    return <<<HTML
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<style>
    body {
        font-family: Arial, Helvetica, sans-serif;
        font-size: 8.5pt;
        color: #111827;
        margin: 0;
        padding: 0;
    }
    table {
        width: 100%;
        border-collapse: collapse;
        table-layout: fixed;
    }
    thead {
        display: table-header-group;
    }
    tr {
        page-break-inside: avoid;
    }
    th {
        background-color: #1f4e78;
        color: #ffffff;
        font-weight: bold;
        border: 0.6pt solid #1e3a5f;
        padding: 5px 5px;
        font-size: 8.5pt;
    }
    td {
        border: 0.5pt solid #cbd5e1;
        padding: 4px 5px;
        font-size: 8.3pt;
        vertical-align: middle;
        word-wrap: break-word;
    }
</style>
</head>
<body>
<table>
    <thead>
        <tr>{$theadCells}</tr>
    </thead>
    <tbody>
        {$tbodyRows}
    </tbody>
</table>
</body>
</html>
HTML;
}

/**
 * Render the data-only CP routing table to Landscape A4 PDF binary bytes via Mpdf.
 */
function renderCpRoutingPdfBinary(array $rows): string
{
    $mpdf = new Mpdf([
        'mode' => 'utf-8',
        'format' => 'A4-L',
        'margin_top' => 6,
        'margin_bottom' => 6,
        'margin_left' => 6,
        'margin_right' => 6,
    ]);
    $mpdf->SetTitle('Status CP Verpacking');
    $mpdf->WriteHTML(buildCpRoutingPdfHtml($rows));

    return $mpdf->Output('', Destination::STRING_RETURN);
}
