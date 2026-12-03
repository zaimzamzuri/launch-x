<?php
/**
 * Background script: zips the project folder to backups/files/*.zip, keeps the newest ones, and
 * sends a copy offsite when that's set up.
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

$backupDir = Backups::dir('files');
if (!is_dir($backupDir)) {
    mkdir($backupDir, 0755, true);
}
$filename = $backupDir . '/' . Backups::appSlug() . '_' . date('Y-m-d_H-i-s') . '.zip';

// Directories/files to exclude from zip
$excludeSettings = setting('backup_files_exclude', 'backups,tmp,node_modules,vendor,.git');
$excludeDirs = array_filter(array_map('trim', explode(',', $excludeSettings)));
if (!in_array('backups', $excludeDirs, true)) {
    $excludeDirs[] = 'backups'; // never the backups themselves
}

if (!class_exists('ZipArchive')) {
    Backups::failed('files', 'Backup', "PHP's zip extension isn't installed");
    echo "PHP's zip extension isn't installed.\n";
    exit(1);
}
$zip = new ZipArchive();
if ($zip->open($filename, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
    Backups::failed('files', 'Backup', "couldn't create $filename");
    echo "Couldn't create the zip file.\n";
    exit(1);
}

$rootPath = realpath(ROOT_PATH);
$iterator = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($rootPath, RecursiveDirectoryIterator::SKIP_DOTS),
    RecursiveIteratorIterator::SELF_FIRST
);

foreach ($iterator as $file) {
    $filePath = $file->getRealPath();
    if ($filePath === false || !str_starts_with($filePath, $rootPath . DIRECTORY_SEPARATOR)) {
        continue; // a link that leads out of the project
    }
    $relativePath = substr($filePath, strlen($rootPath) + 1);

    // Normalize path separators to forward slashes for ZIP compatibility
    $normalizedRelativePath = str_replace(DIRECTORY_SEPARATOR, '/', $relativePath);

    $skipFile = false;
    foreach ($excludeDirs as $excludeDir) {
        $excludeDir = str_replace(DIRECTORY_SEPARATOR, '/', $excludeDir);
        if (str_starts_with($normalizedRelativePath, $excludeDir . '/') || $normalizedRelativePath === $excludeDir) {
            $skipFile = true;
            break;
        }
    }
    if ($skipFile) {
        continue;
    }

    if ($file->isDir()) {
        $zip->addEmptyDir($normalizedRelativePath);
        // Directories as 0755 (addEmptyDir adds the trailing slash to the entry name)
        $zip->setExternalAttributesName($normalizedRelativePath . '/', ZipArchive::OPSYS_UNIX, (040755 << 16) | 0x10);
    } else {
        $zip->addFile($filePath, $normalizedRelativePath);
        // Files as 0644
        $zip->setExternalAttributesName($normalizedRelativePath, ZipArchive::OPSYS_UNIX, (0100644 << 16));
    }
}

if (!$zip->close() || !is_file($filename)) {
    @unlink($filename);
    Backups::failed('files', 'Backup', "the zip file couldn't be written");
    echo "The zip file couldn't be written.\n";
    exit(1);
}

file_put_contents(ROOT_PATH . '/backups/.last_files_backup', time());

// Keep the newest ones
$keep = (int) setting('backup_files_keep', 4);
$files = glob($backupDir . '/*.zip') ?: [];
usort($files, fn($a, $b) => filemtime($b) - filemtime($a));
foreach (array_slice($files, max(1, $keep)) as $old) {
    unlink($old);
}

// A copy somewhere else
if (Offsite::kind() !== '') {
    $started = microtime(true);
    try {
        $sent = Offsite::send($filename, 'files');
        Backups::setOffsiteStatus('files', ['ok' => true, 'file' => $sent, 'where' => Offsite::where(), 'error' => null]);
        logCronActivity('success', 'Files backup copied to ' . Offsite::where() . ' as ' . $sent . '.', round(microtime(true) - $started, 2), 'Offsite', 'Files Backup');
    } catch (Throwable $e) {
        Backups::setOffsiteStatus('files', ['ok' => false, 'file' => basename($filename), 'where' => Offsite::where(), 'error' => $e->getMessage()]);
        Backups::failed('files', 'Offsite copy', $e->getMessage(), basename($filename));
        logCronActivity('failed', 'Files backup copy to ' . Offsite::where() . ' failed: ' . $e->getMessage(), round(microtime(true) - $started, 2), 'Offsite', 'Files Backup');
    }
}

exit(0);
