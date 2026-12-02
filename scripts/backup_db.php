<?php
/**
 * Background script: runs mysqldump and saves .sql backup
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../config.php';
require __DIR__ . '/../database.php';
require __DIR__ . '/../helpers.php';

$backupDir = ROOT_PATH . '/backups/db';
if (!is_dir($backupDir)) {
    mkdir($backupDir, 0755, true);
}

// Use app name as prefix (sanitize for filesystem)
$appName = preg_replace('/[^a-zA-Z0-9_-]/', '_', setting('app_name', 'app'));
$filename = $backupDir . '/' . $appName . '_' . date('Y-m-d_H-i-s') . '.sql';

$host = DB_HOST;
$user = DB_USER;
$pass = DB_PASS;
$dbname = DB_NAME;

// Ensure mysqldump is findable even if web server doesn't inherit full system PATH
$mysqlPaths = [
    'C:\\Program Files\\MySQL\\MySQL Server 8.4\\bin',
    'C:\\Program Files\\MySQL\\MySQL Server 8.0\\bin',
    'C:\\laragon\\bin\\mysql\\mysql-8.0-winx64\\bin',
    'C:\\xampp\\mysql\\bin',
    '/usr/bin',
    '/usr/local/bin',
];
$sep = PHP_OS_FAMILY === 'Windows' ? ';' : ':';
putenv('PATH=' . getenv('PATH') . $sep . implode($sep, $mysqlPaths));

// The connection details go in a private options file, not on the command line: there a password
// with a space or a symbol would break the command, and other users could read it in the process
// list. The dump goes to a file of its own, so no warning can end up inside it.
$opt = function ($v) {
    return '"' . addcslashes((string) $v, "\\\"") . '"';
};
$optionsFile = tempnam(sys_get_temp_dir(), 'lxdb');
@chmod($optionsFile, 0600);
file_put_contents($optionsFile, "[client]\nhost=" . $opt($host) . "\nuser=" . $opt($user) . "\npassword=" . $opt($pass) . "\n"
    . (defined('DB_PORT') && DB_PORT ? 'port=' . (int) DB_PORT . "\n" : ''));
$rawDump = $filename . '.part';
$errFile = $optionsFile . '.err';
$cmd = 'mysqldump --defaults-extra-file=' . escapeshellarg($optionsFile)
    . ' --single-transaction --routines --no-tablespaces --default-character-set=utf8mb4'
    . ' --result-file=' . escapeshellarg($rawDump) . ' ' . escapeshellarg($dbname) . ' 2>' . escapeshellarg($errFile);
exec($cmd, $output, $exitCode);
@unlink($optionsFile);
$filteredOutput = array_filter(array_map('trim', explode("\n", (string) @file_get_contents($errFile))));
@unlink($errFile);

if ($exitCode === 0 && is_file($rawDump) && filesize($rawDump) > 0) {
    // mysqldump is available and succeeded.
    file_put_contents($filename, portable_sql((string) file_get_contents($rawDump)));
    @unlink($rawDump);
} else {
    @unlink($rawDump);
    // mysqldump is missing (e.g. Laravel Herd ships no MySQL client tools) or failed —
    // fall back to a pure-PHP dump over the existing PDO connection. No binary required.
    try {
        php_pdo_dump($filename);
    } catch (Throwable $e) {
        $mysqldumpDetail = trim(implode("\n", $filteredOutput));
        file_put_contents(
            $backupDir . '/error.log',
            date('Y-m-d H:i:s') . " DB backup failed (mysqldump and PHP fallback).\n"
            . "  mysqldump: " . ($mysqldumpDetail !== '' ? $mysqldumpDetail : 'binary not found') . "\n"
            . "  PHP dump: " . $e->getMessage() . "\n",
            FILE_APPEND
        );
        @unlink($filename);
        exit(1);
    }
}

// Sanity guard: never record success for an empty/garbage dump.
if (!file_exists($filename) || filesize($filename) < 32) {
    @unlink($filename);
    file_put_contents($backupDir . '/error.log', date('Y-m-d H:i:s') . " DB backup produced an empty file.\n", FILE_APPEND);
    exit(1);
}

// Record timestamp
file_put_contents(ROOT_PATH . '/backups/.last_db_backup', time());

// Cleanup: apply retention policy
$keep = (int) setting('backup_db_keep', 48);
$files = glob($backupDir . '/*.sql') ?: [];
usort($files, fn($a, $b) => filemtime($b) - filemtime($a));
foreach (array_slice($files, max(1, $keep)) as $old) {
    unlink($old);
}

exit(0);

/**
 * Pure-PHP database dump over the app's PDO connection — no external mysqldump binary.
 * Writes a restorable .sql (structure + data) for every base table. Streamed to disk so it
 * stays light on memory. (Stored routines/triggers are not included; mysqldump handles those
 * when available.)
 */
function php_pdo_dump(string $filename): void
{
    $pdo = db();
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    $fh = fopen($filename, 'w');
    if (!$fh) {
        throw new RuntimeException('Cannot open backup file for writing: ' . $filename);
    }

    fwrite($fh, "-- " . setting('app_name', 'app') . " database backup (PHP dump)\n");
    fwrite($fh, "-- Generated: " . date('Y-m-d H:i:s') . "\n");
    fwrite($fh, "SET NAMES utf8mb4;\n");
    fwrite($fh, "SET FOREIGN_KEY_CHECKS=0;\n\n");

    $tables = array_map(
        fn($r) => $r[0],
        $pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_NUM)
    );

    foreach ($tables as $table) {
        $create = $pdo->query("SHOW CREATE TABLE `$table`")->fetch(PDO::FETCH_ASSOC);
        $createSql = $create['Create Table'] ?? null;
        if (!$createSql) {
            continue;
        }

        fwrite($fh, "DROP TABLE IF EXISTS `$table`;\n");
        fwrite($fh, portable_sql($createSql) . ";\n\n");

        $columns = $pdo->query("SHOW COLUMNS FROM `$table`")->fetchAll(PDO::FETCH_COLUMN);
        $colList = '`' . implode('`, `', $columns) . '`';

        $rows = $pdo->query("SELECT * FROM `$table`", PDO::FETCH_NUM);
        foreach ($rows as $row) {
            $vals = [];
            foreach ($row as $v) {
                $vals[] = ($v === null) ? 'NULL' : $pdo->quote((string) $v);
            }
            fwrite($fh, "INSERT INTO `$table` ($colList) VALUES (" . implode(', ', $vals) . ");\n");
        }
        fwrite($fh, "\n");
    }

    fwrite($fh, "SET FOREIGN_KEY_CHECKS=1;\n");
    fclose($fh);
}

/**
 * Rewrite MySQL-8-only collation tokens to portable equivalents so the dump
 * imports on MySQL 5.6/5.7 and all MariaDB (which reject utf8mb4_0900_*).
 * utf8mb4_unicode_ci is supported everywhere from MySQL 5.6 up.
 */
function portable_sql(string $sql): string
{
    $map = [
        'utf8mb4_0900_ai_ci' => 'utf8mb4_unicode_ci',
        'utf8mb4_0900_as_ci' => 'utf8mb4_unicode_ci',
        'utf8mb4_0900_as_cs' => 'utf8mb4_bin',
        'utf8mb4_0900_bin'   => 'utf8mb4_bin',
    ];
    $sql = strtr($sql, $map);
    // Safety net for any other 0900_* variant not listed above.
    return preg_replace('/utf8mb4_0900_\w+/', 'utf8mb4_unicode_ci', $sql);
}
