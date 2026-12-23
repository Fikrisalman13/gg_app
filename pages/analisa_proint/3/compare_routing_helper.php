<?php

/**
 * Helper functions for comparing production routing (pdproductionrtg / pdproductionhd)
 * between the Legacy PostgreSQL DB (koneksi3lama.php) and New PostgreSQL DB (koneksi3.php).
 */

const COMPARE_LAMA_START_DATE = '2026-12-10';
const COMPARE_LAMA_END_DATE = '2026-12-18';
const COMPARE_DEFAULT_WORKCENTER_IDS = [111];

const COMPARE_STATUS_SUDAH_INPUT = 'SUDAH_INPUT';
const COMPARE_STATUS_BELUM_SEBAGIAN = 'BELUM_SEBAGIAN';
const COMPARE_STATUS_BELUM_NOL = 'BELUM_NOL';
const COMPARE_STATUS_ONLY_BARU = 'ONLY_BARU';

const COMPARE_FILTER_SUDAH_INPUT = 'SUDAH_INPUT';
const COMPARE_FILTER_BELUM_INPUT = 'BELUM_INPUT';

/**
 * Return UI and Excel styling metadata for each comparison status.
 *
 * @return array<string, array<string, string>>
 */
function getCompareStatusCatalog(): array
{
    return [
        COMPARE_STATUS_SUDAH_INPUT => [
            'code' => COMPARE_STATUS_SUDAH_INPUT,
            'label' => 'Sudah Diinput Ulang',
            'badge_class' => 'badge-success',
            'row_class' => 'cmp-row-match',
            'excel_bg' => 'D1FAE5',
            'excel_fg' => '065F46',
        ],
        COMPARE_STATUS_BELUM_SEBAGIAN => [
            'code' => COMPARE_STATUS_BELUM_SEBAGIAN,
            'label' => 'Belum Lengkap',
            'badge_class' => 'badge-warning',
            'row_class' => 'cmp-row-diff',
            'excel_bg' => 'FEF3C7',
            'excel_fg' => '92400E',
        ],
        COMPARE_STATUS_BELUM_NOL => [
            'code' => COMPARE_STATUS_BELUM_NOL,
            'label' => 'Belum Diinput (0 di Baru)',
            'badge_class' => 'badge-danger',
            'row_class' => 'cmp-row-only-lama',
            'excel_bg' => 'FEE2E2',
            'excel_fg' => '991B1B',
        ],
        COMPARE_STATUS_ONLY_BARU => [
            'code' => COMPARE_STATUS_ONLY_BARU,
            'label' => 'Hanya di DB Baru',
            'badge_class' => 'badge-info',
            'row_class' => 'cmp-row-only-baru',
            'excel_bg' => 'DBEAFE',
            'excel_fg' => '1E40AF',
        ],
    ];
}

/**
 * Return available filter modes shared across KPI cards, table dropdown, and Excel export.
 *
 * @return array<string, string>
 */
function getCompareFilterOptions(): array
{
    return [
        COMPARE_FILTER_SUDAH_INPUT => 'Sudah Diinput Ulang (Baru >= Lama)',
        COMPARE_FILTER_BELUM_INPUT => 'Belum Diinput Ulang (Semua: Baru < Lama)',
        COMPARE_STATUS_BELUM_SEBAGIAN => 'Belum Lengkap (0 < Baru < Lama)',
        COMPARE_STATUS_BELUM_NOL => 'Belum Diinput (0 Rtg di Baru)',
    ];
}

/**
 * Check whether a comparison summary row matches a given filter mode.
 */
function doesSummaryRowMatchFilter(array $row, string $filterMode): bool
{
    $status = (string) ($row['status'] ?? '');

    switch ($filterMode) {
        case COMPARE_FILTER_SUDAH_INPUT:
            return $status === COMPARE_STATUS_SUDAH_INPUT;
        case COMPARE_FILTER_BELUM_INPUT:
            return $status === COMPARE_STATUS_BELUM_SEBAGIAN || $status === COMPARE_STATUS_BELUM_NOL;
        case COMPARE_STATUS_BELUM_SEBAGIAN:
        case COMPARE_STATUS_BELUM_NOL:
            return $status === $filterMode;
        default:
            return true;
    }
}

/**
 * Look up metadata for a given comparison status code.
 *
 * @return array<string, string>
 */
function getCompareStatusMeta(string $status): array
{
    $catalog = getCompareStatusCatalog();

    return $catalog[$status] ?? $catalog[COMPARE_STATUS_BELUM_SEBAGIAN];
}

/**
 * Include a connection file in an isolated scope so identically named variables
 * (such as $conn3) in koneksi3lama.php and koneksi3.php never overwrite each other.
 */
function loadPgConnectionFromFile(string $filePath): PDO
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
 * Open both PostgreSQL connections: 'lama' (koneksi3lama.php) and 'baru' (koneksi3.php).
 *
 * @return array{lama: PDO, baru: PDO}
 */
function getDualPgConnections(): array
{
    $rootDir = dirname(__DIR__, 3);

    return [
        'lama' => loadPgConnectionFromFile($rootDir . '/koneksi3lama.php'),
        'baru' => loadPgConnectionFromFile($rootDir . '/koneksi3.php'),
    ];
}

/**
 * Validate and normalize a Y-m-d date string.
 */
function parseValidDateYmd(?string $rawDate): ?string
{
    $trimmed = trim((string) $rawDate);
    if ($trimmed === '') {
        return null;
    }

    $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $trimmed);
    if ($parsed === false || $parsed->format('Y-m-d') !== $trimmed) {
        return null;
    }

    return $trimmed;
}

/**
 * Validate a start/end Y-m-d date pair, throwing InvalidArgumentException on invalid input.
 *
 * @return array{start: string, end: string}
 */
function validateDateRange(?string $rawStart, ?string $rawEnd, string $label = 'DB Baru'): array
{
    $start = parseValidDateYmd($rawStart);
    $end = parseValidDateYmd($rawEnd);

    if ($start === null || $end === null) {
        throw new InvalidArgumentException("Format tanggal {$label} tidak valid (harus YYYY-MM-DD).");
    }

    if ($start > $end) {
        throw new InvalidArgumentException("Tanggal mulai {$label} tidak boleh lebih besar dari tanggal akhir.");
    }

    return ['start' => $start, 'end' => $end];
}

/**
 * Compute exclusive next-day midnight timestamp so timestamp filters cover the entire end date.
 */
function computeExclusiveEndTimestamp(string $endDate): string
{
    $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $endDate);
    if ($dt === false) {
        throw new InvalidArgumentException('Tanggal akhir tidak valid: ' . $endDate);
    }

    return $dt->modify('+1 day')->format('Y-m-d 00:00:00');
}

/**
 * Normalize workcenter IDs from array or comma-separated input into unique positive integers.
 *
 * @param mixed $rawIds
 * @param array<int, int> $allowedIds
 * @return array<int, int>
 */
function normalizeWorkcenterIds($rawIds, array $allowedIds = []): array
{
    $items = is_array($rawIds)
        ? $rawIds
        : (preg_split('/[\s,]+/', trim((string) $rawIds), -1, PREG_SPLIT_NO_EMPTY) ?: []);

    $allowedMap = !empty($allowedIds) ? array_flip($allowedIds) : null;
    $normalized = [];
    $seen = [];

    foreach ($items as $item) {
        $id = filter_var($item, FILTER_VALIDATE_INT);
        if ($id === false || (int) $id <= 0) {
            continue;
        }
        $intId = (int) $id;
        if ($allowedMap !== null && !isset($allowedMap[$intId])) {
            continue;
        }
        if (isset($seen[$intId])) {
            continue;
        }
        $seen[$intId] = true;
        $normalized[] = $intId;
    }

    return $normalized;
}

/**
 * Load all workcenter master rows from pdworkcenter.
 *
 * @return array<int, array<string, mixed>>
 */
function fetchWorkcenterOptions(PDO $conn): array
{
    $sql = "
        SELECT
            workcenterid,
            workcentercode,
            workcentername,
            fgstatus
        FROM pdworkcenter
        ORDER BY
            CASE WHEN COALESCE(fgstatus, '') = 'A' THEN 0 ELSE 1 END,
            workcentercode ASC,
            workcenterid ASC
    ";

    return $conn->query($sql)->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Format a workcenter label consistently across dropdowns, tables, and exports.
 */
function formatWorkcenterLabel(array $wc): string
{
    $id = (int) ($wc['workcenterid'] ?? 0);
    $code = trim((string) ($wc['workcentercode'] ?? ''));
    $name = trim((string) ($wc['workcentername'] ?? ''));
    $status = trim((string) ($wc['fgstatus'] ?? 'A'));

    $label = trim(($code !== '' ? $code . ' - ' : '') . $name);
    if ($label === '') {
        $label = 'Workcenter #' . $id;
    }
    $label .= " (ID: {$id})";
    if ($status !== '' && $status !== 'A') {
        $label .= ' [Non-Aktif]';
    }

    return $label;
}

/**
 * Fetch routing rows within the inclusive startdate range for the selected workcenter IDs.
 * Filter uses pdproductionrtg.startdate only so active routings with NULL enddate are included.
 *
 * @param array<int, int> $workcenterIds
 * @return array<int, array<string, mixed>>
 */
function fetchFilteredRoutingRows(PDO $conn, array $workcenterIds, string $startDate, string $endDate): array
{
    if (empty($workcenterIds)) {
        return [];
    }

    $startTs = $startDate . ' 00:00:00';
    $endExclusiveTs = computeExclusiveEndTimestamp($endDate);
    $placeholders = implode(',', array_fill(0, count($workcenterIds), '?'));

    $sql = "
        SELECT
            h.productionhdid,
            TRIM(h.prdnmbr) AS prdnmbr,
            h.workcenterid,
            wc.workcentercode,
            wc.workcentername,
            h.prodcode,
            h.prodname,
            r.productionrtgid,
            r.rtgseq,
            r.rtgmsid,
            m.rtgname,
            r.startdate,
            r.enddate,
            r.prdqty,
            r.fgresult,
            r.fgrework
        FROM pdproductionrtg r
        INNER JOIN pdproductionhd h ON r.productionhdid = h.productionhdid
        LEFT JOIN pdrtgms m ON r.rtgmsid = m.rtgmsid
        LEFT JOIN pdworkcenter wc ON h.workcenterid = wc.workcenterid
        WHERE r.startdate >= ?
          AND r.startdate < ?
          AND h.workcenterid IN ({$placeholders})
        ORDER BY TRIM(h.prdnmbr) ASC, r.rtgseq ASC, r.productionrtgid ASC
    ";

    $params = array_merge([$startTs, $endExclusiveTs], array_values($workcenterIds));
    $stmt = $conn->prepare($sql);
    $stmt->execute($params);

    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Extract Y-m-d string from a PostgreSQL timestamp string, or null when empty.
 */
function extractDateYmd(?string $timestamp): ?string
{
    if ($timestamp === null || trim($timestamp) === '') {
        return null;
    }

    $ts = strtotime($timestamp);
    if ($ts === false) {
        return null;
    }

    return date('Y-m-d', $ts);
}

/**
 * Format a PostgreSQL timestamp into d/m/Y for compact display.
 */
function formatDateDisplay(?string $timestamp): string
{
    $ymd = extractDateYmd($timestamp);
    if ($ymd === null) {
        return '-';
    }

    return date('d/m/Y', strtotime($ymd));
}

/**
 * Format numeric routing quantity without trailing decimal zeros.
 */
function formatRoutingQty($qty): string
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
 * Group filtered routing rows from one database by prdnmbr.
 *
 * @param array<int, array<string, mixed>> $rows
 * @return array<string, array<string, mixed>>
 */
function groupFilteredRoutingsByPrdnmbr(array $rows): array
{
    $grouped = [];

    foreach ($rows as $row) {
        $prdnmbr = trim((string) ($row['prdnmbr'] ?? ''));
        if ($prdnmbr === '') {
            continue;
        }

        if (!isset($grouped[$prdnmbr])) {
            $grouped[$prdnmbr] = [
                'prdnmbr' => $prdnmbr,
                'productionhdid' => (int) ($row['productionhdid'] ?? 0),
                'workcenterid' => (int) ($row['workcenterid'] ?? 0),
                'workcentercode' => trim((string) ($row['workcentercode'] ?? '')),
                'workcentername' => trim((string) ($row['workcentername'] ?? '')),
                'prodcode' => trim((string) ($row['prodcode'] ?? '')),
                'prodname' => trim((string) ($row['prodname'] ?? '')),
                'rows' => [],
                'rtg_count' => 0,
                'rtgmsids' => [],
                'min_start' => null,
                'max_start' => null,
                'rtg_labels' => [],
            ];
        }

        $startYmd = extractDateYmd($row['startdate'] ?? null);
        $rtgSeq = $row['rtgseq'] !== null ? (int) $row['rtgseq'] : 0;
        $rtgMsId = $row['rtgmsid'] !== null ? (int) $row['rtgmsid'] : 0;
        $rtgName = trim((string) ($row['rtgname'] ?? ''));

        $grouped[$prdnmbr]['rows'][] = $row;
        $grouped[$prdnmbr]['rtg_count']++;
        $grouped[$prdnmbr]['rtgmsids'][] = $rtgMsId;

        $shortDate = $startYmd !== null ? date('d/m', strtotime($startYmd)) : '-';
        $seqPrefix = $rtgSeq > 0 ? "[{$rtgSeq}] " : '';
        $namePart = $rtgName !== '' ? $rtgName : "RTG #{$rtgMsId}";
        $grouped[$prdnmbr]['rtg_labels'][] = "{$seqPrefix}{$namePart} ({$shortDate})";

        if ($startYmd !== null) {
            if ($grouped[$prdnmbr]['min_start'] === null || $startYmd < $grouped[$prdnmbr]['min_start']) {
                $grouped[$prdnmbr]['min_start'] = $startYmd;
            }
            if ($grouped[$prdnmbr]['max_start'] === null || $startYmd > $grouped[$prdnmbr]['max_start']) {
                $grouped[$prdnmbr]['max_start'] = $startYmd;
            }
        }
    }

    foreach ($grouped as &$item) {
        sort($item['rtgmsids'], SORT_NUMERIC);
        $item['rtg_summary'] = implode(', ', $item['rtg_labels']);
        unset($item['rtg_labels']);
    }
    unset($item);

    return $grouped;
}

/**
 * Determine comparison status for one prdnmbr based on DB Lama vs DB Baru routing count.
 */
function classifyPrdnmbrStatus(?array $lamaGroup, ?array $baruGroup): string
{
    if ($lamaGroup === null && $baruGroup !== null) {
        return COMPARE_STATUS_ONLY_BARU;
    }
    if ($lamaGroup === null) {
        return COMPARE_STATUS_BELUM_NOL;
    }
    if ($baruGroup === null || (int) $baruGroup['rtg_count'] === 0) {
        return COMPARE_STATUS_BELUM_NOL;
    }
    if ((int) $baruGroup['rtg_count'] >= (int) $lamaGroup['rtg_count']) {
        return COMPARE_STATUS_SUDAH_INPUT;
    }

    return COMPARE_STATUS_BELUM_SEBAGIAN;
}

/**
 * Format a min-max Y-m-d date period into compact dd/mm/yyyy display.
 */
function formatPeriodRange(?string $minYmd, ?string $maxYmd): string
{
    if ($minYmd === null || $maxYmd === null) {
        return '-';
    }

    $minStr = date('d/m/Y', strtotime($minYmd));
    if ($minYmd === $maxYmd) {
        return $minStr;
    }

    return $minStr . ' - ' . date('d/m/Y', strtotime($maxYmd));
}

/**
 * Run the DB Lama anchored comparison between DB Lama (locked 2026-12-10..2026-12-18)
 * and DB Baru (dynamic startdate range) for the chosen workcenter IDs.
 *
 * @param array<int, int> $workcenterIds
 * @return array{
 *   summary_rows: array<int, array<string, mixed>>,
 *   detail_rows: array<int, array<string, mixed>>,
 *   counts: array<string, int>,
 *   timings_ms: array{lama: float, baru: float}
 * }
 */
function buildRoutingComparison(
    PDO $connLama,
    PDO $connBaru,
    array $workcenterIds,
    string $baruStartDate,
    string $baruEndDate
): array {
    $tLama0 = microtime(true);
    $rawLama = fetchFilteredRoutingRows($connLama, $workcenterIds, COMPARE_LAMA_START_DATE, COMPARE_LAMA_END_DATE);
    $lamaMs = round((microtime(true) - $tLama0) * 1000, 1);

    $tBaru0 = microtime(true);
    $rawBaru = fetchFilteredRoutingRows($connBaru, $workcenterIds, $baruStartDate, $baruEndDate);
    $baruMs = round((microtime(true) - $tBaru0) * 1000, 1);

    $lamaGrouped = groupFilteredRoutingsByPrdnmbr($rawLama);
    $baruGrouped = groupFilteredRoutingsByPrdnmbr($rawBaru);

    // Anchor strictly to prdnmbrs present in DB Lama (locked baseline).
    $lamaPrdnmbrs = array_keys($lamaGrouped);
    sort($lamaPrdnmbrs, SORT_STRING);

    $tPos0 = microtime(true);
    $positionsByCp = fetchCurrentPositionsInBaru($connBaru, $lamaPrdnmbrs);
    $posisiMs = round((microtime(true) - $tPos0) * 1000, 1);

    $summaryRows = [];
    $detailRows = [];
    $belumByRtgName = [];
    $bebanByPosisi = [];
    $counts = [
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
    ];

    foreach ($lamaPrdnmbrs as $prdnmbr) {
        $lamaGroup = $lamaGrouped[$prdnmbr];
        $baruGroup = $baruGrouped[$prdnmbr] ?? null;

        $status = classifyPrdnmbrStatus($lamaGroup, $baruGroup);
        $statusMeta = getCompareStatusMeta($status);

        $rtgCountLama = (int) $lamaGroup['rtg_count'];
        $rtgCountBaru = $baruGroup !== null ? (int) $baruGroup['rtg_count'] : 0;
        $kurangRtg = max(0, $rtgCountLama - $rtgCountBaru);
        $lebihRtg = max(0, $rtgCountBaru - $rtgCountLama);
        $isIdentik = ($baruGroup !== null && $rtgCountLama === $rtgCountBaru && $lamaGroup['rtgmsids'] === $baruGroup['rtgmsids']);

        $counts['harus_cp']++;
        $counts['harus_rtg'] += $rtgCountLama;
        $counts['total_rtg_lama'] += $rtgCountLama;
        $counts['total_rtg_baru_matched_cps'] += $rtgCountBaru;

        $belumRtgNames = [];
        if ($status === COMPARE_STATUS_SUDAH_INPUT) {
            $counts['sudah_cp']++;
            $counts['sudah_rtg'] += $rtgCountLama;
            $counts['sudah_baru_actual_rtg'] += $rtgCountBaru;
            if ($isIdentik) {
                $counts['identik_cp']++;
            }
            $subNote = $isIdentik
                ? 'Identik'
                : ($lebihRtg > 0 ? "+{$lebihRtg} rtg lebih di Baru" : 'Jumlah sama, rtgmsid beda');
        } else {
            $counts['belum_cp']++;
            $counts['belum_rtg'] += $rtgCountLama;
            if ($status === COMPARE_STATUS_BELUM_SEBAGIAN) {
                $counts['belum_sebagian_cp']++;
                $counts['belum_sebagian_rtg_lama'] += $rtgCountLama;
                $counts['belum_sebagian_kurang_rtg'] += $kurangRtg;
                $subNote = "Kurang {$kurangRtg} rtg";
            } else {
                $counts['belum_nol_cp']++;
                $counts['belum_nol_rtg'] += $rtgCountLama;
                $subNote = '0 rtg di DB Baru';
            }

            $cpRtgSet = [];
            foreach ($lamaGroup['rows'] as $lamaRow) {
                $rtgName = resolveDisplayRtgName($lamaRow);
                if (!isset($belumByRtgName[$rtgName])) {
                    $belumByRtgName[$rtgName] = [
                        'rtgname' => $rtgName,
                        'rtg_count' => 0,
                        'cp_count' => 0,
                        'belum_sebagian_rtg' => 0,
                        'belum_nol_rtg' => 0,
                    ];
                }
                $belumByRtgName[$rtgName]['rtg_count']++;
                if ($status === COMPARE_STATUS_BELUM_SEBAGIAN) {
                    $belumByRtgName[$rtgName]['belum_sebagian_rtg']++;
                } else {
                    $belumByRtgName[$rtgName]['belum_nol_rtg']++;
                }
                if (!isset($cpRtgSet[$rtgName])) {
                    $cpRtgSet[$rtgName] = true;
                    $belumByRtgName[$rtgName]['cp_count']++;
                }
            }
            $belumRtgNames = array_keys($cpRtgSet);
            sort($belumRtgNames, SORT_STRING);
        }

        $wcCode = $lamaGroup['workcentercode'] ?? '';
        $wcName = $lamaGroup['workcentername'] ?? '';
        $wcDisplay = trim(($wcCode !== '' ? $wcCode . ' - ' : '') . $wcName);
        if ($wcDisplay === '') {
            $wcDisplay = 'ID ' . (string) ($lamaGroup['workcenterid'] ?? '');
        }

        $posInfo = $positionsByCp[$prdnmbr] ?? [
            'pos_state' => 'NOT_IN_BARU',
            'posisi_saat_ini' => 'Belum Ada di DB Baru',
            'next_routing' => '-',
            'pos_group_label' => 'Belum Ada di DB Baru',
        ];
        $posGroupLabel = (string) $posInfo['pos_group_label'];
        $posState = (string) $posInfo['pos_state'];

        if ($status !== COMPARE_STATUS_SUDAH_INPUT) {
            if (!isset($bebanByPosisi[$posGroupLabel])) {
                $bebanByPosisi[$posGroupLabel] = [
                    'posisi_name' => $posGroupLabel,
                    'cp_count' => 0,
                    'total_kurang_rtg' => 0,
                    'in_progress_cp' => 0,
                    'belum_start_cp' => 0,
                    'at_last_cp' => 0,
                    'not_in_baru_cp' => 0,
                ];
            }
            $bebanByPosisi[$posGroupLabel]['cp_count']++;
            $bebanByPosisi[$posGroupLabel]['total_kurang_rtg'] += $kurangRtg;
            if ($posState === 'IN_PROGRESS') {
                $bebanByPosisi[$posGroupLabel]['in_progress_cp']++;
            } elseif ($posState === 'BELUM_START') {
                $bebanByPosisi[$posGroupLabel]['belum_start_cp']++;
            } elseif ($posState === 'AT_LAST_STEP') {
                $bebanByPosisi[$posGroupLabel]['at_last_cp']++;
            } else {
                $bebanByPosisi[$posGroupLabel]['not_in_baru_cp']++;
            }
        }

        $summaryRows[] = [
            'prdnmbr' => $prdnmbr,
            'workcenterid' => (int) ($lamaGroup['workcenterid'] ?? 0),
            'workcenter_display' => $wcDisplay,
            'prodcode' => (string) ($lamaGroup['prodcode'] ?? ''),
            'prodname' => (string) ($lamaGroup['prodname'] ?? ''),
            'rtg_count_lama' => $rtgCountLama,
            'rtg_count_baru' => $rtgCountBaru,
            'kurang_rtg' => $kurangRtg,
            'lebih_rtg' => $lebihRtg,
            'is_identik' => $isIdentik,
            'sub_note' => $subNote,
            'period_lama' => formatPeriodRange($lamaGroup['min_start'], $lamaGroup['max_start']),
            'period_baru' => $baruGroup !== null ? formatPeriodRange($baruGroup['min_start'], $baruGroup['max_start']) : '-',
            'rtg_summary_lama' => $lamaGroup['rtg_summary'],
            'rtg_summary_baru' => $baruGroup !== null ? $baruGroup['rtg_summary'] : '-',
            'status' => $status,
            'status_label' => $statusMeta['label'],
            'belum_rtg_names' => $belumRtgNames,
            'posisi_saat_ini' => (string) $posInfo['posisi_saat_ini'],
            'next_routing' => (string) $posInfo['next_routing'],
            'pos_state' => $posState,
            'pos_group_label' => $posGroupLabel,
        ];

        $appendDetail = static function (array $rows, string $sourceLabel) use (&$detailRows, $prdnmbr, $wcDisplay, $status, $statusMeta): void {
            foreach ($rows as $row) {
                $detailRows[] = [
                    'prdnmbr' => $prdnmbr,
                    'status' => $status,
                    'status_label' => $statusMeta['label'],
                    'source_db' => $sourceLabel,
                    'workcenter_display' => $wcDisplay,
                    'prodcode' => trim((string) ($row['prodcode'] ?? '')),
                    'prodname' => trim((string) ($row['prodname'] ?? '')),
                    'rtgseq' => $row['rtgseq'] !== null ? (int) $row['rtgseq'] : null,
                    'rtgmsid' => $row['rtgmsid'] !== null ? (int) $row['rtgmsid'] : null,
                    'rtgname' => trim((string) ($row['rtgname'] ?? '')),
                    'startdate' => formatDateDisplay($row['startdate'] ?? null),
                    'enddate' => formatDateDisplay($row['enddate'] ?? null),
                    'prdqty' => $row['prdqty'] ?? null,
                    'fgresult' => trim((string) ($row['fgresult'] ?? '')),
                    'fgrework' => trim((string) ($row['fgrework'] ?? '')),
                ];
            }
        };

        $appendDetail($lamaGroup['rows'], 'DB LAMA');
        if ($baruGroup !== null) {
            $appendDetail($baruGroup['rows'], 'DB BARU');
        }
    }

    $belumRtgList = array_values($belumByRtgName);
    usort($belumRtgList, static function (array $a, array $b): int {
        if ($a['rtg_count'] !== $b['rtg_count']) {
            return $b['rtg_count'] <=> $a['rtg_count'];
        }
        return strcasecmp($a['rtgname'], $b['rtgname']);
    });

    $bebanPosisiList = array_values($bebanByPosisi);
    usort($bebanPosisiList, static function (array $a, array $b): int {
        if ($a['cp_count'] !== $b['cp_count']) {
            return $b['cp_count'] <=> $a['cp_count'];
        }
        if ($a['total_kurang_rtg'] !== $b['total_kurang_rtg']) {
            return $b['total_kurang_rtg'] <=> $a['total_kurang_rtg'];
        }
        return strcasecmp($a['posisi_name'], $b['posisi_name']);
    });

    return [
        'summary_rows' => $summaryRows,
        'detail_rows' => $detailRows,
        'belum_by_rtgname' => $belumRtgList,
        'beban_by_posisi' => $bebanPosisiList,
        'counts' => $counts,
        'timings_ms' => ['lama' => $lamaMs, 'baru' => $baruMs, 'posisi' => $posisiMs],
    ];
}

/**
 * Query DB Baru for the current routing position (last prdqty > 0 rtgseq + 1)
 * and next routing of each CP using a single-scan MATERIALIZED CTE.
 *
 * @param array<int, string> $prdnmbrs
 * @return array<string, array{pos_state: string, posisi_saat_ini: string, next_routing: string, pos_group_label: string}>
 */
function fetchCurrentPositionsInBaru(PDO $connBaru, array $prdnmbrs): array
{
    if (empty($prdnmbrs)) {
        return [];
    }

    $result = [];
    foreach (array_chunk(array_values($prdnmbrs), 2000) as $chunk) {
        $placeholders = implode(',', array_fill(0, count($chunk), '?'));
        $sql = "
            WITH target_hd AS (
                SELECT productionhdid, TRIM(prdnmbr) AS prdnmbr
                FROM pdproductionhd
                WHERE TRIM(prdnmbr) IN ({$placeholders})
            ),
            hd_rtgs AS MATERIALIZED (
                SELECT
                    r.productionhdid,
                    r.productionrtgid,
                    r.rtgseq,
                    r.rtgmsid,
                    r.prdqty
                FROM pdproductionrtg r
                INNER JOIN target_hd th ON th.productionhdid = r.productionhdid
            ),
            rtg_bounds AS (
                SELECT
                    productionhdid,
                    MAX(CASE WHEN prdqty > 0 THEN rtgseq END) AS last_done_seq,
                    MIN(rtgseq) AS first_seq,
                    MAX(rtgseq) AS max_seq
                FROM hd_rtgs
                GROUP BY productionhdid
            ),
            pos_calc AS (
                SELECT
                    th.productionhdid,
                    th.prdnmbr,
                    rb.last_done_seq,
                    rb.first_seq,
                    rb.max_seq,
                    CASE
                        WHEN rb.first_seq IS NULL THEN NULL
                        WHEN rb.last_done_seq IS NULL THEN rb.first_seq
                        WHEN rb.last_done_seq >= rb.max_seq THEN rb.last_done_seq
                        ELSE rb.last_done_seq + 1
                    END AS current_seq,
                    CASE
                        WHEN rb.first_seq IS NULL THEN 'NO_PLANNED_RTG'
                        WHEN rb.last_done_seq IS NULL THEN 'BELUM_START'
                        WHEN rb.last_done_seq >= rb.max_seq THEN 'AT_LAST_STEP'
                        ELSE 'IN_PROGRESS'
                    END AS pos_state
                FROM target_hd th
                LEFT JOIN rtg_bounds rb ON rb.productionhdid = th.productionhdid
            )
            SELECT DISTINCT ON (pc.prdnmbr)
                pc.prdnmbr,
                pc.pos_state,
                TRIM(r1.rtgname) AS posisi_saat_ini,
                TRIM(r2.rtgname) AS next_routing,
                a.rtgmsid AS cur_rtgmsid
            FROM pos_calc pc
            LEFT JOIN hd_rtgs a
                ON a.productionhdid = pc.productionhdid
               AND a.rtgseq = pc.current_seq
            LEFT JOIN pdrtgms r1 ON r1.rtgmsid = a.rtgmsid
            LEFT JOIN hd_rtgs b
                ON b.productionhdid = pc.productionhdid
               AND b.rtgseq = pc.current_seq + 1
               AND pc.pos_state <> 'AT_LAST_STEP'
            LEFT JOIN pdrtgms r2 ON r2.rtgmsid = b.rtgmsid
            ORDER BY pc.prdnmbr ASC, a.rtgseq ASC, a.productionrtgid ASC, b.rtgseq ASC, b.productionrtgid ASC
        ";

        $stmt = $connBaru->prepare($sql);
        $stmt->execute($chunk);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $cp = trim((string) ($row['prdnmbr'] ?? ''));
            if ($cp === '') {
                continue;
            }
            $state = (string) ($row['pos_state'] ?? 'NO_PLANNED_RTG');
            $curName = trim((string) ($row['posisi_saat_ini'] ?? ''));
            $nextName = trim((string) ($row['next_routing'] ?? ''));
            if ($curName === '' && $row['cur_rtgmsid'] !== null) {
                $curName = 'RTG #' . (int) $row['cur_rtgmsid'];
            }

            if ($state === 'NO_PLANNED_RTG' || $curName === '') {
                $posisiDisp = 'Belum Ada Routing di DB Baru';
                $groupLabel = 'Belum Ada Routing di DB Baru';
                $nextDisp = '-';
            } elseif ($state === 'AT_LAST_STEP') {
                $posisiDisp = $curName;
                $groupLabel = 'Selesai di Baru (' . $curName . ')';
                $nextDisp = '-';
            } else {
                $posisiDisp = $curName;
                $groupLabel = $curName;
                $nextDisp = $nextName !== '' ? $nextName : '-';
            }

            $result[$cp] = [
                'pos_state' => $state,
                'posisi_saat_ini' => $posisiDisp,
                'next_routing' => $nextDisp,
                'pos_group_label' => $groupLabel,
            ];
        }
    }

    return $result;
}

/**
 * Filter comparison summary and detail rows by status filter mode, rtgname, and/or current DB Baru position.
 *
 * @param array<string, mixed> $comparison
 * @return array<string, mixed>
 */
function filterComparisonByStatus(
    array $comparison,
    ?string $statusFilter,
    ?string $rtgNameFilter = null,
    ?string $posisiFilter = null
): array {
    $filterOptions = getCompareFilterOptions();
    $cleanFilter = trim((string) $statusFilter);
    $hasStatusFilter = ($cleanFilter !== '' && isset($filterOptions[$cleanFilter]));
    $cleanRtg = trim((string) $rtgNameFilter);
    $cleanPosisi = trim((string) $posisiFilter);

    if (!$hasStatusFilter && $cleanRtg === '' && $cleanPosisi === '') {
        return $comparison;
    }

    $filteredSummary = array_values(array_filter(
        $comparison['summary_rows'],
        static function (array $row) use ($hasStatusFilter, $cleanFilter, $cleanRtg, $cleanPosisi): bool {
            if ($hasStatusFilter && !doesSummaryRowMatchFilter($row, $cleanFilter)) {
                return false;
            }
            if ($cleanRtg !== '') {
                if (($row['status'] ?? '') === COMPARE_STATUS_SUDAH_INPUT) {
                    return false;
                }
                if (!in_array($cleanRtg, $row['belum_rtg_names'] ?? [], true)) {
                    return false;
                }
            }
            if ($cleanPosisi !== '') {
                if (($row['status'] ?? '') === COMPARE_STATUS_SUDAH_INPUT) {
                    return false;
                }
                if (($row['pos_group_label'] ?? '') !== $cleanPosisi) {
                    return false;
                }
            }
            return true;
        }
    ));

    $allowedPrdnmbrs = [];
    foreach ($filteredSummary as $row) {
        $allowedPrdnmbrs[(string) $row['prdnmbr']] = true;
    }

    $comparison['summary_rows'] = $filteredSummary;
    $comparison['detail_rows'] = array_values(array_filter(
        $comparison['detail_rows'],
        static fn (array $row): bool => isset($allowedPrdnmbrs[(string) $row['prdnmbr']])
    ));

    return $comparison;
}

/**
 * Resolve trimmed display rtgname with a consistent fallback when master name is missing.
 */
function resolveDisplayRtgName(array $row): string
{
    $rtgName = trim((string) ($row['rtgname'] ?? ''));
    if ($rtgName !== '') {
        return $rtgName;
    }

    $mid = $row['rtgmsid'] !== null ? (int) $row['rtgmsid'] : 0;

    return "RTG #{$mid}";
}

/**
 * Build per-routing (1 sheet = 1 routing) export payloads for selected BELUM_INPUT rtgnames.
 * Each sheet contains 1 row per unique CP (prdnmbr) along with that routing's Lama vs Baru status.
 *
 * @param array<string, mixed> $comparison
 * @param array<int, string> $selectedRtgNames
 * @return array<int, array<string, mixed>>
 */
function buildPerRoutingExportPayloads(array $comparison, array $selectedRtgNames): array
{
    $orderedSelected = [];
    $selectedSet = [];
    foreach ($selectedRtgNames as $rawName) {
        $clean = trim((string) $rawName);
        if ($clean === '' || isset($selectedSet[$clean])) {
            continue;
        }
        $selectedSet[$clean] = true;
        $orderedSelected[] = $clean;
    }

    if (empty($orderedSelected)) {
        return [];
    }

    $belumCpMap = [];
    foreach ($comparison['summary_rows'] as $row) {
        if (($row['status'] ?? '') !== COMPARE_STATUS_SUDAH_INPUT) {
            $belumCpMap[(string) $row['prdnmbr']] = $row;
        }
    }

    // Group detail rows once by [rtgname][prdnmbr] to avoid repeated O(N*M) scans.
    $perRtgCpAcc = [];
    foreach ($comparison['detail_rows'] as $dRow) {
        $prdnmbr = (string) ($dRow['prdnmbr'] ?? '');
        if (!isset($belumCpMap[$prdnmbr])) {
            continue;
        }
        $rtgName = resolveDisplayRtgName($dRow);
        if (!isset($selectedSet[$rtgName])) {
            continue;
        }

        if (!isset($perRtgCpAcc[$rtgName][$prdnmbr])) {
            $perRtgCpAcc[$rtgName][$prdnmbr] = [
                'lama_occ' => 0,
                'baru_occ' => 0,
                'lama_starts' => [],
                'baru_starts' => [],
            ];
        }

        $startDisp = trim((string) ($dRow['startdate'] ?? '-'));
        if (($dRow['source_db'] ?? '') === 'DB LAMA') {
            $perRtgCpAcc[$rtgName][$prdnmbr]['lama_occ']++;
            if ($startDisp !== '' && $startDisp !== '-') {
                $perRtgCpAcc[$rtgName][$prdnmbr]['lama_starts'][$startDisp] = true;
            }
        } elseif (($dRow['source_db'] ?? '') === 'DB BARU') {
            $perRtgCpAcc[$rtgName][$prdnmbr]['baru_occ']++;
            if ($startDisp !== '' && $startDisp !== '-') {
                $perRtgCpAcc[$rtgName][$prdnmbr]['baru_starts'][$startDisp] = true;
            }
        }
    }

    $payloads = [];
    foreach ($orderedSelected as $rtgName) {
        $cpMap = $perRtgCpAcc[$rtgName] ?? [];
        $rows = [];
        $totalRtgOcc = 0;
        $belumDiBaruCp = 0;
        $sudahDiBaruCp = 0;

        foreach ($belumCpMap as $prdnmbr => $summaryRow) {
            if (!isset($cpMap[$prdnmbr]) || $cpMap[$prdnmbr]['lama_occ'] <= 0) {
                continue;
            }
            $acc = $cpMap[$prdnmbr];
            $lamaOcc = (int) $acc['lama_occ'];
            $baruOcc = (int) $acc['baru_occ'];
            $totalRtgOcc += $lamaOcc;

            if ($baruOcc === 0) {
                $rtgBaruStatusCode = 'BELUM';
                $rtgBaruStatusLabel = 'Belum Ada di Baru';
                $belumDiBaruCp++;
            } elseif ($baruOcc < $lamaOcc) {
                $rtgBaruStatusCode = 'KURANG';
                $rtgBaruStatusLabel = "Kurang ({$baruOcc}/{$lamaOcc})";
                $belumDiBaruCp++;
            } else {
                $rtgBaruStatusCode = 'SUDAH';
                $rtgBaruStatusLabel = "Sudah Ada ({$baruOcc})";
                $sudahDiBaruCp++;
            }

            $rows[] = [
                'prdnmbr' => $prdnmbr,
                'workcenter_display' => (string) ($summaryRow['workcenter_display'] ?? ''),
                'prodcode' => (string) ($summaryRow['prodcode'] ?? ''),
                'prodname' => (string) ($summaryRow['prodname'] ?? ''),
                'rtg_count_lama' => (int) ($summaryRow['rtg_count_lama'] ?? 0),
                'rtg_count_baru' => (int) ($summaryRow['rtg_count_baru'] ?? 0),
                'kurang_rtg' => (int) ($summaryRow['kurang_rtg'] ?? 0),
                'lama_occ' => $lamaOcc,
                'baru_occ' => $baruOcc,
                'rtg_baru_status_code' => $rtgBaruStatusCode,
                'rtg_baru_status_label' => $rtgBaruStatusLabel,
                'lama_startdates' => !empty($acc['lama_starts']) ? implode(', ', array_keys($acc['lama_starts'])) : '-',
                'baru_startdates' => !empty($acc['baru_starts']) ? implode(', ', array_keys($acc['baru_starts'])) : '-',
                'status' => (string) ($summaryRow['status'] ?? ''),
                'status_label' => (string) ($summaryRow['status_label'] ?? ''),
                'sub_note' => (string) ($summaryRow['sub_note'] ?? ''),
            ];
        }

        $payloads[] = [
            'rtgname' => $rtgName,
            'total_rtg_occ' => $totalRtgOcc,
            'cp_count' => count($rows),
            'rtg_belum_di_baru_cp' => $belumDiBaruCp,
            'rtg_sudah_di_baru_cp' => $sudahDiBaruCp,
            'rows' => $rows,
        ];
    }

    return $payloads;
}

/**
 * Build per-position (1 sheet = 1 current DB Baru position) export payloads for selected BELUM_INPUT positions.
 *
 * @param array<string, mixed> $comparison
 * @param array<int, string> $selectedPositions
 * @return array<int, array<string, mixed>>
 */
function buildPerPosisiExportPayloads(array $comparison, array $selectedPositions): array
{
    $orderedSelected = [];
    $selectedSet = [];
    foreach ($selectedPositions as $rawName) {
        $clean = trim((string) $rawName);
        if ($clean === '' || isset($selectedSet[$clean])) {
            continue;
        }
        $selectedSet[$clean] = true;
        $orderedSelected[] = $clean;
    }

    if (empty($orderedSelected)) {
        return [];
    }

    $grouped = [];
    foreach ($comparison['summary_rows'] as $row) {
        if (($row['status'] ?? '') === COMPARE_STATUS_SUDAH_INPUT) {
            continue;
        }
        $posGroup = (string) ($row['pos_group_label'] ?? '');
        if (!isset($selectedSet[$posGroup])) {
            continue;
        }
        $grouped[$posGroup][] = $row;
    }

    $payloads = [];
    foreach ($orderedSelected as $posName) {
        $rows = $grouped[$posName] ?? [];
        $totalKurang = 0;
        $inProgress = 0;
        $belumStart = 0;
        $atLast = 0;
        $notInBaru = 0;

        foreach ($rows as $r) {
            $totalKurang += (int) ($r['kurang_rtg'] ?? 0);
            $st = (string) ($r['pos_state'] ?? '');
            if ($st === 'IN_PROGRESS') {
                $inProgress++;
            } elseif ($st === 'BELUM_START') {
                $belumStart++;
            } elseif ($st === 'AT_LAST_STEP') {
                $atLast++;
            } else {
                $notInBaru++;
            }
        }

        $payloads[] = [
            'posisi_name' => $posName,
            'cp_count' => count($rows),
            'total_kurang_rtg' => $totalKurang,
            'in_progress_cp' => $inProgress,
            'belum_start_cp' => $belumStart,
            'at_last_cp' => $atLast,
            'not_in_baru_cp' => $notInBaru,
            'rows' => $rows,
        ];
    }

    return $payloads;
}

/**
 * Fetch header metadata and all routing rows (regardless of startdate) for a single prdnmbr.
 *
 * @return array{
 *   header: array<string, mixed>|null,
 *   routings: array<int, array<string, mixed>>,
 *   stats: array{total: int, started: int, in_filter: int, unstarted: int}
 * }
 */
function fetchSinglePrdnmbrRoutings(
    PDO $conn,
    string $prdnmbr,
    string $filterStartDate,
    string $filterEndDate
): array {
    $hdSql = "
        SELECT
            h.productionhdid,
            TRIM(h.prdnmbr) AS prdnmbr,
            h.workcenterid,
            wc.workcentercode,
            wc.workcentername,
            h.prodcode,
            h.prodname,
            h.fgstatus,
            h.prdqty,
            h.prddate,
            h.startdate AS hd_startdate,
            h.enddate AS hd_enddate
        FROM pdproductionhd h
        LEFT JOIN pdworkcenter wc ON h.workcenterid = wc.workcenterid
        WHERE TRIM(h.prdnmbr) = ?
        ORDER BY h.productionhdid DESC
        LIMIT 1
    ";

    $hdStmt = $conn->prepare($hdSql);
    $hdStmt->execute([$prdnmbr]);
    $headerRow = $hdStmt->fetch(PDO::FETCH_ASSOC);

    if (!$headerRow) {
        return [
            'header' => null,
            'routings' => [],
            'stats' => ['total' => 0, 'started' => 0, 'in_filter' => 0, 'unstarted' => 0],
        ];
    }

    $rtgSql = "
        SELECT
            r.productionrtgid,
            r.rtgseq,
            r.rtgmsid,
            m.rtgname,
            r.startdate,
            r.enddate,
            r.prdqty,
            r.fgresult,
            r.fgrework
        FROM pdproductionrtg r
        LEFT JOIN pdrtgms m ON r.rtgmsid = m.rtgmsid
        WHERE r.productionhdid = ?
        ORDER BY r.rtgseq ASC, r.productionrtgid ASC
    ";

    $rtgStmt = $conn->prepare($rtgSql);
    $rtgStmt->execute([(int) $headerRow['productionhdid']]);
    $rawRoutings = $rtgStmt->fetchAll(PDO::FETCH_ASSOC);

    $routings = [];
    $stats = ['total' => 0, 'started' => 0, 'in_filter' => 0, 'unstarted' => 0];

    foreach ($rawRoutings as $row) {
        $startYmd = extractDateYmd($row['startdate'] ?? null);
        $endYmd = extractDateYmd($row['enddate'] ?? null);
        $inFilter = ($startYmd !== null && $startYmd >= $filterStartDate && $startYmd <= $filterEndDate);

        if ($startYmd === null) {
            $state = 'BELUM_START';
            $stateLabel = 'Belum Start';
            $stats['unstarted']++;
        } elseif ($endYmd === null) {
            $state = 'AKTIF';
            $stateLabel = 'Sedang Jalan';
            $stats['started']++;
        } else {
            $state = 'SELESAI';
            $stateLabel = 'Terisi';
            $stats['started']++;
        }

        if ($inFilter) {
            $stats['in_filter']++;
        }
        $stats['total']++;

        $routings[] = [
            'productionrtgid' => (int) ($row['productionrtgid'] ?? 0),
            'rtgseq' => $row['rtgseq'] !== null ? (int) $row['rtgseq'] : 0,
            'rtgmsid' => $row['rtgmsid'] !== null ? (int) $row['rtgmsid'] : 0,
            'rtgname' => trim((string) ($row['rtgname'] ?? '')),
            'startdate_ymd' => $startYmd,
            'startdate_disp' => formatDateDisplay($row['startdate'] ?? null),
            'enddate_ymd' => $endYmd,
            'enddate_disp' => formatDateDisplay($row['enddate'] ?? null),
            'prdqty_disp' => formatRoutingQty($row['prdqty'] ?? null),
            'fgresult' => trim((string) ($row['fgresult'] ?? '')),
            'fgrework' => trim((string) ($row['fgrework'] ?? '')),
            'in_filter' => $inFilter,
            'state' => $state,
            'state_label' => $stateLabel,
        ];
    }

    $wcDisplay = trim(
        (trim((string) ($headerRow['workcentercode'] ?? '')) !== '' ? trim((string) $headerRow['workcentercode']) . ' - ' : '')
        . trim((string) ($headerRow['workcentername'] ?? ''))
    );

    $formattedHeader = [
        'productionhdid' => (int) $headerRow['productionhdid'],
        'prdnmbr' => trim((string) $headerRow['prdnmbr']),
        'workcenterid' => (int) ($headerRow['workcenterid'] ?? 0),
        'workcenter_display' => $wcDisplay !== '' ? $wcDisplay : ('ID ' . (string) ($headerRow['workcenterid'] ?? '')),
        'prodcode' => trim((string) ($headerRow['prodcode'] ?? '')),
        'prodname' => trim((string) ($headerRow['prodname'] ?? '')),
        'fgstatus' => trim((string) ($headerRow['fgstatus'] ?? '')),
        'prdqty_disp' => formatRoutingQty($headerRow['prdqty'] ?? null),
        'prddate_disp' => formatDateDisplay($headerRow['prddate'] ?? null),
    ];

    return [
        'header' => $formattedHeader,
        'routings' => $routings,
        'stats' => $stats,
    ];
}

/**
 * Align two routing lists side-by-side by rtgseq so differences in routing step,
 * missing steps, or shifted startdates are immediately visible.
 *
 * @param array<int, array<string, mixed>> $lamaRoutings
 * @param array<int, array<string, mixed>> $baruRoutings
 * @return array<int, array{seq: int, lama: array<string, mixed>|null, baru: array<string, mixed>|null, pair_status: string, pair_label: string}>
 */
function alignRoutingsSideBySide(array $lamaRoutings, array $baruRoutings): array
{
    $lamaBySeq = [];
    foreach ($lamaRoutings as $row) {
        $lamaBySeq[(int) $row['rtgseq']][] = $row;
    }

    $baruBySeq = [];
    foreach ($baruRoutings as $row) {
        $baruBySeq[(int) $row['rtgseq']][] = $row;
    }

    $allSeqs = array_unique(array_merge(array_keys($lamaBySeq), array_keys($baruBySeq)));
    sort($allSeqs, SORT_NUMERIC);

    $aligned = [];
    foreach ($allSeqs as $seq) {
        $lList = $lamaBySeq[$seq] ?? [];
        $bList = $baruBySeq[$seq] ?? [];
        $slotCount = max(count($lList), count($bList));

        for ($i = 0; $i < $slotCount; $i++) {
            $lRow = $lList[$i] ?? null;
            $bRow = $bList[$i] ?? null;

            if ($lRow !== null && $bRow === null) {
                $pairStatus = 'ONLY_LAMA';
                $pairLabel = 'Hanya DB Lama';
            } elseif ($lRow === null && $bRow !== null) {
                $pairStatus = 'ONLY_BARU';
                $pairLabel = 'Hanya DB Baru';
            } elseif ((int) $lRow['rtgmsid'] !== (int) $bRow['rtgmsid']) {
                $pairStatus = 'DIFF_RTG';
                $pairLabel = 'Beda Routing';
            } elseif ($lRow['startdate_ymd'] !== $bRow['startdate_ymd']) {
                $pairStatus = 'DIFF_DATE';
                $pairLabel = 'RTG Sama, Beda Tgl';
            } else {
                $pairStatus = 'EXACT';
                $pairLabel = 'Identik';
            }

            $aligned[] = [
                'seq' => $seq,
                'lama' => $lRow,
                'baru' => $bRow,
                'pair_status' => $pairStatus,
                'pair_label' => $pairLabel,
            ];
        }
    }

    return $aligned;
}

/**
 * Build complete modal payload for one prdnmbr across DB Lama and DB Baru,
 * containing both the filtered-date comparison and the full all-dates comparison.
 *
 * @return array<string, mixed>
 */
function fetchPrdnmbrFullDetail(
    PDO $connLama,
    PDO $connBaru,
    string $prdnmbr,
    string $baruStartDate,
    string $baruEndDate
): array {
    $cleanCp = trim($prdnmbr);
    $lamaData = fetchSinglePrdnmbrRoutings($connLama, $cleanCp, COMPARE_LAMA_START_DATE, COMPARE_LAMA_END_DATE);
    $baruData = fetchSinglePrdnmbrRoutings($connBaru, $cleanCp, $baruStartDate, $baruEndDate);

    $lamaFiltered = array_values(array_filter(
        $lamaData['routings'],
        static fn (array $r): bool => $r['in_filter'] === true
    ));
    $baruFiltered = array_values(array_filter(
        $baruData['routings'],
        static fn (array $r): bool => $r['in_filter'] === true
    ));

    $lamaFilteredGroup = !empty($lamaFiltered) ? [
        'rtg_count' => count($lamaFiltered),
        'rtgmsids' => (static function (array $rows): array {
            $ids = array_map(static fn (array $r): int => (int) $r['rtgmsid'], $rows);
            sort($ids, SORT_NUMERIC);
            return $ids;
        })($lamaFiltered),
    ] : null;

    $baruFilteredGroup = !empty($baruFiltered) ? [
        'rtg_count' => count($baruFiltered),
        'rtgmsids' => (static function (array $rows): array {
            $ids = array_map(static fn (array $r): int => (int) $r['rtgmsid'], $rows);
            sort($ids, SORT_NUMERIC);
            return $ids;
        })($baruFiltered),
    ] : null;

    $status = classifyPrdnmbrStatus($lamaFilteredGroup, $baruFilteredGroup);
    $statusMeta = getCompareStatusMeta($status);

    return [
        'prdnmbr' => $cleanCp,
        'status' => $status,
        'status_label' => $statusMeta['label'],
        'status_badge_class' => $statusMeta['badge_class'],
        'filter' => [
            'lama_start' => COMPARE_LAMA_START_DATE,
            'lama_end' => COMPARE_LAMA_END_DATE,
            'baru_start' => $baruStartDate,
            'baru_end' => $baruEndDate,
        ],
        'lama' => [
            'header' => $lamaData['header'],
            'stats' => $lamaData['stats'],
        ],
        'baru' => [
            'header' => $baruData['header'],
            'stats' => $baruData['stats'],
        ],
        'aligned_filtered' => alignRoutingsSideBySide($lamaFiltered, $baruFiltered),
        'aligned_all' => alignRoutingsSideBySide($lamaData['routings'], $baruData['routings']),
    ];
}
