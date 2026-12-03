<?php

// Backups: the database dump, a sealed copy for when one leaves the server, and putting a backup
// back. BackupController has the schedule and the admin page; Offsite keeps the copies elsewhere.
//
// Sealed copies are AES-256-GCM in 1 MiB chunks, with a key made from the passphrase (PBKDF2,
// SHA-256). Each chunk carries its own nonce and tag, and its number and whether it's the last one
// are part of what the tag checks, so a copy that was changed, cut short or put back together in
// another order doesn't open. openssl only, no library.
final class Backups
{
    public const SEALED = '.enc';
    private const MAGIC = "LXBACKUP1\n";
    private const CHUNK = 1048576;
    private const ROUNDS = 200000;

    public static function dir(string $type): string
    {
        return ROOT_PATH . '/backups/' . $type;
    }

    // A backup's file name as it can be used: no folders, no hidden files, the kind we make
    public static function safeName(string $type, string $name): ?string
    {
        $name = basename(str_replace('\\', '/', $name));
        if (!in_array($type, ['db', 'files'], true) || $name === '' || $name[0] === '.') {
            return null;
        }
        return preg_match($type === 'db' ? '/^[\w.-]+\.sql$/' : '/^[\w.-]+\.zip$/', $name) ? $name : null;
    }

    public static function appSlug(): string
    {
        return preg_replace('/[^a-zA-Z0-9_-]/', '_', (string) setting('app_name', 'app'));
    }

    // When a backup was made, from its name (app_2026-12-03_10-00-00.sql), or null
    public static function timeFromName(string $name): ?int
    {
        if (preg_match('/(\d{4}-\d{2}-\d{2})_(\d{2})-(\d{2})-(\d{2})/', $name, $m)) {
            $t = strtotime("$m[1] $m[2]:$m[3]:$m[4]");
            return $t ?: null;
        }
        return null;
    }

    // ---- The database dump ----------------------------------------------------------------------

    // Dumps the database to $filename: with mysqldump when the server has it, else over the app's own
    // connection in PHP. Throws with what went wrong.
    public static function dumpDatabase(string $filename): void
    {
        $mysqlPaths = [
            'C:\\Program Files\\MySQL\\MySQL Server 8.4\\bin',
            'C:\\Program Files\\MySQL\\MySQL Server 8.0\\bin',
            'C:\\laragon\\bin\\mysql\\mysql-8.0-winx64\\bin',
            'C:\\xampp\\mysql\\bin',
            '/usr/bin',
            '/usr/local/bin',
        ];
        $dumpError = 'the mysqldump program is not available';
        if (php_function_enabled('exec')) {
            $sep = PHP_OS_FAMILY === 'Windows' ? ';' : ':';
            putenv('PATH=' . getenv('PATH') . $sep . implode($sep, $mysqlPaths));
            // The connection details go in a private options file, not on the command line: there a
            // password with a space or a symbol would break the command, and other users could read
            // it in the process list. The dump goes to a file of its own, so no warning ends up in it.
            $opt = fn($v) => '"' . addcslashes((string) $v, "\\\"") . '"';
            $optionsFile = tempnam(sys_get_temp_dir(), 'lxdb');
            @chmod($optionsFile, 0600);
            file_put_contents($optionsFile, "[client]\nhost=" . $opt(DB_HOST) . "\nuser=" . $opt(DB_USER) . "\npassword=" . $opt(DB_PASS) . "\n"
                . (defined('DB_PORT') && DB_PORT ? 'port=' . (int) DB_PORT . "\n" : ''));
            $raw = $filename . '.part';
            $errFile = $optionsFile . '.err';
            $cmd = 'mysqldump --defaults-extra-file=' . escapeshellarg($optionsFile)
                . ' --single-transaction --routines --no-tablespaces --default-character-set=utf8mb4'
                . ' --result-file=' . escapeshellarg($raw) . ' ' . escapeshellarg(DB_NAME) . ' 2>' . escapeshellarg($errFile);
            $out = [];
            $code = 1;
            exec($cmd, $out, $code);
            @unlink($optionsFile);
            $err = trim((string) @file_get_contents($errFile));
            @unlink($errFile);
            if ($code === 0 && is_file($raw) && filesize($raw) > 0) {
                self::portableCopy($raw, $filename);
                @unlink($raw);
                return;
            }
            @unlink($raw);
            $dumpError = $err !== '' ? $err : 'mysqldump failed';
        }
        // No mysqldump (some hosts and local tools ship none), or it failed: the same in PHP
        try {
            self::phpDump($filename);
        } catch (Throwable $e) {
            @unlink($filename);
            throw new RuntimeException("mysqldump: $dumpError. PHP dump: " . $e->getMessage());
        }
    }

    // A dump over the app's own connection: the structure and rows of every table, streamed to the
    // file so it stays light on memory. (No stored routines: mysqldump writes those when it can.)
    public static function phpDump(string $filename): void
    {
        $pdo = db();
        $fh = fopen($filename, 'w');
        if (!$fh) {
            throw new RuntimeException("can't write $filename");
        }
        fwrite($fh, '-- ' . str_replace("\n", ' ', (string) setting('app_name', 'app')) . " database backup (PHP dump)\n");
        fwrite($fh, '-- Made: ' . date('Y-m-d H:i:s') . "\n");
        fwrite($fh, "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n\n");
        $tables = array_map(fn($r) => $r[0], $pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_NUM));
        foreach ($tables as $table) {
            $create = $pdo->query("SHOW CREATE TABLE `$table`")->fetch(PDO::FETCH_ASSOC)['Create Table'] ?? null;
            if (!$create) {
                continue;
            }
            fwrite($fh, "DROP TABLE IF EXISTS `$table`;\n" . self::portable($create) . ";\n\n");
            $cols = '`' . implode('`, `', $pdo->query("SHOW COLUMNS FROM `$table`")->fetchAll(PDO::FETCH_COLUMN)) . '`';
            foreach ($pdo->query("SELECT * FROM `$table`", PDO::FETCH_NUM) as $row) {
                $vals = array_map(fn($v) => $v === null ? 'NULL' : $pdo->quote((string) $v), $row);
                fwrite($fh, "INSERT INTO `$table` ($cols) VALUES (" . implode(', ', $vals) . ");\n");
            }
            fwrite($fh, "\n");
        }
        fwrite($fh, "SET FOREIGN_KEY_CHECKS=1;\n");
        fclose($fh);
        if (filesize($filename) < 32) {
            throw new RuntimeException('the dump came out empty');
        }
    }

    // MySQL 8's own collations as ones every MySQL and MariaDB knows, so a dump restores anywhere
    public static function portable(string $sql): string
    {
        $sql = strtr($sql, [
            'utf8mb4_0900_ai_ci' => 'utf8mb4_unicode_ci',
            'utf8mb4_0900_as_ci' => 'utf8mb4_unicode_ci',
            'utf8mb4_0900_as_cs' => 'utf8mb4_bin',
            'utf8mb4_0900_bin' => 'utf8mb4_bin',
        ]);
        return preg_replace('/utf8mb4_0900_\w+/', 'utf8mb4_unicode_ci', $sql);
    }

    private static function portableCopy(string $from, string $to): void
    {
        $in = fopen($from, 'rb');
        $out = fopen($to, 'wb');
        if (!$in || !$out) {
            throw new RuntimeException("can't write $to");
        }
        while (($line = fgets($in)) !== false) {
            fwrite($out, self::portable($line));
        }
        fclose($in);
        fclose($out);
    }

    // ---- Sealing a copy with a passphrase -------------------------------------------------------

    public static function seal(string $from, string $to, string $passphrase): void
    {
        $in = fopen($from, 'rb');
        $out = fopen($to, 'wb');
        if (!$in || !$out) {
            throw new RuntimeException("can't seal $from");
        }
        $salt = random_bytes(16);
        $key = hash_pbkdf2('sha256', $passphrase, $salt, self::ROUNDS, 32, true);
        fwrite($out, self::MAGIC . $salt);
        $i = 0;
        $cur = (string) fread($in, self::CHUNK);
        while (true) {
            $next = feof($in) ? '' : (string) fread($in, self::CHUNK);
            $last = $next === '' ? 1 : 0;
            $nonce = random_bytes(12);
            $tag = '';
            $ct = openssl_encrypt($cur, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag, self::MAGIC . $salt . pack('NC', $i, $last), 16);
            if ($ct === false) {
                throw new RuntimeException('openssl could not seal the copy');
            }
            fwrite($out, pack('NC', strlen($ct), $last) . $nonce . $tag . $ct);
            if ($last) {
                break;
            }
            $cur = $next;
            $i++;
        }
        fclose($in);
        fclose($out);
    }

    // Opens a sealed copy into $to. Throws when the passphrase is wrong or the copy was changed.
    public static function open(string $from, string $to, string $passphrase): void
    {
        $in = fopen($from, 'rb');
        if (!$in) {
            throw new RuntimeException("can't read $from");
        }
        $head = (string) fread($in, strlen(self::MAGIC) + 16);
        if (strlen($head) !== strlen(self::MAGIC) + 16 || !str_starts_with($head, self::MAGIC)) {
            fclose($in);
            throw new RuntimeException("This file isn't a sealed LaunchX backup.");
        }
        $salt = substr($head, strlen(self::MAGIC));
        $key = hash_pbkdf2('sha256', $passphrase, $salt, self::ROUNDS, 32, true);
        $out = fopen($to, 'wb');
        $i = 0;
        $done = false;
        try {
            while (!$done) {
                $h = (string) fread($in, 5 + 12 + 16);
                if (strlen($h) < 33) {
                    throw new RuntimeException('This copy is cut short: it may not have finished uploading.');
                }
                ['n' => $len, 'last' => $last] = unpack('Nn/Clast', substr($h, 0, 5));
                if ($len > self::CHUNK + 16) {
                    throw new RuntimeException('This copy is damaged.');
                }
                $ct = $len > 0 ? (string) fread($in, $len) : '';
                if (strlen($ct) !== $len) {
                    throw new RuntimeException('This copy is cut short: it may not have finished uploading.');
                }
                $pt = openssl_decrypt($ct, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, substr($h, 5, 12), substr($h, 17, 16), self::MAGIC . $salt . pack('NC', $i, $last));
                if ($pt === false) {
                    throw new RuntimeException($i === 0 ? "The passphrase doesn't open this copy." : 'This copy was changed or is damaged.');
                }
                fwrite($out, $pt);
                $done = $last === 1;
                $i++;
            }
            if (fread($in, 1) !== '') {
                throw new RuntimeException('This copy was changed or is damaged.');
            }
        } catch (Throwable $e) {
            fclose($out);
            @unlink($to);
            throw $e;
        } finally {
            fclose($in);
        }
        fclose($out);
    }

    public static function isSealed(string $file): bool
    {
        $fh = @fopen($file, 'rb');
        if (!$fh) {
            return false;
        }
        $head = (string) fread($fh, strlen(self::MAGIC));
        fclose($fh);
        return $head === self::MAGIC;
    }

    // ---- Putting a backup back ------------------------------------------------------------------

    // Whether a .sql file is a database backup of a LaunchX site: its users and settings tables
    public static function looksLikeOurs(string $file): bool
    {
        $fh = @fopen($file, 'rb');
        if (!$fh) {
            return false;
        }
        $seen = [];
        while (($line = fgets($fh)) !== false && count($seen) < 2) {
            if (preg_match('/^CREATE TABLE (?:IF NOT EXISTS )?`(users|settings)`/i', $line, $m)) {
                $seen[strtolower($m[1])] = true;
            }
        }
        fclose($fh);
        return count($seen) === 2;
    }

    // Replaces the database with the backup in $file (a .sql already checked by the caller):
    // first a copy of the database as it is now ($safety), then every table goes and the backup's
    // come in, then the migrations it's missing run. If the backup can't be read in, the copy is
    // put back. Returns ['statements', 'migrated'].
    public static function restore(string $file, string $safety): array
    {
        @set_time_limit(0);
        ignore_user_abort(true);
        self::dumpDatabase($safety);
        $pdo = db();
        try {
            self::dropAll($pdo);
            $n = self::importSql($file, $pdo);
        } catch (Throwable $e) {
            try {
                self::dropAll($pdo);
                self::importSql($safety, $pdo);
            } catch (Throwable $e2) {
                throw new RuntimeException('The backup could not be read in (' . $e->getMessage() . '), and putting the database back as it was failed too (' . $e2->getMessage() . '). Restore ' . basename($safety) . ' from the Backups page or with a MySQL tool.');
            }
            throw new RuntimeException('The backup could not be read in, so nothing changed: ' . $e->getMessage());
        }
        $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
        $migrated = migrations_up($pdo);
        $cache = &settings_cache();
        $cache = []; // the settings are the backup's now
        return ['statements' => $n, 'migrated' => $migrated];
    }

    private static function dropAll(PDO $pdo): void
    {
        $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
        foreach ($pdo->query('SHOW FULL TABLES')->fetchAll(PDO::FETCH_NUM) as [$name, $type]) {
            $pdo->exec(($type === 'VIEW' ? 'DROP VIEW IF EXISTS `' : 'DROP TABLE IF EXISTS `') . str_replace('`', '``', $name) . '`');
        }
    }

    // Runs the statements in a .sql file one by one, the way the mysql program reads them: quotes,
    // comments and DELIMITER lines are understood, so a ; inside a text or a comment doesn't end a
    // statement. MySQL's /*! ... */ parts are sent, other comments aren't. Returns how many ran.
    public static function importSql(string $file, PDO $pdo): int
    {
        $fh = fopen($file, 'rb');
        if (!$fh) {
            throw new RuntimeException("can't read $file");
        }
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $delim = ';';
        $sql = '';
        $real = false; // the statement has more than spaces and comments
        $state = '';   // '' | ' | " | ` | * (a comment) | ! (a /*! part)
        $count = 0;
        $run = function () use (&$sql, &$real, &$count, $pdo) {
            if ($real) {
                try {
                    $pdo->exec($sql);
                } catch (PDOException $e) {
                    throw new RuntimeException($e->getMessage() . ' in: ' . mb_strimwidth(trim($sql), 0, 160, '…'));
                }
                $count++;
            }
            $sql = '';
            $real = false;
        };
        while (($line = fgets($fh)) !== false) {
            if ($state === '' && !$real && preg_match('/^\s*DELIMITER\s+(\S+)/i', $line, $m)) {
                $delim = $m[1];
                $sql = '';
                continue;
            }
            $n = strlen($line);
            $i = 0;
            while ($i < $n) {
                if ($state === '') {
                    $j = $i + strcspn($line, "'\"`-#/" . $delim[0], $i);
                    if ($j > $i) {
                        $part = substr($line, $i, $j - $i);
                        $sql .= $part;
                        $real = $real || trim($part) !== '';
                        $i = $j;
                        continue;
                    }
                    if (substr_compare($line, $delim, $i, strlen($delim)) === 0) {
                        $run();
                        $i += strlen($delim);
                        continue;
                    }
                    $c = $line[$i];
                    if ($c === "'" || $c === '"' || $c === '`') {
                        $state = $c;
                        $sql .= $c;
                        $real = true;
                        $i++;
                    } elseif ($c === '#' || ($c === '-' && substr($line, $i, 2) === '--' && ($i + 2 >= $n || ctype_space($line[$i + 2])))) {
                        $sql .= "\n";
                        $i = $n;
                    } elseif ($c === '/' && substr($line, $i, 3) === '/*!') {
                        $state = '!';
                        $sql .= '/*!';
                        $real = true;
                        $i += 3;
                    } elseif ($c === '/' && substr($line, $i, 2) === '/*') {
                        $state = '*';
                        $i += 2;
                    } else {
                        $sql .= $c;
                        $real = true;
                        $i++;
                    }
                    continue;
                }
                if ($state === '*' || $state === '!') {
                    $j = strpos($line, '*/', $i);
                    if ($j === false) {
                        if ($state === '!') {
                            $sql .= substr($line, $i);
                        }
                        $i = $n;
                    } else {
                        if ($state === '!') {
                            $sql .= substr($line, $i, $j + 2 - $i);
                        }
                        $i = $j + 2;
                        $state = '';
                    }
                    continue;
                }
                // Inside a quoted text or name: up to its closing quote, past backslash escapes
                $j = $i + strcspn($line, $state === '`' ? '`' : $state . '\\', $i);
                $sql .= substr($line, $i, $j - $i);
                if ($j >= $n) {
                    $i = $n;
                } elseif ($line[$j] === '\\') {
                    $sql .= substr($line, $j, 2);
                    $i = $j + 2;
                } else {
                    $sql .= $state;
                    $i = $j + 1;
                    $state = '';
                }
            }
        }
        fclose($fh);
        if ($state === '\'' || $state === '"' || $state === '`') {
            throw new RuntimeException('the file ends inside a quoted text: it may be cut short');
        }
        if (trim($sql) !== '') {
            $run();
        }
        return $count;
    }

    // ---- What happened last ---------------------------------------------------------------------

    // The last offsite copy of each kind: ['db' => ['ok', 'at', 'file', 'error', 'where'], 'files' => ...]
    public static function offsiteStatus(): array
    {
        $s = json_decode((string) @file_get_contents(ROOT_PATH . '/backups/.offsite.json'), true);
        return is_array($s) ? $s : [];
    }

    public static function setOffsiteStatus(string $type, array $status): void
    {
        $all = self::offsiteStatus();
        $all[$type] = $status + ['at' => time()];
        @mkdir(ROOT_PATH . '/backups', 0755, true);
        file_put_contents(ROOT_PATH . '/backups/.offsite.json', json_encode($all, JSON_UNESCAPED_SLASHES));
    }

    // A backup that couldn't be made or copied: the backup's error log, the error log, and the
    // backup.failed webhook
    public static function failed(string $type, string $step, string $error, ?string $file = null): void
    {
        @file_put_contents(self::dir($type) . '/error.log', date('Y-m-d H:i:s') . " $step failed: $error\n", FILE_APPEND);
        logSystemError('Warning', ($type === 'db' ? 'Database' : 'Files') . " backup: $step failed: $error", __FILE__, __LINE__);
        if (class_exists('Webhooks')) {
            Webhooks::event('backup.failed', ['kind' => $type, 'step' => $step, 'file' => $file, 'error' => $error]);
        }
    }
}
