<?php

/**
 * Helper functions for bulk prdnmbr CP routing & Verpacking status lookup (workcenterid = 111).
 */

const CP_ROUTING_CHUNK_SIZE = 5000;
const CP_ROUTING_WORKCENTER_ID = 111;

/**
 * Parse multi-line, comma-, tab-, or space-delimited CP numbers into a unique ordered list.
 */
function parseCpNumbers(string $rawInput): array
{
    $trimmed = trim($rawInput);
    if ($trimmed === '') {
        return [];
    }

    $tokens = preg_split('/[\s,]+/', $trimmed, -1, PREG_SPLIT_NO_EMPTY);
    if ($tokens === false) {
        return [];
    }

    $unique = [];
    $seen = [];
    foreach ($tokens as $token) {
        $cpNo = trim($token);
        if ($cpNo === '' || isset($seen[$cpNo])) {
            continue;
        }
        $seen[$cpNo] = true;
        $unique[] = $cpNo;
    }

    return $unique;
}

/**
 * Fetch CP routing and Verpacking completion rows for one chunk of CP numbers.
 */
function fetchCpRoutingChunk(PDO $conn3, array $cpChunk): array
{
    if (empty($cpChunk)) {
        return [];
    }

    $placeholders = implode(',', array_fill(0, count($cpChunk), '?'));
    // Filter target_hd first, put fgusedtype='A' inside LEFT JOIN so early CPs without resultmat stay visible.
    $sql = "
        WITH target_hd AS (
            SELECT productionhdid, prdnmbr, colorid, prodid
            FROM pdproductionhd
            WHERE workcenterid = " . CP_ROUTING_WORKCENTER_ID . "
              AND prdnmbr IN ($placeholders)
        ),
        last_process AS (
            SELECT r.productionhdid, MAX(r.rtgseq) AS current_rtgseq
            FROM pdproductionrtg r
            INNER JOIN target_hd th ON th.productionhdid = r.productionhdid
            WHERE r.prdqty > 0
            GROUP BY r.productionhdid
        ),
        routing_base AS (
            SELECT DISTINCT
                th.prdnmbr AS no_cp,
                ptd.labeljual AS label,
                ptd.cuscolor AS cust_color,
                cm.colorcode AS kode_lab,
                cm.colorname AS color_name,
                rm.matqty AS qty,
                r1.rtgname AS sudah_ditembak_di,
                CASE
                    WHEN a.fgresult = 'F' AND COALESCE(a.fgrework, 'N') <> 'Y' THEN r1.rtgname
                    WHEN r2.rtgname IS NULL THEN r1.rtgname
                    ELSE r2.rtgname
                END AS posisi
            FROM target_hd th
            LEFT JOIN pdcolorms cm ON th.colorid = cm.colormsid
            LEFT JOIN smprodtechdata ptd ON th.prodid = ptd.prodid
            LEFT JOIN pdresultmat rm ON th.productionhdid = rm.productionhdid AND rm.fgusedtype = 'A'
            LEFT JOIN last_process lp ON th.productionhdid = lp.productionhdid
            LEFT JOIN pdproductionrtg a ON a.productionhdid = lp.productionhdid AND a.rtgseq = lp.current_rtgseq
            LEFT JOIN pdrtgms r1 ON a.rtgmsid = r1.rtgmsid
            LEFT JOIN pdproductionrtg b ON b.productionhdid = a.productionhdid AND b.rtgseq = a.rtgseq + 1
            LEFT JOIN pdrtgms r2 ON b.rtgmsid = r2.rtgmsid
        )
        SELECT
            no_cp,
            label,
            cust_color,
            kode_lab,
            color_name,
            qty,
            sudah_ditembak_di,
            posisi,
            CASE
                WHEN UPPER(TRIM(COALESCE(sudah_ditembak_di, ''))) = 'VERPACKING'
                 AND UPPER(TRIM(COALESCE(posisi, ''))) = 'VERPACKING'
                THEN 'Sudah Result VPK'
                ELSE 'Belum Result VPK'
            END AS keterangan
        FROM routing_base
    ";

    $stmt = $conn3->prepare($sql);
    $stmt->execute(array_values($cpChunk));

    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Order fetched rows according to the user's pasted CP number sequence.
 */
function orderCpRowsByInput(array $rows, array $cpNumbers): array
{
    if (empty($cpNumbers) || count($rows) <= 1) {
        return $rows;
    }

    $rank = array_flip(array_values($cpNumbers));
    usort($rows, static function (array $a, array $b) use ($rank): int {
        $rankA = $rank[(string) ($a['no_cp'] ?? '')] ?? PHP_INT_MAX;
        $rankB = $rank[(string) ($b['no_cp'] ?? '')] ?? PHP_INT_MAX;
        return $rankA <=> $rankB;
    });

    return $rows;
}

/**
 * Fetch CP routing summary, status counts, and missing CP numbers.
 *
 * @return array{
 *   rows: array<int, array<string, mixed>>,
 *   not_found_cps: array<int, string>,
 *   counts: array{total_input: int, found: int, sudah_vpk: int, belum_vpk: int, not_found: int}
 * }
 */
function fetchCpRoutingSummary(PDO $conn3, array $cpNumbers): array
{
    if (empty($cpNumbers)) {
        return [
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
    }

    $rows = [];
    foreach (array_chunk($cpNumbers, CP_ROUTING_CHUNK_SIZE) as $chunk) {
        foreach (fetchCpRoutingChunk($conn3, $chunk) as $row) {
            $rows[] = $row;
        }
    }

    $rows = orderCpRowsByInput($rows, $cpNumbers);

    $foundCpSet = [];
    $sudahVpk = 0;
    $belumVpk = 0;
    foreach ($rows as $row) {
        $foundCpSet[(string) ($row['no_cp'] ?? '')] = true;
        if (isCpResultVpk($row)) {
            $sudahVpk++;
        } else {
            $belumVpk++;
        }
    }

    $notFoundCps = [];
    foreach ($cpNumbers as $cpNo) {
        if (!isset($foundCpSet[$cpNo])) {
            $notFoundCps[] = $cpNo;
        }
    }

    return [
        'rows' => $rows,
        'not_found_cps' => $notFoundCps,
        'counts' => [
            'total_input' => count($cpNumbers),
            'found' => count($foundCpSet),
            'sudah_vpk' => $sudahVpk,
            'belum_vpk' => $belumVpk,
            'not_found' => count($notFoundCps),
        ],
    ];
}

/**
 * Check whether a CP routing row is completed at Verpacking.
 */
function isCpResultVpk(array $row): bool
{
    return (string) ($row['keterangan'] ?? '') === 'Sudah Result VPK';
}

/**
 * Format Qty cleanly without trailing decimal zeros.
 */
function formatCpQty($qty): string
{
    if ($qty === null || $qty === '') {
        return '-';
    }

    $formatted = number_format((float) $qty, 4, '.', ',');
    if (strpos($formatted, '.') !== false) {
        $formatted = rtrim(rtrim($formatted, '0'), '.');
    }

    return $formatted;
}

/**
 * Canonical column labels shared across the web table, Excel export, and PDF export.
 */
function getCpExportColumns(): array
{
    return [
        'No.CP',
        'Label',
        'Cust Color',
        'Kode Lab',
        'Color Name',
        'Qty',
        'Sudah Ditembak di',
        'Posisi',
        'Keterangan',
    ];
}

/**
 * Authenticate and load CP routing rows from a POST export request.
 */
function resolveCpExportRowsFromRequest(PDO $conn3): array
{
    if (!isset($_SESSION['UserName'])) {
        http_response_code(401);
        die('Silakan login terlebih dahulu!');
    }

    $rawCpInput = (string) ($_POST['cpnos'] ?? '');
    $parsedCpNos = parseCpNumbers($rawCpInput);
    if (empty($parsedCpNos)) {
        http_response_code(422);
        die('Daftar No.CP tidak boleh kosong.');
    }

    $summary = fetchCpRoutingSummary($conn3, $parsedCpNos);

    return $summary['rows'];
}
