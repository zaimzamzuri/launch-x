<?php

class FileManagerController
{
    // Whether a real path is this app's folder or inside it (not a sibling folder whose name starts
    // the same, like /srv/app-old next to /srv/app).
    private static function inside($full): bool
    {
        $root = realpath(ROOT_PATH);
        return is_string($full) && $root !== false && ($full === $root || str_starts_with($full, rtrim($root, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR));
    }

    public function index()
    {
        roleMiddleware('Admin');
        
        $path = $_GET['path'] ?? '';
        $fullPath = realpath(ROOT_PATH . '/' . $path);
        
        // Security check & normalization
        // If realpath fails or goes outside ROOT_PATH, reset to root
        if (!$fullPath || !self::inside($fullPath)) {
            $path = '';
            $fullPath = realpath(ROOT_PATH);
        } else {
            // Re-calculate the clean relative path from the normalized fullPath
            $path = trim(substr($fullPath, strlen(realpath(ROOT_PATH))), DIRECTORY_SEPARATOR);
            $path = str_replace(DIRECTORY_SEPARATOR, '/', $path);
        }
        
        // Load trash manifest if in trash
        $trashManifest = [];
        $manifestPath = ROOT_PATH . '/.trash/.trash_manifest.json';
        if (file_exists($manifestPath)) {
            $trashManifest = json_decode(file_get_contents($manifestPath), true) ?: [];
        }

        $items = [];
        if (is_dir($fullPath)) {
            $files = scandir($fullPath);
            foreach ($files as $file) {
                // Skip . and .. (we handle parent navigation via $parentPath)
                if ($file === '.' || $file === '..') continue;
                if ($file === '.trash_manifest.json') continue; // Hide manifest
                
                $itemPath = $fullPath . DIRECTORY_SEPARATOR . $file;
                $items[] = [
                    'name' => $file,
                    'is_dir' => is_dir($itemPath),
                    'size' => is_file($itemPath) ? filesize($itemPath) : 0,
                    'modified' => filemtime($itemPath),
                    'relative_path' => trim($path . '/' . $file, '/'),
                    'origin' => $trashManifest[$file]['original_path'] ?? null,
                    'deleted_at' => $trashManifest[$file]['deleted_at'] ?? null,
                ];
            }
        }
        
        usort($items, function($a, $b) {
            if ($a['is_dir'] && !$b['is_dir']) return -1;
            if (!$a['is_dir'] && $b['is_dir']) return 1;
            return strnatcasecmp($a['name'], $b['name']);
        });
        
        // Calculate parent path cleanly
        $parentPath = $path ? dirname($path) : '';
        if ($parentPath === '.' || $parentPath === '\\' || $parentPath === '/') $parentPath = '';

        view('admin/file-manager', compact('items', 'path', 'parentPath'));
    }

    public function create()
    {
        roleMiddleware('Admin');
        $currentPath = $_POST['current_path'] ?? '';
        $type = ($_POST['type'] ?? 'file') === 'folder' ? 'folder' : 'file';
        $rawName = $_POST['name'] ?? '';
        $name = basename(trim($rawName));

        $fullDir = realpath(ROOT_PATH . '/' . $currentPath);
        if (!$fullDir || !is_dir($fullDir) || !self::inside($fullDir)) {
            $_SESSION['flash_error'] = "Invalid directory.";
            redirect(url('admin/file-manager?path=' . urlencode($currentPath)));
        }

        // Reject empty/traversal names or anything containing a path separator.
        if ($name === '' || $name === '.' || $name === '..' || preg_match('#[\\\\/]#', $rawName)) {
            $_SESSION['flash_error'] = "Invalid name.";
            redirect(url('admin/file-manager?path=' . urlencode($currentPath)));
        }

        $target = $fullDir . DIRECTORY_SEPARATOR . $name;
        if (file_exists($target)) {
            $_SESSION['flash_error'] = "An item named \"$name\" already exists.";
            redirect(url('admin/file-manager?path=' . urlencode($currentPath)));
        }

        admin_log($type === 'folder' ? 'folder.created' : 'file.created', ['file', trim($currentPath . '/' . $name, '/'), trim($currentPath . '/' . $name, '/')]);
        if ($type === 'folder') {
            $ok = @mkdir($target, 0755);
            $_SESSION[$ok ? 'flash_success' : 'flash_error'] = $ok ? "Folder created: $name" : "Failed to create folder.";
        } else {
            $ok = @file_put_contents($target, '') !== false;
            $_SESSION[$ok ? 'flash_success' : 'flash_error'] = $ok ? "File created: $name" : "Failed to create file.";
        }

        redirect(url('admin/file-manager?path=' . urlencode($currentPath)));
    }

    public function folderSize()
    {
        roleMiddleware('Admin');
        header('Content-Type: application/json');

        $path = $_GET['path'] ?? '';
        $fullPath = realpath(ROOT_PATH . '/' . $path);

        if (!$fullPath || !is_dir($fullPath) || !self::inside($fullPath)) {
            echo json_encode(['error' => 'Invalid folder.']);
            exit;
        }

        $bytes = 0;
        try {
            $it = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($fullPath, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::LEAVES_ONLY,
                RecursiveIteratorIterator::CATCH_GET_CHILD // skip unreadable subdirs instead of throwing
            );
            foreach ($it as $file) {
                if ($file->isFile()) {
                    $bytes += $file->getSize();
                }
            }
        } catch (Throwable $e) {
            echo json_encode(['error' => 'Could not read folder.']);
            exit;
        }

        echo json_encode(['bytes' => $bytes, 'human' => $this->humanSize($bytes)]);
        exit;
    }

    public function view()
    {
        roleMiddleware('Admin');
        $path = $_GET['path'] ?? '';
        $fullPath = realpath(ROOT_PATH . '/' . $path);

        if (!$fullPath || !is_file($fullPath) || !self::inside($fullPath)) {
            redirect(url('admin/file-manager'));
        }

        if ($why = self::notEditable($fullPath)) {
            $_SESSION['flash_error'] = $why;
            redirect(url('admin/file-manager?path=' . urlencode(dirname($path) === '.' ? '' : dirname($path))));
        }
        $content = file_get_contents($fullPath);
        $ext = pathinfo($fullPath, PATHINFO_EXTENSION);

        view('admin/file-editor', compact('content', 'path', 'ext'));
    }

    private const EDIT_MAX_BYTES = 2097152; // 2 MB: bigger files are downloaded, not edited in the page

    // Why a file can't be opened in the editor (it isn't text, or it's too big), or null when it can.
    // Saving a picture or a zip through a text box would break it.
    private static function notEditable(string $fullPath): ?string
    {
        $size = (int) @filesize($fullPath);
        if ($size > self::EDIT_MAX_BYTES) {
            return basename($fullPath) . ' is too big to edit here (over 2 MB). Download it instead.';
        }
        $head = (string) @file_get_contents($fullPath, false, null, 0, 8192);
        if (str_contains($head, "\0") || ($head !== '' && !mb_check_encoding(self::trimPartialUtf8($head), 'UTF-8'))) {
            return basename($fullPath) . " isn't a text file, so it can't be edited here. Download it instead.";
        }
        return null;
    }

    // The first 8 KB can end in the middle of a character: drop those last bytes before checking
    private static function trimPartialUtf8(string $s): string
    {
        for ($i = 1; $i <= 3 && $i <= strlen($s); $i++) {
            $b = ord($s[strlen($s) - $i]);
            if (($b & 0xC0) === 0xC0) { // the start of a character that may be cut short
                return substr($s, 0, strlen($s) - $i);
            }
            if (($b & 0x80) === 0) {
                break;
            }
        }
        return $s;
    }

    public function save()
    {
        roleMiddleware('Admin');
        $path = $_POST['path'] ?? '';
        $content = $_POST['content'] ?? '';
        $fullPath = realpath(ROOT_PATH . '/' . $path);

        if (!$fullPath || !is_file($fullPath) || !self::inside($fullPath)) {
            $_SESSION['flash_error'] = "Invalid file path.";
            redirect(url('admin/file-manager'));
        }
        if ($why = self::notEditable($fullPath)) {
            $_SESSION['flash_error'] = $why;
            redirect(url('admin/file-manager'));
        }

        if (file_put_contents($fullPath, $content) !== false) {
            admin_log('file.saved', ['file', $path, $path], ['bytes' => strlen($content)]);
            $_SESSION['flash_success'] = "File saved successfully.";
        } else {
            $_SESSION['flash_error'] = "Failed to save file.";
        }

        redirect(url('admin/file-manager/edit?path=' . urlencode($path)));
    }

    public function delete()
    {
        roleMiddleware('Admin');
        $path = $_POST['path'] ?? $_GET['path'] ?? '';
        $permanent = isset($_POST['permanent']) && $_POST['permanent'] == '1';
        $fullPath = realpath(ROOT_PATH . '/' . $path);

        // Security check
        if (!$fullPath || !self::inside($fullPath) || $fullPath === realpath(ROOT_PATH)) {
            $_SESSION['flash_error'] = "Invalid path.";
            redirect(url('admin/file-manager'));
        }

        // If permanent or already in trash, perform permanent deletion
        if ($permanent || str_starts_with($path, '.trash')) {
            if (is_dir($fullPath)) {
                $this->recursiveDelete($fullPath);
            } else {
                unlink($fullPath);
            }

            // Cleanup manifest entry
            $filename = basename($fullPath);
            $manifestPath = ROOT_PATH . '/.trash/.trash_manifest.json';
            if (file_exists($manifestPath)) {
                $manifest = json_decode(file_get_contents($manifestPath), true) ?: [];
                if (isset($manifest[$filename])) {
                    unset($manifest[$filename]);
                    file_put_contents($manifestPath, json_encode($manifest, JSON_PRETTY_PRINT));
                }
            }

            admin_log('file.deleted', ['file', $path, $path], ['permanent' => true]);
            $_SESSION['flash_success'] = "Item permanently deleted.";
            redirect(url('admin/file-manager?path=' . urlencode(dirname($path) === '.' ? '' : dirname($path))));
        }

        $trashDir = ROOT_PATH . '/.trash';
        if (!is_dir($trashDir)) {
            mkdir($trashDir, 0755, true);
        }

        $filename = basename($fullPath);
        $targetPath = $trashDir . '/' . $filename;

        // Versioning logic for collisions
        if (file_exists($targetPath)) {
            $info = pathinfo($filename);
            $name = $info['filename'];
            $ext = isset($info['extension']) ? '.' . $info['extension'] : '';
            $counter = 1;
            
            while (file_exists($trashDir . '/' . $name . '_' . $counter . $ext)) {
                $counter++;
            }
            $targetPath = $trashDir . '/' . $name . '_' . $counter . $ext;
        }

        if (rename($fullPath, $targetPath)) {
            // Record original path in manifest
            $manifestPath = $trashDir . '/.trash_manifest.json';
            $manifest = [];
            if (file_exists($manifestPath)) {
                $manifest = json_decode(file_get_contents($manifestPath), true) ?: [];
            }
            
            $trashName = basename($targetPath);
            $manifest[$trashName] = [
                'original_path' => $path,
                'deleted_at' => date('Y-m-d H:i:s')
            ];
            
            file_put_contents($manifestPath, json_encode($manifest, JSON_PRETTY_PRINT));
            admin_log('file.deleted', ['file', $path, $path], ['to_trash' => true]);
            $_SESSION['flash_success'] = "Item moved to trash.";
        } else {
            $_SESSION['flash_error'] = "Failed to move item to trash.";
        }

        redirect(url('admin/file-manager?path=' . urlencode(dirname($path) === '.' ? '' : dirname($path))));
    }

    public function rename()
    {
        roleMiddleware('Admin');
        $path = $_POST['path'] ?? '';
        $newName = $_POST['new_name'] ?? '';
        $fullPath = realpath(ROOT_PATH . '/' . $path);

        if (!$fullPath || !self::inside($fullPath) || $fullPath === realpath(ROOT_PATH) || empty($newName)) {
            $_SESSION['flash_error'] = "Invalid request.";
            redirect(url('admin/file-manager'));
        }
        $newName = trim($newName);
        if ($newName === '' || $newName === '.' || $newName === '..' || preg_match('#[\\\\/\x00]#', $newName)) {
            $_SESSION['flash_error'] = "A name can't contain / or \\.";
            redirect(url('admin/file-manager?path=' . urlencode(dirname($path) === '.' ? '' : dirname($path))));
        }

        $newFullPath = dirname($fullPath) . DIRECTORY_SEPARATOR . $newName;
        if (file_exists($newFullPath)) {
            $_SESSION['flash_error'] = "An item named \"$newName\" already exists.";
            redirect(url('admin/file-manager?path=' . urlencode(dirname($path) === '.' ? '' : dirname($path))));
        }

        if (rename($fullPath, $newFullPath)) {
            admin_log('file.renamed', ['file', $path, $path], ['to' => $newName]);
            $_SESSION['flash_success'] = "Renamed successfully.";
        } else {
            $_SESSION['flash_error'] = "Failed to rename.";
        }

        redirect(url('admin/file-manager?path=' . urlencode(dirname($path) === '.' ? '' : dirname($path))));
    }

    public function emptyTrash()
    {
        roleMiddleware('Admin');
        $trashDir = realpath(ROOT_PATH . '/.trash');

        if ($trashDir && is_dir($trashDir)) {
            // Delete all contents recursively
            $this->recursiveDelete($trashDir, false); // false = keep the .trash folder itself
            admin_log('trash.emptied');

            $_SESSION['flash_success'] = "Trash emptied successfully.";
        } else {
            $_SESSION['flash_error'] = "Trash is already empty or does not exist.";
        }

        redirect(url('admin/file-manager?path=.trash'));
    }

    public function bulkDelete()
    {
        roleMiddleware('Admin');
        $paths = $_POST['paths'] ?? [];
        $permanent = isset($_POST['permanent']) && $_POST['permanent'] == '1';
        $currentPath = $_POST['current_path'] ?? '';

        if (empty($paths)) {
            $_SESSION['flash_error'] = "No items selected.";
            redirect(url('admin/file-manager?path=' . urlencode($currentPath)));
        }

        $successCount = 0;
        foreach ($paths as $path) {
            $fullPath = realpath(ROOT_PATH . '/' . $path);
            if (!$fullPath || !self::inside($fullPath) || $fullPath === realpath(ROOT_PATH)) {
                continue;
            }

            if ($permanent || str_starts_with($path, '.trash')) {
                (is_dir($fullPath)) ? $this->recursiveDelete($fullPath) : unlink($fullPath);
                
                // Cleanup manifest
                $filename = basename($fullPath);
                $manifestPath = ROOT_PATH . '/.trash/.trash_manifest.json';
                if (file_exists($manifestPath)) {
                    $manifest = json_decode(file_get_contents($manifestPath), true) ?: [];
                    if (isset($manifest[$filename])) {
                        unset($manifest[$filename]);
                        file_put_contents($manifestPath, json_encode($manifest, JSON_PRETTY_PRINT));
                    }
                }
            } else {
                $trashDir = ROOT_PATH . '/.trash';
                if (!is_dir($trashDir)) mkdir($trashDir, 0755, true);

                $filename = basename($fullPath);
                $targetPath = $trashDir . '/' . $filename;

                if (file_exists($targetPath)) {
                    $info = pathinfo($filename);
                    $name = $info['filename'];
                    $ext = isset($info['extension']) ? '.' . $info['extension'] : '';
                    $counter = 1;
                    while (file_exists($trashDir . '/' . $name . '_' . $counter . $ext)) $counter++;
                    $targetPath = $trashDir . '/' . $name . '_' . $counter . $ext;
                }

                if (rename($fullPath, $targetPath)) {
                    $manifestPath = $trashDir . '/.trash_manifest.json';
                    $manifest = json_decode(@file_get_contents($manifestPath), true) ?: [];
                    $manifest[basename($targetPath)] = ['original_path' => $path, 'deleted_at' => date('Y-m-d H:i:s')];
                    file_put_contents($manifestPath, json_encode($manifest, JSON_PRETTY_PRINT));
                }
            }
            $successCount++;
        }

        if ($successCount) {
            admin_log('files.deleted', ['folder', $currentPath, $currentPath ?: '/'], ['items' => array_slice(array_map('strval', (array) $paths), 0, 50), 'permanent' => $permanent]);
        }
        $_SESSION['flash_success'] = "$successCount items processed.";
        redirect(url('admin/file-manager?path=' . urlencode($currentPath)));
    }

    public function bulkZip()
    {
        roleMiddleware('Admin');
        $paths = $_POST['paths'] ?? [];
        $currentPath = $_POST['current_path'] ?? '';
        $zipName = $_POST['zip_name'] ?? 'archive.zip';

        if (empty($paths)) {
            $_SESSION['flash_error'] = "No items selected.";
            redirect(url('admin/file-manager?path=' . urlencode($currentPath)));
        }

        $zipName = basename(str_replace('\\', '/', trim((string) $zipName)));
        if ($zipName === '' || $zipName === '.' || $zipName === '..') $zipName = 'archive.zip';
        if (!str_ends_with(strtolower($zipName), '.zip')) $zipName .= '.zip';
        $zipDir = realpath(ROOT_PATH . '/' . $currentPath);
        if (!$zipDir || !is_dir($zipDir) || !self::inside($zipDir)) {
            $_SESSION['flash_error'] = "Invalid directory.";
            redirect(url('admin/file-manager'));
        }
        $targetZip = $zipDir . DIRECTORY_SEPARATOR . $zipName;

        $zip = new ZipArchive();
        if ($zip->open($targetZip, ZipArchive::CREATE | ZipArchive::OVERWRITE) === TRUE) {
            foreach ($paths as $path) {
                $fullPath = realpath(ROOT_PATH . '/' . $path);
                if (!$fullPath || !self::inside($fullPath)) continue;

                $relativeName = basename($fullPath);
                if (is_dir($fullPath)) {
                    $this->addDirToZip($zip, $fullPath, $relativeName);
                } else {
                    $zip->addFile($fullPath, $relativeName);
                    $zip->setExternalAttributesName($relativeName, ZipArchive::OPSYS_UNIX, 0644 << 16);
                }
            }
            $zip->close();
            admin_log('files.zipped', ['file', trim($currentPath . '/' . $zipName, '/'), trim($currentPath . '/' . $zipName, '/')], ['items' => array_slice(array_map('strval', (array) $paths), 0, 50)]);
            $_SESSION['flash_success'] = "Items compressed to $zipName";
        } else {
            $_SESSION['flash_error'] = "Failed to create ZIP archive.";
        }

        redirect(url('admin/file-manager?path=' . urlencode($currentPath)));
    }

    private function addDirToZip($zip, $fullPath, $zipPath) {
        $zip->addEmptyDir($zipPath);
        $zip->setExternalAttributesName($zipPath, ZipArchive::OPSYS_UNIX, (0755 << 16) | 0x10);
        
        $files = scandir($fullPath);
        foreach ($files as $file) {
            if ($file === '.' || $file === '..') continue;
            $filePath = $fullPath . DIRECTORY_SEPARATOR . $file;
            $localZipPath = $zipPath . '/' . $file;
            if (is_dir($filePath)) {
                $this->addDirToZip($zip, $filePath, $localZipPath);
            } else {
                $zip->addFile($filePath, $localZipPath);
                $zip->setExternalAttributesName($localZipPath, ZipArchive::OPSYS_UNIX, 0644 << 16);
            }
        }
    }

    public function bulkMove()
    {
        roleMiddleware('Admin');
        $paths = $_POST['paths'] ?? [];
        $targetDir = $_POST['target_dir'] ?? '';
        $currentPath = $_POST['current_path'] ?? '';

        $fullTarget = realpath(ROOT_PATH . '/' . $targetDir);
        if (!$fullTarget || !is_dir($fullTarget) || !self::inside($fullTarget)) {
            $_SESSION['flash_error'] = "Invalid target directory.";
            redirect(url('admin/file-manager?path=' . urlencode($currentPath)));
        }

        $success = 0;
        foreach ($paths as $path) {
            $fullSource = realpath(ROOT_PATH . '/' . $path);
            if (!$fullSource || !self::inside($fullSource) || $fullSource === realpath(ROOT_PATH)) continue;

            $dest = $fullTarget . DIRECTORY_SEPARATOR . basename($fullSource);
            if (rename($fullSource, $dest)) $success++;
        }
        if ($success) {
            admin_log('files.moved', ['folder', $targetDir, $targetDir ?: '/'], ['items' => array_slice(array_map('strval', (array) $paths), 0, 50)]);
        }

        $_SESSION['flash_success'] = "$success items moved.";
        redirect(url('admin/file-manager?path=' . urlencode($currentPath)));
    }

    public function bulkCopy()
    {
        roleMiddleware('Admin');
        $paths = $_POST['paths'] ?? [];
        $targetDir = $_POST['target_dir'] ?? '';
        $currentPath = $_POST['current_path'] ?? '';

        $fullTarget = realpath(ROOT_PATH . '/' . $targetDir);
        if (!$fullTarget || !is_dir($fullTarget) || !self::inside($fullTarget)) {
            $_SESSION['flash_error'] = "Invalid target directory.";
            redirect(url('admin/file-manager?path=' . urlencode($currentPath)));
        }

        $success = 0;
        foreach ($paths as $path) {
            $fullSource = realpath(ROOT_PATH . '/' . $path);
            if (!$fullSource || !self::inside($fullSource)) continue;
            
            $dest = $fullTarget . DIRECTORY_SEPARATOR . basename($fullSource);
            if ($this->recursiveCopy($fullSource, $dest)) $success++;
        }
        if ($success) {
            admin_log('files.copied', ['folder', $targetDir, $targetDir ?: '/'], ['items' => array_slice(array_map('strval', (array) $paths), 0, 50)]);
        }

        $_SESSION['flash_success'] = "$success items copied.";
        redirect(url('admin/file-manager?path=' . urlencode($currentPath)));
    }

    public function download()
    {
        roleMiddleware('Admin');
        $path = $_GET['path'] ?? '';
        $fullPath = realpath(ROOT_PATH . '/' . $path);

        if (!$fullPath || !self::inside($fullPath) || !is_file($fullPath)) {
            $_SESSION['flash_error'] = "Invalid file path.";
            redirect(url('admin/file-manager'));
        }

        $filename = basename($fullPath);
        admin_log('file.downloaded', ['file', $path, $path]);
        $mime = 'application/octet-stream';
        if (function_exists('mime_content_type')) {
            $mime = mime_content_type($fullPath);
        }

        header('Content-Description: File Transfer');
        header('Content-Type: ' . $mime);
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Expires: 0');
        header('Cache-Control: must-revalidate');
        header('Pragma: public');
        header('Content-Length: ' . filesize($fullPath));
        readfile($fullPath);
        exit;
    }

    public function unzip()
    {
        roleMiddleware('Admin');
        $path = $_POST['path'] ?? $_GET['path'] ?? '';
        $targetDir = $_POST['target_dir'] ?? '';
        $fullPath = realpath(ROOT_PATH . '/' . $path);

        if (!$fullPath || !is_file($fullPath) || !self::inside($fullPath) || !str_ends_with(strtolower($fullPath), '.zip')) {
            $_SESSION['flash_error'] = "Invalid ZIP file.";
            redirect(url('admin/file-manager'));
        }

        $extractTo = dirname($fullPath);
        if (!empty($targetDir)) {
            $targetDir = str_replace('\\', '/', (string) $targetDir);
            if (in_array('..', explode('/', $targetDir), true)) {
                $_SESSION['flash_error'] = "Choose a folder inside the app's folder.";
                redirect(url('admin/file-manager'));
            }
            $extractTo = realpath(ROOT_PATH . '/' . $targetDir) ?: ($extractTo . DIRECTORY_SEPARATOR . $targetDir);
            if (!is_dir($extractTo)) mkdir($extractTo, 0755, true);
            $extractTo = realpath($extractTo);
            if (!$extractTo || !self::inside($extractTo)) {
                $_SESSION['flash_error'] = "Choose a folder inside the app's folder.";
                redirect(url('admin/file-manager'));
            }
        }

        $zip = new ZipArchive();
        if ($zip->open($fullPath) === TRUE) {
            $zip->extractTo($extractTo);
            $zip->close();
            admin_log('file.unzipped', ['file', $path, $path], array_filter(['into' => $targetDir]));
            $_SESSION['flash_success'] = "File extracted successfully.";
        } else {
            $_SESSION['flash_error'] = "Failed to extract ZIP file.";
        }

        redirect(url('admin/file-manager?path=' . urlencode(dirname($path) === '.' ? '' : dirname($path))));
    }

    public function upload()
    {
        roleMiddleware('Admin');
        $currentPath = $_POST['current_path'] ?? '';
        $fullPath = realpath(ROOT_PATH . '/' . $currentPath);

        if (!$fullPath || !self::inside($fullPath) || !is_dir($fullPath)) {
            $_SESSION['flash_error'] = "Invalid upload directory.";
            redirect(url('admin/file-manager?path=' . urlencode($currentPath)));
        }

        if (!isset($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
            $error = $_FILES['file']['error'] ?? 'No file uploaded';
            $_SESSION['flash_error'] = "Upload failed (Error: $error).";
            redirect(url('admin/file-manager?path=' . urlencode($currentPath)));
        }

        $filename = basename($_FILES['file']['name']);
        $targetPath = $fullPath . DIRECTORY_SEPARATOR . $filename;

        if (move_uploaded_file($_FILES['file']['tmp_name'], $targetPath)) {
            admin_log('file.uploaded', ['file', trim($currentPath . '/' . $filename, '/'), trim($currentPath . '/' . $filename, '/')], ['bytes' => (int) @filesize($targetPath)]);
            $_SESSION['flash_success'] = "File uploaded successfully: $filename";
        } else {
            $_SESSION['flash_error'] = "Failed to move uploaded file.";
        }

        redirect(url('admin/file-manager?path=' . urlencode($currentPath)));
    }

    public function checkConflicts()
    {
        roleMiddleware('Admin');
        $action = $_POST['action'] ?? '';
        $paths = $_POST['paths'] ?? [];
        $target = $_POST['target'] ?? '';
        $currentPath = $_POST['current_path'] ?? '';

        $conflicts = [];
        $targetRoot = realpath(ROOT_PATH);

        if ($action === 'zip') {
            $zipPath = realpath(ROOT_PATH . '/' . $currentPath) . DIRECTORY_SEPARATOR . $target;
            if (file_exists($zipPath)) {
                $conflicts[] = $target;
            }
        } elseif ($action === 'unzip') {
            $zipFullPath = realpath(ROOT_PATH . '/' . $paths[0]); // paths[0] is the zip file
            $extractTo = dirname($zipFullPath);
            if (!empty($target)) {
                $extractTo = realpath(ROOT_PATH . '/' . $target) ?: ($extractTo . DIRECTORY_SEPARATOR . $target);
            }
            
            $zip = new ZipArchive();
            if ($zip->open($zipFullPath) === TRUE) {
                for ($i = 0; $i < $zip->numFiles; $i++) {
                    $stat = $zip->statIndex($i);
                    $destFile = $extractTo . DIRECTORY_SEPARATOR . $stat['name'];
                    if (file_exists($destFile)) {
                        $conflicts[] = $stat['name'];
                    }
                }
                $zip->close();
            }
        } elseif ($action === 'copy' || $action === 'move') {
            $destBase = realpath(ROOT_PATH . '/' . $target);
            if ($destBase && self::inside($destBase)) {
                foreach ($paths as $p) {
                    $srcFull = realpath(ROOT_PATH . '/' . $p);
                    if ($srcFull) {
                        $destFull = $destBase . DIRECTORY_SEPARATOR . basename($srcFull);
                        if (file_exists($destFull)) {
                            $conflicts[] = basename($srcFull);
                        }
                    }
                }
            }
        }

        header('Content-Type: application/json');
        echo json_encode(['conflicts' => array_slice($conflicts, 0, 50), 'total' => count($conflicts)]);
        exit;
    }

    private function recursiveCopy($src, $dst) {
        if (is_dir($src)) {
            if (!is_dir($dst)) mkdir($dst, 0755, true);
            $files = scandir($src);
            foreach ($files as $file) {
                if ($file != "." && $file != "..") {
                    $this->recursiveCopy("$src/$file", "$dst/$file");
                }
            }
            return true;
        } elseif (is_file($src)) {
            return copy($src, $dst);
        }
        return false;
    }

    private function recursiveDelete($path, $keepSelf = true) {
        if (is_file($path)) {
            @chmod($path, 0666);
            return @unlink($path);
        }
        
        if (!is_dir($path)) return false;

        @chmod($path, 0777);
        $files = array_diff(scandir($path), array('.', '..'));
        foreach ($files as $file) {
            $fullPath = $path . DIRECTORY_SEPARATOR . $file;
            $this->recursiveDelete($fullPath, true);
        }

        if ($keepSelf) {
            return @rmdir($path);
        }

        return true;
    }

    private function humanSize($bytes)
    {
        $bytes = max(0, (int) $bytes);
        if ($bytes === 0) return '0 B';
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $i = (int) floor(log($bytes, 1024));
        $i = min($i, count($units) - 1);
        return round($bytes / pow(1024, $i), $i > 0 ? 1 : 0) . ' ' . $units[$i];
    }
}
