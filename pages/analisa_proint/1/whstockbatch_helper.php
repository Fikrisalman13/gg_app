<?php

/**
 * Helper functions for querying active (non-zero stock delta) rows from public.whstockbatch.
 */

const STOCK_BATCH_CHUNK_SIZE = 500;
const STOCK_BATCH_MENU_ID = 1377;

/**
 * Enforce SMGroupTrustee CanView permission for the whstockbatch menu (MenuId 1377).
 */
function assertStockBatchMenuAccess($conn, int $menuId = STOCK_BATCH_MENU_ID): void
{
    $groupId = $_SESSION['GroupId'] ?? null;
    $sql = 'SELECT TOP 1 CanView FROM dbo.SMGroupTrustee WHERE GroupId = ? AND MenuId = ?';
    $stmt = sqlsrv_query($conn, $sql, [$groupId, $menuId]);
    $permissions = ($stmt && ($row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC))) ? $row : [];
    if ($stmt) {
        sqlsrv_free_stmt($stmt);
    }

    if (isset($permissions['CanView']) && (int) $permissions['CanView'] === 0) {
        http_response_code(403);
        die('Anda tidak memiliki hak untuk melihat halaman ini.');
    }
}

/**
 * Parse multi-line, comma-, tab-, or space-delimited batch numbers into a unique ordered list.
 */
function parseBatchNumbers(string $rawInput): array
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
        $batchNo = trim($token);
        if ($batchNo === '' || isset($seen[$batchNo])) {
            continue;
        }
        $seen[$batchNo] = true;
        $unique[] = $batchNo;
    }

    return $unique;
}

/**
 * Fetch up to one non-zero row per batchno (latest upddate, highest stockbatchid) for one chunk.
 */
function fetchActiveBatchChunk(PDO $conn3, array $batchChunk): array
{
    if (empty($batchChunk)) {
        return [];
    }

    $placeholders = implode(',', array_fill(0, count($batchChunk), '?'));
    // DISTINCT ON keeps only the newest non-zero row per batchno while still leveraging i_whstockbatch_batchno.
    $sql = "
        SELECT DISTINCT ON (sb.batchno)
            sb.stockbatchid,
            sb.compid,
            c.compcode,
            c.compname,
            sb.wrhsid,
            w.wrhscode,
            w.wrhsname,
            sb.wrhslocid,
            wl.wrhslocationcode,
            wl.wrhslocationname,
            sb.prodid,
            p.prodcode,
            p.prodname,
            sb.batchno,
            sb.expdate,
            sb.stockinqty,
            sb.stockoutqty,
            (COALESCE(sb.stockinqty, 0) - COALESCE(sb.stockoutqty, 0)) AS diff_qty,
            sb.stduomid,
            u.uomcode,
            u.uomname,
            sb.balance,
            sb.upddate,
            sb.upduser,
            sb.updflag,
            sb.lot
        FROM whstockbatch sb
        LEFT JOIN smcompany c ON c.compid = sb.compid
        LEFT JOIN whwrhs w ON w.wrhsid = sb.wrhsid
        LEFT JOIN whwrhslocation wl ON wl.wrhslocationid = sb.wrhslocid
        LEFT JOIN smproduct p ON p.prodid = sb.prodid
        LEFT JOIN smuom u ON u.uomid = sb.stduomid
        WHERE sb.batchno IN ($placeholders)
          AND (COALESCE(sb.stockinqty, 0) - COALESCE(sb.stockoutqty, 0)) <> 0
        ORDER BY sb.batchno, sb.upddate DESC, sb.stockbatchid DESC
    ";

    $stmt = $conn3->prepare($sql);
    $stmt->execute(array_values($batchChunk));

    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Check which batch numbers exist in whstockbatch regardless of stock delta.
 */
function fetchExistingBatchChunk(PDO $conn3, array $batchChunk): array
{
    if (empty($batchChunk)) {
        return [];
    }

    $placeholders = implode(',', array_fill(0, count($batchChunk), '?'));
    $sql = "SELECT DISTINCT batchno FROM whstockbatch WHERE batchno IN ($placeholders)";
    $stmt = $conn3->prepare($sql);
    $stmt->execute(array_values($batchChunk));

    return $stmt->fetchAll(PDO::FETCH_COLUMN);
}

/**
 * Fetch active non-zero stock batch rows and classify unmatched input batches.
 *
 * @return array{rows: array<int, array<string, mixed>>, zero_diff_batches: array<int, string>, not_found_batches: array<int, string>}
 */
function fetchStockBatchSummary(PDO $conn3, array $batchNos): array
{
    if (empty($batchNos)) {
        return [
            'rows' => [],
            'zero_diff_batches' => [],
            'not_found_batches' => [],
        ];
    }

    $activeByBatch = [];
    foreach (array_chunk($batchNos, STOCK_BATCH_CHUNK_SIZE) as $chunk) {
        foreach (fetchActiveBatchChunk($conn3, $chunk) as $row) {
            $activeByBatch[(string) $row['batchno']] = $row;
        }
    }

    $rows = array_values($activeByBatch);
    usort($rows, static function (array $a, array $b): int {
        $dateCmp = strcmp((string) ($b['upddate'] ?? ''), (string) ($a['upddate'] ?? ''));
        if ($dateCmp !== 0) {
            return $dateCmp;
        }
        return ((int) ($b['stockbatchid'] ?? 0)) <=> ((int) ($a['stockbatchid'] ?? 0));
    });

    $remaining = [];
    foreach ($batchNos as $batchNo) {
        if (!isset($activeByBatch[$batchNo])) {
            $remaining[] = $batchNo;
        }
    }

    $existingRemaining = [];
    foreach (array_chunk($remaining, STOCK_BATCH_CHUNK_SIZE) as $chunk) {
        foreach (fetchExistingBatchChunk($conn3, $chunk) as $foundBatch) {
            $existingRemaining[(string) $foundBatch] = true;
        }
    }

    $zeroDiffBatches = [];
    $notFoundBatches = [];
    foreach ($remaining as $batchNo) {
        if (isset($existingRemaining[$batchNo])) {
            $zeroDiffBatches[] = $batchNo;
        } else {
            $notFoundBatches[] = $batchNo;
        }
    }

    return [
        'rows' => $rows,
        'zero_diff_batches' => $zeroDiffBatches,
        'not_found_batches' => $notFoundBatches,
    ];
}

/**
 * Format a PostgreSQL timestamp string to second precision for table display.
 */
function formatStockBatchDateTime(?string $timestamp): string
{
    if ($timestamp === null || trim($timestamp) === '') {
        return '-';
    }

    $parsed = strtotime($timestamp);
    if ($parsed === false) {
        return $timestamp;
    }

    return date('Y-m-d H:i:s', $parsed);
}
