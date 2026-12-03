<?php
/**
 * Background script: dumps the database to backups/db/*.sql (mysqldump when the server has it, else
 * in PHP), keeps the newest ones, and sends a copy offsite when that's set up.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../config.php';
require __DIR__ . '/../database.php';
require __DIR__ . '/../helpers.php';
require __DIR__ . '/../services/Webhooks.php';
require __DIR__ . '/../services/Backups.php';
require __DIR__ . '/../services/Offsite.php';

$backupDir = Backups::dir('db');
if (!is_dir($backupDir)) {
    mkdir($backupDir, 0755, true);
}
$filename = $backupDir . '/' . Backups::appSlug() . '_' . date('Y-m-d_H-i-s') . '.sql';

try {
    Backups::dumpDatabase($filename);
} catch (Throwable $e) {
    Backups::failed('db', 'Backup', $e->getMessage());
    echo $e->getMessage(), "\n";
    exit(1);
}

// Never record success for an empty or broken dump
if (!is_file($filename) || filesize($filename) < 32) {
    @unlink($filename);
    Backups::failed('db', 'Backup', 'the dump came out empty');
    echo "The dump came out empty.\n";
    exit(1);
}

file_put_contents(ROOT_PATH . '/backups/.last_db_backup', time());

// Keep the newest ones
$keep = (int) setting('backup_db_keep', 48);
$files = glob($backupDir . '/*.sql') ?: [];
usort($files, fn($a, $b) => filemtime($b) - filemtime($a));
foreach (array_slice($files, max(1, $keep)) as $old) {
    unlink($old);
}

// A copy somewhere else
if (Offsite::kind() !== '') {
    $started = microtime(true);
    try {
        $sent = Offsite::send($filename, 'db');
        Backups::setOffsiteStatus('db', ['ok' => true, 'file' => $sent, 'where' => Offsite::where(), 'error' => null]);
        logCronActivity('success', 'Database backup copied to ' . Offsite::where() . ' as ' . $sent . '.', round(microtime(true) - $started, 2), 'Offsite', 'Database Backup');
    } catch (Throwable $e) {
        Backups::setOffsiteStatus('db', ['ok' => false, 'file' => basename($filename), 'where' => Offsite::where(), 'error' => $e->getMessage()]);
        Backups::failed('db', 'Offsite copy', $e->getMessage(), basename($filename));
        logCronActivity('failed', 'Database backup copy to ' . Offsite::where() . ' failed: ' . $e->getMessage(), round(microtime(true) - $started, 2), 'Offsite', 'Database Backup');
    }
}

exit(0);
