<?php

// The LaunchX release this copy is: raise it with each release (CHANGELOG.md)
if (!defined('LAUNCHX_VERSION')) {
    define('LAUNCHX_VERSION', '1.10.0');
}

function logSystemError($level, $message, $file = null, $line = null, $trace = null)
{
    if (function_exists('watcher_log')) {
        watcher_log($level, $message, $file, $line, $trace);
    } else {
        // Fallback if watcher is somehow missing
        error_log("logSystemError: $level - $message in $file:$line");
    }
}

// Settings read in this request (see settings_forget()).
function &settings_cache()
{
    static $cache = [];
    return $cache;
}

// Drop the settings read so far in this request, so the next setting() call reads the database.
function settings_forget()
{
    $cache = &settings_cache();
    $cache = [];
}

function setting($key, $default = null)
{
    $cache = &settings_cache();
    if (!array_key_exists($key, $cache)) {
        try {
            $stmt = db()->prepare("SELECT `value` FROM settings WHERE `key` = ?");
            $stmt->execute([$key]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($row) {
                $cache[$key] = $row['value'];
            } else {
                // Self-heal: persist the key with its default on first access so the
                // settings table is self-populating — new settings work even without a
                // seeder. Only scalar, non-null defaults are stored (value is TEXT NOT NULL);
                // null/array defaults are returned but not written.
                if (is_scalar($default)) {
                    try {
                        db()->prepare("INSERT IGNORE INTO settings (`key`, `value`) VALUES (?, ?)")
                            ->execute([$key, (string) $default]);
                    } catch (Exception $e) {
                        // ignore (read-only DB, race, or table missing) — still return default
                    }
                }
                $cache[$key] = $default;
            }
        } catch (Exception $e) {
            // Table might not exist yet, return default
            return $default;
        }
    }
    return $cache[$key];
}

// Store a setting (insert or update).
function setting_set($key, $value)
{
    db()->prepare("INSERT INTO settings (`key`, `value`) VALUES (?, ?) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)")
        ->execute([$key, (string) $value]);
    $cache = &settings_cache();
    $cache[$key] = (string) $value;
}

// One-request messages carried in the session (shown once by the layout, always escaped), so pages
// never print text taken from the address bar. $type is 'success' or 'error'.
function flash($type, $message)
{
    $_SESSION['flash_' . $type] = (string) $message;
}

// Redirect, with a message shown once on the next page. Messages never travel in the address bar,
// where a link from anyone could make the site say anything.
function redirect_with($url, $type, $message)
{
    flash($type, $message);
    redirect($url);
}

// Read and clear a flash message, for pages that show it in their own place (sign-in, profile).
function flash_take($type)
{
    $message = $_SESSION['flash_' . $type] ?? null;
    unset($_SESSION['flash_' . $type]);
    return $message;
}

// Extract the bare facebook-domain-verification token from user input that may be the raw token
// OR the full `<meta name="facebook-domain-verification" content="token" />` tag pasted from Facebook.
function fb_domain_verification_token($raw): string
{
    $raw = trim((string) $raw);
    if ($raw === '') {
        return '';
    }
    // Pull the value out of a content="..." / content='...' attribute if a full tag was pasted.
    if (preg_match('/content\s*=\s*["\']([^"\']+)["\']/i', $raw, $m)) {
        return trim($m[1]);
    }
    // Pasted a tag without quotes, or stray markup — strip it down.
    if (strpos($raw, '<') !== false) {
        return trim(strip_tags($raw));
    }
    return $raw;
}

// Format a money amount. By default it renders in the CURRENT context's currency
// (the logged-in user's currency if any, else the global default). Pass a currency
// code string or an ['symbol'=>,'position'=>] array to force a specific currency.
function format_currency($amount, $currency = null)
{
    if (is_array($currency)) {
        $symbol = $currency['symbol'] ?? global_currency()['symbol'];
        $position = $currency['position'] ?? global_currency()['position'];
    } elseif (is_string($currency) && $currency !== '') {
        $meta = currency_meta($currency);
        $symbol = $meta['symbol'];
        $position = $meta['position'];
    } else {
        $cur = current_currency();
        $symbol = $cur['symbol'];
        $position = $cur['position'];
    }
    $code = is_string($currency) && $currency !== '' ? $currency : (is_array($currency) ? ($currency['code'] ?? '') : ($cur['code'] ?? ''));
    $formatted = number_format((float) $amount, currency_decimals($code ?: global_currency()['code']));

    return currency_join($symbol, $formatted, $position);
}

// An amount and its symbol, written the usual way: "$10", "€10", "A$10" (a symbol ending in a sign
// sits right against the number), "RM 10", "CHF 10" (one ending in a letter gets a space), "10 kr".
function currency_join($symbol, $formatted, $position = 'prefix')
{
    $symbol = (string) $symbol;
    if ($position === 'postfix') {
        return $formatted . ' ' . $symbol;
    }
    return $symbol . (preg_match('/\p{L}$/u', $symbol) ? ' ' : '') . $formatted;
}

// How many decimals a currency's amounts have (ISO 4217): 0 for JPY, KRW, VND and others, 3 for
// KWD, BHD, JOD, OMR, TND, IQD and LYD, 2 for the rest.
function currency_decimals($code): int
{
    $code = strtoupper(trim((string) $code));
    if (in_array($code, ['BIF', 'CLP', 'DJF', 'GNF', 'ISK', 'JPY', 'KMF', 'KRW', 'PYG', 'RWF', 'UGX', 'UYI', 'VND', 'VUV', 'XAF', 'XOF', 'XPF'], true)) {
        return 0;
    }
    if (in_array($code, ['BHD', 'IQD', 'JOD', 'KWD', 'LYD', 'OMR', 'TND'], true)) {
        return 3;
    }
    return 2;
}

// The smallest step of a currency, for a number input: 1 for JPY, 0.01 for USD, 0.001 for KWD.
function currency_step($code): string
{
    $dp = currency_decimals($code);
    return $dp === 0 ? '1' : '0.' . str_repeat('0', $dp - 1) . '1';
}

// An amount in a currency's minor units (cents): 49.90 USD is 4990, 5000 JPY is 5000, 1.5 KWD is 1500.
function money_to_minor($amount, $currency): int
{
    return (int) round(((float) $amount) * (10 ** currency_decimals($currency)));
}

// Whether a confirmed payment is exactly an order's amount, in the order's currency.
function money_matches($paidAmount, $paidCurrency, $orderAmount, $orderCurrency): bool
{
    if (!is_numeric($paidAmount) || !is_string($paidCurrency) || trim($paidCurrency) === '') {
        return false;
    }
    $paidCurrency = strtoupper(trim($paidCurrency));
    return $paidCurrency === strtoupper((string) $orderCurrency)
        && money_to_minor($paidAmount, $paidCurrency) === money_to_minor($orderAmount, $paidCurrency);
}

// === Multi-currency ======================================================
// The region->currency map is admin-managed JSON stored in settings 'currency_map'.
// Each entry: ['region'=>'en','code'=>'USD','symbol'=>'$','position'=>'prefix','enabled'=>1,'is_default'=>0]

function get_currency_map()
{
    static $map = null;
    if ($map !== null) {
        return $map;
    }
    $raw = setting('currency_map', '');
    $decoded = $raw ? json_decode($raw, true) : null;
    $map = is_array($decoded) ? array_values(array_filter($decoded, 'is_array')) : [];
    return $map;
}

// The site's global currency as a normalized currency entry (ultimate fallback).
function global_currency()
{
    return [
        'code' => strtoupper((string) setting('currency_code', 'USD')) ?: 'USD',
        'symbol' => (string) setting('currency_symbol', '$'),
        'position' => setting('currency_position', 'prefix') === 'postfix' ? 'postfix' : 'prefix',
    ];
}

function normalize_currency($c)
{
    return [
        'code' => strtoupper((string) ($c['code'] ?? global_currency()['code'])),
        'symbol' => (string) ($c['symbol'] ?? global_currency()['symbol']),
        'position' => (($c['position'] ?? 'prefix') === 'postfix') ? 'postfix' : 'prefix',
    ];
}

// The default currency entry: the map row flagged is_default, else first enabled, else global.
function default_currency()
{
    foreach (get_currency_map() as $c) {
        if (!empty($c['is_default']) && !empty($c['enabled'])) {
            return normalize_currency($c);
        }
    }
    foreach (get_currency_map() as $c) {
        if (!empty($c['enabled'])) {
            return normalize_currency($c);
        }
    }
    return global_currency();
}

// Resolve a registration region segment (e.g. 'en') to an enabled currency, else default.
function currency_for_region($region)
{
    $region = strtolower(trim((string) $region));
    if ($region !== '') {
        foreach (get_currency_map() as $c) {
            if (!empty($c['enabled']) && strtolower((string) ($c['region'] ?? '')) === $region) {
                return normalize_currency($c);
            }
        }
    }
    return default_currency();
}

// Display meta (symbol/position) for a currency code, from the map; falls back to global symbol/position.
function currency_meta($code)
{
    $code = strtoupper(trim((string) $code));
    if ($code !== '') {
        foreach (get_currency_map() as $c) {
            if (strtoupper((string) ($c['code'] ?? '')) === $code) {
                return normalize_currency($c);
            }
        }
    }
    $g = global_currency();
    if ($code === '' || $code === $g['code']) {
        return ['code' => $code ?: $g['code'], 'symbol' => $g['symbol'], 'position' => $g['position']];
    }
    // Not in the list: its usual symbol (or its code), so 30 euros never shows as "$30.00"
    $known = ['USD' => '$', 'EUR' => '€', 'GBP' => '£', 'JPY' => '¥', 'CNY' => '¥', 'INR' => '₹', 'MYR' => 'RM', 'SGD' => 'S$', 'AUD' => 'A$',
        'CAD' => 'C$', 'NZD' => 'NZ$', 'HKD' => 'HK$', 'TWD' => 'NT$', 'IDR' => 'Rp', 'THB' => '฿', 'PHP' => '₱', 'VND' => '₫', 'KRW' => '₩',
        'BRL' => 'R$', 'MXN' => 'MX$', 'ZAR' => 'R', 'TRY' => '₺', 'NGN' => '₦', 'ILS' => '₪', 'PKR' => 'Rs', 'BDT' => '৳', 'SEK' => 'kr',
        'NOK' => 'kr', 'DKK' => 'kr', 'PLN' => 'zł', 'CZK' => 'Kč'];
    return ['code' => $code, 'symbol' => $known[$code] ?? $code,
        'position' => in_array($code, ['SEK', 'NOK', 'DKK', 'PLN', 'CZK'], true) ? 'postfix' : 'prefix'];
}

// The currency to render for the current request: the logged-in user's, else global.
function current_currency()
{
    $u = function_exists('auth') ? auth() : null;
    if ($u && !empty($u['currency_code'])) {
        return [
            'code' => $u['currency_code'],
            'symbol' => !empty($u['currency_symbol']) ? $u['currency_symbol'] : global_currency()['symbol'],
            'position' => (($u['currency_position'] ?? 'prefix') === 'postfix') ? 'postfix' : 'prefix',
        ];
    }
    return global_currency();
}

// The current request's currency CODE (user's, else global).
function current_currency_code()
{
    return current_currency()['code'];
}

// A plan's price in the given currency code (explicit per-currency price, else legacy amount).
function plan_price($plan, $code = null)
{
    $code = strtoupper((string) ($code ?: current_currency_code()));
    if (!empty($plan['prices'])) {
        $prices = is_array($plan['prices']) ? $plan['prices'] : json_decode((string) $plan['prices'], true);
        if (is_array($prices)) {
            foreach ($prices as $k => $v) {
                if (strtoupper((string) $k) === $code && $v !== '' && $v !== null) {
                    return (float) $v;
                }
            }
        }
    }
    return (float) ($plan['amount'] ?? 0);
}

// A plan's or product's own price in $code, or null when it has none there. Only the default
// currency falls back to the row's amount (rows made before prices were set per currency), so a
// price is never charged as a number in a currency it wasn't set in.
function explicit_price($row, $code): ?float
{
    $code = strtoupper((string) $code);
    $prices = $row['prices'] ?? null;
    $prices = is_array($prices) ? $prices : ($prices ? json_decode((string) $prices, true) : null);
    if (is_array($prices) && $prices) {
        foreach ($prices as $k => $v) {
            if (strtoupper((string) $k) === $code && $v !== '' && $v !== null) {
                return (float) $v;
            }
        }
        return null;
    }
    return $code === strtoupper((string) default_currency()['code']) && isset($row['amount']) ? (float) $row['amount'] : null;
}

// What a fixed plan costs now in $code (default: the visitor's currency), as checkout charges it:
//   price  after the plan's own discount, or the running campaign's (which replaces it)
//   was    the price before a discount, or null when there is none
//   sale   the campaign's discount as a label ("20%", "$ 5.00"), or null when no campaign runs
function plan_offer(array $plan, $code = null): array
{
    $code = strtoupper((string) ($code ?: current_currency_code()));
    $base = plan_price($plan, $code);
    $price = $base;
    $sale = null;
    $cut = function ($type, $value) use ($base) {
        if ($type === 'percentage') {
            return $base * (1 - $value / 100);
        }
        return $type === 'amount' ? max(0, $base - $value) : $base;
    };
    $type = $plan['normal_discount_type'] ?? 'none';
    $value = (float) ($plan['normal_discount_value'] ?? 0);
    if ($type !== 'none' && $value > 0) {
        $price = $cut($type, $value);
    }
    if (isCampaignActive()) {
        $type = $plan['campaign_discount_type'] ?? 'percentage';
        $value = (float) ($plan['campaign_discount_value'] ?? 0);
        if ($value > 0) {
            $price = $cut($type, $value);
            $sale = $type === 'percentage' ? rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.') . '%' : format_currency($value, $code);
        }
    }
    $price = round($price, currency_decimals($code));
    return ['price' => $price, 'was' => $price < $base ? $base : null, 'sale' => $sale];
}

// Convert a major-unit amount to Stripe minor units, honoring zero-decimal currencies.
function stripe_major_to_minor($major, $currency)
{
    $c = strtolower((string) $currency);
    $zeroDecimal = ['bif', 'clp', 'djf', 'gnf', 'jpy', 'kmf', 'krw', 'mga', 'pyg', 'rwf', 'ugx', 'vnd', 'vuv', 'xaf', 'xof', 'xpf'];
    if (in_array($c, $zeroDecimal, true)) {
        return (int) round((float) $major);
    }
    if (in_array($c, ['bhd', 'jod', 'kwd', 'omr', 'tnd'], true)) {
        // Stripe takes these in thousandths, rounded to a multiple of 10
        return (int) (round(((float) $major) * 100) * 10);
    }
    return (int) round(((float) $major) * 100);
}

// Convert a Stripe minor-unit amount to a major-unit amount, handling zero-decimal currencies (JPY, KRW, ...).
function stripe_minor_to_major($minor, $currency)
{
    $c = strtolower((string) $currency);
    $zeroDecimal = ['bif', 'clp', 'djf', 'gnf', 'jpy', 'kmf', 'krw', 'mga', 'pyg', 'rwf', 'ugx', 'vnd', 'vuv', 'xaf', 'xof', 'xpf'];
    $divisor = in_array($c, $zeroDecimal, true) ? 1 : (in_array($c, ['bhd', 'jod', 'kwd', 'omr', 'tnd'], true) ? 1000 : 100);
    return ((float) $minor) / $divisor;
}

// Cloudflare Turnstile (CAPTCHA) is active only when toggled on AND both keys are set.
function turnstile_enabled()
{
    return setting('turnstile_enabled', '0') === '1'
        && trim((string) setting('turnstile_site_key', '')) !== ''
        && trim((string) setting('turnstile_secret_key', '')) !== '';
}

// Verify a Turnstile token server-side. Returns true when the feature is off
// (nothing to enforce) or the challenge passes; false otherwise.
function verify_turnstile($token)
{
    if (!turnstile_enabled()) {
        return true;
    }
    if (empty($token)) {
        return false;
    }

    $ch = curl_init('https://challenges.cloudflare.com/turnstile/v0/siteverify');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query([
            'secret' => setting('turnstile_secret_key', ''),
            'response' => $token,
            'remoteip' => $_SERVER['REMOTE_ADDR'] ?? '',
        ]),
        CURLOPT_TIMEOUT => 10,
    ]);
    $response = curl_exec($ch);
    curl_close($ch);

    if ($response === false) {
        return false; // Fail closed if Cloudflare is unreachable.
    }
    $result = json_decode($response, true);
    return !empty($result['success']);
}

function view($file, $data = [])
{
    $data['view'] = $file;
    extract($data);
    require __DIR__ . "/views/$file.php";
}

function abort($code)
{
    http_response_code($code);
    if ($code == 403) {
        view('home/403');
    } elseif ($code == 404) {
        view('home/404');
    } elseif ($code == 419) {
        view('home/419');
    } elseif ($code == 500) {
        view('home/500');
    } else {
        echo "Error $code";
    }
    exit;
}

function redirect($url)
{
    // Percent-encode what a URL can't hold as is (spaces, non-ASCII, line breaks), so messages put in
    // a query string still make a valid address and nothing can be smuggled into the headers.
    $url = preg_replace_callback('/[^!-~]/', fn($m) => rawurlencode($m[0]), (string) $url);
    header("Location: $url");
    exit;
}

function url($path = '')
{
    if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
        return $path;
    }
    return BASE_URL . "/" . trim($path, '/');
}

// A PHP value as JavaScript, safe both inside <script> and inside an onclick="…" attribute.
function js($value): string
{
    return htmlspecialchars(json_encode($value, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE), ENT_QUOTES);
}

// A date (YYYY-MM-DD) from the address bar, or $default when it isn't one.
function date_param($value, string $default = ''): string
{
    $value = is_string($value) ? trim($value) : '';
    $d = DateTime::createFromFormat('!Y-m-d', $value);
    return ($d && $d->format('Y-m-d') === $value) ? $value : $default;
}

// A colour from the settings as #rgb or #rrggbb, or $default, so a setting can't add CSS of its own.
function safe_color($value, string $default): string
{
    $value = trim((string) $value);
    return preg_match('/^#([0-9a-f]{3}|[0-9a-f]{6})$/i', $value) ? $value : $default;
}

// Short IDs for addresses like /user/{id} and /support/{id}. Only an encoding, not a secret: each
// controller still checks that the record is the visitor's own (or that they're an admin).
function hash_id($id)
{
    return rtrim(strtr(base64_encode('id:' . (int) $id), '+/', '-_'), '=');
}

function decode_id($hash)
{
    $decoded = base64_decode(strtr((string) $hash, '-_', '+/'), true);
    return ($decoded !== false && preg_match('/^id:([0-9]{1,18})$/', $decoded, $m)) ? (int) $m[1] : null;
}

function auth()
{
    return $_SESSION['user'] ?? null;
}

function isPro()
{
    if (setting('billing_enabled', '1') !== '1') {
        return auth() ? true : false;
    }

    $user = auth();
    if (!$user)
        return false;

    $stmt = db()->prepare("SELECT id, expires_at, extension FROM users WHERE id = ?");
    $stmt->execute([$user['id']]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    // Their own access, or a seat on a team (user_has_active_access)
    return $row ? user_has_active_access($row) : false;
}

// Free trials: a plan's own (Admin > Plans), or for pay as you go the one in Settings > Pricing.
// 0 when there is none.
function trial_days_for(?array $plan): int
{
    $days = $plan !== null ? (int) ($plan['trial_days'] ?? 0) : (setting('pricing_model', 'flexible') === 'fixed' ? 0 : (int) setting('trial_days', '0'));
    return max(0, min(365, $days));
}

// Whether $user may start a free trial: one per member, for someone who has never paid, has no
// access now, and has a verified email (when emails are verified).
function trial_available($user): bool
{
    if (!$user || setting('billing_enabled', '1') !== '1') {
        return false;
    }
    try {
        $s = db()->prepare("SELECT trial_used_at, expires_at, extension, email_verified_at FROM users WHERE id = ?");
        $s->execute([$user['id']]);
        $u = $s->fetch(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        return false; // before the migration
    }
    if (!$u || !empty($u['trial_used_at']) || (int) $u['extension'] === 1 || (!empty($u['expires_at']) && strtotime($u['expires_at']) > time())) {
        return false;
    }
    if (setting('disable_email_verify', '0') !== '1' && empty($u['email_verified_at'])) {
        return false;
    }
    $s = db()->prepare("SELECT 1 FROM subscriptions WHERE user_id = ? AND status IN ('paid', 'refunded', 'disputed') LIMIT 1");
    $s->execute([$user['id']]);
    return !$s->fetchColumn();
}

// The Bayarcash portals (payment links) whose purchases members may redeem for lifetime access,
// as the admin listed them. Empty: redeeming is off, so nothing else paid with the same email counts.
function redeem_portals(): array
{
    return array_values(array_filter(array_map('trim', explode(',', strtolower((string) setting('bayarcash_redeem_portals', ''))))));
}

// Whether the "already paid through a payment link?" box is offered and works
function redeem_available(): bool
{
    if (setting('billing_enabled', '1') !== '1' || setting('extension_enabled', '1') !== '1' || !redeem_portals()) {
        return false;
    }
    $mode = setting('bayarcash_sandbox', '1') === '1' ? 'sandbox' : 'live';
    return trim((string) setting('bayarcash_api_token_' . $mode, '')) !== '' && (new BayarcashService())->canVerify();
}

function hasExtension()
{
    if (setting('billing_enabled', '1') !== '1') {
        return auth() ? true : false;
    }

    $user = auth();
    if (!$user)
        return false;

    $stmt = db()->prepare("SELECT extension FROM users WHERE id = ?");
    $stmt->execute([$user['id']]);
    return (bool) $stmt->fetchColumn();
}

// How a sign-in token is kept: its SHA-256, so a copy of the database can't be used to sign in
function api_token_hash(string $token): string {
    return 'sha256:' . hash('sha256', $token);
}

// Resolve the user row from the request's bearer token, or null. Bumps last_used_at.
function api_user_by_token() {
    $token = '';
    $hdr = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
    if (stripos($hdr, 'Bearer ') === 0) { $token = substr($hdr, 7); }
    if (trim($token) === '') { $token = $_SERVER['HTTP_X_AUTH_TOKEN'] ?? ($_GET['token'] ?? ($_POST['token'] ?? '')); }
    $token = trim((string) $token);
    if ($token === '') { return null; }
    try {
        $stmt = db()->prepare("SELECT u.* FROM api_tokens t JOIN users u ON u.id = t.user_id WHERE t.token = ? LIMIT 1");
        $stmt->execute([api_token_hash($token)]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$user) { return null; }
        try { db()->prepare("UPDATE api_tokens SET last_used_at = NOW() WHERE token = ?")->execute([api_token_hash($token)]); } catch (Exception $e) {}
        return $user;
    } catch (Exception $e) { return null; }
}

// Require a valid bearer token; emits 401 JSON and exits if missing/invalid.
function api_require_token() {
    $user = api_user_by_token();
    if (!$user) {
        http_response_code(401);
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'error' => 'Invalid or missing token.']);
        exit;
    }
    return $user;
}

// Whether a user ROW has active paid access: their own plan that hasn't ended, the grandfathered
// flag, or a seat on a team whose owner's access is on (services/Teams.php). Billing off => everyone.
function user_has_active_access($user) {
    if (!$user) { return false; }
    if (setting('billing_enabled', '1') !== '1') { return true; }
    if ((int) ($user['extension'] ?? 0) === 1) { return true; }
    $exp = $user['expires_at'] ?? null;
    if (!empty($exp) && strtotime($exp) > time()) { return true; }
    $team = team_access_for($user);
    return $team !== null && $team['active'];
}

// What a team seat gives a user ROW (Teams::access), or null when they're on no team.
function team_access_for($user): ?array {
    return !empty($user['id']) && class_exists('Teams', false) ? Teams::access((int) $user['id']) : null;
}

// When a user ROW's access ends: the later of their own end date and the one a team seat gives them.
// null when they have neither (a seat on a team whose owner has lifetime access also gives null, with
// user_has_active_access true).
function access_until($user): ?string {
    $own = !empty($user['expires_at']) ? (string) $user['expires_at'] : null;
    $team = team_access_for($user);
    if ($team && $team['active'] && $team['until'] && ($own === null || strtotime($team['until']) > strtotime($own))) {
        return $team['until'];
    }
    return $own;
}

// ---- Plan limits and usage (services/Limits.php) -----------------------------------------------
// The keys are the ones listed under Admin > Plans > Limits. $user is a user row; left out, the
// signed-in member (a guest gets the Free column and counts nothing).

// The user's limit for a key: a number, or null for no limit. For an on/off feature use plan_allows().
function plan_limit(string $key, ?array $user = null): ?int
{
    return Limits::limitFor($key, $user ?? auth() ?? ['id' => 0]);
}

// Whether the user's plan includes a feature: a switch that's on, or a limit above 0.
function plan_allows(string $key, ?array $user = null): bool
{
    return Limits::allows($key, $user ?? auth() ?? ['id' => 0]);
}

// How much of a key the user has used: this month for a monthly limit, in all for the rest.
function usage(string $key, ?array $user = null): int
{
    $user ??= auth();
    return !empty($user['id']) ? Limits::used($key, (int) $user['id']) : 0;
}

// How much is left, or null for no limit.
function usage_left(string $key, ?array $user = null): ?int
{
    $limit = plan_limit($key, $user);
    return $limit === null ? null : max(0, $limit - usage($key, $user));
}

// Count $n uses if they fit in the user's limit: true when counted, false (and nothing counted)
// when they'd go over. Use it before the work: if (!usage_try('exports')) { limit_reached('exports'); }
function usage_try(string $key, int $n = 1, ?array $user = null): bool
{
    $user ??= auth();
    return !empty($user['id']) && Limits::tryUse($key, $n, $user);
}

// Count $n uses whatever the limit (after the work, when only then you know how much); a negative
// number gives some back. Returns the new count.
function usage_add(string $key, int $n = 1, ?array $user = null): int
{
    $user ??= auth();
    return !empty($user['id']) ? Limits::add($key, $n, $user) : 0;
}

// Set the count to one your code worked out (the projects a member has now, say).
function usage_set(string $key, int $value, ?array $user = null): int
{
    $user ??= auth();
    return !empty($user['id']) ? Limits::set($key, $value, $user) : 0;
}

// Stop here with the page that says the limit is reached and offers the plans (402), or JSON
// ({"error": "limit_reached", ...}) for a script that asked for it.
function limit_reached(string $key): void
{
    $def = Limits::find($key);
    $user = auth() ?? ['id' => 0];
    $limit = plan_limit($key, $user);
    $billing = setting('billing_enabled', '1') === '1';
    $name = $def['label'] ?? $key;
    $switch = ($def['kind'] ?? '') === 'switch' || $limit === 0;
    $message = $switch
        ? t("{limit} isn't included in your plan.", ['limit' => $name])
        : t("You've used all of {limit} on your plan.", ['limit' => $name]);
    http_response_code(402);
    $accept = (string) ($_SERVER['HTTP_ACCEPT'] ?? '');
    if (str_contains($accept, 'application/json') || strcasecmp((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? ''), 'XMLHttpRequest') === 0) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'error' => 'limit_reached',
            'message' => $message,
            'limit' => ['key' => $key, 'name' => $name, 'value' => $limit, 'used' => usage($key, $user), 'resets_at' => ($r = Limits::resetsAt($key)) ? iso_date($r) : null],
            'upgrade_url' => $billing ? url('subscription') : null,
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        exit;
    }
    view('usage/limit', [
        'limitName' => $name,
        'message' => $message,
        'limit' => $limit,
        'used' => usage($key, $user),
        'switch' => $switch,
        'resetsAt' => Limits::resetsAt($key),
        'billing' => $billing,
    ]);
    exit;
}

// Numeric dotted-version compare: true if $a >= $b.
function version_gte($a, $b) {
    $pa = array_map('intval', explode('.', (string) $a));
    $pb = array_map('intval', explode('.', (string) $b));
    $len = max(count($pa), count($pb));
    for ($i = 0; $i < $len; $i++) {
        $x = $pa[$i] ?? 0; $y = $pb[$i] ?? 0;
        if ($x !== $y) { return $x > $y; }
    }
    return true;
}

// The address a scheduler calls to run the hourly jobs, with config.php's CRON_SECRET when set.
function cron_url(): string
{
    $secret = defined('CRON_SECRET') ? (string) CRON_SECRET : '';
    return url('run-cron') . ($secret !== '' ? '?key=' . rawurlencode($secret) : '');
}

// Whether config.php turned on the File Manager and SQLite Explorer (see ADMIN_FILE_TOOLS there).
function admin_file_tools_enabled(): bool
{
    return defined('ADMIN_FILE_TOOLS') && ADMIN_FILE_TOOLS === true;
}

// Whether the signed-in person typed their password in the last 15 minutes (for the admin file tools).
function password_recently_confirmed(): bool
{
    return (int) ($_SESSION['password_confirmed_at'] ?? 0) > time() - 900;
}

// $method says how they proved who they are, for the activity log: password, two-step, sso,
// remembered (a "Remember me" cookie) or email (a verification code or link).
function loginUser($user, $method = 'password')
{
    $now = date('Y-m-d H:i:s');
    $stmt = db()->prepare("UPDATE users SET last_login_at = ? WHERE id = ?");
    $stmt->execute([$now, $user['id']]);

    // A new session id at every sign-in, so an id planted before sign-in (session fixation) is worthless.
    if (session_status() === PHP_SESSION_ACTIVE && !headers_sent()) {
        session_regenerate_id(true);
    }

    $user['last_login_at'] = $now;
    // An account from before 1.7.0 learns where it signs in from, for broadcasts by country
    if (array_key_exists('country', $user) && empty($user['country']) && empty($user['billing_country'])) {
        $phone = (string) ($user['phone'] ?? '');
        if ($cc = signup_country(str_starts_with($phone, '+') ? phone_split($phone)[0] : null)) {
            db()->prepare("UPDATE users SET country = ? WHERE id = ? AND country IS NULL")->execute([$cc, $user['id']]);
        }
    }
    unset($_SESSION['password_confirmed_at']);
    $_SESSION['user'] = session_user($user);
    auth_restamp();
    if (($user['role'] ?? '') === 'Admin') {
        admin_log('admin.signed_in', null, ['method' => $method], 'web', $user);
    }
}

// "Manage billing": a member who paid with Stripe gets Stripe's own billing page for their account
// (card, invoices, cancelling a renewal); otherwise the link set in Settings, if there is one.
function billing_portal_available(?array $user): bool
{
    if (!$user || setting('billing_enabled', '1') !== '1') {
        return false;
    }
    return (setting('gateway_stripe_enabled', '0') === '1' && !empty($user['stripe_customer_id']))
        || trim((string) setting('stripe_portal_url', '')) !== '';
}

// The copy of a user kept in the session: without the password hash and the two-step secrets.
function session_user(array $u): array
{
    unset($u['password'], $u['totp_secret'], $u['recovery_codes'], $u['totp_last_step']);
    return $u;
}

// What a signed-in session was opened with: the password, whether two-step sign-in is on, and when
// a passkey was last removed. When one changes on another device, sessions opened before the
// change end (auth_sync). Accounts that never removed a passkey keep the stamp they had before 1.8.0.
function auth_stamp(array $u): string
{
    return hash('sha256', (string) ($u['password'] ?? '') . '|' . (string) ($u['totp_enabled_at'] ?? '')
        . (empty($u['passkeys_reset_at']) ? '' : '|' . $u['passkeys_reset_at']));
}

// After this session changed its own password, two-step sign-in or passkeys, it stays signed in.
function auth_restamp(): void
{
    if (empty($_SESSION['user']['id'])) {
        return;
    }
    $s = db()->prepare("SELECT * FROM users WHERE id = ?");
    $s->execute([$_SESSION['user']['id']]);
    if ($row = $s->fetch(PDO::FETCH_ASSOC)) {
        $_SESSION['auth_stamp'] = auth_stamp($row);
    }
}

// On every page, the signed-in user as the database has them now (one lookup by id). An account
// deleted since, or whose password or two-step sign-in was changed elsewhere, is signed out here;
// a new role, name or plan applies at once, without signing in again.
function auth_sync(): void
{
    if (empty($_SESSION['user']['id'])) {
        return;
    }
    try {
        $s = db()->prepare("SELECT * FROM users WHERE id = ?");
        $s->execute([$_SESSION['user']['id']]);
        $u = $s->fetch(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        return; // the database isn't there yet (first install)
    }
    if (!$u || (isset($_SESSION['auth_stamp']) && !hash_equals((string) $_SESSION['auth_stamp'], auth_stamp($u)))) {
        if (empty($_SESSION['original_admin_id'])) {
            remember_forget();
        }
        logoutUser();
        return;
    }
    $_SESSION['auth_stamp'] = auth_stamp($u);
    $_SESSION['user'] = session_user($u);
    // The day they were last here, once a day (broadcasts pick members by it); not while an admin
    // is looking as them
    $today = date('Y-m-d');
    if (empty($_SESSION['original_admin_id']) && ($u['last_seen_at'] ?? null) !== $today) {
        try {
            db()->prepare("UPDATE users SET last_seen_at = ? WHERE id = ?")->execute([$today, $u['id']]);
        } catch (Throwable $e) {
            // before migration 018
        }
    }
}

function logoutUser()
{
    unset($_SESSION['user'], $_SESSION['original_admin_id'], $_SESSION['view_locale'], $_SESSION['password_confirmed_at'], $_SESSION['auth_stamp']);
    if (session_status() === PHP_SESSION_ACTIVE && !headers_sent()) {
        session_regenerate_id(true);
    }
}

function impersonateUser($user)
{
    if (!isset($_SESSION['original_admin_id'])) {
        $_SESSION['original_admin_id'] = auth()['id'];
    }
    unset($_SESSION['password_confirmed_at'], $_SESSION['view_locale']);
    if (session_status() === PHP_SESSION_ACTIVE && !headers_sent()) {
        session_regenerate_id(true);
    }
    $_SESSION['user'] = session_user($user);
    auth_restamp();
}

function stopImpersonating()
{
    if (isset($_SESSION['original_admin_id'])) {
        $adminId = $_SESSION['original_admin_id'];
        unset($_SESSION['original_admin_id'], $_SESSION['view_locale']);

        $stmt = db()->prepare("SELECT * FROM users WHERE id=?");
        $stmt->execute([$adminId]);
        $admin = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($admin) {
            if (session_status() === PHP_SESSION_ACTIVE && !headers_sent()) {
                session_regenerate_id(true);
            }
            $_SESSION['user'] = session_user($admin);
            auth_restamp();
        }
    }
}

// === Consent for ads and analytics ========================================
// The pixels and scripts in Settings > Tracking (and a store page's own) load only once the visitor
// says yes, where the law asks for it. Settings > Tracking > Ask visitors first (consent_mode):
//   eu   visitors in the EU, the EEA, the UK and Switzerland, and anyone whose country isn't known
//   all  every visitor
//   off  nobody (the site takes care of consent some other way)
// The answer is kept for 6 months in the lx_consent cookie, and on a signed-in user's account
// (users.tracking_ok), so purchase events sent from the server follow it too.

function consent_countries(): array
{
    return ['AT', 'BE', 'BG', 'HR', 'CY', 'CZ', 'DK', 'EE', 'FI', 'FR', 'DE', 'GR', 'HU', 'IE', 'IT', 'LV', 'LT', 'LU',
        'MT', 'NL', 'PL', 'PT', 'RO', 'SK', 'SI', 'ES', 'SE', 'IS', 'LI', 'NO', 'GB', 'CH'];
}

// Whether this visitor must say yes before any tracking.
function consent_required(): bool
{
    $mode = setting('consent_mode', 'eu');
    if ($mode === 'off') {
        return false;
    }
    if ($mode === 'all') {
        return true;
    }
    $cc = strtoupper(trim((string) ($_SERVER['HTTP_CF_IPCOUNTRY'] ?? '')));
    return !isset(countries()[$cc]) || in_array($cc, consent_countries(), true);
}

// The visitor's answer: 'yes', 'no', or null when they haven't given one.
function consent_answer(): ?string
{
    $c = $_COOKIE['lx_consent'] ?? '';
    return in_array($c, ['yes', 'no'], true) ? $c : null;
}

// Whether the pixels and scripts may load for this visitor.
function tracking_allowed(): bool
{
    return !consent_required() || consent_answer() === 'yes';
}

// Keep the visitor's answer ('yes', 'no', or null to ask again).
function consent_remember(?string $answer): void
{
    if ($answer === null) {
        auth_cookie('lx_consent', '', time() - 3600);
        unset($_COOKIE['lx_consent']);
        return;
    }
    auth_cookie('lx_consent', $answer, time() + 183 * 86400);
    $_COOKIE['lx_consent'] = $answer;
}

// === Remember me ==========================================================
// The cookie holds "selector:validator". The database keeps the selector and only a SHA-256 hash of the
// validator, so a copy of the database can't be turned into login cookies. One row per device.

function is_https_request()
{
    return (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== '' && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
        || (defined('APP_URL') && str_starts_with((string) APP_URL, 'https://'));
}

function auth_cookie($name, $value, $expires)
{
    setcookie($name, $value, [
        'expires' => $expires,
        'path' => '/',
        'secure' => is_https_request(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

function remember_issue($userId)
{
    $selector = bin2hex(random_bytes(12));
    $validator = bin2hex(random_bytes(32));
    $expires = time() + REMEMBER_EXPIRE;
    db()->prepare("INSERT INTO remember_tokens (user_id, selector, validator_hash, user_agent, expires_at) VALUES (?, ?, ?, ?, ?)")
        ->execute([$userId, $selector, hash('sha256', $validator), mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255), date('Y-m-d H:i:s', $expires)]);
    auth_cookie(REMEMBER_COOKIE, $selector . ':' . $validator, $expires);
}

// Forget this device: drop its token row and the cookie.
function remember_forget()
{
    $raw = (string) ($_COOKIE[REMEMBER_COOKIE] ?? '');
    if ($raw !== '' && strpos($raw, ':') !== false) {
        [$selector] = explode(':', $raw, 2);
        try {
            db()->prepare("DELETE FROM remember_tokens WHERE selector = ?")->execute([$selector]);
        } catch (Exception $e) {
        }
    }
    if (isset($_COOKIE[REMEMBER_COOKIE])) {
        auth_cookie(REMEMBER_COOKIE, '', time() - 3600);
        unset($_COOKIE[REMEMBER_COOKIE]);
    }
}

// Sign every remembered device out (after a password change or reset, or when an account is taken over).
function remember_forget_all($userId)
{
    db()->prepare("DELETE FROM remember_tokens WHERE user_id = ?")->execute([$userId]);
}

// === Rate limiting ========================================================
// Fixed-window counters in the database: works the same on shared hosting and on several servers.

function client_ip()
{
    return (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
}

// Count one hit for $key. True while the caller is within $max hits per $seconds; false once over.
function rate_limit_hit($key, $max, $seconds)
{
    $k = hash('sha256', $key);
    $now = time();
    try {
        $db = db();
        $db->prepare("INSERT INTO rate_limits (`key`, hits, reset_at) VALUES (?, 1, ?)
            ON DUPLICATE KEY UPDATE hits = IF(reset_at <= ?, 1, hits + 1), reset_at = IF(reset_at <= ?, ?, reset_at)")
            ->execute([$k, $now + $seconds, $now, $now, $now + $seconds]);
        $stmt = $db->prepare("SELECT hits FROM rate_limits WHERE `key` = ?");
        $stmt->execute([$k]);
        $hits = (int) $stmt->fetchColumn();
        // Now and then, sweep windows that are over.
        if (random_int(1, 200) === 1) {
            $db->prepare("DELETE FROM rate_limits WHERE reset_at <= ?")->execute([$now]);
        }
        return $hits <= $max;
    } catch (Exception $e) {
        // Fail open: a missing table must not lock everyone out of signing in.
        return true;
    }
}

// True when $key is already over $max without counting a new hit.
function rate_limited($key, $max)
{
    try {
        $stmt = db()->prepare("SELECT hits FROM rate_limits WHERE `key` = ? AND reset_at > ?");
        $stmt->execute([hash('sha256', $key), time()]);
        return (int) $stmt->fetchColumn() >= $max;
    } catch (Exception $e) {
        return false;
    }
}

function rate_limit_clear($key)
{
    try {
        db()->prepare("DELETE FROM rate_limits WHERE `key` = ?")->execute([hash('sha256', $key)]);
    } catch (Exception $e) {
    }
}

// A one-time code for email verification: 6 digits from a secure random source.
function new_otp()
{
    return sprintf('%06d', random_int(0, 999999));
}

function isImpersonating()
{
    return isset($_SESSION['original_admin_id']);
}

// === Admin activity log ===================================================
// One entry per change an admin makes, kept for admin_log_days (365 by default). $target is
// [type, id, label]: the label (an email, a plan's name) is copied in so the entry still reads
// after the item is gone. $detail is a small array kept as JSON. While an admin is signed in as
// someone else, the entry names the admin. $actor is a user row, for the API; leave it out on pages.
// $via: 'web', 'api', or 'system' for things the app did on its own (a refund reported by Stripe).
function admin_log($action, $target = null, array $detail = [], $via = 'web', $actor = null)
{
    try {
        $actorId = null;
        $actorEmail = '';
        if ($via !== 'system') {
            if ($actor === null) {
                $id = $_SESSION['original_admin_id'] ?? (auth()['id'] ?? null);
                if ($id) {
                    $stmt = db()->prepare("SELECT id, email FROM users WHERE id = ?");
                    $stmt->execute([$id]);
                    $actor = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
                }
            }
            if ($actor) {
                $actorId = (int) $actor['id'];
                $actorEmail = (string) ($actor['email'] ?? '');
            }
        }
        $target = array_values((array) $target);
        db()->prepare("INSERT INTO admin_log (actor_id, actor_email, via, action, target_type, target_id, target_label, detail, ip)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)")->execute([
            $actorId,
            mb_substr($actorEmail, 0, 190),
            $via,
            $action,
            isset($target[0]) ? (string) $target[0] : null,
            isset($target[1]) ? (string) $target[1] : null,
            isset($target[2]) ? mb_substr((string) $target[2], 0, 190) : null,
            $detail ? json_encode($detail, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR) : null,
            $via === 'system' ? null : client_ip(),
        ]);
    } catch (Throwable $e) {
        // The log must never stop the change itself.
        logSystemError('warning', 'Activity log: ' . $e->getMessage(), $e->getFile(), $e->getLine(), '');
    }
}

// What changed between two sets of values, for admin_log(): [key => [old, new]]. Keys that look
// secret (passwords, keys, tokens), the keys in $hide and long texts are listed as changed
// without their values: [key => null].
function admin_log_changes(array $before, array $after, array $hide = [])
{
    $changes = [];
    foreach ($after as $key => $new) {
        if (is_array($new) || (!array_key_exists($key, $before) && ($new === '' || $new === null))) {
            continue;
        }
        $old = $before[$key] ?? null;
        if ((string) $old === (string) $new || (is_numeric($old) && is_numeric($new) && (float) $old == (float) $new)) {
            continue;
        }
        $secret = in_array($key, $hide, true) || preg_match('/password|secret|token|_key|key_|_sk_|private/i', (string) $key);
        $long = mb_strlen((string) $old) > 120 || mb_strlen((string) $new) > 120;
        $changes[$key] = ($secret || $long) ? null : [$old === null ? null : (string) $old, $new === null ? null : (string) $new];
    }
    return $changes;
}

// What an entry says, after the name of who did it: "changed settings", "deleted the account".
function admin_log_label($action)
{
    static $labels = [
        'settings.saved' => 'changed settings in',
        'admin.signed_in' => 'signed in',
        'user.created' => 'created the account',
        'user.updated' => 'edited the account',
        'user.deleted' => 'deleted the account',
        'user.verified' => 'verified the account',
        'user.impersonated' => 'signed in as',
        'user.impersonation_ended' => 'stopped acting as',
        'user.access_given' => 'gave access to',
        'user.access_removed' => 'took away the plan and access of',
        'user.two_step_reset' => 'turned off two-step sign-in for',
        'user.passkeys_removed' => 'removed the passkeys of',
        'users.exported' => 'downloaded the list of users',
        'payments.exported' => 'downloaded the list of payments',
        'orders.exported' => 'downloaded the list of store orders',
        'payouts.exported' => 'downloaded the list of payouts',
        'payout.updated' => 'changed the payout',
        'payout.created' => 'created a payout for',
        'plan.created' => 'created the plan',
        'plan.updated' => 'edited the plan',
        'plan.deleted' => 'deleted the plan',
        'limit.created' => 'added the plan limit',
        'limit.deleted' => 'removed the plan limit',
        'limits.updated' => 'changed',
        'usage.reset' => 'reset a usage count of',
        'notification.sent' => 'sent the broadcast',
        'notification.deleted' => 'deleted the broadcast',
        'errors.cleared' => 'cleared the error log',
        'debug.on' => 'turned debug mode on',
        'debug.off' => 'turned debug mode off',
        'cron_logs.cleared' => 'cleared the cron logs',
        'file.saved' => 'edited the file',
        'file.created' => 'created the file',
        'folder.created' => 'created the folder',
        'file.deleted' => 'deleted',
        'file.renamed' => 'renamed',
        'file.uploaded' => 'uploaded',
        'file.downloaded' => 'downloaded',
        'file.unzipped' => 'unzipped',
        'files.deleted' => 'deleted files in',
        'files.zipped' => 'zipped files into',
        'files.moved' => 'moved files to',
        'files.copied' => 'copied files to',
        'trash.emptied' => 'emptied the trash',
        'backup.run' => 'ran a backup of the',
        'backup.downloaded' => 'downloaded the backup',
        'backup.deleted' => 'deleted the backup',
        'backup.restored' => 'restored the database from the backup',
        'backup.fetched' => 'brought back the offsite copy',
        'backup.uploaded' => 'uploaded the backup',
        'backup.offsite_tested' => 'tested the offsite copies to',
        'email_template.updated' => 'edited the email',
        'explore.created' => 'added the Explore card',
        'explore.updated' => 'edited the Explore card',
        'explore.deleted' => 'removed the Explore card',
        'sqlite.row_added' => 'added a row to',
        'sqlite.row_updated' => 'edited a row in',
        'sqlite.row_deleted' => 'deleted a row from',
        'sqlite.query' => 'ran SQL on',
        'api_key.revoked' => 'revoked the API key',
        'product.created' => 'created the product',
        'product.updated' => 'edited the product',
        'product.deleted' => 'deleted the product',
        'product.keys_added' => 'added keys to the product',
        'page.created' => 'created the page',
        'page.updated' => 'edited the page',
        'page.deleted' => 'deleted the page',
        'payment.refunded' => 'refunded a payment from',
        'payment.disputed' => 'reported a dispute over a payment from',
        'payment.failed' => "couldn't take a renewal payment from",
        'subscription.cancelled' => 'reported a renewal turned off by',
        'subscription.resumed' => 'reported a renewal turned back on by',
        'subscription.ended' => 'ended the subscription of',
        'plan.changed' => 'changed the plan of',
        'coupon.created' => 'made the discount code',
        'coupon.updated' => 'edited the discount code',
        'coupon.deleted' => 'deleted the discount code',
        'invoice.updated' => 'corrected the buyer on invoice',
        'invoices.exported' => 'downloaded the invoices as CSV',
        'invoices.settings_saved' => 'changed the invoice and tax settings',
    ];
    return $labels[$action] ?? str_replace(['.', '_'], ' ', (string) $action);
}

// Who an entry names: the admin's email, or what acted on its own (Stripe, the app).
function admin_log_actor(array $e)
{
    if (($e['via'] ?? '') === 'system') {
        $d = json_decode((string) ($e['detail'] ?? ''), true);
        return (string) ($d['by'] ?? 'The app');
    }
    return (string) ($e['actor_email'] ?: 'Someone');
}

// One value of an entry's details, as text.
function admin_log_value($v)
{
    if (is_array($v)) {
        $more = count($v) > 10 ? ' and ' . (count($v) - 10) . ' more' : '';
        return implode(', ', array_map('admin_log_value', array_slice($v, 0, 10))) . $more;
    }
    if ($v === null || $v === '') {
        return '(empty)';
    }
    if (is_bool($v)) {
        return $v ? 'yes' : 'no';
    }
    return (string) $v;
}

// An entry's details as plain text, for the CSV file: "role: User → Admin; password changed".
function admin_log_detail_text($json)
{
    $d = json_decode((string) $json, true);
    if (!is_array($d)) {
        return '';
    }
    $parts = [];
    foreach ($d as $k => $v) {
        if ($k === 'changes' && is_array($v)) {
            foreach ($v as $field => $pair) {
                $parts[] = is_array($pair) ? "$field: " . admin_log_value($pair[0]) . ' → ' . admin_log_value($pair[1]) : "$field changed";
            }
        } elseif ($k !== 'by') {
            $parts[] = "$k: " . admin_log_value($v);
        }
    }
    return implode('; ', $parts);
}

// Drop entries older than admin_log_days. Run by the cron.
function admin_log_prune()
{
    $days = max(30, (int) setting('admin_log_days', '365'));
    try {
        db()->prepare("DELETE FROM admin_log WHERE created_at < ?")->execute([date('Y-m-d H:i:s', time() - $days * 86400)]);
    } catch (Throwable $e) {
    }
}

// === CSV downloads ========================================================
// Send $rows (arrays of cells) as a CSV file and stop. A cell that a spreadsheet would run as a
// formula (starting with =, +, -, @) gets a ' in front, so a name like "=HYPERLINK(...)" typed
// by a visitor stays plain text. Starts with a byte-order mark so Excel reads UTF-8.
function csv_download($filename, array $header, iterable $rows)
{
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9._-]/', '_', (string) $filename) . '"');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, $header, ',', '"', '');
    foreach ($rows as $row) {
        fputcsv($out, array_map('csv_cell', array_values((array) $row)), ',', '"', '');
    }
    fclose($out);
    exit;
}

function csv_cell($v)
{
    if ($v === null) {
        return '';
    }
    $v = (string) $v;
    if ($v !== '' && strpbrk($v[0], "=+-@\t\r") !== false && !is_numeric($v)) {
        return "'" . $v;
    }
    return $v;
}

// === Time zones ===========================================================
// Times are stored in the site's time zone (Settings > Identity). Members see them in their own:
// users.timezone is either a zone they chose on their profile ("Europe/Paris") or, while it is
// set to automatic, "auto:" and the zone their browser last reported (layout.php sends it).

function valid_timezone($tz)
{
    static $all = null;
    $all ??= array_flip(timezone_identifiers_list());
    return is_string($tz) && $tz !== '' && isset($all[$tz]);
}

// The time zone to show times in, for $user (default: whoever is signed in).
function user_timezone($user = null)
{
    $user ??= auth();
    $tz = (string) ($user['timezone'] ?? '');
    if (str_starts_with($tz, 'auto:')) {
        $tz = substr($tz, 5);
    }
    return valid_timezone($tz) ? $tz : date_default_timezone_get();
}

// A stored date and time ("2026-12-03 14:05:00", or a Unix time) in the member's time zone,
// formatted with date() letters. Empty for an empty value. A plain date ("2026-12-03") is left
// as it is: it has no time to move.
function local_date($value, $format = 'j M Y', $user = null)
{
    if ($value === null || $value === '' || $value === false) {
        return '';
    }
    try {
        if (is_int($value) || (is_string($value) && ctype_digit($value))) {
            $d = new DateTime('@' . (int) $value);
        } elseif (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $value)) {
            return locale_format(new DateTime((string) $value), $format);
        } else {
            $d = new DateTime((string) $value, new DateTimeZone(date_default_timezone_get()));
        }
        $d->setTimezone(new DateTimeZone(user_timezone($user)));
        return locale_format($d, $format);
    } catch (Exception $e) {
        return (string) $value;
    }
}

// The same moment for a <time datetime="..."> attribute (ISO 8601 with its offset).
function iso_date($value)
{
    if ($value === null || $value === '' || $value === false) {
        return '';
    }
    try {
        $d = is_int($value) ? new DateTime('@' . $value) : new DateTime((string) $value, new DateTimeZone(date_default_timezone_get()));
        return $d->format(DATE_ATOM);
    } catch (Exception $e) {
        return '';
    }
}

// The time zones in a <select>, grouped by region, with their offset from UTC now.
function timezone_options()
{
    $groups = [];
    $now = new DateTime('now', new DateTimeZone('UTC'));
    foreach (timezone_identifiers_list() as $tz) {
        $region = strstr($tz, '/', true) ?: 'Other';
        $offset = (new DateTimeZone($tz))->getOffset($now);
        $sign = $offset < 0 ? '-' : '+';
        $label = str_replace(['_', '/'], [' ', ' / '], substr($tz, strlen($region) + 1) ?: $tz);
        $groups[$region][$tz] = $label . ' (UTC' . $sign . sprintf('%02d:%02d', intdiv(abs($offset), 3600), intdiv(abs($offset) % 3600, 60)) . ')';
    }
    return $groups;
}

// ---- Languages --------------------------------------------------------------------------------
// The text in the code is English. Each other language is one file in lang/ (lang/ms.php) that
// maps the English text to its translation; a line it doesn't have shows in English. Members pick
// their language on their profile; a guest's choice is kept in a cookie. The admin sets the
// default and which languages are offered (Settings). `php scripts/lang.php ms` lists the lines a
// language is missing. The admin panel stays in English.

// One language file, read once per request: name, english, dir, og, months, strings...
function lang_file(string $code): array
{
    static $files = [];
    if (!array_key_exists($code, $files)) {
        $data = [];
        $path = __DIR__ . '/lang/' . $code . '.php';
        if (preg_match('/^[a-z]{2,3}(?:-[A-Z]{2})?$/', $code) && is_file($path)) {
            $data = include $path;
        }
        $files[$code] = is_array($data) ? $data : [];
    }
    return $files[$code];
}

// Every language in lang/: code => ['name' => its own name, 'english' => its English name, 'dir'].
// English first, then by name.
function available_locales(): array
{
    static $list = null;
    if ($list === null) {
        $list = [];
        foreach (glob(__DIR__ . '/lang/*.php') ?: [] as $file) {
            $code = basename($file, '.php');
            if (!preg_match('/^[a-z]{2,3}(?:-[A-Z]{2})?$/', $code)) {
                continue;
            }
            $f = lang_file($code);
            $list[$code] = [
                'name' => (string) ($f['name'] ?? $code),
                'english' => (string) ($f['english'] ?? ($f['name'] ?? $code)),
                'dir' => ($f['dir'] ?? 'ltr') === 'rtl' ? 'rtl' : 'ltr',
            ];
        }
        $list['en'] ??= ['name' => 'English', 'english' => 'English', 'dir' => 'ltr'];
        uksort($list, fn($a, $b) => $a === 'en' ? -1 : ($b === 'en' ? 1 : strcmp($list[$a]['name'], $list[$b]['name'])));
    }
    return $list;
}

// The language guests and new members get (Settings), English unless the admin picked another.
function default_locale(): string
{
    $code = (string) setting('default_locale', 'en');
    return isset(available_locales()[$code]) ? $code : 'en';
}

// The languages members can pick: the ones the admin ticked (all of them when none is), always
// with the default.
function enabled_locales(): array
{
    $all = available_locales();
    $picked = array_filter(array_map('trim', explode(',', (string) setting('locales_enabled', ''))));
    $list = $picked ? array_intersect_key($all, array_flip($picked)) : $all;
    $default = default_locale();
    if (!isset($list[$default])) {
        $list = [$default => $all[$default]] + $list;
    }
    return $list;
}

// A language code if members can pick it, otherwise null.
function valid_locale($code): ?string
{
    return is_string($code) && isset(enabled_locales()[$code]) ? $code : null;
}

// The best offered language for the browser's Accept-Language header, or null.
function browser_locale(?string $header = null): ?string
{
    $header ??= (string) ($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? '');
    if ($header === '' || strlen($header) > 512) {
        return null;
    }
    $wanted = [];
    foreach (explode(',', $header) as $i => $part) {
        if (!preg_match('/^\s*([a-zA-Z]{1,8})(?:-([a-zA-Z0-9]{1,8}))?\s*(?:;\s*q\s*=\s*([01](?:\.\d{0,3})?))?\s*$/', $part, $m)) {
            continue;
        }
        $q = isset($m[3]) && $m[3] !== '' ? (float) $m[3] : 1.0;
        if ($q > 0) {
            $wanted[] = [strtolower($m[1]), isset($m[2]) && $m[2] !== '' ? strtoupper($m[2]) : '', $q, $i];
        }
    }
    usort($wanted, fn($a, $b) => [$b[2], $a[3]] <=> [$a[2], $b[3]]);
    $offered = enabled_locales();
    foreach ($wanted as [$lang, $region]) {
        if ($region !== '' && isset($offered["$lang-$region"])) {
            return "$lang-$region";
        }
        if (isset($offered[$lang])) {
            return $lang;
        }
    }
    return null;
}

// The language of this request: the member's own choice, a guest's choice (cookie), the browser's
// language when the admin allows it, then the default. set_locale() overrides it.
function &locale_state()
{
    static $code = null;
    return $code;
}

function current_locale(): string
{
    $code = &locale_state();
    if ($code === null) {
        $user = auth();
        $code = (!empty($_SESSION['original_admin_id']) ? valid_locale($_SESSION['view_locale'] ?? null) : null)
            ?? valid_locale($user['locale'] ?? null)
            ?? valid_locale($_COOKIE['lang'] ?? null)
            ?? (setting('locale_detect', '1') === '1' ? browser_locale() : null)
            ?? default_locale();
    }
    return $code;
}

// Use another language for the rest of this request (null: work it out again).
function set_locale(?string $code): void
{
    $state = &locale_state();
    $state = $code !== null && isset(available_locales()[$code]) ? $code : null;
}

// The admin panel is in English, whatever language the admin picked for their own pages:
// dispatch() calls this for an admin page once its checks pass. The language menu is left out
// there (it changes the admin's own pages, from their profile or any member page).
function admin_page_locale(): void
{
    $GLOBALS['lx_admin_page'] = true;
    set_locale('en');
}

// Run $fn in a language, then go back: mail to a member in theirs, from any page or a cron job.
function with_locale(?string $code, callable $fn)
{
    $state = &locale_state();
    $before = $state;
    set_locale($code);
    try {
        return $fn();
    } finally {
        $state = $before;
    }
}

// The language to write to a member in: the one they picked, else the default.
function user_locale($user): string
{
    $code = is_array($user) ? ($user['locale'] ?? null) : null;
    return valid_locale($code) ?? default_locale();
}

// The language saved for a new account: the one the guest was using, when it isn't the default
// (null keeps them on the default, wherever the admin sets it later).
function signup_locale(): ?string
{
    $code = current_locale();
    return $code !== default_locale() ? $code : null;
}

// ?lang=ms on any page: a guest's choice, kept for a year. A member changes theirs on the profile
// page or with the language menu (POST locale), which also saves it to their account.
function locale_boot(bool $secure): void
{
    $pick = $_GET['lang'] ?? null;
    if (is_string($pick) && valid_locale($pick) !== null) {
        remember_locale($pick, $secure);
    }
}

function remember_locale(string $code, ?bool $secure = null): void
{
    $_COOKIE['lang'] = $code;
    set_locale(null);
    if (!headers_sent()) {
        setcookie('lang', $code, [
            'expires' => time() + 31536000,
            'path' => '/',
            'secure' => $secure ?? ((isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }
}

// The text in this request's language, with {name} placeholders filled from $vars. Plain text:
// use te() or th() in HTML.
function t(string $text, array $vars = []): string
{
    $strings = lang_file(current_locale())['strings'] ?? null;
    if ($strings && isset($strings[$text]) && $strings[$text] !== '') {
        $text = $strings[$text];
    }
    if ($vars) {
        $fill = [];
        foreach ($vars as $k => $v) {
            $fill['{' . $k . '}'] = (string) $v;
        }
        $text = strtr($text, $fill);
    }
    return $text;
}

// t() for HTML: the text and the values in it escaped.
function te(string $text, array $vars = []): string
{
    return htmlspecialchars(t($text, $vars), ENT_QUOTES, 'UTF-8');
}

// t() for HTML with some placeholders filled with HTML (a link, <b>...</b>): the text is escaped,
// the $html values are not, so escape anything a member typed before passing it.
function th(string $text, array $html = []): string
{
    $out = te($text);
    if ($html) {
        $fill = [];
        foreach ($html as $k => $v) {
            $fill['{' . $k . '}'] = (string) $v;
        }
        $out = strtr($out, $fill);
    }
    return $out;
}

// One or many: tn('{n} person', '{n} people', $count). {n} is filled with the count.
function tn(string $one, string $many, $n, array $vars = []): string
{
    return t((int) $n === 1 ? $one : $many, $vars + ['n' => $n]);
}

// A date formatted with date() letters in this request's language: the language's own order for
// the formats it lists ('M j, Y' => 'j M Y'), and its month and day names and am/pm (M F D l A a).
function locale_format(DateTimeInterface $d, string $format): string
{
    $lang = lang_file(current_locale());
    $format = $lang['formats'][$format] ?? $format;
    if ((empty($lang['months']) && empty($lang['ampm'])) || !preg_match('/[DlMFAa]/', $format)) {
        return $d->format($format);
    }
    $out = '';
    for ($i = 0, $n = strlen($format); $i < $n; $i++) {
        $c = $format[$i];
        if ($c === '\\') {
            $out .= $format[++$i] ?? '';
            continue;
        }
        $out .= match ($c) {
            'M' => $lang['months_short'][(int) $d->format('n') - 1] ?? $d->format('M'),
            'F' => $lang['months'][(int) $d->format('n') - 1] ?? $d->format('F'),
            'D' => $lang['days_short'][(int) $d->format('w')] ?? $d->format('D'),
            'l' => $lang['days'][(int) $d->format('w')] ?? $d->format('l'),
            'A' => $lang['ampm'][$d->format('A') === 'AM' ? 0 : 1] ?? $d->format('A'),
            'a' => isset($lang['ampm']) ? mb_strtolower($lang['ampm'][$d->format('A') === 'AM' ? 0 : 1]) : $d->format('a'),
            default => $d->format($c),
        };
    }
    return $out;
}

// The language menu (guests and members): a small form that posts to /locale. Nothing when only
// one language is offered.
function locale_menu(string $class = ''): string
{
    $list = enabled_locales();
    if (count($list) < 2 || !empty($GLOBALS['lx_admin_page'])) {
        return '';
    }
    $here = current_locale();
    $back = (string) ($_SERVER['REQUEST_URI'] ?? '/');
    $opts = '';
    foreach ($list as $code => $l) {
        $opts .= '<option value="' . htmlspecialchars($code) . '" lang="' . htmlspecialchars($code) . '"' . ($code === $here ? ' selected' : '') . '>' . htmlspecialchars($l['name']) . '</option>';
    }
    // The globe and the code (EN, MS) show; the real <select> lies over them, see-through, so it
    // opens the device's own list of the languages by name.
    return '<form method="POST" action="' . htmlspecialchars(url('locale')) . '" class="lang-menu ' . htmlspecialchars($class) . '">'
        . '<input type="hidden" name="_csrf" value="' . csrf() . '">'
        . '<input type="hidden" name="back" value="' . htmlspecialchars($back) . '">'
        . '<label class="lang-pick" title="' . te('Language') . '">'
        . '<i class="fa-solid fa-globe" aria-hidden="true"></i><span aria-hidden="true">' . htmlspecialchars(strtoupper(substr($here, 0, 2))) . '</span>'
        . '<select name="locale" onchange="this.form.submit()" aria-label="' . te('Language') . '">' . $opts . '</select></label>'
        . '<noscript><button type="submit" class="nav-link">' . te('Change') . '</button></noscript>'
        . '</form>';
}

function hasRole($roles)
{
    if (!auth())
        return false;

    $roles = (array) $roles;

    return in_array(auth()['role'], $roles);
}

// The notifications a user sees (table alias n): those sent since they joined, to everyone, to
// users with or without access as they are now, or to them alone. Returns [where, params].
function notifications_visible_to(array $user): array
{
    $since = $user['email_verified_at'] ?? $user['created_at'];
    // Paid members, team members with a seat included
    $until = access_until($user);
    $team = team_access_for($user);
    $active = ($until !== null && strtotime($until) > time()) || ($team !== null && $team['active']);
    // A broadcast for picked members ('list') reaches those in notification_recipients; one sent by
    // email or push only (in_inbox 0) stays out of the inbox
    return [
        "n.created_at >= ? AND n.in_inbox = 1 AND (n.target_type IS NULL OR n.target_type IN ('all', '') OR n.target_type = ? OR (n.target_type = 'specific' AND n.user_id = ?)
            OR (n.target_type = 'list' AND EXISTS (SELECT 1 FROM notification_recipients r WHERE r.notification_id = n.id AND r.user_id = ?)))",
        [$since, $active ? 'pro' : 'free', $user['id'], $user['id']],
    ];
}

function unread_notifications_count()
{
    $user = auth();
    if (!$user)
        return 0;

    [$where, $params] = notifications_visible_to($user);
    $stmt = db()->prepare("
        SELECT COUNT(*)
        FROM notifications n
        LEFT JOIN notification_reads nr ON n.id = nr.notification_id AND nr.user_id = ?
        WHERE $where AND nr.notification_id IS NULL
    ");
    $stmt->execute(array_merge([$user['id']], $params));
    return (int) $stmt->fetchColumn();
}

// Delete an account and what's only theirs. Their payments, affiliate earnings, payouts, keys and
// sign-ins go with it (foreign keys); store orders are kept for the shop's records, without the
// link to the account; users they referred stay, unreferred. A Stripe subscription still running
// is cancelled first, so they aren't charged again.
function delete_user_account(int $id, string $source = 'admin'): void
{
    $db = db();
    $gone = Webhooks::userById($id);
    $sub = $db->prepare("SELECT stripe_subscription_id FROM subscriptions WHERE user_id = ? AND stripe_subscription_id IS NOT NULL AND stripe_subscription_id <> '' ORDER BY id DESC LIMIT 1");
    $sub->execute([$id]);
    if ($stripeSub = $sub->fetchColumn()) {
        try {
            (new StripeService())->cancelSubscription($stripeSub);
        } catch (Throwable $e) {
            logSystemError('Warning', "Couldn't cancel Stripe subscription $stripeSub of deleted user $id: " . $e->getMessage(), __FILE__, __LINE__);
        }
    }
    $db->beginTransaction();
    try {
        foreach ([
            "DELETE FROM notification_reads WHERE user_id = ?",
            "DELETE FROM push_tokens WHERE user_id = ?",
            "DELETE FROM notifications WHERE user_id = ? AND target_type = 'specific'",
            "DELETE FROM support_tickets WHERE user_id = ?",
            "UPDATE orders SET user_id = NULL WHERE user_id = ?",
            "UPDATE invoices SET user_id = NULL WHERE user_id = ?",
            "UPDATE users SET affiliate_id = NULL WHERE affiliate_id = ?",
            "DELETE FROM users WHERE id = ?",
        ] as $sql) {
            $db->prepare($sql)->execute([$id]);
        }
        $db->commit();
    } catch (Throwable $e) {
        $db->rollBack();
        throw $e;
    }
    if ($gone) {
        Webhooks::event('user.deleted', $gone + ['source' => $source]);
    }
}

// Everything the site keeps about one member, for the "Download your data" button. Secrets are
// left out (password and token hashes, the two-step key, recovery codes), and so is anything about
// other people: the members someone referred are only counted.
function user_data_export(int $id): array
{
    $db = db();
    $all = function (string $sql) use ($db, $id): array {
        $s = $db->prepare($sql);
        $s->execute([$id]);
        return $s->fetchAll(PDO::FETCH_ASSOC);
    };
    $json = fn($v) => is_string($v) && $v !== '' && ($d = json_decode($v, true)) !== null ? $d : $v;
    $time = fn($v) => $v ? gmdate('c', strtotime((string) $v)) : null;

    $u = $all("SELECT * FROM users WHERE id = ?")[0] ?? null;
    if (!$u) {
        return [];
    }
    $referrer = null;
    if (!empty($u['affiliate_id'])) {
        $s = $db->prepare("SELECT name FROM users WHERE id = ?");
        $s->execute([$u['affiliate_id']]);
        $referrer = $s->fetchColumn() ?: null;
    }
    $payout = array_filter(array_intersect_key($u, array_flip(['payout_method', 'bank_name', 'bank_account_number', 'bank_account_holder',
        'bank_country', 'bank_swift_code', 'paypal_email', 'wise_email', 'crypto_wallet_address', 'crypto_network'])), fn($v) => $v !== null && $v !== '');

    $out = [
        'about' => t('All the data {app} keeps about your account, as of {date}.', ['app' => setting('app_name', 'LaunchX'), 'date' => gmdate('c')]),
        'site' => rtrim(url(''), '/'),
        'account' => [
            'name' => $u['name'],
            'email' => $u['email'],
            'phone' => $u['phone'],
            'role' => $u['role'],
            'email_verified' => !empty($u['email_verified_at']),
            'joined' => $time($u['created_at']),
            'last_sign_in' => $time($u['last_login_at'] ?? null),
            'currency' => $u['currency_code'],
            'plan_id' => $u['plan_id'] ? (int) $u['plan_id'] : null,
            'access_until' => $time($u['expires_at']),
            'referred_by' => $referrer,
            'your_referral_tag' => $u['affiliate_tag'],
            'license_key' => $u['license_key'] ?? null,
            'ads_and_analytics_cookies' => isset($u['tracking_ok']) ? (bool) $u['tracking_ok'] : null,
            'two_step_sign_in' => ['on' => twofa_enabled($u), 'since' => $time($u['totp_enabled_at'] ?? null)],
            'news_by_email' => ['on' => (int) ($u['email_news'] ?? 1) === 1, 'changed' => $time($u['email_news_at'] ?? null)],
            'country' => $u['country'] ?? null,
            'last_seen' => $u['last_seen_at'] ?? null,
        ],
        'payout_details' => $payout,
        'connected_sign_ins' => array_map(fn($r) => ['provider' => $r['provider'], 'email' => $r['email'], 'name' => $r['name'],
            'connected' => $time($r['created_at']), 'last_used' => $time($r['last_used_at'])],
            $all("SELECT provider, email, name, created_at, last_used_at FROM user_identities WHERE user_id = ? ORDER BY id")),
        // The passkeys' names and dates; their keys are public and of no use to anyone, so they're left out
        'passkeys' => (function () use ($id, $time) {
            try {
                return array_map(fn($r) => ['name' => $r['name'], 'synced' => (bool) $r['backed_up'], 'added' => $time($r['created_at']),
                    'last_used' => $time($r['last_used_at'])], Passkeys::forUser($id));
            } catch (Throwable $e) {
                return [];
            }
        })(),
        'payments' => array_map(fn($r) => ['order_number' => $r['order_number'], 'plan' => $r['plan_name'], 'amount' => (float) $r['amount'],
            'currency' => $r['currency_code'], 'days' => (int) $r['duration_days'], 'status' => $r['status'], 'paid_with' => $r['gateway'],
            'date' => $time($r['created_at']), 'access_until' => $time($r['expires_at'])],
            $all("SELECT * FROM subscriptions WHERE user_id = ? ORDER BY id")),
        'orders' => array_map(fn($r) => ['order_number' => $r['order_number'], 'product' => $r['product_name'], 'items' => $json($r['items']),
            'buyer' => ['name' => $r['buyer_name'], 'email' => $r['buyer_email'], 'phone' => $r['buyer_phone']],
            'shipping' => $json($r['shipping']), 'your_answers' => $json($r['custom_fields']), 'total' => (float) $r['total'],
            'currency' => $r['currency_code'], 'status' => $r['status'], 'date' => $time($r['created_at'])],
            $all("SELECT * FROM orders WHERE user_id = ? ORDER BY id")),
        'support_tickets' => array_map(fn($r) => ['subject' => $r['subject'], 'message' => $r['message'], 'status' => $r['status'],
            'replies' => $json($r['replies']), 'opened' => $time($r['created_at'])],
            $all("SELECT * FROM support_tickets WHERE user_id = ? ORDER BY id")),
        'messages_to_you' => array_map(fn($r) => ['title' => $r['title'], 'body' => $r['body'], 'link' => $r['url'], 'sent' => $time($r['created_at'])],
            $all("SELECT * FROM notifications WHERE user_id = ? AND target_type = 'specific' ORDER BY id")),
        'api_keys' => array_map(fn($r) => ['name' => $r['name'], 'starts_with' => $r['prefix'], 'may' => $r['scope'], 'made' => $time($r['created_at']),
            'expires' => $time($r['expires_at']), 'last_used' => $time($r['last_used_at'])],
            $all("SELECT * FROM api_keys WHERE user_id = ? ORDER BY id")),
        'affiliate' => [
            'members_you_referred' => (int) ($all("SELECT COUNT(*) n FROM users WHERE affiliate_id = ?")[0]['n'] ?? 0),
            'commissions' => array_map(fn($r) => ['sale' => (float) $r['transaction_amount'], 'rate_percent' => (float) $r['commission_rate'],
                'commission' => (float) $r['commission_amount'], 'currency' => row_currency($r), 'paid_out' => !empty($r['payout_id']), 'date' => $time($r['created_at'])],
                $all("SELECT * FROM affiliate_earnings WHERE affiliate_id = ? ORDER BY id")),
            'payouts' => array_map(fn($r) => ['amount' => (float) $r['amount'], 'currency' => row_currency($r), 'status' => $r['status'], 'method' => $r['payout_method'],
                'notes' => $r['notes'], 'requested' => $time($r['created_at'])],
                $all("SELECT * FROM payouts WHERE user_id = ? ORDER BY id")),
        ],
        'team' => class_exists('Teams', false) ? Teams::export($id) : null,
        'usage' => class_exists('Limits', false) ? array_map(fn($r) => ['limit' => $r['limit_key'], 'period' => $r['period'] === 'all' ? 'in all' : $r['period'],
            'used' => (int) $r['used']], Limits::history($id)) : [],
    ];
    return $out;
}

function csrf()
{
    if (!isset($_SESSION['_csrf'])) {
        $_SESSION['_csrf'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['_csrf'];
}

function csrf_field()
{
    echo '<input type="hidden" name="_csrf" value="' . csrf() . '">';
}

function verify_csrf()
{
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        // Always try to decode JSON body into $_POST for convenience
        $input = json_decode(file_get_contents('php://input'), true);
        if ($input) {
            $_POST = array_merge($_POST, $input);
        }

        // Exclude specific routes from CSRF
        $uri = trim(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), '/');
        if (str_starts_with($uri, 'index.php')) {
            $uri = trim(substr($uri, 9), '/');
        }

        $excluded = [
            'subscription/callback',
            'subscription/webhook',
            'subscription/stripe-webhook',
            'store/callback',
            'store/webhook',
            'api/extension/login',
            'api/extension/logout'
        ];

        // Gateways added in payments/ report payments to pay/{id}/notify (and are verified there)
        // ...and mail programs post the one-click unsubscribe (RFC 8058); the address's token is the secret
        if (in_array($uri, $excluded) || preg_match('#^pay/[a-z][a-z0-9_]{0,31}/notify$#', $uri) || preg_match('#^unsubscribe/[a-f0-9]{32}$#', $uri)) {
            return;
        }

        $token = $_POST['_csrf'] ?? '';
        $expected = $_SESSION['_csrf'] ?? '';

        if (!is_string($token) || $token === '' || $expected === '' || !hash_equals($expected, $token)) {
            abort(419);
        }
    }
}

function checkRememberLogin()
{
    if (auth() || empty($_COOKIE[REMEMBER_COOKIE])) {
        return;
    }

    $raw = (string) $_COOKIE[REMEMBER_COOKIE];
    $parts = explode(':', $raw, 2);
    if (count($parts) !== 2 || !preg_match('/^[a-f0-9]{24}$/', $parts[0]) || !preg_match('/^[a-f0-9]{64}$/', $parts[1])) {
        remember_forget();
        return;
    }
    [$selector, $validator] = $parts;

    try {
        $stmt = db()->prepare("SELECT * FROM remember_tokens WHERE selector = ? AND expires_at > NOW()");
        $stmt->execute([$selector]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        return;
    }

    if (!$row || !hash_equals($row['validator_hash'], hash('sha256', $validator))) {
        remember_forget();
        return;
    }

    $user = User::find($row['user_id']);
    if (!$user) {
        remember_forget();
        return;
    }
    loginUser($user, 'remembered');
}

function checkMaintenance()
{
    if (setting('maintenance_enabled', '0') !== '1') {
        return;
    }

    $uri = trim(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), '/');
    if (str_starts_with($uri, 'index.php')) {
        $uri = trim(substr($uri, 9), '/');
    }

    $secret = setting('maintenance_secret', 'admin-access');
    $secretPath = "login/$secret";

    // If logged in but not admin, log out
    if (auth() && !hasRole('Admin')) {
        logoutUser();
        redirect(url(''));
    }

    // Allowed paths during maintenance: the admin's way in, and what payment services and the cron
    // job call (a payment that lands now must still be recorded, and buyers coming back see it)
    $allowed = [$secretPath, 'login/two-step', 'login/two-step/cancel', 'logout', 'run-cron',
        'subscription/callback', 'subscription/webhook', 'subscription/stripe-webhook',
        'store/callback', 'store/return', 'store/webhook'];

    if (in_array($uri, $allowed, true) || preg_match('#^pay/[A-Za-z0-9_-]+/(notify|return)$#', $uri)) {
        return;
    }

    // If on home, login or register, show maintenance (Unless Admin)
    $restricted = ['', 'login', 'register'];
    if (in_array($uri, $restricted) && !hasRole('Admin')) {
        view('home/maintenance');
        exit;
    }

    // For any other page, if not admin, redirect to maintenance (home)
    if (!hasRole('Admin')) {
        redirect(url(''));
    }
}

function isCampaignActive()
{
    if (setting('campaign_enabled', '0') !== '1') {
        return false;
    }

    $start = setting('campaign_start');
    $end = setting('campaign_end');

    if (!$start || !$end) {
        return false;
    }

    $now = time();
    return $now >= strtotime($start) && $now <= strtotime($end);
}

function getCampaignDiscounts()
{
    if (!isCampaignActive()) {
        return null;
    }

    return [
        'd30' => (int) setting('campaign_discount_30_89', '15'),
        'd90' => (int) setting('campaign_discount_90_179', '20'),
        'd180' => (int) setting('campaign_discount_180_364', '30'),
        'd365' => (int) setting('campaign_discount_365', '40')
    ];
}

// True when the user has the payout details filled in for their chosen payout method. Auto-payout
// generation skips affiliates without details — commission keeps accruing and carries forward until set.
function affiliate_has_payout_details($u)
{
    if (!is_array($u)) return false;
    switch ($u['payout_method'] ?? '') {
        case 'paypal': return !empty($u['paypal_email']);
        case 'wise':   return !empty($u['wise_email']);
        case 'crypto': return !empty($u['crypto_wallet_address']);
        case 'local_bank':
        case 'bank':
        default:       return !empty($u['bank_account_number']) && !empty($u['bank_account_holder']);
    }
}

// The unpaid balance an affiliate needs in $code before a payout is made in that currency. The default
// currency uses "affiliate_minimum_payout"; any other currency has its own amount in
// "affiliate_minimum_payouts" (JSON, code => amount), or no minimum when none is set. A number is never
// reused across currencies: a minimum of 50 means 50 dollars, not 50 yen.
function affiliate_min_payout($code): float
{
    $code = strtoupper(trim((string) $code));
    if ($code === '' || $code === strtoupper(default_currency()['code'])) {
        return max(0, (float) setting('affiliate_minimum_payout', '50'));
    }
    $map = json_decode((string) setting('affiliate_minimum_payouts', ''), true);
    if (is_array($map)) {
        foreach ($map as $k => $v) {
            if (strtoupper((string) $k) === $code && is_numeric($v)) {
                return max(0, (float) $v);
            }
        }
    }
    return 0.0;
}

// The currency a commission or payout row is in (rows always carry one from 1.4.0 on).
function row_currency($row): string
{
    $c = strtoupper(trim((string) ($row['currency_code'] ?? '')));
    return $c !== '' ? $c : strtoupper(default_currency()['code']);
}

// An affiliate's commissions added up per currency: ['USD' => 12.5, 'EUR' => 3.0], biggest first.
// $where adds conditions on affiliate_earnings, such as "AND payout_id IS NULL".
function affiliate_totals(int $affiliateId, string $where = '', array $params = []): array
{
    $stmt = db()->prepare("SELECT UPPER(currency_code) c, SUM(commission_amount) t FROM affiliate_earnings
        WHERE affiliate_id = ? $where GROUP BY UPPER(currency_code) ORDER BY t DESC");
    $stmt->execute(array_merge([$affiliateId], $params));
    $out = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $out[$r['c'] !== '' && $r['c'] !== null ? $r['c'] : strtoupper(default_currency()['code'])] = (float) $r['t'];
    }
    return $out;
}

// Amounts in different currencies, each in its own currency and never added together:
// "$12.50 · €3.00". With none, zero in $emptyCode (the viewer's currency by default).
function format_amounts(array $byCurrency, ?string $emptyCode = null, string $sep = ' · '): string
{
    $parts = [];
    foreach ($byCurrency as $code => $amount) {
        $parts[] = format_currency((float) $amount, (string) $code);
    }
    return $parts ? implode($sep, $parts) : format_currency(0, $emptyCode ?: current_currency_code());
}

// The same, escaped for a page, one currency per line.
function format_amounts_html(array $byCurrency, ?string $emptyCode = null): string
{
    return implode('<br>', array_map(fn($s) => htmlspecialchars($s, ENT_QUOTES, 'UTF-8'), explode("\x1f", format_amounts($byCurrency, $emptyCode, "\x1f"))));
}

function checkAndGeneratePayouts($location = 'system')
{
    if (setting('billing_enabled', '1') !== '1' || setting('affiliate_enabled', '1') !== '1') {
        return;
    }
    $payoutDay = (int) setting('affiliate_payout_day', '15');

    $today = new DateTime();
    $day = (int) $today->format('j');
    $monthYear = $today->format('Y-m');

    // Only run on the payout day or later
    if ($day < $payoutDay)
        return;

    // Cheap early-out (re-checked authoritatively under the lock below).
    if (setting('last_payout_run') === $monthYear)
        return;

    $db = db();

    // Serialize generation: this runs on every /affiliate page load AND cron, so without a lock two
    // concurrent hits on the payout day would both pass the guard and generate a DOUBLE set of payouts.
    // GET_LOCK(…, 0) = try once, non-blocking; a loser simply bails and lets the winner do the work.
    try {
        $locked = (int) $db->query("SELECT GET_LOCK('affiliate_payout_run', 0)")->fetchColumn();
    } catch (Throwable $e) {
        $locked = 0;
    }
    if ($locked !== 1) return;

    try {
        // Authoritative re-check with a FRESH DB read (setting() may be cached from before the winner
        // committed). If another process already marked this month done, we're a straggler — stop.
        $lr = $db->prepare("SELECT `value` FROM settings WHERE `key` = 'last_payout_run'");
        $lr->execute();
        if ($lr->fetchColumn() === $monthYear) return;

        // End of the previous cycle (day before payout day)
        $cycleEnd = clone $today;
        $cycleEnd->setDate((int) $today->format('Y'), (int) $today->format('m'), $payoutDay);
        $cycleEnd->modify('-1 day');
        $endOfCycle = $cycleEnd->format('Y-m-d 23:59:59');

        // Unpaid earnings (created on/before the cycle end) per affiliate and currency. Each currency is
        // paid on its own, once it clears that currency's minimum: amounts in different currencies are
        // never added together.
        $stmt = $db->prepare("
            SELECT affiliate_id, UPPER(currency_code) AS currency_code, SUM(commission_amount) as total
            FROM affiliate_earnings
            WHERE payout_id IS NULL AND created_at <= ?
            GROUP BY affiliate_id, UPPER(currency_code)
        ");
        $stmt->execute([$endOfCycle]);
        $eligible = array_filter($stmt->fetchAll(PDO::FETCH_ASSOC), function ($row) {
            $total = (float) $row['total'];
            return $total > 0 && $total >= affiliate_min_payout(row_currency($row));
        });

        $generated = 0;
        $skipped = 0;
        foreach ($eligible as $row) {
            $userId = $row['affiliate_id'];
            $amount = $row['total'];
            $code = row_currency($row);

            // Full payout-detail snapshot (all methods), matching manualPayout.
            $stmtUser = $db->prepare("SELECT payout_method, paypal_email, wise_email, crypto_wallet_address, crypto_network, bank_country, bank_swift_code, bank_name, bank_account_number, bank_account_holder FROM users WHERE id = ?");
            $stmtUser->execute([$userId]);
            $ui = $stmtUser->fetch(PDO::FETCH_ASSOC) ?: [];

            // Skip affiliates without payout details — commission stays unpaid and carries to the next cycle.
            if (!affiliate_has_payout_details($ui)) {
                $skipped++;
                continue;
            }

            // Create the payout AND link its earnings in ONE transaction, so a mid-way failure can never
            // leave a payout with unlinked earnings (which the next run would pay a SECOND time).
            $db->beginTransaction();
            try {
                $stmtPayout = $db->prepare("
                    INSERT INTO payouts (user_id, amount, currency_code, status, payout_method, paypal_email, wise_email, crypto_wallet_address, crypto_network, bank_country, bank_swift_code, bank_name, bank_account_number, bank_account_holder, created_at, updated_at)
                    VALUES (?, ?, ?, 'processing', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
                ");
                $stmtPayout->execute([
                    $userId,
                    $amount,
                    $code,
                    $ui['payout_method'] ?? 'local_bank',
                    $ui['paypal_email'] ?? '',
                    $ui['wise_email'] ?? '',
                    $ui['crypto_wallet_address'] ?? '',
                    $ui['crypto_network'] ?? '',
                    $ui['bank_country'] ?? '',
                    $ui['bank_swift_code'] ?? '',
                    $ui['bank_name'] ?? 'N/A',
                    $ui['bank_account_number'] ?? 'N/A',
                    $ui['bank_account_holder'] ?? 'N/A',
                ]);
                $payoutId = $db->lastInsertId();

                $stmtUpdate = $db->prepare("
                    UPDATE affiliate_earnings
                    SET payout_id = ?
                    WHERE affiliate_id = ? AND payout_id IS NULL AND created_at <= ? AND UPPER(currency_code) = ?
                ");
                $stmtUpdate->execute([$payoutId, $userId, $endOfCycle, $code]);
                $db->commit();
                $generated++;
            } catch (Throwable $e) {
                $db->rollBack();
                logSystemError('error', 'Payout generation failed for affiliate ' . $userId . ': ' . $e->getMessage(), __FILE__, __LINE__, $e->getTraceAsString());
            }
        }

        // Mark the month done only after a full pass (a crash mid-loop lets the remaining eligible run later).
        $stmtSetting = $db->prepare("INSERT INTO settings (`key`, `value`) VALUES ('last_payout_run', ?) ON DUPLICATE KEY UPDATE `value` = ?");
        $stmtSetting->execute([$monthYear, $monthYear]);

        logCronActivity('success', 'Generated ' . $generated . ' payouts' . ($skipped ? ', skipped ' . $skipped . ' (no payout details — carried forward)' : '') . '.', '0', $location, 'Payouts');
    } finally {
        try { $db->query("SELECT RELEASE_LOCK('affiliate_payout_run')"); } catch (Throwable $e) { /* ignore */ }
    }
}

/**
 * Send an email using SMTP or PHP mail()
 * @param array $config Optional configuration override [mailer, host, port, user, pass, encryption, from_email, from_name]
 * @return true|string Returns true on success, error message on failure.
 */
// One header value: no line breaks (they would start headers of their own), and anything beyond plain
// ASCII encoded (RFC 2047) so every mail program shows names and subjects in any language.
function mail_header_text($text): string
{
    $text = trim(preg_replace('/[\x00-\x1F\x7F]+/', ' ', (string) $text));
    if ($text === '' || !preg_match('/[^\x20-\x7E]/', $text)) {
        return $text;
    }
    if (function_exists('mb_encode_mimeheader')) {
        return mb_encode_mimeheader($text, 'UTF-8', 'B', "\r\n");
    }
    return '=?UTF-8?B?' . base64_encode($text) . '?=';
}

// "Name <address>" for From and To, with the name quoted or encoded as it needs.
function mail_address_header($email, $name = ''): string
{
    $name = trim(preg_replace('/[\x00-\x1F\x7F]+/', ' ', (string) $name));
    if ($name === '') {
        return '<' . $email . '>';
    }
    if (preg_match('/[^\x20-\x7E]/', $name)) {
        $name = mail_header_text($name);
    } elseif (preg_match('/[()<>\[\]:;@\\\\,."]/', $name)) {
        $name = '"' . addcslashes($name, '"\\') . '"';
    }
    return $name . ' <' . $email . '>';
}

// Send one HTML email, by PHP's mail() or over SMTP (Admin > Settings > Email), and log it.
// Returns true, or the reason it failed.
function send_mail($to, $subject, $body, $headers = [], $config = [], $templateSlug = null)
{
    $mailer = $config['mailer'] ?? setting('mail_mailer', 'mail');
    $fromName = $config['from_name'] ?? setting('mail_from_name', 'LaunchX');
    $fromEmail = trim((string) ($config['from_address'] ?? setting('mail_from_address', '')));
    $to = trim((string) $to);

    $status = 'success';
    $error = null;
    $socket = null;

    try {
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            throw new Exception('Not a valid recipient address.');
        }
        if (!filter_var($fromEmail, FILTER_VALIDATE_EMAIL)) {
            throw new Exception('Set the "From" address in Admin > Settings > Email.');
        }

        $fromDomain = substr(strrchr($fromEmail, '@'), 1);
        // Base64 keeps every line short and needs no dot-stuffing, whatever the HTML looks like
        $encodedBody = rtrim(chunk_split(base64_encode((string) $body), 76, "\r\n"));
        $common = [
            'From' => mail_address_header($fromEmail, $fromName),
            'Reply-To' => '<' . $fromEmail . '>',
            'Date' => date('r'),
            'Message-ID' => '<' . bin2hex(random_bytes(16)) . '@' . $fromDomain . '>',
            'MIME-Version' => '1.0',
            'Content-Type' => 'text/html; charset=UTF-8',
            'Content-Transfer-Encoding' => 'base64',
        ];
        foreach ((array) $headers as $k => $v) {
            $k = preg_replace('/[^A-Za-z0-9-]/', '', (string) $k);
            if ($k !== '') {
                $common[$k] = mail_header_text($v);
            }
        }
        $headerLines = '';
        foreach ($common as $k => $v) {
            $headerLines .= $k . ': ' . $v . "\r\n";
        }
        $subjectLine = mail_header_text($subject);

        if ($mailer === 'mail') {
            if (!@mail($to, $subjectLine, $encodedBody, rtrim($headerLines))) {
                throw new Exception('PHP mail() failed.');
            }
        } else {
            $host = trim((string) ($config['host'] ?? setting('mail_host')));
            $port = (int) ($config['port'] ?? setting('mail_port', '587'));
            $user = $config['user'] ?? setting('mail_username');
            $pass = $config['pass'] ?? setting('mail_password');
            $encryption = $config['encryption'] ?? setting('mail_encryption', 'tls');
            if ($host === '' || $port <= 0) {
                throw new Exception('Set the SMTP host and port in Admin > Settings > Email.');
            }

            $socket = @fsockopen(($encryption === 'ssl' ? 'ssl://' : '') . $host, $port, $errno, $errstr, 10);
            if (!$socket) {
                throw new Exception("Connection failed: $errstr ($errno)");
            }
            stream_set_timeout($socket, 20);

            $read = function ($expect) use ($socket) {
                $data = '';
                while (($line = fgets($socket, 1024)) !== false) {
                    $data .= $line;
                    if (substr($line, 3, 1) === ' ') {
                        break;
                    }
                }
                if (!in_array(substr($data, 0, 3), array_map('strval', (array) $expect), true)) {
                    throw new Exception('Unexpected answer from the mail server: ' . trim($data !== '' ? $data : '(none, timed out)'));
                }
                return $data;
            };
            $write = function ($line) use ($socket) {
                fwrite($socket, $line . "\r\n");
            };

            $helo = parse_url(BASE_URL, PHP_URL_HOST) ?: (gethostname() ?: 'localhost');
            $read(220);
            $write('EHLO ' . $helo);
            $read(250);
            if ($encryption === 'tls') {
                $write('STARTTLS');
                $read(220);
                if (!stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                    throw new Exception('TLS negotiation failed.');
                }
                $write('EHLO ' . $helo);
                $read(250);
            }
            if (!empty($user)) {
                $write('AUTH LOGIN');
                $read(334);
                $write(base64_encode((string) $user));
                $read(334);
                $write(base64_encode((string) $pass));
                $read(235);
            }
            $write('MAIL FROM:<' . $fromEmail . '>');
            $read(250);
            $write('RCPT TO:<' . $to . '>');
            $read([250, 251]);
            $write('DATA');
            $read(354);
            $write('To: <' . $to . ">\r\nSubject: " . $subjectLine . "\r\n" . $headerLines . "\r\n" . $encodedBody . "\r\n.");
            $read(250);
            $write('QUIT');
        }
    } catch (Throwable $e) {
        $status = 'failed';
        $error = $e->getMessage();
    }
    if ($socket) {
        fclose($socket);
    }

    // LOG TO DATABASE
    try {
        $stmt = db()->prepare("INSERT INTO email_logs (recipient, subject, template_slug, status, error_message) VALUES (?, ?, ?, ?, ?)");
        $stmt->execute([$to, (string) $subject, $templateSlug, $status, $error]);
    } catch (Exception $e) {
        error_log("Failed to log email: " . $e->getMessage());
    }

    return $status === 'success' ? true : $error;
}

/**
 * Send an email based on a database template.
 */
// The language an email to this address goes out in: $data['locale'] when given; a member's own
// language (or the default); otherwise the language of the page that sent it (a guest buying, an
// invite to someone without an account).
function mail_locale($to, array $data = []): string
{
    $asked = $data['locale'] ?? null;
    if (is_string($asked) && isset(available_locales()[$asked])) {
        return $asked;
    }
    try {
        $s = db()->prepare("SELECT locale FROM users WHERE email = ? LIMIT 1");
        $s->execute([(string) $to]);
        $row = $s->fetch(PDO::FETCH_ASSOC);
        if ($row) {
            return user_locale($row);
        }
    } catch (Throwable $e) {
        // before migration 016: no language column yet
    }
    return current_locale();
}

// A template's subject and body for one address, in its language when the template has a copy in
// it (Admin > Emails), with the {{placeholders}} filled. Null when there's no such template.
function email_template_render($to, $templateSlug, array $data = []): ?array
{
    $stmt = db()->prepare("SELECT * FROM email_templates WHERE slug = ?");
    $stmt->execute([$templateSlug]);
    $template = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$template) {
        error_log("Email template not found: $templateSlug");
        return null;
    }
    $subject = $template['subject'];
    $body = $template['body'];

    $locale = mail_locale($to, $data);
    unset($data['locale']);
    if ($locale !== 'en') {
        try {
            $tr = db()->prepare("SELECT subject, body FROM email_template_translations WHERE template_id = ? AND locale = ?");
            $tr->execute([$template['id'], $locale]);
            if (($copy = $tr->fetch(PDO::FETCH_ASSOC)) && trim((string) $copy['body']) !== '') {
                $subject = trim((string) $copy['subject']) !== '' ? $copy['subject'] : $subject;
                $body = $copy['body'];
            }
        } catch (Throwable $e) {
            // before migration 016
        }
    }

    // Global defaults
    if (!isset($data['app_name'])) {
        $data['app_name'] = setting('app_name', 'LaunchX');
    }
    foreach ($data as $key => $val) {
        $subject = str_replace('{{' . $key . '}}', (string) $val, $subject);
        $body = str_replace('{{' . $key . '}}', (string) $val, $body);
    }
    return [$subject, $body];
}

function send_template_mail($to, $templateSlug, $data = [])
{
    $mail = email_template_render($to, $templateSlug, $data);
    if ($mail === null) {
        return false;
    }
    return send_mail($to, $mail[0], $mail[1], [], [], $templateSlug);
}

/**
 * True only if $fn exists AND is not listed in php.ini disable_functions.
 * function_exists() alone can return true for disabled built-ins on some setups,
 * so we also consult disable_functions. Shared by the mailer and BackupController.
 */
function php_function_enabled(string $fn): bool
{
    if (!function_exists($fn)) {
        return false;
    }
    $disabled = array_map('trim', explode(',', strtolower((string) ini_get('disable_functions'))));
    return !in_array(strtolower($fn), $disabled, true);
}

/**
 * Send an email in the background to avoid blocking the main thread.
 * The message goes into a file only this app reads, and the command line carries nothing but that
 * file's name: nothing a visitor typed (a name, a subject) ever reaches a shell. When popen() is
 * disabled (aaPanel / shared hosting), it sends synchronously instead.
 */
function send_mail_bg($to, $subject, $body, $templateSlug = null)
{
    if (!php_function_enabled('popen')) {
        return send_mail($to, $subject, $body, [], [], $templateSlug);
    }

    $tempDir = ROOT_PATH . '/tmp';
    if (!is_dir($tempDir)) {
        @mkdir($tempDir, 0700, true);
    }
    $job = $tempDir . '/mail_' . bin2hex(random_bytes(12)) . '.json';
    $saved = @file_put_contents($job, json_encode(['to' => (string) $to, 'subject' => (string) $subject, 'body' => (string) $body, 'template' => $templateSlug]), LOCK_EX);
    if ($saved === false) {
        return send_mail($to, $subject, $body, [], [], $templateSlug);
    }
    @chmod($job, 0600);

    $args = escapeshellarg(php_cli_binary()) . ' ' . escapeshellarg(ROOT_PATH . '/scripts/mailer.php') . ' ' . escapeshellarg($job);
    $cmd = PHP_OS_FAMILY === 'Windows' ? 'start /B "" ' . $args : $args . ' > /dev/null 2>&1 &';
    $p = @popen($cmd, 'r');
    if ($p === false) {
        @unlink($job);
        return send_mail($to, $subject, $body, [], [], $templateSlug);
    }
    pclose($p);
    return true;
}

// The command-line PHP, for jobs started in the background (mail, backups). Under PHP-FPM or a web
// server module, PHP_BINARY is the server's own program, which can't run a script. config.php's
// PHP_CLI_PATH wins when set.
function php_cli_binary(): string
{
    if (defined('PHP_CLI_PATH') && PHP_CLI_PATH !== '') {
        return PHP_CLI_PATH;
    }
    $bin = (string) PHP_BINARY;
    if ($bin !== '' && (PHP_SAPI === 'cli' || PHP_SAPI === 'cli-server' || preg_match('/^php(\d+(\.\d+)?)?(\.exe)?$/i', basename($bin)))) {
        return $bin;
    }
    $exe = PHP_OS_FAMILY === 'Windows' ? '.exe' : '';
    foreach ([PHP_BINDIR, '/usr/bin', '/usr/local/bin'] as $dir) {
        foreach (['php' . PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION, 'php' . PHP_MAJOR_VERSION . PHP_MINOR_VERSION, 'php'] as $name) {
            $path = $dir . DIRECTORY_SEPARATOR . $name . $exe;
            if (@is_file($path) && @is_executable($path)) {
                return $path;
            }
        }
    }
    return 'php' . $exe;
}

// Save an uploaded image (favicon, sharing banner, product picture…) as public/<path>.<ext>, where
// <path> comes from the code (e.g. 'assets/favicon'), never from the uploader. The file's contents
// decide its type, not its name, and only the listed raster types are taken: an SVG, or an HTML file
// renamed .png, would run scripts on this site when opened. Returns the stored path under public/
// ('uploads/brand/favicon.png'), null when nothing was sent, or false with $problem set when refused.
function store_uploaded_image(string $field, string $path, array $allowed, string $label, ?string &$problem = null, int $maxBytes = 5242880)
{
    $file = $_FILES[$field] ?? null;
    if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    $types = [
        'png' => IMAGETYPE_PNG, 'jpg' => IMAGETYPE_JPEG, 'webp' => IMAGETYPE_WEBP,
        'gif' => IMAGETYPE_GIF, 'ico' => IMAGETYPE_ICO,
    ];
    $list = strtoupper(implode(', ', $allowed));
    if ($file['error'] === UPLOAD_ERR_INI_SIZE || $file['error'] === UPLOAD_ERR_FORM_SIZE || ($file['size'] ?? 0) > $maxBytes) {
        $problem = "$label wasn't saved: the file is larger than " . round($maxBytes / 1048576) . ' MB.';
        return false;
    }
    if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
        $problem = "$label wasn't saved: the upload didn't finish. Please try again.";
        return false;
    }
    $info = @getimagesize($file['tmp_name']);
    $ext = $info ? array_search($info[2], $types, true) : false;
    if ($ext === false || !in_array($ext, $allowed, true)) {
        $problem = "$label wasn't saved: please choose a $list image.";
        return false;
    }
    $path = trim(preg_replace('#[^A-Za-z0-9/_-]#', '', $path), '/');
    $full = ROOT_PATH . "/public/$path.$ext";
    if (!is_dir(dirname($full))) {
        @mkdir(dirname($full), 0755, true);
    }
    if ($path === '' || !move_uploaded_file($file['tmp_name'], $full)) {
        $problem = "$label wasn't saved: the server couldn't write to public/" . dirname($path) . '.';
        return false;
    }
    @chmod($full, 0644);
    return "$path.$ext";
}

// The visitor's country for the traffic report. Behind Cloudflare it comes from the CF-IPCountry
// header. Otherwise, only when Settings has an IPinfo token, the address is looked up at IPinfo over
// HTTPS, once per visitor session, with a short time limit so the page never waits long. With
// neither, no visitor's address is sent anywhere and the country is 'Unknown'.
function visitor_country(string $ip): string
{
    $cf = strtoupper(trim((string) ($_SERVER['HTTP_CF_IPCOUNTRY'] ?? '')));
    if (preg_match('/^[A-Z]{2}$/', $cf) && $cf !== 'XX' && $cf !== 'T1') {
        return country_name($cf);
    }
    if (isset($_SESSION['visitor_country']) && is_string($_SESSION['visitor_country'])) {
        return $_SESSION['visitor_country'];
    }
    $country = 'Unknown';
    $token = trim((string) setting('ipinfo_token', ''));
    if ($token !== '' && function_exists('curl_init')
        && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
        $ch = curl_init('https://api.ipinfo.io/lite/' . rawurlencode($ip));
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 2,
            CURLOPT_TIMEOUT => 2,
            CURLOPT_HTTPHEADER => ['Accept: application/json', 'Authorization: Bearer ' . $token],
        ]);
        $data = json_decode((string) curl_exec($ch), true);
        curl_close($ch);
        if (is_array($data) && is_string($data['country_code'] ?? null) && preg_match('/^[A-Z]{2}$/', $data['country_code'])) {
            $country = country_name($data['country_code']);
        } elseif (is_array($data) && is_string($data['country'] ?? null) && $data['country'] !== '') {
            $country = mb_substr($data['country'], 0, 64);
        }
    }
    $_SESSION['visitor_country'] = $country;
    return $country;
}

// A country's English name from its two-letter code (ISO 3166-1), or the code when PHP's intl
// extension isn't there to name it.
function country_name(string $code): string
{
    $code = strtoupper($code);
    if (class_exists('Locale')) {
        $name = Locale::getDisplayRegion('-' . $code, 'en');
        if (is_string($name) && $name !== '' && $name !== $code) {
            return $name;
        }
    }
    return $code;
}

// Every country: ISO code => [English name, calling code], by name (data/countries.php).
function countries(): array
{
    static $list = null;
    if ($list === null) {
        $list = require ROOT_PATH . '/data/countries.php';
        if (class_exists('Collator')) {
            $col = new Collator('en');
            uasort($list, fn($a, $b) => $col->compare($a[0], $b[0]));
        } else {
            uasort($list, fn($a, $b) => strcmp($a[0], $b[0]));
        }
    }
    return $list;
}

// The country to start a phone field on: the visitor's, when Cloudflare says it, else the site's
// (Settings > General > Default country).
function default_country(): string
{
    $cf = strtoupper(trim((string) ($_SERVER['HTTP_CF_IPCOUNTRY'] ?? '')));
    if (isset(countries()[$cf])) {
        return $cf;
    }
    $site = strtoupper((string) setting('default_country', 'US'));
    return isset(countries()[$site]) ? $site : 'US';
}

// A phone number in international (E.164) form, such as +14155550123, or null when it isn't one.
// $raw may already be international (+44 20 7946 0958, or 0044...), or national for $country
// (020 7946 0958 for GB): then the trunk 0 is dropped, except where it belongs to the number.
function phone_e164(string $country, string $raw): ?string
{
    $raw = trim($raw);
    if ($raw === '' || strlen($raw) > 40 || preg_match('/[^0-9+\s().\/-]/', $raw)) {
        return null;
    }
    $digits = preg_replace('/\D+/', '', $raw);
    if (str_starts_with($raw, '+')) {
        $full = $digits;
    } elseif (str_starts_with($digits, '00')) {
        $full = substr($digits, 2);
    } else {
        $country = strtoupper($country);
        $c = countries()[$country] ?? null;
        if ($c === null) {
            return null;
        }
        if (!in_array($country, ['IT', 'VA', 'SM', 'CI'], true)) {
            $digits = preg_replace('/^0/', '', $digits);
        }
        $full = $c[1] . $digits;
    }
    $len = strlen($full);
    return ($len >= 7 && $len <= 15 && $full[0] !== '0') ? '+' . $full : null;
}

// An international number split back into [country, national digits], for a phone field to show.
// Where countries share a calling code, the visitor's own (or the main one) is chosen.
function phone_split(?string $e164): array
{
    $e164 = trim((string) $e164);
    $digits = preg_replace('/\D+/', '', $e164);
    $pref = default_country();
    if ($digits === '' || !str_starts_with($e164, '+')) {
        return [$pref, $digits];
    }
    $main = ['1' => 'US', '7' => 'RU', '39' => 'IT', '44' => 'GB', '47' => 'NO', '61' => 'AU', '212' => 'MA',
        '262' => 'RE', '358' => 'FI', '590' => 'GP', '599' => 'CW'];
    for ($n = 3; $n >= 1; $n--) {
        $code = substr($digits, 0, $n);
        $matches = array_keys(array_filter(countries(), fn($c) => $c[1] === $code));
        if ($matches) {
            $iso = in_array($pref, $matches, true) ? $pref : ($main[$code] ?? $matches[0]);
            return [$iso, substr($digits, $n)];
        }
    }
    return [$pref, $digits];
}

// Where a new member signs up from, for broadcasts by country: their phone number's country when
// they gave one, else the visitor's (Cloudflare's header, or IPinfo when it's set up). Null when unknown.
function signup_country(?string $phoneCountry = null): ?string
{
    $all = countries();
    $cc = strtoupper(trim((string) $phoneCountry));
    if ($cc !== '' && isset($all[$cc])) {
        return $cc;
    }
    $cf = strtoupper(trim((string) ($_SERVER['HTTP_CF_IPCOUNTRY'] ?? '')));
    if ($cf !== '' && isset($all[$cf])) {
        return $cf;
    }
    if (trim((string) setting('ipinfo_token', '')) !== '' && function_exists('visitor_country')) {
        $name = visitor_country(client_ip());
        foreach ($all as $code => $c) {
            if (strcasecmp($c[0], $name) === 0) {
                return $code;
            }
        }
    }
    return null;
}

// The theme colour the admin chose (Settings > Appearance), as #rrggbb. Anything else stored there
// gives the default, so the setting can never add CSS of its own to a page.
function theme_accent(): string
{
    $c = trim((string) setting('theme_color', '#2563eb'));
    if (preg_match('/^#([0-9a-f])([0-9a-f])([0-9a-f])$/i', $c, $m)) {
        $c = "#$m[1]$m[1]$m[2]$m[2]$m[3]$m[3]";
    }
    return preg_match('/^#[0-9a-f]{6}$/i', $c) ? strtolower($c) : '#2563eb';
}

// Readable versions of a theme colour, whatever it is. 'fill' is for buttons and badges with white
// text on them; 'ink_light' and 'ink_dark' are for text in that colour on light and dark pages. Each
// is the colour made just dark (or light) enough for 4.5:1 contrast, the WCAG AA level for text.
function theme_accent_shades(string $hex): array
{
    $rgb = array_map('hexdec', str_split(ltrim($hex, '#'), 2));
    $lum = function (array $c) {
        $f = function ($v) {
            $v /= 255;
            return $v <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
        };
        return 0.2126 * $f($c[0]) + 0.7152 * $f($c[1]) + 0.0722 * $f($c[2]);
    };
    $ratio = function (array $a, array $b) use ($lum) {
        $x = $lum($a);
        $y = $lum($b);
        return (max($x, $y) + 0.05) / (min($x, $y) + 0.05);
    };
    // Step the colour toward $to until it reads against $bg.
    $shade = function (array $to, array $bg) use ($rgb, $ratio) {
        for ($t = 0; $t <= 1.0001; $t += 0.02) {
            $c = array_map(fn($v, $w) => (int) round($v + ($w - $v) * $t), $rgb, $to);
            if ($ratio($c, $bg) >= 4.5) {
                return $c;
            }
        }
        return $to;
    };
    $hexOf = fn(array $c) => sprintf('#%02x%02x%02x', ...$c);
    return [
        'fill' => $hexOf($shade([0, 0, 0], [255, 255, 255])),
        'ink_light' => $hexOf($shade([0, 0, 0], [229, 231, 235])),   // worst case: a soft tint on a light page
        'ink_dark' => $hexOf($shade([255, 255, 255], [42, 45, 58])),  // worst case: a soft tint on a dark page
    ];
}

/**
 * Send a templated email in the background.
 */
function send_template_mail_bg($to, $templateSlug, $data = [])
{
    $mail = email_template_render($to, $templateSlug, $data);
    if ($mail === null) {
        return false;
    }
    return send_mail_bg($to, $mail[0], $mail[1], $templateSlug);
}

/**
 * Log cron job activity to the database.
 */
function logCronActivity($status, $message, $executionTime, $location, $jobName)
{
    try {
        $db = db();
        $stmt = $db->prepare("INSERT INTO cron_logs (status, message, execution_time, ip_address, user_agent, location, job_name) VALUES (?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([
            $status,
            is_array($message) ? json_encode($message) : $message,
            $executionTime . 's',
            $_SERVER['REMOTE_ADDR'] ?? 'Unknown',
            $_SERVER['HTTP_USER_AGENT'] ?? 'Unknown',
            $location,
            $jobName
        ]);
    } catch (Exception $e) {
        error_log("Cron Logging failed: " . $e->getMessage());
    }
}

// Initialize dynamic timezone from database
$appTimezone = (string) setting('app_timezone', 'UTC');
date_default_timezone_set(in_array($appTimezone, timezone_identifiers_list(), true) ? $appTimezone : 'UTC');

// Sync MySQL session timezone with PHP
try {
    db()->exec("SET time_zone = '" . date('P') . "'");
} catch (Exception $e) {
    // Some MySQL servers might not have timezone support enabled, ignore if failed
    error_log("MySQL timezone sync failed: " . $e->getMessage());
}

/**
 * Send a server-side event to Meta Conversion API (CAPI)
 */
function send_meta_capi_event($eventName, $customData = [], $userData = [])
{
    $pixelId = setting('meta_pixel_id_registered');
    $accessToken = setting('meta_capi_token_registered');
    $testCode = setting('meta_test_event_registered');

    // Handle Paid Audience
    $paidEnabled = setting('meta_pixel_paid_enabled', '0') === '1';
    if ($paidEnabled && !empty($userData['is_paid'])) {
        $pId = setting('meta_pixel_id_paid');
        $pToken = setting('meta_capi_token_paid');
        if (!empty($pId) && !empty($pToken)) {
            $pixelId = $pId;
            $accessToken = $pToken;
            $testCode = setting('meta_test_event_paid');
        }
    }

    if (!$pixelId || !$accessToken)
        return false;

    $event = [
        'event_name' => $eventName,
        'event_time' => time(),
        // The order number, as the browser's Purchase carries it, so Meta counts the two once
        'event_id' => isset($customData['order_id']) && $customData['order_id'] !== '' ? (string) $customData['order_id'] : bin2hex(random_bytes(8)),
        'action_source' => 'website',
        'user_data' => array_filter([
            'em' => !empty($userData['email']) ? [hash('sha256', strtolower(trim($userData['email'])))] : null,
            'fn' => !empty($userData['fn']) ? [hash('sha256', strtolower(trim($userData['fn'])))] : null,
            'ln' => !empty($userData['ln']) ? [hash('sha256', strtolower(trim($userData['ln'])))] : null,
            'client_ip_address' => $_SERVER['REMOTE_ADDR'] ?? '',
            'client_user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? '',
        ]),
        'custom_data' => $customData,
    ];
    return meta_capi_send($pixelId, $accessToken, $event, (string) $testCode);
}

// The Graph API version for Meta's Conversions API. Meta retires each version about two years after
// it comes out (calls then go to the oldest one still running); config.php can set a newer one.
if (!defined('META_GRAPH_VERSION')) {
    define('META_GRAPH_VERSION', 'v23.0');
}

// Send one event to Meta's Conversions API. The access token goes in the request body, as Meta's
// documentation shows, never in the address, where proxies and server logs would keep it.
function meta_capi_send($pixelId, $token, array $event, string $testCode = '')
{
    $pixelId = trim((string) $pixelId);
    if (!ctype_digit($pixelId) || trim((string) $token) === '') {
        return false;
    }
    $fields = ['data' => json_encode([$event]), 'access_token' => trim((string) $token)];
    if ($testCode !== '') {
        $fields['test_event_code'] = $testCode;
    }
    $ch = curl_init('https://graph.facebook.com/' . META_GRAPH_VERSION . "/{$pixelId}/events");
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query($fields),
        CURLOPT_CONNECTTIMEOUT => 3,
        CURLOPT_TIMEOUT => 5,
    ]);
    $response = curl_exec($ch);
    curl_close($ch);
    return $response;
}

/**
 * Send a server-side event to TikTok Events API
 */
function send_tiktok_capi_event($eventName, $properties = [], $userData = [])
{
    $pixelId = setting('tiktok_pixel_id_registered');
    $accessToken = setting('tiktok_access_token_registered');
    $testCode = setting('tiktok_test_event_registered');

    // Handle Paid Audience
    $paidEnabled = setting('meta_pixel_paid_enabled', '0') === '1'; // Using same toggle
    if ($paidEnabled && !empty($userData['is_paid'])) {
        $pId = setting('tiktok_pixel_id_paid');
        $pToken = setting('tiktok_access_token_paid');
        if (!empty($pId) && !empty($pToken)) {
            $pixelId = $pId;
            $accessToken = $pToken;
            $testCode = setting('tiktok_test_event_paid');
        }
    }

    if (!$pixelId || !$accessToken)
        return false;

    $url = "https://business-api.tiktok.com/open_api/v1.3/pixel/track/";

    $clientIp = $_SERVER['REMOTE_ADDR'] ?? '';
    $clientUa = $_SERVER['HTTP_USER_AGENT'] ?? '';

    $payload = [
        'pixel_code' => $pixelId,
        'event' => $eventName,
        'event_id' => !empty($properties['order_id']) ? $properties['order_id'] : uniqid(),
        'timestamp' => date('c'),
        'context' => [
            'user' => array_filter([
                'email' => !empty($userData['email']) ? hash('sha256', strtolower(trim($userData['email']))) : null,
                'ip' => $clientIp,
                'user_agent' => $clientUa,
            ])
        ],
        'properties' => $properties
    ];

    if ($testCode) {
        $payload['test_event_code'] = $testCode;
    }

    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Content-Type: application/json',
        "Access-Token: {$accessToken}"
    ]);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 3);
    curl_setopt($ch, CURLOPT_TIMEOUT, 5);
    $response = curl_exec($ch);
    curl_close($ch);

    return $response;
}

// Per-product server-side CAPI with an EXPLICIT pixel + token (independent of the global pixels).
// Used by the Store so each product fires Purchase to its own Meta pixel.
function store_capi_meta($pixelId, $token, $eventName, $value, $currency, $orderId, $userData = [])
{
    return meta_capi_send($pixelId, $token, [
        'event_name' => $eventName,
        'event_time' => time(),
        'event_id' => (string) $orderId,
        'action_source' => 'website',
        'user_data' => array_filter([
            'em' => !empty($userData['email']) ? [hash('sha256', strtolower(trim($userData['email'])))] : null,
            'fn' => !empty($userData['fn']) ? [hash('sha256', strtolower(trim($userData['fn'])))] : null,
            'ln' => !empty($userData['ln']) ? [hash('sha256', strtolower(trim($userData['ln'])))] : null,
            'client_ip_address' => $_SERVER['REMOTE_ADDR'] ?? '',
            'client_user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? '',
        ]),
        'custom_data' => ['value' => round((float) $value, 2), 'currency' => $currency, 'order_id' => (string) $orderId],
    ]);
}

function store_capi_tiktok($pixelId, $token, $eventName, $value, $currency, $orderId, $userData = [])
{
    if (empty($pixelId) || empty($token)) {
        return false;
    }
    $payload = [
        'pixel_code' => $pixelId,
        'event' => $eventName,
        'event_id' => (string) $orderId,
        'timestamp' => date('c'),
        'context' => ['user' => array_filter([
            'email' => !empty($userData['email']) ? hash('sha256', strtolower(trim($userData['email']))) : null,
            'ip' => $_SERVER['REMOTE_ADDR'] ?? '',
            'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? '',
        ])],
        'properties' => ['value' => round((float) $value, 2), 'currency' => $currency, 'content_id' => (string) $orderId],
    ];
    $ch = curl_init("https://business-api.tiktok.com/open_api/v1.3/pixel/track/");
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json', "Access-Token: {$token}"]);
    curl_setopt($ch, CURLOPT_TIMEOUT, 5);
    $r = curl_exec($ch);
    curl_close($ch);
    return $r;
}

function handleAffiliateTracking()
{
    // Only track if the program is enabled
    if (setting('affiliate_enabled', '1') !== '1') {
        return;
    }

    $isPersistent = (setting('affiliate_cookies_enabled', '1') === '1');

    if (isset($_GET['i']) && !empty($_GET['i'])) {
        $tag = $_GET['i'];

        // Verify if the affiliate tag actually exists in our database
        $stmt = db()->prepare("SELECT id FROM users WHERE affiliate_tag = ? LIMIT 1");
        $stmt->execute([$tag]);
        $exists = $stmt->fetchColumn();

        if ($exists) {
            // If persistent is ON, set expiry based on duration. If OFF, set as session cookie (0).
            $duration = $isPersistent ? (int) setting('affiliate_cookie_duration', '30') : 0;
            $expiry = $duration > 0 ? time() + ($duration * 86400) : 0;

            setcookie('aff_tag', $tag, $expiry, "/");
            $_COOKIE['aff_tag'] = $tag;
        }
    } else {
        // If not persistent and no 'i' in URL, clear any existing affiliate cookie
        if (!$isPersistent && isset($_COOKIE['aff_tag'])) {
            setcookie('aff_tag', '', time() - 3600, "/");
            unset($_COOKIE['aff_tag']);
        }
    }
}

// ---- Two-step sign-in -------------------------------------------------------------------------
// A code from an authenticator app (TOTP, RFC 6238: 6 digits, 30 seconds, SHA-1, as every app
// reads it), or one of ten single-use recovery codes. Turned on from the profile page.

function base32_encode(string $bytes): string
{
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $bits = '';
    foreach (str_split($bytes) as $c) {
        $bits .= str_pad(decbin(ord($c)), 8, '0', STR_PAD_LEFT);
    }
    $out = '';
    foreach (str_split($bits, 5) as $chunk) {
        $out .= $alphabet[bindec(str_pad($chunk, 5, '0'))];
    }
    return $out;
}

function base32_decode(string $text): string
{
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $bits = '';
    foreach (str_split(strtoupper(preg_replace('/[^A-Za-z2-7]/', '', $text))) as $c) {
        $bits .= str_pad(decbin(strpos($alphabet, $c)), 5, '0', STR_PAD_LEFT);
    }
    $out = '';
    foreach (str_split($bits, 8) as $byte) {
        if (strlen($byte) === 8) {
            $out .= chr(bindec($byte));
        }
    }
    return $out;
}

// The 6-digit code for a secret at a 30-second step
function totp_code(string $secret, int $step): string
{
    $hash = hash_hmac('sha1', pack('N2', 0, $step), base32_decode($secret), true);
    $o = ord($hash[19]) & 0x0F;
    $n = ((ord($hash[$o]) & 0x7F) << 24) | (ord($hash[$o + 1]) << 16) | (ord($hash[$o + 2]) << 8) | ord($hash[$o + 3]);
    return str_pad((string) ($n % 1000000), 6, '0', STR_PAD_LEFT);
}

// The step a code matches (now, or 30 seconds either side, for clocks a little off), or null.
// A step at or before $lastStep is refused: a code works once.
function totp_match(string $secret, string $code, ?int $lastStep = null): ?int
{
    $code = preg_replace('/\D/', '', $code);
    if (strlen($code) !== 6) {
        return null;
    }
    $now = intdiv(time(), 30);
    foreach ([0, -1, 1] as $d) {
        $step = $now + $d;
        if (($lastStep === null || $step > $lastStep) && hash_equals(totp_code($secret, $step), $code)) {
            return $step;
        }
    }
    return null;
}

// (The signed-in copy of a user in the session has no secret in it, only totp_enabled_at.)
function twofa_enabled(?array $user): bool
{
    return $user && !empty($user['totp_enabled_at']);
}

// A 6-digit code from an app, as opposed to a recovery code
function twofa_is_app_code(string $code): bool
{
    return (bool) preg_match('/^\d{6}$/', preg_replace('/[\s-]/', '', $code));
}

function twofa_recovery_left(int $userId): int
{
    $s = db()->prepare("SELECT recovery_codes FROM users WHERE id = ?");
    $s->execute([$userId]);
    return count(json_decode((string) $s->fetchColumn(), true) ?: []);
}

// Two-step sign-in off for this user, as when they turn it off or an admin resets it
function twofa_clear(int $userId): void
{
    db()->prepare("UPDATE users SET totp_secret = NULL, totp_enabled_at = NULL, totp_last_step = NULL, recovery_codes = NULL WHERE id = ?")
        ->execute([$userId]);
}

// Admins must use two-step sign-in when Admin > Settings > Two-step sign-in says so
function twofa_required_for(?array $user): bool
{
    return $user && ($user['role'] ?? '') === 'Admin' && setting('twofa_admins_required', '0') === '1';
}

// The address an authenticator app reads from the QR code
function totp_uri(string $secret, string $email): string
{
    $issuer = (string) setting('app_name', 'LaunchX');
    return 'otpauth://totp/' . rawurlencode($issuer . ':' . $email) . '?' . http_build_query([
        'secret' => $secret, 'issuer' => $issuer, 'algorithm' => 'SHA1', 'digits' => 6, 'period' => 30,
    ], '', '&', PHP_QUERY_RFC3986);
}

// Ten new recovery codes: returns them to show once; keeps only their hashes
function twofa_new_recovery_codes(int $userId): array
{
    $codes = [];
    for ($i = 0; $i < 10; $i++) {
        $c = strtolower(base32_encode(random_bytes(5)));   // 8 characters
        $codes[] = substr($c, 0, 4) . '-' . substr($c, 4, 4);
    }
    db()->prepare("UPDATE users SET recovery_codes = ? WHERE id = ?")
        ->execute([json_encode(array_map(fn($c) => hash('sha256', str_replace('-', '', $c)), $codes)), $userId]);
    return $codes;
}

// A code (from the app, or a recovery code, used up) checks out for this user
function twofa_check(array $user, string $code): bool
{
    $code = strtolower(trim($code));
    if ($code === '' || empty($user['totp_secret'])) {
        return false;
    }
    if (twofa_is_app_code($code)) {
        $step = totp_match((string) $user['totp_secret'], $code, isset($user['totp_last_step']) ? (int) $user['totp_last_step'] : null);
        if ($step === null) {
            return false;
        }
        // Only one sign-in per code, even from two places at once
        $s = db()->prepare("UPDATE users SET totp_last_step = ? WHERE id = ? AND (totp_last_step IS NULL OR totp_last_step < ?)");
        $s->execute([$step, $user['id'], $step]);
        return $s->rowCount() === 1;
    }
    $hash = hash('sha256', preg_replace('/[^a-z0-9]/', '', $code));
    $db = db();
    $db->beginTransaction();
    $s = $db->prepare("SELECT recovery_codes FROM users WHERE id = ? FOR UPDATE");
    $s->execute([$user['id']]);
    $left = json_decode((string) $s->fetchColumn(), true) ?: [];
    $at = array_search($hash, $left, true);
    if ($at === false) {
        $db->commit();
        return false;
    }
    unset($left[$at]);
    $db->prepare("UPDATE users SET recovery_codes = ? WHERE id = ?")->execute([json_encode(array_values($left)), $user['id']]);
    $db->commit();
    return true;
}

// After the password (or a sign-in provider): with two-step sign-in on, ask for the code first.
// Nothing is signed in until it's given, within 10 minutes.
function twofa_begin(array $user, bool $remember = false): void
{
    if (!twofa_enabled($user)) {
        return;
    }
    if (session_status() === PHP_SESSION_ACTIVE && !headers_sent()) {
        session_regenerate_id(true);
    }
    $_SESSION['twofa_pending'] = ['id' => (int) $user['id'], 'remember' => $remember, 'at' => time(), 'tries' => 0];
    redirect(url('login/two-step'));
}
