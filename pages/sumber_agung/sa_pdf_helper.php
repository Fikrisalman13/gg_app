<?php
/**
 * Helper penamaan dan URL dokumen PDF modul Sumber Agung.
 */

if (!function_exists('buildSADocFilename')) {
    /**
     * Membentuk nama file PDF standar berdasarkan No DO (dengan fallback No Bale / No Titipan / ID).
     * Contoh: DOL/2612/0641 -> PL_DOL.2612.0641.pdf / SJ_DOL.2612.0641.pdf
     */
    function buildSADocFilename(string $docType, array $row): string
    {
        $prefix = ($docType === 'packinglist') ? 'PL' : 'SJ';

        $candidates = [
            $row['no_do'] ?? '',
            $row['no_bale'] ?? '',
            $row['no_titipan'] ?? '',
        ];

        $rawRef = '';
        foreach ($candidates as $candidate) {
            $trimmed = trim((string)$candidate);
            if ($trimmed !== '' && $trimmed !== '-') {
                $rawRef = $trimmed;
                break;
            }
        }

        if ($rawRef === '') {
            $rawRef = (string)((int)($row['id'] ?? 0) ?: 'doc');
        }

        $sanitized = preg_replace('/[\/\\\\:*?"<>|\s]+/', '.', $rawRef);
        $sanitized = preg_replace('/\.{2,}/', '.', (string)$sanitized);
        $sanitized = trim((string)$sanitized, '.');

        if ($sanitized === '') {
            $sanitized = (string)((int)($row['id'] ?? 0) ?: 'doc');
        }

        return "{$prefix}_{$sanitized}.pdf";
    }
}

if (!function_exists('isSAExternalDocUrl')) {
    /**
     * Menentukan apakah dokumen tersimpan sebagai URL eksternal.
     */
    function isSAExternalDocUrl(?string $filePath, ?string $fileType): bool
    {
        $path = trim((string)$filePath);
        if ($path === '') {
            return false;
        }
        if (strtolower(trim((string)$fileType)) === 'url') {
            return true;
        }
        return (bool)(preg_match('/^https?:\/\//i', $path) && stripos($path, '/gg_app/') === false);
    }
}

if (!function_exists('buildSADocUrls')) {
    /**
     * Menghasilkan URL preview (inline) dan download (attachment) untuk dokumen PL / SJ.
     */
    function buildSADocUrls(int $id, string $docType, ?string $filePath, ?string $fileType): array
    {
        $path = trim((string)$filePath);
        if ($path === '' || $id <= 0) {
            return [
                'preview_url'  => null,
                'download_url' => null,
            ];
        }

        if (isSAExternalDocUrl($path, $fileType)) {
            return [
                'preview_url'  => $path,
                'download_url' => $path,
            ];
        }

        $baseUrl = "/gg_app/pages/sumber_agung/view_pdf.php?id={$id}&type=" . urlencode($docType);
        return [
            'preview_url'  => $baseUrl,
            'download_url' => $baseUrl . '&mode=download',
        ];
    }
}

if (!function_exists('resolveSALocalDocPath')) {
    /**
     * Memvalidasi dan mengembalikan path absolut file PDF lokal di dalam uploads/sumber_agung/.
     * Mengembalikan null jika path berada di luar direktori yang diizinkan atau file tidak ditemukan.
     */
    function resolveSALocalDocPath(string $rootPath, ?string $storedPath): ?string
    {
        $path = trim((string)$storedPath);
        if ($path === '') {
            return null;
        }

        $relativePath = $path;
        if (stripos($relativePath, '/gg_app/') === 0) {
            $relativePath = substr($relativePath, strlen('/gg_app'));
        }
        $relativePath = ltrim($relativePath, '/\\');
        $candidatePath = $rootPath . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $relativePath);

        $allowedBase = realpath($rootPath . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'sumber_agung');
        $realFile = realpath($candidatePath);

        if ($allowedBase === false || $realFile === false || strpos($realFile, $allowedBase . DIRECTORY_SEPARATOR) !== 0 || !is_file($realFile)) {
            return null;
        }

        return $realFile;
    }
}

if (!function_exists('isSAWebPortalUser')) {
    /**
     * Mengecek apakah user login saat ini termasuk grup Web Portal customer.
     */
    function isSAWebPortalUser($conn): bool
    {
        $userName = trim($_SESSION['UserName'] ?? '');
        $groupName = trim($_SESSION['GroupName'] ?? '');

        if (!empty($conn) && !empty($userName)) {
            $qUser = sqlsrv_query(
                $conn,
                "SELECT g.GroupName
                 FROM dbo.SMUserMs u
                 LEFT JOIN dbo.SMUserGroup g ON u.GroupId = g.GroupId
                 WHERE u.UserName = ?",
                [$userName]
            );
            if ($qUser && ($uRow = sqlsrv_fetch_array($qUser, SQLSRV_FETCH_ASSOC))) {
                if (!empty($uRow['GroupName'])) {
                    $groupName = trim($uRow['GroupName']);
                }
            }
        }

        return ($groupName !== '' && (stripos($groupName, 'portal') !== false || stripos($groupName, 'potal') !== false));
    }
}

if (!function_exists('makeUniqueSAZipEntry')) {
    /**
     * Menghasilkan path entry unik di dalam ZIP per folder jenis dokumen
     * (Packing_List/PL_<NoDO>.pdf atau Surat_Jalan/SJ_<NoDO>.pdf).
     */
    function makeUniqueSAZipEntry(string $docType, array $row, array &$usedEntries): string
    {
        $folder = ($docType === 'packinglist') ? 'Packing_List' : 'Surat_Jalan';
        $baseName = buildSADocFilename($docType, $row);
        $entryPath = "{$folder}/{$baseName}";

        if (!isset($usedEntries[$entryPath])) {
            $usedEntries[$entryPath] = true;
            return $entryPath;
        }

        $stem = pathinfo($baseName, PATHINFO_FILENAME);
        $rowId = (int)($row['id'] ?? 0);
        $candidate = "{$folder}/{$stem}_{$rowId}.pdf";
        $suffix = 2;
        while (isset($usedEntries[$candidate])) {
            $candidate = "{$folder}/{$stem}_{$rowId}_{$suffix}.pdf";
            $suffix++;
        }

        $usedEntries[$candidate] = true;
        return $candidate;
    }
}

if (!function_exists('buildSAZipFilename')) {
    /**
     * Membentuk nama file arsip ZIP berdasarkan rentang tanggal filter aktif.
     */
    function buildSAZipFilename(string $dateFrom = '', string $dateTo = ''): string
    {
        $from = preg_replace('/[^0-9\-]/', '', trim($dateFrom));
        $to   = preg_replace('/[^0-9\-]/', '', trim($dateTo));

        if ($from !== '' && $to !== '') {
            return "Sumber_Agung_Dokumen_{$from}_sd_{$to}.zip";
        }
        if ($from !== '') {
            return "Sumber_Agung_Dokumen_dari_{$from}.zip";
        }
        if ($to !== '') {
            return "Sumber_Agung_Dokumen_sampai_{$to}.zip";
        }
        return 'Sumber_Agung_Dokumen_' . date('Ymd_His') . '.zip';
    }
}
