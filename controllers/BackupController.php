<?php

class BackupController
{
    // ─── Trigger (called on /dashboard) ───────────────────────────────────────

    public static function triggerIfDue(string $location = 'system'): void
    {
        // On locked-down hosts exec()/popen() is disabled, so we can't spawn the background
        // scripts. Bail early so the dashboard never fatals or log-spams on every page load.
        if (!self::canSpawn()) {
            return;
        }

        $lastDb = (int) @file_get_contents(ROOT_PATH . '/backups/.last_db_backup');
        $lastFiles = (int) @file_get_contents(ROOT_PATH . '/backups/.last_files_backup');
        $now = time();

        $dbIntervalType = setting('backup_db_interval_type', 'hours');
        $dbIntervalVal = (float) setting('backup_db_interval_hours', 1);
        $dbInterval = $dbIntervalVal * ($dbIntervalType === 'days' ? 86400 : 3600);

        $filesIntervalType = setting('backup_files_interval_type', 'days');
        $filesIntervalVal = (float) setting('backup_files_interval_days', 7);
        $filesInterval = $filesIntervalVal * ($filesIntervalType === 'days' ? 86400 : 3600);

        if ($dbInterval > 0 && $now - $lastDb >= $dbInterval) {
            logCronActivity('success', 'Database backup triggered in background.', '0', $location, 'Database Backup');
            self::runBackground('backup_db.php');
        }

        if ($filesInterval > 0 && $now - $lastFiles >= $filesInterval) {
            logCronActivity('success', 'Files backup triggered in background.', '0', $location, 'Files Backup');
            self::runBackground('backup_files.php');
        }
    }

    // ─── Admin: view backups page ─────────────────────────────────────────────

    public function index()
    {
        roleMiddleware('Admin');

        $appName = preg_replace('/[^a-zA-Z0-9_-]/', '_', setting('app_name', 'app'));

        $dbPage = max(1, (int) ($_GET['p_db'] ?? 1));
        $filePage = max(1, (int) ($_GET['p_f'] ?? 1));
        $perPage = 10;

        $dbBackupsFull = self::getBackupList('db', '*.sql');
        $filesBackupsFull = self::getBackupList('files', '*.zip');

        $totalDb = count($dbBackupsFull);
        $totalFiles = count($filesBackupsFull);

        $dbTotalPages = max(1, ceil($totalDb / $perPage));
        $fileTotalPages = max(1, ceil($totalFiles / $perPage));

        $dbPage = min($dbPage, $dbTotalPages);
        $filePage = min($filePage, $fileTotalPages);

        $dbBackups = array_slice($dbBackupsFull, ($dbPage - 1) * $perPage, $perPage);
        $filesBackups = array_slice($filesBackupsFull, ($filePage - 1) * $perPage, $perPage);

        $lastDb = (int) @file_get_contents(ROOT_PATH . '/backups/.last_db_backup');
        $lastFiles = (int) @file_get_contents(ROOT_PATH . '/backups/.last_files_backup');

        // When exec() is disabled, scheduled and manual backups can't launch — the view warns about it.
        $execAvailable = self::funcAvailable('exec');

        view('admin/backups', compact('dbBackups', 'filesBackups', 'totalDb', 'totalFiles', 'dbPage', 'dbTotalPages', 'filePage', 'fileTotalPages', 'lastDb', 'lastFiles', 'appName', 'execAvailable'));
    }

    // ─── Admin: run backup manually ───────────────────────────────────────────

    public function run()
    {
        roleMiddleware('Admin');

        $type = (string) ($_POST['type'] ?? '');

        // Locked-down hosts (aaPanel, shared hosting) disable exec() in php.ini. Guard so the
        // button shows a clear error instead of a 'Call to undefined function exec()' fatal.
        if (!self::funcAvailable('exec')) {
            $_SESSION['flash_error'] = 'PHP exec() is disabled on this host, so backups cannot run. '
                . 'Fix: remove "exec" from disable_functions in your PHP settings '
                . '(aaPanel: App Store → PHP → Settings → Disabled functions), '
                . 'or set up a cron job to run the backup scripts directly.';
            redirect(url('admin/backups'));
            return;
        }

        if ($type === 'db') {
            $label = 'Database';
            $script = ROOT_PATH . '/scripts/backup_db.php';
            logCronActivity('success', 'Manual database backup started.', '0', 'Admin Panel', 'Database Backup');
        } elseif ($type === 'files') {
            $label = 'Files';
            $script = ROOT_PATH . '/scripts/backup_files.php';
            logCronActivity('success', 'Manual files backup started.', '0', 'Admin Panel', 'Files Backup');
        } else {
            redirect(url('admin/backups'));
            return;
        }

        // Run synchronously so we can surface the real outcome to the admin.
        $out = [];
        $code = 1;
        exec(escapeshellarg(php_cli_binary()) . ' ' . escapeshellarg($script) . ' 2>&1', $out, $code);

        admin_log('backup.run', ['backup', $type, $label], ['ok' => $code === 0]);
        if ($code === 0) {
            $_SESSION['flash_success'] = $label . ' backup completed successfully.';
        } else {
            // Handled failures log full detail to backups/<type>/error.log and emit no stdout;
            // an unhandled PHP fatal would surface here. Show whichever we have.
            $detail = trim(implode(' ', array_slice($out, -3)));
            $msg = $label . ' backup failed.';
            $msg .= $detail !== ''
                ? ' ' . htmlspecialchars($detail, ENT_QUOTES, 'UTF-8')
                : ' See backups/' . $type . '/error.log for details.';
            $_SESSION['flash_error'] = $msg;
            logCronActivity('failed', $label . ' backup failed (exit ' . $code . ').', '0', 'Admin Panel', $label . ' Backup');
        }

        redirect(url('admin/backups'));
    }

    public function saveSettings()
    {
        roleMiddleware('Admin');

        $fields = [
            'backup_db_interval_hours',
            'backup_db_interval_type',
            'backup_db_keep',
            'backup_files_interval_days',
            'backup_files_interval_type',
            'backup_files_keep',
            'backup_files_exclude'
        ];

        $before = [];
        foreach ($fields as $field) {
            $before[$field] = setting($field, '');
        }
        foreach ($fields as $field) {
            if (isset($_POST[$field])) {
                $val = $_POST[$field];
                $check = db()->prepare("SELECT id FROM settings WHERE `key` = ?");
                $check->execute([$field]);
                if ($check->fetch()) {
                    db()->prepare("UPDATE settings SET `value` = ? WHERE `key` = ?")->execute([$val, $field]);
                } else {
                    db()->prepare("INSERT INTO settings (`key`, `value`) VALUES (?, ?)")->execute([$field, $val]);
                }
            }
        }

        $changes = admin_log_changes($before, array_intersect_key($_POST, array_flip($fields)));
        if ($changes) {
            admin_log('settings.saved', ['settings', 'backups', ''], ['changes' => $changes]);
        }
        $_SESSION['flash_success'] = 'Backup settings updated successfully.';
        redirect(url('admin/backups'));
    }

    // ─── Admin: download a backup file ────────────────────────────────────────

    public function download()
    {
        roleMiddleware('Admin');

        $type = $_GET['type'] ?? '';
        $file = basename($_GET['file'] ?? '');

        if (!in_array($type, ['db', 'files']) || empty($file)) {
            abort(404);
        }

        $path = ROOT_PATH . '/backups/' . $type . '/' . $file;

        if (!file_exists($path)) {
            abort(404);
        }

        admin_log('backup.downloaded', ['backup', $type, $file]);
        $mime = str_ends_with($file, '.zip') ? 'application/zip' : 'application/sql';

        header('Content-Type: ' . $mime);
        header('Content-Disposition: attachment; filename="' . $file . '"');
        header('Content-Length: ' . filesize($path));
        readfile($path);
        exit;
    }

    // ─── Admin: delete a backup file ─────────────────────────────────────────

    public function delete()
    {
        roleMiddleware('Admin');

        $type = (string) ($_POST['type'] ?? '');
        $file = basename((string) ($_POST['file'] ?? ''));

        if (!in_array($type, ['db', 'files'], true) || $file === '' || $file[0] === '.') {
            abort(404);
        }

        $path = ROOT_PATH . '/backups/' . $type . '/' . $file;

        if (is_file($path)) {
            unlink($path);
            admin_log('backup.deleted', ['backup', $type, $file]);
            flash('success', 'Deleted ' . $file . '.');
        }

        redirect(url('admin/backups'));
    }

    // ─── Helpers ──────────────────────────────────────────────────────────────

    /**
     * True only if $fn exists AND is not listed in php.ini disable_functions.
     * function_exists() alone can return true for disabled built-ins on some setups,
     * so we also consult disable_functions.
     */
    public static function funcAvailable(string $fn): bool
    {
        // Shared implementation in helpers.php (always loaded before controllers).
        return php_function_enabled($fn);
    }

    /** Can we spawn a background script on this OS? (popen on Windows, exec elsewhere.) */
    public static function canSpawn(): bool
    {
        return self::funcAvailable(PHP_OS_FAMILY === 'Windows' ? 'popen' : 'exec');
    }

    private static function runBackground(string $script): void
    {
        $args = escapeshellarg(php_cli_binary()) . ' ' . escapeshellarg(ROOT_PATH . '/scripts/' . $script);

        if (PHP_OS_FAMILY === 'Windows') {
            if (!self::funcAvailable('popen')) {
                return;
            }
            $cmd = 'start /B "" ' . $args;
            pclose(popen($cmd, 'r'));
        } else {
            // Linux / cPanel
            if (!self::funcAvailable('exec')) {
                return;
            }
            $cmd = $args . ' > /dev/null 2>&1 &';
            exec($cmd);
        }
    }

    private static function getBackupList(string $type, string $pattern): array
    {
        $dir = ROOT_PATH . '/backups/' . $type;
        $files = glob($dir . '/' . $pattern) ?: [];

        usort($files, fn($a, $b) => filemtime($b) - filemtime($a));

        return array_map(fn($f) => [
            'name' => basename($f),
            'size' => filesize($f),
            'modified' => filemtime($f),
        ], $files);
    }
}
