<?php

define('ROOT_PATH', __DIR__);

// Your site's public address, for example 'https://app.example.com' (no trailing slash).
// Set it on every real server: links in emails (password reset, email verification) and the
// callback addresses for sign-in providers are built from it. When it is empty the address is
// taken from the request, which is only safe for local development.
define('APP_URL', '');

if (APP_URL !== '') {
    define('BASE_URL', rtrim(APP_URL, '/'));
} else {
    $protocol = (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https') || (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') ? "https" : "http";
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    if (!preg_match('/^([a-z0-9.-]+|\[[0-9a-f:.]+\])(:[0-9]{1,5})?$/i', $host)) {
        $host = 'localhost';
    }
    define('BASE_URL', $protocol . "://" . $host);
}

define('DB_HOST', 'localhost');
define('DB_NAME', 'launchx');
define('DB_USER', 'root');
define('DB_PASS', '');
// define('DB_PORT', 3306); // only when the database isn't on the usual port

// The admin File Manager and SQLite Explorer can change any file or database of this site, which is
// the same as running any code on the server. They stay off unless you turn them on here (the admin
// panel can't), and an admin types their password again before using them.
define('ADMIN_FILE_TOOLS', false);

// A secret for the /run-cron address your scheduler calls every hour, so only it can run the jobs
// (Admin > Cron Job Logs shows the full address to use). Make one with:
//   php -r "echo bin2hex(random_bytes(16)), PHP_EOL;"
// When empty, anyone who finds the address can make the jobs run.
define('CRON_SECRET', '');

// The command-line PHP, for email and backups that run in the background. Found by itself on most
// servers; set the full path here if they don't run (for example '/usr/bin/php8.3').
define('PHP_CLI_PATH', '');

define('REMEMBER_COOKIE', 'remember_token');
define('REMEMBER_EXPIRE', 60 * 60 * 24 * 30);
