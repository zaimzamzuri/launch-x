<?php
/**
 * Background script: zips the project folder and saves .zip backup
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../config.php';
require __DIR__ . '/../database.php';
require __DIR__ . '/../helpers.php';

$backupDir = ROOT_PATH . '/backups/files';
if (!is_dir($backupDir)) {
    mkdir($backupDir, 0755, true);
}

// Use app name as prefix (sanitize for filesystem)
$appName = preg_replace('/[^a-zA-Z0-9_-]/', '_', setting('app_name', 'app'));
$filename = $backupDir . '/' . $appName . '_' . date('Y-m-d_H-i-s') . '.zip';

// Directories/files to exclude from zip
$excludeSettings = setting('backup_files_exclude', 'backups,tmp,node_modules,vendor,.git');
$excludeDirs = array_filter(array_map('trim', explode(',', $excludeSettings)));

$zip = new ZipArchive();
if ($zip->open($filename, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
    file_put_contents($backupDir . '/error.log', date('Y-m-d H:i:s') . " ZipArchive failed to open: $filename\n", FILE_APPEND);
    exit(1);
}

$rootPath = realpath(ROOT_PATH);
$iterator = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($rootPath, RecursiveDirectoryIterator::SKIP_DOTS),
    RecursiveIteratorIterator::SELF_FIRST
);

foreach ($iterator as $file) {
    $filePath = $file->getRealPath();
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
    if ($skipFile)
        continue;

    if ($file->isDir()) {
        $zip->addEmptyDir($normalizedRelativePath);
        // Set directory permissions to 0755
        // We append a trailing slash because addEmptyDir adds one to the entry name
        $zip->setExternalAttributesName($normalizedRelativePath . '/', ZipArchive::OPSYS_UNIX, (040755 << 16) | 0x10);
    } else {
        $zip->addFile($filePath, $normalizedRelativePath);
        // Set file permissions to 0644
        $zip->setExternalAttributesName($normalizedRelativePath, ZipArchive::OPSYS_UNIX, (0100644 << 16));
    }
}

$zip->close();

// Record timestamp
file_put_contents(ROOT_PATH . '/backups/.last_files_backup', time());

// Cleanup: apply retention policy
$keep = (int) setting('backup_files_keep', 4);
$files = glob($backupDir . '/*.zip') ?: [];
usort($files, fn($a, $b) => filemtime($b) - filemtime($a));
foreach (array_slice($files, max(1, $keep)) as $old) {
    unlink($old);
}

exit(0);
