<?php
/**
 * Shared Helper untuk Sinkronisasi No PO ERP ke PR Online
 * Mencocokkan PO secara akurat per item produk (prpodt.poppdtid = dbo.pr_online_detail.ppdtid)
 */

/**
 * Memastikan kolom no_po & po_date tersedia di dbo.pr_online_detail
 * dan kolom dbo.pr_online_header.no_po cukup lebar menampung multi-PO.
 */
function ensurePrOnlinePoSchema($conn) {
    static $ensured = false;
    if ($ensured || !$conn) {
        return;
    }

    $ddl = "
        IF OBJECT_ID('dbo.pr_online_detail', 'U') IS NOT NULL
        BEGIN
            IF COL_LENGTH('dbo.pr_online_detail', 'no_po') IS NULL
                ALTER TABLE dbo.pr_online_detail ADD no_po VARCHAR(500) NULL;
            IF COL_LENGTH('dbo.pr_online_detail', 'po_date') IS NULL
                ALTER TABLE dbo.pr_online_detail ADD po_date DATE NULL;
        END;

        IF OBJECT_ID('dbo.pr_online_header', 'U') IS NOT NULL
           AND COL_LENGTH('dbo.pr_online_header', 'no_po') IS NOT NULL
           AND COL_LENGTH('dbo.pr_online_header', 'no_po') < 500
        BEGIN
            ALTER TABLE dbo.pr_online_header ALTER COLUMN no_po VARCHAR(500) NULL;
        END;
    ";

    sqlsrv_query($conn, $ddl);
    $ensured = true;
}

/**
 * Menghitung ulang ringkasan no_po, po_date, dan status_pengerjaan pada dbo.pr_online_header
 * berdasarkan item-item di dbo.pr_online_detail milik header tersebut.
 * Header hanya menjadi 'Selesai' apabila SEMUA item terpilih sudah memiliki No PO.
 */
function recalculateHeaderPoStatus($conn, $headerId) {
    $headerId = (int)$headerId;
    if ($headerId <= 0) {
        return false;
    }

    $hdrStmt = sqlsrv_query(
        $conn,
        "SELECT no_po, po_date, status_pengerjaan, pic_username FROM dbo.pr_online_header WHERE id = ?",
        [$headerId]
    );
    $hdr = $hdrStmt ? sqlsrv_fetch_array($hdrStmt, SQLSRV_FETCH_ASSOC) : null;
    if (!$hdr) {
        return false;
    }

    $dtStmt = sqlsrv_query(
        $conn,
        "SELECT no_po, po_date FROM dbo.pr_online_detail WHERE header_id = ?",
        [$headerId]
    );

    $totalItems  = 0;
    $itemsWithPo = 0;
    $uniquePos   = [];
    $maxPoDate   = null;

    if ($dtStmt !== false) {
        while ($row = sqlsrv_fetch_array($dtStmt, SQLSRV_FETCH_ASSOC)) {
            $totalItems++;
            $rawNoPo = trim((string)($row['no_po'] ?? ''));
            if ($rawNoPo !== '') {
                $itemsWithPo++;
                foreach (explode(',', $rawNoPo) as $part) {
                    $poCode = trim($part);
                    if ($poCode !== '') {
                        $uniquePos[$poCode] = true;
                    }
                }
            }

            if (!empty($row['po_date'])) {
                $dtStr = ($row['po_date'] instanceof DateTime)
                    ? $row['po_date']->format('Y-m-d')
                    : substr((string)$row['po_date'], 0, 10);
                if ($dtStr !== '' && ($maxPoDate === null || $dtStr > $maxPoDate)) {
                    $maxPoDate = $dtStr;
                }
            }
        }
    }

    $newNoPo = !empty($uniquePos) ? implode(', ', array_keys($uniquePos)) : null;
    $newPoDate = $newNoPo !== null ? $maxPoDate : null;
    $allItemsHavePo = ($totalItems > 0 && $itemsWithPo === $totalItems);

    $curStatus = trim((string)($hdr['status_pengerjaan'] ?? 'Belum Dikerjakan'));
    if ($allItemsHavePo) {
        $newStatus = 'Selesai';
    } elseif ($curStatus === 'Selesai') {
        $picUser = trim((string)($hdr['pic_username'] ?? ''));
        $newStatus = ($picUser !== '') ? 'Sedang Dikerjakan' : 'Belum Dikerjakan';
    } else {
        $newStatus = ($curStatus !== '') ? $curStatus : 'Belum Dikerjakan';
    }

    $curNoPo = trim((string)($hdr['no_po'] ?? ''));
    $curNoPoNorm = ($curNoPo !== '') ? $curNoPo : null;
    $curPoDate = !empty($hdr['po_date'])
        ? (($hdr['po_date'] instanceof DateTime) ? $hdr['po_date']->format('Y-m-d') : substr((string)$hdr['po_date'], 0, 10))
        : null;

    if ($curNoPoNorm === $newNoPo && $curPoDate === $newPoDate && $curStatus === $newStatus) {
        return false;
    }

    $upSql = "UPDATE dbo.pr_online_header
              SET no_po = ?, po_date = ?, status_pengerjaan = ?
              WHERE id = ?";
    $upStmt = sqlsrv_query($conn, $upSql, [$newNoPo, $newPoDate, $newStatus, $headerId]);
    return ($upStmt !== false && sqlsrv_rows_affected($upStmt) > 0);
}

/**
 * Sinkronisasi No PO dari ERP PostgreSQL (prpodt + prpohd) ke SQL Server per item produk (ppdtid).
 *
 * @param resource $conn              Koneksi SQL Server (koneksi.php)
 * @param PDO      $conn3             Koneksi PostgreSQL ERP (koneksi3.php)
 * @param array    $specificHeaderIds Opsional daftar dbo.pr_online_header.id untuk disinkronkan
 * @param bool     $forceAll          True untuk memvalidasi ulang seluruh header tersimpan
 * @return int                        Jumlah header PR Online yang berubah
 */
function syncPoFromErp($conn, $conn3, $specificHeaderIds = [], $forceAll = false) {
    ensurePrOnlinePoSchema($conn);

    $headerIds = array_values(array_unique(array_filter(array_map('intval', $specificHeaderIds))));
    if (empty($headerIds)) {
        if ($forceAll) {
            $sql = "SELECT id FROM dbo.pr_online_header";
        } else {
            // Pilih header yang belum selesai atau masih punya item tanpa no_po (termasuk koreksi data lama)
            $sql = "SELECT h.id
                    FROM dbo.pr_online_header h
                    WHERE ISNULL(h.status_pengerjaan, 'Belum Dikerjakan') != 'Selesai'
                       OR h.no_po IS NULL
                       OR LTRIM(RTRIM(h.no_po)) = ''
                       OR EXISTS (
                           SELECT 1
                           FROM dbo.pr_online_detail d
                           WHERE d.header_id = h.id
                             AND (d.no_po IS NULL OR LTRIM(RTRIM(d.no_po)) = '')
                       )";
        }

        $stmt = sqlsrv_query($conn, $sql);
        if ($stmt !== false) {
            while ($r = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
                $headerIds[] = (int)$r['id'];
            }
        }
    }

    if (empty($headerIds)) {
        return 0;
    }

    // Ambil semua item detail untuk header-header target
    $hdrPlaceholders = implode(',', array_fill(0, count($headerIds), '?'));
    $sqlDetails = "SELECT id, header_id, ppdtid, no_po, po_date
                   FROM dbo.pr_online_detail
                   WHERE header_id IN ($hdrPlaceholders)";
    $stmtDetails = sqlsrv_query($conn, $sqlDetails, $headerIds);

    $detailRows = [];
    $ppdtids    = [];
    if ($stmtDetails !== false) {
        while ($row = sqlsrv_fetch_array($stmtDetails, SQLSRV_FETCH_ASSOC)) {
            $detailRows[] = $row;
            $ppdtid = (int)($row['ppdtid'] ?? 0);
            if ($ppdtid > 0) {
                $ppdtids[$ppdtid] = true;
            }
        }
    }

    // Query ERP PostgreSQL per poppdtid, abaikan PO yang dibatalkan (fgstatus = 'C')
    $poByPpdtid = [];
    $ppdtidList = array_keys($ppdtids);
    if (!empty($ppdtidList)) {
        foreach (array_chunk($ppdtidList, 500) as $chunk) {
            $pgPlaceholders = implode(',', array_fill(0, count($chunk), '?'));
            $sqlPg = "SELECT
                        d.poppdtid,
                        STRING_AGG(DISTINCT TRIM(p.ponmbr), ', ' ORDER BY TRIM(p.ponmbr)) AS ponmbr_list,
                        MAX(p.podate) AS podate
                      FROM prpodt d
                      JOIN prpohd p ON d.pohdid = p.pohdid
                      WHERE d.poppdtid IN ($pgPlaceholders)
                        AND p.ponmbr IS NOT NULL
                        AND TRIM(p.ponmbr) <> ''
                        AND UPPER(COALESCE(TRIM(p.fgstatus), '')) <> 'C'
                        AND UPPER(COALESCE(TRIM(d.fgstatus), '')) <> 'C'
                      GROUP BY d.poppdtid";
            $stmtPg = $conn3->prepare($sqlPg);
            $stmtPg->execute($chunk);
            foreach ($stmtPg->fetchAll(PDO::FETCH_ASSOC) as $po) {
                $dtId = (int)$po['poppdtid'];
                $poByPpdtid[$dtId] = [
                    'no_po'   => trim((string)($po['ponmbr_list'] ?? '')),
                    'po_date' => !empty($po['podate']) ? substr((string)$po['podate'], 0, 10) : null
                ];
            }
        }
    }

    // Update setiap item di dbo.pr_online_detail jika berubah
    foreach ($detailRows as $dt) {
        $detailId = (int)$dt['id'];
        $ppdtid   = (int)$dt['ppdtid'];
        $matched  = $poByPpdtid[$ppdtid] ?? null;

        $targetNoPo   = ($matched && $matched['no_po'] !== '') ? $matched['no_po'] : null;
        $targetPoDate = ($targetNoPo !== null) ? $matched['po_date'] : null;

        $curNoPo = trim((string)($dt['no_po'] ?? ''));
        $curNoPoNorm = ($curNoPo !== '') ? $curNoPo : null;
        $curPoDate = !empty($dt['po_date'])
            ? (($dt['po_date'] instanceof DateTime) ? $dt['po_date']->format('Y-m-d') : substr((string)$dt['po_date'], 0, 10))
            : null;

        if ($curNoPoNorm !== $targetNoPo || $curPoDate !== $targetPoDate) {
            sqlsrv_query(
                $conn,
                "UPDATE dbo.pr_online_detail SET no_po = ?, po_date = ? WHERE id = ?",
                [$targetNoPo, $targetPoDate, $detailId]
            );
        }
    }

    // Hitung ulang ringkasan & status setiap header target
    $updatedHeaders = 0;
    foreach ($headerIds as $hid) {
        if (recalculateHeaderPoStatus($conn, $hid)) {
            $updatedHeaders++;
        }
    }

    return $updatedHeaders;
}
