<?php
require_once(CORE_PATH . 'error_handling.php');


function donno_backup_normalize_paths(string $root, array $paths): array
{
    $out = [];
    foreach ($paths as $p) {
        if (!is_string($p)) continue;
        $p = trim($p);
        if ($p === '') continue;
        $p = str_replace('\\', '/', $p);
        $p = ltrim($p, '/');
        if ($p === '' || strpos($p, '..') !== false) continue;
        if (!file_exists($root . '/' . $p)) continue;
        $out[$p] = true;
    }
    return array_keys($out);
}

function donno_backup_merge_tree(string $src, string $dst): void
{
    if (!is_dir($src)) {
        if (is_file($src)) @copy($src, $dst);
        return;
    }
    if (!is_dir($dst)) @mkdir($dst, 0775, true);
    foreach (scandir($src) as $f) {
        if ($f === '.' || $f === '..') continue;
        donno_backup_merge_tree($src . '/' . $f, $dst . '/' . $f);
    }
}

function donno_backup_rrmdir(string $dir): void
{
    if (!is_dir($dir)) return;
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($it as $f) {
        $f->isDir() ? @rmdir($f->getRealPath()) : @unlink($f->getRealPath());
    }
    @rmdir($dir);
}

function createBackup(PDO $pdo): void
{
    if (!hasRole('backup_restore')) {
        die('Access Denied.');
    }

    $projectRoot = dirname(PRIVATE_PATH);

    $modulePaths = [];
    if (class_exists('AppServices') && ($hooks = AppServices::get('hooks'))) {
        $ctx = $hooks->dispatch_gather('BACKUP_INCLUDE_PATHS', ['paths' => []]);
        $modulePaths = is_array($ctx['paths'] ?? null) ? donno_backup_normalize_paths($projectRoot, $ctx['paths']) : [];
    }

    $tempDir = sys_get_temp_dir();
    $tempDbPath = tempnam($tempDir, 'donno_db_');
    if ($tempDbPath === false) {
        logError($pdo, 'Backup Creation Error: Could not create temporary database file in ' . $tempDir);
        die("An error occurred: Could not create a temporary file on the server.");
    }

    $streamPath = null;
    $tempGzPath = null;
    $tempZipPath = null;

    try {
        $sourceFile = DB_FILE;
        if (!file_exists($sourceFile) || !is_readable($sourceFile)) {
            throw new Exception("Source database file does not exist or is not readable.");
        }

        if (!copy($sourceFile, $tempDbPath)) {
            throw new Exception("Could not create a temporary copy of the database.");
        }

        if (empty($modulePaths)) {
            $tempGzPath = $tempDbPath . '.gz';
            $backupFilename = 'kwelie_backup_' . date('Y-m-d_H-i-s') . '.sqlite.gz';
            $gz = gzopen($tempGzPath, 'wb9');
            if ($gz === false) {
                throw new Exception("Could not open temporary file for Gzip compression.");
            }
            $in = fopen($tempDbPath, 'rb');
            if ($in === false) {
                gzclose($gz);
                throw new Exception("Could not open temporary database file for reading.");
            }
            while (!feof($in)) {
                gzwrite($gz, fread($in, 8192));
            }
            fclose($in);
            gzclose($gz);
            $streamPath = $tempGzPath;
            $contentType = 'application/gzip';
        } else {
            if (!file_exists(LIB_PATH . 'pclzip/pclzip.lib.php')) {
                throw new Exception("PclZip library not found; cannot create a module backup.");
            }
            require_once(LIB_PATH . 'pclzip/pclzip.lib.php');

            $tempZipPath = $tempDbPath . '.zip';
            $zip = new PclZip($tempZipPath);

            $r = $zip->add([[PCLZIP_ATT_FILE_NAME => $tempDbPath, PCLZIP_ATT_FILE_NEW_FULL_NAME => 'accounting_system.sqlite']]);
            if ($r == 0) {
                throw new Exception("PclZip (database): " . $zip->errorInfo(true));
            }
            $cwd = getcwd();
            @chdir($projectRoot);
            foreach ($modulePaths as $rel) {
                $r = $zip->add($rel, PCLZIP_OPT_ADD_PATH, 'files');
                if ($r == 0) {
                    @chdir($cwd);
                    throw new Exception("PclZip (files/$rel): " . $zip->errorInfo(true));
                }
            }
            @chdir($cwd);

            $streamPath = $tempZipPath;
            $contentType = 'application/zip';
            $backupFilename = 'kwelie_backup_' . date('Y-m-d_H-i-s') . '.zip';
        }

        header('Content-Type: ' . $contentType);
        header('Content-Disposition: attachment; filename="' . $backupFilename . '"');
        header('Content-Transfer-Encoding: binary');
        header('Content-Length: ' . filesize($streamPath));
        header('Expires: 0');
        header('Cache-Control: must-revalidate');
        header('Pragma: public');

        if (ob_get_level()) {
            ob_end_clean();
        }

        readfile($streamPath);

    } catch (Exception $e) {
        logError($pdo, 'Backup Creation Error: ' . $e->getMessage());
        if (!headers_sent()) {
            header("HTTP/1.1 500 Internal Server Error");
        }
        die("An error occurred during backup creation: " . htmlspecialchars($e->getMessage()));
    } finally {
        if (file_exists($tempDbPath)) {
            unlink($tempDbPath);
        }
        if ($tempGzPath !== null && file_exists($tempGzPath)) {
            unlink($tempGzPath);
        }
        if ($tempZipPath !== null && file_exists($tempZipPath)) {
            unlink($tempZipPath);
        }
        exit;
    }
}

function handleRestore(PDO $pdo, string $uploadedFilePath): array
{
    if (!hasRole('backup_restore')) {
        return ['success' => false, 'message' => 'Access Denied.'];
    }
    $dbFile = DB_FILE;
    $dbDir = dirname($dbFile);
    $projectRoot = dirname(PRIVATE_PATH);
    $preRestoreBackupFile = $dbDir . '/accounting_system.sqlite.before-restore-' . date('Y-m-d-His');
    if (!file_exists($uploadedFilePath) || filesize($uploadedFilePath) === 0) {
        return ['success' => false, 'message' => 'Restore failed: Uploaded file is empty or does not exist.'];
    }

    $sig = @file_get_contents($uploadedFilePath, false, null, 0, 4);
    $isZip = ($sig !== false && substr($sig, 0, 4) === "PK\x03\x04");
    $isGz  = ($sig !== false && substr($sig, 0, 2) === "\x1f\x8b");
    if (!$isZip && !$isGz) {
        return ['success' => false, 'message' => 'Restore failed: The uploaded file is not a valid .gz or .zip archive.'];
    }

    if ($isGz) {
        $gz = @gzopen($uploadedFilePath, 'rb');
        if ($gz === false) {
            return ['success' => false, 'message' => 'Restore failed: The uploaded file is not a valid Gzip archive.'];
        }
        gzclose($gz);
    }

    if (file_exists($dbFile)) {
        if (!copy($dbFile, $preRestoreBackupFile)) {
            return ['success' => false, 'message' => 'CRITICAL: Could not create a pre-restore backup of the current database. Restore aborted for safety.'];
        }
    }

    if ($isGz) {
        try {
            $source = gzopen($uploadedFilePath, 'rb');
            $destination = fopen($dbFile, 'wb');
            while (!gzeof($source)) {
                fwrite($destination, gzread($source, 8192));
            }
            fclose($destination);
            gzclose($source);
            try {
                $testPdo = new PDO('sqlite:' . $dbFile);
                $testPdo->query("SELECT name FROM sqlite_master WHERE type='table'");
                $testPdo = null;
            } catch (PDOException $e) {
                copy($preRestoreBackupFile, $dbFile);
                throw new Exception("The restored database appears to be corrupted. The original database has been restored. Error: " . $e->getMessage());
            }
            return ['success' => true, 'message' => 'Database successfully restored. It is recommended to log out and log back in.'];
        } catch (Exception $e) {
            logError($pdo, 'Restore Handling Error: ' . $e->getMessage());
            if (file_exists($preRestoreBackupFile)) {
                copy($preRestoreBackupFile, $dbFile);
            }
            return ['success' => false, 'message' => 'An error occurred during the restore process: ' . $e->getMessage()];
        }
    }

    if (!file_exists(LIB_PATH . 'pclzip/pclzip.lib.php')) {
        if (file_exists($preRestoreBackupFile)) copy($preRestoreBackupFile, $dbFile);
        return ['success' => false, 'message' => 'Restore failed: PclZip library not found.'];
    }
    require_once(LIB_PATH . 'pclzip/pclzip.lib.php');

    $tempExtract = tempnam(sys_get_temp_dir(), 'donno_rest_');
    @unlink($tempExtract);
    if (!@mkdir($tempExtract, 0775, true)) {
        if (file_exists($preRestoreBackupFile)) copy($preRestoreBackupFile, $dbFile);
        return ['success' => false, 'message' => 'Restore failed: Could not create a temporary extraction directory.'];
    }

    try {
        $zip = new PclZip($uploadedFilePath);
        if ($zip->extract(PCLZIP_OPT_PATH, $tempExtract, PCLZIP_OPT_EXTRACT_DIR_RESTRICTION, $tempExtract) == 0) {
            throw new Exception($zip->errorInfo(true));
        }

        $restoredDb = $tempExtract . '/accounting_system.sqlite';
        if (!file_exists($restoredDb)) {
            throw new Exception('The archive did not contain a database (accounting_system.sqlite).');
        }
        if (!copy($restoredDb, $dbFile)) {
            throw new Exception('Could not write the restored database to its target location.');
        }
        try {
            $testPdo = new PDO('sqlite:' . $dbFile);
            $testPdo->query("SELECT name FROM sqlite_master WHERE type='table'");
            $testPdo = null;
        } catch (PDOException $e) {
            copy($preRestoreBackupFile, $dbFile);
            throw new Exception("The restored database appears corrupted. The original database has been restored. Error: " . $e->getMessage());
        }

        $filesSrc = $tempExtract . '/files';
        if (is_dir($filesSrc)) {
            donno_backup_merge_tree($filesSrc, $projectRoot);
        }

        return ['success' => true, 'message' => 'Database and module files successfully restored. It is recommended to log out and log back in.'];
    } catch (Exception $e) {
        logError($pdo, 'Restore Handling Error (zip): ' . $e->getMessage());
        if (file_exists($preRestoreBackupFile)) {
            copy($preRestoreBackupFile, $dbFile);
        }
        return ['success' => false, 'message' => 'An error occurred during the restore process: ' . $e->getMessage()];
    } finally {
        donno_backup_rrmdir($tempExtract);
    }
}