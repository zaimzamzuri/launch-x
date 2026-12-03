<?php

// End-to-end tests for LaunchX: they drive a running copy of the app the way a browser does
// (cookies, redirects, forms) and check the database behind it. See tests/README.md.
//
//   php tests/run.php [app-url] [group ...]      e.g.  php tests/run.php http://127.0.0.1:8091 sso
//
// Groups: auth, sso, payments, mail, admin, api, billing, invoices, affiliates, teams, i18n, limits, broadcasts, passkeys, plans, backups (default: all). Only run this against a TEST database: it deletes users
// whose email ends in @example.test and rewrites the sign-in settings.

if (PHP_SAPI !== 'cli') {
    exit;
}

$APP = rtrim($argv[1] ?? 'http://127.0.0.1:8091', '/');
$GROUPS = array_slice($argv, 2) ?: ['auth', 'sso', 'payments', 'mail', 'admin', 'api', 'billing', 'invoices', 'affiliates', 'teams', 'i18n', 'limits', 'broadcasts', 'passkeys', 'plans', 'backups'];

require __DIR__ . '/../config.php';
require __DIR__ . '/../database.php';
require __DIR__ . '/../helpers.php';

if (!defined('SSO_TEST_BASE') || SSO_TEST_BASE === '') {
    fwrite(STDERR, "config.php has no SSO_TEST_BASE: this is not a test install. See tests/README.md.\n");
    exit(2);
}
$IDP = rtrim(SSO_TEST_BASE, '/');

// ---- A tiny browser --------------------------------------------------------------------------

class Browser
{
    public $jar;
    public $last;

    public function __construct()
    {
        $this->jar = tempnam(sys_get_temp_dir(), 'lxjar');
    }

    public function __destruct()
    {
        @unlink($this->jar);
    }

    // One request, no redirects followed. $cookies=false sends none and keeps none (a cross-site POST).
    // It asks for a page, as a browser's address bar or form does, unless $headers says otherwise.
    public function request($method, $url, $fields = null, array $headers = [], $cookies = true)
    {
        if (!preg_grep('/^accept:/i', $headers)) {
            $headers[] = 'Accept: text/html,application/xhtml+xml,*/*;q=0.8';
        }
        $ch = curl_init($url);
        $opts = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_CUSTOMREQUEST => $method,
        ];
        if ($cookies) {
            $opts[CURLOPT_COOKIEFILE] = $this->jar;
            $opts[CURLOPT_COOKIEJAR] = $this->jar;
        }
        if ($fields !== null) {
            // A form with a file in it goes as multipart, the way a browser sends an upload.
            $upload = is_array($fields) && array_filter($fields, fn($v) => $v instanceof CURLFile);
            $opts[CURLOPT_POSTFIELDS] = is_array($fields) && !$upload ? http_build_query($fields) : $fields;
        }
        curl_setopt_array($ch, $opts);
        $raw = curl_exec($ch);
        if ($raw === false) {
            throw new RuntimeException("request to $url failed: " . curl_error($ch));
        }
        $status = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $hsize = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        curl_close($ch);
        $head = substr($raw, 0, $hsize);
        $hdrs = [];
        foreach (preg_split('/\r?\n/', $head) as $line) {
            if (strpos($line, ':') !== false) {
                [$k, $v] = explode(':', $line, 2);
                $hdrs[strtolower(trim($k))][] = trim($v);
            }
        }
        return $this->last = ['status' => $status, 'headers' => $hdrs, 'body' => substr($raw, $hsize), 'url' => $url];
    }

    public function get($url)
    {
        return $this->follow($this->request('GET', $url));
    }

    public function post($url, array $fields)
    {
        return $this->follow($this->request('POST', $url, $fields));
    }

    // Follow redirects (and Apple-style auto-submitting forms) to the final page.
    public function follow($r, $max = 12)
    {
        for ($i = 0; $i < $max; $i++) {
            if (in_array($r['status'], [301, 302, 303, 307], true) && !empty($r['headers']['location'][0])) {
                $r = $this->request('GET', self::resolve($r['url'], $r['headers']['location'][0]));
                continue;
            }
            if ($r['status'] === 200 && preg_match('#<form method="post" action="([^"]+)">(.*?)</form><script>document\.forms\[0\]\.submit\(\)</script>#s', $r['body'], $m)) {
                preg_match_all('#name="([^"]+)" value="([^"]*)"#', $m[2], $f, PREG_SET_ORDER);
                $fields = [];
                foreach ($f as $one) {
                    $fields[html_entity_decode($one[1])] = html_entity_decode($one[2], ENT_QUOTES);
                }
                // A cross-site form POST: the browser sends no SameSite=Lax cookies with it.
                $r = $this->request('POST', html_entity_decode($m[1]), $fields, [], false);
                $GLOBALS['LAST_FORM_POST'] = $r;
                continue;
            }
            return $r;
        }
        throw new RuntimeException('too many redirects');
    }

    public static function resolve($from, $loc)
    {
        if (preg_match('#^https?://#', $loc)) {
            return $loc;
        }
        $p = parse_url($from);
        $origin = $p['scheme'] . '://' . $p['host'] . (isset($p['port']) ? ':' . $p['port'] : '');
        if ($loc[0] === '/') {
            return $origin . $loc;
        }
        $dir = preg_replace('#/[^/]*$#', '/', $p['path'] ?? '/');
        return $origin . $dir . $loc;
    }

    public function cookie($name)
    {
        foreach (file($this->jar) ?: [] as $line) {
            $cols = explode("\t", trim($line));
            if (count($cols) === 7 && $cols[5] === $name) {
                return $cols[6];
            }
        }
        return null;
    }

    public static function csrf($html)
    {
        return preg_match('/name="_csrf" value="([a-f0-9]+)"/', $html, $m) ? $m[1] : '';
    }
}

// ---- Checks ----------------------------------------------------------------------------------

$PASS = 0;
$FAIL = 0;
$FAILED = [];

function check($name, $ok, $detail = '')
{
    global $PASS, $FAIL, $FAILED;
    if ($ok) {
        $PASS++;
        echo "  PASS $name\n";
    } else {
        $FAIL++;
        $FAILED[] = $name;
        echo "  FAIL $name" . ($detail !== '' ? "  ($detail)" : '') . "\n";
    }
}

function section($title)
{
    echo "\n-- $title\n";
}

function q($sql, array $params = [])
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st;
}

function row($sql, array $params = [])
{
    return q($sql, $params)->fetch(PDO::FETCH_ASSOC) ?: null;
}

function path_of($r)
{
    return parse_url($r['url'], PHP_URL_PATH);
}

function body_has($r, $text)
{
    return strpos(html_entity_decode($r['body'], ENT_QUOTES), $text) !== false;
}

function make_user($email, array $fields = [])
{
    q("DELETE FROM users WHERE email = ?", [$email]);
    $f = $fields + ['name' => 'Test User', 'password' => 'correct horse battery', 'role' => 'User', 'verified' => true];
    q("INSERT INTO users (name, email, password, role, email_verified_at) VALUES (?, ?, ?, ?, " . ($f['verified'] ? 'NOW()' : 'NULL') . ")",
        [$f['name'], $email, $f['password'] === null ? null : password_hash($f['password'], PASSWORD_DEFAULT), $f['role']]);
    return (int) db()->lastInsertId();
}

function login(Browser $b, $email, $password, $remember = false)
{
    global $APP;
    $page = $b->get("$APP/login");
    $fields = ['_csrf' => Browser::csrf($page['body']), 'email' => $email, 'password' => $password];
    if ($remember) {
        $fields['remember'] = '1';
    }
    return $b->post("$APP/login", $fields);
}

function idp($path, $data = null)
{
    global $IDP;
    $ch = curl_init("$IDP$path");
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10]);
    if ($data !== null) {
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($data), CURLOPT_HTTPHEADER => ['Content-Type: application/json']]);
    }
    $out = curl_exec($ch);
    curl_close($ch);
    return json_decode((string) $out, true);
}

// Sign in through a provider as $who; returns the final page.
function sso(Browser $b, $provider, array $who, $start = null)
{
    global $APP;
    idp('/_control/identity', ['provider' => $provider] + $who);
    return $b->get($start ?? "$APP/auth/$provider");
}

function ident($provider, $subject)
{
    return row("SELECT * FROM user_identities WHERE provider = ? AND subject = ?", [$provider, (string) $subject]);
}

function fresh_limits()
{
    q("DELETE FROM rate_limits");
}

function set_setting($k, $v)
{
    q("INSERT INTO settings (`key`, `value`) VALUES (?, ?) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)", [$k, (string) $v]);
}

// ---- Set up ----------------------------------------------------------------------------------

echo "LaunchX end-to-end tests against $APP (providers: $IDP)\n";
q("DELETE FROM users WHERE email LIKE '%@example.test'");
fresh_limits();
set_setting('disable_email_verify', '0');
set_setting('maintenance_enabled', '0');
set_setting('turnstile_enabled', '0');
set_setting('default_country', 'US');
set_setting('signup_phone', 'optional');
set_setting('consent_mode', 'eu');

$ecKey = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
openssl_pkey_export($ecKey, $applePem);
$applePub = openssl_pkey_get_details($ecKey)['key'];

idp('/_control/reset');
idp('/_control/clients', [
    'google' => ['client_id' => 'g-client.apps.example', 'secret' => 'g-secret'],
    'github' => ['client_id' => 'gh-client', 'secret' => 'gh-secret'],
    'microsoft' => ['client_id' => 'ms-client', 'secret' => 'ms-secret'],
    'facebook' => ['client_id' => 'fb-app', 'secret' => 'fb-secret'],
    'oidc' => ['client_id' => 'oidc-client', 'secret' => 'oidc secret:with/odd chars', 'auth' => 'basic'],
    'apple' => ['client_id' => 'com.example.web', 'team_id' => 'TEAM123456', 'key_id' => 'KEY1234567', 'public_key' => $applePub],
]);
$ssoSettings = [
    'sso_signup_enabled' => '1', 'sso_link_by_email' => '1',
    'sso_google_enabled' => '1', 'sso_google_client_id' => 'g-client.apps.example', 'sso_google_client_secret' => 'g-secret',
    'sso_github_enabled' => '1', 'sso_github_client_id' => 'gh-client', 'sso_github_client_secret' => 'gh-secret',
    'sso_microsoft_enabled' => '1', 'sso_microsoft_client_id' => 'ms-client', 'sso_microsoft_client_secret' => 'ms-secret', 'sso_microsoft_tenant' => 'common',
    'sso_facebook_enabled' => '1', 'sso_facebook_client_id' => 'fb-app', 'sso_facebook_client_secret' => 'fb-secret',
    'sso_oidc_enabled' => '1', 'sso_oidc_client_id' => 'oidc-client', 'sso_oidc_client_secret' => 'oidc secret:with/odd chars',
    'sso_oidc_issuer' => "$IDP/oidc", 'sso_oidc_label' => 'Acme SSO', 'sso_oidc_trust_email' => '0', 'sso_oidc_discovery' => '',
    'sso_apple_enabled' => '1', 'sso_apple_client_id' => 'com.example.web', 'sso_apple_team_id' => 'TEAM123456',
    'sso_apple_key_id' => 'KEY1234567', 'sso_apple_private_key' => $applePem,
];
foreach ($ssoSettings as $k => $v) {
    set_setting($k, $v);
}

// ---- Auth ------------------------------------------------------------------------------------

if (in_array('auth', $GROUPS, true)) {
    section('password sign-in');
    $uid = make_user('pat@example.test');
    $b = new Browser();
    $b->get("$APP/login");
    $before = $b->cookie('PHPSESSID');
    $r = login($b, 'pat@example.test', 'correct horse battery');
    check('signs in and lands on the dashboard', path_of($r) === '/dashboard', path_of($r));
    check('gets a new session id at sign-in (no session fixation)', $before && $b->cookie('PHPSESSID') && $before !== $b->cookie('PHPSESSID'));
    check('email address is matched without regard to case', path_of(login(new Browser(), 'PAT@Example.TEST', 'correct horse battery')) === '/dashboard');
    $r = (new Browser())->get("$APP/login?error=" . urlencode('<script>alert(1)</script>Call +1 555'));
    check('the sign-in page does not print text from the address bar', !str_contains($r['body'], '<script>alert(1)') && !str_contains($r['body'], 'Call +1 555'));

    section('sign-out');
    $r = $b->request('GET', "$APP/logout");
    check('a GET to /logout signs nobody out', $r['status'] === 404 && path_of($b->get("$APP/dashboard")) === '/dashboard');
    $r = $b->request('POST', "$APP/logout", ['_csrf' => '']);
    check('sign-out without the CSRF token is refused', $r['status'] === 419);
    $dash = $b->get("$APP/dashboard");
    $r = $b->post("$APP/logout", ['_csrf' => Browser::csrf($dash['body'])]);
    check('sign-out with the token works', path_of($r) === '/login' && path_of($b->get("$APP/dashboard")) === '/login');

    section('remember me');
    $b = new Browser();
    login($b, 'pat@example.test', 'correct horse battery', true);
    $cookie = $b->cookie(REMEMBER_COOKIE);
    check('the cookie is selector:validator', (bool) preg_match('/^[a-f0-9]{24}(%3A|:)[a-f0-9]{64}$/', (string) $cookie), (string) $cookie);
    $cookie = urldecode((string) $cookie);
    [$sel, $val] = array_pad(explode(':', $cookie, 2), 2, '');
    $tok = row("SELECT * FROM remember_tokens WHERE selector = ?", [$sel]);
    check('the database keeps only a hash of the validator', $tok && $tok['validator_hash'] === hash('sha256', $val) && !str_contains(json_encode($tok), $val));
    $setCookie = implode("\n", $b->last['headers']['set-cookie'] ?? []);
    $r = (new Browser())->request('GET', "$APP/dashboard", null, ['Cookie: ' . REMEMBER_COOKIE . '=' . rawurlencode($cookie)]);
    check('the cookie alone signs in a new browser', $r['status'] === 200, (string) $r['status']);
    $r = (new Browser())->request('GET', "$APP/dashboard", null, ['Cookie: ' . REMEMBER_COOKIE . '=' . rawurlencode($sel . ':' . str_repeat('0', 64))]);
    check('a wrong validator is refused and the cookie cleared', $r['status'] === 302 && str_contains(implode("\n", $r['headers']['set-cookie'] ?? []), REMEMBER_COOKIE . '=deleted'));
    $login = new Browser();
    login($login, 'pat@example.test', 'correct horse battery', true);
    $rawCookieHeader = '';
    foreach ($login->last['headers']['set-cookie'] ?? [] as $c) {
        if (str_starts_with($c, REMEMBER_COOKIE . '=')) {
            $rawCookieHeader = $c;
        }
    }
    check('the cookie is HttpOnly and SameSite=Lax', $rawCookieHeader === '' || (stripos($rawCookieHeader, 'httponly') !== false && stripos($rawCookieHeader, 'samesite=lax') !== false), $rawCookieHeader);
    $dash = $b->get("$APP/dashboard");
    $b->post("$APP/logout", ['_csrf' => Browser::csrf($dash['body'])]);
    check('signing out forgets this device', !row("SELECT id FROM remember_tokens WHERE selector = ?", [$sel]));

    section('rate limits');
    fresh_limits();
    $b = new Browser();
    for ($i = 0; $i < 5; $i++) {
        login($b, 'pat@example.test', 'wrong password ' . $i);
    }
    $r = login($b, 'pat@example.test', 'correct horse battery');
    check('after 5 wrong passwords even the right one waits', path_of($r) === '/login' && body_has($r, 'Too many sign-in attempts'));
    fresh_limits();
    check('and works again once the window is over', path_of(login(new Browser(), 'pat@example.test', 'correct horse battery')) === '/dashboard');

    section('profile');
    fresh_limits();
    $other = make_user('other@example.test', ['name' => 'Other Person']);
    q("UPDATE users SET bank_account_number = '1234-SECRET' WHERE id = ?", [$other]);
    $b = new Browser();
    login($b, 'pat@example.test', 'correct horse battery');
    $r = $b->get("$APP/user/" . hash_id($other));
    check("another user's profile (bank details) is not shown", $r['status'] === 404 && !str_contains($r['body'], '1234-SECRET'), (string) $r['status']);
    $page = $b->get("$APP/user/" . hash_id($uid));
    check('your own profile opens', $page['status'] === 200 && str_contains($page['body'], 'Current password'));
    $r = $b->post("$APP/user/" . hash_id($uid), ['_csrf' => Browser::csrf($page['body']), 'name' => 'Test User', 'password' => 'a brand new password']);
    check('changing the password needs the current one', body_has($r, 'current password is not correct') && password_verify('correct horse battery', row("SELECT password FROM users WHERE id = ?", [$uid])['password']));
    $keep = new Browser();
    login($keep, 'pat@example.test', 'correct horse battery', true);
    $r = $b->post("$APP/user/" . hash_id($uid), ['_csrf' => Browser::csrf($b->get("$APP/user/" . hash_id($uid))['body']), 'name' => 'Test User', 'current_password' => 'correct horse battery', 'password' => 'a brand new password']);
    check('with it, the password changes', body_has($r, 'password updated') && password_verify('a brand new password', row("SELECT password FROM users WHERE id = ?", [$uid])['password']));
    check('and every remembered device is signed out', (int) row("SELECT COUNT(*) n FROM remember_tokens WHERE user_id = ?", [$uid])['n'] === 0);
    $r = (new Browser())->post("$APP/user/" . hash_id($uid), ['name' => 'x']);
    check('a profile POST without the CSRF token is refused', $r['status'] === 419);

    section('email verification code');
    fresh_limits();
    $b = new Browser();
    $page = $b->get("$APP/register");
    echo "  (waiting 6 s: the sign-up form refuses bots that answer in under 5 s)\n";
    sleep(6);
    $r = $b->post("$APP/register", ['_csrf' => Browser::csrf($page['body']), 'name' => 'Vera Code', 'email' => 'Vera@Example.test', 'phone_number_country' => 'US', 'phone_number' => '(555) 010-0' . random_int(100, 999), 'password' => 'long enough pass', 'website_url' => '']);
    $u = row("SELECT * FROM users WHERE email = 'vera@example.test'");
    check('signing up stores the email in lower case and asks for the code', $u && body_has($r, 'Check your email'));
    check('the link token is stored hashed and the code expires', $u && strlen((string) $u['verification_token']) === 64 && !empty($u['verification_expires']) && strtotime($u['verification_expires']) > time() + 25 * 60);
    $page = $r;
    for ($i = 0; $i < 5; $i++) {
        $wrong = str_pad((string) (((int) $u['verification_otp'] + 1 + $i) % 1000000), 6, '0', STR_PAD_LEFT);
        $page = $b->post("$APP/verify-otp", ['_csrf' => Browser::csrf($page['body']), 'email' => 'vera@example.test', 'otp' => $wrong]);
    }
    $r = $b->post("$APP/verify-otp", ['_csrf' => Browser::csrf($page['body']), 'email' => 'vera@example.test', 'otp' => $u['verification_otp']]);
    check('after 5 wrong codes, even the right code waits', body_has($r, 'Too many wrong codes') && row("SELECT email_verified_at FROM users WHERE id = ?", [$u['id']])['email_verified_at'] === null);
    fresh_limits();
    q("UPDATE users SET verification_expires = DATE_SUB(NOW(), INTERVAL 1 MINUTE) WHERE id = ?", [$u['id']]);
    $r = $b->post("$APP/verify-otp", ['_csrf' => Browser::csrf($r['body']), 'email' => 'vera@example.test', 'otp' => $u['verification_otp']]);
    check('an expired code is refused', body_has($r, 'expired'));
    q("UPDATE users SET verification_expires = DATE_ADD(NOW(), INTERVAL 10 MINUTE) WHERE id = ?", [$u['id']]);
    $r = $b->post("$APP/verify-otp", ['_csrf' => Browser::csrf($r['body']), 'email' => 'vera@example.test', 'otp' => $u['verification_otp']]);
    check('the right code verifies and signs in', path_of($r) === '/dashboard' && row("SELECT email_verified_at FROM users WHERE id = ?", [$u['id']])['email_verified_at'] !== null);

    section('phone numbers, from any country');
    check('signing up saves the number in international form', preg_match('/^\+15550100\d{3}$/', (string) $u['phone']) === 1, (string) $u['phone']);
    check('a national number loses its trunk 0', phone_e164('GB', '020 7946 0958') === '+442079460958' && phone_e164('MY', '012-345 6789') === '+60123456789');
    check('an international one keeps its own country, with + or 00', phone_e164('US', '+44 20 7946 0958') === '+442079460958' && phone_e164('US', '0049 30 123456') === '+4930123456');
    check('in Italy the 0 is part of the number', phone_e164('IT', '06 6982 1234') === '+390669821234');
    check('words, too short and too long are refused', phone_e164('US', 'call me') === null && phone_e164('US', '12') === null && phone_e164('US', '+1 234 567 890 123 456') === null);
    $_SERVER['HTTP_CF_IPCOUNTRY'] = 'CA';
    check("a shared code shows the visitor's own country, else the main one",
        phone_split('+14165550123') === ['CA', '4165550123'] && phone_split('+442079460958') === ['GB', '2079460958']);
    unset($_SERVER['HTTP_CF_IPCOUNTRY']);
    check('every country, by name', array_key_first(countries()) === 'AF' && count(countries()) > 200);
    $page = (new Browser())->get("$APP/register");
    check('the sign-up form asks for the country and the number, not needed', body_has($page, 'name="phone_number_country"') && body_has($page, 'value="US" data-short="US +1" selected') && !preg_match('/name="phone_number"[^>]*required/', $page['body']));
    $cf = new Browser();
    $page = $cf->follow($cf->request('GET', "$APP/register", null, ['CF-IPCountry: DE']));
    check("behind Cloudflare it starts on the visitor's country", body_has($page, 'value="DE" data-short="DE +49" selected'));
    set_setting('signup_phone', 'off');
    check('the admin can leave it out', !body_has((new Browser())->get("$APP/register"), 'phone_number'));
    set_setting('signup_phone', 'required');
    check('or make it needed', (bool) preg_match('/name="phone_number"[^>]*required/', (new Browser())->get("$APP/register")['body']));
    set_setting('signup_phone', 'optional');
    $pid = make_user('phone@example.test', ['name' => 'Test User']);
    $b = new Browser();
    login($b, 'phone@example.test', 'correct horse battery');
    q("UPDATE users SET phone = NULL WHERE email = 'other@example.test'");
    $page = $b->get("$APP/user/" . hash_id($pid));
    $b->post("$APP/user/" . hash_id($pid), ['_csrf' => Browser::csrf($page['body']), 'name' => 'Test User', 'phone' => '+44 (0)20 7946 0958x']);
    check('the profile refuses a number with letters in it', row("SELECT phone FROM users WHERE id = ?", [$pid])['phone'] === null);
    $page = $b->get("$APP/user/" . hash_id($pid));
    $b->post("$APP/user/" . hash_id($pid), ['_csrf' => Browser::csrf($page['body']), 'name' => 'Test User', 'phone' => '+44 20 7946 0958']);
    check('and saves one in international form', row("SELECT phone FROM users WHERE id = ?", [$pid])['phone'] === '+442079460958');
    q("UPDATE users SET phone = NULL WHERE id = ?", [$pid]);
    q("UPDATE users SET phone = '+442079460958' WHERE email = 'other@example.test'");
    $page = $b->get("$APP/user/" . hash_id($pid));
    $b->post("$APP/user/" . hash_id($pid), ['_csrf' => Browser::csrf($page['body']), 'name' => 'Test User', 'phone' => '0044 20 7946 0958']);
    check("another user's number, however it's written, is refused", row("SELECT phone FROM users WHERE id = ?", [$pid])['phone'] === null);
    q("UPDATE users SET phone = NULL WHERE email = 'other@example.test'");

    section('password reset');
    fresh_limits();
    $b = new Browser();
    $page = $b->get("$APP/forgot-password");
    $r = $b->post("$APP/forgot-password", ['_csrf' => Browser::csrf($page['body']), 'email' => 'pat@example.test']);
    $u = row("SELECT reset_token, reset_expires FROM users WHERE id = ?", [$uid]);
    check('the reset token is stored hashed', $u && strlen((string) $u['reset_token']) === 64 && body_has($r, 'reset link has been sent'));
    $r = $b->post("$APP/forgot-password", ['_csrf' => Browser::csrf($r['body']), 'email' => 'nobody@example.test']);
    check('an unknown address gets the same answer', body_has($r, 'reset link has been sent'));
    q("UPDATE users SET reset_token = ? WHERE id = ?", [hash('sha256', 'known-test-token'), $uid]);
    login($keep = new Browser(), 'pat@example.test', 'a brand new password', true);
    $page = $b->get("$APP/reset-password/known-test-token");
    $r = $b->post("$APP/reset-password/known-test-token", ['_csrf' => Browser::csrf($page['body']), 'password' => 'reset to this one', 'password_confirmation' => 'reset to this one']);
    check('the emailed link sets a new password', path_of($r) === '/login' && body_has($r, 'Password updated'));
    check('which signs out remembered devices', (int) row("SELECT COUNT(*) n FROM remember_tokens WHERE user_id = ?", [$uid])['n'] === 0);
    check('and works once only', path_of($b->get("$APP/reset-password/known-test-token")) === '/forgot-password');
    check('the new password signs in', path_of(login(new Browser(), 'pat@example.test', 'reset to this one')) === '/dashboard');

    section('two-step sign-in: turning it on');
    fresh_limits();
    set_setting('twofa_admins_required', '0');
    $tid = make_user('tess@example.test', ['name' => 'Tess Two-Step']);
    $b = new Browser();
    login($b, 'tess@example.test', 'correct horse battery');
    $me = "$APP/user/" . hash_id($tid);
    $page = $b->get($me);
    check('the profile page offers to set it up', body_has($page, 'Set up two-step sign-in'));
    $r = $b->post("$APP/user/two-step/start", ['_csrf' => Browser::csrf($page['body'])]);
    preg_match('#Enter this key in the app:\s*</div>\s*<code[^>]*>([A-Z2-7 ]+)</code>#', $r['body'], $m);
    $secret = str_replace(' ', '', $m[1] ?? '');
    check('it shows a QR code and the key to type in', strlen($secret) === 32 && str_contains($r['body'], 'aria-label="QR code for your authenticator app"'), $secret);
    check('nothing is saved before a code from the app is given', row("SELECT totp_secret FROM users WHERE id = ?", [$tid])['totp_secret'] === null);
    $now = intdiv(time(), 30);
    $wrong = '000000';
    foreach ([-1, 0, 1, 2] as $d) {
        if (totp_code($secret, $now + $d) === $wrong) {
            $wrong = '111111';
        }
    }
    $r = $b->post("$APP/user/two-step/confirm", ['_csrf' => Browser::csrf($r['body']), 'code' => $wrong]);
    check('a wrong code does not turn it on', body_has($r, "That code didn't work") && !row("SELECT totp_enabled_at FROM users WHERE id = ?", [$tid])['totp_enabled_at']);
    $keepMe = new Browser();
    login($keepMe, 'tess@example.test', 'correct horse battery', true);
    $r = $b->post("$APP/user/two-step/confirm", ['_csrf' => Browser::csrf($r['body']), 'code' => totp_code($secret, $now - 1)]);
    preg_match_all('#<li>([a-z2-7]{4}-[a-z2-7]{4})</li>#', $r['body'], $cm);
    $codes = $cm[1];
    $u = row("SELECT * FROM users WHERE id = ?", [$tid]);
    check('the code from the app turns it on', $u['totp_enabled_at'] && $u['totp_secret'] === $secret && body_has($r, 'Two-step sign-in is on'));
    check('and shows ten recovery codes', count($codes) === 10, (string) count($codes));
    check('only once', !preg_match('#<li>[a-z2-7]{4}-[a-z2-7]{4}</li>#', $b->get($me)['body']));
    $hashes = json_decode((string) $u['recovery_codes'], true) ?: [];
    check('the database keeps only their hashes', $codes && !str_contains((string) $u['recovery_codes'], $codes[0]) && in_array(hash('sha256', str_replace('-', '', $codes[0])), $hashes, true));
    check('devices that stayed signed in are signed out', (int) row("SELECT COUNT(*) n FROM remember_tokens WHERE user_id = ?", [$tid])['n'] === 0);

    section('two-step sign-in: signing in');
    $b2 = new Browser();
    $r = login($b2, 'tess@example.test', 'correct horse battery', true);
    check('the password now leads to the code page', path_of($r) === '/login/two-step' && body_has($r, 'Code from your app'));
    check('and signs nobody in yet', path_of($b2->get("$APP/dashboard")) === '/login' && !$b2->cookie(REMEMBER_COOKIE));
    $page = $b2->get("$APP/login/two-step");
    $r = $b2->post("$APP/login/two-step", ['_csrf' => Browser::csrf($page['body']), 'code' => totp_code($secret, $now - 1)]);
    check('a code that was used already is refused', path_of($r) === '/login/two-step' && body_has($r, "That code didn't work"));
    $r = $b2->post("$APP/login/two-step", ['_csrf' => Browser::csrf($r['body']), 'code' => totp_code($secret, intdiv(time(), 30))]);
    check('the code from the app signs in', path_of($r) === '/dashboard');
    check('"Remember me" from the password step is kept', (bool) $b2->cookie(REMEMBER_COOKIE));
    $b3 = new Browser();
    login($b3, 'tess@example.test', 'correct horse battery');
    $page = $b3->get("$APP/login/two-step");
    $r = $b3->post("$APP/login/two-step", ['_csrf' => Browser::csrf($page['body']), 'code' => ' ' . strtoupper($codes[0]) . ' ']);
    check('a recovery code signs in too, typed in any case', path_of($r) === '/dashboard' && body_has($r, 'You have 9 left'), path_of($r));
    $b4 = new Browser();
    login($b4, 'tess@example.test', 'correct horse battery');
    $page = $b4->get("$APP/login/two-step");
    $r = $b4->post("$APP/login/two-step", ['_csrf' => Browser::csrf($page['body']), 'code' => $codes[0]]);
    check('but only once', path_of($r) === '/login/two-step');
    $b5 = new Browser();
    login($b5, 'tess@example.test', 'correct horse battery');
    $r = $b5->get("$APP/login/two-step");
    for ($i = 0; $i < 5; $i++) {
        $r = $b5->post("$APP/login/two-step", ['_csrf' => Browser::csrf($r['body']), 'code' => 'zzzz-zzz' . $i]);
    }
    check('five wrong codes end the attempt', path_of($r) === '/login' && body_has($r, 'Too many wrong codes'), path_of($r));
    check('and the code page is gone', path_of($b5->get("$APP/login/two-step")) === '/login');
    check('without a password first there is no code page', path_of((new Browser())->get("$APP/login/two-step")) === '/login');
    fresh_limits();
    $r = (new Browser())->request('POST', "$APP/api/extension/login", ['email' => 'tess@example.test', 'password' => 'correct horse battery'], [], false);
    $j = json_decode($r['body'], true) ?: [];
    check('the browser extension asks for the code too', empty($j['success']) && !empty($j['two_step_required']) && empty($j['token']));
    $r = (new Browser())->request('POST', "$APP/api/extension/login", ['email' => 'tess@example.test', 'password' => 'correct horse battery', 'code' => $codes[1]], [], false);
    check('and signs in with it', !empty(json_decode($r['body'], true)['token']));

    section('two-step sign-in: admins');
    fresh_limits();
    $aid = make_user('ada@example.test', ['name' => 'Ada Admin', 'role' => 'Admin']);
    $ab = new Browser();
    login($ab, 'ada@example.test', 'correct horse battery');
    check('admins without it open the admin pages while it is not required', path_of($ab->get("$APP/admin/users")) === '/admin/users');
    set_setting('twofa_admins_required', '1');
    $r = $ab->get("$APP/admin/users");
    check('once required, they are sent to their profile to set it up', path_of($r) === '/user/' . hash_id($aid) && body_has($r, 'asks admins to use two-step sign-in'), path_of($r));
    $apiWas = setting_fresh('api_enabled');
    set_setting('api_enabled', '1');
    $tok = 'lx_' . bin2hex(random_bytes(20));
    q("INSERT INTO api_keys (user_id, name, prefix, token_hash, scope) VALUES (?, 'Two-step test', ?, ?, 'admin')", [$aid, substr($tok, 0, 10), hash('sha256', $tok)]);
    $r = (new Browser())->request('GET', "$APP/api/v1/admin/stats", null, ["Authorization: Bearer $tok"], false);
    check('and their admin API keys stop working as admin keys', $r['status'] === 403, (string) $r['status']);
    $page = $ab->get("$APP/user/" . hash_id($aid));
    $r = $ab->post("$APP/user/two-step/start", ['_csrf' => Browser::csrf($page['body'])]);
    preg_match('#Enter this key in the app:\s*</div>\s*<code[^>]*>([A-Z2-7 ]+)</code>#', $r['body'], $m);
    $adaSecret = str_replace(' ', '', $m[1] ?? '');
    $r = $ab->post("$APP/user/two-step/confirm", ['_csrf' => Browser::csrf($r['body']), 'code' => totp_code($adaSecret, intdiv(time(), 30))]);
    preg_match_all('#<li>([a-z2-7]{4}-[a-z2-7]{4})</li>#', $r['body'], $cm);
    $adaCodes = $cm[1];
    check('with it on, the admin pages open', path_of($ab->get("$APP/admin/users")) === '/admin/users');
    $r = (new Browser())->request('GET', "$APP/api/v1/admin/stats", null, ["Authorization: Bearer $tok"], false);
    check('and so do admin API keys', $r['status'] === 200, (string) $r['status']);
    set_setting('api_enabled', $apiWas ?? '0');
    $page = $ab->get("$APP/user/" . hash_id($aid));
    check('the profile page has no "Turn off" while it is required', body_has($page, 'asks admins to keep it on') && !body_has($page, 'user/two-step/disable'));
    $r = $ab->post("$APP/user/two-step/disable", ['_csrf' => Browser::csrf($page['body']), 'code' => $adaCodes[0] ?? '']);
    check('and it cannot be turned off', body_has($r, 'asks admins to keep two-step sign-in on') && row("SELECT totp_enabled_at FROM users WHERE id = ?", [$aid])['totp_enabled_at']);
    set_setting('twofa_admins_required', '0');
    $r = $ab->post("$APP/user/two-step/disable", ['_csrf' => Browser::csrf($r['body']), 'code' => 'nope-nope']);
    check('turning it off needs a code', body_has($r, 'still on'));
    $r = $ab->post("$APP/user/two-step/disable", ['_csrf' => Browser::csrf($r['body']), 'code' => $adaCodes[0] ?? '']);
    check('a recovery code turns it off', body_has($r, 'Two-step sign-in is off') && !row("SELECT totp_enabled_at FROM users WHERE id = ?", [$aid])['totp_enabled_at']
        && row("SELECT totp_secret FROM users WHERE id = ?", [$aid])['totp_secret'] === null);

    $page = $ab->get("$APP/admin/users/edit/$tid");
    check('Admin > Users > Edit shows it is on for a user', body_has($page, 'Two-step sign-in') && body_has($page, 'Turn it off'));
    $r = $ab->post("$APP/admin/users/two-step-reset/$tid", ['_csrf' => Browser::csrf($page['body'])]);
    check('an admin can turn it off for someone who lost their phone', body_has($r, 'Two-step sign-in is off for') && !row("SELECT totp_enabled_at FROM users WHERE id = ?", [$tid])['totp_enabled_at']);
    check('then the password alone signs them in', path_of(login(new Browser(), 'tess@example.test', 'correct horse battery')) === '/dashboard');
    $r = (new Browser())->post("$APP/admin/users/two-step-reset/$tid", ['_csrf' => '']);
    check('the reset is a form with its token', $r['status'] === 419);

    section('your data: download it');
    fresh_limits();
    $did = make_user('dana@example.test', ['name' => 'Dana Data']);
    q("UPDATE users SET bank_account_number = '9988-7766', totp_secret = 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP', recovery_codes = '[\"abc\"]' WHERE id = ?", [$did]);
    q("INSERT INTO support_tickets (user_id, name, email, subject, message, status) VALUES (?, 'Dana Data', 'dana@example.test', 'Data ticket', 'Where is my data?', 'open')", [$did]);
    q("INSERT INTO subscriptions (user_id, plan_name, amount, currency_code, duration_days, status, order_number, gateway) VALUES (?, 'Pro', 30, 'USD', 30, 'paid', 'DATA-1', 'stripe')", [$did]);
    $db = new Browser();
    login($db, 'dana@example.test', 'correct horse battery');
    $me = "$APP/user/" . hash_id($did);
    $page = $db->get($me);
    check('the profile page has a "Your data" card', body_has($page, 'Download your data') && body_has($page, 'Delete your account'));
    $r = $db->post("$APP/user/data/download", ['_csrf' => Browser::csrf($page['body'])]);
    $data = json_decode($r['body'], true);
    check('"Download your data" gives a JSON file', $r['status'] === 200 && is_array($data)
        && str_contains($r['headers']['content-disposition'][0] ?? '', 'attachment; filename="') && str_contains($r['headers']['content-disposition'][0] ?? '', '-my-data-'), substr($r['body'], 0, 200));
    check('with the account, payout details, tickets and payments', ($data['account']['email'] ?? '') === 'dana@example.test'
        && ($data['payout_details']['bank_account_number'] ?? '') === '9988-7766'
        && ($data['support_tickets'][0]['subject'] ?? '') === 'Data ticket' && ($data['payments'][0]['order_number'] ?? '') === 'DATA-1');
    $flat = strtolower($r['body']);
    check('and no secrets: no password hash, two-step key or recovery codes', !str_contains($r['body'], '$2y$') && !str_contains($r['body'], 'JBSWY3DP')
        && !str_contains($flat, '"password"') && !str_contains($flat, 'recovery_codes') && !str_contains($flat, 'totp_secret'));
    $r = (new Browser())->post("$APP/user/data/download", []);
    check('it needs the CSRF token', $r['status'] === 419);

    section('your data: delete the account');
    $was = ['webhooks_enabled' => setting_fresh('webhooks_enabled'), 'webhook_url' => setting_fresh('webhook_url'), 'webhook_events' => setting_fresh('webhook_events')];
    set_setting('webhooks_enabled', '1');
    set_setting('webhook_url', "$IDP/hooks");
    set_setting('webhook_events', 'user.deleted');
    $keep = new Browser();
    login($keep, 'dana@example.test', 'correct horse battery', true);
    $page = $db->get($me);
    $r = $db->post("$APP/user/delete", ['_csrf' => Browser::csrf($page['body']), 'confirm_email' => 'someone@example.test', 'password' => 'correct horse battery']);
    check('the email address has to be typed out', body_has($r, 'Type your email address') && row("SELECT id FROM users WHERE id = ?", [$did]));
    $r = $db->post("$APP/user/delete", ['_csrf' => Browser::csrf($r['body']), 'confirm_email' => 'DANA@example.test', 'password' => 'wrong password']);
    check('and the password has to be right', body_has($r, 'password is not correct') && row("SELECT id FROM users WHERE id = ?", [$did]));
    q("UPDATE users SET totp_enabled_at = NOW(), totp_last_step = NULL WHERE id = ?", [$did]);
    check('turning on two-step sign-in elsewhere signs this session out', path_of($db->get("$APP/dashboard")) === '/login');
    login($db, 'dana@example.test', 'correct horse battery');
    $page = $db->get("$APP/login/two-step");
    $db->post("$APP/login/two-step", ['_csrf' => Browser::csrf($page['body']), 'code' => totp_code('JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP', intdiv(time(), 30) - 1)]);
    $page = $db->get($me);
    check('the delete form then asks for a code too', str_contains($page['body'], 'id="del-code"'));
    $r = $db->post("$APP/user/delete", ['_csrf' => Browser::csrf($page['body']), 'confirm_email' => 'dana@example.test', 'password' => 'correct horse battery', 'code' => '000000']);
    check('with two-step sign-in on, so does a code from the app', body_has($r, "That code didn't work") && row("SELECT id FROM users WHERE id = ?", [$did]));
    $r = $db->post("$APP/user/delete", ['_csrf' => Browser::csrf($r['body']), 'confirm_email' => 'dana@example.test', 'password' => 'correct horse battery',
        'code' => totp_code('JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP', intdiv(time(), 30))]);
    check('with all of them the account is deleted', !row("SELECT id FROM users WHERE id = ?", [$did]) && path_of($r) === '/login' && body_has($r, 'Your account and its data have been deleted'));
    check('with its tickets and payments', !row("SELECT id FROM support_tickets WHERE user_id = ?", [$did]) && !row("SELECT id FROM subscriptions WHERE user_id = ?", [$did]));
    check('it is signed out here', path_of($db->get("$APP/dashboard")) === '/login');
    check('and on the device that was remembered', path_of($keep->get("$APP/dashboard")) === '/login' && !row("SELECT id FROM remember_tokens WHERE user_id = ?", [$did]));
    $hook = row("SELECT * FROM webhook_deliveries WHERE event = 'user.deleted' ORDER BY id DESC LIMIT 1");
    $hp = json_decode($hook['payload'] ?? '', true);
    check('other apps hear about it (user.deleted)', ($hp['data']['email'] ?? '') === 'dana@example.test' && ($hp['data']['source'] ?? '') === 'self', $hook['payload'] ?? 'none');
    foreach ($was as $k => $v) {
        set_setting($k, $v ?? '');
    }

    fresh_limits();
    $solo = make_user('solo@example.test', ['name' => 'Solo Admin', 'role' => 'Admin']);
    $sb = new Browser();
    login($sb, 'solo@example.test', 'correct horse battery');
    $sme = "$APP/user/" . hash_id($solo);
    // For a moment, the only admin there is
    $admins = array_column(q("SELECT id FROM users WHERE role = 'Admin' AND id <> ?", [$solo])->fetchAll(PDO::FETCH_ASSOC), 'id');
    q("UPDATE users SET role = 'User' WHERE role = 'Admin' AND id <> ?", [$solo]);
    $page = $sb->get($sme);
    check('the only admin is told to make another admin first', body_has($page, "You're the only admin") && !str_contains($page['body'], 'id="del-email"'));
    $r = $sb->post("$APP/user/delete", ['_csrf' => Browser::csrf($page['body']), 'confirm_email' => 'solo@example.test', 'password' => 'correct horse battery']);
    check("and can't delete their account", body_has($r, "You're the only admin") && row("SELECT id FROM users WHERE id = ?", [$solo]));
    foreach ($admins as $a) {
        q("UPDATE users SET role = 'Admin' WHERE id = ?", [$a]);
    }

    section('signed-in sessions follow the account');
    q("UPDATE users SET role = 'User' WHERE id = ?", [$solo]);
    check('a new role applies at once, without signing in again', $sb->get("$APP/admin/users")['status'] === 403);
    q("DELETE FROM users WHERE id = ?", [$solo]);
    check('an account deleted by someone else is signed out on its next page', path_of($sb->get("$APP/dashboard")) === '/login');
    fresh_limits();
    $pid = make_user('pwchange@example.test', ['name' => 'Pat Change']);
    $here = new Browser();
    $there = new Browser();
    login($here, 'pwchange@example.test', 'correct horse battery');
    login($there, 'pwchange@example.test', 'correct horse battery');
    $page = $here->get("$APP/user/" . hash_id($pid));
    $here->post("$APP/user/" . hash_id($pid), ['_csrf' => Browser::csrf($page['body']), 'name' => 'Pat Change',
        'current_password' => 'correct horse battery', 'password' => 'another new password']);
    check('changing your password keeps you signed in where you changed it', path_of($here->get("$APP/dashboard")) === '/dashboard');
    check('and signs you out everywhere else', path_of($there->get("$APP/dashboard")) === '/login');

    section('your data: an account with no password');
    fresh_limits();
    $nop = make_user('nopass@example.test', ['name' => 'Provider Only', 'password' => null, 'verified' => false]);
    q("UPDATE users SET verification_token = ?, verification_expires = DATE_ADD(NOW(), INTERVAL 10 MINUTE) WHERE id = ?", [hash('sha256', 'nopass-link'), $nop]);
    $pb = new Browser();
    $pb->get("$APP/verify/nopass-link");
    $page = $pb->get("$APP/user/" . hash_id($nop));
    check('it is not asked for a password', body_has($page, 'Delete your account') && str_contains($page['body'], 'id="del-email"') && !str_contains($page['body'], 'id="del-password"'));
    $pb->post("$APP/user/delete", ['_csrf' => Browser::csrf($page['body']), 'confirm_email' => 'nopass@example.test']);
    check('and is deleted with the email address typed out', !row("SELECT id FROM users WHERE id = ?", [$nop]));

    section('auth: each member sees times in their own time zone');
    fresh_limits();
    $tzu = make_user('tz@example.test', ['name' => 'Tz Member']);
    $tb = new Browser();
    login($tb, 'tz@example.test', 'correct horse battery');
    $tzOf = fn() => row("SELECT timezone FROM users WHERE id = ?", [$tzu])['timezone'];
    $page = $tb->get("$APP/dashboard");
    check('a page tells the server the browser\'s time zone while it is automatic', str_contains($page['body'], "Intl.DateTimeFormat().resolvedOptions().timeZone") && str_contains($page['body'], 'user/timezone'));
    $report = fn($zone) => $tb->request('POST', "$APP/user/timezone", ['_csrf' => Browser::csrf($tb->get("$APP/dashboard")['body']), 'timezone' => $zone]);
    $r = $report('America/New_York');
    check('the first report is kept, marked as automatic', $r['status'] === 204 && $tzOf() === 'auto:America/New_York', (string) $tzOf());
    $report('Europe/Paris');
    check('and follows the member to another zone', $tzOf() === 'auto:Europe/Paris');
    $report('Mars/Olympus_Mons');
    check('a zone that does not exist is ignored', $tzOf() === 'auto:Europe/Paris');
    $page = $tb->get("$APP/user/" . hash_id($tzu));
    check('the profile shows Automatic, with the zone found', str_contains($page['body'], 'id="f-timezone"') && body_has($page, 'Automatic (Europe/Paris)'));
    $tb->post("$APP/user/" . hash_id($tzu), ['_csrf' => Browser::csrf($page['body']), 'name' => 'Tz Member', 'timezone' => 'Asia/Tokyo']);
    check('a zone chosen on the profile is kept', $tzOf() === 'Asia/Tokyo');
    $report('Europe/Berlin');
    check('and the browser no longer changes it', $tzOf() === 'Asia/Tokyo');
    check('nor does the page ask the browser', !str_contains($tb->get("$APP/dashboard")['body'], 'user/timezone'));

    $appTz = setting_fresh('app_timezone') ?: 'UTC';
    q("DELETE FROM subscriptions WHERE order_number = 'LXTZ-1'");
    q("INSERT INTO subscriptions (user_id, plan_name, amount, currency_code, duration_days, status, order_number, created_at) VALUES (?, 'Tz plan', 10, 'USD', 30, 'paid', 'LXTZ-1', '2026-01-15 23:30:00')", [$tzu]);
    $expect = (new DateTime('2026-01-15 23:30:00', new DateTimeZone($appTz)))->setTimezone(new DateTimeZone('Asia/Tokyo'))->format('M j, Y');
    $billWas = setting_fresh('billing_enabled');
    set_setting('billing_enabled', '1');
    $page = $tb->get("$APP/dashboard");
    check("a payment's date is shown in the member's zone", body_has($page, $expect), "$appTz -> $expect");
    set_setting('billing_enabled', $billWas ?? '1');
    q("DELETE FROM subscriptions WHERE order_number = 'LXTZ-1'");

    $page = $tb->get("$APP/user/" . hash_id($tzu));
    $tb->post("$APP/user/" . hash_id($tzu), ['_csrf' => Browser::csrf($page['body']), 'name' => 'Tz Member', 'timezone' => '']);
    check('choosing Automatic again hands it back to the browser', $tzOf() === null);

    $tza = make_user('tzadmin@example.test', ['name' => 'Tz Admin', 'role' => 'Admin']);
    $tab = new Browser();
    login($tab, 'tzadmin@example.test', 'correct horse battery');
    $page = $tab->get("$APP/admin/users");
    $r = $tab->post("$APP/admin/impersonate/$tzu", ['_csrf' => Browser::csrf($page['body'])]);
    $tab->request('POST', "$APP/user/timezone", ['_csrf' => Browser::csrf($r['body']), 'timezone' => 'Pacific/Auckland']);
    check("an admin signed in as the member doesn't give them the admin's zone", $tzOf() === null && !str_contains($r['body'], 'user/timezone'));
    q("DELETE FROM users WHERE id IN (?, ?)", [$tzu, $tza]);
}

// ---- Social & SSO sign-in ---------------------------------------------------------------------

if (in_array('sso', $GROUPS, true)) {
    fresh_limits();
    section('buttons');
    $r = (new Browser())->get("$APP/login");
    foreach (['Google', 'GitHub', 'Microsoft', 'Apple', 'Facebook', 'Acme SSO'] as $label) {
        check("the sign-in page offers Continue with $label", body_has($r, "Continue with $label"));
    }
    check('the sign-up page offers them too', body_has((new Browser())->get("$APP/register"), 'Continue with Google'));
    set_setting('sso_facebook_enabled', '0');
    $r = (new Browser())->get("$APP/login");
    check('a provider switched off has no button', !body_has($r, 'Continue with Facebook'));
    check('and its address answers 404', (new Browser())->request('GET', "$APP/auth/facebook")['status'] === 404);
    set_setting('sso_facebook_enabled', '1');
    set_setting('sso_github_client_secret', '');
    check('a provider with keys missing has no button', !body_has((new Browser())->get("$APP/login"), 'Continue with GitHub'));
    set_setting('sso_github_client_secret', 'gh-secret');

    section('Google: a new user');
    $b = new Browser();
    $r = sso($b, 'google', ['sub' => 'g-1001', 'email' => 'Gina@Example.test', 'email_verified' => true, 'name' => 'Gina Google']);
    $u = row("SELECT * FROM users WHERE email = 'gina@example.test'");
    check('signs up and lands on the dashboard', path_of($r) === '/dashboard' && $u, path_of($r));
    check('the account is verified, has no password and is a plain user', $u && $u['email_verified_at'] && $u['password'] === null && $u['role'] === 'User' && $u['name'] === 'Gina Google');
    check('the Google account is connected to it', ($i = ident('google', 'g-1001')) && (int) $i['user_id'] === (int) $u['id']);
    $log = idp('/_control/log');
    $auth = null;
    foreach (array_reverse($log) as $e) {
        if ($e['at'] === 'authorize' && $e['p'] === 'google') {
            $auth = $e['query'];
            break;
        }
    }
    check('Google was asked with state, nonce and PKCE (S256)', $auth && strlen($auth['state']) >= 40 && strlen($auth['nonce']) >= 40 && $auth['code_challenge_method'] === 'S256');
    $r = sso(new Browser(), 'google', ['sub' => 'g-1001', 'email' => 'gina@example.test', 'email_verified' => true, 'name' => 'Gina G.']);
    check('signing in again uses the same account', path_of($r) === '/dashboard' && (int) row("SELECT COUNT(*) n FROM users WHERE email = 'gina@example.test'")['n'] === 1);

    section('state, nonce and token checks');
    $b = new Browser();
    idp('/_control/identity', ['provider' => 'google', 'sub' => 'g-1001', 'email' => 'gina@example.test', 'email_verified' => true]);
    $start = $b->request('GET', "$APP/auth/google");
    $atIdp = $b->request('GET', $start['headers']['location'][0]);
    $callback = $atIdp['headers']['location'][0];
    $r = $b->follow($b->request('GET', $callback));
    check('the callback works once', path_of($r) === '/dashboard');
    $b2 = new Browser();
    $r = $b2->get($callback);
    check('replayed in another browser it is refused', path_of($r) === '/login' && body_has($r, 'expired or was already used'));
    $r = (new Browser())->get("$APP/auth/google/callback?code=abc&state=made-up");
    check('a made-up state is refused', path_of($r) === '/login' && body_has($r, 'expired or was already used'));
    $b = new Browser();
    idp('/_control/identity', ['provider' => 'github', 'sub' => '1', 'emails' => []]);
    $start = $b->request('GET', "$APP/auth/github");
    parse_str(parse_url($start['headers']['location'][0], PHP_URL_QUERY), $gq);
    $r = $b->get("$APP/auth/google/callback?code=x&state=" . urlencode($gq['state']));
    check("a GitHub state can't finish a Google sign-in", path_of($r) === '/login' && body_has($r, 'expired or was already used'));
    foreach (['bad_nonce' => 'couldn\'t be confirmed', 'bad_aud' => 'different app', 'bad_iss' => 'unexpected issuer', 'expired' => 'has expired'] as $flag => $msg) {
        $r = sso(new Browser(), 'google', ['sub' => 'g-1001', 'email' => 'gina@example.test', 'email_verified' => true, $flag => true]);
        check("an ID token with a $flag is refused", path_of($r) === '/login' && body_has($r, $msg), strip_tags(substr($r['body'], 0, 0)));
    }
    $r = sso(new Browser(), 'google', ['sub' => 'g-1001', 'deny' => true]);
    check('pressing Cancel at Google comes back as cancelled', path_of($r) === '/login' && body_has($r, 'was cancelled'));
    set_setting('sso_google_client_secret', 'wrong-secret');
    $r = sso(new Browser(), 'google', ['sub' => 'g-1001', 'email' => 'gina@example.test', 'email_verified' => true]);
    check('a wrong client secret is explained', path_of($r) === '/login' && body_has($r, 'client ID, secret and callback URL'));
    set_setting('sso_google_client_secret', 'g-secret');
    $r = sso(new Browser(), 'google', ['sub' => 'g-2002', 'email' => 'unverified@example.test', 'email_verified' => false]);
    check('an unverified Google email is refused', path_of($r) === '/login' && body_has($r, "isn't verified") && !row("SELECT id FROM users WHERE email = 'unverified@example.test'"));

    section('matching existing accounts');
    $pw = make_user('paula@example.test', ['name' => 'Paula Password']);
    $r = sso(new Browser(), 'google', ['sub' => 'g-3003', 'email' => 'paula@example.test', 'email_verified' => true]);
    check('a verified email connects to the existing account', path_of($r) === '/dashboard' && ($i = ident('google', 'g-3003')) && (int) $i['user_id'] === $pw);
    check('and keeps its password', password_verify('correct horse battery', row("SELECT password FROM users WHERE id = ?", [$pw])['password']));
    q("UPDATE users SET totp_secret = 'JBSWY3DPEHPK3PXP', totp_enabled_at = NOW() WHERE id = ?", [$pw]);
    $r = sso(new Browser(), 'google', ['sub' => 'g-3003', 'email' => 'paula@example.test', 'email_verified' => true]);
    check('with two-step sign-in on, a provider leads to the code page, not in', path_of($r) === '/login/two-step');
    q("UPDATE users SET totp_secret = NULL, totp_enabled_at = NULL WHERE id = ?", [$pw]);
    $squat = make_user('victim@example.test', ['name' => 'Squatter', 'verified' => false, 'password' => 'attacker knows this']);
    q("INSERT INTO remember_tokens (user_id, selector, validator_hash, expires_at) VALUES (?, ?, ?, DATE_ADD(NOW(), INTERVAL 1 DAY))", [$squat, bin2hex(random_bytes(12)), str_repeat('a', 64)]);
    $r = sso(new Browser(), 'google', ['sub' => 'g-4004', 'email' => 'victim@example.test', 'email_verified' => true, 'name' => 'Real Owner']);
    $u = row("SELECT * FROM users WHERE id = ?", [$squat]);
    check('an account made by someone who never verified the address...', path_of($r) === '/dashboard' && (int) ident('google', 'g-4004')['user_id'] === $squat);
    check('...loses that password and its remembered devices', $u['password'] === null && $u['email_verified_at'] && (int) row("SELECT COUNT(*) n FROM remember_tokens WHERE user_id = ?", [$squat])['n'] === 0);
    $admin = make_user('boss@example.test', ['name' => 'Boss', 'role' => 'Admin']);
    $r = sso(new Browser(), 'google', ['sub' => 'g-5005', 'email' => 'boss@example.test', 'email_verified' => true]);
    check('an admin account is never matched by email', path_of($r) === '/login' && body_has($r, 'connect Google on your profile') && !ident('google', 'g-5005'));
    set_setting('sso_link_by_email', '0');
    make_user('nolink@example.test');
    $r = sso(new Browser(), 'google', ['sub' => 'g-6006', 'email' => 'nolink@example.test', 'email_verified' => true]);
    check('matching by email can be switched off', path_of($r) === '/login' && !ident('google', 'g-6006'));
    set_setting('sso_link_by_email', '1');
    set_setting('sso_signup_enabled', '0');
    $r = sso(new Browser(), 'google', ['sub' => 'g-7007', 'email' => 'newbie@example.test', 'email_verified' => true]);
    check('sign-ups through providers can be switched off', path_of($r) === '/login' && body_has($r, 'turned off') && !row("SELECT id FROM users WHERE email = 'newbie@example.test'"));
    set_setting('sso_signup_enabled', '1');

    section('GitHub');
    $r = sso(new Browser(), 'github', ['sub' => '424242', 'login' => 'octo-dev', 'name' => null, 'emails' => [
        ['email' => 'primary-unverified@example.test', 'primary' => true, 'verified' => false],
        ['email' => '424242+octo@users.noreply.github.com', 'primary' => false, 'verified' => true],
        ['email' => 'Octo@Example.test', 'primary' => false, 'verified' => true],
    ]]);
    $u = row("SELECT * FROM users WHERE email = 'octo@example.test'");
    check('uses a verified address (not the unverified primary or the noreply one)', path_of($r) === '/dashboard' && $u && $u['name'] === 'octo-dev', path_of($r));
    $r = sso(new Browser(), 'github', ['sub' => '515151', 'login' => 'nomail', 'emails' => [['email' => 'nope@example.test', 'primary' => true, 'verified' => false]]]);
    check('no verified address: refused', path_of($r) === '/login' && body_has($r, "didn't share an email"));

    section('Microsoft');
    $r = sso(new Browser(), 'microsoft', ['sub' => 'ms-personal', 'email' => 'mia@example.test', 'name' => 'Mia Personal']);
    check('a personal account (consumer tenant) signs up', path_of($r) === '/dashboard' && row("SELECT id FROM users WHERE email = 'mia@example.test'"));
    make_user('wanda@example.test');
    $r = sso(new Browser(), 'microsoft', ['sub' => 'ms-work-1', 'email' => 'wanda@example.test', 'tid' => '11111111-2222-3333-4444-555555555555']);
    check('a work account without xms_edov is not trusted to match an email', path_of($r) === '/login' && !ident('microsoft', 'ms-work-1'));
    $r = sso(new Browser(), 'microsoft', ['sub' => 'ms-work-2', 'email' => 'wanda@example.test', 'tid' => '11111111-2222-3333-4444-555555555555', 'xms_edov' => true]);
    check('with xms_edov it is', path_of($r) === '/dashboard' && ident('microsoft', 'ms-work-2'));
    $r = sso(new Browser(), 'microsoft', ['sub' => 'ms-info', 'email' => 'info@example.test', 'name' => 'Info Only', 'userinfo_only' => ['email', 'name']]);
    check('an email only in userinfo is found', path_of($r) === '/dashboard' && row("SELECT id FROM users WHERE email = 'info@example.test' AND name = 'Info Only'"));
    set_setting('sso_microsoft_tenant', '99999999-8888-7777-6666-555555555555');
    $r = sso(new Browser(), 'microsoft', ['sub' => 'ms-outsider', 'email' => 'outsider@example.test', 'tid' => '11111111-2222-3333-4444-555555555555', 'xms_edov' => true]);
    check('a single-organization setup refuses other organizations', path_of($r) === '/login' && body_has($r, 'different organization'));
    set_setting('sso_microsoft_tenant', 'common');

    section('Apple (form_post)');
    $b = new Browser();
    $GLOBALS['LAST_FORM_POST'] = null;
    $r = sso($b, 'apple', ['sub' => '000123.apple', 'email' => 'abc123@privaterelay.appleid.com', 'email_verified' => 'true', 'apple_user' => ['name' => ['firstName' => 'Ada', 'lastName' => 'Apple']]]);
    $post = $GLOBALS['LAST_FORM_POST'];
    check("Apple's POST back is turned into a GET without touching the session", $post && $post['status'] === 303 && empty($post['headers']['set-cookie']) && str_starts_with($post['headers']['location'][0], 'callback?'));
    $u = row("SELECT * FROM users WHERE email = 'abc123@privaterelay.appleid.com'");
    check('signs up with the name Apple sends only the first time', path_of($r) === '/dashboard' && $u && $u['name'] === 'Ada Apple', path_of($r));
    check('the signed client secret (ES256) was accepted by "Apple"', ident('apple', '000123.apple') !== null);
    set_setting('sso_apple_private_key', "-----BEGIN PRIVATE KEY-----\nnot a key\n-----END PRIVATE KEY-----");
    $r = sso(new Browser(), 'apple', ['sub' => '000999.apple', 'email' => 'x@example.test', 'email_verified' => true]);
    check('an unreadable .p8 key is explained', path_of($r) === '/login' && body_has($r, 'private key'));
    set_setting('sso_apple_private_key', $applePem);
    q("DELETE FROM rate_limits");

    section('Facebook');
    $r = sso(new Browser(), 'facebook', ['sub' => '10223344', 'email' => 'fiona@example.test', 'name' => 'Fiona Facebook']);
    check('signs up (token by GET, profile with appsecret_proof)', path_of($r) === '/dashboard' && row("SELECT id FROM users WHERE email = 'fiona@example.test'"));
    $r = sso(new Browser(), 'facebook', ['sub' => '10229999', 'name' => 'No Email']);
    check('no email shared: refused', path_of($r) === '/login' && body_has($r, "didn't share an email"));

    section('OpenID Connect (any provider)');
    $r = sso(new Browser(), 'oidc', ['sub' => 'oidc-77', 'email' => 'olga@example.test', 'email_verified' => true, 'given_name' => 'Olga', 'family_name' => 'Okta']);
    check('signs up via discovery, client_secret_basic and PKCE', path_of($r) === '/dashboard' && row("SELECT id FROM users WHERE email = 'olga@example.test' AND name = 'Olga Okta'"), path_of($r));
    $basic = false;
    foreach (idp('/_control/log') as $e) {
        if ($e['at'] === 'token' && $e['p'] === 'oidc') {
            $basic = $e['basic'];
        }
    }
    check('the client authenticated with HTTP Basic, as the provider asked', $basic === true);
    $r = sso(new Browser(), 'oidc', ['sub' => 'oidc-78', 'email' => 'nover@example.test']);
    check('no email_verified claim: refused by default', path_of($r) === '/login');
    set_setting('sso_oidc_trust_email', '1');
    $r = sso(new Browser(), 'oidc', ['sub' => 'oidc-78', 'email' => 'nover@example.test']);
    check('unless the admin trusts that provider', path_of($r) === '/dashboard');
    set_setting('sso_oidc_trust_email', '0');
    $r = sso(new Browser(), 'oidc', ['sub' => 'oidc-79', 'email' => 'swap@example.test', 'email_verified' => true, 'userinfo_sub' => 'someone-else', 'userinfo_only' => ['email', 'email_verified']]);
    check('userinfo for a different subject is ignored', path_of($r) === '/login' && !row("SELECT id FROM users WHERE email = 'swap@example.test'"));

    section('connect and disconnect on the profile page');
    fresh_limits();
    $pid = make_user('linker@example.test', ['name' => 'Link Er']);
    $b = new Browser();
    login($b, 'linker@example.test', 'correct horse battery');
    $page = $b->get("$APP/user/" . hash_id($pid));
    check('the profile lists connected accounts', body_has($page, 'Connected accounts') && body_has($page, 'Not connected'));
    idp('/_control/identity', ['provider' => 'github', 'sub' => '777001', 'login' => 'linker', 'emails' => [['email' => 'different@example.test', 'primary' => true, 'verified' => true]]]);
    $r = $b->post("$APP/auth/github/link", ['_csrf' => Browser::csrf($page['body'])]);
    check('Connect links GitHub (any email) to this account', body_has($r, 'GitHub is connected') && (int) ident('github', '777001')['user_id'] === $pid);
    $gh = new Browser();
    $r = sso($gh, 'github', ['sub' => '777001', 'login' => 'linker', 'emails' => [['email' => 'different@example.test', 'primary' => true, 'verified' => true]]]);
    check('and then signs in to it', path_of($r) === '/dashboard' && $gh->request('GET', "$APP/user/" . hash_id($pid))['status'] === 200);
    $other = new Browser();
    login($other, 'paula@example.test', 'correct horse battery');
    $op = $other->get("$APP/user/" . hash_id($pw));
    idp('/_control/identity', ['provider' => 'github', 'sub' => '777001', 'emails' => []]);
    $r = $other->post("$APP/auth/github/link", ['_csrf' => Browser::csrf($op['body'])]);
    check("someone else's GitHub account can't be connected", body_has($r, 'already connected to another account') && (int) ident('github', '777001')['user_id'] === $pid);
    $r = (new Browser())->request('POST', "$APP/auth/github/link", ['_csrf' => 'x']);
    check('Connect without a CSRF token is refused', $r['status'] === 419);
    $page = $b->get("$APP/user/" . hash_id($pid));
    $r = $b->post("$APP/auth/github/unlink", ['_csrf' => Browser::csrf($page['body'])]);
    check('Disconnect removes it', body_has($r, 'GitHub is disconnected') && !ident('github', '777001'));
    $gina = row("SELECT id FROM users WHERE email = 'gina@example.test'")['id'];
    $gb = new Browser();
    sso($gb, 'google', ['sub' => 'g-1001', 'email' => 'gina@example.test', 'email_verified' => true]);
    $gp = $gb->get("$APP/user/" . hash_id($gina));
    check('an account without a password is offered "Set a password"', body_has($gp, 'Set a password') && !body_has($gp, 'Current password'));
    $r = $gb->post("$APP/auth/google/unlink", ['_csrf' => Browser::csrf($gp['body'])]);
    check("its only sign-in method can't be disconnected", body_has($r, 'Set a password first') && ident('google', 'g-1001'));
    $r = $gb->post("$APP/user/" . hash_id($gina), ['_csrf' => Browser::csrf($r['body']), 'name' => 'Gina Google', 'password' => 'gina sets one now']);
    check('it can set a password without knowing an old one', body_has($r, 'password updated') && path_of(login(new Browser(), 'gina@example.test', 'gina sets one now')) === '/dashboard');
}

// ---- Payments --------------------------------------------------------------------------------

// A Bayarcash record signed the way Bayarcash signs it (with $secret).
function bc_sign(array $f, $secret)
{
    $keys = ['record_type', 'transaction_id', 'exchange_reference_number', 'exchange_transaction_id', 'order_number', 'currency',
        'amount', 'payer_name', 'payer_email', 'payer_bank_name', 'status', 'status_description'];
    $p = [];
    foreach ($keys as $k) {
        if (isset($f[$k]) && (string) $f[$k] !== '') {
            $p[$k] = (string) $f[$k];
        }
    }
    ksort($p);
    $f['checksum'] = hash_hmac('sha256', implode('|', $p), $secret);
    return $f;
}

// What Bayarcash sends when an order is paid (status 3).
function bc_paid($order, $amount, array $extra = [])
{
    return $extra + ['record_type' => 'transaction', 'transaction_id' => 'T' . substr(md5($order . $amount), 0, 10),
        'order_number' => $order, 'currency' => 'MYR', 'amount' => number_format($amount, 2, '.', ''),
        'payer_name' => 'Pay Er', 'payer_email' => 'payer@example.test', 'status' => '3', 'status_description' => 'Approved'];
}

function pending_sub($uid, $order, $amount, $days = 30)
{
    q("DELETE FROM subscriptions WHERE order_number = ?", [$order]);
    q("INSERT INTO subscriptions (user_id, plan_name, amount, currency_code, duration_days, status, order_number) VALUES (?, ?, ?, 'MYR', ?, 'pending', ?)",
        [$uid, "$days Days Access", $amount, $days, $order]);
}

function pending_order($order, $total)
{
    q("DELETE FROM orders WHERE order_number = ?", [$order]);
    q("INSERT INTO orders (order_number, token, product_name, buyer_email, currency_code, subtotal, total, gateway, status) VALUES (?, ?, 'Test thing', 'payer@example.test', 'MYR', ?, ?, 'bayarcash', 'pending')",
        [$order, bin2hex(random_bytes(16)), $total, $total]);
}

if (in_array('payments', $GROUPS, true)) {
    section('payments: money in every currency');
    check('each currency has its own decimals', currency_decimals('USD') === 2 && currency_decimals('jpy') === 0 && currency_decimals('KWD') === 3);
    check('and its own step in a price box', currency_step('JPY') === '1' && currency_step('USD') === '0.01' && currency_step('KWD') === '0.001');
    check('amounts show with them', str_contains(format_currency(1234.5, 'KWD'), '1,234.500') && str_contains(format_currency(2900, 'JPY'), '2,900') && !str_contains(format_currency(2900, 'JPY'), '.'));
    check('and count in minor units the same way', money_to_minor(5.995, 'KWD') === 5995 && money_to_minor(2900, 'JPY') === 2900 && money_to_minor(49.9, 'USD') === 4990);
    q("DELETE FROM orders WHERE order_number = 'ORD-TEST-KWD'");
    q("INSERT INTO orders (order_number, token, product_name, buyer_email, currency_code, subtotal, total, gateway, status) VALUES ('ORD-TEST-KWD', 'tok', 'Kit', 'k@example.test', 'KWD', 5.995, 123456789.995, 'stripe', 'pending')");
    $kwd = row("SELECT subtotal, total FROM orders WHERE order_number = 'ORD-TEST-KWD'");
    check('an order keeps all three decimals, and large amounts', $kwd['subtotal'] === '5.995' && $kwd['total'] === '123456789.995', json_encode($kwd));
    q("DELETE FROM orders WHERE order_number = 'ORD-TEST-KWD'");

    section('payments: the prices on the home page are the real ones');
    $plan = ['amount' => 99, 'prices' => json_encode(['USD' => '99', 'JPY' => '14800']), 'normal_discount_type' => 'percentage', 'normal_discount_value' => 20];
    $o = plan_offer($plan, 'USD');
    check("a plan's discount is worked out in one place, for every page and checkout", $o['price'] == 79.2 && $o['was'] == 99 && $o['sale'] === null);
    check('in each currency, rounded to its decimals', plan_offer($plan, 'JPY')['price'] == 11840
        && plan_offer(['amount' => 10, 'normal_discount_type' => 'percentage', 'normal_discount_value' => 33.333], 'USD')['price'] == 6.67);
    $oldModel = setting_fresh('pricing_model');
    $oldDaily = setting_fresh('daily_price');
    set_setting('pricing_model', 'flexible');
    set_setting('daily_price', '1.25');
    $home = (new Browser())->get("$APP/");
    check('pay as you go: the daily price', body_has($home, '1.25') && body_has($home, '/ day'));
    set_setting('pricing_model', 'fixed');
    q("INSERT INTO subscription_plans (name, amount, duration_days, features, is_active) VALUES ('Test Plan', 12.34, 30, ?, 1)", ["\u{2705} First thing\n- Second thing"]);
    $tp = (int) db()->lastInsertId();
    $home = (new Browser())->get("$APP/");
    check('plans: each with its price, its period and its features (without their own bullets)',
        body_has($home, 'Test Plan') && body_has($home, '12.34') && body_has($home, '/ month') && body_has($home, '</i> First thing</li>') && body_has($home, '</i> Second thing</li>'));
    q("DELETE FROM subscription_plans WHERE id = ?", [$tp]);
    set_setting('pricing_model', $oldModel ?? 'flexible');
    set_setting('daily_price', $oldDaily ?? '1.00');

    section('payments: Bayarcash callbacks');
    fresh_limits();
    $SECRET = 'bc-test-secret';
    foreach ([
        'billing_enabled' => '1', 'pricing_model' => 'flexible', 'daily_price' => '1.00', 'discount_enabled' => '0', 'campaign_enabled' => '0',
        'gateway_bayarcash_enabled' => '1', 'gateway_stripe_enabled' => '0', 'bayarcash_sandbox' => '1',
        'bayarcash_api_secret_sandbox' => '', 'bayarcash_api_token_sandbox' => '', 'bayarcash_base_uri_sandbox' => 'http://127.0.0.1:9/',
        'payment_debug' => '0', 'affiliate_enabled' => '0', 'store_enabled' => '1',
        'stripe_sandbox' => '1', 'stripe_webhook_secret_test' => 'whsec_test', 'stripe_sk_test' => '',
    ] as $k => $v) {
        set_setting($k, $v);
    }
    $buyer = make_user('buyer@example.test', ['name' => 'Bea Buyer']);
    q("DELETE FROM subscriptions WHERE order_number LIKE 'TX-TEST-%'");
    $hook = function ($fields) use ($APP) {
        return (new Browser())->request('POST', "$APP/subscription/webhook", $fields);
    };
    $sub = function ($order) {
        return row("SELECT * FROM subscriptions WHERE order_number = ?", [$order]);
    };
    $expiry = function () use ($buyer) {
        return row("SELECT expires_at FROM users WHERE id = ?", [$buyer])['expires_at'];
    };

    pending_sub($buyer, 'TX-TEST-1', 30.00);
    $r = $hook(bc_sign(bc_paid('TX-TEST-1', 30.00), ''));
    check('with no API secret set, a "paid" callback is refused', $r['status'] === 503 && $sub('TX-TEST-1')['status'] === 'pending', $r['status']);
    set_setting('bayarcash_api_secret_sandbox', $SECRET);
    $r = $hook(bc_sign(bc_paid('TX-TEST-1', 30.00), 'not-the-secret'));
    check('a callback signed with another secret is refused', $r['status'] === 400 && $sub('TX-TEST-1')['status'] === 'pending', $r['status']);
    $hook(bc_sign(bc_paid('TX-TEST-1', 1.00), $SECRET));
    check('a signed "paid" for a smaller amount grants nothing', $sub('TX-TEST-1')['status'] === 'failed' && $expiry() === null, $sub('TX-TEST-1')['status']);
    pending_sub($buyer, 'TX-TEST-2', 30.00);
    $hook(bc_sign(bc_paid('TX-TEST-2', 30.00, ['currency' => 'USD']), $SECRET));
    check('...nor one in another currency', $sub('TX-TEST-2')['status'] === 'failed' && $expiry() === null);
    pending_sub($buyer, 'TX-TEST-3', 30.00);
    $r = $hook(bc_sign(bc_paid('TX-TEST-3', 30.00), $SECRET));
    $e1 = $expiry();
    check("a signed \"paid\" for the order's amount grants its 30 days", $r['status'] === 200 && $sub('TX-TEST-3')['status'] === 'paid' && $e1 && abs(strtotime($e1) - strtotime('+30 days')) < 300, "$r[status] $e1");
    $hook(bc_sign(bc_paid('TX-TEST-3', 30.00), $SECRET));
    check('the same callback again adds no more days', $expiry() === $e1);

    section('payments: the address the buyer comes back to');
    pending_sub($buyer, 'TX-TEST-4', 30.00);
    $anon = new Browser();
    $r = $anon->get("$APP/subscription/callback?" . http_build_query(bc_sign(bc_paid('TX-TEST-4', 30.00), $SECRET)));
    check('it records the payment', $sub('TX-TEST-4')['status'] === 'paid');
    check('but signs no one in (the address stays in browser history)', path_of($r) === '/login' && path_of($anon->get("$APP/dashboard")) === '/login', path_of($r));
    $b = new Browser();
    login($b, 'buyer@example.test', 'correct horse battery');
    pending_sub($buyer, 'TX-TEST-5', 30.00);
    $first = $b->request('POST', "$APP/subscription/callback", bc_sign(bc_paid('TX-TEST-5', 30.00), $SECRET), [], false);
    check("a gateway's POST back is bounced to a GET before any session starts", $first['status'] === 303 && empty($first['headers']['set-cookie']), $first['status']);
    $r = $b->follow($first);
    check('so the buyer comes back still signed in, to their plan page', path_of($r) === '/subscription' && $sub('TX-TEST-5')['status'] === 'paid', path_of($r));
    $keepPixel = ['meta_pixel_id_registered' => setting_fresh('meta_pixel_id_registered'), 'consent_mode' => setting_fresh('consent_mode')];
    set_setting('meta_pixel_id_registered', '123456789012345');
    set_setting('consent_mode', 'off');
    pending_sub($buyer, 'TX-TEST-7', 30.00);
    $r = $b->follow($b->request('POST', "$APP/subscription/callback", bc_sign(bc_paid('TX-TEST-7', 30.00), $SECRET), [], false));
    check("there, the members' pixel reports the purchase, with the order number to count it once",
        path_of($r) === '/subscription' && body_has($r, "fbq('track', 'Purchase'") && body_has($r, 'eventID: "TX-TEST-7"'));
    $r = $b->get("$APP/subscription");
    check('and only once', body_has($r, 'fbevents.js') && !body_has($r, "fbq('track', 'Purchase'"));
    foreach ($keepPixel as $k => $v) {
        set_setting($k, (string) $v);
    }
    set_setting('payment_debug', '1');
    $expected = bc_sign(bc_paid('TX-TEST-6', 30.00), $SECRET)['checksum'];
    $r = $b->get("$APP/subscription/callback?" . http_build_query(bc_paid('TX-TEST-6', 30.00) + ['checksum' => str_repeat('0', 64)]));
    check('the payment debug panel never shows the checksum it expects', body_has($r, 'Payment debug info') && body_has($r, 'does not match') && !str_contains($r['body'], $expected));
    set_setting('payment_debug', '0');

    section('payments: checkout');
    $page = $b->get("$APP/subscription");
    $r = $b->post("$APP/subscription/checkout", ['_csrf' => Browser::csrf($page['body']), 'days' => '30', 'gateway' => 'stripe']);
    check("a gateway the admin turned off can't be used", path_of($r) === '/subscription' && body_has($r, 'Please choose a payment method')
        && !row("SELECT id FROM subscriptions WHERE user_id = ? AND status = 'pending'", [$buyer]), path_of($r));
    $siteCurrency = [setting_fresh('currency_code'), setting_fresh('currency_symbol')];
    set_setting('currency_code', 'USD');
    set_setting('currency_symbol', '$');
    $r = $b->post("$APP/subscription/checkout", ['_csrf' => Browser::csrf($r['body']), 'days' => '30', 'gateway' => 'bayarcash']);
    check('Bayarcash (MYR only) is turned away for a site priced in USD', body_has($r, "Bayarcash can't take payments in USD"));
    set_setting('currency_code', 'MYR');
    set_setting('currency_symbol', 'RM');
    $r = $b->post("$APP/subscription/checkout", ['_csrf' => Browser::csrf($r['body']), 'days' => '30', 'gateway' => 'bayarcash']);
    check("a payment that can't start says so, without the gateway's error text", body_has($r, 'Could not start the payment') && !body_has($r, 'CURL') && !body_has($r, '127.0.0.1:9'));
    check('...and leaves no pending order behind', !row("SELECT id FROM subscriptions WHERE user_id = ? AND status = 'pending'", [$buyer]));
    set_setting('currency_code', $siteCurrency[0] ?? 'USD');
    set_setting('currency_symbol', $siteCurrency[1] ?? '$');
    $r = $b->get("$APP/subscription?error=" . urlencode('Call +1 555 to renew'));
    check('the plan page does not print text from the address bar', !body_has($r, 'Call +1 555'));
    $r = $b->post("$APP/subscription/redeem", ['_csrf' => Browser::csrf($r['body']), 'order_number' => 'BC-123']);
    check('redeeming an order needs the Bayarcash API token set', body_has($r, 'Redeeming is not available'));
    $keepRedeem = ['bayarcash_api_token_sandbox' => setting_fresh('bayarcash_api_token_sandbox'), 'bayarcash_redeem_portals' => setting_fresh('bayarcash_redeem_portals'), 'extension_enabled' => setting_fresh('extension_enabled')];
    set_setting('bayarcash_api_token_sandbox', 'test-token');
    set_setting('extension_enabled', '1');
    set_setting('bayarcash_redeem_portals', '');
    $r = $b->get("$APP/subscription");
    $r2 = $b->post("$APP/subscription/redeem", ['_csrf' => Browser::csrf($r['body']), 'order_number' => 'BC-124']);
    check('...and a payment link portal listed: with none, no box is shown and nothing can be redeemed',
        !body_has($r, 'Already paid through a payment link?') && body_has($r2, 'Redeeming is not available'));
    set_setting('bayarcash_redeem_portals', 'Lifetime Link');
    pending_order('ORD-REDEEM-1', 5.00);
    $r = $b->get("$APP/subscription");
    $r2 = $b->post("$APP/subscription/redeem", ['_csrf' => Browser::csrf($r['body']), 'order_number' => 'ORD-REDEEM-1']);
    check("with one, the box is offered, but an order from the site's own store can't be redeemed",
        body_has($r, 'Already paid through a payment link?') && body_has($r2, 'not paid through a payment link')
        && (int) row("SELECT extension FROM users WHERE id = ?", [$buyer])['extension'] === 0);
    q("DELETE FROM orders WHERE order_number = 'ORD-REDEEM-1'");
    foreach ($keepRedeem as $k => $v) {
        set_setting($k, (string) $v);
    }

    section('payments: "Manage billing"');
    $portalWas = setting_fresh('stripe_portal_url');
    set_setting('stripe_portal_url', '');
    $page = $b->get("$APP/subscription");
    check('with no Stripe customer and no link set, there is no button', !str_contains($page['body'], 'subscription/billing"'));
    $r = $b->post("$APP/subscription/billing", ['_csrf' => Browser::csrf($page['body'])]);
    check('and the address says so', path_of($r) === '/subscription' && body_has($r, "no billing page to open"));
    set_setting('stripe_portal_url', 'https://billing.example.test/p/login/abc');
    $page = $b->get("$APP/subscription");
    check('with a link set in Settings, the plan page and dashboard have the button', str_contains($page['body'], 'subscription/billing"') && body_has($page, 'Manage billing')
        && str_contains($b->get("$APP/dashboard")['body'], 'subscription/billing"'));
    $r = $b->request('POST', "$APP/subscription/billing", ['_csrf' => Browser::csrf($page['body'])]);
    check('it opens that link', $r['status'] === 303 && ($r['headers']['location'][0] ?? '') === 'https://billing.example.test/p/login/abc', (string) $r['status']);
    set_setting('stripe_portal_url', 'javascript:alert(1)');
    $r = $b->request('POST', "$APP/subscription/billing", ['_csrf' => Browser::csrf($page['body'])]);
    check('only an https:// link', $r['status'] !== 303 || !str_starts_with($r['headers']['location'][0] ?? '', 'javascript'));
    check('it is a form with its token', $b->request('POST', "$APP/subscription/billing", [])['status'] === 419);
    set_setting('stripe_portal_url', $portalWas ?? '');

    section('payments: Stripe webhooks');
    $body = json_encode(['id' => 'evt_test', 'type' => 'test.ping', 'data' => ['object' => []]]);
    $stripeSig = function ($t) use ($body) {
        return 't=' . $t . ',v1=' . hash_hmac('sha256', $t . '.' . $body, 'whsec_test');
    };
    $stripeSend = function ($header) use ($APP, $body) {
        return (new Browser())->request('POST', "$APP/subscription/stripe-webhook", $body, ['Content-Type: application/json', 'Stripe-Signature: ' . $header]);
    };
    check('an event signed now is accepted', $stripeSend($stripeSig(time()))['status'] === 200);
    check('the same event signed 10 minutes ago is refused (no replays)', $stripeSend($stripeSig(time() - 600))['status'] === 400);
    check('a wrong signature is refused', $stripeSend('t=' . time() . ',v1=' . str_repeat('a', 64))['status'] === 400);

    section('payments: store orders');
    $shook = function ($fields) use ($APP) {
        return (new Browser())->request('POST', "$APP/store/webhook", $fields);
    };
    $ord = function ($n) {
        return row("SELECT * FROM orders WHERE order_number = ?", [$n]);
    };
    pending_order('ORD-TEST-1', 50.00);
    check('an unsigned store callback is refused', $shook(bc_paid('ORD-TEST-1', 50.00))['status'] === 400 && $ord('ORD-TEST-1')['status'] === 'pending');
    $shook(bc_sign(bc_paid('ORD-TEST-1', 5.00), $SECRET));
    check('a signed "paid" for less than the order delivers nothing', $ord('ORD-TEST-1')['status'] === 'failed');
    pending_order('ORD-TEST-2', 50.00);
    $shook(bc_sign(bc_paid('ORD-TEST-2', 50.00), $SECRET));
    check('the right amount marks the order paid', $ord('ORD-TEST-2')['status'] === 'paid');

    section('payments: store prices per currency, stock and products');
    $keepStore = [];
    foreach (['currency_map', 'store_currency_switcher', 'tax_enabled', 'tax_store', 'tax_plans', 'tax_included', 'tax_rules', 'tax_default_rate', 'tax_default_name', 'tax_reverse_charge', 'store_fee_enabled', 'store_fee_percent', 'store_fee_fixed', 'pricing_model', 'store_page_prefix'] as $k) {
        $keepStore[$k] = setting_fresh($k);
    }
    set_setting('currency_map', json_encode([['code' => 'MYR', 'symbol' => 'RM', 'enabled' => true, 'is_default' => true], ['code' => 'USD', 'symbol' => '$', 'enabled' => true]]));
    set_setting('store_currency_switcher', '1');
    set_setting('store_page_prefix', 'p');
    foreach (['tax_enabled' => '1', 'tax_store' => '1', 'tax_plans' => '0', 'tax_included' => '0', 'tax_rules' => '[]', 'tax_default_rate' => '10', 'tax_default_name' => 'Tax', 'tax_reverse_charge' => '0',
        'store_fee_enabled' => '1', 'store_fee_percent' => '0', 'store_fee_fixed' => json_encode(['MYR' => '1'])] as $k => $v) {
        set_setting($k, $v);
    }
    q("DELETE FROM orders WHERE buyer_email = 'shop@example.test' OR order_number IN ('ORD-STOCK-1', 'ORD-KEY-1')");
    q("DELETE FROM custom_pages WHERE slug = 'lx-test-shop'");
    q("INSERT INTO custom_pages (slug, title, content, is_active, checkout_items) VALUES ('lx-test-shop', 'Test shop', '<p>Shop</p>', 1, ?)", [json_encode([
        ['name' => 'Sticker', 'prices' => ['MYR' => '20', 'USD' => '5'], 'stock_enabled' => true, 'stock_qty' => 5, 'qty_enabled' => true],
        ['name' => 'Ebook', 'prices' => ['USD' => '9'], 'delivery_type' => 'text', 'delivery_content' => 'lx-ebook-link'],
    ])]);
    $shopId = (int) db()->lastInsertId();
    $shop = new Browser();
    $pg = $shop->get("$APP/p/lx-test-shop");
    check("an item with no price in the shopper's currency says it isn't sold in it, never \"free\"",
        $pg['status'] === 200 && body_has($pg, 'Not sold in MYR') && !body_has($pg, '>Free<'));
    check('the box shows the tax and the payment fee that checkout adds', body_has($pg, '"default":[10,"Tax"]') && body_has($pg, 'id="ckTaxRow"') && body_has($pg, 'Payment fee'));
    $co1 = $shop->request('POST', "$APP/store/checkout", ['_csrf' => Browser::csrf($pg['body']), 'page' => 'lx-test-shop', 'gateway' => 'bayarcash',
        'buyer_email' => 'shop@example.test', 'buyer_name' => 'Shop Per', 'item_qty' => [0 => 0, 1 => 1]]);
    check('and checkout will not sell it in that currency', in_array($co1['status'], [302, 303], true) && !row("SELECT id FROM orders WHERE buyer_email = 'shop@example.test'"), $co1['status']);

    q("INSERT INTO orders (order_number, token, page_id, product_name, buyer_email, currency_code, subtotal, total, gateway, status, items) VALUES ('ORD-STOCK-1', 'tok-stock-1', ?, 'Sticker', 'payer@example.test', 'MYR', 40, 40, 'bayarcash', 'pending', ?)",
        [$shopId, json_encode([['index' => 0, 'name' => 'Sticker', 'unit' => 20, 'qty' => 2, 'total' => 40, 'delivery_type' => 'none', 'delivery_content' => '']])]);
    $stockLeft = function () use ($shopId) {
        return json_decode(row("SELECT checkout_items FROM custom_pages WHERE id = ?", [$shopId])['checkout_items'], true)[0]['stock_qty'] ?? null;
    };
    $shook(bc_sign(bc_paid('ORD-STOCK-1', 40.00), $SECRET));
    check('a paid order takes its items off the stock count', $ord('ORD-STOCK-1')['status'] === 'paid' && $stockLeft() === 3, json_encode([$ord('ORD-STOCK-1')['status'], $stockLeft()]));
    $shook(bc_sign(bc_paid('ORD-STOCK-1', 40.00), $SECRET));
    check('...once, however often the payment service says so', $stockLeft() === 3);

    $sa = new Browser();
    make_user('storeadmin@example.test', ['name' => 'Store Admin', 'role' => 'Admin']);
    login($sa, 'storeadmin@example.test', 'correct horse battery');
    $list = $sa->get("$APP/admin/store/products");
    $form = $sa->get("$APP/admin/store/products/create");
    check('the admin has a Products page in the store menu', $list['status'] === 200 && body_has($list, 'admin/store/products/create') && $form['status'] === 200);
    q("DELETE p, k FROM products p LEFT JOIN product_keys k ON k.product_id = p.id WHERE p.slug = 'lx-test-key'");
    $sa->post("$APP/admin/store/products/create", ['_csrf' => Browser::csrf($form['body']), 'name' => 'LX test key', 'slug' => 'lx-test-key',
        'prices' => ['MYR' => '30'], 'is_active' => '1', 'delivery_type' => 'keys', 'new_keys' => "KEY-AAA\nKEY-BBB"]);
    $prod = row("SELECT * FROM products WHERE slug = 'lx-test-key'");
    check('a product made there keeps its price and its licence keys', $prod && (float) $prod['amount'] == 30
        && (int) row("SELECT COUNT(*) c FROM product_keys WHERE product_id = ?", [$prod['id'] ?? 0])['c'] === 2);
    $cat = $shop->get("$APP/store");
    check('it is in the store, at its price', body_has($cat, 'LX test key') && body_has($cat, '30.00'));
    $sc = $shop->request('POST', "$APP/store/set-currency", ['_csrf' => Browser::csrf($cat['body']), 'currency' => 'USD', 'redirect' => "$APP/store"]);
    $pp = $shop->get("$APP/store/lx-test-key");
    check('in a currency it has no price in, it is not sold (not charged as 30 dollars)', body_has($pp, 'Not sold in USD') && !body_has($pp, 'name="buyer_email"'),
        json_encode([body_has($pp, 'Not sold in USD'), body_has($pp, 'name="buyer_email"'), body_has($pp, 'Not sold in MYR'), $pp['status'], preg_match('/selected>([A-Z]{3})/', $pp['body'], $m) ? $m[1] : '']));
    $co2 = $shop->request('POST', "$APP/store/checkout", ['_csrf' => Browser::csrf($pp['body']), 'slug' => 'lx-test-key', 'gateway' => 'bayarcash',
        'buyer_email' => 'shop@example.test', 'buyer_name' => 'Shop Per']);
    check('...even when checkout is asked directly', in_array($co2['status'], [302, 303], true) && !row("SELECT id FROM orders WHERE buyer_email = 'shop@example.test'"), $co2['status']);
    q("INSERT INTO orders (order_number, token, product_id, product_name, buyer_email, currency_code, subtotal, total, gateway, status) VALUES ('ORD-KEY-1', 'tok-key-1', ?, 'LX test key', 'payer@example.test', 'MYR', 30, 30, 'bayarcash', 'pending')", [$prod['id'] ?? 0]);
    $shook(bc_sign(bc_paid('ORD-KEY-1', 30.00), $SECRET));
    check('a paid order gets the next licence key', ($ord('ORD-KEY-1')['delivered'] ?? '') === 'KEY-AAA'
        && (int) row("SELECT COUNT(*) c FROM product_keys WHERE product_id = ? AND order_id IS NULL", [$prod['id'] ?? 0])['c'] === 1);
    q("UPDATE product_keys SET order_id = 0 WHERE product_id = ? AND order_id IS NULL", [$prod['id'] ?? 0]);
    $shop->request('POST', "$APP/store/set-currency", ['_csrf' => Browser::csrf($cat['body']), 'currency' => 'MYR', 'redirect' => "$APP/store"]);
    check('with no keys left, it says it is sold out', body_has($shop->get("$APP/store/lx-test-key"), 'Sold out'));

    set_setting('pricing_model', 'fixed');
    q("DELETE FROM subscription_plans WHERE name = 'LX USD only'");
    q("INSERT INTO subscription_plans (name, amount, prices, duration_days, is_active) VALUES ('LX USD only', 9, ?, 30, 1)", [json_encode(['USD' => '9'])]);
    $usdPlan = (int) db()->lastInsertId();
    $mu = make_user('myr@example.test', ['name' => 'Ringgit User']);
    q("UPDATE users SET currency_code = 'MYR', currency_symbol = 'RM' WHERE id = ?", [$mu]);
    $mb = new Browser();
    login($mb, 'myr@example.test', 'correct horse battery');
    $sp = $mb->get("$APP/subscription");
    $r = $mb->post("$APP/subscription/checkout", ['_csrf' => Browser::csrf($sp['body']), 'plan_id' => $usdPlan, 'gateway' => 'bayarcash']);
    check("a plan with no price in the member's currency is not offered, nor charged in it",
        !body_has($sp, 'LX USD only') && body_has($r, 'no price in MYR') && !row("SELECT id FROM subscriptions WHERE user_id = ?", [$mu]));

    q("DELETE FROM subscription_plans WHERE id = ?", [$usdPlan]);
    q("DELETE p, k FROM products p LEFT JOIN product_keys k ON k.product_id = p.id WHERE p.slug = 'lx-test-key'");
    q("DELETE FROM custom_pages WHERE id = ?", [$shopId]);
    q("DELETE FROM orders WHERE buyer_email = 'shop@example.test' OR order_number IN ('ORD-STOCK-1', 'ORD-KEY-1')");
    foreach ($keepStore as $k => $v) {
        set_setting($k, (string) $v);
    }

    section('payments: a payment method added in payments/ (Example Pay)');
    // The example gateway, run against the stand-in for its service in tests/fake-idp.php
    $ROOT = dirname(__DIR__);
    @mkdir("$ROOT/payments", 0755, true);
    copy("$ROOT/payments/examples/ExampleGateway.php", "$ROOT/payments/ExampleGateway.php");
    $WH = 'whsec_example';
    idp('/_control/pay', ['secret_key' => 'sk_test_example']);
    foreach (['gateway_example_enabled' => '0', 'pay_example_secret_key' => '', 'pay_example_webhook_secret' => '',
        'pay_example_api_url' => "$IDP/pay/v1", 'currency_code' => 'USD', 'currency_symbol' => '$', 'currency_map' => '',
        'gateway_bayarcash_enabled' => '0'] as $k => $v) {
        set_setting($k, $v);
    }
    $adm = new Browser();
    make_user('payadmin@example.test', ['name' => 'Pay Admin', 'role' => 'Admin']);
    login($adm, 'payadmin@example.test', 'correct horse battery');
    $page = $adm->get("$APP/admin/settings");
    check('Settings shows a card for it, with its settings and its notification address',
        body_has($page, 'Example Pay') && body_has($page, 'name="pay_example_secret_key"') && body_has($page, "$APP/pay/example/notify"));
    check('the blueprint is on the page, with the base class and the example filled in',
        body_has($page, 'abstract class PaymentGateway') && body_has($page, 'class ExampleGateway extends PaymentGateway')
        && !body_has($page, '{{BASE_CLASS}}') && !body_has($page, 'TEMPLATE'));
    $adm->post("$APP/admin/settings", ['_csrf' => Browser::csrf($page['body']), 'form_section' => 'gateways',
        'gateway_example_enabled' => '1', 'pay_example_secret_key' => 'sk_test_example', 'pay_example_webhook_secret' => $WH,
        'pay_example_api_url' => "$IDP/pay/v1", 'pay_example_not_a_field' => 'x']);
    check('the admin turns it on and saves its settings (and nothing it did not ask for)',
        setting_fresh('gateway_example_enabled') === '1' && setting_fresh('pay_example_secret_key') === 'sk_test_example'
        && !row("SELECT 1 FROM settings WHERE `key` = 'pay_example_not_a_field'"));

    $exHook = function ($order, $status, $amountMinor, $currency = 'USD', $when = null, $secret = null) use ($APP, $WH) {
        $body = json_encode(['type' => 'checkout.updated', 'data' => ['id' => 'chk_' . substr(md5($order), 0, 12), 'reference' => $order,
            'status' => $status, 'amount' => $amountMinor, 'currency' => $currency]]);
        $t = (string) ($when ?? time());
        $sig = 't=' . $t . ',v1=' . hash_hmac('sha256', $t . '.' . $body, $secret ?? $WH);
        return (new Browser())->request('POST', "$APP/pay/example/notify", $body, ['Content-Type: application/json', 'Example-Signature: ' . $sig]);
    };
    $exOrder = function ($order, $amount, $gateway = 'example') use ($buyer) {
        q("DELETE FROM subscriptions WHERE order_number = ?", [$order]);
        q("INSERT INTO subscriptions (user_id, plan_name, amount, currency_code, duration_days, status, order_number, gateway) VALUES (?, '30 Days Access', ?, 'USD', 30, 'pending', ?, ?)",
            [$buyer, $amount, $order, $gateway]);
    };
    q("UPDATE users SET expires_at = NULL WHERE id = ?", [$buyer]);

    $page = $b->get("$APP/subscription");
    check('the plan page offers it', body_has($page, 'Example Pay') && body_has($page, 'value="example"'));
    $r = $b->request('POST', "$APP/subscription/checkout", ['_csrf' => Browser::csrf($page['body']), 'days' => '30', 'gateway' => 'example']);
    $made = row("SELECT * FROM subscriptions WHERE user_id = ? AND gateway = 'example' ORDER BY id DESC LIMIT 1", [$buyer]);
    $checkouts = idp('/_control/pay/checkouts') ?: [];
    $chk = $made ? ($checkouts[$made['payment_id']] ?? null) : null;
    check('checkout sends the buyer to its payment page', in_array($r['status'], [302, 303], true)
        && str_starts_with($r['headers']['location'][0] ?? '', "$IDP/pay/checkout/chk_"), $r['status'] . ' ' . ($r['headers']['location'][0] ?? ''));
    check('...for the order, in minor units, with the return and notification addresses', $chk
        && $chk['reference'] === $made['order_number'] && $chk['amount'] === 3000 && $chk['currency'] === 'USD'
        && $chk['notify_url'] === "$APP/pay/example/notify" && $chk['success_url'] === "$APP/pay/example/return?order=" . $made['order_number'],
        json_encode($chk));

    $exOrder('TX-TEST-EX1', 30.00);
    $r = (new Browser())->request('POST', "$APP/pay/example/notify", json_encode(['type' => 'checkout.updated', 'data' => ['reference' => 'TX-TEST-EX1',
        'status' => 'paid', 'amount' => 3000, 'currency' => 'USD']]), ['Content-Type: application/json']);
    check('an unsigned "paid" notification is refused', $r['status'] === 400 && $sub('TX-TEST-EX1')['status'] === 'pending', $r['status']);
    $r = $exHook('TX-TEST-EX1', 'paid', 3000, 'USD', null, 'whsec_wrong');
    check('...and one signed with another secret', $r['status'] === 400 && $sub('TX-TEST-EX1')['status'] === 'pending');
    $r = $exHook('TX-TEST-EX1', 'paid', 3000, 'USD', time() - 600);
    check('...and a correctly signed one from 10 minutes ago (a replay)', $r['status'] === 400 && $sub('TX-TEST-EX1')['status'] === 'pending');
    $r = $exHook('TX-TEST-EX1', 'paid', 100);
    check('a signed "paid" for a smaller amount grants nothing', $r['status'] === 200 && $sub('TX-TEST-EX1')['status'] === 'failed' && $expiry() === null,
        $r['status'] . ' ' . $sub('TX-TEST-EX1')['status']);
    $exOrder('TX-TEST-EX2', 30.00);
    $exHook('TX-TEST-EX2', 'paid', 3000, 'EUR');
    check('...nor one in another currency', $sub('TX-TEST-EX2')['status'] === 'failed' && $expiry() === null);
    $exOrder('TX-TEST-EX3', 30.00, 'bayarcash');
    $exHook('TX-TEST-EX3', 'paid', 3000);
    check('...nor one for an order started with another payment method', $sub('TX-TEST-EX3')['status'] === 'pending' && $expiry() === null);
    $exOrder('TX-TEST-EX4', 30.00);
    $r = $exHook('TX-TEST-EX4', 'paid', 3000);
    $e1 = $expiry();
    check("a signed \"paid\" for the order's amount grants its 30 days, and answers OK",
        $r['status'] === 200 && trim($r['body']) === 'OK' && $sub('TX-TEST-EX4')['status'] === 'paid' && $e1 && abs(strtotime($e1) - strtotime('+30 days')) < 300,
        $r['status'] . ' ' . $e1);
    $exHook('TX-TEST-EX4', 'paid', 3000);
    check('the same notification again adds no more days', $expiry() === $e1);
    $exHook('TX-TEST-EX4', 'failed', 3000);
    check('a later "failed" does not undo a paid order', $sub('TX-TEST-EX4')['status'] === 'paid');

    // The buyer coming back: the gateway asks the service, whatever the address says
    $page = $b->get("$APP/subscription");
    $b->request('POST', "$APP/subscription/checkout", ['_csrf' => Browser::csrf($page['body']), 'days' => '30', 'gateway' => 'example']);
    $made = row("SELECT * FROM subscriptions WHERE user_id = ? AND gateway = 'example' ORDER BY id DESC LIMIT 1", [$buyer]);
    $r = $b->get("$APP/pay/example/return?order=" . urlencode($made['order_number']) . '&status=paid&amount=3000');
    check("coming back with \"paid\" in the address grants nothing while the service says it's open",
        path_of($r) === '/subscription' && $sub($made['order_number'])['status'] === 'pending' && body_has($r, 'still confirming'), path_of($r));
    idp('/_control/pay/set', ['id' => $made['payment_id'], 'status' => 'paid']);
    $first = $b->request('POST', "$APP/pay/example/return?order=" . urlencode($made['order_number']), ['checkout' => $made['payment_id']], [], false);
    check("a POST back from the service is bounced to a GET before any session starts", $first['status'] === 303 && empty($first['headers']['set-cookie']), $first['status']);
    $r = $b->follow($first);
    check('once the service says paid, coming back grants it and shows the success window',
        $sub($made['order_number'])['status'] === 'paid' && path_of($r) === '/subscription' && str_contains($r['url'], 'payment=success'), $r['url']);
    $r = (new Browser())->get("$APP/pay/example/return?order=TX-NOT-THERE");
    check('an unknown order on the return address changes nothing', $r['status'] === 200 && !row("SELECT 1 FROM subscriptions WHERE order_number = 'TX-NOT-THERE'"));

    set_setting('currency_code', 'CHF');
    $page = $b->get("$APP/subscription");
    check('it is not offered for a currency it does not take', !body_has($page, 'value="example"'));
    $r = $b->post("$APP/subscription/checkout", ['_csrf' => Browser::csrf($page['body']), 'days' => '30', 'gateway' => 'example']);
    check('...and checkout says so', body_has($r, "Example Pay can't take payments in CHF"));
    set_setting('currency_code', 'USD');

    pending_order('ORD-TEST-EX1', 50.00);
    q("UPDATE orders SET gateway = 'example', currency_code = 'USD' WHERE order_number = 'ORD-TEST-EX1'");
    $exHook('ORD-TEST-EX1', 'paid', 5000);
    check('a store order paid through it is marked paid', $ord('ORD-TEST-EX1')['status'] === 'paid');

    set_setting('gateway_example_enabled', '0');
    $exOrder('TX-TEST-EX5', 30.00);
    $r = $exHook('TX-TEST-EX5', 'paid', 3000);
    check('turned off, it no longer listens', $r['status'] === 404 && $sub('TX-TEST-EX5')['status'] === 'pending', $r['status']);
    $page = $b->get("$APP/subscription");
    $r = $b->post("$APP/subscription/checkout", ['_csrf' => Browser::csrf($page['body']), 'days' => '30', 'gateway' => 'example']);
    check('...and checkout refuses it', body_has($r, 'Please choose a payment method'));

    // Broken files: one PHP can't parse, one that stops PHP while loading (a signature that doesn't
    // match the base class). Neither may take the site down for good.
    file_put_contents("$ROOT/payments/TypoGateway.php", "<?php\nclass TypoGateway extends PaymentGateway {\n    public function id(): string { return 'typo' }\n}\n");
    file_put_contents("$ROOT/payments/CrashGateway.php", "<?php\nclass CrashGateway extends PaymentGateway {\n    public function id(): string { return 'crash'; }\n    public function name(): string { return 'Crash'; }\n    public function start(\$payment) { return []; }\n    public function confirm(array \$request): ?array { return null; }\n}\n");
    $r = $adm->request('GET', "$APP/admin/settings");
    check('a file that stops PHP breaks the page that loads it, once', $r['status'] === 500 || !body_has($r, 'Payment gateways'), $r['status']);
    @touch("$ROOT/tmp/payments/CrashGateway.loading", time() - 60);
    $page = $adm->get("$APP/admin/settings");
    check('...then it is switched off, and Settings says why', $page['status'] === 200 && body_has($page, 'payments/CrashGateway.php is turned off'), $page['status']);
    check('a file PHP cannot read is skipped, and Settings says why', body_has($page, 'payments/TypoGateway.php is not used'));
    check('the plan page still works', $b->get("$APP/subscription")['status'] === 200);

    unlink("$ROOT/payments/TypoGateway.php");
    unlink("$ROOT/payments/CrashGateway.php");
    @unlink("$ROOT/tmp/payments/CrashGateway.loading");
    unlink("$ROOT/payments/ExampleGateway.php");
    q("DELETE FROM users WHERE email = 'payadmin@example.test'");
    q("DELETE FROM orders WHERE order_number LIKE 'ORD-TEST-%'");
    q("DELETE FROM subscriptions WHERE order_number LIKE 'TX-TEST-%' OR (user_id = ? AND gateway = 'example')", [$buyer]);
}

// ---- Email -----------------------------------------------------------------------------------

$MAILDIR = getenv('LX_MAIL_DIR') ?: '/tmp/lx-mail';

// The first message the stand-in mail server (tests/fake-smtp.php) took for $addr, waiting for it.
function wait_mail_to($addr, $seconds = 15)
{
    global $MAILDIR;
    $end = microtime(true) + $seconds;
    do {
        foreach (glob("$MAILDIR/*.eml") ?: [] as $f) {
            $t = (string) file_get_contents($f);
            if (stripos($t, "X-Envelope-To: <$addr>") !== false) {
                return $t;
            }
        }
        usleep(250000);
    } while (microtime(true) < $end);
    return null;
}

function mail_header($msg, $name)
{
    if (!preg_match('/^' . preg_quote($name, '/') . ': ([^\r\n]*(?:\r?\n[ \t][^\r\n]*)*)/mi', (string) $msg, $m)) {
        return null;
    }
    return trim(preg_replace('/\r?\n[ \t]/', ' ', $m[1]));
}

if (in_array('mail', $GROUPS, true)) {
    section('email');
    fresh_limits();
    foreach (glob("$MAILDIR/*.eml") ?: [] as $f) {
        unlink($f);
    }
    $mailSettings = [];
    foreach (['mail_mailer' => 'smtp', 'mail_host' => '127.0.0.1', 'mail_port' => '2525', 'mail_encryption' => 'none', 'mail_username' => '',
        'mail_password' => '', 'mail_from_address' => 'hello@example.test', 'mail_from_name' => 'Ünïcode Shop, Inc.'] as $k => $v) {
        $mailSettings[$k] = setting_fresh($k);
        set_setting($k, $v);
    }
    $oldSubject = row("SELECT subject FROM email_templates WHERE slug = 'email_verification'")['subject'] ?? null;
    q("UPDATE email_templates SET subject = ? WHERE slug = 'email_verification'", ['Welcome {{name}} — vérifiez votre adresse']);
    @unlink('/tmp/lx-pwned');
    $evil = 'Mallory $(touch /tmp/lx-pwned) `touch /tmp/lx-pwned`';
    make_user('mallory@example.test', ['name' => $evil, 'verified' => false]);
    make_user('nina@example.test', ['name' => "Nina\r\nBcc: spy@example.test", 'verified' => false]);
    $b = new Browser();
    $page = $b->get("$APP/login");
    $b->post("$APP/resend-verification", ['_csrf' => Browser::csrf($page['body']), 'email' => 'mallory@example.test']);
    $msg = wait_mail_to('mallory@example.test');
    check('the verification email goes out over SMTP, in the background', $msg !== null);
    usleep(500000);
    check('a name with shell commands in it runs nothing on the server', !file_exists('/tmp/lx-pwned'));
    $rawSubject = (string) mail_header($msg, 'Subject');
    $subject = mb_decode_mimeheader($rawSubject);
    check('the subject keeps its accents, encoded for every mail program', str_contains($rawSubject, '=?UTF-8?B?') && !preg_match('/[^\x20-\x7E]/', $rawSubject)
        && $subject === "Welcome $evil — vérifiez votre adresse", $subject);
    check('so does the sender name', mb_decode_mimeheader((string) mail_header($msg, 'From')) === 'Ünïcode Shop, Inc. <hello@example.test>');
    check('it has a Message-ID, and a base64 body with short lines', preg_match('/^Message-ID: <[a-f0-9]{32}@example\.test>/mi', $msg) === 1
        && mail_header($msg, 'Content-Transfer-Encoding') === 'base64' && max(array_map('strlen', explode("\n", $msg))) <= 200);
    check('the job file it used is gone', !glob(ROOT_PATH . '/tmp/mail_*.json'));
    $page = $b->get("$APP/login");
    $b->post("$APP/resend-verification", ['_csrf' => Browser::csrf($page['body']), 'email' => 'nina@example.test']);
    $msg = wait_mail_to('nina@example.test');
    check('a line break in a name adds no header of its own', $msg !== null && !preg_match('/^Bcc:/mi', $msg)
        && mail_header($msg, 'X-Envelope-To') === '<nina@example.test>');
    set_setting('mail_mailer', 'mail');
    foreach (glob("$MAILDIR/*.eml") ?: [] as $f) {
        unlink($f);
    }
    $page = $b->get("$APP/login");
    $b->post("$APP/resend-verification", ['_csrf' => Browser::csrf($page['body']), 'email' => 'nina@example.test']);
    sleep(3);
    $log = row("SELECT status, error_message FROM email_logs WHERE recipient = 'nina@example.test' ORDER BY id DESC LIMIT 1");
    check('set to PHP mail(), it does not also try SMTP', wait_mail_to('nina@example.test', 1) === null
        && ($log['status'] === 'success' || $log['error_message'] === 'PHP mail() failed.'), json_encode($log));

    foreach ($mailSettings as $k => $v) {
        set_setting($k, $v ?? '');
    }
    if ($oldSubject !== null) {
        q("UPDATE email_templates SET subject = ? WHERE slug = 'email_verification'", [$oldSubject]);
    }
}

// ---- Admin settings --------------------------------------------------------------------------

if (in_array('admin', $GROUPS, true)) {
    section('admin: sign-in settings');
    fresh_limits();
    $aid = make_user('admin@example.test', ['name' => 'Site Admin', 'role' => 'Admin']);
    $b = new Browser();
    login($b, 'admin@example.test', 'correct horse battery');
    $page = $b->get("$APP/admin/settings");
    check('the settings page has the Social & SSO card', body_has($page, 'Social and SSO sign-in'));
    $b->post("$APP/admin/settings", ['_csrf' => Browser::csrf($page['body']), 'form_section' => 'general', 'default_country' => 'gb', 'signup_phone' => 'required']);
    check('the default country and the phone at sign-up are saved', setting_fresh('default_country') === 'GB' && setting_fresh('signup_phone') === 'required');
    $page = $b->get("$APP/admin/settings");
    $b->post("$APP/admin/settings", ['_csrf' => Browser::csrf($page['body']), 'form_section' => 'general', 'default_country' => 'XX', 'signup_phone' => 'sometimes']);
    check('a country or a choice that does not exist is not', setting_fresh('default_country') === 'GB' && setting_fresh('signup_phone') === 'required');
    set_setting('default_country', 'US');
    set_setting('signup_phone', 'optional');
    $page = $b->get("$APP/admin/settings");
    check('it shows each callback URL to register', body_has($page, "$APP/auth/google/callback") && body_has($page, "$APP/auth/apple/callback"));
    $form = ['_csrf' => Browser::csrf($page['body']), 'form_section' => 'sso', 'sso_oidc_enabled' => '1', 'sso_oidc_issuer' => "$IDP/nowhere/", 'sso_oidc_client_id' => 'oidc-client', 'sso_oidc_client_secret' => 'oidc secret:with/odd chars'];
    $r = $b->post("$APP/admin/settings", $form);
    check('a wrong issuer is reported when saving', body_has($r, "Couldn't load the OpenID Connect settings") && setting_fresh('sso_oidc_issuer') === "$IDP/nowhere");
    $form['_csrf'] = Browser::csrf($r['body']);
    $form['sso_oidc_issuer'] = "$IDP/oidc";
    $r = $b->post("$APP/admin/settings", $form);
    check('the right one saves without a warning', !body_has($r, "Couldn't load") && setting_fresh('sso_oidc_issuer') === "$IDP/oidc");
    $r = (new Browser())->get("$APP/admin/settings");
    check('the settings page needs an admin', path_of($r) === '/login');
    $paula = row("SELECT id FROM users WHERE email = 'paula@example.test'")['id'] ?? make_user('paula@example.test', ['name' => 'Paula Plain']);
    $u = new Browser();
    login($u, 'paula@example.test', 'correct horse battery');
    check('a plain user gets 403 there', $u->request('GET', "$APP/admin/settings")['status'] === 403);

    section('admin: actions that change something are forms, not links');
    $other = make_user('admin2@example.test', ['name' => 'Other Admin', 'role' => 'Admin']);
    check('opening a user as them is not a link (a page elsewhere could follow it)', $b->request('GET', "$APP/admin/impersonate/$paula")['status'] === 404);
    check('nor is deleting a backup', $b->request('GET', "$APP/admin/backups/delete?type=db&file=x.sql")['status'] === 404);
    $page = $b->get("$APP/admin/users");
    $r = $b->post("$APP/admin/impersonate/$other", ['_csrf' => Browser::csrf($page['body'])]);
    check("another admin can't be opened as them", path_of($r) === '/admin/users' && body_has($r, "can't be opened as its user"));
    $r = $b->post("$APP/admin/impersonate/$paula", ['_csrf' => Browser::csrf($r['body'])]);
    check('a user can, with the form', path_of($r) === '/dashboard' && body_has($r, 'You are currently impersonating'));
    $r = $b->post("$APP/admin/stop-impersonating", ['_csrf' => Browser::csrf($r['body'])]);
    check('and "Back to Admin" is a form too', path_of($r) === '/admin/users' && !body_has($r, 'You are currently impersonating'));

    section('admin: uploaded images');
    $keepFavicon = setting_fresh('app_favicon');
    $keepIcon512 = setting_fresh('pwa_icon_512');
    $assets = ROOT_PATH . '/public/uploads/brand';
    $tmp = sys_get_temp_dir() . '/lx-upload-' . bin2hex(random_bytes(4));
    @mkdir($tmp);
    file_put_contents("$tmp/dot.png", base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='));
    file_put_contents("$tmp/evil.svg", '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(document.domain)</script></svg>');
    file_put_contents("$tmp/page.html", '<html><script>alert(1)</script></html>');
    $send = function ($field, $path, $name, $type) use ($b, $APP) {
        $page = $b->get("$APP/admin/settings?section=general");
        return $b->post("$APP/admin/settings", ['_csrf' => Browser::csrf($page['body']), 'form_section' => 'general', $field => new CURLFile($path, $type, $name)]);
    };
    @unlink("$assets/favicon.png");
    $r = $send('favicon', "$tmp/evil.svg", 'icon.svg', 'image/svg+xml');
    check('an SVG favicon is refused, with a reason', body_has($r, "The favicon wasn't saved"));
    check('...and nothing was written', !glob("$assets/favicon.svg") && setting_fresh('app_favicon') === $keepFavicon);
    $r = $send('favicon', "$tmp/page.html", 'icon.png', 'image/png');
    check('a page renamed .png is refused too', setting_fresh('app_favicon') === $keepFavicon && !is_file("$assets/favicon.png"));
    $r = $send('favicon', "$tmp/dot.png", 'shell.php', 'application/x-php');
    check("a real PNG is saved under the site's own name, whatever it was called", setting_fresh('app_favicon') === 'uploads/brand/favicon.png'
        && is_file("$assets/favicon.png") && !glob("$assets/*.php"));
    check("...in public/uploads, not over the files that ship in public/assets", !is_file(ROOT_PATH . '/public/assets/favicon.png'));
    check('...and the page says so', body_has($r, 'Settings saved successfully'));
    $r = $send('pwa_icon_512', "$tmp/evil.svg", 'icon_512.png', 'image/png');
    check('the app icons take only PNG', setting_fresh('pwa_icon_512') === $keepIcon512 && body_has($r, '512 px app icon'));
    foreach (glob("$tmp/*") as $f) {
        unlink($f);
    }
    @rmdir($tmp);
    @unlink("$assets/favicon.png");
    set_setting('app_favicon', $keepFavicon);

    section('admin: text from the address bar and from users stays text');
    $evil = '"><script>lx_xss()</script>';
    $r = $b->get("$APP/admin/statistics?from=" . urlencode($evil) . '&to=' . urlencode($evil));
    check('the report dates from the address bar', $r['status'] === 200 && strpos($r['body'], '<script>lx_xss()') === false);
    $r = $b->get("$APP/admin/traffic?from=" . urlencode($evil));
    check('...on the traffic page too', $r['status'] === 200 && strpos($r['body'], '<script>lx_xss()') === false);
    $r = $b->request('GET', "$APP/login", null, ['Host: evil.example"><script>lx_xss()</script>']);
    check('a made-up Host header gets into no link', strpos($r['body'], 'lx_xss') === false && strpos($r['body'], 'evil.example') === false);
    $odd = make_user('odd@example.test', ['name' => "O'Brien</script><b>lx_bold</b>"]);
    $r = $b->get("$APP/admin/users");
    check("a user's name in the admin's buttons", body_has($r, 'odd@example.test') && strpos($r['body'], '<b>lx_bold</b>') === false && strpos($r['body'], "O'Brien</script>") === false);
    check('an ID that was never made opens nothing', $b->request('GET', "$APP/user/" . rtrim(strtr(base64_encode('id:1 OR 1'), '+/', '-_'), '='))['status'] === 404
        && decode_id(hash_id(42)) === 42 && decode_id('bm9wZQ') === null);

    section('traffic: the country of a home page visit');
    $keepIpinfo = setting_fresh('ipinfo_token');
    set_setting('ipinfo_token', '');
    q("DELETE FROM traffic_logs WHERE user_agent LIKE 'lx-test-agent%'");
    (new Browser())->request('GET', "$APP/", null, ['User-Agent: lx-test-agent-cf', 'CF-IPCountry: MY']);
    $c = row("SELECT country FROM traffic_logs WHERE user_agent = 'lx-test-agent-cf'")['country'] ?? null;
    check("behind Cloudflare, it comes from Cloudflare's header", in_array($c, ['Malaysia', 'MY'], true), (string) $c);
    (new Browser())->request('GET', "$APP/", null, ['User-Agent: lx-test-agent-plain']);
    $c = row("SELECT country FROM traffic_logs WHERE user_agent = 'lx-test-agent-plain'")['country'] ?? null;
    check('without Cloudflare or an IPinfo token, no lookup is made: Unknown', $c === 'Unknown', (string) $c);
    q("DELETE FROM traffic_logs WHERE user_agent LIKE 'lx-test-agent%'");
    set_setting('ipinfo_token', (string) $keepIpinfo);

    section('admin: ads and analytics only with consent');
    $was = ['meta_pixel_id_cold' => setting_fresh('meta_pixel_id_cold'), 'custom_script_cold' => setting_fresh('custom_script_cold'), 'consent_mode' => setting_fresh('consent_mode')];
    set_setting('meta_pixel_id_cold', '123456789012345');
    set_setting('custom_script_cold', '<script>window.__lxCustom = 1;</script>');
    set_setting('consent_mode', 'eu');
    $visit = function (array $headers) use ($APP) {
        $v = new Browser();
        return $v->request('GET', "$APP/", null, $headers);
    };
    $eu = $visit(['CF-IPCountry: DE']);
    check('a visitor from the EU is asked first, and nothing tracks them yet',
        body_has($eu, 'class="consent-bar"') && !body_has($eu, 'fbevents.js') && !body_has($eu, '__lxCustom'));
    $unknown = $visit([]);
    check('so is a visitor whose country is not known', body_has($unknown, 'class="consent-bar"') && !body_has($unknown, 'fbevents.js'));
    $us = $visit(['CF-IPCountry: US']);
    check('elsewhere the pixels load, with no banner', !body_has($us, 'class="consent-bar"') && body_has($us, 'fbevents.js') && body_has($us, '__lxCustom'));
    $yes = $visit(['CF-IPCountry: FR', 'Cookie: lx_consent=yes']);
    check('after a yes they load', !body_has($yes, 'class="consent-bar"') && body_has($yes, 'fbevents.js'));
    $no = $visit(['CF-IPCountry: FR', 'Cookie: lx_consent=no']);
    check('after a no they never do, and the question is not asked again', !body_has($no, 'class="consent-bar"') && !body_has($no, 'fbevents.js') && !body_has($no, '__lxCustom'));
    set_setting('consent_mode', 'all');
    check('the admin can ask everyone', body_has($visit(['CF-IPCountry: US']), 'class="consent-bar"'));
    set_setting('consent_mode', 'off');
    check('or no one', body_has($r = $visit(['CF-IPCountry: DE']), 'fbevents.js') && !body_has($r, 'class="consent-bar"'));
    set_setting('consent_mode', 'eu');
    set_setting('meta_pixel_id_cold', '');
    set_setting('custom_script_cold', '');
    check('with nothing to track, nobody is asked', !body_has($visit(['CF-IPCountry: DE']), 'class="consent-bar"'));
    set_setting('meta_pixel_id_cold', '123456789012345');

    $v = new Browser();
    $page = $v->request('GET', "$APP/", null, ['CF-IPCountry: DE']);
    $r = $v->request('POST', "$APP/consent", ['_csrf' => Browser::csrf($page['body']), 'answer' => 'no', 'back' => '/?from=banner']);
    check('answering keeps the answer and goes back to the page', $v->cookie('lx_consent') === 'no' && ($r['headers']['location'][0] ?? '') === '/?from=banner',
        json_encode([$v->cookie('lx_consent'), $r['status'], $r['headers']['location'][0] ?? '']));
    $r = $v->request('POST', "$APP/consent", ['_csrf' => Browser::csrf($page['body']), 'answer' => 'yes', 'back' => '//evil.example/']);
    $r2 = $v->request('POST', "$APP/consent", ['_csrf' => Browser::csrf($page['body']), 'answer' => 'yes', 'back' => '/\evil.example/']);
    check('only to a page of this site', $v->cookie('lx_consent') === 'yes' && !str_contains($r['headers']['location'][0] ?? 'x', 'evil') && !str_contains($r2['headers']['location'][0] ?? 'x', 'evil'),
        ($r['headers']['location'][0] ?? '') . ' ' . ($r2['headers']['location'][0] ?? ''));
    check('without the form token, no answer is taken', (new Browser())->request('POST', "$APP/consent", ['answer' => 'yes'])['status'] === 419);

    $cu = make_user('consent@example.test', ['name' => 'Consent User']);
    $cb = new Browser();
    login($cb, 'consent@example.test', 'correct horse battery');
    $page = $cb->get("$APP/user/" . hash_id($cu));
    $cb->post("$APP/consent", ['_csrf' => Browser::csrf($page['body']), 'answer' => 'no', 'back' => '/']);
    check("a signed-in user's answer is kept with the account, for purchases reported from the server",
        (string) row("SELECT tracking_ok FROM users WHERE id = ?", [$cu])['tracking_ok'] === '0');
    $cb->post("$APP/consent", ['_csrf' => Browser::csrf($page['body']), 'answer' => 'yes', 'back' => '/']);
    check('and changed there too', (string) row("SELECT tracking_ok FROM users WHERE id = ?", [$cu])['tracking_ok'] === '1');
    foreach ($was as $k => $val) {
        set_setting($k, $val ?? '');
    }

    section('long lists come a page at a time');
    $fcmWas = setting_fresh('fcm_enabled');
    set_setting('fcm_enabled', '1');
    q("DELETE FROM notifications WHERE title LIKE 'Paging test %'");
    for ($i = 1; $i <= 35; $i++) {
        q("INSERT INTO notifications (target_type, title, body, created_at) VALUES ('all', ?, 'x', DATE_ADD(NOW(), INTERVAL ? SECOND))", ["Paging test $i", $i]);
    }
    $nu = make_user('pages@example.test', ['name' => 'Page Reader']);
    q("UPDATE users SET email_verified_at = DATE_SUB(NOW(), INTERVAL 1 HOUR), created_at = DATE_SUB(NOW(), INTERVAL 1 HOUR) WHERE id = ?", [$nu]);
    $nb = new Browser();
    login($nb, 'pages@example.test', 'correct horse battery');
    $p1 = $nb->get("$APP/notifications");
    $p2 = $nb->get("$APP/notifications?page=2");
    $ids = array_column(q("SELECT id FROM notifications WHERE title LIKE 'Paging test %'")->fetchAll(PDO::FETCH_ASSOC), 'id');
    $marks = row("SELECT COUNT(*) n FROM notification_reads WHERE user_id = ? AND notification_id IN (" . implode(',', array_map('intval', $ids)) . ")", [$nu])['n'];
    check('notifications: 30 a page, newest first, with page links',
        substr_count($p1['body'], 'data-title="Paging test ') === 30 && body_has($p1, 'data-title="Paging test 35"') && !body_has($p1, 'data-title="Paging test 5"') && body_has($p1, 'aria-label="Pages"'),
        (string) substr_count($p1['body'], 'data-title="Paging test '));
    check('the rest on the next page, and each is marked read once seen', substr_count($p2['body'], 'data-title="Paging test ') === 5 && (int) $marks === 35, (string) $marks);
    q("DELETE FROM notifications WHERE title LIKE 'Paging test %'");
    set_setting('fcm_enabled', $fcmWas ?? '0');

    section('admin: File Manager and SQLite Explorer');
    if (!admin_file_tools_enabled()) {
        $r = $b->request('GET', "$APP/admin/file-manager");
        check('they are off unless config.php turns them on', $r['status'] === 403 && body_has($r, "define('ADMIN_FILE_TOOLS', true)"));
        check('the SQLite Explorer too', $b->request('GET', "$APP/admin/sqlite-explorer")['status'] === 403);
    } else {
        $r = $b->get("$APP/admin/file-manager");
        check('turned on, they first ask the admin for their password', path_of($r) === '/admin/confirm-password');
        $bg = $b->request('GET', "$APP/admin/file-manager/folder-size?path=views", null, ['Accept: */*']);
        check("...and their background requests answer 401 until then", $bg['status'] === 401);
        $r = $b->post("$APP/admin/confirm-password", ['_csrf' => Browser::csrf($r['body']), 'next' => '/admin/file-manager', 'password' => 'not my password']);
        check('a wrong password is refused', path_of($r) === '/admin/confirm-password' && body_has($r, "isn't right"));
        $r = $b->post("$APP/admin/confirm-password", ['_csrf' => Browser::csrf($r['body']), 'next' => '/admin/file-manager', 'password' => 'correct horse battery']);
        check('the right one opens the File Manager', path_of($r) === '/admin/file-manager' && $r['status'] === 200);
        $r = $b->get("$APP/admin/confirm-password?next=" . urlencode('https://elsewhere.example/'));
        check('it only sends the admin on inside the tools', path_of($r) === '/admin/file-manager');
        $sibling = dirname(ROOT_PATH) . '/' . basename(ROOT_PATH) . '-sibling-test';
        @mkdir($sibling);
        file_put_contents("$sibling/secret.txt", 'outside the app');
        $r = $b->get("$APP/admin/file-manager/edit?path=" . urlencode('../' . basename($sibling) . '/secret.txt'));
        check('a folder beside the app whose name starts the same stays out of reach', !body_has($r, 'outside the app'));
        @unlink("$sibling/secret.txt");
        @rmdir($sibling);

        $dir = ROOT_PATH . '/lx-edit-test';
        @mkdir($dir);
        file_put_contents("$dir/note.txt", "hello\n    indented\n");
        file_put_contents("$dir/cut.txt", str_repeat('a', 8191) . "\u{e9} and more");
        $png = "\x89PNG\r\n\x1a\n\0\0\0\rIHDR" . str_repeat("\0", 20);
        file_put_contents("$dir/pic.png", $png);
        file_put_contents("$dir/big.txt", str_repeat("line of text\n", 170000));
        $r = $b->get("$APP/admin/file-manager/edit?path=lx-edit-test/note.txt");
        check('a text file opens in the editor', $r['status'] === 200 && str_contains($r['body'], 'id="contentInput"') && body_has($r, '    indented'));
        check('the editor loads no script from another site', !str_contains($r['body'], 'cdnjs') && !str_contains($r['body'], 'ace.js'));
        $r = $b->post("$APP/admin/file-manager/edit", ['_csrf' => Browser::csrf($r['body']), 'path' => 'lx-edit-test/note.txt', 'content' => "saved\n"]);
        check('and saves', file_get_contents("$dir/note.txt") === "saved\n" && body_has($r, 'File saved'));
        check('a character cut in two at 8 KB is still text', str_contains($b->get("$APP/admin/file-manager/edit?path=lx-edit-test/cut.txt")['body'], 'id="contentInput"'));
        $r = $b->get("$APP/admin/file-manager/edit?path=lx-edit-test/pic.png");
        check("a picture doesn't open as text", !str_contains($r['body'], 'id="contentInput"') && body_has($r, "isn't a text file"));
        $r = $b->post("$APP/admin/file-manager/edit", ['_csrf' => Browser::csrf($r['body']), 'path' => 'lx-edit-test/pic.png', 'content' => 'oops']);
        check("and can't be saved over from the editor", file_get_contents("$dir/pic.png") === $png);
        $r = $b->get("$APP/admin/file-manager/edit?path=lx-edit-test/big.txt");
        check('nor does a file over 2 MB', !str_contains($r['body'], 'id="contentInput"') && body_has($r, 'too big to edit here'));
        check('saving a file is in the activity log', (bool) row("SELECT id FROM admin_log WHERE action = 'file.saved' AND target_id = 'lx-edit-test/note.txt'"));
        $page = $b->get("$APP/admin/file-manager?path=lx-edit-test");
        $b->post("$APP/admin/file-manager/rename", ['_csrf' => Browser::csrf($page['body']), 'path' => 'lx-edit-test/note.txt', 'new_name' => '../../lx-escaped.txt']);
        check("a new name can't move a file out of its folder", is_file("$dir/note.txt") && !is_file(dirname(ROOT_PATH) . '/lx-escaped.txt') && !is_file(ROOT_PATH . '/lx-escaped.txt'));
        $zip = new ZipArchive();
        $zip->open("$dir/t.zip", ZipArchive::CREATE);
        $zip->addFromString('inside.txt', 'x');
        $zip->close();
        $page = $b->get("$APP/admin/file-manager?path=lx-edit-test");
        $b->post("$APP/admin/file-manager/unzip", ['_csrf' => Browser::csrf($page['body']), 'path' => 'lx-edit-test/t.zip', 'target_dir' => '../lx-unzip-escape']);
        check("a zip can't be opened into a folder outside the app", !is_dir(dirname(ROOT_PATH) . '/lx-unzip-escape'));
        @unlink(dirname(ROOT_PATH) . '/lx-unzip-escape/inside.txt');
        @rmdir(dirname(ROOT_PATH) . '/lx-unzip-escape');
        $page = $b->get("$APP/admin/file-manager?path=lx-edit-test");
        $b->post("$APP/admin/file-manager/bulk-zip", ['_csrf' => Browser::csrf($page['body']), 'paths' => ['lx-edit-test/cut.txt'], 'current_path' => 'lx-edit-test', 'zip_name' => '../../lx-zip-escape.zip']);
        check("nor can a new zip be written outside it", !is_file(dirname(ROOT_PATH) . '/lx-zip-escape.zip') && is_file("$dir/lx-zip-escape.zip"));
        foreach (glob("$dir/*") as $f) {
            unlink($f);
        }
        @rmdir($dir);

        $b2 = new Browser();
        login($b2, 'admin@example.test', 'correct horse battery');
        check('a new sign-in asks again', path_of($b2->get("$APP/admin/sqlite-explorer")) === '/admin/confirm-password');
    }

    section('admin: activity log');
    q("DELETE FROM admin_log");
    fresh_limits();
    $ab = new Browser();
    login($ab, 'admin@example.test', 'correct horse battery');
    $e = row("SELECT * FROM admin_log WHERE action = 'admin.signed_in' ORDER BY id DESC LIMIT 1");
    check('an admin signing in is logged, with how and from where',
        $e && $e['actor_email'] === 'admin@example.test' && (json_decode((string) $e['detail'], true)['method'] ?? '') === 'password' && $e['ip'] !== '');

    $appWas = setting_fresh('app_name');
    $tsWas = setting_fresh('turnstile_secret_key');
    $form = ['form_section' => 'identity', 'app_name' => 'Log Test App', 'turnstile_secret_key' => 'shh-not-for-the-log'];
    $page = $ab->get("$APP/admin/settings");
    $ab->post("$APP/admin/settings", ['_csrf' => Browser::csrf($page['body'])] + $form);
    $e = row("SELECT * FROM admin_log WHERE action = 'settings.saved' ORDER BY id DESC LIMIT 1");
    $d = json_decode((string) ($e['detail'] ?? ''), true);
    check('a settings change is logged with the old and the new value', ($d['changes']['app_name'] ?? null) === [$appWas, 'Log Test App'], (string) ($e['detail'] ?? ''));
    check('a secret is logged as changed, never with its value',
        is_array($d['changes'] ?? null) && array_key_exists('turnstile_secret_key', $d['changes']) && $d['changes']['turnstile_secret_key'] === null
        && !str_contains((string) $e['detail'], 'shh-not-for-the-log'));
    $count = fn($a) => (int) row("SELECT COUNT(*) AS c FROM admin_log WHERE action = ?", [$a])['c'];
    $n = $count('settings.saved');
    $page = $ab->get("$APP/admin/settings");
    $ab->post("$APP/admin/settings", ['_csrf' => Browser::csrf($page['body'])] + $form);
    check('saving without a change adds nothing', $count('settings.saved') === $n);
    set_setting('app_name', $appWas ?? 'LaunchX');
    set_setting('turnstile_secret_key', $tsWas ?? '');

    $vid = make_user('logvictim@example.test', ['name' => 'Log Victim']);
    $page = $ab->get("$APP/admin/users/edit/$vid");
    $ab->post("$APP/admin/users/edit/$vid", ['_csrf' => Browser::csrf($page['body']), 'name' => 'Log Victim Renamed',
        'email' => 'logvictim@example.test', 'role' => 'User', 'password' => 'a brand new password']);
    $e = row("SELECT * FROM admin_log WHERE action = 'user.updated' AND target_id = ?", [$vid]);
    $d = json_decode((string) ($e['detail'] ?? ''), true);
    check('editing an account logs what changed, and that the password did (without it)',
        ($d['changes']['name'] ?? null) === ['Log Victim', 'Log Victim Renamed'] && array_key_exists('password', $d['changes'] ?? [])
        && $d['changes']['password'] === null && !str_contains((string) $e['detail'], 'brand new'), (string) ($e['detail'] ?? ''));

    $page = $ab->get("$APP/admin/users");
    $r = $ab->post("$APP/admin/impersonate/$vid", ['_csrf' => Browser::csrf($page['body'])]);
    $ab->post("$APP/admin/stop-impersonating", ['_csrf' => Browser::csrf($r['body'])]);
    $imp = row("SELECT * FROM admin_log WHERE action = 'user.impersonated' AND target_id = ?", [$vid]);
    $end = row("SELECT * FROM admin_log WHERE action = 'user.impersonation_ended' AND target_id = ?", [$vid]);
    check('signing in as a member is logged under the admin, and so is stopping', $imp && $end && (int) $imp['actor_id'] === $aid && (int) $end['actor_id'] === $aid);

    $page = $ab->get("$APP/admin/users");
    $ab->post("$APP/admin/users/delete/$vid", ['_csrf' => Browser::csrf($page['body'])]);
    $e = row("SELECT * FROM admin_log WHERE action = 'user.deleted' AND target_id = ?", [$vid]);
    check('deleting an account is logged with its email, which stays after the account is gone',
        $e && $e['target_label'] === 'logvictim@example.test' && !row("SELECT id FROM users WHERE id = ?", [$vid]));

    $r = $ab->get("$APP/admin/activity");
    $pDel = strpos($r['body'], 'deleted the account');
    $pImp = strpos($r['body'], 'signed in as');
    check('Admin > Activity log lists them, newest first', $r['status'] === 200 && $pDel !== false && $pImp !== false && $pDel < $pImp);
    check('with the old and new values', body_has($r, 'Log Victim Renamed') && body_has($r, 'Log Test App'));
    $r = $ab->get("$APP/admin/activity?group=signins");
    check('it filters by kind', body_has($r, 'signed in as') && !body_has($r, 'deleted the account'));
    $r = $ab->get("$APP/admin/activity?q=" . urlencode('logvictim@'));
    check('and finds an email', body_has($r, 'deleted the account') && !body_has($r, 'changed settings in'));
    $r = $ab->get("$APP/admin/activity?actor=$aid&group=settings");
    check('and by who did it', body_has($r, 'changed settings in') && !body_has($r, 'deleted the account'));

    $r = $ab->request('GET', "$APP/admin/activity/export?group=users");
    check('the log downloads as CSV, with the same filters',
        $r['status'] === 200 && str_contains($r['headers']['content-type'][0] ?? '', 'text/csv') && str_starts_with($r['body'], "\xEF\xBB\xBF")
        && str_contains($r['body'], 'user.deleted') && !str_contains($r['body'], 'settings.saved'));

    make_user('formula@example.test', ['name' => '=HYPERLINK("http://evil.example","x")']);
    $r = $ab->request('GET', "$APP/admin/users/export?type=all");
    check('in a CSV, a name that looks like a formula stays text', str_contains($r['body'], "'=HYPERLINK") && !preg_match('/(^|,)"?=HYPERLINK/m', $r['body']));
    check('downloading the users list is logged', $count('users.exported') === 1);
    q("DELETE FROM users WHERE email = 'formula@example.test'");

    $billWas = [setting_fresh('billing_enabled'), setting_fresh('affiliate_enabled')];
    set_setting('billing_enabled', '1');
    set_setting('affiliate_enabled', '1');
    pending_sub($aid, 'LXCSV-1', 12.5);
    pending_sub($aid, 'LXCSV-2', 99);
    $r = $ab->request('GET', "$APP/admin/transactions/export?search=LXCSV-1");
    check('payments download as CSV, with the filters on the page', $r['status'] === 200 && str_contains($r['body'], 'LXCSV-1') && str_contains($r['body'], '12.50') && !str_contains($r['body'], 'LXCSV-2'), substr($r['body'], 0, 300));
    q("DELETE FROM subscriptions WHERE order_number LIKE 'LXCSV-%'");
    pending_order('LXCSV-3', 20);
    $r = $ab->request('GET', "$APP/admin/store/orders/export?q=LXCSV-3");
    check('so do store orders', $r['status'] === 200 && str_contains($r['body'], 'LXCSV-3') && str_contains($r['body'], 'Shipping address'), substr($r['body'], 0, 300));
    q("DELETE FROM orders WHERE order_number = 'LXCSV-3'");
    $r = $ab->request('GET', "$APP/admin/payouts/export");
    check('and payouts', $r['status'] === 200 && str_starts_with($r['body'], "\xEF\xBB\xBFDate,Payout,Status"));
    check('each download is in the activity log', $count('payments.exported') === 1 && $count('orders.exported') === 1 && $count('payouts.exported') === 1);
    set_setting('billing_enabled', $billWas[0] ?? '1');
    set_setting('affiliate_enabled', $billWas[1] ?? '1');

    $fcmWas = setting_fresh('fcm_enabled');
    set_setting('fcm_enabled', '1');
    q("INSERT INTO notifications (title, body, target_type) VALUES ('Log test note', 'x', 'all')");
    $nid = (int) db()->lastInsertId();
    $ab->get("$APP/admin/notifications?delete=$nid");
    check('a link can no longer delete a notification', (bool) row("SELECT id FROM notifications WHERE id = ?", [$nid]));
    $page = $ab->get("$APP/admin/notifications");
    $ab->post("$APP/admin/notifications/delete/$nid", ['_csrf' => Browser::csrf($page['body'])]);
    check('its delete button does, and that is logged',
        !row("SELECT id FROM notifications WHERE id = ?", [$nid]) && (bool) row("SELECT id FROM admin_log WHERE action = 'notification.deleted' AND target_id = ?", [$nid]));
    set_setting('fcm_enabled', $fcmWas ?? '0');

    make_user('lognosy@example.test', ['name' => 'Nosy Member']);
    $mb = new Browser();
    login($mb, 'lognosy@example.test', 'correct horse battery');
    check("members can't open the log or its download",
        $mb->request('GET', "$APP/admin/activity")['status'] === 403 && $mb->request('GET', "$APP/admin/activity/export")['status'] === 403);
    check('a member signing in is not logged', !row("SELECT id FROM admin_log WHERE actor_email = 'lognosy@example.test'"));

    $page = $ab->get("$APP/admin/activity");
    $ab->post("$APP/admin/activity/retention", ['_csrf' => Browser::csrf($page['body']), 'admin_log_days' => '90']);
    q("INSERT INTO admin_log (action, created_at) VALUES ('test.old', NOW() - INTERVAL 100 DAY)");
    (new Browser())->get("$APP/run-cron");
    check('the cron deletes entries older than the time chosen',
        setting_fresh('admin_log_days') === '90' && !row("SELECT id FROM admin_log WHERE action = 'test.old'") && (bool) row("SELECT id FROM admin_log WHERE action = 'user.deleted'"));
    set_setting('admin_log_days', '365');
}

// ---- Billing: discount codes, free trials, failed renewals, refunds -------------------------------

if (in_array('billing', $GROUPS, true)) {
    section('billing: discount codes made by the admin');
    fresh_limits();
    $ROOT = dirname(__DIR__);
    $keepBill = [];
    $billSettings = [
        'billing_enabled' => '1', 'pricing_model' => 'fixed', 'discount_enabled' => '0', 'campaign_enabled' => '0',
        'currency_code' => 'USD', 'currency_symbol' => '$', 'currency_map' => '', 'store_currency_switcher' => '0',
        'gateway_example_enabled' => '1', 'pay_example_secret_key' => 'sk_test_example', 'pay_example_webhook_secret' => 'whsec_example',
        'pay_example_api_url' => "$IDP/pay/v1", 'gateway_bayarcash_enabled' => '0', 'gateway_stripe_enabled' => '0',
        'stripe_sandbox' => '1', 'stripe_webhook_secret_test' => 'whsec_test', 'stripe_sk_test' => '',
        'store_enabled' => '1', 'tax_enabled' => '0', 'store_fee_enabled' => '0', 'store_page_prefix' => 'p',
        'trial_days' => '0', 'billing_grace_days' => '7', 'stripe_portal_url' => 'https://billing.example.test/p/login/abc', 'affiliate_enabled' => '0', 'disable_email_verify' => '0', 'api_enabled' => '1',
        'webhooks_enabled' => '1', 'webhook_url' => "$IDP/hooks", 'webhook_secret' => 'whsec_lxbilling',
        'webhook_events' => 'trial.started,payment.failed,order.refunded,payment.succeeded,payment.refunded',
        'mail_mailer' => 'smtp', 'mail_host' => '127.0.0.1', 'mail_port' => '2525', 'mail_encryption' => 'none', 'mail_username' => '',
        'mail_password' => '', 'mail_from_address' => 'hello@example.test', 'mail_from_name' => 'LaunchX Tests',
    ];
    foreach ($billSettings as $k => $v) {
        $keepBill[$k] = setting_fresh($k);
        set_setting($k, $v);
    }
    @mkdir("$ROOT/payments", 0755, true);
    copy("$ROOT/payments/examples/ExampleGateway.php", "$ROOT/payments/ExampleGateway.php");
    idp('/_control/pay', ['secret_key' => 'sk_test_example']);
    hooks(['status' => 200]);

    $exHook = function ($order, $status, $amountMinor, $currency = 'USD') use ($APP) {
        $body = json_encode(['type' => 'checkout.updated', 'data' => ['id' => 'chk_' . substr(md5($order), 0, 12), 'reference' => $order,
            'status' => $status, 'amount' => $amountMinor, 'currency' => $currency]]);
        $t = (string) time();
        return (new Browser())->request('POST', "$APP/pay/example/notify", $body,
            ['Content-Type: application/json', 'Example-Signature: t=' . $t . ',v1=' . hash_hmac('sha256', $t . '.' . $body, 'whsec_example')]);
    };
    $stripe = function (string $type, array $obj) use ($APP) {
        $body = json_encode(['id' => 'evt_' . bin2hex(random_bytes(6)), 'type' => $type, 'data' => ['object' => $obj]]);
        $t = (string) time();
        return (new Browser())->request('POST', "$APP/subscription/stripe-webhook", $body,
            ['Content-Type: application/json', 'Stripe-Signature: t=' . $t . ',v1=' . hash_hmac('sha256', $t . '.' . $body, 'whsec_test')]);
    };
    $chkFor = function ($order) {
        foreach (idp('/_control/pay/checkouts') ?: [] as $c) {
            if (($c['reference'] ?? '') === $order) {
                return $c;
            }
        }
        return null;
    };
    $code = fn($c) => row("SELECT * FROM coupons WHERE code = ?", [$c]);
    $logged = fn($action) => (int) row("SELECT COUNT(*) c FROM admin_log WHERE action = ?", [$action])['c'];
    $hookRows = fn($event) => (int) row("SELECT COUNT(*) c FROM webhook_deliveries WHERE event = ?", [$event])['c'];
    $userRow = fn($id) => row("SELECT * FROM users WHERE id = ?", [$id]);
    $mailsTo = function ($addr) use ($MAILDIR) {
        $n = 0;
        foreach (glob("$MAILDIR/*.eml") ?: [] as $f) {
            $n += stripos((string) file_get_contents($f), "X-Envelope-To: <$addr>") !== false ? 1 : 0;
        }
        return $n;
    };
    $clearMail = function ($addr) use ($MAILDIR) {
        foreach (glob("$MAILDIR/*.eml") ?: [] as $f) {
            if (stripos((string) file_get_contents($f), "X-Envelope-To: <$addr>") !== false) {
                unlink($f);
            }
        }
    };
    // A message with its base64 parts decoded, to look for text in it
    $mailText = function ($msg) {
        $out = (string) $msg;
        if (preg_match_all('/Content-Transfer-Encoding: base64\r?\n(?:[^\r\n]+\r?\n)*\r?\n([A-Za-z0-9+\/=\r\n]+)/i', $out, $m)) {
            foreach ($m[1] as $b) {
                $out .= "\n" . base64_decode(preg_replace('/\s+/', '', $b));
            }
        }
        return $out;
    };

    q("DELETE FROM coupon_redemptions WHERE coupon_id IN (SELECT id FROM coupons WHERE code LIKE 'LXT%')");
    q("DELETE FROM coupons WHERE code LIKE 'LXT%'");
    q("DELETE FROM subscription_plans WHERE name LIKE 'LX Bill %'");
    $plan = function ($name, $price, $trial = 0) {
        q("INSERT INTO subscription_plans (name, amount, prices, duration_days, is_active, trial_days, features) VALUES (?, ?, ?, 30, 1, ?, '')",
            [$name, $price, json_encode(['USD' => (string) $price]), $trial]);
        return (int) db()->lastInsertId();
    };
    $planA = $plan('LX Bill Plan', 20);
    $planB = $plan('LX Bill Other', 25);
    $planT = $plan('LX Bill Trial', 15, 14);

    $ab = new Browser();
    make_user('billadmin@example.test', ['name' => 'Bill Admin', 'role' => 'Admin']);
    login($ab, 'billadmin@example.test', 'correct horse battery');
    $newCode = function (array $f) use ($ab, $APP) {
        $form = $ab->get("$APP/admin/coupons/new");
        return $ab->post("$APP/admin/coupons/new", ['_csrf' => Browser::csrf($form['body'])] + $f + ['is_active' => '1']);
    };
    $form = $ab->get("$APP/admin/coupons/new");
    check('Admin > Discount codes has a form for a new code', $form['status'] === 200 && body_has($form, 'name="percent"') && body_has($form, 'name="amounts[USD]"'));
    $created = $logged('coupon.created');
    $r = $newCode(['code' => ' lxt half! ', 'kind' => 'percent', 'percent' => '50', 'applies_to' => 'plan', 'max_per_user' => '1', 'note' => 'Launch week']);
    $half = $code('LXTHALF');
    check('a code is kept in capitals, with only letters, digits, - and _', $half && (float) $half['percent'] == 50 && $half['applies_to'] === 'plan'
        && (int) $half['max_per_user'] === 1 && $half['note'] === 'Launch week' && body_has($r, 'The code LXTHALF is ready.'), json_encode($half));
    check('...and the activity log has it', $logged('coupon.created') === $created + 1);
    check('a code needs 3 characters', body_has($newCode(['code' => 'ab', 'kind' => 'percent', 'percent' => '10']), 'At least 3 characters'));
    check('...and one of its own', body_has($newCode(['code' => 'lxthalf', 'kind' => 'percent', 'percent' => '10']), "There's already a code LXTHALF."));
    check('a percentage is from 0.01 to 100', body_has($newCode(['code' => 'LXTBIG', 'kind' => 'percent', 'percent' => '150']), 'A percentage from 0.01 to 100.'));
    check('an amount off needs an amount in a currency', body_has($newCode(['code' => 'LXTNONE', 'kind' => 'fixed', 'amounts' => ['USD' => '']]), 'An amount in at least one currency'));
    check('it ends after it starts', body_has($newCode(['code' => 'LXTLATE', 'kind' => 'percent', 'percent' => '5', 'starts_at' => '2030-02-01T00:00', 'ends_at' => '2030-01-01T00:00']), 'The end comes after the start.'));
    check('...and none of those were kept', !$code('LXTBIG') && !$code('LXTNONE') && !$code('LXTLATE') && (int) row("SELECT COUNT(*) c FROM coupons WHERE code = 'LXTHALF'")['c'] === 1);
    $newCode(['code' => 'LXTFIVE', 'kind' => 'fixed', 'amounts' => ['USD' => '5'], 'applies_to' => 'all']);
    $newCode(['code' => 'LXTFREE', 'kind' => 'percent', 'percent' => '100', 'applies_to' => 'all', 'max_uses' => '5']);
    $newCode(['code' => 'LXTSTORE', 'kind' => 'percent', 'percent' => '20', 'applies_to' => 'store']);
    $newCode(['code' => 'LXTOLD', 'kind' => 'percent', 'percent' => '10', 'starts_at' => '2020-01-01T00:00', 'ends_at' => '2020-02-01T00:00']);
    $newCode(['code' => 'LXTOFF', 'kind' => 'percent', 'percent' => '10', 'is_active' => '']);
    $newCode(['code' => 'LXTB', 'kind' => 'percent', 'percent' => '10', 'applies_to' => 'plan', 'plan_ids' => [$planB]]);
    $newCode(['code' => 'LXTFIRST', 'kind' => 'percent', 'percent' => '10', 'applies_to' => 'all', 'first_purchase' => '1']);
    check('codes for an amount, for the store, for one plan, and with dates and limits are kept',
        ($code('LXTFIVE')['amounts'] ?? '') === '{"USD":5}' && ($code('LXTFREE')['max_uses'] ?? null) == 5 && ($code('LXTSTORE')['applies_to'] ?? '') === 'store'
        && ($code('LXTB')['plan_ids'] ?? '') === json_encode([$planB]) && ($code('LXTOLD')['ends_at'] ?? '') !== '' && (int) ($code('LXTOFF')['is_active'] ?? 1) === 0
        && (int) ($code('LXTFIRST')['first_purchase'] ?? 0) === 1, json_encode([$code('LXTFIVE'), $code('LXTB')]));
    $five = $code('LXTFIVE');
    $ed = $ab->get("$APP/admin/coupons/" . $five['id']);
    $updated = $logged('coupon.updated');
    $ab->post("$APP/admin/coupons/" . $five['id'], ['_csrf' => Browser::csrf($ed['body']), 'code' => 'LXTFIVE', 'kind' => 'fixed', 'amounts' => ['USD' => '5'],
        'applies_to' => 'all', 'note' => 'Newsletter', 'is_active' => '1']);
    check('a code is changed on its page, and the change is logged', ($code('LXTFIVE')['note'] ?? '') === 'Newsletter' && $logged('coupon.updated') === $updated + 1);
    $list = $ab->get("$APP/admin/coupons");
    check('the list shows each code, what it takes off and its state', body_has($list, 'LXTHALF') && body_has($list, '50% off') && body_has($list, '$5.00 off')
        && body_has($list, 'Ended') && body_has($list, '>Off<') && body_has($list, 'Discount codes'));

    section('billing: discount codes on plans');
    $mid = make_user('coder@example.test', ['name' => 'Cody Coder']);
    $mb = new Browser();
    login($mb, 'coder@example.test', 'correct horse battery');
    $apply = function (Browser $b, $c) use ($APP) {
        $p = $b->get("$APP/subscription");
        return $b->post("$APP/subscription/coupon", ['_csrf' => Browser::csrf($p['body']), 'code' => $c]);
    };
    $checkout = function (Browser $b, array $f, $follow = false) use ($APP) {
        $p = $b->get("$APP/subscription");
        $r = $b->request('POST', "$APP/subscription/checkout", ['_csrf' => Browser::csrf($p['body'])] + $f);
        return $follow ? $b->follow($r) : $r;
    };
    $latest = fn($uid) => row("SELECT * FROM subscriptions WHERE user_id = ? ORDER BY id DESC LIMIT 1", [$uid]);
    check('the plan page has a box for a discount code', body_has($mb->get("$APP/subscription"), 'Have a discount code?'));
    check('a code that does not exist is refused', body_has($apply($mb, 'nope'), "There's no code NOPE. Check it and try again."));
    check('...and a code for the store', body_has($apply($mb, 'LXTSTORE'), 'The code LXTSTORE is for the store, not for plans.'));
    check('...and one that has ended', body_has($apply($mb, 'lxtold'), 'The code LXTOLD has ended.'));
    check('...and one that is off', body_has($apply($mb, 'LXTOFF'), "The code LXTOFF isn't valid right now."));
    $r = $apply($mb, ' lxthalf ');
    check('a good code is put on, and the plans show their price with it', body_has($r, 'The code LXTHALF is on: 50% off.') && body_has($r, 'With the code LXTHALF') && body_has($r, '10.00'));
    $checkout($mb, ['plan_id' => $planA, 'gateway' => 'example']);
    $made = $latest($mid);
    $chk = $made ? $chkFor($made['order_number']) : null;
    check('checkout charges the plan less the code, and keeps the code on the order', $made && (float) $made['amount'] == 10 && $made['coupon_code'] === 'LXTHALF'
        && (float) $made['discount_amount'] == 10 && ($chk['amount'] ?? 0) === 1000, json_encode([$made, $chk]));
    check('the code is not counted until the order is paid', (int) $code('LXTHALF')['times_used'] === 0);
    $exHook($made['order_number'], 'paid', 1000);
    $red = row("SELECT * FROM coupon_redemptions WHERE order_number = ?", [$made['order_number']]);
    check('paid: the code counts as used, by this member', ($latest($mid)['status'] ?? '') === 'paid' && (int) $code('LXTHALF')['times_used'] === 1
        && $red && (int) $red['user_id'] === $mid && $red['kind'] === 'plan' && (float) $red['amount_off'] == 10, json_encode($red));
    $exHook($made['order_number'], 'paid', 1000);
    check('...once, however often the payment service says so', (int) $code('LXTHALF')['times_used'] === 1);
    check('a code for once per person is not taken twice', body_has($apply($mb, 'LXTHALF'), "You've already used the code LXTHALF."));
    check('a code for a first purchase is not taken after one', body_has($apply($mb, 'LXTFIRST'), 'The code LXTFIRST is for a first purchase.'));

    $apply($mb, 'LXTB');
    $before = (int) row("SELECT COUNT(*) c FROM subscriptions WHERE user_id = ?", [$mid])['c'];
    $r = $checkout($mb, ['plan_id' => $planA, 'gateway' => 'example'], true);
    check('a code for another plan is taken off at checkout, and nothing is charged', body_has($r, "The code LXTB doesn't apply to this plan. It has been taken off: check the price, then try again.")
        && (int) row("SELECT COUNT(*) c FROM subscriptions WHERE user_id = ?", [$mid])['c'] === $before);
    $apply($mb, 'LXTB');
    $checkout($mb, ['plan_id' => $planB, 'gateway' => 'example']);
    $made = $latest($mid);
    // 22.50 with the code, less what the 30 days just bought are worth: $10, less the seconds since (plans group)
    check('...and works for the plan it is for', $made && (int) $made['plan_id'] === $planB && in_array((float) $made['amount'], [12.5, 12.51], true) && $made['coupon_code'] === 'LXTB'
        && round((float) $made['amount'] + (float) $made['credit_amount'], 2) == 22.5, json_encode($made));
    q("DELETE FROM subscriptions WHERE id = ?", [$made['id']]);

    $apply($mb, 'LXTFREE');
    $exp0 = $userRow($mid)['expires_at'];
    $r = $checkout($mb, ['plan_id' => $planA], true);
    $made = $latest($mid);
    check('a code that takes off all of it: paid at once, with no payment method', $made && $made['status'] === 'paid' && $made['gateway'] === 'coupon'
        && (float) $made['amount'] == 0 && (float) $made['discount_amount'] == 20 && str_contains($r['url'], 'payment=success'), json_encode($made) . ' ' . $r['url']);
    check('...the plan\'s 30 days are added, and the code is counted', abs(strtotime($userRow($mid)['expires_at']) - strtotime($exp0 . ' +30 days')) < 120
        && (int) $code('LXTFREE')['times_used'] === 1);

    $r = $mb->get("$APP/subscription?code=lxtfive");
    check('a link with ?code= puts the code on', body_has($r, 'The code LXTFIVE is on: $5.00 off.') && path_of($r) === '/subscription');
    $p = $mb->get("$APP/subscription");
    $r = $mb->post("$APP/subscription/coupon", ['_csrf' => Browser::csrf($p['body']), 'remove' => '1']);
    check('...and Remove takes it off', body_has($r, 'The discount code was taken off.') && !body_has($r, 'With the code LXTFIVE'));

    fresh_limits();
    for ($i = 0; $i < 10; $i++) {
        $apply($mb, "LXTWRONG$i");
    }
    check('after 10 wrong codes in 10 minutes, no more are tried', body_has($apply($mb, 'LXTFIVE'), 'Too many codes tried'));
    fresh_limits();

    $key = make_key($mb, $mid, 'read', 'Codes');
    $r = api('GET', 'me/payments?per_page=50', $key);
    $withCode = array_values(array_filter($r['json']['data'] ?? [], fn($x) => ($x['discount']['code'] ?? '') === 'LXTHALF'));
    check('the API shows the code on a payment, and what it took off', $r['status'] === 200 && $withCode && ($withCode[0]['discount']['amount']['amount'] ?? null) == 10, substr($r['body'], 0, 300));
    $tx = $ab->get("$APP/admin/transactions");
    check('Admin > Transactions shows the code on a payment', body_has($tx, 'LXTHALF'));
    $ed = $ab->get("$APP/admin/coupons/" . $half['id']);
    check("a code's page lists the orders that used it", body_has($ed, 'Cody Coder') && body_has($ed, 'subscription?code=LXTHALF'));

    section('billing: discount codes in the store');
    q("DELETE FROM orders WHERE buyer_email LIKE 'codeshop%@example.test'");
    q("DELETE FROM products WHERE slug = 'lx-bill-item'");
    q("INSERT INTO products (name, slug, amount, prices, is_active, delivery_type, delivery_content) VALUES ('LX bill item', 'lx-bill-item', 40, ?, 1, 'text', 'lx-bill-secret')",
        [json_encode(['USD' => '40'])]);
    $prodId = (int) db()->lastInsertId();
    $shop = new Browser();
    $pp = $shop->get("$APP/store/lx-bill-item");
    check('the store checkout has a box for a discount code', $pp['status'] === 200 && body_has($pp, 'name="coupon"'));
    $preview = function (array $f, $page) use ($shop, $APP) {
        $r = $shop->request('POST', "$APP/store/coupon", ['_csrf' => Browser::csrf($page['body'])] + $f);
        return json_decode($r['body'], true) ?: ['raw' => substr($r['body'], 0, 200)];
    };
    $j = $preview(['slug' => 'lx-bill-item', 'coupon' => 'lxtstore', 'buyer_email' => 'codeshop@example.test'], $pp);
    check('it shows what a code takes off before paying', ($j['ok'] ?? false) && ($j['products']['lx-bill-item']['totalRaw'] ?? null) == 32
        && str_contains($j['products']['lx-bill-item']['breakdown'] ?? '', 'LXTSTORE'), json_encode($j));
    $j = $preview(['slug' => 'lx-bill-item', 'coupon' => 'LXTHALF', 'buyer_email' => 'codeshop@example.test'], $pp);
    check('...and says why one does not work', ($j['ok'] ?? true) === false && ($j['message'] ?? '') === 'The code LXTHALF is for plans, not for the store.', json_encode($j));
    $buy = function (array $f) use ($shop, $APP) {
        $pp = $shop->get("$APP/store/lx-bill-item");
        return $shop->request('POST', "$APP/store/checkout", ['_csrf' => Browser::csrf($pp['body']), 'slug' => 'lx-bill-item',
            'buyer_email' => 'codeshop@example.test', 'buyer_name' => 'Cody Shop'] + $f);
    };
    $lastOrder = fn($email) => row("SELECT * FROM orders WHERE buyer_email = ? ORDER BY id DESC LIMIT 1", [$email]);
    $r = $shop->follow($buy(['gateway' => 'example', 'coupon' => 'nope']));
    check('a wrong code sends the buyer back, with nothing ordered', body_has($r, "There's no code NOPE.") && !$lastOrder('codeshop@example.test'));
    $buy(['gateway' => 'example', 'coupon' => 'lxtstore']);
    $o = $lastOrder('codeshop@example.test');
    $chk = $o ? $chkFor($o['order_number']) : null;
    check('checkout takes the code off, and keeps it on the order', $o && (float) $o['subtotal'] == 40 && (float) $o['discount_amount'] == 8 && (float) $o['total'] == 32
        && $o['coupon_code'] === 'LXTSTORE' && ($chk['amount'] ?? 0) === 3200, json_encode([$o, $chk]));
    $exHook($o['order_number'], 'paid', 3200);
    $red = row("SELECT * FROM coupon_redemptions WHERE kind = 'store' AND order_number = ?", [$o['order_number']]);
    check('paid: the code counts as used, by the buyer\'s email', ($lastOrder('codeshop@example.test')['status'] ?? '') === 'paid' && $red
        && $red['email'] === 'codeshop@example.test' && (int) $code('LXTSTORE')['times_used'] === 1, json_encode($red));
    $r = $shop->follow($buy(['coupon' => 'LXTFREE']));
    $o2 = $lastOrder('codeshop@example.test');
    check('a code that takes off all of it: the order is paid and delivered at once, with no payment method', $o2 && $o2['id'] !== $o['id']
        && $o2['status'] === 'paid' && $o2['gateway'] === 'coupon' && (float) $o2['total'] == 0 && str_contains($r['url'], '/store/thank-you')
        && str_contains((string) $o2['delivered'], 'lx-bill-secret'), json_encode($o2) . ' ' . $r['url']);

    q("DELETE FROM custom_pages WHERE slug = 'lx-bill-shop'");
    q("INSERT INTO custom_pages (slug, title, content, is_active, checkout_items) VALUES ('lx-bill-shop', 'Bill shop', '<p>Shop</p>', 1, ?)",
        [json_encode([['name' => 'Sticker', 'prices' => ['USD' => '10'], 'qty_enabled' => true]])]);
    $pg = $shop->get("$APP/p/lx-bill-shop");
    $j = $preview(['page' => 'lx-bill-shop', 'coupon' => 'LXTFIVE', 'buyer_email' => 'codeshop2@example.test'], $pg);
    check("on a page with its own items, it says what the code takes off", $pg['status'] === 200 && body_has($pg, 'name="coupon"')
        && ($j['ok'] ?? false) && ($j['amount'] ?? 0) == 5 && ($j['percent'] ?? 1) == 0, json_encode($j));
    $shop->request('POST', "$APP/store/checkout", ['_csrf' => Browser::csrf($pg['body']), 'page' => 'lx-bill-shop', 'gateway' => 'example',
        'buyer_email' => 'codeshop2@example.test', 'buyer_name' => 'Cody Two', 'item_qty' => [0 => 2], 'coupon' => 'LXTFIVE']);
    $o3 = $lastOrder('codeshop2@example.test');
    check('...and checkout takes it off the items', $o3 && (float) $o3['subtotal'] == 20 && (float) $o3['discount_amount'] == 5 && (float) $o3['total'] == 15
        && $o3['coupon_code'] === 'LXTFIVE', json_encode($o3));

    section('billing: free trials');
    $tid = make_user('trial@example.test', ['name' => 'Tria Trial']);
    $tb = new Browser();
    login($tb, 'trial@example.test', 'correct horse battery');
    $page = $tb->get("$APP/subscription");
    check('a plan with a free trial offers it to a new member', body_has($page, 'Start a 14-day free trial') && body_has($page, 'Free for the first 14 days')
        && body_has($page, 'No card needed'));
    $hb = $hookRows('trial.started');
    $r = $tb->post("$APP/subscription/trial", ['_csrf' => Browser::csrf($page['body']), 'plan_id' => $planT]);
    $u = $userRow($tid);
    $trow = row("SELECT * FROM subscriptions WHERE user_id = ? AND status = 'trial'", [$tid]);
    check('starting it gives 14 days of the plan, with nothing to pay', $u['expires_at'] && abs(strtotime($u['expires_at']) - strtotime('+14 days')) < 300
        && (int) $u['plan_id'] === $planT && $u['trial_used_at'] && $trow && (float) $trow['amount'] == 0 && str_starts_with($trow['order_number'], 'TRIAL-')
        && body_has($r, 'Your 14-day free trial has started.'), json_encode([$u['expires_at'], $trow]));
    check('the plan page says it is a free trial', body_has($r, 'Free trial') && !body_has($r, 'Start a 14-day free trial'));
    check('trial.started goes to the webhook', $hookRows('trial.started') === $hb + 1);
    $r = $tb->post("$APP/subscription/trial", ['_csrf' => Browser::csrf($r['body']), 'plan_id' => $planT]);
    check('once only', body_has($r, 'A free trial is for new members, once.') && (int) row("SELECT COUNT(*) c FROM subscriptions WHERE user_id = ? AND status = 'trial'", [$tid])['c'] === 1);
    $p = $mb->get("$APP/subscription");
    $r = $mb->post("$APP/subscription/trial", ['_csrf' => Browser::csrf($p['body']), 'plan_id' => $planT]);
    check('not for a member who has paid before', !body_has($p, 'Start a 14-day free trial') && body_has($r, 'A free trial is for new members, once.')
        && $userRow($mid)['trial_used_at'] === null);
    $r = $mb->post("$APP/subscription/trial", ['_csrf' => Browser::csrf($p['body']), 'plan_id' => $planA]);
    check('a plan without one has none', body_has($r, 'This plan has no free trial.'));
    $uv = make_user('trial-unverified@example.test', ['name' => 'Una Verified', 'verified' => false]);
    $vb = new Browser();
    $lp = login($vb, 'trial-unverified@example.test', 'correct horse battery');
    $vb->request('POST', "$APP/subscription/trial", ['_csrf' => Browser::csrf($lp['body']), 'plan_id' => $planT]);
    check('not before the email is verified', $userRow($uv)['trial_used_at'] === null && $userRow($uv)['expires_at'] === null);

    $clearMail('trial@example.test');
    q("UPDATE users SET expires_at = DATE_ADD(NOW(), INTERVAL 3 DAY), expiry_notice_sent_at = NULL WHERE id = ?", [$tid]);
    (new Browser())->get("$APP/run-cron");
    $msg = wait_mail_to('trial@example.test');
    check('three days before it ends, the member is emailed that the trial ends', $msg && str_contains((string) mail_header($msg, 'Subject'), 'Your free trial ends in 3 days')
        && str_contains($mailText($msg), 'LX Bill Trial'), (string) mail_header((string) $msg, 'Subject'));
    $trialEnd = $userRow($tid)['expires_at'];
    $checkout($tb, ['plan_id' => $planT, 'gateway' => 'example']);
    $made = $latest($tid);
    $exHook($made['order_number'], 'paid', 1500);
    check("paying during the trial adds the plan's days after the trial's", ($latest($tid)['status'] ?? '') === 'paid'
        && abs(strtotime($userRow($tid)['expires_at']) - strtotime($trialEnd . ' +30 days')) < 120);
    check('...and the page no longer says free trial', body_has($tb->get("$APP/subscription"), 'Active subscription'));

    set_setting('pricing_model', 'flexible');
    set_setting('trial_days', '5');
    $fid = make_user('trial-flex@example.test', ['name' => 'Flex Trial']);
    $fb = new Browser();
    login($fb, 'trial-flex@example.test', 'correct horse battery');
    $page = $fb->get("$APP/subscription");
    $r = $fb->post("$APP/subscription/trial", ['_csrf' => Browser::csrf($page['body'])]);
    check('pay as you go: the trial in Settings, once', body_has($page, 'Try it free for 5 days') && abs(strtotime((string) $userRow($fid)['expires_at']) - strtotime('+5 days')) < 300
        && $userRow($fid)['plan_id'] === null && body_has($r, 'Your 5-day free trial has started.'));
    set_setting('pricing_model', 'fixed');
    set_setting('trial_days', '0');

    section('billing: a Stripe renewal that fails');
    $sid = make_user('renew@example.test', ['name' => 'Ren Ewal']);
    q("DELETE FROM subscriptions WHERE stripe_subscription_id IN ('sub_lxbill0', 'sub_lxbill1') OR order_number LIKE 'in_lxbill%'");
    q("UPDATE users SET stripe_customer_id = 'cus_lxbill', plan_id = ?, auto_renew = 1, expires_at = DATE_ADD(NOW(), INTERVAL 1 HOUR) WHERE id = ?", [$planA, $sid]);
    foreach (['sub_lxbill0' => 'in_lxbill00', 'sub_lxbill1' => 'in_lxbill0'] as $subId => $inv) {
        q("INSERT INTO subscriptions (user_id, plan_id, plan_name, amount, currency_code, duration_days, status, order_number, gateway, stripe_subscription_id, stripe_invoice_id)
            VALUES (?, ?, 'LX Bill Plan', 20, 'USD', 30, 'paid', ?, 'stripe', ?, ?)", [$sid, $planA, $inv, $subId, $inv]);
    }
    $paidThrough = $userRow($sid)['expires_at'];
    $failed = ['id' => 'in_lxbill1', 'object' => 'invoice', 'billing_reason' => 'subscription_cycle', 'subscription' => 'sub_lxbill1', 'customer' => 'cus_lxbill',
        'amount_due' => 2000, 'currency' => 'usd', 'attempt_count' => 1, 'hosted_invoice_url' => 'https://invoice.stripe.test/i/lxbill1', 'next_payment_attempt' => time() + 3 * 86400];
    $clearMail('renew@example.test');
    $lb = $logged('payment.failed');
    $hb = $hookRows('payment.failed');
    $r = $stripe('invoice.payment_failed', $failed);
    $u = $userRow($sid);
    check('a renewal fails: the member keeps access for the grace period (7 days)', $r['status'] === 200
        && abs(strtotime($u['expires_at']) - strtotime($paidThrough . ' +7 days')) < 120 && $u['grace_from'] === $paidThrough && $u['payment_failed_at'] !== null, json_encode($u));
    $msg = wait_mail_to('renew@example.test');
    check('...is emailed how to pay, with the invoice link', $msg && str_contains((string) mail_header($msg, 'Subject'), "We couldn't take your payment for LX Bill Plan")
        && str_contains($mailText($msg), 'https://invoice.stripe.test/i/lxbill1'));
    check('...and the activity log and the payment.failed webhook have it', $logged('payment.failed') === $lb + 1 && $hookRows('payment.failed') === $hb + 1);
    $rb = new Browser();
    login($rb, 'renew@example.test', 'correct horse battery');
    $p = $rb->get("$APP/subscription");
    check('their plan page says so, with a way to pay', body_has($p, "Your last payment didn't go through.") && body_has($p, 'Update payment'));
    $exp1 = $u['expires_at'];
    $stripe('invoice.payment_failed', ['attempt_count' => 2] + $failed);
    usleep(1500000);
    $u = $userRow($sid);
    check('a second failed try adds no days and sends no second email', $u['expires_at'] === $exp1 && $u['grace_from'] === $paidThrough
        && $mailsTo('renew@example.test') === 1 && $logged('payment.failed') === $lb + 2);

    $clearMail('renew@example.test');
    q("UPDATE users SET payment_failed_at = DATE_SUB(NOW(), INTERVAL 2 DAY), expires_at = DATE_ADD(NOW(), INTERVAL 3 DAY), expiry_notice_sent_at = NULL WHERE id = ?", [$sid]);
    (new Browser())->get("$APP/run-cron");
    $msg = wait_mail_to('renew@example.test');
    check('days before the grace period ends, the cron job reminds them', $msg && str_contains((string) mail_header($msg, 'Subject'), 'Your access ends on'));
    q("UPDATE users SET expires_at = ?, payment_failed_at = NOW() WHERE id = ?", [$exp1, $sid]);

    $stripe('invoice.paid', ['id' => 'in_lxbill1', 'object' => 'invoice', 'billing_reason' => 'subscription_cycle', 'subscription' => 'sub_lxbill1',
        'customer' => 'cus_lxbill', 'amount_paid' => 2000, 'currency' => 'usd']);
    $u = $userRow($sid);
    check('paid on a later try: the new period counts from the day paid access ended, not from the end of the grace period',
        abs(strtotime($u['expires_at']) - strtotime($paidThrough . ' +30 days')) < 120 && $u['grace_from'] === null && $u['payment_failed_at'] === null
        && (int) $u['auto_renew'] === 1, json_encode($u));

    $sub = ['id' => 'sub_lxbill1', 'object' => 'subscription', 'status' => 'active', 'cancel_at_period_end' => true];
    $lc = $logged('subscription.cancelled');
    $lr = $logged('subscription.resumed');
    $stripe('customer.subscription.updated', $sub);
    check("cancelled in Stripe's billing page: it no longer renews by itself", (int) $userRow($sid)['auto_renew'] === 0 && $logged('subscription.cancelled') === $lc + 1
        && !body_has($rb->get("$APP/subscription"), 'renews by itself'));
    $stripe('customer.subscription.updated', ['cancel_at_period_end' => false] + $sub);
    check('resumed: it renews again', (int) $userRow($sid)['auto_renew'] === 1 && $logged('subscription.resumed') === $lr + 1
        && body_has($rb->get("$APP/subscription"), 'renews by itself'));
    $stripe('customer.subscription.updated', ['cancel_at_period_end' => false] + $sub);
    check('the same news twice is logged once', $logged('subscription.resumed') === $lr + 1);

    $stripe('invoice.payment_failed', ['id' => 'in_lxbill2'] + $failed);
    $u = $userRow($sid);
    $gf = $u['grace_from'];
    $stripe('customer.subscription.deleted', ['id' => 'sub_lxbill0', 'object' => 'subscription', 'status' => 'canceled']);
    check('an old subscription ending changes nothing', $gf !== null && $userRow($sid)['expires_at'] === $u['expires_at'] && $userRow($sid)['grace_from'] === $gf);
    $le = $logged('subscription.ended');
    $stripe('customer.subscription.deleted', ['id' => 'sub_lxbill1', 'object' => 'subscription', 'status' => 'canceled']);
    $u = $userRow($sid);
    check('Stripe gives up and the subscription ends: so does the grace period', $u['expires_at'] === $gf && $u['grace_from'] === null
        && $u['payment_failed_at'] === null && (int) $u['auto_renew'] === 0 && $logged('subscription.ended') === $le + 1, json_encode($u));

    section('billing: refunds of one-time Stripe payments');
    $c5 = $code('LXTFIVE');
    q("UPDATE users SET expires_at = DATE_ADD(NOW(), INTERVAL 40 DAY) WHERE id = ?", [$mid]);
    q("DELETE FROM subscriptions WHERE order_number = 'TX-LXBILL-PI1'");
    q("INSERT INTO subscriptions (user_id, plan_id, plan_name, amount, currency_code, duration_days, status, order_number, gateway, stripe_payment_intent, coupon_id, coupon_code, discount_amount)
        VALUES (?, ?, 'LX Bill Plan', 15, 'USD', 30, 'paid', 'TX-LXBILL-PI1', 'stripe', 'pi_lxbill_plan', ?, 'LXTFIVE', 5)", [$mid, $planA, $c5['id']]);
    q("INSERT INTO coupon_redemptions (coupon_id, kind, order_number, user_id, email, amount_off, currency_code) VALUES (?, 'plan', 'TX-LXBILL-PI1', ?, 'coder@example.test', 5, 'USD')", [$c5['id'], $mid]);
    q("UPDATE coupons SET times_used = times_used + 1 WHERE id = ?", [$c5['id']]);
    $used = (int) $code('LXTFIVE')['times_used'];
    $exp = $userRow($mid)['expires_at'];
    $charge = ['id' => 'ch_lxbill1', 'object' => 'charge', 'refunded' => false, 'amount_refunded' => 500, 'payment_intent' => 'pi_lxbill_plan', 'invoice' => null];
    $stripe('charge.refunded', $charge);
    check('a partial refund changes nothing', row("SELECT status FROM subscriptions WHERE order_number = 'TX-LXBILL-PI1'")['status'] === 'paid' && $userRow($mid)['expires_at'] === $exp);
    $stripe('charge.refunded', ['refunded' => true, 'amount_refunded' => 1500] + $charge);
    check("refunded in full: the plan paid once is marked refunded, and its 30 days taken back",
        row("SELECT status FROM subscriptions WHERE order_number = 'TX-LXBILL-PI1'")['status'] === 'refunded'
        && abs(strtotime($userRow($mid)['expires_at']) - strtotime($exp . ' -30 days')) < 5);
    check('...and the code is given back', (int) $code('LXTFIVE')['times_used'] === $used - 1 && !row("SELECT id FROM coupon_redemptions WHERE order_number = 'TX-LXBILL-PI1'"));
    q("UPDATE orders SET gateway = 'stripe', stripe_payment_intent = 'pi_lxbill_store' WHERE id = ?", [$o['id']]);
    $hb = $hookRows('order.refunded');
    $stripe('charge.refunded', ['id' => 'ch_lxbill2', 'object' => 'charge', 'refunded' => true, 'payment_intent' => 'pi_lxbill_store', 'invoice' => null]);
    check('a store order paid once and refunded is marked so, gives its code back, and sends order.refunded',
        row("SELECT status FROM orders WHERE id = ?", [$o['id']])['status'] === 'refunded' && (int) $code('LXTSTORE')['times_used'] === 0 && $hookRows('order.refunded') === $hb + 1);

    section('billing: deleting a code');
    $cb = $code('LXTB');
    $q0 = $logged('coupon.deleted');
    $list = $ab->get("$APP/admin/coupons");
    $r = $ab->post("$APP/admin/coupons/" . $cb['id'] . '/delete', ['_csrf' => Browser::csrf($list['body'])]);
    check('a deleted code is gone, and logged', !$code('LXTB') && $logged('coupon.deleted') === $q0 + 1 && body_has($r, 'The code LXTB was deleted.'));
    q("DELETE FROM coupons WHERE code = 'LXTHALF'");
    check('orders that used a code keep it after it is deleted', (bool) row("SELECT id FROM subscriptions WHERE coupon_code = 'LXTHALF' AND status = 'paid'"));

    unlink("$ROOT/payments/ExampleGateway.php");
    $ids = array_filter([$mid, $tid, $uv, $fid, $sid]);
    q("DELETE FROM subscriptions WHERE user_id IN (" . implode(',', array_map('intval', $ids)) . ")");
    q("DELETE FROM api_keys WHERE user_id = ?", [$mid]);
    q("DELETE FROM users WHERE email IN ('coder@example.test', 'trial@example.test', 'trial-unverified@example.test', 'trial-flex@example.test', 'renew@example.test', 'billadmin@example.test')");
    q("DELETE FROM coupon_redemptions WHERE coupon_id IN (SELECT id FROM coupons WHERE code LIKE 'LXT%')");
    q("DELETE FROM coupons WHERE code LIKE 'LXT%'");
    q("DELETE FROM orders WHERE buyer_email LIKE 'codeshop%@example.test'");
    q("DELETE FROM products WHERE id = ?", [$prodId]);
    q("DELETE FROM custom_pages WHERE slug = 'lx-bill-shop'");
    q("DELETE FROM subscription_plans WHERE name LIKE 'LX Bill %'");
    foreach ($keepBill as $k => $v) {
        if ($v === null) {
            q("DELETE FROM settings WHERE `key` = ?", [$k]);
        } else {
            set_setting($k, $v);
        }
    }
    fresh_limits();
}

// ---- Invoices and tax by country --------------------------------------------------------------

if (in_array('invoices', $GROUPS, true)) {
    section('invoices: settings');
    fresh_limits();
    $ROOT = dirname(__DIR__);
    $keepInv = [];
    $invSettings = [
        'billing_enabled' => '1', 'pricing_model' => 'fixed', 'discount_enabled' => '0', 'campaign_enabled' => '0',
        'currency_code' => 'USD', 'currency_symbol' => '$', 'currency_map' => '', 'store_currency_switcher' => '0',
        'gateway_example_enabled' => '1', 'pay_example_secret_key' => 'sk_test_example', 'pay_example_webhook_secret' => 'whsec_example',
        'pay_example_api_url' => "$IDP/pay/v1", 'gateway_bayarcash_enabled' => '0', 'gateway_stripe_enabled' => '0',
        'stripe_sandbox' => '1', 'stripe_webhook_secret_test' => 'whsec_test', 'stripe_sk_test' => '',
        'store_enabled' => '1', 'store_fee_enabled' => '0', 'store_page_prefix' => 'p', 'trial_days' => '0', 'affiliate_enabled' => '0',
        'api_enabled' => '1', 'webhooks_enabled' => '1', 'webhook_url' => "$IDP/hooks", 'webhook_secret' => 'whsec_lxinv',
        'webhook_events' => 'invoice.issued,payment.succeeded', 'default_country' => 'US',
    ];
    $invKeys = ['invoices_enabled', 'invoice_prefix', 'invoice_next_number', 'invoice_digits', 'invoice_seller_name', 'invoice_seller_address',
        'invoice_seller_country', 'invoice_seller_tax_id', 'invoice_seller_email', 'invoice_notes', 'tax_enabled', 'tax_plans', 'tax_store',
        'tax_included', 'tax_reverse_charge', 'tax_default_rate', 'tax_default_name', 'tax_id_label', 'tax_rules'];
    foreach (array_merge(array_keys($invSettings), $invKeys) as $k) {
        $keepInv[$k] = setting_fresh($k);
    }
    foreach ($invSettings as $k => $v) {
        set_setting($k, $v);
    }
    @mkdir("$ROOT/payments", 0755, true);
    copy("$ROOT/payments/examples/ExampleGateway.php", "$ROOT/payments/ExampleGateway.php");
    idp('/_control/pay', ['secret_key' => 'sk_test_example']);
    hooks(['status' => 200]);
    $exHook = function ($order, $status, $amountMinor, $currency = 'USD') use ($APP) {
        $body = json_encode(['type' => 'checkout.updated', 'data' => ['id' => 'chk_' . substr(md5($order), 0, 12), 'reference' => $order,
            'status' => $status, 'amount' => $amountMinor, 'currency' => $currency]]);
        $t = (string) time();
        return (new Browser())->request('POST', "$APP/pay/example/notify", $body,
            ['Content-Type: application/json', 'Example-Signature: t=' . $t . ',v1=' . hash_hmac('sha256', $t . '.' . $body, 'whsec_example')]);
    };
    $stripe = function (string $type, array $obj) use ($APP) {
        $body = json_encode(['id' => 'evt_' . bin2hex(random_bytes(6)), 'type' => $type, 'data' => ['object' => $obj]]);
        $t = (string) time();
        return (new Browser())->request('POST', "$APP/subscription/stripe-webhook", $body,
            ['Content-Type: application/json', 'Stripe-Signature: t=' . $t . ',v1=' . hash_hmac('sha256', $t . '.' . $body, 'whsec_test')]);
    };
    $chkFor = function ($order) {
        foreach (idp('/_control/pay/checkouts') ?: [] as $c) {
            if (($c['reference'] ?? '') === $order) {
                return $c;
            }
        }
        return null;
    };
    $logged = fn($action) => (int) row("SELECT COUNT(*) c FROM admin_log WHERE action = ?", [$action])['c'];
    $hookRows = fn($event) => (int) row("SELECT COUNT(*) c FROM webhook_deliveries WHERE event = ?", [$event])['c'];
    $invOf = fn($kind, $ref) => row("SELECT * FROM invoices WHERE kind = ? AND ref = ?", [$kind, $ref]);
    $invData = fn($inv) => json_decode((string) ($inv['data'] ?? ''), true) ?: [];
    $year = date('Y');

    q("DELETE FROM invoices WHERE number LIKE 'LXT-%' OR buyer_email LIKE '%@lxinv.test'");
    q("DELETE FROM subscription_plans WHERE name LIKE 'LX Inv %'");
    q("INSERT INTO subscription_plans (name, amount, prices, duration_days, is_active, features) VALUES ('LX Inv Plan', 20, ?, 30, 1, '')", [json_encode(['USD' => '20'])]);
    $planI = (int) db()->lastInsertId();

    $ia = new Browser();
    make_user('invadmin@lxinv.test', ['name' => 'Inv Admin', 'role' => 'Admin']);
    login($ia, 'invadmin@lxinv.test', 'correct horse battery');
    $form = $ia->get("$APP/admin/invoices/settings");
    check('Admin > Invoices has a settings page for numbering, the seller and tax', $form['status'] === 200 && body_has($form, 'name="invoice_prefix"')
        && body_has($form, 'name="invoice_seller_address"') && body_has($form, 'name="rule_country[]"') && body_has($form, 'name="tax_reverse_charge"'));
    $good = [
        'invoices_enabled' => '1', 'invoice_prefix' => 'LXT-{YYYY}-', 'invoice_next_number' => '7', 'invoice_digits' => '4',
        'invoice_seller_name' => 'LX Test Sdn Bhd', 'invoice_seller_address' => "1 Jalan Ujian\n50000 Kuala Lumpur", 'invoice_seller_country' => 'MY',
        'invoice_seller_tax_id' => 'W10-1234-56789', 'invoice_seller_email' => 'billing@lxinv.test', 'invoice_notes' => 'Thank you for your business.',
        'tax_enabled' => '1', 'tax_plans' => '1', 'tax_store' => '1', 'tax_included' => '0', 'tax_reverse_charge' => '1',
        'rule_country' => ['MY', 'GB', ''], 'rule_name' => ['SST', 'VAT', ''], 'rule_rate' => ['8', '20', ''],
        'tax_default_rate' => '0', 'tax_default_name' => 'Tax', 'tax_id_label' => 'Tax ID',
    ];
    $save = function (array $f) use ($ia, $APP) {
        $form = $ia->get("$APP/admin/invoices/settings");
        return $ia->post("$APP/admin/invoices/settings", ['_csrf' => Browser::csrf($form['body'])] + $f);
    };
    check('a prefix with odd characters is refused', body_has($save(['invoice_prefix' => 'INV<x>'] + $good), 'The number prefix can have'));
    check('...and a next number below 1', body_has($save(['invoice_next_number' => '0'] + $good), 'The next invoice number must be a whole number from 1.'));
    check('...and a rate with no country, or over 100', body_has($save(['rule_country' => ['ZZ'], 'rule_name' => ['X'], 'rule_rate' => ['5']] + $good), 'Each tax rate needs a country from the list.')
        && body_has($save(['rule_rate' => ['8', '120', '']] + $good), 'The rate for United Kingdom must be a number from 0 to 100.'));
    check('...and nothing was saved', setting_fresh('invoice_prefix') !== 'INV<x>' && !str_contains((string) setting_fresh('tax_rules'), 'ZZ'));
    $before = $logged('invoices.settings_saved');
    $r = $save($good);
    $rules = json_decode((string) setting_fresh('tax_rules'), true);
    check('good settings are saved, with the rates sorted by country, and logged', body_has($r, 'Invoice and tax settings saved.') && setting_fresh('invoice_prefix') === 'LXT-{YYYY}-'
        && setting_fresh('invoice_next_number') === '7' && count($rules) === 2 && $rules[0]['country'] === 'MY' && (float) $rules[1]['rate'] == 20
        && $logged('invoices.settings_saved') === $before + 1, json_encode($rules));
    check('the page shows the next number', body_has($ia->get("$APP/admin/invoices/settings"), "LXT-$year-0007</strong>"));
    check('the store settings send the admin here for tax', body_has($ia->get("$APP/admin/store/settings"), 'Invoice and tax settings'));

    section('invoices: tax by country on plans');
    $mid = make_user('member@lxinv.test', ['name' => 'Mia Member']);
    $mb = new Browser();
    login($mb, 'member@lxinv.test', 'correct horse battery');
    $billing = function (Browser $b, array $f) use ($APP) {
        $p = $b->get("$APP/subscription");
        return $b->post("$APP/subscription/billing-details", ['_csrf' => Browser::csrf($p['body'])] + $f);
    };
    $sub = $mb->get("$APP/subscription");
    check('the plan page has billing details', body_has($sub, 'id="billing-details"') && body_has($sub, 'name="billing_country"') && body_has($sub, 'name="tax_id"'));
    check('a country not on the list is refused', body_has($billing($mb, ['billing_name' => 'Mia Sdn Bhd', 'billing_country' => 'XX']), 'Please choose a country from the list.'));
    check('...and an odd tax ID', body_has($billing($mb, ['billing_name' => 'Mia Sdn Bhd', 'billing_country' => 'MY', 'tax_id' => '<script>']), 'The Tax ID can have'));
    $r = $billing($mb, ['billing_name' => 'Mia Sdn Bhd', 'billing_address' => "2 Jalan Contoh\nPetaling Jaya", 'billing_country' => 'MY', 'tax_id' => '']);
    $u = row("SELECT billing_name, billing_address, billing_country, tax_id FROM users WHERE id = ?", [$mid]);
    check('billing details are saved', body_has($r, 'Your billing details were saved.') && $u['billing_name'] === 'Mia Sdn Bhd' && $u['billing_country'] === 'MY'
        && str_contains((string) $u['billing_address'], 'Petaling Jaya') && $u['tax_id'] === null, json_encode($u));
    $sub = $mb->get("$APP/subscription");
    check("the plans say the tax for the member's country is added, and show each price with it",
        body_has($sub, 'SST 8% for Malaysia is added at checkout.') && body_has($sub, '$21.60 with SST 8%'));
    $checkout = function (Browser $b, array $f) use ($APP) {
        $p = $b->get("$APP/subscription");
        return $b->request('POST', "$APP/subscription/checkout", ['_csrf' => Browser::csrf($p['body'])] + $f);
    };
    $latest = fn($uid) => row("SELECT * FROM subscriptions WHERE user_id = ? ORDER BY id DESC LIMIT 1", [$uid]);
    $checkout($mb, ['plan_id' => $planI, 'gateway' => 'example']);
    $s1 = $latest($mid);
    $chk = $s1 ? $chkFor($s1['order_number']) : null;
    check('checkout adds the tax to what the member pays, and keeps it on the payment', $s1 && (float) $s1['amount'] == 21.60 && (float) $s1['tax_amount'] == 1.60
        && (float) $s1['tax_rate'] == 8 && $s1['tax_name'] === 'SST' && $s1['tax_country'] === 'MY' && (int) $s1['tax_included'] === 0 && ($chk['amount'] ?? 0) === 2160,
        json_encode([$s1, $chk]));
    check('no invoice before it is paid', !$invOf('plan', $s1['order_number']));
    $hooksBefore = $hookRows('invoice.issued');
    $exHook($s1['order_number'], 'paid', 2160);
    $i1 = $invOf('plan', $s1['order_number']);
    $d1 = $invData($i1);
    check('paid: an invoice is issued with the next number, and the counter moves on', $i1 && $i1['number'] === "LXT-$year-0007" && setting_fresh('invoice_next_number') === '8'
        && (int) $i1['user_id'] === $mid && (float) $i1['total'] == 21.60 && (float) $i1['tax_amount'] == 1.60 && (float) $i1['subtotal'] == 20 && $i1['status'] === 'paid',
        json_encode($i1));
    check('...with the seller and the buyer as they were', ($d1['seller']['name'] ?? '') === 'LX Test Sdn Bhd' && ($d1['seller']['tax_id'] ?? '') === 'W10-1234-56789'
        && ($d1['buyer']['name'] ?? '') === 'Mia Sdn Bhd' && ($d1['buyer']['contact'] ?? '') === 'Mia Member' && ($d1['buyer']['country'] ?? '') === 'MY'
        && ($d1['paid_with'] ?? '') !== '', json_encode($d1));
    check('...and the invoice.issued webhook goes out', $hookRows('invoice.issued') === $hooksBefore + 1);
    $exHook($s1['order_number'], 'paid', 2160);
    check('a second "paid" from the payment service issues no second invoice and uses no number',
        (int) row("SELECT COUNT(*) c FROM invoices WHERE kind = 'plan' AND ref = ?", [$s1['order_number']])['c'] === 1 && setting_fresh('invoice_next_number') === '8');
    $page = (new Browser())->get("$APP/invoice/" . $i1['token']);
    check("the invoice's page shows it to anyone with its link, kept out of search engines", $page['status'] === 200 && body_has($page, "LXT-$year-0007")
        && body_has($page, 'LX Test Sdn Bhd') && body_has($page, 'Mia Sdn Bhd') && body_has($page, 'SST 8%') && body_has($page, '$21.60') && body_has($page, 'Malaysia')
        && body_has($page, 'Thank you for your business.') && body_has($page, 'noindex') && str_contains(implode(',', $page['headers']['x-robots-tag'] ?? []), 'noindex'));
    check('a made-up link finds nothing', (new Browser())->get("$APP/invoice/" . str_repeat('ab', 16))['status'] === 404
        && (new Browser())->get("$APP/invoice/not-a-token")['status'] === 404);
    $pdf = (new Browser())->get("$APP/invoice/" . $i1['token'] . '/pdf');
    $stream = preg_match('/stream\n(.*?)\nendstream/s', $pdf['body'], $m) ? (function_exists('gzuncompress') ? @gzuncompress($m[1]) : $m[1]) : '';
    check('...and its PDF downloads: a real PDF with the number, the seller and the total', $pdf['status'] === 200
        && str_starts_with($pdf['body'], '%PDF-1.4') && str_contains($pdf['body'], '%%EOF') && str_contains($pdf['body'], '/Helvetica-Bold')
        && str_contains(implode(',', $pdf['headers']['content-type'] ?? []), 'application/pdf')
        && str_contains(implode(',', $pdf['headers']['content-disposition'] ?? []), "Invoice-LXT-$year-0007.pdf")
        && is_string($stream) && str_contains($stream, "LXT-$year-0007") && str_contains($stream, 'LX Test Sdn Bhd') && str_contains($stream, '$21.60'),
        substr((string) $stream, 0, 200));
    $xref = preg_match('/startxref\n(\d+)\n/', $pdf['body'], $mx) ? (int) $mx[1] : -1;
    check("...whose cross-reference table is where the file says", $xref > 0 && substr($pdf['body'], $xref, 4) === 'xref');
    check('the billing history links to the invoice', body_has($mb->get("$APP/subscription"), 'invoice/' . $i1['token']));

    // Prices that include tax
    set_setting('tax_included', '1');
    $sub = $mb->get("$APP/subscription");
    check('with prices that include tax, the plans say so', body_has($sub, 'Prices include SST 8% for Malaysia.') && !body_has($sub, 'with SST 8%'));
    $checkout($mb, ['plan_id' => $planI, 'gateway' => 'example']);
    $s2 = $latest($mid);
    check('...and checkout charges the price, with the tax part of it kept', (float) $s2['amount'] == 20 && (float) $s2['tax_amount'] == 1.48 && (int) $s2['tax_included'] === 1, json_encode($s2));
    $exHook($s2['order_number'], 'paid', 2000);
    $i2 = $invOf('plan', $s2['order_number']);
    $p2 = (new Browser())->get("$APP/invoice/" . ($i2['token'] ?? 'x'));
    check('...and the invoice shows the tax included and the amount before tax', $i2 && $i2['number'] === "LXT-$year-0008" && body_has($p2, 'Includes SST 8%')
        && body_has($p2, '$1.48') && body_has($p2, 'Total before tax') && body_has($p2, '$18.52'));
    set_setting('tax_included', '0');

    // A business abroad: reverse charge
    $gid = make_user('gbbiz@lxinv.test', ['name' => 'Gus Brit']);
    $gb = new Browser();
    login($gb, 'gbbiz@lxinv.test', 'correct horse battery');
    $billing($gb, ['billing_name' => 'Brit Ltd', 'billing_country' => 'GB', 'tax_id' => 'gb123456789']);
    check('a tax ID is kept in capitals', row("SELECT tax_id FROM users WHERE id = ?", [$gid])['tax_id'] === 'GB123456789');
    check('a business in another country with a tax ID is told about the reverse charge', body_has($gb->get("$APP/subscription"), 'you account for it (reverse charge)'));
    $checkout($gb, ['plan_id' => $planI, 'gateway' => 'example']);
    $s3 = $latest($gid);
    check('...and pays no tax', (float) $s3['amount'] == 20 && (float) ($s3['tax_amount'] ?? 0) == 0 && $s3['tax_name'] === 'VAT' && $s3['tax_country'] === 'GB', json_encode($s3));
    $exHook($s3['order_number'], 'paid', 2000);
    $i3 = $invOf('plan', $s3['order_number']);
    $p3 = (new Browser())->get("$APP/invoice/" . ($i3['token'] ?? 'x'));
    check('...and the invoice says the buyer accounts for the tax', body_has($p3, 'Reverse charge: the buyer accounts for the tax.') && body_has($p3, 'VAT 0%')
        && body_has($p3, 'GB123456789'));
    $billing($gb, ['billing_name' => 'Brit Ltd', 'billing_country' => 'US', 'tax_id' => '']);
    check('a country with no rate pays none, and the page says nothing about tax', !body_has($gb->get("$APP/subscription"), 'class="tax-note"'));

    // A Stripe renewal: Stripe charged the price set in Stripe, so the tax is the part of it
    q("DELETE FROM subscriptions WHERE stripe_subscription_id = 'sub_lxinv' OR order_number = 'in_lxinv1'");
    q("UPDATE users SET stripe_customer_id = 'cus_lxinv', plan_id = ?, expires_at = DATE_ADD(NOW(), INTERVAL 2 DAY) WHERE id = ?", [$planI, $mid]);
    q("INSERT INTO subscriptions (user_id, plan_id, plan_name, amount, currency_code, duration_days, status, order_number, gateway, stripe_subscription_id, stripe_invoice_id)
        VALUES (?, ?, 'LX Inv Plan', 21.6, 'USD', 30, 'paid', 'in_lxinv0', 'stripe', 'sub_lxinv', 'in_lxinv0')", [$mid, $planI]);
    $stripe('invoice.paid', ['id' => 'in_lxinv1', 'object' => 'invoice', 'billing_reason' => 'subscription_cycle', 'subscription' => 'sub_lxinv',
        'customer' => 'cus_lxinv', 'amount_paid' => 2160, 'currency' => 'usd']);
    $s4 = row("SELECT * FROM subscriptions WHERE order_number = 'in_lxinv1'");
    $i4 = $invOf('plan', 'in_lxinv1');
    check('a Stripe renewal gets an invoice too, with the tax for the member\'s country in its price', $s4 && (float) $s4['tax_amount'] == 1.60
        && (int) $s4['tax_included'] === 1 && $i4 && (float) $i4['tax_amount'] == 1.60 && str_contains($invData($i4)['lines'][0]['description'] ?? '', 'renews automatically'),
        json_encode([$s4, $i4]));
    check('the invoices so far have numbers one after another, with no gaps', $i1['number'] === "LXT-$year-0007" && ($i2['number'] ?? '') === "LXT-$year-0008"
        && ($i3['number'] ?? '') === "LXT-$year-0009" && ($i4['number'] ?? '') === "LXT-$year-0010");

    section('invoices: tax and business details in the store');
    q("DELETE FROM orders WHERE buyer_email LIKE '%@lxinv.test'");
    q("DELETE FROM products WHERE slug = 'lx-inv-item'");
    q("INSERT INTO products (name, slug, amount, prices, is_active, taxable, delivery_type, delivery_content) VALUES ('LX inv item', 'lx-inv-item', 40, ?, 1, 1, 'text', 'lx-inv-secret')",
        [json_encode(['USD' => '40'])]);
    $prodI = (int) db()->lastInsertId();
    $shop = new Browser();
    $pp = $shop->get("$APP/store/lx-inv-item");
    check('the checkout asks for the country (tax differs by country) and offers business details', $pp['status'] === 200
        && body_has($pp, 'name="bill[country]"') && body_has($pp, 'name="bill[company]"') && body_has($pp, 'name="bill[tax_id]"'));
    $quote = function (array $f) use ($shop, $APP, $pp) {
        $r = $shop->request('POST', "$APP/store/quote", ['_csrf' => Browser::csrf($pp['body']), 'slug' => 'lx-inv-item'] + $f);
        return json_decode($r['body'], true) ?: ['raw' => substr($r['body'], 0, 200)];
    };
    $q1 = $quote(['bill' => ['country' => 'GB']]);
    $q2 = $quote(['bill' => ['country' => 'US']]);
    $q3 = $quote(['bill' => ['country' => 'GB', 'tax_id' => 'GB999']]);
    check('the lines follow the country picked: VAT for the UK, none where there is no rate, none for a business abroad',
        ($q1['products']['lx-inv-item']['totalRaw'] ?? null) == 48 && str_contains($q1['products']['lx-inv-item']['breakdown'] ?? '', 'VAT 20%')
        && ($q2['products']['lx-inv-item']['totalRaw'] ?? null) == 40
        && ($q3['products']['lx-inv-item']['totalRaw'] ?? null) == 40 && str_contains($q3['products']['lx-inv-item']['breakdown'] ?? '', 'reverse charge'),
        json_encode([$q1, $q2, $q3]));
    $shop->request('POST', "$APP/store/checkout", ['_csrf' => Browser::csrf($pp['body']), 'slug' => 'lx-inv-item', 'gateway' => 'example',
        'buyer_email' => 'buyer@lxinv.test', 'buyer_name' => 'Bea Buyer',
        'bill' => ['country' => 'GB', 'company' => 'Acme Widgets Ltd', 'address' => "10 Test Street\nLondon", 'tax_id' => '']]);
    $o1 = row("SELECT * FROM orders WHERE buyer_email = 'buyer@lxinv.test' ORDER BY id DESC LIMIT 1");
    $chk = $o1 ? $chkFor($o1['order_number']) : null;
    check('checkout adds the VAT for the UK, and keeps the business details', $o1 && (float) $o1['tax_amount'] == 8 && (float) $o1['total'] == 48
        && $o1['tax_name'] === 'VAT' && $o1['tax_country'] === 'GB' && str_contains((string) $o1['billing'], 'Acme Widgets Ltd') && ($chk['amount'] ?? 0) === 4800,
        json_encode([$o1, $chk]));
    $exHook($o1['order_number'], 'paid', 4800);
    $i5 = $invOf('store', $o1['order_number']);
    $d5 = $invData($i5);
    check('paid: the order gets the next invoice, made out to the business', $i5 && $i5['number'] === "LXT-$year-0011" && ($d5['buyer']['name'] ?? '') === 'Acme Widgets Ltd'
        && ($d5['buyer']['contact'] ?? '') === 'Bea Buyer' && str_contains($d5['buyer']['address'] ?? '', 'London') && (float) $i5['tax_amount'] == 8 && $i5['user_id'] === null,
        json_encode($i5));
    $ty = $shop->get("$APP/store/thank-you?o=" . $o1['token']);
    check('the order page links to the invoice and its PDF', body_has($ty, 'invoice/' . $i5['token']) && body_has($ty, 'invoice/' . $i5['token'] . '/pdf'));

    // A page's own items, with prices that include tax
    set_setting('tax_included', '1');
    q("DELETE FROM custom_pages WHERE slug = 'lx-inv-shop'");
    q("INSERT INTO custom_pages (slug, title, content, is_active, checkout_items) VALUES ('lx-inv-shop', 'Inv shop', '<p>Shop</p>', 1, ?)",
        [json_encode([['name' => 'Sticker', 'prices' => ['USD' => '10'], 'qty_enabled' => true]])]);
    $pg = $shop->get("$APP/p/lx-inv-shop");
    check("a page's own items work the tax out as the buyer picks a country", $pg['status'] === 200 && body_has($pg, 'name="bill[country]"')
        && body_has($pg, '"MY":[8,"SST"]') && body_has($pg, '"included":true') && body_has($pg, 'id="ckTaxInRow"'));
    $shop->request('POST', "$APP/store/checkout", ['_csrf' => Browser::csrf($pg['body']), 'page' => 'lx-inv-shop', 'gateway' => 'example',
        'buyer_email' => 'items@lxinv.test', 'buyer_name' => 'Ida Items', 'item_qty' => [0 => 2], 'bill' => ['country' => 'MY']]);
    $o2 = row("SELECT * FROM orders WHERE buyer_email = 'items@lxinv.test' ORDER BY id DESC LIMIT 1");
    check('...and checkout keeps the tax inside the price', $o2 && (float) $o2['subtotal'] == 20 && (float) $o2['tax_amount'] == 1.48 && (float) $o2['total'] == 20
        && (int) $o2['tax_included'] === 1 && $o2['tax_country'] === 'MY', json_encode($o2));
    set_setting('tax_included', '0');

    // A refund marks the invoice; it keeps its number
    q("UPDATE orders SET gateway = 'stripe', stripe_payment_intent = 'pi_lxinv_store' WHERE id = ?", [$o1['id']]);
    $stripe('charge.refunded', ['id' => 'ch_lxinv', 'object' => 'charge', 'refunded' => true, 'payment_intent' => 'pi_lxinv_store', 'invoice' => null]);
    $i5b = $invOf('store', $o1['order_number']);
    $p5 = (new Browser())->get("$APP/invoice/" . $i5['token']);
    check('a refund marks the invoice refunded, with the same number', ($i5b['status'] ?? '') === 'refunded' && $i5b['number'] === $i5['number']
        && $i5b['refunded_at'] !== null && body_has($p5, 'Refunded on'));

    section('invoices: the admin list, its CSV, and corrections');
    $list = $ia->get("$APP/admin/invoices");
    check('Admin > Invoices lists them, with totals and tax per currency', $list['status'] === 200 && body_has($list, "LXT-$year-0007") && body_has($list, "LXT-$year-0011")
        && body_has($list, 'Acme Widgets Ltd') && body_has($list, 'tax') && body_has($list, 'Refunded'));
    $f = $ia->get("$APP/admin/invoices?status=refunded&q=LXT");
    check('...filtered by status and searched', body_has($f, "LXT-$year-0011") && !body_has($f, "LXT-$year-0007"));
    $exported = $logged('invoices.exported');
    $csv = $ia->request('GET', "$APP/admin/invoices/export?q=LXT-$year");
    check('...and downloaded as CSV, logged', $csv['status'] === 200 && str_contains($csv['body'], 'Number,Issued,For,Order,Buyer') && str_contains($csv['body'], "LXT-$year-0011")
        && str_contains($csv['body'], 'GB') && $logged('invoices.exported') === $exported + 1);
    $ed = $ia->get("$APP/admin/invoices/" . $i3['id']);
    check("the buyer on an invoice can be corrected", $ed['status'] === 200 && body_has($ed, 'Brit Ltd'));
    $r = $ia->post("$APP/admin/invoices/" . $i3['id'], ['_csrf' => Browser::csrf($ed['body']), 'billing_name' => 'Brit Ltd', 'buyer_email' => 'not an email',
        'billing_country' => 'GB', 'tax_id' => 'GB123456789']);
    check('...but not with a bad email', body_has($r, "That email address doesn't look right."));
    $upd = $logged('invoice.updated');
    $ia->post("$APP/admin/invoices/" . $i3['id'], ['_csrf' => Browser::csrf($ed['body']), 'billing_name' => 'Brit Holdings Ltd', 'buyer_contact' => 'Gus Brit',
        'buyer_email' => 'gbbiz@lxinv.test', 'billing_address' => '5 Fleet St', 'billing_country' => 'GB', 'tax_id' => 'GB123456789']);
    $i3b = row("SELECT * FROM invoices WHERE id = ?", [$i3['id']]);
    check('...and the change is kept, with the same number and amounts, and logged', $i3b['buyer_name'] === 'Brit Holdings Ltd' && $i3b['number'] === $i3['number']
        && (float) $i3b['total'] == (float) $i3['total'] && ($invData($i3b)['buyer']['address'] ?? '') === '5 Fleet St' && $logged('invoice.updated') === $upd + 1);
    check('a payment on Admin > Transactions links to its invoice', body_has($ia->get("$APP/admin/transactions?search=" . urlencode($s1['order_number'])), 'invoice/' . $i1['token']));

    // The counter set back below numbers already used: the next invoice skips them
    set_setting('invoice_next_number', '8');
    $checkout($mb, ['plan_id' => $planI, 'gateway' => 'example']);
    $s6 = $latest($mid);
    $exHook($s6['order_number'], 'paid', 2160);
    $i6 = $invOf('plan', $s6['order_number']);
    check('a counter set back never gives a number twice', ($i6['number'] ?? '') === "LXT-$year-0012" && setting_fresh('invoice_next_number') === '13', json_encode($i6));

    // Turned off: no invoice
    set_setting('invoices_enabled', '0');
    $checkout($mb, ['plan_id' => $planI, 'gateway' => 'example']);
    $s7 = $latest($mid);
    $exHook($s7['order_number'], 'paid', 2160);
    check('with invoices off, a payment gets none', ($latest($mid)['status'] ?? '') === 'paid' && !$invOf('plan', $s7['order_number']));
    set_setting('invoices_enabled', '1');

    section('invoices: the API');
    $key = make_key($mb, $mid, 'read', 'Invoices');
    $r = api('GET', 'me/invoices', $key);
    $mine = array_column($r['json']['data'] ?? [], 'number');
    check('a member reads their own invoices', $r['status'] === 200 && in_array("LXT-$year-0007", $mine, true) && !in_array("LXT-$year-0011", $mine, true), substr($r['body'], 0, 300));
    $first = array_values(array_filter($r['json']['data'] ?? [], fn($x) => $x['number'] === "LXT-$year-0007"))[0] ?? [];
    check('...with the tax, the buyer and the links', ($first['tax']['amount'] ?? null) == 1.6 && ($first['tax_name'] ?? '') === 'SST' && ($first['buyer']['country'] ?? '') === 'MY'
        && str_contains($first['pdf_url'] ?? '', '/pdf'), json_encode($first));
    $r = api('GET', 'me/payments', $key);
    $pay = array_values(array_filter($r['json']['data'] ?? [], fn($x) => $x['order_number'] === $s1['order_number']))[0] ?? [];
    check('a payment says its invoice and its tax', ($pay['invoice']['number'] ?? '') === "LXT-$year-0007" && ($pay['tax']['name'] ?? '') === 'SST', json_encode($pay));
    $akey = make_key($ia, (int) row("SELECT id FROM users WHERE email = 'invadmin@lxinv.test'")['id'], 'admin', 'Invoices admin');
    $r = api('GET', "admin/invoices/LXT-$year-0011", $akey);
    check('the admin reads any invoice by its number', $r['status'] === 200 && ($r['json']['data']['status'] ?? '') === 'refunded' && ($r['json']['data']['kind'] ?? '') === 'order');
    check('...and an unknown number is a 404', api('GET', 'admin/invoices/NOPE-1', $akey)['status'] === 404);
    check('...and members can\'t use the admin list', api('GET', 'admin/invoices', $key)['status'] === 403);

    section('invoices: revenue per currency');
    q("INSERT INTO subscriptions (user_id, plan_id, plan_name, amount, currency_code, duration_days, status, order_number, gateway) VALUES (?, ?, 'LX Inv Plan', 30, 'EUR', 30, 'paid', 'TX-LXINV-EUR', 'example')", [$mid, $planI]);
    $st = $ia->get("$APP/admin/statistics");
    check('Statistics shows revenue in one currency at a time, with a picker', body_has($st, 'Revenue in') && body_has($st, 'cur=EUR'));
    $st = $ia->get("$APP/admin/statistics?cur=EUR");
    check('...and in euros when picked', preg_match('/aria-current="page"[^>]*>EUR</', $st['body']) === 1 && body_has($st, '€30.00'));

    unlink("$ROOT/payments/ExampleGateway.php");
    $ids = array_map('intval', array_filter([$mid, $gid]));
    q("DELETE FROM subscriptions WHERE user_id IN (" . implode(',', $ids) . ")");
    q("DELETE FROM api_keys WHERE user_id IN (SELECT id FROM users WHERE email LIKE '%@lxinv.test')");
    q("DELETE FROM invoices WHERE number LIKE 'LXT-%' OR buyer_email LIKE '%@lxinv.test'");
    q("DELETE FROM orders WHERE buyer_email LIKE '%@lxinv.test'");
    q("DELETE FROM users WHERE email LIKE '%@lxinv.test'");
    q("DELETE FROM products WHERE id = ?", [$prodI]);
    q("DELETE FROM custom_pages WHERE slug = 'lx-inv-shop'");
    q("DELETE FROM subscription_plans WHERE name LIKE 'LX Inv %'");
    foreach ($keepInv as $k => $v) {
        if ($v === null) {
            q("DELETE FROM settings WHERE `key` = ?", [$k]);
        } else {
            set_setting($k, $v);
        }
    }
    fresh_limits();
}

if (in_array('affiliates', $GROUPS, true)) {
    section('affiliates: commissions in the currency paid');
    fresh_limits();
    $ROOT = dirname(__DIR__);
    $affSettings = [
        'billing_enabled' => '1', 'pricing_model' => 'fixed', 'discount_enabled' => '0', 'campaign_enabled' => '0',
        'currency_code' => 'USD', 'currency_symbol' => '$', 'store_currency_switcher' => '0',
        'currency_map' => json_encode([
            ['region' => 'en', 'code' => 'USD', 'symbol' => '$', 'position' => 'prefix', 'enabled' => 1, 'is_default' => 1],
            ['region' => 'de', 'code' => 'EUR', 'symbol' => '€', 'position' => 'prefix', 'enabled' => 1, 'is_default' => 0],
        ]),
        'gateway_example_enabled' => '1', 'pay_example_secret_key' => 'sk_test_example', 'pay_example_webhook_secret' => 'whsec_example',
        'pay_example_api_url' => "$IDP/pay/v1", 'gateway_bayarcash_enabled' => '0', 'gateway_stripe_enabled' => '0',
        'stripe_sandbox' => '1', 'stripe_webhook_secret_test' => 'whsec_test', 'stripe_sk_test' => '',
        'trial_days' => '0', 'affiliate_enabled' => '1', 'affiliate_rate_free' => '10', 'affiliate_rate_pro' => '30',
        'affiliate_minimum_payout' => '50', 'affiliate_minimum_payouts' => '', 'affiliate_payout_day' => '15',
        'last_payout_run' => date('Y-m'), 'invoices_enabled' => '0', 'tax_enabled' => '0', 'tax_plans' => '0', 'tax_included' => '0',
        'tax_reverse_charge' => '0', 'tax_rules' => '', 'default_country' => 'US',
    ];
    $keepAff = [];
    foreach (array_keys($affSettings) as $k) {
        $keepAff[$k] = setting_fresh($k);
    }
    foreach ($affSettings as $k => $v) {
        set_setting($k, $v);
    }
    @mkdir("$ROOT/payments", 0755, true);
    copy("$ROOT/payments/examples/ExampleGateway.php", "$ROOT/payments/ExampleGateway.php");
    idp('/_control/pay', ['secret_key' => 'sk_test_example']);
    $exHook = function ($order, $status, $amountMinor, $currency = 'USD') use ($APP) {
        $body = json_encode(['type' => 'checkout.updated', 'data' => ['id' => 'chk_' . substr(md5($order), 0, 12), 'reference' => $order,
            'status' => $status, 'amount' => $amountMinor, 'currency' => $currency]]);
        $t = (string) time();
        return (new Browser())->request('POST', "$APP/pay/example/notify", $body,
            ['Content-Type: application/json', 'Example-Signature: t=' . $t . ',v1=' . hash_hmac('sha256', $t . '.' . $body, 'whsec_example')]);
    };
    q("DELETE FROM affiliate_earnings WHERE affiliate_id IN (SELECT id FROM users WHERE email LIKE '%@lxaff.test')");
    q("DELETE FROM payouts WHERE user_id IN (SELECT id FROM users WHERE email LIKE '%@lxaff.test')");
    q("DELETE FROM subscriptions WHERE user_id IN (SELECT id FROM users WHERE email LIKE '%@lxaff.test')");
    q("DELETE FROM subscription_plans WHERE name LIKE 'LX Aff %'");
    q("INSERT INTO subscription_plans (name, amount, prices, duration_days, is_active, features, recurring_tracking) VALUES ('LX Aff Plan', 100, ?, 30, 1, '', 1)",
        [json_encode(['USD' => '100', 'EUR' => '90'])]);
    $planA = (int) db()->lastInsertId();

    $aid = make_user('affiliate@lxaff.test', ['name' => 'Ada Affiliate']);
    q("UPDATE users SET payout_method = 'local_bank', bank_name = 'Test Bank', bank_account_number = '12345678', bank_account_holder = 'Ada Affiliate',
        currency_code = 'USD', currency_symbol = '$', currency_position = 'prefix' WHERE id = ?", [$aid]);
    $u1 = make_user('dollar@lxaff.test', ['name' => 'Dan Dollar']);
    $u2 = make_user('euro@lxaff.test', ['name' => 'Eva Euro']);
    q("UPDATE users SET affiliate_id = ?, currency_code = 'USD', currency_symbol = '$', currency_position = 'prefix' WHERE id = ?", [$aid, $u1]);
    q("UPDATE users SET affiliate_id = ?, currency_code = 'EUR', currency_symbol = '€', currency_position = 'prefix' WHERE id = ?", [$aid, $u2]);
    $buy = function ($email, $currency, $minor) use ($APP, $planA, $exHook) {
        $b = new Browser();
        login($b, $email, 'correct horse battery');
        $p = $b->get("$APP/subscription");
        $b->request('POST', "$APP/subscription/checkout", ['_csrf' => Browser::csrf($p['body']), 'plan_id' => $planA, 'gateway' => 'example']);
        $s = row("SELECT s.* FROM subscriptions s JOIN users u ON u.id = s.user_id WHERE u.email = ? ORDER BY s.id DESC LIMIT 1", [$email]);
        if ($s) {
            $exHook($s['order_number'], 'paid', $minor, $currency);
        }
        return $s;
    };
    $earned = fn($code) => (float) row("SELECT SUM(commission_amount) t FROM affiliate_earnings WHERE affiliate_id = ? AND currency_code = ?", [$aid, $code])['t'];
    $s1 = $buy('dollar@lxaff.test', 'USD', 10000);
    $s2 = $buy('euro@lxaff.test', 'EUR', 9000);
    check('a payment in dollars earns the affiliate a commission in dollars', $s1 && $s1['currency_code'] === 'USD' && $earned('USD') == 10, json_encode([$s1, $earned('USD')]));
    check('...and a payment in euros, one in euros', $s2 && $s2['currency_code'] === 'EUR' && $earned('EUR') == 9, json_encode([$s2, $earned('EUR')]));

    $ab = new Browser();
    login($ab, 'affiliate@lxaff.test', 'correct horse battery');
    $d = $ab->get("$APP/affiliate");
    check('the affiliate page shows each currency on its own, never added up', body_has($d, '$10.00') && body_has($d, '€9.00') && !body_has($d, '19.00'));
    check('...with progress toward each currency\'s own minimum', body_has($d, 'aria-label="USD balance toward the minimum payout"')
        && body_has($d, 'aria-label="EUR balance toward the minimum payout"') && body_has($d, '$10.00 / $50.00') && body_has($d, 'Each one is paid on its own'));
    $e = $ab->get("$APP/affiliate/earnings");
    check('each commission shows in its own currency', body_has($e, '+$10.00') && body_has($e, '+€9.00'));
    $rk = $ab->get("$APP/affiliate/rankings?type=lifetime");
    check('rankings are in one currency at a time, the member\'s own first', body_has($rk, 'name="cur"') && body_has($rk, '<option value="EUR"') && body_has($rk, '$10.00') && !body_has($rk, '€9.00'));
    $rk = $ab->get("$APP/affiliate/rankings?type=lifetime&cur=EUR");
    check('...and in euros when picked', body_has($rk, '€9.00') && !body_has($rk, '$10.00'));

    section('affiliates: payouts per currency');
    make_user('affadmin@lxaff.test', ['name' => 'Aff Admin', 'role' => 'Admin']);
    $adm = new Browser();
    login($adm, 'affadmin@lxaff.test', 'correct horse battery');
    $page = $adm->get("$APP/admin/settings");
    check('the affiliate settings have a minimum payout for each other currency', body_has($page, 'name="affiliate_min_payout[EUR]"') && body_has($page, 'Minimum payout (USD)'));
    $adm->post("$APP/admin/settings", ['_csrf' => Browser::csrf($page['body']), 'form_section' => 'affiliate', 'affiliate_enabled' => '1', 'affiliate_minimum_payout' => '50',
        'affiliate_min_payout' => ['EUR' => '20', 'XX1' => '5', 'GBP' => 'abc']]);
    check('...saved for real currency codes and amounts only', json_decode((string) setting_fresh('affiliate_minimum_payouts'), true) == ['EUR' => 20], (string) setting_fresh('affiliate_minimum_payouts'));
    $pp = $adm->get("$APP/admin/payouts");
    check('Admin > Payouts lists each currency\'s unpaid balance on its own row, with its minimum', body_has($pp, '$10.00') && body_has($pp, '€9.00')
        && body_has($pp, 'name="currency" value="EUR"') && body_has($pp, 'name="currency" value="USD"') && body_has($pp, 'Minimum €20.00') && body_has($pp, 'Minimum $50.00'));
    $manual = function ($cur) use ($adm, $APP, $aid) {
        $pp = $adm->get("$APP/admin/payouts");
        return $adm->post("$APP/admin/payouts/manual/$aid", ['_csrf' => Browser::csrf($pp['body'])] + ($cur === null ? [] : ['currency' => $cur]));
    };
    $r = $manual(null);
    check('paying without saying which currency is refused when there are two', body_has($r, 'more than one currency') && !row("SELECT id FROM payouts WHERE user_id = ?", [$aid]));
    $manual('EUR');
    $pe = row("SELECT * FROM payouts WHERE user_id = ? ORDER BY id DESC LIMIT 1", [$aid]);
    check('paying the euro row pays the euros, and only them', $pe && $pe['currency_code'] === 'EUR' && (float) $pe['amount'] == 9
        && (int) row("SELECT COUNT(*) c FROM affiliate_earnings WHERE payout_id = ?", [$pe['id'] ?? 0])['c'] === 1
        && (int) row("SELECT COUNT(*) c FROM affiliate_earnings WHERE affiliate_id = ? AND payout_id IS NULL AND currency_code = 'USD'", [$aid])['c'] === 1, json_encode($pe));
    check('...and the activity log says the currency', str_contains((string) (row("SELECT detail FROM admin_log WHERE action = 'payout.created' ORDER BY id DESC LIMIT 1")['detail'] ?? ''), '"currency":"EUR"'));
    check('the affiliate sees the payout in euros', body_has($ab->get("$APP/affiliate/payouts"), '€9.00'));

    section('affiliates: the monthly payout pays each currency on its own');
    set_setting('affiliate_minimum_payout', '5');
    q("UPDATE affiliate_earnings SET created_at = DATE_SUB(NOW(), INTERVAL 40 DAY) WHERE affiliate_id = ? AND payout_id IS NULL", [$aid]);
    q("INSERT INTO affiliate_earnings (affiliate_id, referred_user_id, transaction_amount, commission_rate, commission_amount, currency_code, source_invoice_id, created_at)
        VALUES (?, ?, 30, 10, 3, 'EUR', 'TX-LXAFF-OLD', DATE_SUB(NOW(), INTERVAL 40 DAY))", [$aid, $u2]);
    set_setting('affiliate_payout_day', '1');
    set_setting('last_payout_run', '');
    $ab->get("$APP/affiliate"); // the page runs the month's payouts when they're due
    $pu = row("SELECT * FROM payouts WHERE user_id = ? AND currency_code = 'USD'", [$aid]);
    check('the dollars clear the dollar minimum and are paid in dollars', $pu && (float) $pu['amount'] == 10 && $pu['status'] === 'processing', json_encode($pu));
    check('...while €3 under the €20 minimum waits for a later month', (int) row("SELECT COUNT(*) c FROM payouts WHERE user_id = ? AND currency_code = 'EUR'", [$aid])['c'] === 1
        && (int) row("SELECT COUNT(*) c FROM affiliate_earnings WHERE affiliate_id = ? AND currency_code = 'EUR' AND payout_id IS NULL", [$aid])['c'] === 1);
    check('...and the month is marked done', setting_fresh('last_payout_run') === date('Y-m'));

    section('affiliates: a renewal earns on the price without its tax, in its currency');
    set_setting('tax_enabled', '1');
    set_setting('tax_plans', '1');
    set_setting('tax_rules', json_encode([['country' => 'DE', 'name' => 'VAT', 'rate' => 19]]));
    $stripe = function (string $type, array $obj) use ($APP) {
        $body = json_encode(['id' => 'evt_' . bin2hex(random_bytes(6)), 'type' => $type, 'data' => ['object' => $obj]]);
        $t = (string) time();
        return (new Browser())->request('POST', "$APP/subscription/stripe-webhook", $body,
            ['Content-Type: application/json', 'Stripe-Signature: t=' . $t . ',v1=' . hash_hmac('sha256', $t . '.' . $body, 'whsec_test')]);
    };
    q("UPDATE users SET billing_country = 'DE', stripe_customer_id = 'cus_lxaff', plan_id = ?, expires_at = DATE_ADD(NOW(), INTERVAL 2 DAY) WHERE id = ?", [$planA, $u2]);
    q("INSERT INTO subscriptions (user_id, plan_id, plan_name, amount, currency_code, duration_days, status, order_number, gateway, stripe_subscription_id, stripe_invoice_id)
        VALUES (?, ?, 'LX Aff Plan', 119, 'EUR', 30, 'paid', 'in_lxaff0', 'stripe', 'sub_lxaff', 'in_lxaff0')", [$u2, $planA]);
    $stripe('invoice.paid', ['id' => 'in_lxaff1', 'object' => 'invoice', 'billing_reason' => 'subscription_cycle', 'subscription' => 'sub_lxaff',
        'customer' => 'cus_lxaff', 'amount_paid' => 11900, 'currency' => 'eur']);
    $ren = row("SELECT * FROM affiliate_earnings WHERE source_invoice_id = 'in_lxaff1'");
    check('€119 with €19 VAT earns 10% of €100, in euros', $ren && $ren['currency_code'] === 'EUR' && (float) $ren['commission_amount'] == 10, json_encode($ren));

    section('affiliates: admin totals per currency');
    $st = $adm->get("$APP/admin/statistics?cur=EUR");
    check('Statistics shows payouts in the currency picked', body_has($st, '€9.00'));
    $st = $adm->get("$APP/admin/statistics?cur=USD");
    check('...and in dollars', body_has($st, '$10.00'));
    $csv = $adm->request('GET', "$APP/admin/payouts/export");
    check('the payouts download gives each payout its own currency', preg_match('/,9\.00,"?EUR"?,/', $csv['body']) === 1 && preg_match('/,10\.00,"?USD"?,/', $csv['body']) === 1);
    $ul = $adm->get("$APP/admin/users?q=affiliate%40lxaff.test");
    check('the users list shows each affiliate\'s earnings per currency', body_has($ul, '$10.00') && body_has($ul, '€22.00'));

    section('affiliates: older commissions get the currency they were paid in');
    q("INSERT INTO affiliate_earnings (affiliate_id, referred_user_id, transaction_amount, commission_rate, commission_amount, currency_code, source_invoice_id) VALUES (?, ?, 90, 10, 9, NULL, ?)",
        [$aid, $u2, $s2['order_number'] ?? 'x']);
    $legacy = (int) db()->lastInsertId();
    q("INSERT INTO affiliate_earnings (affiliate_id, referred_user_id, transaction_amount, commission_rate, commission_amount, currency_code, source_invoice_id) VALUES (?, ?, 5, 10, 0.5, '', 'TX-LXAFF-NONE')",
        [$aid, $u1]);
    $orphan = (int) db()->lastInsertId();
    (require "$ROOT/database/migrations/014_affiliate_currency.php")->up(db());
    check('the update fills it in from the payment, else the default currency', row("SELECT currency_code FROM affiliate_earnings WHERE id = ?", [$legacy])['currency_code'] === 'EUR'
        && row("SELECT currency_code FROM affiliate_earnings WHERE id = ?", [$orphan])['currency_code'] === 'USD');

    unlink("$ROOT/payments/ExampleGateway.php");
    q("DELETE FROM affiliate_earnings WHERE affiliate_id IN (SELECT id FROM users WHERE email LIKE '%@lxaff.test')");
    q("DELETE FROM payouts WHERE user_id IN (SELECT id FROM users WHERE email LIKE '%@lxaff.test')");
    q("DELETE FROM subscriptions WHERE user_id IN (SELECT id FROM users WHERE email LIKE '%@lxaff.test')");
    q("DELETE FROM users WHERE email LIKE '%@lxaff.test'");
    q("DELETE FROM subscription_plans WHERE name LIKE 'LX Aff %'");
    foreach ($keepAff as $k => $v) {
        if ($v === null) {
            q("DELETE FROM settings WHERE `key` = ?", [$k]);
        } else {
            set_setting($k, $v);
        }
    }
    fresh_limits();
}

if (in_array('teams', $GROUPS, true)) {
    section('teams: a plan with seats, invites by email');
    fresh_limits();
    $ROOT = dirname(__DIR__);
    $teamSettings = [
        'billing_enabled' => '1', 'pricing_model' => 'fixed', 'api_enabled' => '1', 'trial_days' => '0',
        'webhooks_enabled' => '1', 'webhook_url' => "$IDP/hooks", 'webhook_events' => 'team.member_joined,team.member_left', 'webhook_secret' => 'whsec_lxteam',
        'disable_email_verify' => '0',
    ];
    $keepTeam = [];
    foreach (array_keys($teamSettings) as $k) {
        $keepTeam[$k] = setting_fresh($k);
    }
    foreach ($teamSettings as $k => $v) {
        set_setting($k, $v);
    }
    hooks(['status' => 200]);
    q("DELETE FROM users WHERE email LIKE '%@lxteam.test'");
    q("DELETE FROM subscription_plans WHERE name LIKE 'LX Team %'");
    q("DELETE FROM webhook_deliveries WHERE event LIKE 'team.%'");
    q("INSERT INTO subscription_plans (name, amount, prices, duration_days, is_active, features, seats) VALUES ('LX Team Trio', 30, ?, 30, 1, '', 3)", [json_encode(['USD' => '30'])]);
    $trio = (int) db()->lastInsertId();
    $oid = make_user('owner@lxteam.test', ['name' => 'Olive Owner']);
    q("UPDATE users SET plan_id = ?, expires_at = DATE_ADD(NOW(), INTERVAL 30 DAY) WHERE id = ?", [$trio, $oid]);
    $ownerUntil = row("SELECT expires_at FROM users WHERE id = ?", [$oid])['expires_at'];
    $amy = make_user('amy@lxteam.test', ['name' => 'Amy Adams']);
    $ben = make_user('ben@lxteam.test', ['name' => 'Ben Brown']);
    $cat = make_user('cat@lxteam.test', ['name' => 'Cat Cole']);
    $hookCount = fn($event) => (int) row("SELECT COUNT(*) c FROM webhook_deliveries WHERE event = ?", [$event])['c'];
    $linkIn = fn($r) => preg_match('#team/join/([a-f0-9]{48})#', $r['body'], $m) ? $m[1] : null;

    $cb = new Browser();
    login($cb, 'cat@lxteam.test', 'correct horse battery');
    $tp = $cb->get("$APP/team");
    check('the Team page is in the menu', strpos($tp['body'], 'href="' . url('team') . '"') !== false || body_has($tp, '/team"'));
    check('without a team plan it points to the plans that have seats', body_has($tp, 'Bring your team on one plan') && body_has($tp, 'LX Team Trio · 3 people'));
    $sp = $cb->get("$APP/subscription");
    check('plan cards say how many people a plan covers', body_has($sp, 'For up to 3 people'));

    $ob = new Browser();
    login($ob, 'owner@lxteam.test', 'correct horse battery');
    $tp = $ob->get("$APP/team");
    check('an owner gets a team named after them', body_has($tp, "Olive's team") && (int) row("SELECT COUNT(*) c FROM teams WHERE owner_id = ?", [$oid])['c'] === 1);
    check('...with their own seat counted', preg_match('/1 <span[^>]*>of 3</', $tp['body']) === 1);
    $r = $ob->post("$APP/team/invite", ['_csrf' => Browser::csrf($tp['body']), 'email' => 'owner@lxteam.test']);
    check('inviting yourself is refused', body_has($r, "That's your own email"));
    $r = $ob->post("$APP/team/invite", ['_csrf' => Browser::csrf($r['body']), 'email' => 'not an email']);
    check('so is an address that is not one', body_has($r, 'Enter a valid email address'));
    $r = $ob->post("$APP/team/invite", ['_csrf' => Browser::csrf($r['body']), 'email' => ' Amy@LXteam.test ']);
    $amyToken = $linkIn($r);
    $inv = row("SELECT * FROM team_members WHERE email = 'amy@lxteam.test'");
    check('an invite is sent, and its link shown once to share by hand', body_has($r, 'Invite sent to amy@lxteam.test') && $amyToken !== null);
    check('...only a hash of the link is kept', $inv && $inv['user_id'] === null && $amyToken !== null && $inv['token_hash'] === hash('sha256', $amyToken) && strpos(json_encode($inv), $amyToken) === false);
    $again = $ob->get("$APP/team");
    check('...and the link is not shown again', $linkIn($again) === null);
    $logged = false;
    for ($i = 0; $i < 20 && !$logged; $i++) {
        $logged = (bool) row("SELECT id FROM email_logs WHERE recipient = 'amy@lxteam.test' AND template_slug = 'team_invite'");
        if (!$logged) usleep(250000);
    }
    check('the invite goes out with the team_invite email', $logged);
    $r = $ob->post("$APP/team/invite", ['_csrf' => Browser::csrf($again['body']), 'email' => 'ben@lxteam.test']);
    $benToken = $linkIn($r);
    $r = $ob->post("$APP/team/invite", ['_csrf' => Browser::csrf($r['body']), 'email' => 'cat@lxteam.test']);
    check('open invites hold seats: a third is refused on a 3-seat plan', body_has($r, 'Every seat is taken') && !row("SELECT id FROM team_members WHERE email = 'cat@lxteam.test'"));

    section('teams: joining with the link');
    $gb = new Browser();
    $jp = $gb->get("$APP/team/join/$amyToken");
    check('signed out, the link explains the invite and asks to sign in', body_has($jp, "Join Olive's team") && body_has($jp, 'amy@lxteam.test') && body_has($jp, 'Sign in'));
    $after = login($gb, 'amy@lxteam.test', 'correct horse battery');
    check('...and after signing in it comes straight back to the invite', strpos(path_of($after), "/team/join/$amyToken") !== false && body_has($after, 'Join the team'));
    $bb = new Browser();
    login($bb, 'ben@lxteam.test', 'correct horse battery');
    $wrong = $bb->get("$APP/team/join/$amyToken");
    check('someone signed in with another email cannot take it', body_has($wrong, 'This invite is for amy@lxteam.test') && !body_has($wrong, 'Join the team</button>'));
    $r = $bb->post("$APP/team/join/$amyToken", ['_csrf' => Browser::csrf($wrong['body'])]);
    check('...not even by posting the form', row("SELECT user_id FROM team_members WHERE email = 'amy@lxteam.test'")['user_id'] === null);
    $joined = $gb->post("$APP/team/join/$amyToken", ['_csrf' => Browser::csrf($after['body'])]);
    $m = row("SELECT * FROM team_members WHERE email = 'amy@lxteam.test'");
    check('the invited person joins', body_has($joined, "Welcome to Olive's team") && (int) $m['user_id'] === $amy && $m['joined_at'] !== null && $m['token_hash'] === null, preg_match('#alert-error">(.*?)</div>#s', $joined['body'], $em) ? trim(strip_tags($em[1])) : 'no alert');
    check('...and the team.member_joined webhook goes out', $hookCount('team.member_joined') === 1);
    $payload = json_decode((string) row("SELECT payload FROM webhook_deliveries WHERE event = 'team.member_joined'")['payload'], true);
    check('...naming the team, the owner and the member', ($payload['data']['team']['name'] ?? '') === "Olive's team" && ($payload['data']['member']['email'] ?? '') === 'amy@lxteam.test'
        && ($payload['data']['owner']['email'] ?? '') === 'owner@lxteam.test' && ($payload['data']['member']['active'] ?? false) === true);
    $reuse = $gb->get("$APP/team/join/$amyToken");
    check('a used link stops working', body_has($reuse, "This invite isn't valid"));
    $dash = $gb->get("$APP/dashboard");
    check("a member has access, until the owner's end date", body_has($dash, "Olive's team") && body_has($dash, 'Active until ' . date('M j, Y', strtotime($ownerUntil))));
    $sub = $gb->get("$APP/subscription");
    check('their subscription page says the team covers them', body_has($sub, "You have access through Olive's team"));
    $mine = $gb->get("$APP/team");
    check('their Team page shows whose plan they are on', body_has($mine, 'On Olive Owner') && body_has($mine, 'Leave team'));
    $key = make_key($gb, $amy, 'read', 'Team');
    $me = api('GET', 'me', $key);
    check('the API shows the access and the team', ($me['json']['data']['subscription']['active'] ?? null) === true && ($me['json']['data']['subscription']['team']['name'] ?? '') === "Olive's team"
        && ($me['json']['data']['active'] ?? null) === true, substr($me['body'], 0, 300));
    $plansApi = api('GET', 'plans', $key);
    $trioApi = array_values(array_filter($plansApi['json']['data'] ?? [], fn($p) => ($p['id'] ?? 0) === $trio));
    check('...and how many seats each plan has', ($trioApi[0]['seats'] ?? null) === 3);
    $notOwner = $gb->post("$APP/team/remove", ['_csrf' => Browser::csrf($mine['body']), 'member' => (string) $m['id']]);
    check('a member cannot remove people', body_has($notOwner, 'That person is not on your team') && row("SELECT id FROM team_members WHERE id = ?", [$m['id']]) !== null);

    section('teams: seats, plan changes and the end of the plan');
    $bj = $bb->get("$APP/team/join/$benToken");
    $bb->post("$APP/team/join/$benToken", ['_csrf' => Browser::csrf($bj['body'])]);
    check('the second member fills the last seat', (int) row("SELECT COUNT(*) c FROM team_members WHERE joined_at IS NOT NULL AND email IN ('amy@lxteam.test','ben@lxteam.test')")['c'] === 2);
    q("UPDATE team_members SET joined_at = DATE_SUB(NOW(), INTERVAL 1 DAY) WHERE email = 'amy@lxteam.test'");
    $adm = new Browser();
    make_user('admin@lxteam.test', ['name' => 'Team Admin', 'role' => 'Admin']);
    login($adm, 'admin@lxteam.test', 'correct horse battery');
    $ep = $adm->get("$APP/admin/plans/edit/$trio");
    check('the plan form has a seats field', strpos($ep['body'], 'name="seats"') !== false && strpos($ep['body'], 'value="3"') !== false);
    $adm->post("$APP/admin/plans/edit/$trio", ['_csrf' => Browser::csrf($ep['body']), 'name' => 'LX Team Trio', 'prices' => ['USD' => '30'], 'duration_days' => '30',
        'features' => '', 'is_active' => '1', 'normal_discount_type' => 'none', 'normal_discount_value' => '0', 'campaign_discount_type' => 'percentage', 'campaign_discount_value' => '0', 'seats' => '2', 'trial_days' => '0']);
    check('an admin can change the seats, and it is logged', (int) row("SELECT seats FROM subscription_plans WHERE id = ?", [$trio])['seats'] === 2
        && strpos((string) (row("SELECT detail FROM admin_log WHERE action = 'plan.updated' ORDER BY id DESC LIMIT 1")['detail'] ?? ''), 'seats') !== false);
    $bd = $bb->get("$APP/dashboard");
    $ad = $gb->get("$APP/dashboard");
    check('with fewer seats, the member who joined last loses access', body_has($bd, 'Free') && !body_has($bd, "Olive's team"));
    check('...and the first keeps it', body_has($ad, 'Active until'));
    $bt = $bb->get("$APP/team");
    check('the one left out is told why', body_has($bt, 'No seat') && body_has($bt, 'joined before you'));
    $ot = $ob->get("$APP/team");
    check('the owner sees who has no seat', body_has($ot, 'No seat') && body_has($ot, 'Has access'));
    q("UPDATE subscription_plans SET seats = 3 WHERE id = ?", [$trio]);
    $bd = $bb->get("$APP/dashboard");
    check('more seats give access back', body_has($bd, 'Active until'));

    q("UPDATE users SET expires_at = DATE_SUB(NOW(), INTERVAL 1 HOUR) WHERE id = ?", [$oid]);
    $ad = $gb->get("$APP/dashboard");
    $at = $gb->get("$APP/team");
    check("when the owner's plan ends, the members' access ends with it", body_has($ad, 'Free') && body_has($at, 'Plan ended'));
    $ot = $ob->get("$APP/team");
    check('...and the owner is told the team has no access', body_has($ot, "Your plan doesn't include a team right now") && strpos($ot['body'], 'name="email"') === false);
    q("UPDATE users SET expires_at = DATE_ADD(NOW(), INTERVAL 60 DAY) WHERE id = ?", [$oid]);
    $ad = $gb->get("$APP/dashboard");
    check("a renewal reaches the members at once, with the owner's new date", body_has($ad, 'Active until ' . date('M j, Y', strtotime('+60 days'))));
    q("UPDATE users SET expires_at = DATE_ADD(NOW(), INTERVAL 90 DAY), plan_id = NULL WHERE id = ?", [$amy]);
    $ad = $gb->get("$APP/dashboard");
    check('a member with a longer plan of their own keeps their own date', body_has($ad, 'Active until ' . date('M j, Y', strtotime('+90 days'))));
    q("UPDATE users SET expires_at = NULL WHERE id = ?", [$amy]);

    section('teams: leaving, removing, cancelling and resending');
    $bt = $bb->get("$APP/team");
    $r = $bb->post("$APP/team/leave", ['_csrf' => Browser::csrf($bt['body'])]);
    check('a member can leave', body_has($r, "You left Olive's team") && !row("SELECT id FROM team_members WHERE email = 'ben@lxteam.test'"));
    $left = json_decode((string) (row("SELECT payload FROM webhook_deliveries WHERE event = 'team.member_left' ORDER BY id DESC LIMIT 1")['payload'] ?? ''), true);
    check('...with the team.member_left webhook, by the member', ($left['data']['by'] ?? '') === 'member' && ($left['data']['member']['email'] ?? '') === 'ben@lxteam.test');
    $ot = $ob->get("$APP/team");
    $amyRow = row("SELECT id FROM team_members WHERE email = 'amy@lxteam.test'");
    $r = $ob->post("$APP/team/remove", ['_csrf' => Browser::csrf($ot['body']), 'member' => (string) $amyRow['id']]);
    $ad = $gb->get("$APP/dashboard");
    check('the owner can remove someone, who loses access', body_has($r, 'amy@lxteam.test is no longer on your team') && body_has($ad, 'Free'));
    $left = json_decode((string) (row("SELECT payload FROM webhook_deliveries WHERE event = 'team.member_left' ORDER BY id DESC LIMIT 1")['payload'] ?? ''), true);
    check('...the webhook says the owner did it', ($left['data']['by'] ?? '') === 'owner');
    $r = $ob->post("$APP/team/invite", ['_csrf' => Browser::csrf($r['body']), 'email' => 'cat@lxteam.test']);
    $catToken = $linkIn($r);
    $catRow = row("SELECT * FROM team_members WHERE email = 'cat@lxteam.test'");
    $r = $ob->post("$APP/team/resend", ['_csrf' => Browser::csrf($r['body']), 'member' => (string) $catRow['id']]);
    $catToken2 = $linkIn($r);
    $old = $cb->get("$APP/team/join/$catToken");
    check('sending again makes a new link, and the old one stops working', $catToken2 !== null && $catToken2 !== $catToken && body_has($old, "This invite isn't valid"));
    q("UPDATE team_members SET invite_expires_at = DATE_SUB(NOW(), INTERVAL 1 MINUTE) WHERE id = ?", [$catRow['id']]);
    $exp = $cb->get("$APP/team/join/$catToken2");
    check('an invite runs out after its days', body_has($exp, 'This invite ran out'));
    $r = $cb->post("$APP/team/join/$catToken2", ['_csrf' => Browser::csrf($exp['body'])]);
    check('...and cannot be used then', row("SELECT user_id FROM team_members WHERE id = ?", [$catRow['id']])['user_id'] === null);
    $ot = $ob->get("$APP/team");
    check('the owner sees it ran out', body_has($ot, 'Expired'));
    $r = $ob->post("$APP/team/remove", ['_csrf' => Browser::csrf($ot['body']), 'member' => (string) $catRow['id']]);
    check('an invite can be cancelled', body_has($r, 'The invite to cat@lxteam.test is cancelled') && !row("SELECT id FROM team_members WHERE id = ?", [$catRow['id']]));
    $r = $ob->post("$APP/team/rename", ['_csrf' => Browser::csrf($r['body']), 'name' => '<b>Olive</b> & Co']);
    check('the team can be renamed, shown safely', (string) row("SELECT name FROM teams WHERE owner_id = ?", [$oid])['name'] === '<b>Olive</b> & Co'
        && strpos($r['body'], '<b>Olive</b>') === false && strpos($r['body'], '&lt;b&gt;Olive&lt;/b&gt; &amp; Co') !== false);

    section('teams: one team per person');
    $o2 = make_user('owner2@lxteam.test', ['name' => 'Otto Other']);
    q("UPDATE users SET plan_id = ?, expires_at = DATE_ADD(NOW(), INTERVAL 30 DAY) WHERE id = ?", [$trio, $o2]);
    $r = $ob->post("$APP/team/invite", ['_csrf' => Browser::csrf($r['body']), 'email' => 'amy@lxteam.test']);
    $t1 = $linkIn($r);
    $aj = $gb->get("$APP/team/join/$t1");
    $gb->post("$APP/team/join/$t1", ['_csrf' => Browser::csrf($aj['body'])]);
    $o2b = new Browser();
    login($o2b, 'owner2@lxteam.test', 'correct horse battery');
    $p2 = $o2b->get("$APP/team");
    $r2 = $o2b->post("$APP/team/invite", ['_csrf' => Browser::csrf($p2['body']), 'email' => 'amy@lxteam.test']);
    $t2 = $linkIn($r2);
    $aj2 = $gb->get("$APP/team/join/$t2");
    check('someone on a team cannot join a second one', body_has($aj2, "You're already on a team"));
    $au = $adm->get("$APP/admin/users/edit/$amy");
    check("the admin sees a member's team on their page", body_has($au, "Olive Owner</a>'s team") && body_has($au, 'has access through it'));
    $ou = $adm->get("$APP/admin/users/edit/$oid");
    check("...and an owner's", body_has($ou, 'Runs <b>Olive</b> & Co') || body_has($ou, 'Runs &lt;b&gt;Olive&lt;/b&gt; &amp; Co'));
    require_once "$ROOT/services/Teams.php";
    $export = user_data_export($oid);
    check("the owner's data download lists the team", ($export['team']['role'] ?? '') === 'owner' && in_array('amy@lxteam.test', array_column($export['team']['members'] ?? [], 'email'), true));
    q("DELETE FROM users WHERE id = ?", [$oid]);
    check("deleting the owner's account removes the team", !row("SELECT id FROM teams WHERE owner_id = ?", [$oid]) && !row("SELECT id FROM team_members WHERE email = 'amy@lxteam.test' AND team_id NOT IN (SELECT id FROM teams WHERE owner_id = ?)", [$o2]));

    set_setting('billing_enabled', '0');
    $off = $cb->request('GET', "$APP/team");
    check('with billing off there is no Team page', $off['status'] === 404);

    q("DELETE FROM users WHERE email LIKE '%@lxteam.test'");
    q("DELETE FROM subscription_plans WHERE name LIKE 'LX Team %'");
    q("DELETE FROM webhook_deliveries WHERE event LIKE 'team.%'");
    foreach ($keepTeam as $k => $v) {
        if ($v === null) {
            q("DELETE FROM settings WHERE `key` = ?", [$k]);
        } else {
            set_setting($k, $v);
        }
    }
    fresh_limits();
}

// ---- The developer API and webhooks --------------------------------------------------------------

function api($method, $path, $key = null, $body = null)
{
    global $APP;
    $h = ['Accept: application/json'];
    if ($key !== null) {
        $h[] = "Authorization: Bearer $key";
    }
    if ($body !== null) {
        $h[] = 'Content-Type: application/json';
        $body = json_encode($body);
    }
    $r = (new Browser())->request($method, "$APP/api/v1/" . ltrim($path, '/'), $body, $h, false);
    $r['json'] = json_decode($r['body'], true);
    return $r;
}

function hooks($set = null)
{
    global $IDP;
    $ch = curl_init("$IDP/_control/hooks");
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true]);
    if ($set !== null) {
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($set)]);
    }
    $out = json_decode((string) curl_exec($ch), true);
    curl_close($ch);
    return $out;
}

// A key made through the profile page, the way a user makes one; returns it as shown once
function make_key(Browser $b, $userId, $scope, $name = 'Test key')
{
    global $APP;
    $page = $b->get("$APP/user/" . hash_id($userId));
    $r = $b->post("$APP/user/api-keys", ['_csrf' => Browser::csrf($page['body']), 'name' => $name, 'scope' => $scope, 'expires' => '90']);
    preg_match('/id="new-api-key"[^>]*>(lx_[0-9a-f]{40})</', $r['body'], $m);
    return $m[1] ?? null;
}

if (in_array('api', $GROUPS, true)) {
    section('api: keys, scopes and the rate limit');
    $was = [];
    foreach (['api_enabled', 'api_rate_limit', 'webhooks_enabled', 'webhook_url', 'webhook_events', 'webhook_secret', 'fcm_enabled'] as $k) {
        $was[$k] = setting_fresh($k);
    }
    set_setting('api_enabled', '0');
    set_setting('api_rate_limit', '120');
    set_setting('webhooks_enabled', '0');
    $r = api('GET', 'me');
    check('off, the API answers 404 with a reason', $r['status'] === 404 && ($r['json']['error']['code'] ?? '') === 'api_off', $r['body']);

    $adminId = make_user('apiadmin@example.test', ['name' => 'Api Admin', 'role' => 'Admin']);
    $ab = new Browser();
    login($ab, 'apiadmin@example.test', 'correct horse battery');
    $page = $ab->get("$APP/admin/developer");
    $ab->post("$APP/admin/developer", ['_csrf' => Browser::csrf($page['body']), 'api_enabled' => '1', 'api_rate_limit' => '120',
        'webhook_url' => '', 'webhook_events' => ['user.created', 'ticket.created', 'order.paid']]);
    check('an admin turns it on in Admin > Developer', setting_fresh('api_enabled') === '1');
    $r = api('GET', '');
    check('it says who it is, with no key needed', $r['status'] === 200 && ($r['json']['data']['api'] ?? '') === 'v1' && $r['json']['data']['signed_in'] === null);
    check('a request without a key is refused, saying how to send one', api('GET', 'me')['status'] === 401);

    $uid = make_user('apiuser@example.test', ['name' => 'Api User']);
    $ub = new Browser();
    login($ub, 'apiuser@example.test', 'correct horse battery');
    $read = make_key($ub, $uid, 'read', 'Reader');
    check('a user makes a key on their profile, shown once', is_string($read) && !str_contains($ub->get("$APP/user/" . hash_id($uid))['body'], (string) $read));
    $stored = row("SELECT * FROM api_keys WHERE user_id = ?", [$uid]);
    check('only its hash is kept, with its first characters to know it by',
        $stored && $stored['token_hash'] === hash('sha256', (string) $read) && $stored['prefix'] === substr((string) $read, 0, 10) && !str_contains(json_encode($stored), (string) $read));
    $r = api('GET', 'me', $read);
    check('the key signs in: GET /me is the key\'s owner', $r['status'] === 200 && ($r['json']['data']['email'] ?? '') === 'apiuser@example.test'
        && array_key_exists('subscription', $r['json']['data']) && !isset($r['json']['data']['password']), $r['body']);
    check('the answer carries the rate limit', ($r['headers']['x-ratelimit-limit'][0] ?? '') === '120');
    check('a wrong key is refused', api('GET', 'me', 'lx_' . str_repeat('0', 40))['status'] === 401);
    check('so is the extension API with it (keys and extension tokens are separate)', (new Browser())->request('GET', "$APP/api/extension/session", null, ["Authorization: Bearer $read"], false)['status'] === 401);
    $r = api('PATCH', 'me', $read, ['name' => 'Renamed']);
    check('a read key can\'t change anything', $r['status'] === 403 && ($r['json']['error']['code'] ?? '') === 'scope');
    check('no session cookie is given to the API', !isset(api('GET', 'me', $read)['headers']['set-cookie']));

    $write = make_key($ub, $uid, 'write', 'Writer');
    $r = api('PATCH', 'me', $write, ['name' => 'Api Person', 'phone' => '+44 20 7946 0958']);
    check('a write key changes the name and phone (made international)', $r['status'] === 200 && $r['json']['data']['name'] === 'Api Person'
        && row("SELECT phone FROM users WHERE id = ?", [$uid])['phone'] === '+442079460958', $r['body']);
    $r = api('PATCH', 'me', $write, ['phone' => 'call me']);
    check('a bad field answers 422 naming it', $r['status'] === 422 && isset($r['json']['error']['fields']['phone']), $r['body']);
    $r = api('PATCH', 'me', $write, ['timezone' => 'Asia/Kuala_Lumpur']);
    check('it sets the time zone dates are shown in', $r['status'] === 200 && ($r['json']['data']['timezone'] ?? '') === 'Asia/Kuala_Lumpur', $r['body']);
    check('a zone that does not exist answers 422', isset(api('PATCH', 'me', $write, ['timezone' => 'Nowhere/Here'])['json']['error']['fields']['timezone']));
    $r = (new Browser())->request('PATCH', "$APP/api/v1/me", '{not json', ["Authorization: Bearer $write", 'Content-Type: application/json'], false);
    check('a body that isn\'t JSON answers 400', $r['status'] === 400);
    $r = api('DELETE', 'me', $write);
    check('a method an address doesn\'t take answers 405 with Allow', $r['status'] === 405 && str_contains($r['headers']['allow'][0] ?? '', 'PATCH'));
    check('an unknown address answers 404 in JSON', api('GET', 'nope', $write)['json']['error']['code'] === 'not_found');
    $r = (new Browser())->request('OPTIONS', "$APP/api/v1/me", null, ['Origin: https://app.example', 'Access-Control-Request-Method: PATCH'], false);
    check('browsers may call it from other sites (CORS preflight)', $r['status'] === 204 && ($r['headers']['access-control-allow-origin'][0] ?? '') === '*');

    $r = (new Browser())->request('POST', "$APP/user/api-keys", ['name' => 'x', 'scope' => 'read'], [], false);
    check('keys can\'t be made without signing in and the form token', in_array($r['status'], [302, 419], true) && !row("SELECT id FROM api_keys WHERE name = 'x'"));
    make_key($ub, $uid, 'admin', 'Sneaky');
    check('a user who isn\'t an admin can\'t make an admin key', !row("SELECT id FROM api_keys WHERE user_id = ? AND scope = 'admin'", [$uid]));

    @array_map('unlink', glob(ROOT_PATH . '/tmp/api_rate/*') ?: []);
    set_setting('api_rate_limit', '3');
    $codes = [];
    for ($i = 0; $i < 5; $i++) {
        $r = api('GET', 'me/subscription', $read);
        $codes[] = $r['status'];
    }
    check('past the limit a key gets 429, with Retry-After', in_array(429, $codes, true) && isset($r['headers']['retry-after']) && $codes[0] === 200, json_encode($codes));
    set_setting('api_rate_limit', '120');
    @array_map('unlink', glob(ROOT_PATH . '/tmp/api_rate/*') ?: []);

    q("UPDATE api_keys SET expires_at = NOW() - INTERVAL 1 MINUTE WHERE token_hash = ?", [hash('sha256', $read)]);
    check('an expired key is refused, saying so', api('GET', 'me', $read)['json']['error']['code'] === 'key_expired');
    $page = $ub->get("$APP/user/" . hash_id($uid));
    $kid = row("SELECT id FROM api_keys WHERE token_hash = ?", [hash('sha256', $write)])['id'];
    $ub->post("$APP/user/api-keys/$kid/revoke", ['_csrf' => Browser::csrf($page['body'])]);
    check('a revoked key stops at once', api('GET', 'me', $write)['status'] === 401);
    $write = make_key($ub, $uid, 'write', 'Writer 2');

    set_setting('maintenance_enabled', '1');
    check('in maintenance the API answers 503', api('GET', 'me', $write)['status'] === 503);
    $cron = (new Browser())->request('GET', "$APP/run-cron");
    $paid = [(new Browser())->request('POST', "$APP/store/webhook", ['order_number' => 'none']),
        (new Browser())->request('POST', "$APP/subscription/stripe-webhook", []),
        (new Browser())->request('POST', "$APP/pay/example/notify", [])];
    check('but the cron job still runs, and payment services still reach their addresses',
        $cron['status'] === 200 && !array_filter($paid, fn ($r) => in_array($r['status'], [301, 302, 303], true)),
        json_encode([$cron['status'], array_map(fn ($r) => $r['status'], $paid)]));
    set_setting('maintenance_enabled', '0');

    section('api: your own data');
    $r = api('GET', 'plans');
    check('plans need no key, with prices in the currency asked for', $r['status'] === 200 && is_array($r['json']['data'])
        && (!$r['json']['data'] || isset($r['json']['data'][0]['price']['amount'], $r['json']['data'][0]['price']['currency'])), substr($r['body'], 0, 300));

    $other = make_user('apiother@example.test', ['name' => 'Someone Else']);
    q("INSERT INTO support_tickets (user_id, name, email, subject, message, status) VALUES (?, 'Someone Else', 'apiother@example.test', 'Theirs', 'x', 'open')", [$other]);
    $theirs = (int) db()->lastInsertId();
    $r = api('POST', 'me/tickets', $write, ['subject' => 'Help with the API', 'message' => 'How do I page through?']);
    $tid = $r['json']['data']['id'] ?? 0;
    check('a ticket is opened (201)', $r['status'] === 201 && $tid && row("SELECT user_id FROM support_tickets WHERE id = ?", [$tid])['user_id'] == $uid, $r['body']);
    $r = api('POST', "me/tickets/$tid/replies", $write, ['message' => 'Found it, thanks']);
    check('and answered', $r['status'] === 201 && count($r['json']['data']['replies']) === 1 && $r['json']['data']['replies'][0]['from'] === 'user');
    $r = api('GET', 'me/tickets', $write);
    check('listed a page at a time, with the totals', $r['status'] === 200 && $r['json']['meta']['total'] === 1 && $r['json']['meta']['page'] === 1);
    check('another user\'s ticket is not found', api('GET', "me/tickets/$theirs", $write)['status'] === 404);
    check('nor can it be answered', api('POST', "me/tickets/$theirs/replies", $write, ['message' => 'x'])['status'] === 404);
    check('a ticket needs a subject and message', api('POST', 'me/tickets', $write, ['subject' => ''])['status'] === 422);

    set_setting('fcm_enabled', '1');
    q("DELETE FROM notifications WHERE title LIKE 'API test %'");
    q("INSERT INTO notifications (title, body, target_type, created_at) VALUES ('API test everyone', 'x', 'all', NOW() + INTERVAL 1 SECOND)");
    q("INSERT INTO notifications (title, body, target_type, created_at) VALUES ('API test paying', 'x', 'pro', NOW() + INTERVAL 1 SECOND)");
    q("INSERT INTO notifications (user_id, title, body, target_type, created_at) VALUES (?, 'API test just them', 'x', 'specific', NOW() + INTERVAL 1 SECOND)", [$other]);
    q("INSERT INTO notifications (user_id, title, body, target_type, created_at) VALUES (?, 'API test just me', 'x', 'specific', NOW() + INTERVAL 1 SECOND)", [$uid]);
    $titles = array_column(api('GET', 'me/notifications?per_page=100', $write)['json']['data'] ?? [], 'title');
    check('a user sees what was sent to everyone and to them, not to paying users or to someone else',
        in_array('API test everyone', $titles, true) && in_array('API test just me', $titles, true)
        && !in_array('API test paying', $titles, true) && !in_array('API test just them', $titles, true), json_encode($titles));
    $page = $ub->get("$APP/notifications");
    check('the notifications page follows the same rule', body_has($page, 'API test everyone') && !body_has($page, 'API test paying') && !body_has($page, 'API test just them'));
    $r = api('POST', 'me/notifications/read', $write);
    $unread = array_filter(api('GET', 'me/notifications?per_page=100', $write)['json']['data'], fn($n) => !$n['read']);
    check('they\'re marked read', $r['status'] === 200 && !$unread);

    section('api: admin keys');
    $adm = make_key($ab, $adminId, 'admin', 'Back office');
    $r = api('GET', 'admin/users?search=apiuser@example.test', $adm);
    check('an admin key finds users', $r['status'] === 200 && ($r['json']['data'][0]['id'] ?? 0) === $uid, $r['body']);
    check('a user key can\'t', api('GET', 'admin/users', $write)['status'] === 403);
    hooks(['status' => 200]);
    $page = $ab->get("$APP/admin/developer");
    $ab->post("$APP/admin/developer", ['_csrf' => Browser::csrf($page['body']), 'api_enabled' => '1', 'api_rate_limit' => '120',
        'webhooks_enabled' => '1', 'webhook_url' => "$IDP/hooks", 'webhook_events' => array_keys([
            'user.created' => 1, 'payment.succeeded' => 1, 'payment.refunded' => 1, 'subscription.expired' => 1, 'order.paid' => 1, 'ticket.created' => 1])]);
    $secret = setting_fresh('webhook_secret');
    $r = api('POST', 'admin/users', $adm, ['name' => 'Made By Api', 'email' => 'madebyapi@example.test', 'phone' => '+14155550123']);
    $new = $r['json']['data']['id'] ?? 0;
    check('it adds a user, verified, who can set a password with "Forgot password"', $r['status'] === 201 && $new
        && row("SELECT email_verified_at FROM users WHERE id = ?", [$new])['email_verified_at'] !== null, $r['body']);
    check('the same email twice is refused', api('POST', 'admin/users', $adm, ['name' => 'Again', 'email' => 'madebyapi@example.test'])['status'] === 422);
    $r = api('PATCH', "admin/users/$new", $adm, ['add_days' => 30]);
    check('it gives a user 30 days of access', $r['status'] === 200 && $r['json']['data']['active'] === true && $r['json']['data']['subscription']['days_left'] >= 29, $r['body']);
    $r = api('PATCH', "admin/users/$new", $adm, ['access_until' => null]);
    check('and takes it away', $r['json']['data']['active'] === false);
    check('a key can\'t take its own owner\'s admin role away', api('PATCH', "admin/users/$adminId", $adm, ['role' => 'User'])['status'] === 422);
    check('nor delete its owner', api('DELETE', "admin/users/$adminId", $adm)['status'] === 409);
    $r = api('DELETE', "admin/users/$new", $adm);
    check('it deletes a user', $r['status'] === 200 && !row("SELECT id FROM users WHERE id = ?", [$new]));
    $logged = row("SELECT * FROM admin_log WHERE action = 'user.deleted' AND target_id = ? AND via = 'api'", [$new]);
    check("changes made through the API are in the activity log, under the key's owner",
        $logged && (int) $logged['actor_id'] === $adminId && $logged['target_label'] === 'madebyapi@example.test'
        && (bool) row("SELECT id FROM admin_log WHERE action = 'user.updated' AND target_id = ? AND via = 'api'", [$new]));
    $r = api('POST', 'admin/notifications', $adm, ['title' => 'API test to one', 'body' => 'Hello', 'audience' => 'user', 'user_id' => $uid]);
    check('it sends a notification to one user', $r['status'] === 201 && in_array('API test to one', array_column(api('GET', 'me/notifications', $write)['json']['data'], 'title'), true));
    $r = api('GET', 'admin/stats', $adm);
    check('and reads the numbers', $r['status'] === 200 && $r['json']['data']['users']['total'] > 0 && is_array($r['json']['data']['this_month']['plan_payments']));
    check('payments, orders and tickets are listed', api('GET', 'admin/payments', $adm)['status'] === 200 && api('GET', 'admin/orders?status=paid', $adm)['status'] === 200
        && api('GET', 'admin/tickets?status=open', $adm)['status'] === 200);
    check('a bad date is refused', api('GET', 'admin/orders?since=whenever', $adm)['status'] === 422);
    q("UPDATE users SET role = 'User' WHERE id = ?", [$adminId]);
    check('an admin key stops managing once its owner is no longer an admin', api('GET', 'admin/users', $adm)['status'] === 403);
    q("UPDATE users SET role = 'Admin' WHERE id = ?", [$adminId]);

    section('api: webhooks');
    $got = hooks()['got'] ?? [];
    $hook = null;
    foreach ($got as $g) {
        if ($g['event'] === 'user.created') {
            $hook = $g;
        }
    }
    $body = json_decode($hook['body'] ?? '', true);
    check('a user added through the API sends user.created', $hook && ($body['type'] ?? '') === 'user.created' && ($body['data']['email'] ?? '') === 'madebyapi@example.test', json_encode($got));
    preg_match('/^t=(\d+),v1=([0-9a-f]{64})$/', $hook['signature'] ?? '', $sig);
    check('signed: HMAC-SHA256 of "time.body" with the secret, made just now',
        $sig && hash_equals(hash_hmac('sha256', $sig[1] . '.' . $hook['body'], (string) $secret), $sig[2]) && abs(time() - (int) $sig[1]) < 120, $hook['signature'] ?? '');
    hooks(['status' => 200]);
    api('POST', 'me/tickets', $write, ['subject' => 'Hooked', 'message' => 'Does this tell anyone?']);
    $got = hooks()['got'] ?? [];
    check('a ticket sends ticket.created', ($got[0]['event'] ?? '') === 'ticket.created' && json_decode($got[0]['body'], true)['data']['subject'] === 'Hooked', json_encode($got));
    $page = $ub->get("$APP/support/create");
    hooks(['status' => 200]);
    $ub->post("$APP/support/create", ['_csrf' => Browser::csrf($page['body']), 'name' => 'Api Person', 'email' => 'apiuser@example.test', 'subject' => 'From the form', 'message' => 'Hi']);
    check('so does one from the support page', (hooks()['got'][0]['event'] ?? '') === 'ticket.created');

    hooks(['status' => 500]);
    api('POST', 'me/tickets', $write, ['subject' => 'Will fail first', 'message' => 'x']);
    $d = row("SELECT * FROM webhook_deliveries ORDER BY id DESC LIMIT 1");
    check('a failed delivery is kept to try again later', $d['status'] === 'pending' && (int) $d['attempts'] === 1 && (int) $d['response_code'] === 500 && $d['next_attempt_at'] !== null, json_encode($d));
    hooks(['status' => 200]);
    q("UPDATE webhook_deliveries SET next_attempt_at = NOW() - INTERVAL 1 SECOND WHERE id = ?", [$d['id']]);
    (new Browser())->get("$APP/run-cron");
    $d = row("SELECT * FROM webhook_deliveries WHERE id = ?", [$d['id']]);
    check('the cron job delivers it', $d['status'] === 'delivered' && (int) $d['attempts'] === 2 && (hooks()['got'][0]['delivery'] ?? '') === $d['event_id'], json_encode($d));
    $page = $ab->get("$APP/admin/developer");
    check('Admin > Developer lists deliveries and keys', body_has($page, $d['event_id']) && body_has($page, 'Back office'));
    hooks(['status' => 200]);
    $r = $ab->post("$APP/admin/developer/test", ['_csrf' => Browser::csrf($page['body'])]);
    check('"Send a test event" sends a ping', (hooks()['got'][0]['event'] ?? '') === 'ping' && body_has($r, 'was delivered'));
    $page = $ab->get("$APP/admin/developer");
    $r = $ab->post("$APP/admin/developer", ['_csrf' => Browser::csrf($page['body']), 'api_enabled' => '1', 'api_rate_limit' => '120', 'webhook_url' => 'ftp://nope.example/']);
    check('only an http(s) address is taken', body_has($r, 'must be a full address') && setting_fresh('webhook_url') === "$IDP/hooks");

    section('api: the extension\'s tokens are kept hashed');
    $r = (new Browser())->request('POST', "$APP/api/extension/login", ['email' => 'apiuser@example.test', 'password' => 'correct horse battery'], [], false);
    $tok = json_decode($r['body'], true)['token'] ?? '';
    check('signing in gives a token that works', $tok !== '' && json_decode((new Browser())->request('GET', "$APP/api/extension/session", null, ["Authorization: Bearer $tok"], false)['body'], true)['success'] === true);
    check('and only its hash is in the database', (bool) row("SELECT id FROM api_tokens WHERE token = ?", ['sha256:' . hash('sha256', $tok)]) && !row("SELECT id FROM api_tokens WHERE token = ?", [$tok]));

    foreach ($was as $k => $v) {
        set_setting($k, $v ?? '');
    }
    q("DELETE FROM notifications WHERE title LIKE 'API test %'");
}

// ---- Languages ------------------------------------------------------------------------------------

if (in_array('i18n', $GROUPS, true)) {
    section('languages: the language files and t()');
    fresh_limits();
    $ROOT = dirname(__DIR__);
    $langSettings = ['default_locale' => 'en', 'locales_enabled' => '', 'locale_detect' => '1', 'disable_email_verify' => '0',
        'mail_mailer' => 'smtp', 'mail_host' => '127.0.0.1', 'mail_port' => '2525', 'mail_encryption' => 'none', 'mail_username' => '',
        'mail_password' => '', 'mail_from_address' => 'hello@example.test', 'mail_from_name' => 'LX Lang'];
    $keepLang = [];
    foreach ($langSettings as $k => $v) {
        $keepLang[$k] = setting_fresh($k);
        set_setting($k, $v);
    }
    settings_forget();
    q("DELETE FROM users WHERE email LIKE '%@lxlang.test'");

    $ms = include "$ROOT/lang/ms.php";
    check('lang/ms.php names itself and has 12 months and 7 days, long and short',
        ($ms['name'] ?? '') === 'Bahasa Melayu' && count($ms['months'] ?? []) === 12 && count($ms['months_short'] ?? []) === 12
        && count($ms['days'] ?? []) === 7 && count($ms['days_short'] ?? []) === 7);
    $bad = [];
    foreach ((array) ($ms['strings'] ?? []) as $en => $tr) {
        preg_match_all('/\{[a-z_0-9]+\}/', (string) $en, $a);
        preg_match_all('/\{[a-z_0-9]+\}/', (string) $tr, $b);
        $a = array_unique($a[0]);
        $b = array_unique($b[0]);
        sort($a);
        sort($b);
        if ($a !== $b || trim((string) $tr) === '') {
            $bad[] = $en;
        }
    }
    check('every Malay line keeps its {placeholders} and none is empty', !$bad, implode(' | ', array_slice($bad, 0, 3)));
    $langOut = [];
    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg("$ROOT/scripts/lang.php") . ' --check 2>&1', $langOut, $langCode);
    check('php scripts/lang.php --check: Malay has every line the pages use', $langCode === 0, implode(' / ', array_slice($langOut, -2)));
    check('the languages: English first, then Malay', array_slice(array_keys(available_locales()), 0, 1) === ['en'] && isset(available_locales()['ms']));

    set_locale('en');
    check('t() in English gives the text back, placeholders filled', t('Hello, {name}!', ['name' => 'Ann']) === 'Hello, Ann!');
    set_locale('ms');
    check('t() in Malay gives the Malay line', t('Sign in') === 'Log masuk');
    check("a line Malay doesn't have shows in English", t('LX line nobody translated') === 'LX line nobody translated');
    check('te() escapes the text and the values in it', te('LX {x} & co', ['x' => '<b>']) === 'LX &lt;b&gt; &amp; co');
    check('th() leaves the HTML it is given as it is', th('LX {link} & co', ['link' => '<a href="#">x</a>']) === 'LX <a href="#">x</a> &amp; co');
    check('tn() picks one or many and fills {n}', tn('LX {n} day', 'LX {n} days', 1) === 'LX 1 day' && tn('LX {n} day', 'LX {n} days', 5) === 'LX 5 days');
    check('dates name the month and day in Malay', local_date('2026-12-03', 'j M Y') === '3 Dis 2026' && local_date('2026-08-09', 'l, j F') === 'Ahad, 9 Ogos');
    check('a letter escaped in a date format stays a letter', local_date('2026-03-01', '\\M j M') === 'M 1 Mac');
    check('with_locale() changes the language for one call, then goes back', with_locale('en', fn() => t('Sign in')) === 'Sign in' && t('Sign in') === 'Log masuk');
    set_locale('en');
    check('in English the dates are as before', local_date('2026-12-03', 'j M Y') === '3 Dec 2026');
    set_locale(null);
    check("the browser's languages: ms-MY picks Malay", browser_locale('ms-MY,ms;q=0.9,en;q=0.8') === 'ms');
    check('the highest q wins, in the order given when equal', browser_locale('en;q=0.5, ms;q=0.8') === 'ms' && browser_locale('fr-FR, en;q=0.9, ms;q=0.9') === 'en');
    check('none offered, q=0 or nothing at all gives none', browser_locale('fr-FR,de;q=0.5') === null && browser_locale('ms;q=0') === null && browser_locale('') === null);

    section("languages: a guest's choice");
    $g = new Browser();
    $r = $g->get("$APP/login");
    check('with no language asked for, a guest gets the default (English)', str_contains($r['body'], '<html lang="en"') && body_has($r, 'Sign in'));
    check('the page has the language menu, with each language by its own name', str_contains($r['body'], 'class="lang-menu') && body_has($r, '>Bahasa Melayu<'));
    $r = $g->follow($g->request('GET', "$APP/login", null, ['Accept-Language: ms-MY,ms;q=0.9,en;q=0.5']));
    check('a browser that asks for Malay gets the page in Malay', str_contains($r['body'], '<html lang="ms"') && body_has($r, 'Log masuk'));
    set_setting('locale_detect', '0');
    $r = $g->follow($g->request('GET', "$APP/login", null, ['Accept-Language: ms']));
    check("with the browser's language turned off in Settings, it gets the default", str_contains($r['body'], '<html lang="en"'));
    set_setting('locale_detect', '1');
    $r = $g->get("$APP/login?lang=ms");
    check('?lang=ms switches a guest to Malay and keeps it in a cookie', str_contains($r['body'], '<html lang="ms"') && $g->cookie('lang') === 'ms');
    $r = $g->get("$APP/register");
    check('the next page stays in Malay', str_contains($r['body'], '<html lang="ms"'));
    $bar = fn($html) => preg_match('#<nav class="app-bar">.*?</nav>#s', $html, $m) ? $m[0] : '';
    $loginBar = $bar($g->get("$APP/login")['body']);
    check("the top bar doesn't link to the page you're on, so it fits a phone in longer languages", str_contains($loginBar, 'Mula sekarang') && !str_contains($loginBar, '>Log masuk<')
        && !str_contains($bar($r['body']), 'Mula sekarang') && str_contains($bar($r['body']), 'Log masuk'));
    $r = $g->get("$APP/login?lang=xx");
    check('a language the site doesn\'t have is ignored', $g->cookie('lang') === 'ms');
    $r = $g->request('POST', "$APP/locale", ['_csrf' => Browser::csrf($r['body']), 'locale' => 'en', 'back' => '/register?lang=ms&x=1']);
    check('the menu switches back, to the same page without its ?lang=', $r['status'] === 303 && ($r['headers']['location'][0] ?? '') === '/register?x=1' && $g->cookie('lang') === 'en');
    $page = $g->get("$APP/login");
    $r = $g->request('POST', "$APP/locale", ['_csrf' => Browser::csrf($page['body']), 'locale' => 'ms', 'back' => '//evil.example/x']);
    $loc = (string) ($r['headers']['location'][0] ?? '');
    check('it never sends anyone to another site', $r['status'] === 303 && !str_contains($loc, 'evil') && in_array(parse_url($loc, PHP_URL_HOST), [null, parse_url($APP, PHP_URL_HOST)], true));
    $g->request('POST', "$APP/locale", ['_csrf' => Browser::csrf($page['body']), 'locale' => 'en', 'back' => '/']);
    $r = $g->request('POST', "$APP/locale", ['locale' => 'ms', 'back' => '/']);
    check('without the form token it changes nothing', $r['status'] !== 303 && $g->cookie('lang') === 'en');

    section("languages: a member's own language");
    $lu = make_user('lina@lxlang.test', ['name' => 'Lina Lang']);
    $localeOf = fn($id) => row("SELECT locale FROM users WHERE id = ?", [$id])['locale'] ?? null;
    $mb = new Browser();
    login($mb, 'lina@lxlang.test', 'correct horse battery');
    $r = $mb->get("$APP/dashboard");
    check('a member who picked nothing sees the default', str_contains($r['body'], '<html lang="en"') && $localeOf($lu) === null);
    $r = $mb->request('POST', "$APP/locale", ['_csrf' => Browser::csrf($r['body']), 'locale' => 'ms', 'back' => '/dashboard']);
    check("the menu saves a member's language to their account", $localeOf($lu) === 'ms');
    $r = $mb->get("$APP/dashboard");
    check('and their pages are in Malay', str_contains($r['body'], '<html lang="ms"') && body_has($r, 'Papan pemuka'));
    $other = new Browser();
    login($other, 'lina@lxlang.test', 'correct horse battery');
    check("on another device too: it's kept on the account", str_contains($other->get("$APP/dashboard")['body'], '<html lang="ms"'));
    $pp = $mb->get("$APP/user/" . hash_id($lu));
    check('the profile has a Language field with Malay picked', preg_match('/<select id="f-locale"[^>]*>.*?<option value="ms"[^>]*selected/s', $pp['body']) === 1);
    $r = $mb->post("$APP/user/" . hash_id($lu), ['_csrf' => Browser::csrf($pp['body']), 'name' => 'Lina Lang', 'locale' => 'en']);
    check('choosing English on the profile switches back at once', $localeOf($lu) === 'en' && str_contains($r['body'], '<html lang="en"'));
    $pp = $mb->get("$APP/user/" . hash_id($lu));
    $mb->post("$APP/user/" . hash_id($lu), ['_csrf' => Browser::csrf($pp['body']), 'name' => 'Lina Lang', 'locale' => 'xx']);
    check('a language the site doesn\'t offer is ignored', $localeOf($lu) === 'en');

    $la = make_user('admin@lxlang.test', ['name' => 'Lang Admin', 'role' => 'Admin']);
    $ab = new Browser();
    login($ab, 'admin@lxlang.test', 'correct horse battery');
    $page = $ab->get("$APP/admin/users");
    $r = $ab->post("$APP/admin/impersonate/$lu", ['_csrf' => Browser::csrf($page['body'])]);
    $r = $ab->request('POST', "$APP/locale", ['_csrf' => Browser::csrf($r['body']), 'locale' => 'ms', 'back' => '/dashboard']);
    $seen = $ab->get("$APP/dashboard");
    check("an admin signed in as the member can read their pages in Malay without changing the member's language", str_contains($seen['body'], '<html lang="ms"') && $localeOf($lu) === 'en');
    $ab->post("$APP/admin/stop-impersonating", ['_csrf' => Browser::csrf($seen['body'])]);
    check('back as the admin, the panel is in their own language again', str_contains($ab->get("$APP/admin/users")['body'], '<html lang="en"'));
    q("UPDATE users SET locale = 'ms' WHERE id = ?", [$la]);
    $adm = $ab->get("$APP/admin/users");
    check('an admin who reads Malay gets the admin panel all in English (menu and page numbers too), and their own pages in Malay',
        str_contains($adm['body'], '<html lang="en"') && !str_contains($adm['body'], 'class="lang-menu') && !body_has($adm, 'Papan pemuka')
        && str_contains($ab->get("$APP/dashboard")['body'], '<html lang="ms"'));
    q("UPDATE users SET locale = NULL WHERE id = ?", [$la]);

    $key = make_key($mb, $lu, 'write', 'Language');
    $me = api('GET', 'me', $key);
    check("the API shows the member's language", ($me['json']['data']['locale'] ?? null) === 'en');
    $r = api('PATCH', 'me', $key, ['locale' => 'ms']);
    check('PATCH /me changes it', $r['status'] === 200 && ($r['json']['data']['locale'] ?? null) === 'ms' && $localeOf($lu) === 'ms');
    $r = api('PATCH', 'me', $key, ['locale' => 'xx']);
    check("and refuses a language the site doesn't offer", $r['status'] === 422 && isset($r['json']['error']['fields']['locale']) && $localeOf($lu) === 'ms');

    section('languages: emails in each member\'s language');
    foreach (glob("$MAILDIR/*.eml") ?: [] as $f) {
        unlink($f);
    }
    $subjectOf = fn($msg) => iconv_mime_decode((string) mail_header($msg, 'Subject'), 0, 'UTF-8');
    $fp = (new Browser());
    $page = $fp->get("$APP/forgot-password");
    $fp->post("$APP/forgot-password", ['_csrf' => Browser::csrf($page['body']), 'email' => 'lina@lxlang.test']);
    $msg = wait_mail_to('lina@lxlang.test');
    check('a member who uses Malay gets the Malay copy of the email', $msg !== null && $subjectOf($msg) === 'Tetapkan semula kata laluan anda' && str_contains((string) quoted_printable_decode($msg), 'Tetapkan semula kata laluan'));
    make_user('enid@lxlang.test', ['name' => 'Enid English']);
    $page = $fp->get("$APP/forgot-password");
    $fp->post("$APP/forgot-password", ['_csrf' => Browser::csrf($page['body']), 'email' => 'enid@lxlang.test']);
    $msg = wait_mail_to('enid@lxlang.test');
    $mainSubject = row("SELECT subject FROM email_templates WHERE slug = 'forgot_password'")['subject'];
    check('a member on the default gets the main email', $msg !== null && $subjectOf($msg) === $mainSubject);
    check('all nine shipped emails have a Malay copy', (int) row("SELECT COUNT(*) c FROM email_template_translations WHERE locale = 'ms'")['c'] >= 9);

    $tid = (int) row("SELECT id FROM email_templates WHERE slug = 'forgot_password'")['id'];
    $msCopy = row("SELECT subject, body FROM email_template_translations WHERE template_id = ? AND locale = 'ms'", [$tid]);
    $page = $ab->get("$APP/admin/emails/edit/$tid?in=ms");
    check('Admin > Emails edits the Malay copy on its own tab', body_has($page, 'Has its own copy') && body_has($page, 'Tetapkan semula kata laluan anda'));
    $ab->post("$APP/admin/emails/update/$tid", ['_csrf' => Browser::csrf($page['body']), 'locale' => 'ms', 'subject' => 'LX Malay subject', 'body' => '<p>LX Malay body</p>']);
    check('saving it changes the Malay copy only', (row("SELECT subject FROM email_template_translations WHERE template_id = ? AND locale = 'ms'", [$tid])['subject'] ?? '') === 'LX Malay subject'
        && row("SELECT subject FROM email_templates WHERE id = ?", [$tid])['subject'] === $mainSubject);
    $page = $ab->get("$APP/admin/emails/edit/$tid?in=ms");
    $ab->post("$APP/admin/emails/update/$tid", ['_csrf' => Browser::csrf($page['body']), 'locale' => 'ms', 'remove' => '1']);
    check('removing it leaves the main email for Malay readers', !row("SELECT 1 FROM email_template_translations WHERE template_id = ? AND locale = 'ms'", [$tid]));
    check('with no copy, a Malay reader gets the main email', email_template_render('lina@lxlang.test', 'forgot_password', ['name' => 'Lina'])[0] === $mainSubject);
    q("INSERT INTO email_template_translations (template_id, locale, subject, body) VALUES (?, 'ms', ?, ?)", [$tid, $msCopy['subject'], $msCopy['body']]);

    section('languages: the admin\'s settings');
    $page = $ab->get("$APP/admin/settings");
    check('Settings has the default language and the languages offered', str_contains($page['body'], 'name="default_locale"') && str_contains($page['body'], 'name="locales_enabled[]"'));
    $ab->post("$APP/admin/settings", ['_csrf' => Browser::csrf($page['body']), 'form_section' => 'general', 'default_locale' => 'ms', 'locales_form' => '1', 'locales_enabled' => ['en', 'ms'], 'locale_detect' => '1']);
    check('the default language is saved; all ticked is kept as "all"', setting_fresh('default_locale') === 'ms' && setting_fresh('locales_enabled') === '');
    $fresh = new Browser();
    check('a guest now gets Malay first', str_contains($fresh->get("$APP/login")['body'], '<html lang="ms"'));
    $page = $ab->get("$APP/admin/settings");
    $ab->post("$APP/admin/settings", ['_csrf' => Browser::csrf($page['body']), 'form_section' => 'general', 'default_locale' => 'en', 'locales_form' => '1', 'locales_enabled' => ['en']]);
    $r = $fresh->get("$APP/login?lang=ms");
    check('with only English ticked, there is no menu and ?lang=ms does nothing', setting_fresh('locales_enabled') === 'en' && !str_contains($r['body'], 'class="lang-menu') && str_contains($r['body'], '<html lang="en"'));
    check('and a member who picked Malay is back on the default', str_contains($mb->get("$APP/dashboard")['body'], '<html lang="en"'));
    $page = $ab->get("$APP/admin/settings");
    $ab->post("$APP/admin/settings", ['_csrf' => Browser::csrf($page['body']), 'form_section' => 'general', 'default_locale' => 'zz']);
    check('a default language with no file is refused', setting_fresh('default_locale') === 'en');

    q("DELETE FROM users WHERE email LIKE '%@lxlang.test'");
    foreach ($keepLang as $k => $v) {
        if ($v === null) {
            q("DELETE FROM settings WHERE `key` = ?", [$k]);
        } else {
            set_setting($k, $v);
        }
    }
    fresh_limits();
}

if (in_array('limits', $GROUPS, true)) {
    section('limits: the admin lists what each plan includes');
    fresh_limits();
    $limSettings = [
        'billing_enabled' => '1', 'pricing_model' => 'fixed', 'api_enabled' => '1', 'api_rate_limit' => '1000',
        'webhooks_enabled' => '1', 'webhook_url' => "$IDP/hooks", 'webhook_events' => 'usage.limit_reached', 'webhook_secret' => 'whsec_lxlim',
    ];
    $keepLim = [];
    foreach (array_keys($limSettings) as $k) {
        $keepLim[$k] = setting_fresh($k);
    }
    foreach ($limSettings as $k => $v) {
        set_setting($k, $v);
    }
    hooks(['status' => 200]);
    q("DELETE FROM users WHERE email LIKE '%@lxlim.test'");
    q("DELETE FROM subscription_plans WHERE name LIKE 'LX Lim %'");
    q("DELETE FROM plan_limits");
    q("DELETE FROM usage_counters");
    q("DELETE FROM webhook_deliveries WHERE event = 'usage.limit_reached'");
    q("DELETE FROM email_logs WHERE recipient LIKE '%@lxlim.test'");
    q("DELETE FROM support_tickets WHERE email LIKE '%@lxlim.test'");
    q("INSERT INTO subscription_plans (name, amount, prices, duration_days, is_active, features, seats) VALUES ('LX Lim Basic', 10, ?, 30, 1, 'Email help', 1)", [json_encode(['USD' => '10'])]);
    $basic = (int) db()->lastInsertId();
    q("INSERT INTO subscription_plans (name, amount, prices, duration_days, is_active, features, seats) VALUES ('LX Lim Pro', 30, ?, 30, 1, 'Phone help', 3)", [json_encode(['USD' => '30'])]);
    $pro = (int) db()->lastInsertId();
    $aid = make_user('admin@lxlim.test', ['name' => 'Lim Admin', 'role' => 'Admin']);
    $fid = make_user('free@lxlim.test', ['name' => 'Fay Free']);
    $bid = make_user('basic@lxlim.test', ['name' => 'Bo Basic']);
    $pid = make_user('pro@lxlim.test', ['name' => 'Pia Pro']);
    $mid = make_user('mate@lxlim.test', ['name' => 'Max Mate']);
    q("UPDATE users SET plan_id = ?, expires_at = DATE_ADD(NOW(), INTERVAL 30 DAY) WHERE id = ?", [$basic, $bid]);
    q("UPDATE users SET plan_id = ?, expires_at = DATE_ADD(NOW(), INTERVAL 30 DAY) WHERE id = ?", [$pro, $pid]);
    $used = fn($uid, $key) => (int) (row("SELECT SUM(used) s FROM usage_counters WHERE user_id = ? AND limit_key = ?", [$uid, $key])['s'] ?? 0);
    $waitFor = function (callable $ok) {
        for ($i = 0; $i < 30 && !$ok(); $i++) {
            usleep(200000);
        }
        return $ok();
    };

    $ab = new Browser();
    login($ab, 'admin@lxlim.test', 'correct horse battery');
    $page = $ab->get("$APP/admin/limits");
    check('Admin > Plan limits opens, in the admin menu, ready for a first limit', $page['status'] === 200 && body_has($page, '/admin/limits"') && body_has($page, 'Add your first limit'));
    $add = function (array $f) use ($ab, $APP) {
        $page = $ab->get("$APP/admin/limits");
        return $ab->post("$APP/admin/limits/new", ['_csrf' => Browser::csrf($page['body'])] + $f);
    };
    $r = $add(['label' => 'Exports', 'kind' => 'monthly', 'on_cards' => '1']);
    $ex = row("SELECT * FROM plan_limits WHERE `key` = 'exports'");
    check('a limit gets its key from its name', $ex && $ex['kind'] === 'monthly' && body_has($r, 'Added Exports'));
    $r = $add(['label' => 'Exports again', 'key' => 'exports', 'kind' => 'monthly']);
    check('a key already in use is refused', body_has($r, "There's already a limit with the key exports"));
    $r = $add(['label' => 'Lives', 'key' => '9lives', 'kind' => 'total']);
    check("a key code can't use is refused", body_has($r, 'The key is the name your code uses') && !row("SELECT id FROM plan_limits WHERE `key` = '9lives'"));
    $add(['label' => 'Projects', 'key' => 'projects', 'kind' => 'total', 'on_cards' => '1']);
    $add(['label' => 'Custom domain', 'kind' => 'switch', 'on_cards' => '1']);
    $page = $ab->get("$APP/admin/limits");
    check('it offers the counts LaunchX keeps on its own', body_has($page, 'Counted by LaunchX on its own') && body_has($page, 'api_requests') && body_has($page, 'support_tickets'));
    $add(['label' => 'API requests', 'key' => 'api_requests', 'kind' => 'monthly', 'on_cards' => '1']);
    $add(['label' => 'Support tickets', 'key' => 'support_tickets', 'kind' => 'monthly', 'on_cards' => '1']);
    $ids = [];
    foreach (q("SELECT id, `key` FROM plan_limits")->fetchAll(PDO::FETCH_ASSOC) as $l) {
        $ids[$l['key']] = (int) $l['id'];
    }
    check('five limits are listed', count($ids) === 5 && isset($ids['custom_domain']) && row("SELECT kind FROM plan_limits WHERE `key` = 'custom_domain'")['kind'] === 'switch');

    $tb = 'p' . $basic;
    $tp = 'p' . $pro;
    $grid = [
        'exports' => ['free' => '2', $tb => '5', $tp => '', 'paid' => ''],
        'projects' => ['free' => '1', $tb => '3', $tp => '10', 'paid' => ''],
        'custom_domain' => ['free' => '0', $tb => '0', $tp => '1', 'paid' => '1'],
        'api_requests' => ['free' => '3', $tb => '', $tp => '', 'paid' => ''],
        'support_tickets' => ['free' => '0', $tb => '1', $tp => '', 'paid' => ''],
    ];
    $v = [];
    foreach ($grid as $k => $cols) {
        $v[$ids[$k]] = $cols;
    }
    $page = $ab->get("$APP/admin/limits");
    $r = $ab->post("$APP/admin/limits", ['_csrf' => Browser::csrf($page['body']), 'v' => $v, 'on_cards' => [$ids['support_tickets'] => '0']]);
    $val = fn($k, $tier) => ($x = row("SELECT value FROM plan_limit_values WHERE limit_id = ? AND tier = ?", [$ids[$k], $tier])) ? (string) $x['value'] : 'none';
    check('saving the grid keeps a number per plan, and an empty box as no limit', body_has($r, 'Saved the plan limits') && $val('exports', 'free') === '2' && $val('exports', $tb) === '5' && $val('exports', $tp) === 'none');
    check("a feature that's off is kept as 0, on as no limit", $val('custom_domain', $tb) === '0' && $val('custom_domain', $tp) === 'none');
    check('the change is in the activity log, old and new', (bool) row("SELECT id FROM admin_log WHERE action = 'limits.updated' AND detail LIKE '%Exports%'"));
    $page = $ab->get("$APP/admin/limits");
    $r = $ab->post("$APP/admin/limits", ['_csrf' => Browser::csrf($page['body']), 'v' => [$ids['projects'] => ['free' => '-4']]]);
    check('a number below 0 is refused and the old one kept', body_has($r, "weren't a whole number") && $val('projects', 'free') === '1');

    section('limits: what members see');
    $fb = new Browser();
    login($fb, 'free@lxlim.test', 'correct horse battery');
    $sp = $fb->get("$APP/subscription");
    check('plan cards list what each plan includes', body_has($sp, 'Exports: 5 a month') && body_has($sp, 'Projects: 3') && body_has($sp, 'Exports: unlimited') && body_has($sp, 'Projects: 10') && body_has($sp, 'Custom domain'));
    check('a limit kept off the cards is not listed there', !body_has($sp, 'Support tickets'));
    $up = $fb->get("$APP/usage");
    check('members get a Usage page in their menu', $up['status'] === 200 && body_has($up, '/usage"') && body_has($up, 'Your limits'));
    check('...with each limit: how much of it is used, or whether the plan has it', body_has($up, '0 of 2 used this month') && body_has($up, '0 of 1 used') && body_has($up, 'Not in your plan') && body_has($up, 'Free'));
    $bb = new Browser();
    login($bb, 'basic@lxlim.test', 'correct horse battery');
    $up = $bb->get("$APP/usage");
    check("a member on a plan sees that plan's limits", body_has($up, 'LX Lim Basic') && body_has($up, '0 of 5 used this month') && body_has($up, 'No limit'));

    section('limits: counting');
    $akey = make_key($ab, $aid, 'admin', 'Limits');
    $count = fn($uid, array $b) => api('POST', "admin/users/$uid/usage", $akey, $b);
    $mails = fn() => (int) row("SELECT COUNT(*) c FROM email_logs WHERE recipient = 'free@lxlim.test' AND template_slug = 'usage_limit_reached'")['c'];
    $hooksSent = fn() => (int) row("SELECT COUNT(*) c FROM webhook_deliveries WHERE event = 'usage.limit_reached'")['c'];
    $r1 = $count($fid, ['key' => 'exports']);
    $r2 = $count($fid, ['key' => 'exports']);
    $r3 = $count($fid, ['key' => 'exports']);
    check('try counts while it fits', $r1['status'] === 200 && ($r1['json']['data']['used'] ?? null) === 1 && ($r2['json']['data']['left'] ?? null) === 0);
    check('...and past the limit answers 402 limit_reached, counting nothing', $r3['status'] === 402 && ($r3['json']['error']['code'] ?? '') === 'limit_reached'
        && ($r3['json']['error']['usage']['used'] ?? null) === 2 && $used($fid, 'exports') === 2);
    $waitFor(fn() => $mails() >= 1 && $hooksSent() >= 1);
    check('reaching it sends the member one email, and one webhook', $mails() === 1 && $hooksSent() === 1);
    $hook = row("SELECT payload FROM webhook_deliveries WHERE event = 'usage.limit_reached' ORDER BY id DESC LIMIT 1");
    $hp = json_decode((string) ($hook['payload'] ?? ''), true);
    check('...the webhook says who, which limit and when it starts again', ($hp['data']['limit']['key'] ?? '') === 'exports' && ($hp['data']['user']['email'] ?? '') === 'free@lxlim.test' && !empty($hp['data']['resets_at']));
    $count($fid, ['key' => 'exports', 'mode' => 'add', 'amount' => -1]);
    $r = $count($fid, ['key' => 'exports']);
    $waitFor(fn() => $mails() >= 2);
    check('giving some back lets them use it, and tells them again when they reach it', $r['status'] === 200 && $mails() === 2);
    $r = $count($fid, ['key' => 'projects', 'mode' => 'set', 'amount' => 1]);
    $r2 = $count($fid, ['key' => 'projects']);
    check("set says what a count is now; a limit in all doesn't start again each month", $r['status'] === 200 && ($r['json']['data']['used'] ?? null) === 1 && $r2['status'] === 402
        && (row("SELECT period FROM usage_counters WHERE user_id = ? AND limit_key = 'projects'", [$fid])['period'] ?? '') === 'all');
    $r = $count($pid, ['key' => 'exports', 'amount' => 5000]);
    check('with no limit, everything fits', $r['status'] === 200 && array_key_exists('limit', $r['json']['data'] ?? []) && $r['json']['data']['limit'] === null && ($r['json']['data']['used'] ?? null) === 5000);
    $r = $count($fid, ['key' => 'custom_domain']);
    check("a feature that's on or off has nothing to count", $r['status'] === 422 && isset($r['json']['error']['fields']['key']));
    $r = $count($fid, ['key' => 'exports', 'amount' => -2]);
    check('try with a negative amount is refused', $r['status'] === 422 && isset($r['json']['error']['fields']['amount']));
    $r = $count($fid, ['key' => 'beta_widgets', 'amount' => 4]);
    $page = $ab->get("$APP/admin/limits");
    check("a key nobody listed has no limit, but it's counted and shown to the admin", $r['status'] === 200 && ($r['json']['data']['used'] ?? null) === 4
        && body_has($page, 'Counted by your code, not listed here') && body_has($page, 'beta_widgets'));
    $r = api('GET', "admin/users/$fid/usage", $akey);
    $byKey = array_column($r['json']['data'] ?? [], null, 'key');
    check("the admin API shows a member's usage", $r['status'] === 200 && ($byKey['exports']['used'] ?? null) === 2 && ($byKey['custom_domain']['included'] ?? null) === false);
    $r = api('GET', 'plans');
    $proPlan = array_values(array_filter($r['json']['data'] ?? [], fn($p) => $p['name'] === 'LX Lim Pro'))[0] ?? [];
    $proLimits = array_column($proPlan['limits'] ?? [], null, 'key');
    check('the plans in the API list what each includes', ($proLimits['projects']['limit'] ?? null) === 10 && ($proLimits['custom_domain']['included'] ?? null) === true
        && array_key_exists('limit', $proLimits['exports'] ?? []) && $proLimits['exports']['limit'] === null);

    q("INSERT INTO teams (owner_id, name) VALUES (?, 'Pia Studio')", [$pid]);
    $teamId = (int) db()->lastInsertId();
    q("INSERT INTO team_members (team_id, user_id, email, invited_at, joined_at) VALUES (?, ?, 'mate@lxlim.test', NOW(), NOW())", [$teamId, $mid]);
    $mb = new Browser();
    login($mb, 'mate@lxlim.test', 'correct horse battery');
    $up = $mb->get("$APP/usage");
    check("someone on a team gets the team plan's limits, with a count of their own", body_has($up, 'LX Lim Pro, shared by Pia Studio') && body_has($up, '0 of 10 used') && !body_has($up, 'Not in your plan'));

    $fkey = make_key($fb, $fid, 'read', 'Mine');
    $u1 = api('GET', 'me/usage', $fkey);
    api('GET', 'me', $fkey);
    $u3 = api('GET', 'me', $fkey);
    $u4 = api('GET', 'me', $fkey);
    check('members see their own usage in the API', $u1['status'] === 200 && in_array('exports', array_column($u1['json']['data'] ?? [], 'key'), true));
    check("a member's own API calls count toward API requests, refused past the limit", $u3['status'] === 200 && $u4['status'] === 402 && ($u4['json']['error']['code'] ?? '') === 'limit_reached'
        && $used($fid, 'api_requests') === 3);
    check("an admin key's calls don't count", $used($aid, 'api_requests') === 0);

    section("limits: LaunchX's own counts, and the limit page");
    $form = $fb->get("$APP/support/create");
    $r = $fb->post("$APP/support/create", ['_csrf' => Browser::csrf($form['body']), 'name' => 'Fay', 'email' => 'free@lxlim.test', 'subject' => 'Help', 'message' => 'Hello']);
    check("a feature the plan doesn't include stops at the limit page, with the plans", $r['status'] === 402 && body_has($r, "Support tickets isn't included in your plan.") && body_has($r, 'See plans')
        && !row("SELECT id FROM support_tickets WHERE email = 'free@lxlim.test'"));
    $form = $bb->get("$APP/support/create");
    $bb->post("$APP/support/create", ['_csrf' => Browser::csrf($form['body']), 'name' => 'Bo', 'email' => 'basic@lxlim.test', 'subject' => 'One', 'message' => 'First']);
    $form = $bb->get("$APP/support/create");
    $r = $bb->post("$APP/support/create", ['_csrf' => Browser::csrf($form['body']), 'name' => 'Bo', 'email' => 'basic@lxlim.test', 'subject' => 'Two', 'message' => 'Second']);
    check('one ticket a month on Basic: the second stops at the limit page', $r['status'] === 402 && body_has($r, "You've used all of Support tickets on your plan.") && body_has($r, '1 of 1 used.')
        && (int) row("SELECT COUNT(*) c FROM support_tickets WHERE email = 'basic@lxlim.test'")['c'] === 1);
    $r = $bb->request('POST', "$APP/support/create", ['_csrf' => Browser::csrf($form['body']), 'name' => 'Bo', 'email' => 'basic@lxlim.test', 'subject' => 'Three', 'message' => 'Third'], ['Accept: application/json']);
    $j = json_decode($r['body'], true);
    check('a script asking for JSON gets it', $r['status'] === 402 && ($j['error'] ?? '') === 'limit_reached' && ($j['limit']['key'] ?? '') === 'support_tickets');
    $d = $fb->get("$APP/dashboard");
    check('the dashboard shows the limit closest to full', body_has($d, '100% used') && body_has($d, 'Exports: 2 of 2'));

    $ep = $ab->get("$APP/admin/users/edit/$fid");
    check("Admin > Users shows a member's usage", body_has($ep, 'id="usage"') && body_has($ep, '2 of 2 used this month'));
    $r = $ab->post("$APP/admin/users/$fid/usage/reset", ['_csrf' => Browser::csrf($ep['body']), 'key' => 'exports']);
    check('...and an admin can start a count again from 0', body_has($r, 'starts again from 0') && $used($fid, 'exports') === 0 && (bool) row("SELECT id FROM admin_log WHERE action = 'usage.reset'"));
    $pp = $fb->get("$APP/user/" . hash_id($fid));
    $r = $fb->request('POST', "$APP/user/data/download", ['_csrf' => Browser::csrf($pp['body'])]);
    $data = json_decode($r['body'], true);
    check('"Your data" includes usage', in_array('projects', array_column($data['usage'] ?? [], 'limit'), true));

    $pl = $ab->get("$APP/admin/plans");
    check('the plans page leads to the limits', body_has($pl, '/admin/limits"'));
    $ab->post("$APP/admin/plans/delete/$basic", ['_csrf' => Browser::csrf($pl['body'])]);
    check("a deleted plan's limits go with it", !row("SELECT 1 FROM plan_limit_values WHERE tier = ?", [$tb]));
    $page = $ab->get("$APP/admin/limits");
    $r = $ab->post("$APP/admin/limits/" . $ids['projects'] . '/delete', ['_csrf' => Browser::csrf($page['body'])]);
    check('removing a limit keeps what was counted, listed for the admin', body_has($r, 'Removed Projects') && !row("SELECT id FROM plan_limits WHERE `key` = 'projects'")
        && $used($fid, 'projects') === 1 && body_has($r, 'Counted by your code, not listed here'));
    set_setting('billing_enabled', '0');
    $page = $ab->get("$APP/admin/limits");
    $r = api('GET', "admin/users/$fid/usage", $akey);
    $byKey = array_column($r['json']['data'] ?? [], null, 'key');
    check('with billing off, one column for everyone', body_has($page, 'Everyone') && !body_has($page, 'LX Lim Pro') && array_key_exists('exports', $byKey) && $byKey['exports']['limit'] === null);
    set_setting('billing_enabled', '1');

    q("DELETE FROM users WHERE email LIKE '%@lxlim.test'");
    q("DELETE FROM subscription_plans WHERE name LIKE 'LX Lim %'");
    q("DELETE FROM plan_limits");
    q("DELETE FROM usage_counters");
    q("DELETE FROM webhook_deliveries WHERE event = 'usage.limit_reached'");
    q("DELETE FROM email_logs WHERE recipient LIKE '%@lxlim.test'");
    q("DELETE FROM support_tickets WHERE email LIKE '%@lxlim.test'");
    foreach ($keepLim as $k => $v) {
        if ($v === null) {
            q("DELETE FROM settings WHERE `key` = ?", [$k]);
        } else {
            set_setting($k, $v);
        }
    }
    hooks(['status' => 200]);
    fresh_limits();
}

// ---- Broadcasts ------------------------------------------------------------------------------

// The HTML of a message the stand-in mail server took (one part, base64)
function mail_body($msg)
{
    $parts = preg_split('/\r?\n\r?\n/', (string) $msg, 2);
    return base64_decode(preg_replace('/\s+/', '', $parts[1] ?? '')) ?: '';
}

if (in_array('broadcasts', $GROUPS, true)) {
    require_once __DIR__ . '/../services/Teams.php';
    require_once __DIR__ . '/../services/Broadcasts.php';

    section('broadcasts: the inbox works without push notifications');
    fresh_limits();
    $bcSettings = [
        'fcm_enabled' => '0', 'fcm_service_account_path' => '', 'billing_enabled' => '1', 'broadcast_per_minute' => '0', 'news_signup' => 'ticked',
        'api_enabled' => '1', 'api_rate_limit' => '1000', 'locales_enabled' => '', 'default_locale' => 'en', 'signup_phone' => 'optional',
        'mail_mailer' => 'smtp', 'mail_host' => '127.0.0.1', 'mail_port' => '2525', 'mail_encryption' => 'none', 'mail_username' => '',
        'mail_password' => '', 'mail_from_address' => 'hello@example.test', 'mail_from_name' => 'LX Broadcasts',
    ];
    $keepBc = [];
    foreach (array_keys($bcSettings) as $k) {
        $keepBc[$k] = setting_fresh($k);
    }
    foreach ($bcSettings as $k => $v) {
        set_setting($k, $v);
    }
    $bcClean = function () {
        q("DELETE FROM notifications WHERE title LIKE 'BC %' OR title LIKE '[Test] BC %'");
        q("DELETE FROM users WHERE email LIKE '%@lxbc.test'");
        q("DELETE FROM subscription_plans WHERE name LIKE 'LX Bc %'");
        q("DELETE FROM email_logs WHERE recipient LIKE '%@lxbc.test'");
        q("DELETE FROM admin_log WHERE target_label LIKE 'BC %'");
    };
    $bcClean();
    foreach (glob("$MAILDIR/*.eml") ?: [] as $f) {
        unlink($f);
    }
    q("INSERT INTO subscription_plans (name, amount, prices, duration_days, is_active, features, seats) VALUES ('LX Bc Basic', 10, ?, 30, 1, 'Email help', 1)", [json_encode(['USD' => '10'])]);
    $basic = (int) db()->lastInsertId();
    q("INSERT INTO subscription_plans (name, amount, prices, duration_days, is_active, features, seats) VALUES ('LX Bc Pro', 30, ?, 30, 1, 'Phone help', 3)", [json_encode(['USD' => '30'])]);
    $pro = (int) db()->lastInsertId();
    $aid = make_user('admin@lxbc.test', ['name' => 'Bea Admin', 'role' => 'Admin']);
    $fid = make_user('free@lxbc.test', ['name' => 'Fern Free']);
    $pid = make_user('paid@lxbc.test', ['name' => 'Puteri Paid']);
    $oid = make_user('owner@lxbc.test', ['name' => 'Omar Owner']);
    $mid = make_user('mate@lxbc.test', ['name' => 'Mia Mate']);
    $vid = make_user('unver@lxbc.test', ['name' => 'Uma Unverified', 'verified' => false]);
    $qid = make_user('quiet@lxbc.test', ['name' => 'Quinn Quiet']);
    $xid = make_user('lapsed@lxbc.test', ['name' => 'Lars Lapsed']);
    $mine = [$aid, $fid, $pid, $oid, $mid, $vid, $qid, $xid];
    $ago = fn($d) => date('Y-m-d', strtotime("-$d days"));
    q("UPDATE users SET locale = NULL, country = 'GB', last_seen_at = NULL WHERE email LIKE '%@lxbc.test'");
    q("UPDATE users SET last_seen_at = CURDATE() WHERE id = ?", [$fid]);
    q("UPDATE users SET plan_id = ?, expires_at = DATE_ADD(NOW(), INTERVAL 30 DAY), locale = 'ms', billing_country = 'MY', country = 'SG', last_seen_at = ? WHERE id = ?", [$basic, $ago(40), $pid]);
    q("UPDATE users SET plan_id = ?, expires_at = DATE_ADD(NOW(), INTERVAL 30 DAY), locale = 'en', country = 'MY', last_seen_at = ? WHERE id = ?", [$pro, $ago(3), $oid]);
    q("UPDATE users SET locale = 'en' WHERE id = ?", [$mid]);
    q("UPDATE users SET email_news = 0, country = 'MY', last_seen_at = ? WHERE id = ?", [$ago(100), $qid]);
    q("UPDATE users SET plan_id = ?, expires_at = DATE_SUB(NOW(), INTERVAL 5 DAY) WHERE id = ?", [$basic, $xid]);
    q("INSERT INTO teams (owner_id, name) VALUES (?, 'Omar Studio')", [$oid]);
    q("INSERT INTO team_members (team_id, user_id, email, invited_at, joined_at) VALUES (?, ?, 'mate@lxbc.test', NOW(), NOW())", [(int) db()->lastInsertId(), $mid]);

    $fb = new Browser();
    login($fb, 'free@lxbc.test', 'correct horse battery');
    $page = $fb->get("$APP/notifications");
    $dash = $fb->get("$APP/dashboard");
    check('members have an inbox with push notifications off', $page['status'] === 200 && path_of($page) === '/notifications' && body_has($dash, '/notifications"'));
    $ab = new Browser();
    login($ab, 'admin@lxbc.test', 'correct horse battery');
    $page = $ab->get("$APP/admin/notifications");
    check('Admin > Broadcast opens with push off, push greyed out, email ready', $page['status'] === 200 && body_has($page, 'Send it by')
        && preg_match('/value="push"\s+disabled/', $page['body']) === 1 && preg_match('/value="email"\s*>/', $page['body']) === 1);

    section('broadcasts: who it reaches');
    $aud = function (array $in) use ($mine) {
        $c = &settings_cache();
        $c = [];
        $ids = array_values(array_intersect(Broadcasts::members(Broadcasts::audience($in)), $mine));
        sort($ids);
        return $ids;
    };
    $same = function (array $got, array $want) {
        sort($want);
        return $got === $want;
    };
    // The admin signed in just now, so was seen today
    check('everyone: every verified member, admins too, and not the unverified one', $same($got = $aud([]), [$aid, $fid, $pid, $oid, $mid, $qid, $xid]), json_encode($got));
    check('paying members: their own plan, or a seat on a team', $same($got = $aud(['access' => 'paid']), [$pid, $oid, $mid]), json_encode($got));
    check('free members: no plan, or one that ran out', $same($got = $aud(['access' => 'free']), [$aid, $fid, $qid, $xid]), json_encode($got));
    check('on a plan: a team seat counts as the owner\'s plan', $same($got = $aud(['plans' => [$pro]]), [$oid, $mid]), json_encode($got));
    check('a plan that ran out does not count', $same($got = $aud(['plans' => [$basic]]), [$pid]), json_encode($got));
    check('by language', $same($got = $aud(['locales' => ['ms']]), [$pid]), json_encode($got));
    check('the default language includes members who never picked one', $same($got = $aud(['locales' => ['en']]), [$aid, $fid, $oid, $mid, $qid, $xid]), json_encode($got));
    check('by country: the billing country first, else where they signed up from', $same($got = $aud(['countries' => ['MY']]), [$pid, $oid, $qid])
        && $aud(['countries' => ['SG']]) === [], json_encode($got));
    check('seen in the last 30 days', $same($got = $aud(['seen' => 'within', 'days' => 30]), [$aid, $fid, $oid]), json_encode($got));
    check('not seen for 30 days, or never', $same($got = $aud(['seen' => 'over', 'days' => 30]), [$pid, $mid, $qid, $xid]), json_encode($got));
    check('filters add up', $same($got = $aud(['access' => 'paid', 'countries' => ['MY'], 'seen' => 'over', 'days' => 30]), [$pid]), json_encode($got));
    check('unknown plans, languages and countries are dropped', Broadcasts::audience(['plans' => [999999], 'locales' => ['zz'], 'countries' => ['XX', 'my']])
        === ['access' => 'all', 'plans' => [], 'locales' => [], 'countries' => ['MY'], 'seen' => 'any', 'days' => null]);
    set_setting('billing_enabled', '0');
    check('with billing off, everyone counts as paying', $same($aud(['access' => 'paid']), [$aid, $fid, $pid, $oid, $mid, $qid, $xid]) && $aud(['access' => 'free']) === []);
    set_setting('billing_enabled', '1');
    $page = $ab->get("$APP/admin/notifications");
    $r = $ab->request('POST', "$APP/admin/notifications/reach", http_build_query(['_csrf' => Browser::csrf($page['body']), 'access' => 'all', 'countries' => ['MY']]));
    $j = json_decode($r['body'], true);
    $c = &settings_cache();
    $c = [];
    $want = Broadcasts::reach(Broadcasts::audience(['countries' => ['MY']]));
    check('the page counts as the admin picks: members, by email (not the unsubscribed), with push', $r['status'] === 200
        && ($j['members'] ?? -1) === $want['members'] && ($j['email'] ?? -1) === $want['email'] && $want['email'] < $want['members'] && !isset($j['ids']), $r['body']);
    check('the country list counts members where they are', preg_match('/value="MY">Malaysia <small>\d+<\/small>/', $page['body']) === 1);

    section('broadcasts: sending from Admin > Broadcast');
    $title = 'BC Hello <b>& "you"</b>';
    $r = $ab->post("$APP/admin/notifications/send", ['_csrf' => Browser::csrf($page['body']), 'title' => $title,
        'message' => "Line one\nline two.\n\nSee https://example.test/x.", 'link' => '/subscription', 'channels' => ['inbox', 'email'], 'access' => 'all', 'countries' => ['MY']]);
    $n = row("SELECT * FROM notifications WHERE title = ?", [$title]);
    $nid = (int) ($n['id'] ?? 0);
    $rcpt = array_map('intval', array_column(q("SELECT user_id FROM notification_recipients WHERE notification_id = ?", [$nid])->fetchAll(PDO::FETCH_ASSOC), 'user_id'));
    $outbox = array_map('intval', array_column(q("SELECT user_id FROM broadcast_outbox WHERE notification_id = ?", [$nid])->fetchAll(PDO::FETCH_ASSOC), 'user_id'));
    check('it goes to the members picked, and says how many', $n && $n['target_type'] === 'list' && $same(array_values(array_intersect($rcpt, $mine)), [$pid, $oid, $qid])
        && (int) $n['recipients'] === count($rcpt) && body_has($r, 'Sent to ') && body_has($r, 'on their way'), $r['status'] . ' ' . json_encode($n));
    check('emails are queued for those who get news, not the one who unsubscribed', $same(array_values(array_intersect($outbox, $mine)), [$pid, $oid])
        && (int) $n['emails_queued'] === count($outbox), json_encode($outbox));
    $msg = wait_mail_to('paid@lxbc.test', 20);
    $own = wait_mail_to('owner@lxbc.test', 10);
    check('the emails go out in the background, one per member', $msg !== null && $own !== null);
    $html = mail_body($msg);
    $tok = row("SELECT unsubscribe_token t FROM users WHERE id = ?", [$pid])['t'] ?? '';
    check('the subject is the title as written', mb_decode_mimeheader((string) mail_header($msg, 'Subject')) === $title, (string) mail_header($msg, 'Subject'));
    check('the body keeps the title as text, with paragraphs, clickable links and a button',
        str_contains($html, '&lt;b&gt;&amp; &quot;you&quot;&lt;/b&gt;') && !str_contains($html, '<b>&') && preg_match('/Line one<br>\s*line two\./', $html) === 1
        && str_contains($html, '<a href="https://example.test/x">https://example.test/x</a>.') && preg_match('#href=\'https?://[^\']+/subscription\'#', $html) === 1, substr($html, 0, 600));
    check('it carries an unsubscribe link, also in the headers mail programs show as a button', preg_match('/^[a-f0-9]{32}$/', $tok) === 1
        && str_contains($html, "/unsubscribe/$tok?b=$nid") && preg_match("#^<https?://[^>]+/unsubscribe/$tok\?b=$nid>$#", (string) mail_header($msg, 'List-Unsubscribe')) === 1
        && mail_header($msg, 'List-Unsubscribe-Post') === 'List-Unsubscribe=One-Click', (string) mail_header($msg, 'List-Unsubscribe'));
    check('each member gets it in their own language', str_contains($html, 'Berhenti melanggan') && str_contains(mail_body($own), '>Unsubscribe</a>') && str_contains($html, 'Puteri'));
    $page = $ab->get("$APP/admin/notifications");
    $prog = null;
    for ($i = 0; $i < 20; $i++) {
        $r = $ab->request('POST', "$APP/admin/notifications/progress", http_build_query(['_csrf' => Browser::csrf($page['body']), 'ids' => (string) $nid]));
        $prog = json_decode($r['body'], true)['broadcasts'][0] ?? null;
        if ($prog && $prog['queued'] === 0) {
            break;
        }
        usleep(300000);
    }
    check('the page follows how many went', $prog && $prog['id'] === $nid && $prog['queued'] === 0 && $prog['sent'] === count($outbox) && $prog['total'] === count($outbox) && $prog['failed'] === 0, json_encode($prog));
    check('the list of sent broadcasts says to whom and how', body_has($page, 'BC Hello') && body_has($page, 'Everyone · MY'));
    $pb = new Browser();
    login($pb, 'paid@lxbc.test', 'correct horse battery');
    check('it is in the inbox of the members it went to', body_has($pb->get("$APP/notifications"), 'BC Hello'));
    check('and not in anyone else\'s', !body_has($fb->get("$APP/notifications"), 'BC Hello'));
    $page = $ab->get("$APP/admin/notifications");
    $ab->post("$APP/admin/notifications/send", ['_csrf' => Browser::csrf($page['body']), 'title' => 'BC Email only', 'message' => 'Just email.',
        'channels' => ['email'], 'access' => 'free', 'countries' => ['GB']]);
    $e = row("SELECT * FROM notifications WHERE title = 'BC Email only'");
    check('a broadcast by email only stays out of the inbox', $e && (int) $e['in_inbox'] === 0 && wait_mail_to('free@lxbc.test', 20) !== null
        && !body_has($fb->get("$APP/notifications"), 'BC Email only'));
    $page = $ab->get("$APP/admin/notifications");
    $r = $ab->post("$APP/admin/notifications/send", ['_csrf' => Browser::csrf($page['body']), 'title' => 'BC Nothing', 'message' => 'x', 'channels' => ['push']]);
    check('push is not offered while it is off', body_has($r, 'Pick at least one way to send it.') && !row("SELECT id FROM notifications WHERE title = 'BC Nothing'"));
    $r = $ab->post("$APP/admin/notifications/send", ['_csrf' => Browser::csrf($page['body']), 'title' => 'BC Bad link', 'message' => 'x', 'link' => 'javascript:alert(1)', 'channels' => ['inbox']]);
    check('a link must be a web address or a page on the site', body_has($r, 'The link must start with') && !row("SELECT id FROM notifications WHERE title = 'BC Bad link'"));
    sleep(1);
    foreach (glob("$MAILDIR/*.eml") ?: [] as $f) {
        unlink($f);
    }
    $r = $ab->request('POST', "$APP/admin/notifications/test", http_build_query(['_csrf' => Browser::csrf($page['body']), 'title' => 'BC Try', 'message' => 'Looks right?']));
    $t = wait_mail_to('admin@lxbc.test', 10);
    check('"Email me a test" sends it to the admin only', (json_decode($r['body'], true)['ok'] ?? false) === true && $t !== null
        && mb_decode_mimeheader((string) mail_header($t, 'Subject')) === '[Test] BC Try' && !row("SELECT id FROM notifications WHERE title LIKE '%BC Try'"), $r['body']);
    check('it is in the activity log', (bool) row("SELECT id FROM admin_log WHERE action = 'notification.sent' AND target_id = ? AND actor_id = ? AND via = 'web'", [$nid, $aid]));

    section('broadcasts: unsubscribing');
    $otok = row("SELECT unsubscribe_token t FROM users WHERE id = ?", [$oid])['t'] ?? '';
    $guest = new Browser();
    $r = $guest->get("$APP/unsubscribe/$otok?b=$nid");
    check('the link asks first (mail scanners open links), and changes nothing yet', $r['status'] === 200 && body_has($r, 'Unsubscribe from our news?')
        && body_has($r, 'owner@lxbc.test') && (int) row("SELECT email_news n FROM users WHERE id = ?", [$oid])['n'] === 1);
    check('a wrong link is not found', $guest->get("$APP/unsubscribe/" . str_repeat('0', 32))['status'] === 404 && $guest->get("$APP/unsubscribe/nope")['status'] === 404);
    $r = (new Browser())->request('POST', "$APP/unsubscribe/$otok?b=$nid", 'List-Unsubscribe=One-Click', ['Content-Type: application/x-www-form-urlencoded'], false);
    check('one click in the mail program unsubscribes, no sign-in or form token needed', $r['status'] === 200 && body_has($r, "You're unsubscribed")
        && (int) row("SELECT email_news n FROM users WHERE id = ?", [$oid])['n'] === 0);
    check('the broadcast counts it', (int) row("SELECT unsubscribes n FROM notifications WHERE id = ?", [$nid])['n'] === 1);
    $r = $guest->post("$APP/unsubscribe/$otok?b=$nid", ['again' => '1']);
    check('changed their mind: subscribed again, and the count stays', body_has($r, "You're subscribed again") && (int) row("SELECT email_news n FROM users WHERE id = ?", [$oid])['n'] === 1
        && (int) row("SELECT unsubscribes n FROM notifications WHERE id = ?", [$nid])['n'] === 1);
    q("INSERT INTO broadcast_outbox (notification_id, user_id) VALUES (?, ?)", [$nid, $pid]);
    $r = $guest->get("$APP/unsubscribe/$tok");
    check('the page is in the member\'s language', body_has($r, 'Berhenti melanggan berita kami?'));
    $guest->post("$APP/unsubscribe/$tok", ['again' => '0']);
    check('unsubscribing drops the emails still waiting for them', (int) row("SELECT email_news n FROM users WHERE id = ?", [$pid])['n'] === 0
        && !row("SELECT id FROM broadcast_outbox WHERE user_id = ? AND status = 'queued'", [$pid]));

    section('broadcasts: members choose on their profile and when they sign up');
    $page = $pb->get("$APP/user/" . hash_id($pid));
    check('the profile shows the switch, in their language', body_has($page, 'id="emails"') && body_has($page, 'Berita melalui e-mel') && body_has($page, 'Anda tidak menerima berita kami melalui e-mel.'));
    $r = $pb->post("$APP/user/email-news", ['_csrf' => Browser::csrf($page['body']), 'email_news' => '1']);
    check('turning it back on, back on the profile', (int) row("SELECT email_news n FROM users WHERE id = ?", [$pid])['n'] === 1
        && path_of($r) === '/user/' . hash_id($pid) && body_has($r, 'Anda akan menerima berita kami melalui e-mel.'), path_of($r));
    $page = $pb->get("$APP/user/" . hash_id($pid));
    $r = $pb->post("$APP/user/email-news", ['_csrf' => Browser::csrf($page['body']), 'email_news' => '0']);
    check('and off', (int) row("SELECT email_news n FROM users WHERE id = ?", [$pid])['n'] === 0 && body_has($r, 'Anda tidak akan menerima berita kami melalui e-mel lagi.'));
    $mb = new Browser();
    login($mb, 'mate@lxbc.test', 'correct horse battery');
    check('signing in marks the member as seen today', row("SELECT last_seen_at d FROM users WHERE id = ?", [$mid])['d'] === date('Y-m-d'));
    q("UPDATE users SET country = NULL, phone = '+60198765432' WHERE id = ?", [$xid]);
    login(new Browser(), 'lapsed@lxbc.test', 'correct horse battery');
    check('an older account learns its country at sign-in (from its phone number)', row("SELECT country c FROM users WHERE id = ?", [$xid])['c'] === 'MY');

    set_setting('news_signup', 'unticked');
    $s1 = new Browser();
    $p1 = $s1->get("$APP/register");
    $s2 = new Browser();
    $p2 = $s2->follow($s2->request('GET', "$APP/register", null, ['CF-IPCountry: DE']));
    check('the sign-up form can leave the "Email me news" box unticked', preg_match('/<input type="checkbox" name="news" value="1"\s*style/', $p1['body']) === 1);
    echo "  (waiting 6 s: the sign-up form refuses bots that answer in under 5 s)\n";
    sleep(6);
    $s1->post("$APP/register", ['_csrf' => Browser::csrf($p1['body']), 'name' => 'Sam Signup', 'email' => 'sam@lxbc.test', 'phone_number_country' => 'MY',
        'phone_number' => '012-345 6789', 'password' => 'long enough pass', 'website_url' => '']);
    $s2->follow($s2->request('POST', "$APP/register", http_build_query(['_csrf' => Browser::csrf($p2['body']), 'name' => 'Dee Signup', 'email' => 'dee@lxbc.test',
        'phone_number_country' => 'DE', 'phone_number' => '', 'password' => 'long enough pass', 'website_url' => '', 'news' => '1']), ['CF-IPCountry: DE']));
    $sam = row("SELECT email_news, country FROM users WHERE email = 'sam@lxbc.test'");
    $dee = row("SELECT email_news, country FROM users WHERE email = 'dee@lxbc.test'");
    check('left unticked, no news; the country comes from the phone number', $sam && (int) $sam['email_news'] === 0 && $sam['country'] === 'MY', json_encode($sam));
    check('ticked, news; with no number, the country comes from Cloudflare', $dee && (int) $dee['email_news'] === 1 && $dee['country'] === 'DE', json_encode($dee));
    set_setting('news_signup', 'off');
    check('or the admin can leave the box out', !body_has((new Browser())->get("$APP/register"), 'name="news"'));
    set_setting('news_signup', 'ticked');
    check('ticked by default', preg_match('/name="news" value="1" checked/', (new Browser())->get("$APP/register")['body']) === 1);
    $page = $ab->get("$APP/admin/notifications");
    $r = $ab->post("$APP/admin/notifications/settings", ['_csrf' => Browser::csrf($page['body']), 'broadcast_per_minute' => '120', 'news_signup' => 'unticked']);
    check('Admin > Broadcast > Settings saves the rate and the box, in the activity log', body_has($r, 'Broadcast settings saved.') && setting_fresh('broadcast_per_minute') === '120'
        && setting_fresh('news_signup') === 'unticked' && str_contains((string) (row("SELECT detail FROM admin_log WHERE action = 'settings.saved' AND target_id = 'broadcast' ORDER BY id DESC LIMIT 1")['detail'] ?? ''), 'news_signup'));
    set_setting('broadcast_per_minute', '0');
    set_setting('news_signup', 'ticked');
    $page = $ab->get("$APP/admin/users/edit/$pid");
    check('the admin sees a member\'s choice, country and last visit', $page['status'] === 200 && body_has($page, 'id="reach"') && body_has($page, 'Unsubscribed')
        && body_has($page, 'Malaysia <span') && body_has($page, '(billing details)'), (string) $page['status']);

    section('broadcasts: the API');
    $akey = make_key($ab, $aid, 'admin', 'Broadcasts');
    foreach (glob("$MAILDIR/*.eml") ?: [] as $f) {
        unlink($f);
    }
    $r = api('POST', 'admin/notifications', $akey, ['title' => 'BC API', 'body' => 'From a script.', 'channels' => ['inbox', 'email'], 'plan_ids' => [$pro], 'countries' => ['my']]);
    $an = (int) ($r['json']['data']['id'] ?? 0);
    $rcpt = array_map('intval', array_column(q("SELECT user_id FROM notification_recipients WHERE notification_id = ?", [$an])->fetchAll(PDO::FETCH_ASSOC), 'user_id'));
    check('a script sends a broadcast by email, narrowed by plan and country', $r['status'] === 201 && $r['json']['data']['channels'] === ['inbox', 'email']
        && $rcpt === [$oid] && $r['json']['data']['members'] === 1 && $r['json']['data']['emails_queued'] === 1 && wait_mail_to('owner@lxbc.test', 15) !== null, $r['body']);
    check('the API call is in the activity log', (bool) row("SELECT id FROM admin_log WHERE action = 'notification.sent' AND target_id = ? AND via = 'api'", [$an]));
    $bad = fn($body) => api('POST', 'admin/notifications', $akey, ['title' => 'BC Bad', 'body' => 'x'] + $body);
    check('a channel it doesn\'t know is refused', isset($bad(['channels' => ['fax']])['json']['error']['fields']['channels']));
    check('so are plans, languages and countries it doesn\'t have', isset($bad(['plan_ids' => [999999]])['json']['error']['fields']['plan_ids'])
        && isset($bad(['locales' => ['zz']])['json']['error']['fields']['locales']) && isset($bad(['countries' => ['XX']])['json']['error']['fields']['countries']));
    check('"seen" needs a number of days', isset($bad(['seen' => 'over'])['json']['error']['fields']['days']) && isset($bad(['seen' => 'lately', 'days' => 5])['json']['error']['fields']['seen']));
    set_setting('mail_from_address', '');
    check('email is refused while it is not set up', isset($bad(['channels' => ['email']])['json']['error']['fields']['channels']));
    set_setting('mail_from_address', 'hello@example.test');
    check('nothing refused was sent', !row("SELECT id FROM notifications WHERE title = 'BC Bad'"));
    $r = api('POST', 'admin/notifications', $akey, ['title' => 'BC Quiet ones', 'body' => 'x', 'seen' => 'over', 'days' => '30', 'audience' => 'free']);
    $rcpt = array_map('intval', array_column(q("SELECT user_id FROM notification_recipients WHERE notification_id = ?", [(int) ($r['json']['data']['id'] ?? 0)])->fetchAll(PDO::FETCH_ASSOC), 'user_id'));
    check('free members not seen for 30 days', $r['status'] === 201 && $same(array_values(array_intersect($rcpt, $mine)), [$qid]), $r['body'] . json_encode($rcpt));
    $pkey = make_key($pb, $pid, 'write', 'News');
    $r = api('GET', 'me', $pkey);
    check('members see their choice and country through the API', $r['status'] === 200 && $r['json']['data']['email_news'] === false && $r['json']['data']['country'] === 'MY', $r['body']);
    $r = api('PATCH', 'me', $pkey, ['email_news' => true]);
    check('and change it', $r['status'] === 200 && $r['json']['data']['email_news'] === true && (int) row("SELECT email_news n FROM users WHERE id = ?", [$pid])['n'] === 1);
    check('only true or false', isset(api('PATCH', 'me', $pkey, ['email_news' => 'yes'])['json']['error']['fields']['email_news']));

    section('broadcasts: deleting');
    $page = $ab->get("$APP/admin/notifications");
    $ab->post("$APP/admin/notifications/delete/$nid", ['_csrf' => Browser::csrf($page['body'])]);
    check('deleting a broadcast takes it out of inboxes, with its list and its queue', !row("SELECT id FROM notifications WHERE id = ?", [$nid])
        && !row("SELECT 1 x FROM notification_recipients WHERE notification_id = ?", [$nid]) && !row("SELECT id FROM broadcast_outbox WHERE notification_id = ?", [$nid])
        && !body_has($pb->get("$APP/notifications"), 'BC Hello'));

    $bcClean();
    foreach ($keepBc as $k => $v) {
        if ($v === null) {
            q("DELETE FROM settings WHERE `key` = ?", [$k]);
        } else {
            set_setting($k, $v);
        }
    }
    fresh_limits();
}

// ---- Passkeys --------------------------------------------------------------------------------

// A small CBOR writer (['@t' => ...] is a text string, ['@m' => [[key, value], ...]] a map) and a
// software passkey that stands in for a phone, a computer or a password manager.
function cb($v): string
{
    $head = function (int $major, int $n): string {
        if ($n < 24) {
            return chr($major << 5 | $n);
        }
        if ($n < 256) {
            return chr($major << 5 | 24) . chr($n);
        }
        return $n < 65536 ? chr($major << 5 | 25) . pack('n', $n) : chr($major << 5 | 26) . pack('N', $n);
    };
    if (is_array($v) && array_key_exists('@t', $v)) {
        return $head(3, strlen($v['@t'])) . $v['@t'];
    }
    if (is_array($v) && array_key_exists('@m', $v)) {
        $o = $head(5, count($v['@m']));
        foreach ($v['@m'] as [$k, $x]) {
            $o .= cb($k) . cb($x);
        }
        return $o;
    }
    if (is_int($v)) {
        return $v >= 0 ? $head(0, $v) : $head(1, -1 - $v);
    }
    if (is_string($v)) {
        return $head(2, strlen($v)) . $v;
    }
    $o = $head(4, count($v));
    foreach ($v as $x) {
        $o .= cb($x);
    }
    return $o;
}

function pk_b64u($s)
{
    return rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
}

class SoftPasskey
{
    public $key;
    public $id;
    public $alg;
    public $count = 0;
    public $origin;

    public function __construct(string $origin, int $alg = -7)
    {
        $this->origin = $origin;
        $this->alg = $alg;
        $this->key = $alg === -7
            ? openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1'])
            : openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
        $this->id = random_bytes(32);
    }

    public function cose(): string
    {
        $d = openssl_pkey_get_details($this->key);
        if ($this->alg === -7) {
            $p = fn($v) => str_pad($v, 32, "\0", STR_PAD_LEFT);
            return cb(['@m' => [[1, 2], [3, -7], [-1, 1], [-2, $p($d['ec']['x'])], [-3, $p($d['ec']['y'])]]]);
        }
        return cb(['@m' => [[1, 3], [3, -257], [-1, $d['rsa']['n']], [-2, $d['rsa']['e']]]]);
    }

    // Flags: 0x01 someone was there, 0x04 they proved it's them, 0x08 it can sync, 0x10 it synced,
    // 0x40 a new key follows
    public function authData(int $flags, bool $withKey, array $o): string
    {
        $a = hash('sha256', $o['rpId'] ?? 'localhost', true) . chr($flags) . pack('N', $this->count);
        if ($withKey) {
            $a .= str_repeat("\0", 16) . pack('n', strlen($this->id)) . $this->id . ($o['cose'] ?? $this->cose());
        }
        return $a;
    }

    public function clientData(string $type, string $challenge, array $o): string
    {
        return json_encode(['type' => $o['type'] ?? $type, 'challenge' => $o['challenge'] ?? $challenge,
            'origin' => $o['origin'] ?? $this->origin, 'crossOrigin' => $o['crossOrigin'] ?? false]);
    }

    // What navigator.credentials.create() gives the page
    public function create(array $options, array $o = []): array
    {
        $cdj = $this->clientData('webauthn.create', (string) ($options['challenge'] ?? ''), $o);
        $ad = $this->authData($o['flags'] ?? 0x5d, true, $o);
        $att = cb(['@m' => [[['@t' => 'fmt'], ['@t' => 'none']], [['@t' => 'attStmt'], ['@m' => []]], [['@t' => 'authData'], $ad]]]);
        return ['id' => pk_b64u($this->id), 'clientDataJSON' => pk_b64u($cdj), 'attestationObject' => pk_b64u($att), 'transports' => ['internal', 'hybrid']];
    }

    // What navigator.credentials.get() gives the page
    public function get(array $options, string $handle, array $o = []): array
    {
        $cdj = $this->clientData('webauthn.get', (string) ($options['challenge'] ?? ''), $o);
        $ad = $this->authData($o['flags'] ?? 0x1d, false, $o);
        openssl_sign($ad . hash('sha256', $o['signCdj'] ?? $cdj, true), $sig, $o['signWith'] ?? $this->key, OPENSSL_ALGO_SHA256);
        return ['id' => pk_b64u($this->id), 'clientDataJSON' => pk_b64u($cdj), 'authenticatorData' => pk_b64u($ad),
            'signature' => pk_b64u($sig), 'userHandle' => $o['userHandle'] ?? $handle];
    }
}

// A JSON POST, as passkeys.js sends one
function pk_post(Browser $b, string $url, array $body, array $headers = [])
{
    $r = $b->request('POST', $url, json_encode($body), array_merge(['Content-Type: application/json', 'Accept: application/json'], $headers));
    $r['json'] = json_decode($r['body'], true) ?: [];
    return $r;
}

function pk_login_pw(Browser $b, string $base, string $email, bool $remember = false)
{
    $page = $b->get("$base/login");
    $f = ['_csrf' => Browser::csrf($page['body']), 'email' => $email, 'password' => 'correct horse battery'];
    if ($remember) {
        $f['remember'] = '1';
    }
    return $b->post("$base/login", $f);
}

if (in_array('passkeys', $GROUPS, true)) {
    section('passkeys: where the button shows');
    fresh_limits();
    $keepPk = ['passkeys_enabled' => setting_fresh('passkeys_enabled'), 'twofa_admins_required' => setting_fresh('twofa_admins_required')];
    set_setting('passkeys_enabled', '1');
    set_setting('twofa_admins_required', '0');
    // Browsers only offer passkeys on a name (localhost here), never on an IP address
    $L = preg_replace('#//127\.0\.0\.1(?=[:/]|$)#', '//localhost', $APP);
    $lp = parse_url($L);
    $origin = $lp['scheme'] . '://' . $lp['host'] . (isset($lp['port']) ? ':' . $lp['port'] : '');
    $UA = 'User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36';
    q("DELETE FROM users WHERE email LIKE 'pk-%@example.test'");
    $pkUser = make_user('pk-owner@example.test', ['name' => 'Pia Passkey']);
    $pkHash = hash_id($pkUser);

    $r = (new Browser())->get("$L/login");
    check('the sign-in page offers a passkey on localhost', body_has($r, 'id="pk-login"') && body_has($r, 'autocomplete="username webauthn"') && body_has($r, 'assets/passkeys.js'));
    if (filter_var(parse_url($APP, PHP_URL_HOST), FILTER_VALIDATE_IP)) {
        check('...but not on an IP address, where browsers refuse them', !body_has((new Browser())->get("$APP/login"), 'id="pk-login"'));
    }
    check('accounts that never removed a passkey keep the sign-in stamp they had before 1.8.0',
        auth_stamp(['password' => 'h', 'totp_enabled_at' => null, 'passkeys_reset_at' => null]) === hash('sha256', 'h|')
        && auth_stamp(['password' => 'h', 'totp_enabled_at' => null, 'passkeys_reset_at' => '2026-01-01 00:00:00']) !== hash('sha256', 'h|'));

    section('passkeys: adding one');
    $pb = new Browser();
    pk_login_pw($pb, $L, 'pk-owner@example.test');
    $prof = $pb->get("$L/user/$pkHash");
    $tok = Browser::csrf($prof['body']);
    check('the profile has a Passkeys card, with a password box for adding one', body_has($prof, 'id="passkeys"') && body_has($prof, 'id="pk-add"') && body_has($prof, 'id="pk-password-box"') && body_has($prof, 'Add a passkey'));
    $r = pk_post($pb, "$L/user/passkeys/options", ['_csrf' => $tok]);
    check('adding one asks for the password first', ($r['json']['ok'] ?? null) === false && !empty($r['json']['password']) && empty($r['json']['options']), $r['body']);
    $r = pk_post($pb, "$L/user/passkeys/options", ['_csrf' => $tok, 'password' => 'wrong one']);
    check('...and refuses a wrong one', ($r['json']['ok'] ?? null) === false && str_contains($r['json']['error'] ?? '', "isn't right"), $r['body']);
    $r = pk_post($pb, "$L/user/passkeys/options", ['_csrf' => $tok, 'password' => 'correct horse battery']);
    $opt = $r['json']['options'] ?? [];
    $handle = (string) (row("SELECT passkey_handle FROM users WHERE id = ?", [$pkUser])['passkey_handle'] ?? '');
    check('with it: options for this site, asking for face, finger or PIN, ES256 or RS256, no attestation', ($r['json']['ok'] ?? false) === true
        && ($opt['rp']['id'] ?? '') === 'localhost' && ($opt['authenticatorSelection']['userVerification'] ?? '') === 'required'
        && ($opt['authenticatorSelection']['residentKey'] ?? '') === 'required' && ($opt['attestation'] ?? '') === 'none'
        && array_column($opt['pubKeyCredParams'] ?? [], 'alg') === [-7, -257]
        && strlen((string) base64_decode(strtr((string) ($opt['challenge'] ?? ''), '-_', '+/'))) === 32, $r['body']);
    check('the passkey knows the member by a random id, not their account number or email', strlen($handle) === 43 && ($opt['user']['id'] ?? '') === $handle
        && ($opt['user']['name'] ?? '') === 'pk-owner@example.test' && ($opt['user']['displayName'] ?? '') === 'Pia Passkey');

    $newOpts = fn() => pk_post($pb, "$L/user/passkeys/options", ['_csrf' => $tok])['json']['options'] ?? ['challenge' => ''];
    $add = fn(array $cred) => pk_post($pb, "$L/user/passkeys", ['_csrf' => $tok, 'credential' => $cred], [$UA]);
    $k1 = new SoftPasskey($origin);
    $refuse = function (string $what, array $o, string $expect) use ($k1, $newOpts, $add, $pkUser) {
        $r = $add($k1->create($newOpts(), $o));
        check("refused: $what", ($r['json']['ok'] ?? null) === false && str_contains($r['json']['error'] ?? '', $expect)
            && !row("SELECT id FROM passkeys WHERE user_id = ?", [$pkUser]), $r['body']);
    };
    $refuse('made on another address (origin)', ['origin' => 'http://evil.test:8091'], 'another site');
    $refuse('made in a frame on another site', ['crossOrigin' => true], 'another site');
    $refuse('made for another site name (RP ID)', ['rpId' => 'evil.test'], 'another site');
    $refuse('an answer to another challenge', ['challenge' => pk_b64u(random_bytes(32))], 'took too long');
    $refuse('a sign-in answer instead of a new passkey', ['type' => 'webauthn.get'], 'took too long');
    $refuse("made without the device checking it's them", ['flags' => 0x41], 'check it');
    $refuse('a kind of key it does not take (EdDSA)', ['cose' => cb(['@m' => [[1, 1], [3, -8], [-1, 6], [-2, random_bytes(32)]]])], "isn't supported");
    $r = $add($k1->create(['challenge' => pk_b64u(random_bytes(32))]));
    check('refused: an answer without asking first', ($r['json']['ok'] ?? null) === false && str_contains($r['json']['error'] ?? '', 'took too long'));
    $r = $add(['id' => 'x', 'clientDataJSON' => '%%%', 'attestationObject' => '']);
    check('refused: an answer that is not base64url', ($r['json']['ok'] ?? null) === false);

    foreach (glob("$MAILDIR/*.eml") ?: [] as $f) {
        if (stripos((string) file_get_contents($f), 'X-Envelope-To: <pk-owner@example.test>') !== false) {
            @unlink($f);
        }
    }
    $c1 = $k1->create($newOpts());
    $r = $add($c1);
    $pk1 = row("SELECT * FROM passkeys WHERE user_id = ?", [$pkUser]);
    check('a good one is added, and the page goes back to the card', ($r['json']['ok'] ?? false) === true
        && str_ends_with((string) ($r['json']['redirect'] ?? ''), "/user/$pkHash#passkeys") && $pk1, $r['body']);
    check('it keeps the public key (ES256), the id as a hash to look up, and that it syncs', $pk1 && (int) $pk1['alg'] === -7
        && $pk1['credential_hash'] === hash('sha256', $k1->id) && str_contains($pk1['public_key'], 'BEGIN PUBLIC KEY')
        && (int) $pk1['backed_up'] === 1 && (int) $pk1['backup_eligible'] === 1 && $pk1['transports'] === 'internal,hybrid');
    check('named after the browser and system it was made on', $pk1 && $pk1['name'] === 'Chrome on Windows', (string) ($pk1['name'] ?? ''));
    $r = $add($c1);
    check('the same answer twice is refused (a challenge works once)', ($r['json']['ok'] ?? null) === false
        && (int) row("SELECT COUNT(*) n FROM passkeys WHERE user_id = ?", [$pkUser])['n'] === 1);
    $msg = wait_mail_to('pk-owner@example.test');
    check('the member gets an email that a passkey was added, with a link to review it', $msg
        && str_contains(mb_decode_mimeheader((string) mail_header($msg, 'Subject')), 'A passkey was added')
        && str_contains(mail_body($msg), 'Chrome on Windows') && str_contains(mail_body($msg), "/user/$pkHash#passkeys"));
    $prof = $pb->get("$L/user/$pkHash");
    check('the card lists it as synced, with a message', body_has($prof, 'Chrome on Windows') && body_has($prof, 'Synced across your devices')
        && body_has($prof, 'Passkey added.') && body_has($prof, 'Add another passkey') && body_has($prof, '1 passkey'));
    check('within 15 minutes of typing it, the password box is gone', !body_has($prof, 'id="pk-password-box"'));
    $o2 = $newOpts();
    check('the browser is told not to make a second one where one is (excludeCredentials)', in_array(pk_b64u($k1->id), array_column($o2['excludeCredentials'] ?? [], 'id'), true));
    $r = $add($k1->create($o2));
    check('adding the same passkey again is refused', str_contains($r['json']['error'] ?? '', 'already on your account'), $r['body']);
    $k2 = new SoftPasskey($origin, -257);
    $k2->count = 5;
    $r = $add($k2->create($newOpts(), ['flags' => 0x45]));
    $pk2 = row("SELECT * FROM passkeys WHERE credential_hash = ?", [hash('sha256', $k2->id)]);
    check('an RS256 key that counts its uses (like a security key) is added, kept on one device', $pk2 && (int) $pk2['alg'] === -257
        && (int) $pk2['sign_count'] === 5 && (int) $pk2['backed_up'] === 0, $r['body']);
    check('the card says which one is on one device', body_has($pb->get("$L/user/$pkHash"), 'Kept on one device'));

    $other = make_user('pk-other@example.test', ['name' => 'Otto Other']);
    $obr = new Browser();
    pk_login_pw($obr, $L, 'pk-other@example.test');
    $otok = Browser::csrf($obr->get("$L/user/" . hash_id($other))['body']);
    $oo = pk_post($obr, "$L/user/passkeys/options", ['_csrf' => $otok, 'password' => 'correct horse battery'])['json']['options'] ?? [];
    $r = pk_post($obr, "$L/user/passkeys", ['_csrf' => $otok, 'credential' => $k1->create($oo)]);
    check("another account can't take a passkey that's already someone's", str_contains($r['json']['error'] ?? '', "can't be added")
        && (int) row("SELECT user_id FROM passkeys WHERE id = ?", [$pk1['id']])['user_id'] === $pkUser, $r['body']);
    check('each member gets their own random id', ($oo['user']['id'] ?? '') !== '' && $oo['user']['id'] !== $handle);

    section('passkeys: signing in');
    $signIn = function (Browser $b, SoftPasskey $k, array $o = [], bool $remember = false) use ($L, $handle) {
        $t = Browser::csrf($b->get("$L/login")['body']);
        $opts = pk_post($b, "$L/login/passkey/options", ['_csrf' => $t])['json']['options'] ?? ['challenge' => ''];
        $cred = $k->get($opts, $handle, $o);
        $r = pk_post($b, "$L/login/passkey", ['_csrf' => $t, 'credential' => $cred, 'remember' => $remember ? 1 : 0]);
        $r['cred'] = $cred;
        return $r;
    };
    $bad = function (string $what, SoftPasskey $k, array $o, string $expect) use ($signIn, $L) {
        $b = new Browser();
        $r = $signIn($b, $k, $o);
        check("refused: $what", ($r['json']['ok'] ?? null) === false && str_contains($r['json']['error'] ?? '', $expect)
            && path_of($b->get("$L/dashboard")) === '/login', $r['body']);
    };
    $lb = new Browser();
    $ltok = Browser::csrf($lb->get("$L/login")['body']);
    check('asking without the CSRF token is refused', pk_post($lb, "$L/login/passkey/options", [])['status'] === 419);
    $lo = pk_post($lb, "$L/login/passkey/options", ['_csrf' => $ltok])['json'];
    check('options for any passkey of this site, asking for face, finger or PIN', ($lo['ok'] ?? false) === true
        && ($lo['options']['rpId'] ?? '') === 'localhost' && ($lo['options']['allowCredentials'] ?? null) === []
        && ($lo['options']['userVerification'] ?? '') === 'required');
    $r = $signIn($lb, $k1);
    check('a passkey signs in, without a password', ($r['json']['ok'] ?? false) === true && str_ends_with((string) ($r['json']['redirect'] ?? ''), '/dashboard')
        && path_of($lb->get("$L/dashboard")) === '/dashboard', $r['body']);
    $row1 = row("SELECT * FROM passkeys WHERE id = ?", [$pk1['id']]);
    check('its last use is noted', $row1['last_used_at'] !== null && (int) $row1['sign_count'] === 0);
    $rb = new Browser();
    $t = Browser::csrf($rb->get("$L/login")['body']);
    pk_post($rb, "$L/login/passkey/options", ['_csrf' => $t]);
    $r = pk_post($rb, "$L/login/passkey", ['_csrf' => $t, 'credential' => $r['cred']]);
    check('a signed answer sent again is refused (replay)', ($r['json']['ok'] ?? null) === false && path_of($rb->get("$L/dashboard")) === '/login');
    $bad('a signature made with another key', $k1, ['signWith' => (new SoftPasskey($origin))->key], "didn't check out");
    $bad('a signature over other data', $k1, ['signCdj' => '{"type":"webauthn.get"}'], "didn't check out");
    $bad('a passkey this site never saw', new SoftPasskey($origin), [], "isn't on any account");
    $bad("another member's id in the answer (user handle)", $k1, ['userHandle' => (string) ($oo['user']['id'] ?? 'x')], "doesn't match");
    $bad('a user handle that is not base64url', $k1, ['userHandle' => '***'], "doesn't match");
    $bad('made on another address', $k1, ['origin' => 'https://evil.test'], 'another site');
    $bad('for another site name', $k1, ['rpId' => 'evil.test'], 'another site');
    $bad("without the device checking it's them", $k1, ['flags' => 0x11], 'check it');
    $k2->count = 6;
    $r = $signIn(new Browser(), $k2, ['flags' => 0x05]);
    check('a key that counts its uses signs in when the count goes up', ($r['json']['ok'] ?? false) === true
        && (int) row("SELECT sign_count FROM passkeys WHERE id = ?", [$pk2['id']])['sign_count'] === 6, $r['body']);
    $bad('the same count again (the key may have been copied)', $k2, ['flags' => 0x05], 'copied');
    $k2->count = 3;
    $bad('a count that went back', $k2, ['flags' => 0x05], 'copied');
    $k2->count = 7;

    q("UPDATE users SET totp_secret = 'JBSWY3DPEHPK3PXP', totp_enabled_at = NOW() WHERE id = ?", [$pkUser]);
    $tb = new Browser();
    $r = $signIn($tb, $k1, [], true);
    check('with two-step sign-in on, a passkey goes straight in: it is both steps', ($r['json']['ok'] ?? false) === true && path_of($tb->get("$L/dashboard")) === '/dashboard', $r['body']);
    check('"Remember me" works with a passkey too', (bool) $tb->cookie(REMEMBER_COOKIE));
    check('while the password still asks for the code', path_of(pk_login_pw(new Browser(), $L, 'pk-owner@example.test')) === '/login/two-step');
    check('and the card says a passkey is both steps', body_has($tb->get("$L/user/$pkHash"), 'counts as both steps'));
    q("UPDATE users SET totp_secret = NULL, totp_enabled_at = NULL WHERE id = ?", [$pkUser]);
    q("DELETE FROM remember_tokens WHERE user_id = ?", [$pkUser]);

    q("UPDATE users SET email_verified_at = NULL WHERE id = ?", [$pkUser]);
    $bad('an account whose email is not verified yet', $k1, [], 'verify your email');
    q("UPDATE users SET email_verified_at = NOW() WHERE id = ?", [$pkUser]);

    set_setting('passkeys_enabled', '0');
    $b = new Browser();
    $page = $b->get("$L/login");
    $r = pk_post($b, "$L/login/passkey/options", ['_csrf' => Browser::csrf($page['body'])]);
    $r2 = pk_post($b, "$L/login/passkey", ['_csrf' => Browser::csrf($page['body']), 'credential' => []]);
    check('turned off in Settings: no button, and sign-in with one is refused', !body_has($page, 'id="pk-login"') && $r['status'] === 404 && $r2['status'] === 404);
    pk_login_pw($b, $L, 'pk-owner@example.test');
    $p = $b->get("$L/user/$pkHash");
    $r = pk_post($b, "$L/user/passkeys/options", ['_csrf' => Browser::csrf($p['body'])]);
    check('...and the profile has no Passkeys card, nor a way to add one', !body_has($p, 'id="passkeys"') && $r['status'] === 400);
    set_setting('passkeys_enabled', '1');

    fresh_limits();
    $b = new Browser();
    $t = Browser::csrf($b->get("$L/login")['body']);
    for ($i = 0; $i < 30; $i++) {
        pk_post($b, "$L/login/passkey", ['_csrf' => $t, 'credential' => []]);
    }
    $r = $signIn($b, $k1);
    check('after 30 failed tries from one address, passkey sign-in waits 15 minutes', $r['status'] === 429 && str_contains($r['json']['error'] ?? '', 'Too many'), (string) $r['status']);
    fresh_limits();

    section('passkeys: renaming and removing');
    $pb = new Browser();
    pk_login_pw($pb, $L, 'pk-owner@example.test', true);
    $elsewhere = new Browser();
    $signIn($elsewhere, $k1);
    $tok = Browser::csrf($pb->get("$L/user/$pkHash")['body']);
    $pb->post("$L/user/passkeys/{$pk1['id']}/rename", ['_csrf' => $tok, 'name' => "  <b>Work</b>   laptop \n"]);
    check('renamed, without tags or extra spaces', row("SELECT name FROM passkeys WHERE id = ?", [$pk1['id']])['name'] === 'Work laptop');
    $obr->post("$L/user/passkeys/{$pk1['id']}/rename", ['_csrf' => $otok, 'name' => 'Hijacked']);
    $obr->post("$L/user/passkeys/{$pk1['id']}/delete", ['_csrf' => $otok]);
    check("someone else can't rename or remove it", row("SELECT name FROM passkeys WHERE id = ?", [$pk1['id']])['name'] === 'Work laptop');
    check('a passkey from before still signs in elsewhere', path_of($elsewhere->get("$L/dashboard")) === '/dashboard');
    $r = $pb->post("$L/user/passkeys/{$pk2['id']}/delete", ['_csrf' => $tok]);
    check('removed, with a message', !row("SELECT id FROM passkeys WHERE id = ?", [$pk2['id']]) && body_has($r, 'Passkey removed.') && path_of($r) === "/user/$pkHash");
    check('this device stays signed in and keeps its "Remember me"', path_of($pb->get("$L/dashboard")) === '/dashboard' && $pb->cookie(REMEMBER_COOKIE)
        && (int) row("SELECT COUNT(*) n FROM remember_tokens WHERE user_id = ?", [$pkUser])['n'] === 1);
    check('other devices that were signed in are signed out', path_of($elsewhere->get("$L/dashboard")) === '/login');
    $bad('a removed passkey', $k2, ['flags' => 0x05], "isn't on any account");
    $r = $pb->request('POST', "$L/user/data/download", ['_csrf' => $tok]);
    $ex = json_decode($r['body'], true);
    check('the data download lists the passkeys, without their keys', ($ex['passkeys'][0]['name'] ?? '') === 'Work laptop'
        && ($ex['passkeys'][0]['synced'] ?? null) === true && !str_contains($r['body'], 'PUBLIC KEY') && !str_contains($r['body'], $pk1['credential_id']));

    section('passkeys: what an admin can do');
    $adm = make_user('pk-admin@example.test', ['name' => 'Pk Admin', 'role' => 'Admin']);
    $ab = new Browser();
    pk_login_pw($ab, $L, 'pk-admin@example.test');
    $page = $ab->get("$L/admin/users/edit/$pkUser");
    check("the member's page shows their passkeys, with a Remove passkeys button", body_has($page, 'Remove passkeys') && body_has($page, 'Work laptop'));
    $ab->post("$L/admin/impersonate/$pkUser", ['_csrf' => Browser::csrf($page['body'])]);
    $ip = $ab->get("$L/user/$pkHash");
    $r = pk_post($ab, "$L/user/passkeys/options", ['_csrf' => Browser::csrf($ip['body'])]);
    $r2 = pk_post($ab, "$L/user/passkeys", ['_csrf' => Browser::csrf($ip['body']), 'credential' => []]);
    check("an admin viewing the site as the member can't add a passkey to their account", $r['status'] === 403 && $r2['status'] === 403
        && !body_has($ip, 'id="pk-add"') && body_has($ip, 'Only they can add a passkey'), $r['body']);
    $ab = new Browser();
    pk_login_pw($ab, $L, 'pk-admin@example.test');
    $page = $ab->get("$L/admin/users/edit/$pkUser");
    $r = $ab->post("$L/admin/users/passkeys-reset/$pkUser", ['_csrf' => Browser::csrf($page['body'])]);
    check('"Remove passkeys" removes them all and says so', !row("SELECT id FROM passkeys WHERE user_id = ?", [$pkUser]) && body_has($r, 'Removed 1 passkey from Pia Passkey'));
    check('...and signs the member out everywhere, "Remember me" too', path_of($pb->get("$L/dashboard")) === '/login'
        && !row("SELECT id FROM remember_tokens WHERE user_id = ?", [$pkUser]));
    $log = row("SELECT * FROM admin_log WHERE action = 'user.passkeys_removed' ORDER BY id DESC LIMIT 1");
    check('...and goes in the activity log', $log && (int) $log['target_id'] === $pkUser && (int) $log['actor_id'] === $adm
        && body_has($ab->get("$L/admin/activity"), 'removed the passkeys of'));
    $page = $ab->get("$L/admin/users/edit/$pkUser");
    check('then the page says they have none', body_has($page, 'Only they can add one, from their profile page.'));
    $page = $ab->get("$L/admin/settings");
    check('Settings has the passkeys switch', body_has($page, 'Two-step sign-in and passkeys') && body_has($page, 'name="passkeys_enabled"'));
    $ab->post("$L/admin/settings", ['_csrf' => Browser::csrf($page['body']), 'form_section' => 'twofa', 'twofa_admins_required' => '0', 'passkeys_enabled' => '0']);
    check('...which saves', setting_fresh('passkeys_enabled') === '0');
    set_setting('passkeys_enabled', '1');
    if (filter_var(parse_url($APP, PHP_URL_HOST), FILTER_VALIDATE_IP)) {
        $ab2 = new Browser();
        login($ab2, 'pk-admin@example.test', 'correct horse battery');
        check('on an IP address, Settings says why members see no passkeys', body_has($ab2->get("$APP/admin/settings"), 'Browsers only offer passkeys on an https address'));
    }

    q("DELETE FROM users WHERE email LIKE 'pk-%@example.test'");
    foreach ($keepPk as $k => $v) {
        if ($v === null) {
            q("DELETE FROM settings WHERE `key` = ?", [$k]);
        } else {
            set_setting($k, $v);
        }
    }
    fresh_limits();
}

// ---- Plan changes: the unused days count --------------------------------------------------------

if (in_array('plans', $GROUPS, true)) {
    section('plans: what the unused days are worth');
    fresh_limits();
    $ROOT = dirname(__DIR__);
    $keepPl = [];
    $plSettings = [
        'billing_enabled' => '1', 'pricing_model' => 'fixed', 'discount_enabled' => '0', 'campaign_enabled' => '0',
        'currency_code' => 'USD', 'currency_symbol' => '$', 'currency_map' => '', 'store_currency_switcher' => '0',
        'gateway_example_enabled' => '1', 'pay_example_secret_key' => 'sk_test_example', 'pay_example_webhook_secret' => 'whsec_example',
        'pay_example_api_url' => "$IDP/pay/v1", 'gateway_bayarcash_enabled' => '0', 'gateway_stripe_enabled' => '1', 'stripe_methods' => '',
        'stripe_sandbox' => '1', 'stripe_webhook_secret_test' => 'whsec_test', 'stripe_sk_test' => 'sk_test_lxplans', 'stripe_portal_url' => '',
        'trial_days' => '0', 'affiliate_enabled' => '0', 'invoices_enabled' => '1', 'default_country' => 'US', 'billing_grace_days' => '7',
        'tax_enabled' => '0', 'tax_plans' => '0', 'tax_included' => '0', 'tax_rules' => '[]', 'tax_default_rate' => '10',
        'tax_default_name' => 'Tax', 'tax_reverse_charge' => '0',
        'webhooks_enabled' => '1', 'webhook_url' => "$IDP/hooks", 'webhook_secret' => 'whsec_lxplans', 'webhook_events' => 'plan.changed,payment.succeeded',
    ];
    foreach ($plSettings as $k => $v) {
        $keepPl[$k] = setting_fresh($k);
        set_setting($k, $v);
    }
    @mkdir("$ROOT/payments", 0755, true);
    copy("$ROOT/payments/examples/ExampleGateway.php", "$ROOT/payments/ExampleGateway.php");
    idp('/_control/pay', ['secret_key' => 'sk_test_example']);
    hooks(['status' => 200]);

    $exHook = function ($order, $status, $amountMinor) use ($APP) {
        $body = json_encode(['type' => 'checkout.updated', 'data' => ['id' => 'chk_' . substr(md5($order), 0, 12), 'reference' => $order,
            'status' => $status, 'amount' => $amountMinor, 'currency' => 'USD']]);
        $t = (string) time();
        return (new Browser())->request('POST', "$APP/pay/example/notify", $body,
            ['Content-Type: application/json', 'Example-Signature: t=' . $t . ',v1=' . hash_hmac('sha256', $t . '.' . $body, 'whsec_example')]);
    };
    $stripe = function (string $type, array $obj) use ($APP) {
        $body = json_encode(['id' => 'evt_' . bin2hex(random_bytes(6)), 'type' => $type, 'data' => ['object' => $obj]]);
        $t = (string) time();
        return (new Browser())->request('POST', "$APP/subscription/stripe-webhook", $body,
            ['Content-Type: application/json', 'Stripe-Signature: t=' . $t . ',v1=' . hash_hmac('sha256', $t . '.' . $body, 'whsec_test')]);
    };
    $chkFor = function ($order) {
        foreach (idp('/_control/pay/checkouts') ?: [] as $c) {
            if (($c['reference'] ?? '') === $order) {
                return $c;
            }
        }
        return null;
    };
    $logged = fn($action) => (int) row("SELECT COUNT(*) c FROM admin_log WHERE action = ?", [$action])['c'];
    $hookRows = fn($event) => (int) row("SELECT COUNT(*) c FROM webhook_deliveries WHERE event = ?", [$event])['c'];
    $userRow = fn($id) => row("SELECT * FROM users WHERE id = ?", [$id]);
    $latest = fn($uid) => row("SELECT * FROM subscriptions WHERE user_id = ? ORDER BY id DESC LIMIT 1", [$uid]);
    $near = fn($date, $when, $slack = 180) => $date && abs(strtotime((string) $date) - strtotime($when)) < $slack;
    $checkout = function (Browser $b, array $f) use ($APP) {
        $p = $b->get("$APP/subscription");
        return $b->post("$APP/subscription/checkout", ['_csrf' => Browser::csrf($p['body'])] + $f);
    };
    $invoicePage = function ($order) use ($APP) {
        $inv = row("SELECT * FROM invoices WHERE kind = 'plan' AND ref = ?", [$order]);
        return [$inv, $inv ? (new Browser())->get("$APP/invoice/" . $inv['token']) : null];
    };

    q("DELETE FROM subscription_plans WHERE name LIKE 'LX Plans %'");
    $mkPlan = function ($name, $price, array $more = []) {
        q("INSERT INTO subscription_plans (name, amount, prices, duration_days, is_active, trial_days, features, seats, stripe_price_id, payment_link_url) VALUES (?, ?, ?, 30, 1, 0, '', ?, ?, ?)",
            [$name, $price, json_encode(['USD' => (string) $price]), $more['seats'] ?? 1, $more['price'] ?? null, $more['link'] ?? null]);
        return (int) db()->lastInsertId();
    };
    $basic = $mkPlan('LX Plans Basic', 10);
    $pro = $mkPlan('LX Plans Pro', 30, ['seats' => 5]);
    $small = $mkPlan('LX Plans Small', 5);
    $monthly = $mkPlan('LX Plans Monthly', 20, ['price' => 'price_lxp_m', 'link' => 'https://buy.stripe.test/lxp_m']);
    $plus = $mkPlan('LX Plans Plus', 40, ['price' => 'price_lxp_p', 'link' => 'https://buy.stripe.test/lxp_p']);

    // A member who paid $amount for 30 days of a plan, $left of them still to come
    $onPlan = function ($email, $planId, $planName, $amount, $left, array $more = []) {
        $uid = make_user($email, ['name' => 'Plan Member']);
        $exp = date('Y-m-d H:i:s', time() + $left * 86400 + 5 * 3600); // and 5 hours: well inside a cent
        q("UPDATE users SET plan_id = ?, expires_at = ? WHERE id = ?", [$planId, $more['user_expires'] ?? $exp, $uid]);
        q("INSERT INTO subscriptions (user_id, plan_id, plan_name, amount, currency_code, duration_days, status, order_number, gateway, expires_at, created_at, tax_amount, tax_included, discount_amount, coupon_code)
            VALUES (?, ?, ?, ?, 'USD', 30, 'paid', ?, 'example', ?, ?, ?, 0, ?, ?)",
            [$uid, $planId, $planName, $amount, 'TX-LXPL-' . $uid, $exp, date('Y-m-d H:i:s', strtotime($exp) - 30 * 86400), $more['tax'] ?? null, $more['discount'] ?? null, $more['code'] ?? null]);
        return $uid;
    };
    $signIn = function ($email) {
        $b = new Browser();
        login($b, $email, 'correct horse battery');
        return $b;
    };

    // 20 days and 5 hours left of 30 days paid $10 for: $6.73 of credit (never rounded up)
    $m1 = $onPlan('plans1@example.test', $basic, 'LX Plans Basic', 10, 20);
    $b1 = $signIn('plans1@example.test');
    $page = $b1->get("$APP/subscription");
    check('another plan costs less by what the unused days of this one are worth', body_has($page, 'With your unused days:') && body_has($page, '$23.27')
        && body_has($page, 'Switch and pay $23.27') && body_has($page, 'Unused days of LX Plans Basic') && body_has($page, '21 days left'));
    check('...a cheaper plan the credit covers is free, with as many days as the credit buys', body_has($page, 'Free with your unused days')
        && body_has($page, 'Switch for free') && body_has($page, 'You get 40 days of LX Plans Small'));
    check('...the plan they are on is extended as before', body_has($page, 'Extend plan'));
    check('...and nothing says the days left will be lost any more', !body_has($page, 'will be lost') && !body_has($page, 'agree_to_overwrite'));

    $before = $userRow($m1);
    $hb = $hookRows('plan.changed');
    $lb = $logged('plan.changed');
    $p = $b1->get("$APP/subscription");
    $b1->request('POST', "$APP/subscription/checkout", ['_csrf' => Browser::csrf($p['body']), 'plan_id' => $pro, 'gateway' => 'example']);
    $o = $latest($m1);
    $chk = $o ? $chkFor($o['order_number']) : null;
    check('checkout charges the difference, worked out again on the server, and keeps what was taken off', $o && (float) $o['amount'] == 23.27
        && (float) $o['credit_amount'] == 6.73 && $o['credit_note'] === 'LX Plans Basic' && (int) $o['duration_days'] === 30 && ($chk['amount'] ?? 0) === 2327, json_encode([$o, $chk]));
    check('...and nothing changes until it is paid', $userRow($m1)['expires_at'] === $before['expires_at'] && (int) $userRow($m1)['plan_id'] === $basic);
    $exHook($o['order_number'], 'paid', 2327);
    $u = $userRow($m1);
    $o = $latest($m1);
    check('paid: the new plan starts today, for its 30 days', (int) $u['plan_id'] === $pro && $near($u['expires_at'], '+30 days')
        && $o['status'] === 'paid' && $o['expires_at'] === $u['expires_at'], json_encode([$u['expires_at'], $o['expires_at']]));
    $pc = json_decode((string) (row("SELECT payload FROM webhook_deliveries WHERE event = 'plan.changed' ORDER BY id DESC LIMIT 1")['payload'] ?? ''), true);
    check('...in the activity log, and the plan.changed webhook says from what, to what, and the credit', $logged('plan.changed') === $lb + 1 && $hookRows('plan.changed') === $hb + 1
        && ($pc['data']['from']['name'] ?? '') === 'LX Plans Basic' && ($pc['data']['to']['name'] ?? '') === 'LX Plans Pro'
        && ($pc['data']['credit']['amount'] ?? 0) == 6.73 && ($pc['data']['paid']['amount'] ?? 0) == 23.27 && ($pc['data']['via'] ?? '') === 'checkout', json_encode($pc));
    [$inv, $ip] = $invoicePage($o['order_number']);
    check('the invoice shows the plan, the unused days taken off, and what was paid', $inv && (float) $inv['subtotal'] == 30 && (float) $inv['total'] == 23.27
        && body_has($ip, 'Unused days of LX Plans Basic') && body_has($ip, '−$6.73') && body_has($ip, '$23.27'), json_encode($inv));
    check('...and so does the billing history', body_has($b1->get("$APP/subscription"), '$6.73 of unused days taken off'));
    $key = make_key($b1, $m1, 'read', 'Plans');
    $r = api('GET', 'me/payments?per_page=5', $key);
    $mine = array_values(array_filter($r['json']['data'] ?? [], fn($x) => ($x['order_number'] ?? '') === $o['order_number']));
    check('the API shows the credit on the payment', $mine && ($mine[0]['credit']['amount']['amount'] ?? 0) == 6.73 && ($mine[0]['credit']['from_plan'] ?? '') === 'LX Plans Basic', substr($r['body'], 0, 300));

    section('plans: a switch the unused days pay for');
    make_user('plansadmin@example.test', ['name' => 'Plans Admin', 'role' => 'Admin']);
    $ab = $signIn('plansadmin@example.test');
    q("DELETE FROM coupon_redemptions WHERE coupon_id IN (SELECT id FROM coupons WHERE code = 'LXPTEN')");
    q("DELETE FROM coupons WHERE code = 'LXPTEN'");
    $form = $ab->get("$APP/admin/coupons/new");
    $ab->post("$APP/admin/coupons/new", ['_csrf' => Browser::csrf($form['body']), 'code' => 'LXPTEN', 'kind' => 'percent', 'percent' => '10', 'applies_to' => 'plan', 'is_active' => '1']);
    $apply = function (Browser $b, $c) use ($APP) {
        $p = $b->get("$APP/subscription");
        return $b->post("$APP/subscription/coupon", ['_csrf' => Browser::csrf($p['body']), 'code' => $c]);
    };
    $m2 = $onPlan('plans2@example.test', $basic, 'LX Plans Basic', 10, 20);
    $b2 = $signIn('plans2@example.test');
    $apply($b2, 'LXPTEN');
    $r = $checkout($b2, ['plan_id' => $small]);
    $o = $latest($m2);
    $u = $userRow($m2);
    check('a free switch happens at once, paid with the credit', $o && $o['status'] === 'paid' && $o['gateway'] === 'credit' && (float) $o['amount'] == 0
        && (float) $o['credit_amount'] == 6.73 && (int) $o['duration_days'] === 40 && str_contains($r['url'], 'payment=success'), json_encode($o));
    check('...with the 40 days the credit buys, from today', (int) $u['plan_id'] === $small && $near($u['expires_at'], '+40 days'));
    check('...and the discount code, not needed, is kept for a later payment', empty($o['coupon_code'])
        && !row("SELECT id FROM coupon_redemptions WHERE order_number = ?", [$o['order_number']]) && body_has($b2->get("$APP/subscription"), 'With the code LXPTEN'));
    [$inv, $ip] = $invoicePage($o['order_number']);
    check('...with an invoice for nothing to pay, that says why', $inv && (float) $inv['total'] == 0 && body_has($ip, 'Unused days of LX Plans Basic')
        && body_has($ip, 'Credit for unused days'), json_encode($inv));

    $m3 = $onPlan('plans3@example.test', $basic, 'LX Plans Basic', 10, 20);
    $b3 = $signIn('plans3@example.test');
    $apply($b3, 'LXPTEN');
    $p = $b3->get("$APP/subscription");
    check('a discount code comes off the price first, then the credit', body_has($p, 'Switch and pay $20.27') && body_has($p, 'Code LXPTEN'));
    $b3->request('POST', "$APP/subscription/checkout", ['_csrf' => Browser::csrf($p['body']), 'plan_id' => $pro, 'gateway' => 'example']);
    $o = $latest($m3);
    $exHook($o['order_number'], 'paid', 2027);
    check('...and both are kept on the order, the code counted once paid', (float) $o['amount'] == 20.27 && (float) $o['discount_amount'] == 3 && (float) $o['credit_amount'] == 6.73
        && $o['coupon_code'] === 'LXPTEN' && (bool) row("SELECT id FROM coupon_redemptions WHERE order_number = ?", [$o['order_number']]), json_encode($o));

    section('plans: only money paid counts');
    // 60 days left, but only 20 of them were paid for: the other 40 were given by an admin
    $m4 = $onPlan('plans4@example.test', $basic, 'LX Plans Basic', 10, 20, ['user_expires' => date('Y-m-d H:i:s', time() + 60 * 86400 + 5 * 3600 + 30)]);
    $b4 = $signIn('plans4@example.test');
    $p = $b4->get("$APP/subscription");
    check('days given by an admin are not money: only the 20 paid for count', body_has($p, 'Switch and pay $23.27') && body_has($p, '21 days left')
        && body_has($p, 'Your other 40 days left are kept, on top of it.'));
    $b4->request('POST', "$APP/subscription/checkout", ['_csrf' => Browser::csrf($p['body']), 'plan_id' => $pro, 'gateway' => 'example']);
    $exHook($latest($m4)['order_number'], 'paid', 2327);
    check('...and they stay as days, on top of the new plan', (int) $userRow($m4)['plan_id'] === $pro && $near($userRow($m4)['expires_at'], '+70 days', 4000));
    // Paid in full with a discount code: worth nothing, so another plan is bought as usual
    $m5 = $onPlan('plans5@example.test', $basic, 'LX Plans Basic', 0, 20, ['discount' => 10, 'code' => 'LXPFREE']);
    $p = $signIn('plans5@example.test')->get("$APP/subscription");
    check('a plan a code paid for in full is worth nothing: another plan is bought as usual, the days kept', !body_has($p, 'With your unused days')
        && !body_has($p, 'Free with your unused days') && body_has($p, 'The days you have left are kept, on top of it.'));
    // Tax added to prices: the credit is what was paid before tax, and the tax is on what's left
    set_setting('tax_enabled', '1');
    set_setting('tax_plans', '1');
    $m6 = $onPlan('plans6@example.test', $basic, 'LX Plans Basic', 11, 20, ['tax' => 1]);
    $b6 = $signIn('plans6@example.test');
    $p = $b6->get("$APP/subscription");
    check('with tax added, the credit is the price paid before tax, and the tax is on what is left', body_has($p, 'Switch and pay $25.60') && body_has($p, 'Tax 10%'));
    $b6->request('POST', "$APP/subscription/checkout", ['_csrf' => Browser::csrf($p['body']), 'plan_id' => $pro, 'gateway' => 'example']);
    $o = $latest($m6);
    check('...and checkout charges the same', (float) $o['amount'] == 25.60 && (float) $o['tax_amount'] == 2.33 && (float) $o['credit_amount'] == 6.73, json_encode($o));
    q("DELETE FROM subscriptions WHERE id = ?", [$o['id']]);
    set_setting('tax_enabled', '0');
    set_setting('tax_plans', '0');

    section('plans: when the time changes before the payment');
    $m7 = $onPlan('plans7@example.test', $basic, 'LX Plans Basic', 10, 20);
    $b7 = $signIn('plans7@example.test');
    $p = $b7->get("$APP/subscription");
    $b7->request('POST', "$APP/subscription/checkout", ['_csrf' => Browser::csrf($p['body']), 'plan_id' => $pro, 'gateway' => 'example']);
    $o = $latest($m7);
    q("UPDATE users SET expires_at = DATE_ADD(expires_at, INTERVAL 10 DAY) WHERE id = ?", [$m7]); // days given meanwhile
    $exp = $userRow($m7)['expires_at'];
    $exHook($o['order_number'], 'paid', 2327);
    check('days bought or given after the price was worked out are never lost: the new days go on top', (int) $userRow($m7)['plan_id'] === $pro
        && $near($userRow($m7)['expires_at'], $exp . ' +30 days'));

    section('plans: a team on fewer seats');
    $m8 = $onPlan('plans8@example.test', $pro, 'LX Plans Pro', 30, 20);
    q("INSERT INTO teams (owner_id, name) VALUES (?, 'LX plans team')", [$m8]);
    $team = (int) db()->lastInsertId();
    foreach ([1, 2, 3] as $i) {
        $tm = make_user("plans8m$i@example.test");
        q("INSERT INTO team_members (team_id, user_id, email, invited_at, joined_at) VALUES (?, ?, ?, NOW(), DATE_SUB(NOW(), INTERVAL ? MINUTE))", [$team, $tm, "plans8m$i@example.test", 10 - $i]);
    }
    $p = $signIn('plans8@example.test')->get("$APP/subscription");
    check('a plan with fewer seats says who on the team would lose theirs', body_has($p, '3 people on your team would lose their seat.')
        && body_has($p, 'This plan is for you alone.'));

    section('plans: a plan Stripe renews by itself');
    $m9 = make_user('plans9@example.test', ['name' => 'Stripe Member']);
    $sExp = date('Y-m-d H:i:s', time() + 20 * 86400);
    q("UPDATE users SET plan_id = ?, expires_at = ?, auto_renew = 1, stripe_customer_id = 'cus_lxp9' WHERE id = ?", [$monthly, $sExp, $m9]);
    q("DELETE FROM subscriptions WHERE stripe_subscription_id = 'sub_lxp9' OR order_number LIKE 'in_lxp9%'");
    q("INSERT INTO subscriptions (user_id, plan_id, plan_name, amount, currency_code, duration_days, status, order_number, gateway, stripe_subscription_id, stripe_invoice_id, expires_at)
        VALUES (?, ?, 'LX Plans Monthly', 20, 'USD', 30, 'paid', 'in_lxp9a', 'stripe', 'sub_lxp9', 'in_lxp9a', ?)", [$m9, $monthly, $sExp]);
    idp('/_control/stripe', ['key' => 'sk_test_lxplans', 'prices' => ['price_lxp_m' => 2000, 'price_lxp_p' => 4000],
        'subscriptions' => ['sub_lxp9' => ['customer' => 'cus_lxp9', 'price' => 'price_lxp_m', 'start' => time() - 10 * 86400, 'end' => strtotime($sExp)]]]);
    $b9 = $signIn('plans9@example.test');
    $p = $b9->get("$APP/subscription");
    check('another plan Stripe sells is switched through Stripe, not bought a second time', body_has($p, 'data-stripe-switch="' . $plus . '"')
        && !body_has($p, 'https://buy.stripe.test/lxp_p'));
    check('...a one-time plan asks to turn off renewal first', body_has($p, 'turn off renewal in Manage billing first'));
    $r = $checkout($b9, ['plan_id' => $basic, 'gateway' => 'example']);
    check('...and buying one anyway is refused, so the old plan does not keep renewing', body_has($r, 'Your plan renews by itself with Stripe. To move to LX Plans Basic, turn off renewal in Manage billing first'));
    $pv = $b9->request('GET', "$APP/subscription/change/preview?plan_id=$plus", null, ['Accept: application/json']);
    $pj = json_decode($pv['body'], true) ?: [];
    $asked = idp('/_control/stripe')['requests'] ?? [];
    $last = end($asked) ?: [];
    check("the price is Stripe's own preview of the switch", (bool) preg_match('/^You pay \$13\.3\d now: LX Plans Plus for the rest of this period/', (string) ($pj['text'] ?? ''))
        && str_contains((string) ($pj['text'] ?? ''), 'renews at $40.00 on') && ($last['path'] ?? '') === '/stripe/v1/invoices/create_preview'
        && ($last['params']['subscription_details']['items'][0]['price'] ?? '') === 'price_lxp_p', $pv['body']);
    $at = (int) ($last['params']['subscription_details']['proration_date'] ?? 0);
    $lb = $logged('plan.changed');
    $p = $b9->get("$APP/subscription");
    $r = $b9->post("$APP/subscription/change", ['_csrf' => Browser::csrf($p['body']), 'plan_id' => $plus]);
    $st = idp('/_control/stripe');
    $last = end($st['requests']) ?: [];
    check('switching asks Stripe to charge the difference now (or change nothing), at the price shown', ($last['method'] ?? '') === 'POST'
        && ($last['path'] ?? '') === '/stripe/v1/subscriptions/sub_lxp9' && ($last['params']['items'][0]['price'] ?? '') === 'price_lxp_p'
        && ($last['params']['proration_behavior'] ?? '') === 'always_invoice' && ($last['params']['payment_behavior'] ?? '') === 'pending_if_incomplete'
        && (int) ($last['params']['proration_date'] ?? 0) === $at && $at > 0, json_encode($last));
    check('...the member is on the new plan at once, with the same renewal date', (int) $userRow($m9)['plan_id'] === $plus && $userRow($m9)['expires_at'] === $sExp
        && body_has($r, "You're now on LX Plans Plus."));
    check('...and the activity log has it, through Stripe', $logged('plan.changed') === $lb + 1
        && str_contains((string) row("SELECT detail FROM admin_log WHERE action = 'plan.changed' ORDER BY id DESC LIMIT 1")['detail'], '"via":"Stripe"'));
    $inv = $st['last_invoice'];
    $stripe('invoice.paid', ['id' => 'in_lxp9b', 'subscription' => 'sub_lxp9'] + $inv);
    $row = row("SELECT * FROM subscriptions WHERE stripe_invoice_id = 'in_lxp9b'");
    check("Stripe's invoice for the switch is kept, with the old plan's unused time it took off, and adds no days", $row
        && (float) $row['amount'] == $inv['amount_paid'] / 100 && (float) $row['credit_amount'] == -$inv['lines']['data'][0]['amount'] / 100
        && $row['credit_note'] === 'LX Plans Monthly' && (int) $row['duration_days'] === 0 && (int) $row['plan_id'] === $plus
        && $userRow($m9)['expires_at'] === $sExp, json_encode($row));
    $end = strtotime($sExp);
    $stripe('invoice.paid', ['id' => 'in_lxp9c', 'object' => 'invoice', 'billing_reason' => 'subscription_cycle', 'subscription' => 'sub_lxp9', 'customer' => 'cus_lxp9',
        'amount_paid' => 4000, 'currency' => 'usd', 'lines' => ['data' => [['amount' => 4000, 'price' => ['id' => 'price_lxp_p'], 'period' => ['start' => $end, 'end' => $end + 30 * 86400]]]]]);
    $row = row("SELECT * FROM subscriptions WHERE stripe_invoice_id = 'in_lxp9c'");
    check('the next renewal is for the new plan (not the one first bought), with its 30 days', $row && (int) $row['plan_id'] === $plus
        && (int) $row['duration_days'] === 30 && abs(strtotime($userRow($m9)['expires_at']) - ($end + 30 * 86400)) < 120, json_encode($row));
    $end2 = strtotime($userRow($m9)['expires_at']);
    $stripe('invoice.paid', ['id' => 'in_lxp9d', 'object' => 'invoice', 'billing_reason' => 'subscription_cycle', 'parent' => ['subscription_details' => ['subscription' => 'sub_lxp9']],
        'amount_paid' => 4000, 'currency' => 'usd', 'lines' => ['data' => [['amount' => 4000, 'pricing' => ['price_details' => ['price' => 'price_lxp_p']],
        'period' => ['start' => $end2, 'end' => $end2 + 30 * 86400]]]]]);
    $row = row("SELECT * FROM subscriptions WHERE stripe_invoice_id = 'in_lxp9d'");
    check("Stripe's newer API, which keeps the subscription and the price elsewhere on an invoice, is read too", $row && (int) $row['user_id'] === $m9
        && (int) $row['plan_id'] === $plus, json_encode($row));

    idp('/_control/stripe/set', ['decline' => true]);
    $p = $b9->get("$APP/subscription");
    $r = $b9->post("$APP/subscription/change", ['_csrf' => Browser::csrf($p['body']), 'plan_id' => $monthly]);
    check("a switch whose payment fails changes nothing, and says how to finish it", (int) $userRow($m9)['plan_id'] === $plus
        && body_has($r, "The payment didn't go through, so your plan hasn't changed.") && body_has($r, 'https://invoice.stripe.test/i/') && body_has($r, 'Pay on Stripe'));
    idp('/_control/stripe/set', ['decline' => false]);
    $p = $b9->get("$APP/subscription");
    check("moving to the plan they're on is refused", body_has($b9->post("$APP/subscription/change", ['_csrf' => Browser::csrf($p['body']), 'plan_id' => $plus]), "You're already on LX Plans Plus."));

    $lb = $logged('plan.changed');
    $stripe('customer.subscription.updated', ['id' => 'sub_lxp9', 'object' => 'subscription', 'status' => 'active', 'cancel_at_period_end' => false,
        'items' => ['data' => [['id' => 'si_lxp9', 'price' => ['id' => 'price_lxp_m']]]]]);
    check("moved in Stripe's billing page: the plan follows, and the log says Stripe did it", (int) $userRow($m9)['plan_id'] === $monthly
        && $logged('plan.changed') === $lb + 1 && str_contains((string) row("SELECT detail FROM admin_log WHERE action = 'plan.changed' ORDER BY id DESC LIMIT 1")['detail'], '"by":"Stripe"'));
    q("UPDATE users SET plan_id = ? WHERE id = ?", [$plus, $m9]);
    $stripe('invoice.paid', ['id' => 'in_lxp9e', 'object' => 'invoice', 'billing_reason' => 'subscription_update', 'subscription' => 'sub_lxp9', 'customer' => 'cus_lxp9',
        'amount_paid' => 0, 'currency' => 'usd', 'lines' => ['data' => [['amount' => -2600, 'price' => ['id' => 'price_lxp_p']], ['amount' => 1300, 'price' => ['id' => 'price_lxp_m']]]]]);
    check('a cheaper plan with nothing charged records no payment, and the plan follows', !row("SELECT id FROM subscriptions WHERE stripe_invoice_id = 'in_lxp9e'")
        && (int) $userRow($m9)['plan_id'] === $monthly);

    unlink("$ROOT/payments/ExampleGateway.php");
    $emails = ['plansadmin@example.test', 'plans8m1@example.test', 'plans8m2@example.test', 'plans8m3@example.test'];
    foreach (range(1, 9) as $i) {
        $emails[] = "plans$i@example.test";
    }
    $ids = array_map('intval', array_column(q("SELECT id FROM users WHERE email IN ('" . implode("','", $emails) . "')")->fetchAll(PDO::FETCH_ASSOC), 'id'));
    if ($ids) {
        q("DELETE FROM invoices WHERE user_id IN (" . implode(',', $ids) . ")");
        q("DELETE FROM subscriptions WHERE user_id IN (" . implode(',', $ids) . ")");
        q("DELETE FROM api_keys WHERE user_id IN (" . implode(',', $ids) . ")");
    }
    q("DELETE FROM users WHERE email IN ('" . implode("','", $emails) . "')");
    q("DELETE FROM coupon_redemptions WHERE coupon_id IN (SELECT id FROM coupons WHERE code = 'LXPTEN')");
    q("DELETE FROM coupons WHERE code = 'LXPTEN'");
    q("DELETE FROM subscription_plans WHERE name LIKE 'LX Plans %'");
    foreach ($keepPl as $k => $v) {
        if ($v === null) {
            q("DELETE FROM settings WHERE `key` = ?", [$k]);
        } else {
            set_setting($k, $v);
        }
    }
    fresh_limits();
}

if (in_array('backups', $GROUPS, true)) {
    require_once __DIR__ . '/../services/Webhooks.php';
    require_once __DIR__ . '/../services/Backups.php';
    require_once __DIR__ . '/../services/Offsite.php';
    $BK = ROOT_PATH . '/backups';
    $bkKeys = ['backup_offsite', 'backup_s3_endpoint', 'backup_s3_region', 'backup_s3_bucket', 'backup_s3_folder', 'backup_s3_access_key', 'backup_s3_secret',
        'backup_sftp_host', 'backup_sftp_port', 'backup_sftp_user', 'backup_sftp_password', 'backup_sftp_private_key', 'backup_sftp_fingerprint', 'backup_sftp_folder',
        'backup_encrypt_password', 'backup_offsite_db_keep', 'backup_offsite_files_keep', 'backup_db_keep', 'webhooks_enabled', 'webhook_url', 'webhook_events', 'lx_restore_probe'];
    $bkWas = [];
    foreach ($bkKeys as $k) {
        $bkWas[$k] = setting_fresh($k);
    }
    // Start with no offsite copies, whatever an earlier run left
    set_setting('backup_offsite', '');
    set_setting('backup_encrypt_password', '');
    @unlink("$BK/.offsite.json");
    foreach (array_merge(glob("$BK/db/from_my_laptop*.sql") ?: [], glob("$BK/db/sealed*.sql") ?: [], glob("$BK/db/lx_*.sql") ?: []) as $f) {
        unlink($f); // files only these checks make
    }
    $bkLocalBefore = array_map('basename', glob("$BK/db/*.sql") ?: []);
    // The message the page shows, for a failed check
    $said = fn($r) => preg_match_all('#<div class="alert alert-(?:success|error)">(.*?)</div>#s', $r['body'], $m)
        ? trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags(implode(' | ', $m[1])), ENT_QUOTES))) : '(no message, status ' . $r['status'] . ')';
    $forget = function () {
        $c = &settings_cache();
        $c = [];
    };
    $newest = function () use ($BK) {
        $f = glob("$BK/db/*.sql") ?: [];
        usort($f, fn($a, $b) => filemtime($b) <=> filemtime($a) ?: strcmp($b, $a));
        return $f ? basename($f[0]) : null;
    };
    $runDb = function (Browser $b) use ($APP) {
        $page = $b->get("$APP/admin/backups");
        sleep(1); // backups are named to the second
        return $b->post("$APP/admin/backups/run", ['_csrf' => Browser::csrf($page['body']), 'type' => 'db']);
    };

    section("backups: S3 requests signed exactly as AWS's own examples");
    $sec = 'wJalrXUtnFEMI/K7MDENG/bPxRfiCYEXAMPLEKEY';
    $e = hash('sha256', '');
    $d = '20130524T000000Z';
    $h = 'examplebucket.s3.amazonaws.com';
    check('GET Object (with a Range header)', Offsite::sign('GET', '/test.txt', [], ['host' => $h, 'range' => 'bytes=0-9', 'x-amz-content-sha256' => $e, 'x-amz-date' => $d], $e, 'us-east-1', $sec, $d)['signature']
        === 'f0e8bdb87c964420e857bd35b5d6ed310bd44f0170aba48dd91039c6036bdb41');
    $p = hash('sha256', 'Welcome to Amazon S3.');
    check('PUT Object (a key with a $ in it, and a payload)', Offsite::sign('PUT', '/test%24file.text', [], ['date' => 'Fri, 24 May 2013 00:00:00 GMT', 'host' => $h, 'x-amz-date' => $d, 'x-amz-storage-class' => 'REDUCED_REDUNDANCY', 'x-amz-content-sha256' => $p], $p, 'us-east-1', $sec, $d)['signature']
        === '98ad721746da40c64f1a55b78f14c238d841ea1380cd77a1b5971af0ece108bd');
    check('GET Bucket Lifecycle (a query with no value)', Offsite::sign('GET', '/', ['lifecycle' => ''], ['host' => $h, 'x-amz-content-sha256' => $e, 'x-amz-date' => $d], $e, 'us-east-1', $sec, $d)['signature']
        === 'fea454ca298b7da1c68078a5d1bdbfbbe0d65c699e0f91ac7a200a0136783543');
    check('Get Bucket (List Objects, the query sorted)', Offsite::sign('GET', '/', ['prefix' => 'J', 'max-keys' => '2'], ['host' => $h, 'x-amz-content-sha256' => $e, 'x-amz-date' => $d], $e, 'us-east-1', $sec, $d)['signature']
        === '34b48302e7b5fa45bde8084f4b7868a86f0a534bc59db6670ed5711ef69dc6f7');

    section('backups: sealed copies');
    $plainF = tempnam(sys_get_temp_dir(), 'lxbk');
    file_put_contents($plainF, random_bytes(2621440) . "the end\n"); // 2.5 MiB: three chunks
    $sealedF = $plainF . '.enc';
    $openF = $plainF . '.open';
    Backups::seal($plainF, $sealedF, 'a long test passphrase');
    Backups::open($sealedF, $openF, 'a long test passphrase');
    check('a sealed copy opens to the same bytes', hash_file('sha256', $openF) === hash_file('sha256', $plainF) && Backups::isSealed($sealedF) && !Backups::isSealed($plainF));
    check('and hides them (none of it reads the same)', strpos((string) file_get_contents($sealedF), 'the end') === false);
    $try = function ($file, $pass) use ($openF) {
        @unlink($openF);
        try {
            Backups::open($file, $openF, $pass);
            return 'opened';
        } catch (Throwable $ex) {
            return $ex->getMessage() . (is_file($openF) ? ' (left a file)' : '');
        }
    };
    check('the wrong passphrase is told plainly', $try($sealedF, 'not the passphrase') === "The passphrase doesn't open this copy.");
    $bad = (string) file_get_contents($sealedF);
    $bad[1600000] = chr(ord($bad[1600000]) ^ 1);
    file_put_contents($sealedF . '.x', $bad);
    check('one changed byte in the middle and it does not open (nothing half-opened is left)', $try($sealedF . '.x', 'a long test passphrase') === 'This copy was changed or is damaged.');
    $whole = (string) file_get_contents($sealedF);
    $hd = 26;            // "LXBACKUP1\n" and the salt
    $ck = 33 + 1048576;  // a whole chunk: length, last flag, nonce, tag, 1 MiB sealed
    file_put_contents($sealedF . '.x', substr($whole, 0, $hd + $ck));
    check('nor a copy cut short, even at the end of a chunk', str_contains($try($sealedF . '.x', 'a long test passphrase'), 'cut short'));
    file_put_contents($sealedF . '.x', substr($whole, 0, $hd) . substr($whole, $hd + $ck, $ck) . substr($whole, $hd, $ck) . substr($whole, $hd + 2 * $ck));
    check('nor one with its chunks put back in another order', $try($sealedF . '.x', 'a long test passphrase') !== 'opened');
    file_put_contents($sealedF . '.x', $whole . 'more');
    check('nor one with something added at the end', $try($sealedF . '.x', 'a long test passphrase') === 'This copy was changed or is damaged.');
    foreach ([$plainF, $sealedF, $sealedF . '.x', $openF] as $f) {
        @unlink($f);
    }

    section('backups: restoring the database');
    fresh_limits();
    $bka = make_user('bk-admin@example.test', ['name' => 'Backup Admin', 'role' => 'Admin']);
    make_user('bk-before@example.test', ['name' => 'Before Restore']);
    set_setting('lx_restore_probe', 'before');
    $b = new Browser();
    login($b, 'bk-admin@example.test', 'correct horse battery');
    $r = $runDb($b);
    $F = $newest();
    check('"Back up database now" makes one', body_has($r, 'Database backup completed successfully.') && $F !== null && !in_array($F, $bkLocalBefore, true), $said($r));
    check('the list offers to restore it', body_has($r, 'admin/backups/restore?file=' . urlencode($F)));
    q("DELETE FROM users WHERE email = 'bk-before@example.test'");
    make_user('bk-after@example.test', ['name' => 'After Backup']);
    set_setting('lx_restore_probe', 'after');
    $form = $b->get("$APP/admin/backups/restore?file=" . urlencode($F));
    check('Restore asks first, saying what it does', body_has($form, 'Restore this backup?') && body_has($form, $F) && body_has($form, 'a copy of the database as it is now') && body_has($form, 'name="password"'));
    $r = $b->post("$APP/admin/backups/restore", ['_csrf' => Browser::csrf($form['body']), 'file' => $F, 'password' => 'correct horse battery', 'confirm' => 'yes']);
    check('it wants RESTORE typed', body_has($r, 'Type RESTORE to confirm.') && setting_fresh('lx_restore_probe') === 'after');
    $r = $b->post("$APP/admin/backups/restore", ['_csrf' => Browser::csrf($r['body']), 'file' => $F, 'password' => 'not my password', 'confirm' => 'RESTORE']);
    check('and the admin\'s password', body_has($r, "That isn't your password.") && setting_fresh('lx_restore_probe') === 'after');
    $beforeCopies = glob("$BK/db/*_before-restore_*.sql") ?: [];
    $r = $b->post("$APP/admin/backups/restore", ['_csrf' => Browser::csrf($r['body']), 'file' => $F, 'password' => 'correct horse battery', 'confirm' => 'restore']);
    $safety = array_values(array_diff(glob("$BK/db/*_before-restore_*.sql") ?: [], $beforeCopies));
    check('then the database is back as it was', body_has($r, 'Restored ' . $F . '.') && setting_fresh('lx_restore_probe') === 'before'
        && row("SELECT id FROM users WHERE email = 'bk-before@example.test'") && !row("SELECT id FROM users WHERE email = 'bk-after@example.test'"));
    check('with a copy of it as it was just before, named in the message', count($safety) === 1 && body_has($r, basename($safety[0] ?? 'none')));
    check('the admin stays signed in, on the Backups page', path_of($r) === '/admin/backups');
    check('and it is in the activity log', (bool) row("SELECT id FROM admin_log WHERE action = 'backup.restored' AND target_label = ?", [$F]));
    $S1 = basename($safety[0] ?? 'none');
    $form = $b->get("$APP/admin/backups/restore?file=" . urlencode($S1));
    $r = $b->post("$APP/admin/backups/restore", ['_csrf' => Browser::csrf($form['body']), 'file' => $S1, 'password' => 'correct horse battery', 'confirm' => 'RESTORE']);
    check('restoring that copy undoes it', body_has($r, 'Restored ' . $S1) && setting_fresh('lx_restore_probe') === 'after' && row("SELECT id FROM users WHERE email = 'bk-after@example.test'"));

    // An older backup: one migration it hasn't had yet (mysqldump's rows, or the PHP dump's)
    fresh_limits();
    $old = (string) file_get_contents("$BK/db/$F");
    $last = basename(max(glob(ROOT_PATH . '/database/migrations/*.php')), '.php');
    $lq = preg_quote($last, '/');
    $older = preg_replace("/,?\\s*\\(\\d+,'$lq',\\d+,'[^']*'\\)/", '', $old, 1, $cut);
    if (!$cut) {
        $older = preg_replace("/^INSERT INTO `migrations` \\([^)]*\\) VALUES \\('\\d+', '$lq',[^\\n]*\\n/m", '', $old, 1, $cut);
    }
    file_put_contents("$BK/db/lx_older_backup.sql", $older);
    $form = $b->get("$APP/admin/backups/restore?file=lx_older_backup.sql");
    $r = $b->post("$APP/admin/backups/restore", ['_csrf' => Browser::csrf($form['body']), 'file' => 'lx_older_backup.sql', 'password' => 'correct horse battery', 'confirm' => 'RESTORE']);
    check('an older backup gets the database changes made since', $cut === 1 && body_has($r, '1 newer database change was applied on top.') && row("SELECT id FROM migrations WHERE migration = ?", [$last]));

    // A backup that breaks half-way: the database is put back as it was
    file_put_contents("$BK/db/lx_broken_backup.sql", "CREATE TABLE `users` (id INT);\nCREATE TABLE `settings` (id INT);\nTHIS IS NOT SQL;\n");
    $users = (int) q("SELECT COUNT(*) FROM users")->fetchColumn();
    $form = $b->get("$APP/admin/backups/restore?file=lx_broken_backup.sql");
    $r = $b->post("$APP/admin/backups/restore", ['_csrf' => Browser::csrf($form['body']), 'file' => 'lx_broken_backup.sql', 'password' => 'correct horse battery', 'confirm' => 'RESTORE']);
    check('a backup that fails half-way changes nothing', body_has($r, 'could not be read in, so nothing changed') && (int) q("SELECT COUNT(*) FROM users")->fetchColumn() === $users && setting_fresh('lx_restore_probe') === 'before');
    file_put_contents("$BK/db/lx_not_ours.sql", "CREATE TABLE `cats` (id INT);\n");
    $form = $b->get("$APP/admin/backups/restore?file=lx_not_ours.sql");
    check("a file that isn't a LaunchX backup can't be restored", body_has($form, "doesn't look like a database backup of a LaunchX site") && !body_has($form, 'name="confirm"'));
    check('a path out of the backups folder is not found', $b->request('GET', "$APP/admin/backups/restore?file=" . urlencode('../../config.php'))['status'] === 404
        && $b->request('GET', "$APP/admin/backups/restore?file=" . urlencode('../files/x.sql'))['status'] === 404);
    make_user('bk-member@example.test', ['name' => 'Backup Member']);
    $u = new Browser();
    login($u, 'bk-member@example.test', 'correct horse battery');
    check('a member gets 403 there, and a guest the sign-in page', $u->request('GET', "$APP/admin/backups/restore?file=" . urlencode($F))['status'] === 403
        && path_of((new Browser())->get("$APP/admin/backups/restore?file=" . urlencode($F))) === '/login');
    fresh_limits();
    for ($i = 0; $i < 5; $i++) {
        $r = $b->post("$APP/admin/backups/restore", ['_csrf' => Browser::csrf($b->get("$APP/admin/backups/restore?file=" . urlencode($F))['body']), 'file' => $F, 'password' => 'guess ' . $i, 'confirm' => 'RESTORE']);
    }
    $r = $b->post("$APP/admin/backups/restore", ['_csrf' => Browser::csrf($r['body']), 'file' => $F, 'password' => 'correct horse battery', 'confirm' => 'RESTORE']);
    check('passwords can be tried five times in 15 minutes', body_has($r, 'Too many tries.'));
    fresh_limits();

    section('backups: uploading one');
    // A small one (the test database's own backup can be bigger than PHP's default upload limit)
    $mini = sys_get_temp_dir() . '/lx-mini.sql';
    file_put_contents($mini, "-- A LaunchX backup, cut down\nCREATE TABLE `users` (id INT);\nCREATE TABLE `settings` (`key` VARCHAR(100), `value` TEXT);\nINSERT INTO `settings` VALUES ('app_name','Mini');\n");
    $page = $b->get("$APP/admin/backups");
    check('the Database backups card takes an upload', body_has($page, 'action="' . url('admin/backups/upload') . '"') || body_has($page, 'admin/backups/upload'));
    $r = $b->post("$APP/admin/backups/upload", ['_csrf' => Browser::csrf($page['body']), 'backup' => new CURLFile($mini, 'application/sql', 'from my laptop.sql')]);
    check('a .sql backup from the computer is added, with a safe name', body_has($r, 'Added from_my_laptop.sql') && is_file("$BK/db/from_my_laptop.sql") && hash_file('sha256', "$BK/db/from_my_laptop.sql") === hash_file('sha256', $mini), $said($r));
    $r = $b->post("$APP/admin/backups/upload", ['_csrf' => Browser::csrf($r['body']), 'backup' => new CURLFile($mini, 'application/sql', 'from my laptop.sql')]);
    check('the same name again is kept apart, not written over', body_has($r, 'Added from_my_laptop_2.sql') && is_file("$BK/db/from_my_laptop_2.sql"), $said($r));
    Backups::seal($mini, sys_get_temp_dir() . '/lx-up.sql.enc', 'upload passphrase 1');
    $r = $b->post("$APP/admin/backups/upload", ['_csrf' => Browser::csrf($r['body']), 'backup' => new CURLFile(sys_get_temp_dir() . '/lx-up.sql.enc', 'application/octet-stream', 'sealed.sql.enc'), 'passphrase' => 'wrong passphrase']);
    check('a sealed one needs its passphrase', body_has($r, "The passphrase doesn't open this copy.") && !is_file("$BK/db/sealed.sql") && !glob("$BK/db/.upload-*"), $said($r));
    $r = $b->post("$APP/admin/backups/upload", ['_csrf' => Browser::csrf($r['body']), 'backup' => new CURLFile(sys_get_temp_dir() . '/lx-up.sql.enc', 'application/octet-stream', 'sealed.sql.enc'), 'passphrase' => 'upload passphrase 1']);
    check('and is opened with it', body_has($r, 'Added sealed.sql') && hash_file('sha256', "$BK/db/sealed.sql") === hash_file('sha256', $mini), $said($r));
    @unlink($mini);
    $r = $b->post("$APP/admin/backups/upload", ['_csrf' => Browser::csrf($r['body']), 'backup' => new CURLFile("$BK/db/lx_not_ours.sql", 'application/sql', 'cats.sql')]);
    check("a .sql that isn't a LaunchX backup is refused", body_has($r, "doesn't look like a database backup") && !is_file("$BK/db/cats.sql"));
    $r = $b->post("$APP/admin/backups/upload", ['_csrf' => Browser::csrf($r['body']), 'backup' => new CURLFile(ROOT_PATH . '/config.example.php', 'text/plain', 'config.php')]);
    check('and so is any other kind of file', body_has($r, 'Upload a database backup') && !glob("$BK/db/config*"));
    @unlink(sys_get_temp_dir() . '/lx-up.sql.enc');

    section('backups: offsite copies on S3-compatible storage');
    idp('/_control/s3', ['key' => 'AKIDLXTEST', 'secret' => 'lx/test+secret', 'region' => 'eu-test-1', 'bucket' => 'lx-backups', 'page' => 2]);
    set_setting('webhooks_enabled', '1');
    set_setting('webhook_url', "$IDP/hooks");
    set_setting('webhook_events', 'backup.failed');
    set_setting('backup_encrypt_password', '');
    $s3form = ['backup_offsite' => 's3', 'backup_s3_endpoint' => "$IDP/s3", 'backup_s3_region' => 'eu-test-1', 'backup_s3_bucket' => 'lx-backups', 'backup_s3_folder' => 'site one',
        'backup_s3_access_key' => 'AKIDLXTEST', 'backup_s3_secret' => 'lx/test+secret', 'backup_offsite_db_keep' => '30', 'backup_offsite_files_keep' => '8', 'then' => 'test'];
    $offsite = function (array $fields) use ($b, $APP) {
        $page = $b->get("$APP/admin/backups");
        return $b->post("$APP/admin/backups/offsite", ['_csrf' => Browser::csrf($page['body'])] + $fields);
    };
    $r = $offsite($s3form);
    $reqs = idp('/_control/s3')['requests'] ?? [];
    check('"Save and test" sends a file, lists it, reads it back and deletes it', body_has($r, 'Saved, and it works: a test file was sent to the bucket lx-backups on 127.0.0.1')
        && implode(',', array_column($reqs, 'method')) === 'PUT,GET,GET,DELETE' && !(idp('/_control/s3')['objects'] ?? [1]));
    check('every request was signed, and the folder is in the key', str_starts_with($reqs[0]['key'] ?? '', 'site one/db/launchx-check-'));
    check('the secret is saved but never shown again, nor logged', setting_fresh('backup_s3_secret') === 'lx/test+secret' && !body_has($b->get("$APP/admin/backups"), 'lx/test+secret')
        && !str_contains((string) (row("SELECT detail FROM admin_log WHERE target_label = 'offsite copies' ORDER BY id DESC LIMIT 1")['detail'] ?? 'lx/test+secret'), 'lx/test+secret'));
    $r = $offsite(['backup_s3_secret' => 'not the secret'] + $s3form);
    check('a wrong secret is told plainly', body_has($r, "Saved, but the test failed. Sending a test file failed: The secret access key isn't the one for that access key ID."));
    $r = $offsite(['backup_s3_region' => 'us-east-1'] + $s3form);
    check('so is a wrong region', body_has($r, 'The region is wrong for this bucket'));
    $r = $offsite(['backup_s3_bucket' => 'someone-elses'] + $s3form);
    check('and a bucket that is not there', body_has($r, "There's no bucket with that name there."));
    $r = $offsite(['backup_s3_endpoint' => 'http://storage.example.com'] + $s3form);
    check('an endpoint without https is refused and not saved', body_has($r, 'The endpoint must be an https:// address') && setting_fresh('backup_s3_endpoint') === "$IDP/s3");
    $r = $offsite(['backup_encrypt_password' => 'too short'] + $s3form);
    check('so is a passphrase shorter than 12 characters', body_has($r, 'at least 12 characters') && setting_fresh('backup_encrypt_password') === '');
    $r = $offsite(['then' => 'save'] + $s3form);
    $r = $runDb($b);
    $F2 = $newest();
    $objs = idp('/_control/s3')['objects'] ?? [];
    check('each backup now sends a copy, and says so', body_has($r, 'Database backup completed successfully. A copy was sent to the bucket lx-backups on 127.0.0.1.')
        && isset($objs["site one/db/$F2"]) && $objs["site one/db/$F2"]['size'] === filesize("$BK/db/$F2"));
    check('the page shows the last copy', body_has($b->get("$APP/admin/backups"), 'copy sent'));
    $r = $offsite(['then' => 'save'] + ['backup_encrypt_password' => 'seal these copies please'] + $s3form);
    $r = $runDb($b);
    $F3 = $newest();
    $sealedCopy = sys_get_temp_dir() . "/lx-fake-s3/lx-backups/site one/db/$F3.enc";
    check('with a passphrase, the copy is sealed before it leaves', is_file($sealedCopy) && Backups::isSealed($sealedCopy) && !isset((idp('/_control/s3')['objects'] ?? [])["site one/db/$F3"]));
    Backups::open($sealedCopy, sys_get_temp_dir() . '/lx-check.sql', 'seal these copies please');
    check('and opens to the same backup', hash_file('sha256', sys_get_temp_dir() . '/lx-check.sql') === hash_file('sha256', "$BK/db/$F3"));
    @unlink(sys_get_temp_dir() . '/lx-check.sql');
    $r = $offsite(['then' => 'save'] + ['backup_offsite_db_keep' => '2'] + $s3form);
    $runDb($b);
    $dbObjs = array_filter(array_keys(idp('/_control/s3')['objects'] ?? []), fn($k) => str_starts_with($k, 'site one/db/'));
    $lists = array_filter(idp('/_control/s3')['requests'] ?? [], fn($q) => $q['method'] === 'GET' && in_array('continuation-token', $q['query'], true));
    check('only the newest copies are kept there (over pages of the list)', count($dbObjs) === 2 && !in_array("site one/db/$F2", $dbObjs, true) && $lists);
    $page = $b->get("$APP/admin/backups?remote=1");
    check('"See the copies there" lists them, sealed ones marked', body_has($page, 'Copies on the bucket lx-backups') && body_has($page, "$F3.enc") && body_has($page, 'sealed') && body_has($page, 'On this server'));
    unlink("$BK/db/$F3");
    $page = $b->get("$APP/admin/backups?remote=1");
    $r = $b->post("$APP/admin/backups/fetch", ['_csrf' => Browser::csrf($page['body']), 'type' => 'db', 'name' => "$F3.enc"]);
    check('a copy can be brought back, opened with the saved passphrase', body_has($r, "Brought back $F3 from the bucket lx-backups") && is_file("$BK/db/$F3")
        && Backups::looksLikeOurs("$BK/db/$F3") && body_has($r, 'admin/backups/restore?file=' . urlencode($F3)));
    unlink("$BK/db/$F3");
    $r = $offsite(['then' => 'save'] + ['forget_backup_encrypt_password' => '1'] + $s3form);
    $page = $b->get("$APP/admin/backups?remote=1");
    check('without it saved, the page asks for it', setting_fresh('backup_encrypt_password') === '' && body_has($page, 'name="passphrase"'));
    $r = $b->post("$APP/admin/backups/fetch", ['_csrf' => Browser::csrf($page['body']), 'type' => 'db', 'name' => "$F3.enc", 'passphrase' => 'a wrong passphrase']);
    check('a wrong one brings nothing back', body_has($r, "The passphrase doesn't open this copy.") && !is_file("$BK/db/$F3"));
    $r = $b->post("$APP/admin/backups/fetch", ['_csrf' => Browser::csrf($r['body']), 'type' => 'db', 'name' => "$F3.enc", 'passphrase' => 'seal these copies please']);
    check('the right one does', body_has($r, "Brought back $F3") && is_file("$BK/db/$F3"));
    $r = $b->post("$APP/admin/backups/fetch", ['_csrf' => Browser::csrf($r['body']), 'type' => 'db', 'name' => '../../config.php']);
    check("a name that isn't a backup's is refused", body_has($r, "That isn't a backup's name."));
    idp('/_control/s3/set', ['fail' => ['PUT']]);
    q("DELETE FROM webhook_deliveries WHERE event = 'backup.failed'");
    $r = $runDb($b);
    check('when the storage fails, the backup is kept and the page says what failed', body_has($r, 'Database backup completed, but its copy to the bucket lx-backups on 127.0.0.1 failed: The storage answered 500 InternalError')
        && body_has($b->get("$APP/admin/backups"), 'the last copy failed'));
    $hook = row("SELECT payload FROM webhook_deliveries WHERE event = 'backup.failed' ORDER BY id DESC LIMIT 1");
    $hd = json_decode((string) ($hook['payload'] ?? ''), true)['data'] ?? [];
    check('and the backup.failed webhook tells your server', ($hd['kind'] ?? '') === 'db' && ($hd['step'] ?? '') === 'Offsite copy' && str_contains((string) ($hd['error'] ?? ''), 'InternalError'));
    idp('/_control/s3/set', ['fail' => []]);

    // Big files go in parts (made small here to try it)
    $forget();
    Offsite::$multipartOver = 1000;
    Offsite::$partSize = 400;
    $big = "$BK/db/lx_multipart_check.sql";
    file_put_contents($big, random_bytes(2500));
    idp('/_control/s3', ['key' => 'AKIDLXTEST', 'secret' => 'lx/test+secret', 'region' => 'eu-test-1', 'bucket' => 'lx-backups', 'page' => 2]);
    Offsite::send($big, 'db');
    $reqs = idp('/_control/s3')['requests'] ?? [];
    $parts = array_filter($reqs, fn($q) => $q['method'] === 'PUT' && in_array('partNumber', $q['query'], true));
    check('a big file goes in parts, put back together exactly', count($parts) === 7 && hash_file('sha256', sys_get_temp_dir() . '/lx-fake-s3/lx-backups/site one/db/lx_multipart_check.sql') === hash_file('sha256', $big));
    idp('/_control/s3/set', ['fail' => ['PUT']]);
    try {
        Offsite::send($big, 'db');
        $threw = false;
    } catch (Throwable $ex) {
        $threw = true;
    }
    $last = array_slice(idp('/_control/s3')['requests'] ?? [], -1)[0] ?? [];
    check('and when a part fails, the upload is thrown away', $threw && $last['method'] === 'DELETE' && in_array('uploadId', $last['query'], true) && !glob(sys_get_temp_dir() . '/lx-fake-s3/.uploads/*', GLOB_ONLYDIR));
    idp('/_control/s3/set', ['fail' => []]);
    Offsite::$multipartOver = 67108864;
    Offsite::$partSize = 16777216;
    unlink($big);

    $page = $b->get("$APP/admin/backups");
    $r = $b->post("$APP/admin/backups/run", ['_csrf' => Browser::csrf($page['body']), 'type' => 'files']);
    $zips = glob("$BK/files/*.zip") ?: [];
    usort($zips, fn($a, $b2) => filemtime($b2) <=> filemtime($a));
    $Z = $zips ? basename($zips[0]) : 'none';
    $zo = idp('/_control/s3')['objects'] ?? [];
    check('file backups send a copy too', body_has($r, 'Files backup completed successfully. A copy was sent to') && isset($zo["site one/files/$Z"]) && $zo["site one/files/$Z"]['size'] === filesize("$BK/files/$Z"));
    $za = new ZipArchive();
    $za->open("$BK/files/$Z");
    $hasBackups = false;
    for ($i = 0; $i < $za->numFiles; $i++) {
        $hasBackups = $hasBackups || str_starts_with((string) $za->getNameIndex($i), 'backups/');
    }
    check('and the backups folder is never inside one', !$hasBackups && $za->locateName('index.php') === false && $za->locateName('public/index.php') !== false);
    $za->close();
    @unlink("$BK/files/$Z");

    $lxSftp = getenv('LX_SFTP');
    if ($lxSftp) {
        section('backups: offsite copies on an SFTP server');
        [$sh, $sp] = explode(':', $lxSftp);
        $home = '/home/' . getenv('LX_SFTP_USER');
        exec('rm -rf ' . escapeshellarg("$home/lx-test"));
        $sfForm = ['backup_offsite' => 'sftp', 'backup_sftp_host' => $sh, 'backup_sftp_port' => $sp, 'backup_sftp_user' => getenv('LX_SFTP_USER'),
            'backup_sftp_password' => getenv('LX_SFTP_PASS'), 'backup_sftp_folder' => 'lx-test/site backups', 'backup_sftp_fingerprint' => getenv('LX_SFTP_FP'),
            'backup_offsite_db_keep' => '2', 'then' => 'test'];
        $r = $offsite($sfForm);
        check('"Save and test" works over SFTP with a password and the host key checked (a folder with a space in it)', body_has($r, 'Saved, and it works: a test file was sent to ' . getenv('LX_SFTP_USER') . '@' . $sh), $said($r));
        $r = $offsite(['backup_sftp_fingerprint' => 'SHA256:' . rtrim(base64_encode(hash('sha256', 'another server', true)), '=')] + $sfForm);
        check('a server whose host key is not the one pinned gets nothing', body_has($r, "doesn't match the fingerprint") && !glob("$home/lx-test/site backups/db/*"));
        $r = $offsite(['backup_sftp_password' => 'wrong password'] + $sfForm);
        check('a wrong password is told plainly', body_has($r, "The server didn't accept the user name with that password or key."));
        $r = $offsite(['backup_sftp_private_key' => '-----BEGIN OPENSSH PRIVATE KEY-----' . "\n" . 'b3BlbnNzaC1rZXktdjEAAAAACmFlczI1Ni1jdHIAAAAGYmNyeXB0ENCRYPTED' . "\n-----END OPENSSH PRIVATE KEY-----"] + $sfForm);
        check('a key with a passphrase is refused when saving', body_has($r, 'That key has a passphrase'));
        $sfKey = $sfForm;
        unset($sfKey['backup_sftp_password']);
        $r = $offsite(['forget_backup_sftp_password' => '1', 'backup_sftp_private_key' => (string) file_get_contents(getenv('LX_SFTP_KEY'))] + $sfKey);
        check('a private key works instead of the password', body_has($r, 'Saved, and it works') && setting_fresh('backup_sftp_password') === '' && setting_fresh('backup_sftp_private_key') !== '', $said($r));
        $offsite(['then' => 'save'] + ['backup_encrypt_password' => 'seal these copies please'] + $sfKey);
        $runDb($b);
        $G1 = $newest();
        $r = $runDb($b);
        $G2 = $newest();
        $remoteFiles = array_map('basename', glob("$home/lx-test/site backups/db/*") ?: []);
        sort($remoteFiles);
        check('each backup sends a sealed copy, completed before it is listed', body_has($r, 'A copy was sent to ' . getenv('LX_SFTP_USER') . '@' . $sh) && in_array("$G2.enc", $remoteFiles, true)
            && Backups::isSealed("$home/lx-test/site backups/db/$G2.enc") && !preg_grep('/\.part$/', $remoteFiles), $said($r) . ' / ' . implode(',', $remoteFiles));
        $runDb($b);
        $G3 = $newest();
        $remoteFiles = array_map('basename', glob("$home/lx-test/site backups/db/*") ?: []);
        check('only the newest are kept there', count($remoteFiles) === 2 && !in_array("$G1.enc", $remoteFiles, true) && in_array("$G3.enc", $remoteFiles, true), implode(',', $remoteFiles));
        $page = $b->get("$APP/admin/backups?remote=1");
        check('the copies there are listed', body_has($page, 'Copies on ' . getenv('LX_SFTP_USER') . '@' . $sh) && body_has($page, "$G3.enc"), $said($page));
        unlink("$BK/db/$G3");
        $r = $b->post("$APP/admin/backups/fetch", ['_csrf' => Browser::csrf($page['body']), 'type' => 'db', 'name' => "$G3.enc"]);
        check('and brought back', body_has($r, "Brought back $G3") && Backups::looksLikeOurs("$BK/db/$G3"), $said($r));
        exec('rm -rf ' . escapeshellarg("$home/lx-test"));
    } else {
        echo "  (SFTP checks skipped: set LX_SFTP=host:port, LX_SFTP_USER, LX_SFTP_PASS, LX_SFTP_KEY and LX_SFTP_FP to run them)\n";
    }

    // Put it all back
    foreach ($bkWas as $k => $v) {
        if ($v === null) {
            q("DELETE FROM settings WHERE `key` = ?", [$k]);
        } else {
            set_setting($k, $v);
        }
    }
    foreach (glob("$BK/db/*.sql") ?: [] as $f) {
        if (!in_array(basename($f), $bkLocalBefore, true)) {
            unlink($f);
        }
    }
    @unlink("$BK/.offsite.json");
    q("DELETE FROM users WHERE email LIKE 'bk-%@example.test'");
    q("DELETE FROM webhook_deliveries WHERE event = 'backup.failed'");
    idp('/_control/s3', ['key' => '', 'bucket' => '']);
}

function setting_fresh($k)
{
    return row("SELECT `value` FROM settings WHERE `key` = ?", [$k])['value'] ?? null;
}

echo "\n== $PASS passed, $FAIL failed\n";
if ($FAILED) {
    echo "Failed:\n - " . implode("\n - ", $FAILED) . "\n";
}
exit($FAIL ? 1 : 0);
