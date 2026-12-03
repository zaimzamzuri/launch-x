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

        $appName = Backups::appSlug();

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

        // Offsite copies: the settings, what happened last, and (when asked) the copies there
        $offsite = [
            'kind' => Offsite::kind(),
            'problem' => Offsite::kind() !== '' ? Offsite::configProblem() : null,
            'where' => Offsite::where(),
            'status' => Backups::offsiteStatus(),
            'sftp' => Offsite::supported('sftp'),
            'pin' => defined('CURLOPT_SSH_HOST_PUBLIC_KEY_SHA256'),
            'sealed' => (string) setting('backup_encrypt_password', '') !== '',
        ];
        $remote = null;
        $remoteError = null;
        if (!empty($_GET['remote']) && Offsite::enabled()) {
            try {
                $remote = ['db' => array_slice(Offsite::list('db'), 0, 50), 'files' => array_slice(Offsite::list('files'), 0, 50)];
            } catch (Throwable $e) {
                $remoteError = $e->getMessage();
            }
        }
        $here = array_flip(array_column($dbBackupsFull, 'name')) + array_flip(array_column($filesBackupsFull, 'name'));

        view('admin/backups', compact('dbBackups', 'filesBackups', 'totalDb', 'totalFiles', 'dbPage', 'dbTotalPages', 'filePage', 'fileTotalPages', 'lastDb', 'lastFiles', 'appName', 'execAvailable', 'offsite', 'remote', 'remoteError', 'here'));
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
        $started = time();
        $out = [];
        $code = 1;
        exec(escapeshellarg(php_cli_binary()) . ' ' . escapeshellarg($script) . ' 2>&1', $out, $code);

        admin_log('backup.run', ['backup', $type, $label], ['ok' => $code === 0]);
        if ($code === 0) {
            $msg = $label . ' backup completed successfully.';
            // And the copy sent elsewhere, when there is one
            $st = Backups::offsiteStatus()[$type] ?? null;
            if (Offsite::kind() !== '' && $st && (int) ($st['at'] ?? 0) >= $started) {
                if (!empty($st['ok'])) {
                    $msg .= ' A copy was sent to ' . $st['where'] . '.';
                } else {
                    $_SESSION['flash_error'] = $label . ' backup completed, but its copy to ' . $st['where'] . ' failed: ' . $st['error'];
                    redirect(url('admin/backups'));
                    return;
                }
            }
            $_SESSION['flash_success'] = $msg;
        } else {
            // Handled failures log full detail to backups/<type>/error.log and print it; an
            // unhandled PHP fatal would surface here. Show whichever we have.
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
                self::saveSetting($field, (string) $_POST[$field]);
            }
        }

        $changes = admin_log_changes($before, array_intersect_key($_POST, array_flip($fields)));
        if ($changes) {
            admin_log('settings.saved', ['settings', 'backups', ''], ['changes' => $changes]);
        }
        $_SESSION['flash_success'] = 'Backup settings updated successfully.';
        redirect(url('admin/backups'));
    }

    // ─── Admin: where the offsite copies go ───────────────────────────────────

    public function saveOffsite()
    {
        roleMiddleware('Admin');
        $plain = [
            'backup_offsite', 'backup_s3_endpoint', 'backup_s3_region', 'backup_s3_bucket', 'backup_s3_folder', 'backup_s3_access_key',
            'backup_sftp_host', 'backup_sftp_port', 'backup_sftp_user', 'backup_sftp_fingerprint', 'backup_sftp_folder',
            'backup_offsite_db_keep', 'backup_offsite_files_keep',
        ];
        // Saved secrets are never shown again: an empty box keeps the one saved, and a tick removes it
        $secret = ['backup_s3_secret', 'backup_sftp_password', 'backup_sftp_private_key', 'backup_encrypt_password'];
        $in = [];
        foreach ($plain as $k) {
            $in[$k] = trim((string) ($_POST[$k] ?? setting($k, '')));
        }
        $in['backup_offsite'] = in_array($in['backup_offsite'], ['s3', 'sftp'], true) ? $in['backup_offsite'] : '';
        $in['backup_s3_endpoint'] = rtrim($in['backup_s3_endpoint'], '/');
        $in['backup_sftp_fingerprint'] = preg_replace('/\s+/', '', $in['backup_sftp_fingerprint']);
        $in['backup_sftp_host'] = preg_replace('#^sftp://#i', '', $in['backup_sftp_host']);

        $errors = [];
        if ($in['backup_s3_endpoint'] !== '') {
            $u = parse_url($in['backup_s3_endpoint']);
            $local = in_array($u['host'] ?? '', ['127.0.0.1', 'localhost', '::1'], true);
            if (!$u || empty($u['host']) || !(($u['scheme'] ?? '') === 'https' || (($u['scheme'] ?? '') === 'http' && $local))) {
                $errors[] = 'The endpoint must be an https:// address, such as https://s3.eu-west-2.amazonaws.com.';
            }
        }
        if ($in['backup_s3_bucket'] !== '' && !preg_match('/^[a-z0-9][a-z0-9.\-_]{1,254}$/i', $in['backup_s3_bucket'])) {
            $errors[] = "That isn't a bucket name: letters, numbers, dots and dashes.";
        }
        if ($in['backup_s3_region'] !== '' && !preg_match('/^[a-z0-9-]{2,40}$/i', $in['backup_s3_region'])) {
            $errors[] = "That isn't a region, such as eu-west-2 or auto.";
        }
        $port = (int) $in['backup_sftp_port'];
        if ($in['backup_sftp_port'] !== '' && ($port < 1 || $port > 65535)) {
            $errors[] = 'The port is a number from 1 to 65535 (22 for most servers).';
        }
        if ($in['backup_sftp_fingerprint'] !== '' && !preg_match('#^(SHA256:)?[A-Za-z0-9+/]{43}=?$#', $in['backup_sftp_fingerprint'])) {
            $errors[] = 'The fingerprint looks like SHA256:… followed by 43 letters and numbers, as ssh-keygen -l shows it.';
        }
        foreach (['backup_offsite_db_keep', 'backup_offsite_files_keep'] as $k) {
            $n = (int) $in[$k];
            if ($in[$k] !== '' && ($n < 1 || $n > 1000)) {
                $errors[] = 'Keep from 1 to 1,000 copies of each kind.';
                break;
            }
        }
        foreach (['backup_s3_folder', 'backup_sftp_folder'] as $k) {
            if (preg_match('#(^|/)\.\.(/|$)#', $in[$k])) {
                $errors[] = 'A folder name cannot contain "..".';
                break;
            }
        }
        $key = trim((string) ($_POST['backup_sftp_private_key'] ?? ''));
        if ($key !== '' && !preg_match('/^-----BEGIN [A-Z ]*PRIVATE KEY-----/', $key)) {
            $errors[] = 'The private key starts with -----BEGIN OPENSSH PRIVATE KEY----- (or RSA, EC). Paste the private key, not the .pub one.';
        }
        if ($key !== '' && str_contains($key, 'ENCRYPTED')) {
            $errors[] = 'That key has a passphrase: use one without, made for these backups only.';
        }
        $newPass = (string) ($_POST['backup_encrypt_password'] ?? '');
        if ($newPass !== '' && mb_strlen($newPass) < 12) {
            $errors[] = 'Make the passphrase at least 12 characters: it is all that protects the copies.';
        }
        if ($errors) {
            flash('error', implode(' ', $errors));
            redirect(url('admin/backups#offsite'));
            return;
        }

        $before = [];
        foreach (array_merge($plain, $secret) as $k) {
            $before[$k] = (string) setting($k, '');
        }
        foreach ($plain as $k) {
            self::saveSetting($k, $in[$k]);
        }
        $after = $in;
        foreach ($secret as $k) {
            $v = $k === 'backup_sftp_private_key' ? $key : (string) ($_POST[$k] ?? '');
            if (!empty($_POST['forget_' . $k])) {
                self::saveSetting($k, '');
                $after[$k] = '';
            } elseif ($v !== '') {
                self::saveSetting($k, $v);
                $after[$k] = $v;
            }
        }
        $changes = admin_log_changes($before, $after, $secret);
        if ($changes) {
            admin_log('settings.saved', ['settings', 'backups', 'offsite copies'], ['changes' => $changes]);
        }

        if (($_POST['then'] ?? '') === 'test' && Offsite::kind() !== '') {
            $err = Offsite::test();
            admin_log('backup.offsite_tested', ['backup', 'offsite', Offsite::where()], ['ok' => $err === null]);
            if ($err === null) {
                flash('success', 'Saved, and it works: a test file was sent to ' . Offsite::where() . ', read back and deleted.');
            } else {
                flash('error', 'Saved, but the test failed. ' . $err);
            }
        } else {
            $problem = Offsite::kind() !== '' ? Offsite::configProblem() : null;
            flash($problem ? 'error' : 'success', $problem ? 'Saved, but copies can\'t be sent yet: ' . $problem : (Offsite::kind() !== '' ? 'Saved. Each new backup now sends a copy to ' . Offsite::where() . '.' : 'Saved. Offsite copies are off.'));
        }
        redirect(url('admin/backups#offsite'));
    }

    // ─── Admin: bring a copy back from offsite ────────────────────────────────

    public function fetch()
    {
        roleMiddleware('Admin');
        $type = (string) ($_POST['type'] ?? '');
        $name = basename((string) ($_POST['name'] ?? ''));
        if (!in_array($type, ['db', 'files'], true) || $name === '' || $name[0] === '.') {
            abort(404);
        }
        try {
            $got = Offsite::fetch($type, $name, (string) ($_POST['passphrase'] ?? ''));
            admin_log('backup.fetched', ['backup', $type, $got], ['from' => Offsite::where()]);
            flash('success', 'Brought back ' . $got . ' from ' . Offsite::where() . '. It is in the list below' . ($type === 'db' ? ', ready to restore.' : '.'));
        } catch (Throwable $e) {
            flash('error', "Couldn't bring back $name: " . $e->getMessage());
            redirect(url('admin/backups?remote=1#remote'));
            return;
        }
        redirect(url('admin/backups#' . ($type === 'db' ? 'db-backups' : 'file-backups')));
    }

    // ─── Admin: add a database backup from this computer ─────────────────────

    public function upload()
    {
        roleMiddleware('Admin');
        $f = $_FILES['backup'] ?? null;
        $back = url('admin/backups#db-backups');
        if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) {
            $tooBig = in_array($f['error'] ?? 0, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true);
            flash('error', $tooBig ? 'That file is bigger than this server takes (upload_max_filesize is ' . ini_get('upload_max_filesize') . '). Raise it, or copy the file into backups/db/ yourself.' : 'Choose a .sql backup to upload.');
            redirect($back);
            return;
        }
        $orig = (string) $f['name'];
        if (!preg_match('/\.sql(\.enc)?$/i', $orig)) {
            flash('error', 'Upload a database backup: a .sql file, or a sealed .sql.enc copy.');
            redirect($back);
            return;
        }
        $dir = Backups::dir('db');
        @mkdir($dir, 0755, true);
        $tmp = $dir . '/.upload-' . bin2hex(random_bytes(6)) . '.part';
        $plain = $tmp . '.sql';
        try {
            if (!move_uploaded_file($f['tmp_name'], $tmp)) {
                throw new RuntimeException("The file couldn't be saved in backups/db: check that folder can be written to.");
            }
            if (Backups::isSealed($tmp)) {
                $pass = (string) ($_POST['passphrase'] ?? '') ?: (string) setting('backup_encrypt_password', '');
                if ($pass === '') {
                    throw new RuntimeException('This copy is sealed: type its passphrase.');
                }
                Backups::open($tmp, $plain, $pass);
            } else {
                rename($tmp, $plain);
            }
            if (!Backups::looksLikeOurs($plain)) {
                throw new RuntimeException("This doesn't look like a database backup of a LaunchX site (it has no users and settings tables).");
            }
            $base = preg_replace('/[^\w.-]/', '_', preg_replace('/\.sql(\.enc)?$/i', '', basename($orig)));
            $base = trim($base, '._') ?: 'uploaded';
            $name = $base . '.sql';
            for ($i = 2; is_file($dir . '/' . $name); $i++) {
                $name = $base . '_' . $i . '.sql';
            }
            rename($plain, $dir . '/' . $name);
            admin_log('backup.uploaded', ['backup', 'db', $name]);
            flash('success', 'Added ' . $name . ' to the database backups. Use Restore on it to put it back.');
        } catch (Throwable $e) {
            flash('error', $e->getMessage());
        } finally {
            @unlink($tmp);
            @unlink($plain);
        }
        redirect($back);
    }

    // ─── Admin: put a database backup back ───────────────────────────────────

    public function restoreForm()
    {
        roleMiddleware('Admin');
        $file = Backups::safeName('db', (string) ($_GET['file'] ?? ''));
        if ($file === null || !is_file(Backups::dir('db') . '/' . $file)) {
            abort(404);
        }
        $path = Backups::dir('db') . '/' . $file;
        $u = db()->prepare("SELECT password FROM users WHERE id = ?");
        $u->execute([(int) auth()['id']]);
        view('admin/backup-restore', [
            'backup' => $file,
            'size' => filesize($path),
            'made' => Backups::timeFromName($file) ?? filemtime($path),
            'ours' => Backups::looksLikeOurs($path),
            'hasPassword' => (string) $u->fetchColumn() !== '',
        ]);
    }

    public function restore()
    {
        roleMiddleware('Admin');
        $file = Backups::safeName('db', (string) ($_POST['file'] ?? ''));
        $path = $file !== null ? Backups::dir('db') . '/' . $file : '';
        if ($file === null || !is_file($path)) {
            abort(404);
        }
        $back = url('admin/backups/restore?file=' . urlencode($file));
        $admin = auth();
        if (!rate_limit_hit('backup_restore:' . (int) $admin['id'], 5, 900)) {
            flash('error', 'Too many tries. Wait 15 minutes, then try again.');
            redirect($back);
            return;
        }
        $u = db()->prepare("SELECT password FROM users WHERE id = ?");
        $u->execute([(int) $admin['id']]);
        $hash = (string) $u->fetchColumn();
        if (strtoupper(trim((string) ($_POST['confirm'] ?? ''))) !== 'RESTORE') {
            flash('error', 'Type RESTORE to confirm.');
            redirect($back);
            return;
        }
        if ($hash !== '' && !password_verify((string) ($_POST['password'] ?? ''), $hash)) {
            flash('error', "That isn't your password.");
            redirect($back);
            return;
        }
        if (!Backups::looksLikeOurs($path)) {
            flash('error', "This doesn't look like a database backup of a LaunchX site, so it wasn't restored.");
            redirect($back);
            return;
        }
        $safety = Backups::dir('db') . '/' . Backups::appSlug() . '_before-restore_' . date('Y-m-d_H-i-s') . '.sql';
        try {
            $res = Backups::restore($path, $safety);
        } catch (Throwable $e) {
            logSystemError('Error', 'Restore of ' . $file . ' failed: ' . $e->getMessage(), __FILE__, __LINE__);
            flash('error', $e->getMessage());
            redirect(url('admin/backups'));
            return;
        }
        // Written after, so it's in the database as it is now
        admin_log('backup.restored', ['backup', 'db', $file], ['saved_first' => basename($safety), 'statements' => $res['statements'], 'migrations' => $res['migrated']]);
        logCronActivity('success', 'Database restored from ' . $file . ' (saved first: ' . basename($safety) . ').', '0', 'Admin Panel', 'Database Restore');
        flash('success', 'Restored ' . $file . '. The database as it was just before is saved as ' . basename($safety) . ', in case you need it back.'
            . ($res['migrated'] ? ' ' . $res['migrated'] . ' newer database ' . ($res['migrated'] === 1 ? 'change was' : 'changes were') . ' applied on top.' : ''));
        redirect(url('admin/backups'));
    }

    // ─── Admin: download a backup file ────────────────────────────────────────

    public function download()
    {
        roleMiddleware('Admin');

        $type = $_GET['type'] ?? '';
        $file = basename($_GET['file'] ?? '');

        if (!in_array($type, ['db', 'files']) || empty($file) || $file[0] === '.') {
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

    private static function saveSetting(string $key, string $value): void
    {
        setting_set($key, $value);
    }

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
