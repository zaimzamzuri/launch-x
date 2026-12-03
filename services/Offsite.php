<?php

// Copies of each backup kept somewhere other than this server, so losing the server doesn't lose
// the backups: S3-compatible storage (Amazon S3, Cloudflare R2, Backblaze B2, Wasabi, DigitalOcean
// Spaces, MinIO...) or an SFTP server. Plain PHP and curl: S3 requests are signed with AWS
// Signature Version 4 here, and SFTP is curl's own (most PHP builds have it; supported() says).
//
// Copies go in {folder}/db/ and {folder}/files/, sealed with the passphrase when one is set (see
// Backups), and only the newest ones are kept there. The settings are under Admin › Backups.
final class Offsite
{
    // Files bigger than this go to S3 in parts of $partSize (S3 takes one upload of up to 5 GB)
    public static int $multipartOver = 67108864;
    public static int $partSize = 16777216;

    public static function kind(): string
    {
        $k = (string) setting('backup_offsite', '');
        return in_array($k, ['s3', 'sftp'], true) ? $k : '';
    }

    public static function enabled(): bool
    {
        return self::kind() !== '' && self::configProblem() === null;
    }

    // Can this PHP reach the destination at all? (SFTP needs a curl built with it)
    public static function supported(string $kind): bool
    {
        if (!function_exists('curl_init')) {
            return false;
        }
        return $kind === 'sftp' ? in_array('sftp', curl_version()['protocols'] ?? [], true) : true;
    }

    // What's missing from the settings, in a few words, or null
    public static function configProblem(): ?string
    {
        $k = self::kind();
        if ($k === '') {
            return 'Offsite copies are off.';
        }
        if (!self::supported($k)) {
            return $k === 'sftp' ? "This server's PHP can't use SFTP: its curl was built without it. Use S3-compatible storage, or ask your host for curl with SFTP." : "This server's PHP has no curl.";
        }
        if ($k === 's3') {
            foreach (['backup_s3_bucket' => 'the bucket', 'backup_s3_access_key' => 'the access key ID', 'backup_s3_secret' => 'the secret access key'] as $key => $what) {
                if (trim((string) setting($key, '')) === '') {
                    return "Add $what.";
                }
            }
            $ep = self::s3Endpoint();
            if ($ep === null) {
                return 'The endpoint must be an https:// address.';
            }
            return null;
        }
        if (trim((string) setting('backup_sftp_host', '')) === '' || trim((string) setting('backup_sftp_user', '')) === '') {
            return 'Add the server and the user name.';
        }
        if ((string) setting('backup_sftp_password', '') === '' && trim((string) setting('backup_sftp_private_key', '')) === '') {
            return 'Add a password or a private key.';
        }
        if (trim((string) setting('backup_sftp_fingerprint', '')) !== '' && !defined('CURLOPT_SSH_HOST_PUBLIC_KEY_SHA256')) {
            return "This server's PHP can't check a host key fingerprint (it needs PHP 8.2 or newer).";
        }
        return null;
    }

    // Where the copies go, for people: "the bucket backups on s3.eu-west-2.amazonaws.com"
    public static function where(): string
    {
        if (self::kind() === 's3') {
            $ep = self::s3Endpoint();
            return 'the bucket ' . setting('backup_s3_bucket', '') . ($ep ? ' on ' . parse_url($ep, PHP_URL_HOST) : '');
        }
        if (self::kind() === 'sftp') {
            return setting('backup_sftp_user', '') . '@' . setting('backup_sftp_host', '');
        }
        return '';
    }

    public static function keep(string $type): int
    {
        return max(1, (int) setting($type === 'db' ? 'backup_offsite_db_keep' : 'backup_offsite_files_keep', $type === 'db' ? 30 : 8));
    }

    // ---- What the Backups page and scripts use ----------------------------------------------------

    // Sends a copy of a backup there, sealed when there's a passphrase, then keeps only the newest
    // ones. Returns the copy's name; throws with what went wrong.
    public static function send(string $path, string $type): string
    {
        $problem = self::configProblem();
        if ($problem !== null) {
            throw new RuntimeException($problem);
        }
        $name = basename($path);
        $pass = (string) setting('backup_encrypt_password', '');
        $tmp = null;
        try {
            if ($pass !== '') {
                $tmp = dirname($path) . '/.' . $name . Backups::SEALED . '.part';
                Backups::seal($path, $tmp, $pass);
                $name .= Backups::SEALED;
            }
            self::put($tmp ?? $path, $type . '/' . $name);
        } finally {
            if ($tmp !== null) {
                @unlink($tmp);
            }
        }
        self::prune($type);
        return $name;
    }

    // The copies there, newest first: [['name', 'size', 'time', 'sealed']]
    public static function list(string $type): array
    {
        $problem = self::configProblem();
        if ($problem !== null) {
            throw new RuntimeException($problem);
        }
        $pattern = $type === 'db' ? '/^[\w.-]+\.sql(\.enc)?$/' : '/^[\w.-]+\.zip(\.enc)?$/';
        $out = [];
        foreach (self::kind() === 's3' ? self::s3List($type . '/') : self::sftpList($type) as $f) {
            if (preg_match($pattern, $f['name'])) {
                $f['time'] = Backups::timeFromName($f['name']) ?? $f['time'];
                $f['sealed'] = str_ends_with($f['name'], Backups::SEALED);
                $out[] = $f;
            }
        }
        usort($out, fn($a, $b) => [$b['time'], $b['name']] <=> [$a['time'], $a['name']]);
        return $out;
    }

    // Brings a copy back into this server's backups (opened with the passphrase when sealed).
    // Returns the name it has here; throws with what went wrong.
    public static function fetch(string $type, string $name, ?string $passphrase = null): string
    {
        $sealed = str_ends_with($name, Backups::SEALED);
        $plain = $sealed ? substr($name, 0, -strlen(Backups::SEALED)) : $name;
        if (Backups::safeName($type, $plain) !== $plain) {
            throw new RuntimeException("That isn't a backup's name.");
        }
        $dir = Backups::dir($type);
        @mkdir($dir, 0755, true);
        $dest = $dir . '/' . $plain;
        if (is_file($dest)) {
            throw new RuntimeException("$plain is already on this server.");
        }
        $pass = $passphrase !== null && $passphrase !== '' ? $passphrase : (string) setting('backup_encrypt_password', '');
        if ($sealed && $pass === '') {
            throw new RuntimeException('This copy is sealed: type its passphrase.');
        }
        $tmp = $dir . '/.' . $name . '.part';
        try {
            self::get($type . '/' . $name, $tmp);
            if ($sealed) {
                Backups::open($tmp, $dest . '.part', $pass);
                rename($dest . '.part', $dest);
            } else {
                rename($tmp, $dest);
            }
        } finally {
            @unlink($tmp);
            @unlink($dest . '.part');
        }
        $t = Backups::timeFromName($plain);
        if ($t) {
            @touch($dest, $t);
        }
        return $plain;
    }

    public static function delete(string $type, string $name): void
    {
        self::kind() === 's3' ? self::s3Delete($type . '/' . $name) : self::sftpDelete($type . '/' . $name);
    }

    // Tries the settings for real: a small file is sent, listed, read back and deleted. Returns
    // null when it all worked, or what failed, in plain words.
    public static function test(): ?string
    {
        $problem = self::configProblem();
        if ($problem !== null) {
            return $problem;
        }
        $name = 'launchx-check-' . bin2hex(random_bytes(4)) . '.txt';
        $body = 'LaunchX checked it can write here on ' . gmdate('c') . ".\n";
        $local = tempnam(sys_get_temp_dir(), 'lxchk');
        file_put_contents($local, $body);
        $step = 'Sending a test file';
        try {
            self::put($local, 'db/' . $name);
            $step = 'Listing the files there';
            $names = array_column(self::kind() === 's3' ? self::s3List('db/') : self::sftpList('db'), 'name');
            if (!in_array($name, $names, true)) {
                return 'The test file was sent but is not listed there.';
            }
            $step = 'Reading the test file back';
            self::get('db/' . $name, $local);
            if ((string) file_get_contents($local) !== $body) {
                return 'The test file came back different.';
            }
            $step = 'Deleting the test file';
            self::delete('db', $name);
            return null;
        } catch (Throwable $e) {
            return $step . ' failed: ' . $e->getMessage();
        } finally {
            @unlink($local);
        }
    }

    // Keeps the newest keep() copies of a kind there and deletes the rest
    private static function prune(string $type): void
    {
        foreach (array_slice(self::list($type), self::keep($type)) as $old) {
            self::delete($type, $old['name']);
        }
    }

    private static function put(string $file, string $key): void
    {
        self::kind() === 's3' ? self::s3Put($file, $key) : self::sftpPut($file, $key);
    }

    private static function get(string $key, string $to): void
    {
        self::kind() === 's3' ? self::s3Get($key, $to) : self::sftpGet($key, $to);
    }

    // ---- S3-compatible storage --------------------------------------------------------------------

    // The endpoint without a trailing slash, or null when it isn't usable. Empty means Amazon S3 in
    // the region. http:// only for this machine (a local MinIO, the tests).
    public static function s3Endpoint(): ?string
    {
        $ep = rtrim(trim((string) setting('backup_s3_endpoint', '')), '/');
        if ($ep === '') {
            $region = trim((string) setting('backup_s3_region', '')) ?: 'us-east-1';
            return 'https://s3.' . $region . '.amazonaws.com';
        }
        $u = parse_url($ep);
        if (!$u || empty($u['host']) || !in_array($u['scheme'] ?? '', ['https', 'http'], true)) {
            return null;
        }
        if ($u['scheme'] === 'http' && !in_array($u['host'], ['127.0.0.1', 'localhost', '::1'], true)) {
            return null;
        }
        return $ep;
    }

    private static function s3Key(string $key): string
    {
        $folder = trim(str_replace('\\', '/', (string) setting('backup_s3_folder', '')), '/');
        return ($folder !== '' ? $folder . '/' : '') . $key;
    }

    // AWS Signature Version 4 for one request: the signature, the signed header names and the
    // canonical request. $headers are the ones to sign (host and the x-amz-* ones at least).
    public static function sign(string $method, string $uri, array $query, array $headers, string $payloadHash, string $region, string $secret, string $amzDate, string $service = 's3'): array
    {
        ksort($query, SORT_STRING);
        $q = [];
        foreach ($query as $k => $v) {
            $q[] = rawurlencode((string) $k) . '=' . rawurlencode((string) $v);
        }
        $h = [];
        foreach ($headers as $k => $v) {
            $h[strtolower(trim((string) $k))] = preg_replace('/\s+/', ' ', trim((string) $v));
        }
        ksort($h, SORT_STRING);
        $canonHeaders = '';
        foreach ($h as $k => $v) {
            $canonHeaders .= "$k:$v\n";
        }
        $signed = implode(';', array_keys($h));
        $canonical = "$method\n$uri\n" . implode('&', $q) . "\n$canonHeaders\n$signed\n$payloadHash";
        $date = substr($amzDate, 0, 8);
        $scope = "$date/$region/$service/aws4_request";
        $toSign = "AWS4-HMAC-SHA256\n$amzDate\n$scope\n" . hash('sha256', $canonical);
        $k = hash_hmac('sha256', $date, 'AWS4' . $secret, true);
        $k = hash_hmac('sha256', $region, $k, true);
        $k = hash_hmac('sha256', $service, $k, true);
        $k = hash_hmac('sha256', 'aws4_request', $k, true);
        return ['signature' => hash_hmac('sha256', $toSign, $k), 'signed' => $signed, 'canonical' => $canonical, 'scope' => $scope];
    }

    // One signed request. $body is a string, ['file' => path] to send a file, or null; $saveTo
    // writes the answer's body to a file. Returns ['status', 'headers', 'body'].
    private static function s3(string $method, string $key, array $query = [], $body = null, ?string $saveTo = null, array $extra = []): array
    {
        $ep = self::s3Endpoint();
        $u = parse_url($ep);
        $bucket = trim((string) setting('backup_s3_bucket', ''));
        $region = trim((string) setting('backup_s3_region', '')) ?: 'us-east-1';
        // Amazon's own endpoints take the bucket in the host name; the others, and buckets with
        // dots in them (which don't match the certificate that way), take it in the path
        $virtual = str_ends_with($u['host'], '.amazonaws.com') && !str_contains($bucket, '.');
        $host = ($virtual ? $bucket . '.' : '') . $u['host'] . (isset($u['port']) ? ':' . $u['port'] : '');
        $path = rtrim($u['path'] ?? '', '/') . ($virtual ? '' : '/' . rawurlencode($bucket));
        $encKey = implode('/', array_map('rawurlencode', explode('/', $key)));
        $uri = $path . ($key !== '' ? '/' . $encKey : ($virtual ? '/' : ''));
        if ($uri === '') {
            $uri = '/';
        }
        $hash = is_array($body) ? hash_file('sha256', $body['file']) : hash('sha256', (string) $body);
        $amzDate = gmdate('Ymd\THis\Z');
        $headers = ['host' => $host, 'x-amz-content-sha256' => $hash, 'x-amz-date' => $amzDate] + $extra;
        $sig = self::sign($method, $uri, $query, $headers, $hash, $region, (string) setting('backup_s3_secret', ''), $amzDate);
        $auth = 'AWS4-HMAC-SHA256 Credential=' . trim((string) setting('backup_s3_access_key', '')) . '/' . $sig['scope']
            . ', SignedHeaders=' . $sig['signed'] . ', Signature=' . $sig['signature'];
        $qs = [];
        ksort($query, SORT_STRING);
        foreach ($query as $k => $v) {
            $qs[] = rawurlencode((string) $k) . '=' . rawurlencode((string) $v);
        }
        $url = $u['scheme'] . '://' . $host . $uri . ($qs ? '?' . implode('&', $qs) : '');
        $send = ['Authorization: ' . $auth, 'Expect:'];
        foreach ($headers as $k => $v) {
            $send[] = $k . ': ' . $v;
        }
        $ch = curl_init($url);
        $respHeaders = [];
        $opts = [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $send,
            CURLOPT_CONNECTTIMEOUT => 20,
            CURLOPT_LOW_SPEED_LIMIT => 1,
            CURLOPT_LOW_SPEED_TIME => 120,
            CURLOPT_HEADERFUNCTION => function ($ch, $line) use (&$respHeaders) {
                if (str_contains($line, ':')) {
                    [$k, $v] = explode(':', $line, 2);
                    $respHeaders[strtolower(trim($k))] = trim($v);
                }
                return strlen($line);
            },
        ];
        $in = null;
        $out = null;
        if (is_array($body)) {
            $in = fopen($body['file'], 'rb');
            $opts += [CURLOPT_UPLOAD => true, CURLOPT_INFILE => $in, CURLOPT_INFILESIZE => filesize($body['file'])];
        } elseif (($body !== null && $body !== '') || $method === 'POST' || $method === 'PUT') {
            // An empty POST still says Content-Length: 0, which some S3 services insist on
            $opts[CURLOPT_POSTFIELDS] = (string) $body;
        } elseif ($method === 'HEAD') {
            $opts[CURLOPT_NOBODY] = true;
        }
        if ($saveTo !== null) {
            $out = fopen($saveTo, 'wb');
            $opts[CURLOPT_FILE] = $out;
        } else {
            $opts[CURLOPT_RETURNTRANSFER] = true;
        }
        curl_setopt_array($ch, $opts);
        $res = curl_exec($ch);
        $err = curl_error($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        if ($in) {
            fclose($in);
        }
        if ($out) {
            fclose($out);
        }
        if ($res === false) {
            throw new RuntimeException("Couldn't reach $u[host]: $err");
        }
        $text = $saveTo !== null ? ($status >= 300 ? (string) @file_get_contents($saveTo) : '') : (string) $res;
        if ($status >= 300) {
            throw new RuntimeException(self::s3Error($status, $text));
        }
        return ['status' => $status, 'headers' => $respHeaders, 'body' => $text];
    }

    private static function s3Error(int $status, string $xml): string
    {
        $code = self::xmlValue($xml, 'Code');
        $msg = self::xmlValue($xml, 'Message');
        $plain = [
            'InvalidAccessKeyId' => "The storage doesn't know that access key ID.",
            'SignatureDoesNotMatch' => "The secret access key isn't the one for that access key ID.",
            'NoSuchBucket' => "There's no bucket with that name there.",
            'AccessDenied' => "The key isn't allowed to do that in this bucket: it needs to read, write, list and delete.",
            'AuthorizationHeaderMalformed' => 'The region is wrong for this bucket' . ($msg ? " ($msg)" : '') . '.',
            'PermanentRedirect' => 'The bucket is in another region: change the endpoint or the region.',
            'RequestTimeTooSkewed' => "This server's clock is off by too much: set its time.",
        ];
        return $plain[$code] ?? ("The storage answered $status" . ($code ? " $code" : '') . ($msg ? ": $msg" : '') . '.');
    }

    private static function xmlValue(string $xml, string $tag): ?string
    {
        return preg_match('#<' . $tag . '>(.*?)</' . $tag . '>#s', $xml, $m) ? html_entity_decode($m[1], ENT_QUOTES | ENT_XML1, 'UTF-8') : null;
    }

    private static function s3Put(string $file, string $key): void
    {
        $key = self::s3Key($key);
        $size = filesize($file);
        if ($size <= self::$multipartOver) {
            self::s3('PUT', $key, [], ['file' => $file], null, ['content-type' => 'application/octet-stream']);
            return;
        }
        // A big file goes in parts, then S3 puts them together; parts left behind by a failure
        // are thrown away
        $r = self::s3('POST', $key, ['uploads' => ''], null, null, ['content-type' => 'application/octet-stream']);
        $id = self::xmlValue($r['body'], 'UploadId');
        if (!$id) {
            throw new RuntimeException("The storage didn't start the upload.");
        }
        $parts = [];
        $fh = fopen($file, 'rb');
        try {
            $n = 1;
            while (!feof($fh)) {
                $chunk = (string) fread($fh, self::$partSize);
                if ($chunk === '' && $n > 1) {
                    break;
                }
                $pr = self::s3('PUT', $key, ['partNumber' => (string) $n, 'uploadId' => $id], $chunk, null, ['content-type' => 'application/octet-stream']);
                $etag = $pr['headers']['etag'] ?? '';
                if ($etag === '') {
                    throw new RuntimeException("The storage didn't confirm part $n.");
                }
                $parts[$n] = $etag;
                $n++;
            }
            $xml = '<CompleteMultipartUpload>';
            foreach ($parts as $num => $etag) {
                $xml .= '<Part><PartNumber>' . $num . '</PartNumber><ETag>' . htmlspecialchars($etag, ENT_XML1) . '</ETag></Part>';
            }
            $xml .= '</CompleteMultipartUpload>';
            $done = self::s3('POST', $key, ['uploadId' => $id], $xml, null, ['content-type' => 'application/xml']);
            if (str_contains($done['body'], '<Error>')) {
                throw new RuntimeException(self::s3Error(200, $done['body']));
            }
        } catch (Throwable $e) {
            try {
                self::s3('DELETE', $key, ['uploadId' => $id]);
            } catch (Throwable $ignored) {
            }
            throw $e;
        } finally {
            fclose($fh);
        }
    }

    private static function s3Get(string $key, string $to): void
    {
        self::s3('GET', self::s3Key($key), [], null, $to);
    }

    private static function s3Delete(string $key): void
    {
        self::s3('DELETE', self::s3Key($key));
    }

    private static function s3List(string $prefix): array
    {
        $full = self::s3Key($prefix);
        $out = [];
        $token = null;
        do {
            $q = ['list-type' => '2', 'prefix' => $full];
            if ($token !== null) {
                $q['continuation-token'] = $token;
            }
            $r = self::s3('GET', '', $q);
            preg_match_all('#<Contents>(.*?)</Contents>#s', $r['body'], $m);
            foreach ($m[1] as $c) {
                $k = (string) self::xmlValue($c, 'Key');
                $rest = substr($k, strlen($full));
                if ($rest === '' || str_contains($rest, '/')) {
                    continue;
                }
                $out[] = ['name' => $rest, 'size' => (int) self::xmlValue($c, 'Size'), 'time' => strtotime((string) self::xmlValue($c, 'LastModified')) ?: 0];
            }
            $token = self::xmlValue($r['body'], 'IsTruncated') === 'true' ? self::xmlValue($r['body'], 'NextContinuationToken') : null;
        } while ($token !== null && $token !== '');
        return $out;
    }

    // ---- SFTP (curl's own) ------------------------------------------------------------------------

    // The folder: absolute when it starts with /, else in the user's home folder
    private static function sftpDir(): string
    {
        $f = trim(str_replace('\\', '/', (string) setting('backup_sftp_folder', 'launchx-backups')));
        return $f === '' ? '' : (str_starts_with($f, '/') ? rtrim($f, '/') : trim($f, '/'));
    }

    // A path in a URL (home-relative paths start with /~/) and in an SFTP command, where a path
    // without a leading / is relative to the folder the server starts in (home). curl reads /~/
    // only in a command path that isn't quoted, and these are quoted so a space can't split them.
    private static function sftpUrl(string $rel): string
    {
        $dir = self::sftpDir();
        $path = ($dir !== '' ? $dir . '/' : '') . $rel;
        $host = trim((string) setting('backup_sftp_host', ''));
        $port = (int) setting('backup_sftp_port', 22) ?: 22;
        $enc = implode('/', array_map('rawurlencode', explode('/', ltrim($path, '/'))));
        return 'sftp://' . (str_contains($host, ':') ? '[' . $host . ']' : $host) . ':' . $port . (str_starts_with($path, '/') ? '/' : '/~/') . $enc;
    }

    private static function sftpCmdPath(string $rel): string
    {
        $dir = self::sftpDir();
        $path = ($dir !== '' ? $dir . '/' : '') . $rel;
        return '"' . addcslashes($path, '"\\') . '"';
    }

    private static function sftp(string $url, array $opts): string
    {
        $ch = curl_init($url);
        $keyFile = null;
        $base = [
            CURLOPT_USERNAME => trim((string) setting('backup_sftp_user', '')),
            CURLOPT_CONNECTTIMEOUT => 20,
            CURLOPT_LOW_SPEED_LIMIT => 1,
            CURLOPT_LOW_SPEED_TIME => 120,
            CURLOPT_PROTOCOLS => CURLPROTO_SFTP,
        ];
        $pem = trim((string) setting('backup_sftp_private_key', ''));
        $types = 0;
        if ($pem !== '') {
            $keyFile = tempnam(sys_get_temp_dir(), 'lxkey');
            @chmod($keyFile, 0600);
            file_put_contents($keyFile, $pem . "\n");
            $base[CURLOPT_SSH_PRIVATE_KEYFILE] = $keyFile;
            $base[CURLOPT_SSH_PUBLIC_KEYFILE] = '';
            $types |= CURLSSH_AUTH_PUBLICKEY;
        }
        $pass = (string) setting('backup_sftp_password', '');
        if ($pass !== '') {
            $base[CURLOPT_PASSWORD] = $pass;
            $types |= CURLSSH_AUTH_PASSWORD | CURLSSH_AUTH_KEYBOARD;
        }
        $base[CURLOPT_SSH_AUTH_TYPES] = $types;
        $fp = trim((string) setting('backup_sftp_fingerprint', ''));
        if ($fp !== '') {
            $base[CURLOPT_SSH_HOST_PUBLIC_KEY_SHA256] = rtrim(preg_replace('/^SHA256:/i', '', $fp), '=');
        }
        curl_setopt_array($ch, $opts + $base);
        $res = curl_exec($ch);
        $errno = curl_errno($ch);
        $err = curl_error($ch);
        curl_close($ch);
        if ($keyFile !== null) {
            @unlink($keyFile);
        }
        if ($res === false || $errno !== 0) {
            throw new RuntimeException(self::sftpError($errno, $err));
        }
        return is_string($res) ? $res : '';
    }

    private static function sftpError(int $errno, string $err): string
    {
        $plain = [
            6 => "The server's name doesn't resolve: check the server.",
            7 => "Couldn't connect to the server: check the server and the port.",
            28 => "The server didn't answer in time.",
            51 => "The server's host key doesn't match the fingerprint: it may not be your server.",
            60 => "The server's host key doesn't match the fingerprint: it may not be your server.",
            67 => "The server didn't accept the user name with that password or key.",
            78 => "That file or folder isn't there.",
            79 => 'The server refused it: ' . $err,
            9 => "The user can't write in that folder.",
        ];
        return $plain[$errno] ?? ('SFTP: ' . $err);
    }

    private static function sftpPut(string $file, string $rel): void
    {
        // Sent under a temporary name and renamed when complete, so a copy cut short is never listed
        $dir = dirname($rel);
        $tmpRel = $dir . '/.' . basename($rel) . '.part';
        $in = fopen($file, 'rb');
        try {
            self::sftp(self::sftpUrl($tmpRel), [
                CURLOPT_UPLOAD => true,
                CURLOPT_INFILE => $in,
                CURLOPT_INFILESIZE => filesize($file),
                CURLOPT_FTP_CREATE_MISSING_DIRS => CURLFTP_CREATE_DIR,
                CURLOPT_POSTQUOTE => ['rename ' . self::sftpCmdPath($tmpRel) . ' ' . self::sftpCmdPath($rel)],
                CURLOPT_RETURNTRANSFER => true,
            ]);
        } finally {
            fclose($in);
        }
    }

    private static function sftpGet(string $rel, string $to): void
    {
        $out = fopen($to, 'wb');
        try {
            self::sftp(self::sftpUrl($rel), [CURLOPT_FILE => $out]);
        } finally {
            fclose($out);
        }
    }

    private static function sftpDelete(string $rel): void
    {
        self::sftp(self::sftpUrl(dirname($rel) . '/'), [CURLOPT_NOBODY => true, CURLOPT_QUOTE => ['rm ' . self::sftpCmdPath($rel)], CURLOPT_RETURNTRANSFER => true]);
    }

    // The files in {folder}/{type}/ (none when the folder isn't there yet)
    private static function sftpList(string $type): array
    {
        try {
            $raw = self::sftp(self::sftpUrl($type . '/'), [CURLOPT_RETURNTRANSFER => true]);
        } catch (RuntimeException $e) {
            if (str_contains($e->getMessage(), "isn't there")) {
                return [];
            }
            throw $e;
        }
        $out = [];
        foreach (preg_split('/\r?\n/', $raw) as $line) {
            // -rw-r--r--    1 user  group   12345 Dec  3 10:00 name
            if (preg_match('/^-\S*\s+\d+\s+\S+\s+\S+\s+(\d+)\s+(\w{3}\s+\d+\s+[\d:]+)\s+(.+)$/', $line, $m)) {
                $out[] = ['name' => $m[3], 'size' => (int) $m[1], 'time' => strtotime($m[2]) ?: 0];
            }
        }
        return $out;
    }
}
