<?php

// Make an admin account from the command line (the first one after installing, or another later).
//
//   php create-admin.php
//   php create-admin.php --name="Jane Doe" --email=jane@example.com --password='a long password'
//
// Asks for anything not given. If the email already has an account, that account becomes an admin
// and, when --password is given, gets that password.

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/config.php';
require __DIR__ . '/database.php';

$opts = getopt('', ['name:', 'email:', 'password:']);

function ask($label, $hidden = false)
{
    echo $label . ': ';
    $silent = $hidden && DIRECTORY_SEPARATOR === '/' && @shell_exec('stty -g 2>/dev/null');
    if ($silent) {
        shell_exec('stty -echo');
    }
    $line = fgets(STDIN);
    if ($silent) {
        shell_exec('stty echo');
        echo "\n";
    }
    return trim((string) $line);
}

$email = strtolower(trim((string) ($opts['email'] ?? '')));
while (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 100) {
    if ($email !== '') {
        fwrite(STDERR, "That doesn't look like an email address.\n");
    }
    $email = strtolower(ask('Email'));
}

$pdo = db();
$stmt = $pdo->prepare("SELECT id, name FROM users WHERE email = ?");
$stmt->execute([$email]);
$existing = $stmt->fetch(PDO::FETCH_ASSOC);

$name = trim((string) ($opts['name'] ?? ''));
if ($name === '' && !$existing) {
    while ($name === '') {
        $name = ask('Name');
    }
}

$password = (string) ($opts['password'] ?? '');
if ($password === '' && !$existing) {
    while (strlen($password) < 8) {
        $password = ask('Password (at least 8 characters)', true);
    }
} elseif ($password !== '' && strlen($password) < 8) {
    fwrite(STDERR, "The password must be at least 8 characters.\n");
    exit(1);
}

if ($existing) {
    $pdo->prepare("UPDATE users SET role = 'Admin', email_verified_at = COALESCE(email_verified_at, NOW()) WHERE id = ?")->execute([$existing['id']]);
    if ($password !== '') {
        $pdo->prepare("UPDATE users SET password = ? WHERE id = ?")->execute([password_hash($password, PASSWORD_DEFAULT), $existing['id']]);
        $pdo->prepare("DELETE FROM remember_tokens WHERE user_id = ?")->execute([$existing['id']]);
    }
    if ($name !== '') {
        $pdo->prepare("UPDATE users SET name = ? WHERE id = ?")->execute([mb_substr($name, 0, 100), $existing['id']]);
    }
    echo "$email is now an admin.\n";
    exit(0);
}

$pdo->prepare("INSERT INTO users (name, email, password, role, email_verified_at) VALUES (?, ?, ?, 'Admin', NOW())")
    ->execute([mb_substr($name, 0, 100), $email, password_hash($password, PASSWORD_DEFAULT)]);
echo "Admin account made for $email. Sign in at " . (defined('APP_URL') && APP_URL !== '' ? rtrim(APP_URL, '/') : 'your site') . "/login\n";
