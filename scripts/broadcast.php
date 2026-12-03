<?php
// Sends the queued broadcast emails in the background, at the rate set under Admin > Broadcast.
// Started by Broadcasts::kick() when a broadcast goes out, and by the cron job while emails wait.
// Runs for up to 55 minutes, then stops (the next cron run starts it again). Command line only;
// only one runs at a time (a lock file), so no email goes twice.

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

// The site's address, from the request that started it (for the links in the emails); config.php's
// APP_URL wins when set
$base = (string) ($argv[1] ?? '');
if (preg_match('#^(https?)://((?:[a-z0-9.-]+|\[[0-9a-f:.]+\])(?::[0-9]{1,5})?)$#i', $base, $m)) {
    $_SERVER['HTTP_HOST'] = $m[2];
    if (strtolower($m[1]) === 'https') {
        $_SERVER['HTTPS'] = 'on';
    }
}

require __DIR__ . '/../config.php';
require __DIR__ . '/../database.php';
require __DIR__ . '/../helpers.php';
require __DIR__ . '/../models/BaseModel.php';
require __DIR__ . '/../models/User.php';
require __DIR__ . '/../services/Webhooks.php';
require __DIR__ . '/../services/Teams.php';
require __DIR__ . '/../services/Broadcasts.php';

set_time_limit(0);
ignore_user_abort(true);
Broadcasts::work(55 * 60);
exit(0);
