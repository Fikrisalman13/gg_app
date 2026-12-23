<?php

/**
 * Audit helper comparing Legacy DB (koneksi3lama.php) chemical material usage
 * (m.fgusedtype = 'G', h.prdcenterid = 53, locked 2026-12-10..2026-12-18) against
 * New DB (koneksi3.php) for matching CPs in pdproductionhd.
 */

const OBAT_LAMA_REF_START_DATE = '2026-12-10';
const OBAT_LAMA_REF_END_DATE = '2026-12-18';
const OBAT_PRDCENTER_ID = 53;
const OBAT_MENU_ID = 1381;

const OBAT_FGSTATUS_ALL = 'ALL';
const OBAT_FGSTATUS_NON_CANCEL = 'NON_CANCEL';
const OBAT_FGSTATUS_CLOSE_ONLY = 'CLOSE_ONLY';

const OBAT_DIFF_CP_KOSONG = 'CP_KOSONG_BARU';
const OBAT_DIFF_ITEM_HILANG = 'OBAT_HILANG_BARU';
const OBAT_DIFF_RTG_DILEWAT = 'RTG_DILEWAT_BARU';
const OBAT_ISSUE_FILTER_ALL = 'ALL';

/**
 * Return available DB Lama CP status filter options.
 *
 * @return array<string, string>
 */
function getObatFgstatusOptions(): array
{
    return [
        OBAT_FGSTATUS_ALL => 'Semua Status CP (U / X / F / V / C)',
        OBAT_FGSTATUS_NON_CANCEL => 'Kecualikan Cancel (Status selain C)',
        OBAT_FGSTATUS_CLOSE_ONLY => 'Hanya Status Close (X)',
    ];
}

/**
 * Return available audit issue filter options.
 *
 * @return array<string, string>
 */
function getObatIssueFilterOptions(): array
{
    return [
        OBAT_ISSUE_FILTER_ALL => 'Semua Temuan Obat Hilang (Default)',
        OBAT_DIFF_CP_KOSONG => 'CP Belum Ada Obat sama sekali di DB Baru',
        OBAT_DIFF_ITEM_HILANG => 'Sebagian Item Obat / Routing Hilang di DB Baru',
        OBAT_DIFF_RTG_DILEWAT => 'Routing Dilewat sampai Verpacking di DB Baru',
    ];
}

/**
 * Return UI and Excel styling metadata for each audit finding category.
 *
 * @return array<string, array<string, string>>
 */
function getObatDiffStatusCatalog(): array
{
    return [
        OBAT_DIFF_CP_KOSONG => [
            'code' => OBAT_DIFF_CP_KOSONG,
            'label' => 'CP Belum Ada Obat di Baru',
            'short_label' => 'CP Kosong Obat (Baru)',
            'badge_class' => 'badge-danger',
            'row_class' => 'obat-row-danger',
            'excel_bg' => 'FEE2E2',
            'excel_fg' => '991B1B',
        ],
        OBAT_DIFF_ITEM_HILANG => [
            'code' => OBAT_DIFF_ITEM_HILANG,
            'label' => 'Item Obat Hilang di Baru',
            'short_label' => 'Item Hilang (Baru)',
            'badge_class' => 'badge-warning',
            'row_class' => 'obat-row-warning',
            'excel_bg' => 'FEF3C7',
            'excel_fg' => '92400E',
        ],
        OBAT_DIFF_RTG_DILEWAT => [
            'code' => OBAT_DIFF_RTG_DILEWAT,
            'label' => 'Routing Dilewat (Verpacking)',
            'short_label' => 'Rtg Dilewat (Baru)',
            'badge_class' => 'badge-primary',
            'row_class' => 'obat-row-info',
            'excel_bg' => 'DBEAFE',
            'excel_fg' => '1E40AF',
        ],
    ];
}

/**
 * Look up UI/Excel metadata for an audit finding code.
 *
 * @return array<string, string>
 */
function getObatDiffStatusMeta(string $code): array
{
    $catalog = getObatDiffStatusCatalog();

    return $catalog[$code] ?? $catalog[OBAT_DIFF_CP_KOSONG];
}

/**
 * Evaluate strict CanView permission from a SMGroupTrustee row (must equal 1).
 *
 * @param array<string, mixed>|null $permissionRow
 */
function isObatPermissionRowViewAllowed(?array $permissionRow): bool
{
    if (!is_array($permissionRow) || !array_key_exists('CanView', $permissionRow)) {
        return false;
    }

    return (int) $permissionRow['CanView'] === 1;
}

/**
 * Check strict SMGroupTrustee CanView = 1 permission for Menu ID 1381.
 *
 * @param mixed $conn SQL Server connection resource from koneksi.php
 * @param mixed $groupId Optional GroupId override (defaults to $_SESSION['GroupId'])
 */
function hasObatMenuViewAccess($conn, $groupId = null, int $menuId = OBAT_MENU_ID): bool
{
    $resolvedGroupId = $groupId ?? ($_SESSION['GroupId'] ?? null);
    if (!$conn || !function_exists('sqlsrv_query') || $resolvedGroupId === null || $resolvedGroupId === '') {
        return false;
    }

    $sql = 'SELECT TOP 1 CanView FROM dbo.SMGroupTrustee WHERE GroupId = ? AND MenuId = ?';
    $stmt = sqlsrv_query($conn, $sql, [$resolvedGroupId, $menuId]);
    $row = ($stmt && ($fetched = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC))) ? $fetched : null;
    if ($stmt) {
        sqlsrv_free_stmt($stmt);
    }

    return isObatPermissionRowViewAllowed(is_array($row) ? $row : null);
}

/**
 * Enforce strict SMGroupTrustee CanView = 1 permission, returning HTTP 403 JSON or text on denial.
 *
 * @param mixed $conn SQL Server connection resource from koneksi.php
 */
function assertObatMenuAccess($conn, bool $jsonResponse = false, int $menuId = OBAT_MENU_ID): void
{
    if (hasObatMenuViewAccess($conn, null, $menuId)) {
        return;
    }

    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    http_response_code(403);

    $msg = "Anda tidak memiliki hak untuk mengakses halaman ini (Menu ID {$menuId}).";
    if ($jsonResponse) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'ok' => false,
            'error' => $msg,
        ], JSON_UNESCAPED_UNICODE);
    } else {
        echo $msg;
    }
    exit;
}

/**
 * Resolve workspace root directory containing koneksi3.php and koneksi3lama.php.
 */
function resolveObatRootDir(string $rootDir = ''): string
{
    $trimmed = rtrim($rootDir, "/\\");
    if ($trimmed !== '') {
        return $trimmed;
    }

    return dirname(__DIR__, 3);
}

/**
 * Parse PostgreSQL host and port from a PHP connection file without executing it.
 *
 * @return array{host: string, port: int}
 */
function parseObatPgHostPortFromFile(string $filePath): array
{
    $content = is_file($filePath) ? @file_get_contents($filePath) : false;
    $host = '';
    $port = 5432;

    if (is_string($content)) {
        if (preg_match('/host\s*=\s*["\']?([^"\'\s;]+)/i', $content, $hm)) {
            $host = trim($hm[1]);
        }
        if (preg_match('/port\s*=\s*["\']?(\d+)/i', $content, $pm)) {
            $port = (int) $pm[1];
        }
    }

    return ['host' => $host, 'port' => $port > 0 ? $port : 5432];
}

/**
 * Include a connection file in an isolated scope so identically named variables
 * ($conn3 in koneksi3lama.php and koneksi3.php) never overwrite each other.
 */
function loadObatPgConnectionFromFile(string $filePath): PDO
{
    if (!is_file($filePath)) {
        throw new RuntimeException('File koneksi database tidak ditemukan: ' . basename($filePath));
    }

    $loader = static function (string $__connectionFile): PDO {
        $conn3 = null;
        require $__connectionFile;

        if (!isset($conn3) || !($conn3 instanceof PDO)) {
            throw new RuntimeException('Koneksi PDO tidak valid pada file: ' . basename($__connectionFile));
        }

        return $conn3;
    };

    return $loader($filePath);
}

/**
 * Open mandatory read-only PDO connection to DB Baru (koneksi3.php).
 */
function getObatBaruPgConnection(string $rootDir = ''): PDO
{
    $baseDir = resolveObatRootDir($rootDir);
    $connBaru = loadObatPgConnectionFromFile($baseDir . '/koneksi3.php');
    $connBaru->exec('SET SESSION CHARACTERISTICS AS TRANSACTION READ ONLY');

    return $connBaru;
}

/**
 * Attempt read-only connection to DB Lama (koneksi3lama.php) with a TCP pre-flight
 * check so unreachable servers fail quickly with a clear message.
 *
 * @return array{conn: ?PDO, warning: ?string}
 */
function tryGetObatLamaPgConnection(string $rootDir = '', int $timeoutSec = 5): array
{
    $baseDir = resolveObatRootDir($rootDir);
    $filePath = $baseDir . '/koneksi3lama.php';

    try {
        $hp = parseObatPgHostPortFromFile($filePath);
        if ($hp['host'] !== '') {
            $errno = 0;
            $errstr = '';
            $fp = @fsockopen($hp['host'], $hp['port'], $errno, $errstr, max(1, $timeoutSec));
            if ($fp === false) {
                $detail = $errstr !== '' ? $errstr : ('error ' . $errno);
                return [
                    'conn' => null,
                    'warning' => "Koneksi DB Lama ({$hp['host']}:{$hp['port']}) gagal/timeout ({$detail}). Pastikan server DB Lama dapat dijangkau.",
                ];
            }
            @fclose($fp);
        }

        $connLama = loadObatPgConnectionFromFile($filePath);
        $connLama->exec('SET SESSION CHARACTERISTICS AS TRANSACTION READ ONLY');

        return ['conn' => $connLama, 'warning' => null];
    } catch (Throwable $e) {
        return [
            'conn' => null,
            'warning' => 'Koneksi DB Lama gagal: ' . $e->getMessage(),
        ];
    }
}

/**
 * Compute exclusive next-day midnight timestamp so timestamp filters cover the entire end date.
 */
function computeObatExclusiveEndTs(string $endDate): string
{
    $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $endDate);
    if ($dt === false) {
        throw new InvalidArgumentException('Tanggal akhir tidak valid: ' . $endDate);
    }

    return $dt->modify('+1 day')->format('Y-m-d 00:00:00');
}

/**
 * Format a PostgreSQL timestamp into dd/mm/yyyy for display.
 */
function formatObatDateDisplay(?string $timestamp): string
{
    if ($timestamp === null || trim($timestamp) === '') {
        return '-';
    }

    $ts = strtotime($timestamp);
    if ($ts === false) {
        return '-';
    }

    return date('d/m/Y', $ts);
}

/**
 * Format numeric quantities cleanly without trailing decimal zeros.
 *
 * @param mixed $qty
 */
function formatObatQty($qty, int $decimals = 4): string
{
    if ($qty === null || $qty === '') {
        return '-';
    }

    $formatted = number_format((float) $qty, $decimals, '.', ',');
    if (strpos($formatted, '.') !== false) {
        $formatted = rtrim(rtrim($formatted, '0'), '.');
    }

    return $formatted;
}

/**
 * Normalize (prdnmbr, rtgcode, material_code) comparison key.
 */
function buildMaterialUsageComparisonKey(string $prdnmbr, string $rtgcode, string $materialCode): string
{
    return strtoupper(trim($prdnmbr)) . '|' . strtoupper(trim($rtgcode)) . '|' . strtoupper(trim($materialCode));
}

/**
 * Return the base material_usage.php SELECT + JOIN SQL without any price/cost fields.
 */
function buildMaterialUsageBaseSelectSql(): string
{
    return "
        SELECT
            TRIM(h.prdnmbr) AS prdnmbr,
            TRIM(COALESCE(h.fgstatus, '')) AS fgstatus,
            h.prddate,
            rt.startdate AS rtg_startdate,
            TRIM(COALESCE(h.prodcode, '')) AS prodcode,
            TRIM(COALESCE(h.prodname, '')) AS prodname,
            TRIM(COALESCE(t.labeljual, '')) AS labeljual,
            TRIM(COALESCE(t.cuscolor, '')) AS cuscolor,
            TRIM(COALESCE(c.colorcode, '')) AS colorcode,
            TRIM(COALESCE(c.colorname, '')) AS colorname,
            TRIM(COALESCE(r.rtgcode, '')) AS rtgcode,
            TRIM(COALESCE(r.rtgname, '')) AS rtgname,
            TRIM(COALESCE(m.prodcode, '')) AS material_code,
            TRIM(COALESCE(m.prodname, '')) AS material_name,
            h.prdqty,
            rt.prdstdqty,
            rh.resultqty AS routing_qty,
            m.matqty,
            TRIM(COALESCE(u.uomcode, '')) AS uomcode,
            m.prodcf,
            b.bonweight,
            TRIM(COALESCE(bh.bomcode, '')) AS bomcode,
            b.vlot,
            rt.upddate,
            TRIM(COALESCE(rt.upduser, '')) AS upduser,
            TRIM(COALESCE(m.fgusedtype, '')) AS fgusedtype,
            m.accmsid
        FROM pdproductionhd h
        JOIN smprodtechdata t ON t.prodid = h.prodid
        JOIN pdcolorms c ON c.colormsid = h.colorid
        JOIN pdresultmat m ON m.productionhdid = h.productionhdid
        JOIN smuom u ON u.uomid = m.matuomid
        JOIN pdproductionrtg rt ON m.productionrtgid = rt.productionrtgid
        JOIN pdrtgms r ON rt.rtgmsid = r.rtgmsid
        LEFT JOIN pdresulthd rh ON rh.productionhdid = h.productionhdid
        LEFT JOIN pdbonreq b
            ON h.productionhdid = b.productionhdid
            AND rt.productionrtgid = b.productionrtgid
        LEFT JOIN pdbomhd bh
            ON b.bomhdid = bh.bomhdid
            AND m.bomhdid = bh.bomhdid
    ";
}

/**
 * Fetch rows using the material_usage.php query (prdcenterid = 53, fgusedtype = 'G').
 * Supports locked date range for DB Lama reference OR batched CP list for DB Baru audit.
 *
 * @param array{
 *   start_date?: string,
 *   end_date?: string,
 *   fgstatus_mode?: string,
 *   prdnmbr?: string,
 *   cp_numbers?: array<int, string>
 * } $criteria
 * @return array<int, array<string, mixed>>
 */
function fetchMaterialUsageRows(PDO $conn, array $criteria): array
{
    $baseSql = buildMaterialUsageBaseSelectSql();
    $cpNumbers = $criteria['cp_numbers'] ?? null;

    if (is_array($cpNumbers)) {
        $cleanCps = array_values(array_unique(array_filter(array_map(
            static fn ($cp): string => trim((string) $cp),
            $cpNumbers
        ), static fn (string $cp): bool => $cp !== '')));

        if (empty($cleanCps)) {
            return [];
        }

        $allRows = [];
        foreach (array_chunk($cleanCps, 500) as $chunk) {
            $ph = implode(',', array_fill(0, count($chunk), '?'));
            $sql = $baseSql . "
                WHERE
                    h.prdcenterid = ?
                    AND m.fgusedtype = 'G'
                    AND TRIM(h.prdnmbr) IN ({$ph})
                ORDER BY rt.upddate ASC, h.prdnmbr ASC, r.rtgcode ASC, m.prodcode ASC
            ";
            $stmt = $conn->prepare($sql);
            $stmt->execute(array_merge([OBAT_PRDCENTER_ID], $chunk));
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $allRows[] = $row;
            }
        }

        return $allRows;
    }

    $startDate = (string) ($criteria['start_date'] ?? OBAT_LAMA_REF_START_DATE);
    $endDate = (string) ($criteria['end_date'] ?? OBAT_LAMA_REF_END_DATE);
    $fgstatusMode = (string) ($criteria['fgstatus_mode'] ?? OBAT_FGSTATUS_ALL);
    $prdnmbr = trim((string) ($criteria['prdnmbr'] ?? ''));

    $where = [
        'h.prdcenterid = ?',
        "m.fgusedtype = 'G'",
        'rt.startdate >= ?',
        'rt.startdate < ?',
        'rt.startdate IS NOT NULL',
        'rt.starttime IS NOT NULL',
        'rt.enddate IS NOT NULL',
        'rt.endtime IS NOT NULL',
    ];
    $params = [
        OBAT_PRDCENTER_ID,
        $startDate . ' 00:00:00',
        computeObatExclusiveEndTs($endDate),
    ];

    if ($fgstatusMode === OBAT_FGSTATUS_NON_CANCEL) {
        $where[] = "COALESCE(h.fgstatus, '') <> 'C'";
    } elseif ($fgstatusMode === OBAT_FGSTATUS_CLOSE_ONLY) {
        $where[] = "COALESCE(h.fgstatus, '') = 'X'";
    }

    if ($prdnmbr !== '') {
        $where[] = 'UPPER(TRIM(h.prdnmbr)) = UPPER(?)';
        $params[] = $prdnmbr;
    }

    $sql = $baseSql . ' WHERE ' . implode(' AND ', $where)
        . ' ORDER BY rt.startdate ASC, rt.upddate ASC, h.prdnmbr ASC, r.rtgcode ASC, m.prodcode ASC';

    $stmt = $conn->prepare($sql);
    $stmt->execute($params);

    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Look up matching CPs in DB Baru pdproductionhd so audit strictly evaluates CPs
 * confirmed to exist in DB Baru first.
 *
 * @param array<int, string> $cpNumbers
 * @return array<string, array{productionhdid: int, productionhdids: array<int, int>, prdnmbr: string, fgstatus: string, prddate: ?string}>
 */
function fetchBaruCpHeaderMap(PDO $connBaru, array $cpNumbers): array
{
    $cleanCps = array_values(array_unique(array_filter(array_map(
        static fn ($cp): string => trim((string) $cp),
        $cpNumbers
    ), static fn (string $cp): bool => $cp !== '')));

    if (empty($cleanCps)) {
        return [];
    }

    $map = [];
    foreach (array_chunk($cleanCps, 500) as $chunk) {
        $ph = implode(',', array_fill(0, count($chunk), '?'));
        $sql = "
            SELECT
                h.productionhdid,
                TRIM(h.prdnmbr) AS prdnmbr,
                TRIM(COALESCE(h.fgstatus, '')) AS fgstatus,
                h.prddate
            FROM pdproductionhd h
            WHERE TRIM(h.prdnmbr) IN ({$ph})
            ORDER BY h.productionhdid DESC
        ";
        $stmt = $connBaru->prepare($sql);
        $stmt->execute($chunk);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $key = strtoupper((string) $row['prdnmbr']);
            $hdId = (int) $row['productionhdid'];
            if (!isset($map[$key])) {
                $map[$key] = [
                    'productionhdid' => $hdId,
                    'productionhdids' => [$hdId],
                    'prdnmbr' => (string) $row['prdnmbr'],
                    'fgstatus' => (string) $row['fgstatus'],
                    'prddate' => $row['prddate'] !== null ? (string) $row['prddate'] : null,
                ];
            } else {
                $map[$key]['productionhdids'][] = $hdId;
            }
        }
    }

    return $map;
}

/**
 * Fetch lightweight (prdnmbr, rtgcode, material_code) comparison keys from DB Baru
 * using primary-key productionhdid IN (...) without date restriction.
 *
 * @param array<int, int> $productionHdIds
 * @return array<int, array{prdnmbr: string, rtgcode: string, material_code: string}>
 */
function fetchBaruMaterialUsageKeys(PDO $connBaru, array $productionHdIds): array
{
    $cleanIds = array_values(array_unique(array_filter(
        array_map('intval', $productionHdIds),
        static fn (int $id): bool => $id > 0
    )));

    if (empty($cleanIds)) {
        return [];
    }

    $allRows = [];
    foreach (array_chunk($cleanIds, 500) as $chunk) {
        $ph = implode(',', array_fill(0, count($chunk), '?'));
        $sql = "
            SELECT
                TRIM(h.prdnmbr) AS prdnmbr,
                TRIM(COALESCE(r.rtgcode, '')) AS rtgcode,
                TRIM(COALESCE(m.prodcode, '')) AS material_code
            FROM pdproductionhd h
            JOIN pdresultmat m ON m.productionhdid = h.productionhdid
            JOIN pdproductionrtg rt ON m.productionrtgid = rt.productionrtgid
            JOIN pdrtgms r ON rt.rtgmsid = r.rtgmsid
            WHERE h.prdcenterid = ?
              AND m.fgusedtype = 'G'
              AND h.productionhdid IN ({$ph})
        ";
        $stmt = $connBaru->prepare($sql);
        $stmt->execute(array_merge([OBAT_PRDCENTER_ID], $chunk));
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $allRows[] = $row;
        }
    }

    return $allRows;
}

/**
 * Fetch DB Baru pdproductionrtg progress in a single query:
 * - executed_routings: (CP|RTGCODE) having all 4 startdate/starttime/enddate/endtime NOT NULL
 * - completed_pem_verp_cps: CPs where BOTH PEMARTAIAN and VERPACKING have startdate + starttime NOT NULL
 *   (even when VERPACKING enddate/endtime is still NULL)
 *
 * @param array<int, int> $productionHdIds
 * @return array{
 *   executed_routings: array<string, bool>,
 *   completed_pem_verp_cps: array<string, bool>
 * }
 */
function fetchBaruRoutingProgress(PDO $connBaru, array $productionHdIds): array
{
    $cleanIds = array_values(array_unique(array_filter(
        array_map('intval', $productionHdIds),
        static fn (int $id): bool => $id > 0
    )));

    if (empty($cleanIds)) {
        return [
            'executed_routings' => [],
            'completed_pem_verp_cps' => [],
        ];
    }

    $executedRoutings = [];
    $pemStartedCps = [];
    $verpStartedCps = [];

    foreach (array_chunk($cleanIds, 500) as $chunk) {
        $ph = implode(',', array_fill(0, count($chunk), '?'));
        $sql = "
            SELECT
                TRIM(h.prdnmbr) AS prdnmbr,
                TRIM(COALESCE(r.rtgcode, '')) AS rtgcode,
                TRIM(COALESCE(r.rtgname, '')) AS rtgname,
                rt.enddate,
                rt.endtime
            FROM pdproductionhd h
            JOIN pdproductionrtg rt ON rt.productionhdid = h.productionhdid
            JOIN pdrtgms r ON rt.rtgmsid = r.rtgmsid
            WHERE h.productionhdid IN ({$ph})
              AND rt.startdate IS NOT NULL
              AND rt.starttime IS NOT NULL
        ";
        $stmt = $connBaru->prepare($sql);
        $stmt->execute($chunk);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $cpKey = strtoupper(trim((string) ($row['prdnmbr'] ?? '')));
            $rtgCode = strtoupper(trim((string) ($row['rtgcode'] ?? '')));
            $rtgName = strtoupper(trim((string) ($row['rtgname'] ?? '')));
            if ($cpKey === '') {
                continue;
            }

            if ($rtgCode !== '' && $row['enddate'] !== null && $row['endtime'] !== null) {
                $executedRoutings[$cpKey . '|' . $rtgCode] = true;
            }

            if ($rtgCode === '01000' || strpos($rtgName, 'PEMARTAIAN') !== false) {
                $pemStartedCps[$cpKey] = true;
            } elseif ($rtgCode === '09900' || strpos($rtgName, 'VERPACKING') !== false) {
                $verpStartedCps[$cpKey] = true;
            }
        }
    }

    $completedPemVerpCps = [];
    foreach ($pemStartedCps as $cpKey => $_) {
        if (isset($verpStartedCps[$cpKey])) {
            $completedPemVerpCps[$cpKey] = true;
        }
    }

    return [
        'executed_routings' => $executedRoutings,
        'completed_pem_verp_cps' => $completedPemVerpCps,
    ];
}

/**
 * Fetch (prdnmbr, rtgcode) pairs in DB Baru pdproductionrtg that have already
 * executed and completed (all four startdate/starttime/enddate/endtime NOT NULL).
 *
 * @param array<int, int> $productionHdIds
 * @return array<string, bool>
 */
function fetchBaruExecutedRoutingSet(PDO $connBaru, array $productionHdIds): array
{
    $progress = fetchBaruRoutingProgress($connBaru, $productionHdIds);

    return $progress['executed_routings'];
}

/**
 * Compare DB Lama reference rows against DB Baru pdproductionhd & material_usage rows:
 * 1) CP must exist in $baruCpHeaderMap,
 * 2) Emit DB Lama row when (prdnmbr, rtgcode, material_code) is absent from $baruRows AND either:
 *    - routing completed in $baruExecutedRoutingSet -> CP_KOSONG_BARU or OBAT_HILANG_BARU, OR
 *    - CP already started PEMARTAIAN & VERPACKING in $baruPemVerpCompletedCps and material_code is absent
 *      from the entire CP -> RTG_DILEWAT_BARU (passing machine moves where material_code exists elsewhere).
 *
 * @param array<int, array<string, mixed>> $lamaRows
 * @param array<string, array{prdnmbr: string, fgstatus: string, prddate: ?string}> $baruCpHeaderMap
 * @param array<int, array<string, mixed>> $baruRows
 * @param array<string, bool>|null $baruExecutedRoutingSet
 * @param array<string, bool>|null $baruPemVerpCompletedCps
 * @return array{
 *   rows: array<int, array<string, mixed>>,
 *   counts: array<string, int>
 * }
 */
function compareLamaAndBaruMaterialUsage(
    array $lamaRows,
    array $baruCpHeaderMap,
    array $baruRows,
    string $issueFilter = OBAT_ISSUE_FILTER_ALL,
    ?array $baruExecutedRoutingSet = null,
    ?array $baruPemVerpCompletedCps = null
): array {
    $baruCpsWithObat = [];
    $baruCpMaterialSet = [];
    $baruItemKeySet = [];
    foreach ($baruRows as $br) {
        $cpKey = strtoupper(trim((string) ($br['prdnmbr'] ?? '')));
        $matKey = strtoupper(trim((string) ($br['material_code'] ?? '')));
        $itemKey = buildMaterialUsageComparisonKey(
            (string) ($br['prdnmbr'] ?? ''),
            (string) ($br['rtgcode'] ?? ''),
            (string) ($br['material_code'] ?? '')
        );
        if ($cpKey !== '') {
            $baruCpsWithObat[$cpKey] = true;
            if ($matKey !== '') {
                $baruCpMaterialSet[$cpKey . '|' . $matKey] = true;
            }
        }
        $baruItemKeySet[$itemKey] = true;
    }

    $lamaCps = [];
    $matchedCpSet = [];
    $unmatchedCpSet = [];
    $missingCpSet = [];
    $matchedRows = 0;
    $skippedUnstartedRows = 0;
    $cpKosongRows = 0;
    $itemHilangRows = 0;
    $rtgDilewatRows = 0;
    $diffRows = [];

    foreach ($lamaRows as $lr) {
        $prdnmbr = trim((string) ($lr['prdnmbr'] ?? ''));
        $cpKey = strtoupper($prdnmbr);
        $lamaCps[$cpKey] = true;

        // Rule: CP must exist/match in DB Baru pdproductionhd first
        if (!isset($baruCpHeaderMap[$cpKey])) {
            $unmatchedCpSet[$cpKey] = true;
            continue;
        }
        $matchedCpSet[$cpKey] = true;

        $itemKey = buildMaterialUsageComparisonKey(
            $prdnmbr,
            (string) ($lr['rtgcode'] ?? ''),
            (string) ($lr['material_code'] ?? '')
        );

        if (isset($baruItemKeySet[$itemKey])) {
            $matchedRows++;
            continue;
        }

        if ($baruExecutedRoutingSet !== null) {
            $rtgKey = $cpKey . '|' . strtoupper(trim((string) ($lr['rtgcode'] ?? '')));
            if (!isset($baruExecutedRoutingSet[$rtgKey])) {
                if ($baruPemVerpCompletedCps !== null && !empty($baruPemVerpCompletedCps[$cpKey])) {
                    $cpMatKey = $cpKey . '|' . strtoupper(trim((string) ($lr['material_code'] ?? '')));
                    if (isset($baruCpMaterialSet[$cpMatKey])) {
                        $matchedRows++;
                        continue;
                    }
                    $issueCode = OBAT_DIFF_RTG_DILEWAT;
                } else {
                    $skippedUnstartedRows++;
                    continue;
                }
            } else {
                $issueCode = isset($baruCpsWithObat[$cpKey])
                    ? OBAT_DIFF_ITEM_HILANG
                    : OBAT_DIFF_CP_KOSONG;
            }
        } else {
            $issueCode = isset($baruCpsWithObat[$cpKey])
                ? OBAT_DIFF_ITEM_HILANG
                : OBAT_DIFF_CP_KOSONG;
        }

        if ($issueCode === OBAT_DIFF_CP_KOSONG) {
            $cpKosongRows++;
        } elseif ($issueCode === OBAT_DIFF_RTG_DILEWAT) {
            $rtgDilewatRows++;
        } else {
            $itemHilangRows++;
        }
        $missingCpSet[$cpKey] = true;

        if ($issueFilter !== OBAT_ISSUE_FILTER_ALL && $issueCode !== $issueFilter) {
            continue;
        }

        $meta = getObatDiffStatusMeta($issueCode);
        $baruHd = $baruCpHeaderMap[$cpKey];
        $baruStatusRaw = trim((string) ($baruHd['fgstatus'] ?? ''));

        $diffRows[] = array_merge($lr, [
            'issue_code' => $issueCode,
            'issue_label' => $meta['short_label'],
            'baru_fgstatus' => $baruStatusRaw !== '' ? $baruStatusRaw : '-',
            'rtg_startdate_disp' => formatObatDateDisplay($lr['rtg_startdate'] ?? null),
            'upddate_disp' => formatObatDateDisplay($lr['upddate'] ?? null),
            'prddate_disp' => formatObatDateDisplay($lr['prddate'] ?? null),
        ]);
    }

    return [
        'rows' => $diffRows,
        'counts' => [
            'lama_rows' => count($lamaRows),
            'lama_cps' => count($lamaCps),
            'matched_cps' => count($matchedCpSet),
            'unmatched_cps' => count($unmatchedCpSet),
            'baru_matched_rows' => $matchedRows,
            'skipped_unstarted_rows' => $skippedUnstartedRows,
            'missing_rows' => $cpKosongRows + $itemHilangRows + $rtgDilewatRows,
            'missing_cps' => count($missingCpSet),
            'cp_kosong_rows' => $cpKosongRows,
            'item_hilang_rows' => $itemHilangRows,
            'rtg_dilewat_rows' => $rtgDilewatRows,
        ],
    ];
}

/**
 * Aggregate missing chemical finding rows per (material_code, uomcode),
 * summing matqty in original UOM and sorting from highest total_qty descending.
 *
 * @param array<int, array<string, mixed>> $diffRows
 * @return array<int, array<string, mixed>>
 */
function aggregateMissingMaterialSummary(array $diffRows): array
{
    $grouped = [];

    foreach ($diffRows as $row) {
        $matCode = trim((string) ($row['material_code'] ?? ''));
        $matName = trim((string) ($row['material_name'] ?? ''));
        $uom = trim((string) ($row['uomcode'] ?? ''));
        $groupKey = strtoupper($matCode) . '|' . strtoupper($uom);
        $qty = is_numeric($row['matqty'] ?? null) ? (float) $row['matqty'] : 0.0;
        $cp = trim((string) ($row['prdnmbr'] ?? ''));
        $rtgCode = trim((string) ($row['rtgcode'] ?? ''));
        $rtgName = trim((string) ($row['rtgname'] ?? ''));

        if (!isset($grouped[$groupKey])) {
            $grouped[$groupKey] = [
                'material_code' => $matCode,
                'material_name' => $matName,
                'total_qty' => 0.0,
                'uomcode' => $uom,
                'item_count' => 0,
                'cp_set' => [],
                'rtg_set' => [],
                'cp_details' => [],
            ];
        } elseif ($grouped[$groupKey]['material_name'] === '' && $matName !== '') {
            $grouped[$groupKey]['material_name'] = $matName;
        }

        $grouped[$groupKey]['total_qty'] += $qty;
        $grouped[$groupKey]['item_count']++;
        if ($cp !== '') {
            $grouped[$groupKey]['cp_set'][$cp] = true;
        }
        if ($rtgName !== '') {
            $grouped[$groupKey]['rtg_set'][$rtgName] = true;
        }
        $grouped[$groupKey]['cp_details'][] = [
            'prdnmbr' => $cp,
            'rtgcode' => $rtgCode,
            'rtgname' => $rtgName,
            'rtg_startdate_disp' => (string) ($row['rtg_startdate_disp'] ?? formatObatDateDisplay($row['rtg_startdate'] ?? null)),
            'prddate_disp' => (string) ($row['prddate_disp'] ?? formatObatDateDisplay($row['prddate'] ?? null)),
            'matqty' => $qty,
            'uomcode' => $uom,
            'issue_code' => (string) ($row['issue_code'] ?? ''),
            'issue_label' => (string) ($row['issue_label'] ?? ''),
        ];
    }

    $result = [];
    foreach ($grouped as $entry) {
        $routings = array_keys($entry['rtg_set']);
        sort($routings, SORT_NATURAL | SORT_FLAG_CASE);

        $cpDetails = $entry['cp_details'];
        usort($cpDetails, static function (array $a, array $b): int {
            $cmpCp = strcmp($a['prdnmbr'], $b['prdnmbr']);
            return $cmpCp !== 0 ? $cmpCp : strcmp($a['rtgcode'], $b['rtgcode']);
        });

        $cpParts = [];
        foreach ($cpDetails as $d) {
            $qtyTxt = formatObatQty($d['matqty'], 4);
            $uomPart = $d['uomcode'] !== '' ? ' ' . $d['uomcode'] : '';
            $rtgPart = $d['rtgname'] !== '' ? ' - ' . $d['rtgname'] : '';
            $cpParts[] = $d['prdnmbr'] . ' (' . $qtyTxt . $uomPart . $rtgPart . ')';
        }

        $result[] = [
            'material_code' => $entry['material_code'],
            'material_name' => $entry['material_name'],
            'total_qty' => round($entry['total_qty'], 4),
            'uomcode' => $entry['uomcode'],
            'cp_count' => count($entry['cp_set']),
            'item_count' => $entry['item_count'],
            'routings' => $routings,
            'routings_text' => implode(', ', $routings),
            'cp_details' => $cpDetails,
            'cp_list_text' => implode(', ', $cpParts),
        ];
    }

    usort($result, static function (array $a, array $b): int {
        $cmpQty = $b['total_qty'] <=> $a['total_qty'];
        if ($cmpQty !== 0) {
            return $cmpQty;
        }
        $cmpCode = strcmp($a['material_code'], $b['material_code']);
        return $cmpCode !== 0 ? $cmpCode : strcmp($a['uomcode'], $b['uomcode']);
    });

    return $result;
}

/**
 * Run locked DB Lama reference audit (2026-12-10..2026-12-18) against DB Baru.
 *
 * @return array{
 *   rows: array<int, array<string, mixed>>,
 *   material_summary: array<int, array<string, mixed>>,
 *   counts: array<string, int>,
 *   period_label: string,
 *   timings_ms: array{lama: float, baru: float}
 * }
 */
function buildMaterialUsageDiffAudit(
    PDO $connLama,
    PDO $connBaru,
    string $prdnmbr = '',
    string $fgstatusMode = OBAT_FGSTATUS_ALL,
    string $issueFilter = OBAT_ISSUE_FILTER_ALL
): array {
    $tLama0 = microtime(true);
    $lamaRows = fetchMaterialUsageRows($connLama, [
        'start_date' => OBAT_LAMA_REF_START_DATE,
        'end_date' => OBAT_LAMA_REF_END_DATE,
        'fgstatus_mode' => $fgstatusMode,
        'prdnmbr' => $prdnmbr,
    ]);
    $lamaMs = round((microtime(true) - $tLama0) * 1000, 1);

    $lamaCpList = array_values(array_unique(array_filter(array_map(
        static fn (array $r): string => trim((string) ($r['prdnmbr'] ?? '')),
        $lamaRows
    ))));

    $tBaru0 = microtime(true);
    $baruCpHeaderMap = fetchBaruCpHeaderMap($connBaru, $lamaCpList);
    $matchedHdIds = [];
    foreach ($baruCpHeaderMap as $entry) {
        foreach ($entry['productionhdids'] ?? [] as $hdId) {
            $matchedHdIds[] = (int) $hdId;
        }
    }
    $baruRows = !empty($matchedHdIds)
        ? fetchBaruMaterialUsageKeys($connBaru, $matchedHdIds)
        : [];
    $baruProgress = !empty($matchedHdIds)
        ? fetchBaruRoutingProgress($connBaru, $matchedHdIds)
        : ['executed_routings' => [], 'completed_pem_verp_cps' => []];
    $baruMs = round((microtime(true) - $tBaru0) * 1000, 1);

    $compared = compareLamaAndBaruMaterialUsage(
        $lamaRows,
        $baruCpHeaderMap,
        $baruRows,
        $issueFilter,
        $baruProgress['executed_routings'],
        $baruProgress['completed_pem_verp_cps']
    );
    $summary = aggregateMissingMaterialSummary($compared['rows']);
    $counts = $compared['counts'];
    $counts['distinct_materials'] = count($summary);

    return [
        'rows' => $compared['rows'],
        'material_summary' => $summary,
        'counts' => $counts,
        'period_label' => formatObatDateDisplay(OBAT_LAMA_REF_START_DATE) . ' s.d. ' . formatObatDateDisplay(OBAT_LAMA_REF_END_DATE),
        'timings_ms' => ['lama' => $lamaMs, 'baru' => $baruMs],
    ];
}
