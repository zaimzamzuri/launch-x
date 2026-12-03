<?php

// A stand-in for every sign-in provider, for the automated tests only. Never deploy it.
// Run it with PHP's built-in server:  php -S 127.0.0.1:8092 tests/fake-idp.php
// and point the app at it with  define('SSO_TEST_BASE', 'http://127.0.0.1:8092');  in config.php.
//
// It imitates the parts of Google, GitHub, Microsoft, Apple, Facebook and a generic OpenID Connect
// provider that the app uses, and checks what the app sends (client credentials, redirect URI, PKCE,
// Apple's signed client secret). The tests tell it who signs in next with POST /_control/identity.

// Only under PHP's built-in server, never on a real web server.
if (PHP_SAPI !== 'cli-server') {
    http_response_code(404);
    exit;
}

$stateFile = sys_get_temp_dir() . '/lx-fake-idp.json';
$base = 'http://' . $_SERVER['HTTP_HOST'];

function load_state($file)
{
    $s = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
    return is_array($s) ? $s + ['clients' => [], 'identity' => [], 'codes' => [], 'tokens' => [], 'log' => []] : ['clients' => [], 'identity' => [], 'codes' => [], 'tokens' => [], 'log' => []];
}

function save_state($file, $s)
{
    file_put_contents($file, json_encode($s), LOCK_EX);
}

function json_out($data, $code = 200)
{
    http_response_code($code);
    header('Content-Type: application/json');
    echo json_encode($data);
    exit;
}

function b64url($bytes)
{
    return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
}

function b64url_decode($s)
{
    return base64_decode(strtr($s, '-_', '+/') . str_repeat('=', (4 - strlen($s) % 4) % 4));
}

// JWT r||s (64 bytes) to the DER form openssl_verify wants.
function raw_to_der($raw)
{
    $out = '';
    foreach ([substr($raw, 0, 32), substr($raw, 32, 32)] as $int) {
        $int = ltrim($int, "\x00");
        if ($int === '' || ord($int[0]) & 0x80) {
            $int = "\x00" . $int;
        }
        $out .= "\x02" . chr(strlen($int)) . $int;
    }
    return "\x30" . chr(strlen($out)) . $out;
}

$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$method = $_SERVER['REQUEST_METHOD'];
$s = load_state($stateFile);

// ---- Control (used by tests/run.php) ----------------------------------------------------------
if ($path === '/_control/reset') {
    save_state($stateFile, ['clients' => [], 'identity' => [], 'codes' => [], 'tokens' => [], 'log' => []]);
    json_out(['ok' => true]);
}
if ($path === '/_control/clients' && $method === 'POST') {
    $s['clients'] = json_decode(file_get_contents('php://input'), true) ?: [];
    save_state($stateFile, $s);
    json_out(['ok' => true]);
}
if ($path === '/_control/identity' && $method === 'POST') {
    $in = json_decode(file_get_contents('php://input'), true) ?: [];
    $s['identity'][$in['provider']] = $in;
    save_state($stateFile, $s);
    json_out(['ok' => true]);
}
if ($path === '/_control/log') {
    json_out($s['log']);
}

// ---- A webhook receiver: POST /hooks records what LaunchX sends and answers with the status set by
// POST /_control/hooks {"status": 500} (which also forgets what came); GET /_control/hooks lists it all.
$hooksFile = sys_get_temp_dir() . '/lx-fake-hooks.json';
if ($path === '/hooks' && $method === 'POST') {
    $h = is_file($hooksFile) ? json_decode((string) file_get_contents($hooksFile), true) : null;
    $h = is_array($h) ? $h : ['status' => 200, 'got' => []];
    $h['got'][] = [
        'event' => $_SERVER['HTTP_X_LAUNCHX_EVENT'] ?? '',
        'delivery' => $_SERVER['HTTP_X_LAUNCHX_DELIVERY'] ?? '',
        'signature' => $_SERVER['HTTP_X_LAUNCHX_SIGNATURE'] ?? '',
        'body' => file_get_contents('php://input'),
    ];
    file_put_contents($hooksFile, json_encode($h), LOCK_EX);
    http_response_code((int) $h['status']);
    echo $h['status'] < 300 ? 'thanks' : 'not now';
    exit;
}
if ($path === '/_control/hooks') {
    if ($method === 'POST') {
        $in = json_decode((string) file_get_contents('php://input'), true) ?: [];
        file_put_contents($hooksFile, json_encode(['status' => (int) ($in['status'] ?? 200), 'got' => []]), LOCK_EX);
        json_out(['ok' => true]);
    }
    json_out(is_file($hooksFile) ? json_decode((string) file_get_contents($hooksFile), true) : ['status' => 200, 'got' => []]);
}

// ---- "Example Pay", the made-up payment service of payments/examples/ExampleGateway.php -----------
// The tests set its API key with POST /_control/pay {"secret_key": ...}, read its checkouts with
// GET /_control/pay/checkouts, and decide how one ends with POST /_control/pay/set
// {"id": ..., "status": "paid", "amount"?: ..., "currency"?: ...}.
if (str_starts_with($path, '/pay/') || str_starts_with($path, '/_control/pay')) {
    $pay = $s['pay'] ?? ['secret_key' => '', 'checkouts' => []];
    $in = json_decode((string) file_get_contents('php://input'), true);
    $in = is_array($in) ? $in : [];
    if ($path === '/_control/pay' && $method === 'POST') {
        $s['pay'] = ['secret_key' => (string) ($in['secret_key'] ?? ''), 'checkouts' => []];
        save_state($stateFile, $s);
        json_out(['ok' => true]);
    }
    if ($path === '/_control/pay/checkouts') {
        json_out($pay['checkouts']);
    }
    if ($path === '/_control/pay/set' && $method === 'POST') {
        $id = (string) ($in['id'] ?? '');
        if (!isset($pay['checkouts'][$id])) {
            json_out(['error' => 'no such checkout'], 404);
        }
        foreach (['status', 'amount', 'currency'] as $k) {
            if (array_key_exists($k, $in)) {
                $pay['checkouts'][$id][$k] = $in[$k];
            }
        }
        $s['pay'] = $pay;
        save_state($stateFile, $s);
        json_out($pay['checkouts'][$id]);
    }
    if ($pay['secret_key'] === '' || ($_SERVER['HTTP_AUTHORIZATION'] ?? '') !== 'Bearer ' . $pay['secret_key']) {
        json_out(['error' => ['message' => 'Invalid API key']], 401);
    }
    if ($path === '/pay/v1/checkouts' && $method === 'POST') {
        foreach (['amount', 'currency', 'reference', 'success_url', 'cancel_url', 'notify_url'] as $k) {
            if (!isset($in[$k])) {
                json_out(['error' => ['message' => "$k is required"]], 400);
            }
        }
        if (!is_int($in['amount']) || $in['amount'] <= 0) {
            json_out(['error' => ['message' => 'amount must be a whole number of minor units']], 400);
        }
        $id = 'chk_' . bin2hex(random_bytes(8));
        $pay['checkouts'][$id] = ['id' => $id, 'status' => 'open', 'url' => "$base/pay/checkout/$id"] + $in;
        $s['pay'] = $pay;
        save_state($stateFile, $s);
        json_out(['id' => $id, 'url' => "$base/pay/checkout/$id", 'status' => 'open'], 201);
    }
    if ($method === 'GET' && preg_match('#^/pay/v1/checkouts/(chk_[a-f0-9]+)$#', $path, $mm)) {
        if (!isset($pay['checkouts'][$mm[1]])) {
            json_out(['error' => ['message' => 'No such checkout']], 404);
        }
        json_out($pay['checkouts'][$mm[1]]);
    }
    json_out(['error' => 'not_found'], 404);
}

// ---- S3-compatible storage: the parts LaunchX uses for offsite backup copies ------------------
// Path-style, under /s3/{bucket}/{key}. Every request's AWS Signature Version 4 is worked out
// again here from what arrived and checked, with the payload's hash. The tests set it up with
// POST /_control/s3 {"key", "secret", "region", "bucket", "page": keys per list page}, make a
// method fail with POST /_control/s3/set {"fail": ["PUT"]}, and read the objects and requests
// with GET /_control/s3. Objects are kept in files, so big uploads stay out of the state.
if (str_starts_with($path, '/s3/') || $path === '/s3' || str_starts_with($path, '/_control/s3')) {
    $st = ($s['s3'] ?? []) + ['key' => '', 'secret' => '', 'region' => 'us-east-1', 'bucket' => '', 'page' => 1000, 'fail' => [], 'requests' => []];
    $dir = sys_get_temp_dir() . '/lx-fake-s3';
    $in = json_decode((string) file_get_contents('php://input'), true);
    $keepS3 = function () use (&$s, &$st, $stateFile) {
        $s['s3'] = $st;
        save_state($stateFile, $s);
    };
    $wipe = function ($d) use (&$wipe) {
        foreach (glob($d . '/{,.}[!.]*', GLOB_BRACE) ?: [] as $f) {
            is_dir($f) ? $wipe($f) : unlink($f);
        }
        @rmdir($d);
    };
    $objects = function () use ($dir, &$st) {
        $root = $dir . '/' . $st['bucket'];
        $out = [];
        if (is_dir($root)) {
            $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
            foreach ($it as $f) {
                $out[substr($f->getPathname(), strlen($root) + 1)] = ['size' => $f->getSize(), 'time' => $f->getMTime()];
            }
        }
        ksort($out, SORT_STRING);
        return $out;
    };
    if ($path === '/_control/s3' && $method === 'POST') {
        $wipe($dir);
        $st = ['key' => (string) ($in['key'] ?? ''), 'secret' => (string) ($in['secret'] ?? ''), 'region' => (string) ($in['region'] ?? 'us-east-1'),
            'bucket' => (string) ($in['bucket'] ?? ''), 'page' => (int) ($in['page'] ?? 1000), 'fail' => [], 'requests' => []];
        $keepS3();
        json_out(['ok' => true]);
    }
    if ($path === '/_control/s3/set' && $method === 'POST') {
        foreach (['fail', 'page'] as $k) {
            if (array_key_exists($k, (array) $in)) {
                $st[$k] = $in[$k];
            }
        }
        $keepS3();
        json_out(['ok' => true]);
    }
    if ($path === '/_control/s3') {
        json_out(['objects' => $objects(), 'requests' => $st['requests']]);
    }

    $xml = function ($code, $body) {
        http_response_code($code);
        header('Content-Type: application/xml');
        echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . $body;
        exit;
    };
    $fail = fn($code, $c, $m) => $xml($code, '<Error><Code>' . $c . '</Code><Message>' . htmlspecialchars($m, ENT_XML1) . '</Message></Error>');
    $H = array_change_key_case(function_exists('getallheaders') ? getallheaders() : [], CASE_LOWER);
    $body = (string) file_get_contents('php://input');

    // The signature, worked out again from the request as it arrived
    if (!preg_match('#^AWS4-HMAC-SHA256 Credential=([^/]+)/(\d{8})/([^/]+)/s3/aws4_request, ?SignedHeaders=([a-z0-9;-]+), ?Signature=([0-9a-f]{64})$#', $H['authorization'] ?? '', $am)) {
        $fail(403, 'AccessDenied', 'The request is not signed with AWS Signature Version 4');
    }
    if ($am[1] !== $st['key']) {
        $fail(403, 'InvalidAccessKeyId', 'The AWS Access Key Id you provided does not exist in our records.');
    }
    if ($am[3] !== $st['region']) {
        $fail(400, 'AuthorizationHeaderMalformed', "the region '$am[3]' is wrong; expecting '{$st['region']}'");
    }
    $signedNames = explode(';', $am[4]);
    foreach (['host', 'x-amz-content-sha256', 'x-amz-date'] as $need) {
        if (!in_array($need, $signedNames, true)) {
            $fail(403, 'AccessDenied', "$need must be signed");
        }
    }
    $amzDate = (string) ($H['x-amz-date'] ?? '');
    $when = DateTime::createFromFormat('Ymd\THis\Z', $amzDate, new DateTimeZone('UTC'));
    if (!$when || abs($when->getTimestamp() - time()) > 900 || substr($amzDate, 0, 8) !== $am[2]) {
        $fail(403, 'RequestTimeTooSkewed', 'The difference between the request time and the current time is too large.');
    }
    $payload = (string) ($H['x-amz-content-sha256'] ?? '');
    if ($payload !== hash('sha256', $body)) {
        $fail(400, 'XAmzContentSHA256Mismatch', 'The provided x-amz-content-sha256 header does not match what was computed.');
    }
    $rawPath = explode('?', $_SERVER['REQUEST_URI'], 2)[0];
    $pairs = [];
    $qs = (string) ($_SERVER['QUERY_STRING'] ?? '');
    foreach ($qs === '' ? [] : explode('&', $qs) as $p) {
        [$k, $v] = array_pad(explode('=', $p, 2), 2, '');
        $pairs[] = [rawurlencode(rawurldecode($k)), rawurlencode(rawurldecode($v))];
    }
    sort($pairs);
    $canonHeaders = '';
    foreach ($signedNames as $h) {
        $canonHeaders .= $h . ':' . trim(preg_replace('/\s+/', ' ', (string) ($H[$h] ?? ''))) . "\n";
    }
    $canonical = "$method\n$rawPath\n" . implode('&', array_map(fn($p) => $p[0] . '=' . $p[1], $pairs)) . "\n$canonHeaders\n$am[4]\n$payload";
    $toSign = "AWS4-HMAC-SHA256\n$amzDate\n$am[2]/$am[3]/s3/aws4_request\n" . hash('sha256', $canonical);
    $sk = hash_hmac('sha256', $am[2], 'AWS4' . $st['secret'], true);
    foreach ([$am[3], 's3', 'aws4_request'] as $part) {
        $sk = hash_hmac('sha256', $part, $sk, true);
    }
    if (!hash_equals(hash_hmac('sha256', $toSign, $sk), $am[5])) {
        $fail(403, 'SignatureDoesNotMatch', 'The request signature we calculated does not match the signature you provided.');
    }

    [$bucket, $rawKey] = array_pad(explode('/', substr($rawPath, 4), 2), 2, '');
    $bucket = rawurldecode($bucket);
    $key = rawurldecode($rawKey);
    parse_str($qs, $qq);
    $st['requests'][] = ['method' => $method, 'key' => $key, 'query' => array_keys($qq), 'bytes' => strlen($body)];
    $st['requests'] = array_slice($st['requests'], -300);
    $keepS3();
    if ($bucket !== $st['bucket']) {
        $fail(404, 'NoSuchBucket', 'The specified bucket does not exist');
    }
    if (in_array($method, (array) $st['fail'], true)) {
        $fail(500, 'InternalError', 'We encountered an internal error. Please try again.');
    }
    if (str_contains('/' . $key . '/', '/../')) {
        $fail(400, 'InvalidArgument', 'No dots, please');
    }
    $file = $dir . '/' . $bucket . '/' . $key;
    $uploads = $dir . '/.uploads';

    if ($key === '' && $method === 'GET') {
        if (($qq['list-type'] ?? '') !== '2') {
            $fail(400, 'InvalidArgument', 'LaunchX should list with list-type=2');
        }
        $prefix = (string) ($qq['prefix'] ?? '');
        $all = array_filter($objects(), fn($k) => str_starts_with($k, $prefix), ARRAY_FILTER_USE_KEY);
        $after = isset($qq['continuation-token']) ? base64_decode($qq['continuation-token']) : null;
        if ($after !== null) {
            $all = array_filter($all, fn($k) => strcmp($k, $after) > 0, ARRAY_FILTER_USE_KEY);
        }
        $page = array_slice($all, 0, max(1, (int) $st['page']), true);
        $more = count($all) > count($page);
        $out = '<ListBucketResult><Name>' . htmlspecialchars($bucket, ENT_XML1) . '</Name><Prefix>' . htmlspecialchars($prefix, ENT_XML1) . '</Prefix><KeyCount>' . count($page) . '</KeyCount>';
        foreach ($page as $k => $o) {
            $out .= '<Contents><Key>' . htmlspecialchars($k, ENT_XML1) . '</Key><LastModified>' . gmdate('Y-m-d\TH:i:s.000\Z', $o['time']) . '</LastModified><Size>' . $o['size'] . '</Size><StorageClass>STANDARD</StorageClass></Contents>';
        }
        $out .= '<IsTruncated>' . ($more ? 'true' : 'false') . '</IsTruncated>';
        if ($more) {
            $out .= '<NextContinuationToken>' . base64_encode((string) array_key_last($page)) . '</NextContinuationToken>';
        }
        $xml(200, $out . '</ListBucketResult>');
    }
    if ($key === '') {
        $fail(405, 'MethodNotAllowed', 'Not on the bucket');
    }
    if ($method === 'POST' && array_key_exists('uploads', $qq)) {
        $id = bin2hex(random_bytes(8));
        @mkdir($uploads . '/' . $id, 0777, true);
        file_put_contents($uploads . '/' . $id . '/.key', $key);
        $xml(200, '<InitiateMultipartUploadResult><Bucket>' . htmlspecialchars($bucket, ENT_XML1) . '</Bucket><Key>' . htmlspecialchars($key, ENT_XML1) . '</Key><UploadId>' . $id . '</UploadId></InitiateMultipartUploadResult>');
    }
    if (isset($qq['uploadId'])) {
        $up = $uploads . '/' . preg_replace('/[^a-f0-9]/', '', (string) $qq['uploadId']);
        if (!is_dir($up) || (string) @file_get_contents($up . '/.key') !== $key) {
            $fail(404, 'NoSuchUpload', 'The specified upload does not exist.');
        }
        if ($method === 'PUT') {
            $n = (int) ($qq['partNumber'] ?? 0);
            if ($n < 1 || $n > 10000) {
                $fail(400, 'InvalidArgument', 'Part number must be an integer between 1 and 10000');
            }
            file_put_contents($up . '/' . $n, $body);
            header('ETag: "' . md5($body) . '"');
            http_response_code(200);
            exit;
        }
        if ($method === 'DELETE') {
            $wipe($up);
            http_response_code(204);
            exit;
        }
        if ($method === 'POST') {
            preg_match_all('#<Part><PartNumber>(\d+)</PartNumber><ETag>(.*?)</ETag></Part>#', $body, $pm, PREG_SET_ORDER);
            if (!$pm) {
                $fail(400, 'MalformedXML', 'The XML you provided was not well-formed');
            }
            $data = '';
            $last = 0;
            foreach ($pm as [$all, $n, $etag]) {
                $etag = html_entity_decode($etag, ENT_QUOTES | ENT_XML1);
                if ((int) $n <= $last || !is_file($up . '/' . $n) || $etag !== '"' . md5_file($up . '/' . $n) . '"') {
                    $fail(400, 'InvalidPart', 'One or more of the specified parts could not be found or the ETag did not match.');
                }
                $last = (int) $n;
                $data .= file_get_contents($up . '/' . $n);
            }
            @mkdir(dirname($file), 0777, true);
            file_put_contents($file, $data);
            $wipe($up);
            $xml(200, '<CompleteMultipartUploadResult><Bucket>' . htmlspecialchars($bucket, ENT_XML1) . '</Bucket><Key>' . htmlspecialchars($key, ENT_XML1) . '</Key><ETag>"' . md5($data) . '-' . count($pm) . '"</ETag></CompleteMultipartUploadResult>');
        }
    }
    if ($method === 'PUT') {
        @mkdir(dirname($file), 0777, true);
        file_put_contents($file, $body);
        header('ETag: "' . md5($body) . '"');
        http_response_code(200);
        exit;
    }
    if ($method === 'GET') {
        if (!is_file($file)) {
            $fail(404, 'NoSuchKey', 'The specified key does not exist.');
        }
        header('Content-Type: application/octet-stream');
        header('Content-Length: ' . filesize($file));
        readfile($file);
        exit;
    }
    if ($method === 'DELETE') {
        @unlink($file);
        http_response_code(204);
        exit;
    }
    $fail(405, 'MethodNotAllowed', 'The specified method is not allowed against this resource.');
}

// ---- Stripe's API: the parts LaunchX uses to move a subscription to another price ------------------
// (StripeService calls SSO_TEST_BASE/stripe on a test install.) The tests set it up with POST
// /_control/stripe {"key": "sk_test_...", "prices": {"price_a": 2000}, "subscriptions": {"sub_x":
// {"customer": "cus_x", "price": "price_a", "start": unix, "end": unix}}}, make the next switch's
// payment fail with POST /_control/stripe/set {"decline": true}, and read what was asked with
// GET /_control/stripe. A switch is prorated the way Stripe does it: the unused part of the old price
// taken off the new price for the rest of the period.
if (str_starts_with($path, '/stripe/') || str_starts_with($path, '/_control/stripe')) {
    $st = $s['stripe'] ?? ['key' => '', 'prices' => [], 'subs' => [], 'decline' => false, 'requests' => []];
    $in = json_decode((string) file_get_contents('php://input'), true);
    $in = is_array($in) ? $in : [];
    $keep = function () use (&$s, &$st, $stateFile) {
        $s['stripe'] = $st;
        save_state($stateFile, $s);
    };
    $fail = fn($msg, $code = 400) => json_out(['error' => ['type' => 'invalid_request_error', 'message' => $msg]], $code);
    if ($path === '/_control/stripe' && $method === 'POST') {
        $subs = [];
        foreach ($in['subscriptions'] ?? [] as $id => $sub) {
            $subs[$id] = $sub + ['item' => 'si_' . substr(md5($id), 0, 12), 'status' => 'active', 'currency' => 'usd', 'pending_update' => null];
        }
        $st = ['key' => (string) ($in['key'] ?? ''), 'prices' => $in['prices'] ?? [], 'subs' => $subs, 'decline' => false, 'requests' => []];
        $keep();
        json_out(['ok' => true]);
    }
    if ($path === '/_control/stripe/set' && $method === 'POST') {
        if (array_key_exists('decline', $in)) {
            $st['decline'] = (bool) $in['decline'];
        }
        foreach ($in['subscriptions'] ?? [] as $id => $changes) {
            $st['subs'][$id] = $changes + ($st['subs'][$id] ?? []);
        }
        $keep();
        json_out(['ok' => true]);
    }
    if ($path === '/_control/stripe') {
        json_out($st);
    }
    // The secret key comes as HTTP Basic, the way Stripe takes it
    $basic = ($_SERVER['HTTP_AUTHORIZATION'] ?? '') === 'Basic ' . base64_encode($st['key'] . ':') || (($_SERVER['PHP_AUTH_USER'] ?? null) === $st['key'] && ($_SERVER['PHP_AUTH_PW'] ?? '') === '');
    if ($st['key'] === '' || !$basic) {
        $fail('Invalid API Key provided', 401);
    }
    $st['requests'][] = ['method' => $method, 'path' => $path, 'params' => $method === 'POST' ? $_POST : $_GET];
    $keep();

    $subObj = function (string $id, array $sub) use (&$st) {
        $price = ['id' => $sub['price'], 'object' => 'price', 'unit_amount' => (int) ($st['prices'][$sub['price']] ?? 0), 'currency' => $sub['currency']];
        return ['id' => $id, 'object' => 'subscription', 'customer' => $sub['customer'], 'status' => $sub['status'], 'currency' => $sub['currency'],
            'cancel_at_period_end' => false, 'current_period_start' => $sub['start'], 'current_period_end' => $sub['end'],
            'items' => ['object' => 'list', 'data' => [['id' => $sub['item'], 'object' => 'subscription_item', 'price' => $price,
                'current_period_start' => $sub['start'], 'current_period_end' => $sub['end']]]],
            'pending_update' => $sub['pending_update']];
    };
    // The invoice for moving $sub to $price at $when: the unused part of the old price taken off the
    // new price for the rest of the period
    $invoiceFor = function (array $sub, string $price, int $when, string $status) use (&$st) {
        $span = max(1, $sub['end'] - $sub['start']);
        $left = max(0, min($span, $sub['end'] - $when)) / $span;
        $credit = (int) round(($st['prices'][$sub['price']] ?? 0) * $left);
        $charge = (int) round(($st['prices'][$price] ?? 0) * $left);
        $id = 'in_' . bin2hex(random_bytes(6));
        return ['id' => $id, 'object' => 'invoice', 'status' => $status, 'currency' => $sub['currency'], 'customer' => $sub['customer'],
            'billing_reason' => 'subscription_update', 'amount_due' => max(0, $charge - $credit),
            'amount_paid' => $status === 'paid' ? max(0, $charge - $credit) : 0,
            'hosted_invoice_url' => "https://invoice.stripe.test/i/$id",
            'lines' => ['object' => 'list', 'data' => [
                ['amount' => -$credit, 'proration' => true, 'price' => ['id' => $sub['price']], 'period' => ['start' => $when, 'end' => $sub['end']]],
                ['amount' => $charge, 'proration' => true, 'price' => ['id' => $price], 'period' => ['start' => $when, 'end' => $sub['end']]],
            ]]];
    };
    // What a switch asks for: the subscription's own item, a price that exists, and Stripe's
    // proration with the payment taken now (or nothing changed)
    $checkSwitch = function (array $sub, array $item, string $proration) use (&$st, $fail) {
        if (($item['id'] ?? '') !== $sub['item']) {
            $fail('No such subscription item');
        }
        if (empty($item['price']) || !isset($st['prices'][$item['price']])) {
            $fail('No such price');
        }
        if ($proration !== 'always_invoice') {
            $fail('LaunchX should ask for proration_behavior=always_invoice');
        }
    };

    if (preg_match('#^/stripe/v1/subscriptions/(sub_[A-Za-z0-9_]+)$#', $path, $mm)) {
        if (!isset($st['subs'][$mm[1]])) {
            $fail('No such subscription', 404);
        }
        $sub = $st['subs'][$mm[1]];
        if ($method === 'GET') {
            json_out($subObj($mm[1], $sub));
        }
        $item = $_POST['items'][0] ?? [];
        $checkSwitch($sub, $item, (string) ($_POST['proration_behavior'] ?? ''));
        if (($_POST['payment_behavior'] ?? '') !== 'pending_if_incomplete') {
            $fail('LaunchX should ask for payment_behavior=pending_if_incomplete');
        }
        $when = isset($_POST['proration_date']) ? (int) $_POST['proration_date'] : time();
        $inv = $invoiceFor($sub, (string) $item['price'], $when, $st['decline'] ? 'open' : 'paid');
        if ($st['decline']) {
            // The card was declined: the subscription stays as it was, with the change waiting on the invoice
            $sub['pending_update'] = ['subscription_items' => [['id' => $sub['item'], 'price' => $item['price']]], 'expires_at' => time() + 82800];
        } else {
            $sub['price'] = (string) $item['price'];
            $sub['pending_update'] = null;
        }
        $st['subs'][$mm[1]] = $sub;
        $st['last_invoice'] = $inv;
        $keep();
        $out = $subObj($mm[1], $sub);
        $out['latest_invoice'] = in_array('latest_invoice', (array) ($_POST['expand'] ?? []), true) ? $inv : $inv['id'];
        json_out($out);
    }
    if ($path === '/stripe/v1/invoices/create_preview' && $method === 'POST') {
        $sub = $st['subs'][$_POST['subscription'] ?? ''] ?? null;
        if (!$sub || ($_POST['customer'] ?? '') !== $sub['customer']) {
            $fail('No such subscription', 404);
        }
        $d = $_POST['subscription_details'] ?? [];
        $checkSwitch($sub, $d['items'][0] ?? [], (string) ($d['proration_behavior'] ?? ''));
        json_out($invoiceFor($sub, (string) $d['items'][0]['price'], (int) ($d['proration_date'] ?? time()), 'draft'));
    }
    $fail('Unrecognized request URL', 404);
}

if (!preg_match('#^/(google|github|microsoft|apple|facebook|oidc)(/.*)$#', $path, $m)) {
    json_out(['error' => 'not_found'], 404);
}
[$all, $p, $rest] = $m;
$client = $s['clients'][$p] ?? [];
$who = $s['identity'][$p] ?? [];

function issuer_for($p, $base, $who)
{
    if (!empty($who['bad_iss'])) {
        return 'https://evil.example';
    }
    if ($p === 'microsoft') {
        return "$base/microsoft/" . ($who['tid'] ?? '9188040d-6c67-4c5b-b112-36a304b66dad') . '/v2.0';
    }
    return "$base/$p";
}

// ---- Discovery (generic OpenID Connect) -------------------------------------------------------
if ($p === 'oidc' && $rest === '/.well-known/openid-configuration') {
    json_out([
        'issuer' => "$base/oidc",
        'authorization_endpoint' => "$base/oidc/authorize",
        'token_endpoint' => "$base/oidc/token",
        'userinfo_endpoint' => "$base/oidc/userinfo",
        'token_endpoint_auth_methods_supported' => ['client_secret_basic'],
        'code_challenge_methods_supported' => ['S256'],
    ]);
}

// ---- Authorization ----------------------------------------------------------------------------
if ($rest === '/authorize') {
    $q = $_GET;
    $redirect = (string) ($q['redirect_uri'] ?? '');
    $state = (string) ($q['state'] ?? '');
    $s['log'][] = ['at' => 'authorize', 'p' => $p, 'query' => $q];
    $problems = [];
    if (($q['response_type'] ?? '') !== 'code') $problems[] = 'response_type';
    if (($q['client_id'] ?? '') !== ($client['client_id'] ?? '')) $problems[] = 'client_id';
    if ($redirect === '' || !str_ends_with($redirect, "/auth/$p/callback")) $problems[] = 'redirect_uri';
    if ($state === '') $problems[] = 'state';
    if (in_array($p, ['google', 'microsoft', 'oidc', 'apple'], true) && empty($q['nonce'])) $problems[] = 'nonce';
    if (in_array($p, ['google', 'microsoft', 'oidc', 'github'], true) && (($q['code_challenge_method'] ?? '') !== 'S256' || empty($q['code_challenge']))) $problems[] = 'pkce';
    if ($p === 'apple' && ($q['response_mode'] ?? '') !== 'form_post') $problems[] = 'response_mode';
    if ($problems) {
        save_state($stateFile, $s);
        http_response_code(400);
        echo 'bad authorize request: ' . implode(', ', $problems);
        exit;
    }

    $params = ['state' => $state];
    if (!empty($who['deny'])) {
        $params['error'] = 'access_denied';
    } else {
        $code = bin2hex(random_bytes(12));
        $s['codes'][$code] = [
            'p' => $p, 'who' => $who, 'nonce' => $q['nonce'] ?? null, 'challenge' => $q['code_challenge'] ?? null,
            'redirect_uri' => $redirect, 'used' => false,
        ];
        $params['code'] = $code;
    }
    save_state($stateFile, $s);

    if ($p === 'apple') {
        // Apple's response_mode=form_post: the browser POSTs the result to the app.
        if (!empty($who['apple_user']) && empty($params['error'])) {
            $params['user'] = json_encode($who['apple_user']);
        }
        header('Content-Type: text/html');
        echo '<!doctype html><form method="post" action="' . htmlspecialchars($redirect) . '">';
        foreach ($params as $k => $v) {
            echo '<input type="hidden" name="' . htmlspecialchars($k) . '" value="' . htmlspecialchars($v) . '">';
        }
        echo '</form><script>document.forms[0].submit()</script>';
        exit;
    }
    header('Location: ' . $redirect . (str_contains($redirect, '?') ? '&' : '?') . http_build_query($params), true, 302);
    exit;
}

// ---- Token ------------------------------------------------------------------------------------
if ($rest === '/token') {
    $in = $p === 'facebook' ? $_GET : $_POST;
    $s['log'][] = ['at' => 'token', 'p' => $p, 'method' => $method, 'basic' => isset($_SERVER['HTTP_AUTHORIZATION']) && str_starts_with($_SERVER['HTTP_AUTHORIZATION'], 'Basic ')];
    save_state($stateFile, $s);
    if ($p === 'facebook' ? $method !== 'GET' : $method !== 'POST') {
        json_out(['error' => 'invalid_request', 'error_description' => 'wrong method'], 400);
    }

    // Client authentication
    $id = $in['client_id'] ?? null;
    $secret = $in['client_secret'] ?? null;
    $auth = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
    if (str_starts_with($auth, 'Basic ')) {
        [$id, $secret] = array_map('rawurldecode', explode(':', base64_decode(substr($auth, 6)), 2));
    }
    if (($client['auth'] ?? 'post') === 'basic' && !str_starts_with($auth, 'Basic ')) {
        json_out(['error' => 'invalid_client', 'error_description' => 'use client_secret_basic'], 401);
    }
    if ($id !== ($client['client_id'] ?? '')) {
        json_out(['error' => 'invalid_client', 'error_description' => 'unknown client'], 401);
    }
    if ($p === 'apple') {
        // The secret is an ES256 JWT signed with the developer's key.
        $parts = explode('.', (string) $secret);
        $ok = count($parts) === 3;
        if ($ok) {
            $hdr = json_decode(b64url_decode($parts[0]), true);
            $cl = json_decode(b64url_decode($parts[1]), true);
            $sig = b64url_decode($parts[2]);
            $pub = openssl_pkey_get_public($client['public_key'] ?? '');
            $ok = $pub && strlen($sig) === 64
                && openssl_verify($parts[0] . '.' . $parts[1], raw_to_der($sig), $pub, OPENSSL_ALGO_SHA256) === 1
                && ($hdr['alg'] ?? '') === 'ES256' && ($hdr['kid'] ?? '') === ($client['key_id'] ?? '')
                && ($cl['iss'] ?? '') === ($client['team_id'] ?? '') && ($cl['sub'] ?? '') === $client['client_id']
                && ($cl['aud'] ?? '') === 'https://appleid.apple.com' && ($cl['exp'] ?? 0) > time();
        }
        if (!$ok) {
            json_out(['error' => 'invalid_client'], 400);
        }
    } elseif (!hash_equals((string) ($client['secret'] ?? ''), (string) $secret)) {
        json_out(['error' => 'invalid_client', 'error_description' => 'The client secret is wrong.'], 401);
    }

    $code = (string) ($in['code'] ?? '');
    $c = $s['codes'][$code] ?? null;
    if (!$c || $c['used'] || $c['p'] !== $p) {
        json_out(['error' => 'invalid_grant', 'error_description' => 'bad or used code'], 400);
    }
    if (($in['redirect_uri'] ?? '') !== $c['redirect_uri']) {
        json_out(['error' => 'invalid_grant', 'error_description' => 'redirect_uri mismatch'], 400);
    }
    if (!empty($c['challenge'])) {
        $v = (string) ($in['code_verifier'] ?? '');
        if ($v === '' || b64url(hash('sha256', $v, true)) !== $c['challenge']) {
            json_out(['error' => 'invalid_grant', 'error_description' => 'PKCE verification failed'], 400);
        }
    }
    $s['codes'][$code]['used'] = true;

    $who = $c['who'];
    $access = bin2hex(random_bytes(16));
    $s['tokens'][$access] = ['p' => $p, 'who' => $who];
    save_state($stateFile, $s);

    if ($p === 'github') {
        json_out(['access_token' => $access, 'token_type' => 'bearer', 'scope' => 'read:user,user:email']);
    }
    if ($p === 'facebook') {
        json_out(['access_token' => $access, 'token_type' => 'bearer', 'expires_in' => 5000]);
    }

    $now = time();
    $claims = [
        'iss' => issuer_for($p, $base, $who),
        'aud' => !empty($who['bad_aud']) ? 'someone-else' : $client['client_id'],
        'sub' => $who['sub'],
        'iat' => $now,
        'exp' => !empty($who['expired']) ? $now - 3600 : $now + 3600,
        'nonce' => !empty($who['bad_nonce']) ? 'not-the-nonce' : $c['nonce'],
    ];
    foreach (['email', 'email_verified', 'name', 'tid', 'xms_edov', 'given_name', 'family_name'] as $k) {
        if (array_key_exists($k, $who) && !in_array($k, $who['userinfo_only'] ?? [], true)) {
            $claims[$k] = $who[$k];
        }
    }
    if ($p === 'microsoft' && !isset($claims['tid'])) {
        $claims['tid'] = '9188040d-6c67-4c5b-b112-36a304b66dad';
    }
    $jwt = b64url(json_encode(['alg' => 'RS256', 'kid' => 'test'])) . '.' . b64url(json_encode($claims)) . '.' . b64url('not-checked');
    json_out(['access_token' => $access, 'token_type' => 'Bearer', 'expires_in' => 3600, 'id_token' => $jwt]);
}

// ---- APIs ----------------------------------------------------------------------------------------
$bearer = '';
if (preg_match('/^Bearer\s+(.+)$/', $_SERVER['HTTP_AUTHORIZATION'] ?? '', $bm)) {
    $bearer = $bm[1];
}
$tok = $s['tokens'][$bearer] ?? null;
if (!$tok || $tok['p'] !== $p) {
    json_out(['error' => 'invalid_token'], 401);
}
$who = $tok['who'];

if ($p === 'github' && $rest === '/api/user') {
    json_out(['id' => (int) $who['sub'], 'login' => $who['login'] ?? 'octo', 'name' => $who['name'] ?? null, 'email' => null]);
}
if ($p === 'github' && $rest === '/api/user/emails') {
    json_out($who['emails'] ?? []);
}
if ($p === 'facebook' && $rest === '/api/me') {
    $secret = $s['clients']['facebook']['secret'] ?? '';
    if (($_GET['appsecret_proof'] ?? '') !== hash_hmac('sha256', $bearer, $secret)) {
        json_out(['error' => ['message' => 'Invalid appsecret_proof']], 400);
    }
    $me = ['id' => $who['sub'], 'name' => $who['name'] ?? ''];
    if (!empty($who['email'])) {
        $me['email'] = $who['email'];
    }
    json_out($me);
}
if ($rest === '/userinfo') {
    $info = ['sub' => $who['userinfo_sub'] ?? $who['sub']];
    foreach (['email', 'email_verified', 'name', 'xms_edov'] as $k) {
        if (array_key_exists($k, $who)) {
            $info[$k] = $who[$k];
        }
    }
    json_out($info);
}
json_out(['error' => 'not_found'], 404);
