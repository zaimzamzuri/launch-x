<?php
// Sends one email in the background: started by send_mail_bg() with the path of a job file in
// tmp/ that holds the message. Command line only.

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../config.php';
require __DIR__ . '/../database.php';
require __DIR__ . '/../helpers.php';

$job = (string) ($argv[1] ?? '');
// Only a job file send_mail_bg() made: tmp/mail_<24 hex>.json
if (!preg_match('/^mail_[a-f0-9]{24}\.json$/', basename($job)) || realpath(dirname($job)) !== realpath(ROOT_PATH . '/tmp') || !is_file($job)) {
    exit(1);
}
$mail = json_decode((string) file_get_contents($job), true);
@unlink($job);
if (!is_array($mail) || empty($mail['to'])) {
    exit(1);
}

$sent = send_mail($mail['to'], (string) ($mail['subject'] ?? ''), (string) ($mail['body'] ?? ''), [], [], $mail['template'] ?? null);
exit($sent === true ? 0 : 1);
