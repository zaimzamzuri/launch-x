<?php
// The developer API, /api/v1/...: JSON in and out, signed in with an API key (Authorization: Bearer lx_...).
// Users make keys on their profile page; Admin > Developer turns the API on. The full reference,
// with examples, is docs/API.md. Scopes: read (your own data), write (change it), admin (everything,
// for admins only).
//
// Answers: {"data": ...} (lists add "meta": {page, per_page, total, pages}); errors:
// {"error": {"code": "not_found", "message": "..."}} with the matching HTTP status.
final class ApiController
{
    private const SCOPES = ['read' => 1, 'write' => 2, 'admin' => 3];

    private ?array $user = null;
    private ?array $key = null;
    private array $body = [];

    // Called by dispatch() for every /api/v1 address
    public static function handle(string $method, string $path): void
    {
        (new self())->run(strtoupper($method), trim($path, '/'));
    }

    private function routes(): array
    {
        // [method, path, scope needed (public = no key), handler]
        return [
            ['GET', '', 'public', 'index'],
            ['GET', 'plans', 'public', 'plans'],

            ['GET', 'me', 'read', 'me'],
            ['PATCH', 'me', 'write', 'updateMe'],
            ['GET', 'me/subscription', 'read', 'mySubscription'],
            ['GET', 'me/usage', 'read', 'myUsage'],
            ['GET', 'me/payments', 'read', 'myPayments'],
            ['GET', 'me/orders', 'read', 'myOrders'],
            ['GET', 'me/invoices', 'read', 'myInvoices'],
            ['GET', 'me/notifications', 'read', 'myNotifications'],
            ['POST', 'me/notifications/read', 'write', 'readNotifications'],
            ['GET', 'me/tickets', 'read', 'myTickets'],
            ['POST', 'me/tickets', 'write', 'createTicket'],
            ['GET', 'me/tickets/{id}', 'read', 'myTicket'],
            ['POST', 'me/tickets/{id}/replies', 'write', 'replyTicket'],

            ['GET', 'admin/stats', 'admin', 'stats'],
            ['GET', 'admin/users', 'admin', 'users'],
            ['POST', 'admin/users', 'admin', 'createUser'],
            ['GET', 'admin/users/{id}', 'admin', 'user'],
            ['PATCH', 'admin/users/{id}', 'admin', 'updateUser'],
            ['DELETE', 'admin/users/{id}', 'admin', 'deleteUser'],
            ['GET', 'admin/users/{id}/usage', 'admin', 'userUsage'],
            ['POST', 'admin/users/{id}/usage', 'admin', 'countUsage'],
            ['GET', 'admin/payments', 'admin', 'payments'],
            ['GET', 'admin/orders', 'admin', 'orders'],
            ['GET', 'admin/orders/{number}', 'admin', 'order'],
            ['GET', 'admin/invoices', 'admin', 'invoices'],
            ['GET', 'admin/invoices/{number}', 'admin', 'invoice'],
            ['GET', 'admin/tickets', 'admin', 'tickets'],
            ['POST', 'admin/notifications', 'admin', 'sendNotification'],
        ];
    }

    private function run(string $method, string $path): void
    {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        header('X-Content-Type-Options: nosniff');
        // A key is what lets a caller in (never a cookie), so any site may call it with one
        header('Access-Control-Allow-Origin: *');
        header('Access-Control-Allow-Methods: GET, POST, PATCH, DELETE, OPTIONS');
        header('Access-Control-Allow-Headers: Authorization, Content-Type, X-Api-Key');
        header('Access-Control-Expose-Headers: X-RateLimit-Limit, X-RateLimit-Remaining, X-RateLimit-Reset, Retry-After');
        header('Access-Control-Max-Age: 600');
        if ($method === 'OPTIONS') {
            http_response_code(204);
            exit;
        }
        try {
            if (setting('api_enabled', '0') !== '1') {
                $this->fail(404, 'api_off', 'The API is turned off. An admin can turn it on in Admin > Developer.');
            }
            $method = $method === 'PUT' ? 'PATCH' : ($method === 'HEAD' ? 'GET' : $method);
            $allowed = [];
            foreach ($this->routes() as [$m, $pattern, $scope, $handler]) {
                $re = '#^' . preg_replace('#\{\w+\}#', '([^/]+)', $pattern) . '$#';
                if (!preg_match($re, $path, $args)) {
                    continue;
                }
                if ($m !== $method) {
                    $allowed[] = $m;
                    continue;
                }
                array_shift($args);
                if ($scope !== 'public' || $this->presentedKey() !== '') {
                    $this->authenticate($scope === 'public' ? 'read' : $scope);
                }
                if (setting('maintenance_enabled', '0') === '1' && ($this->user['role'] ?? '') !== 'Admin') {
                    header('Retry-After: 600');
                    $this->fail(503, 'maintenance', 'The site is down for maintenance. Please try again later.');
                }
                // A member's key counts toward their plan's API requests, when the admin limits them
                if ($this->key !== null && $this->key['scope'] !== 'admin' && !Limits::builtIn('api_requests', $this->user)) {
                    $this->fail(402, 'limit_reached', "This account has used all the API requests its plan includes for now.", ['usage' => self::usageData(Limits::item('api_requests', $this->user))]);
                }
                $this->body = in_array($method, ['POST', 'PATCH', 'DELETE'], true) ? $this->readBody() : [];
                $this->$handler(...array_map('urldecode', $args));
                return;
            }
            if ($allowed) {
                header('Allow: ' . implode(', ', array_unique($allowed)));
                $this->fail(405, 'method_not_allowed', 'This address takes ' . implode(' or ', array_unique($allowed)) . '.');
            }
            $this->fail(404, 'not_found', 'There is no such API address. See docs/API.md for the list.');
        } catch (Throwable $e) {
            logSystemError('Error', 'API: ' . $e->getMessage(), $e->getFile(), $e->getLine(), $e->getTraceAsString());
            $this->fail(500, 'server_error', 'Something went wrong on our side. It has been logged.');
        }
    }

    // ---- Answers -----------------------------------------------------------------------------

    private function ok($data, int $status = 200, ?array $meta = null): void
    {
        http_response_code($status);
        $out = ['data' => $data];
        if ($meta !== null) {
            $out['meta'] = $meta;
        }
        echo json_encode($out, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
        exit;
    }

    private function fail(int $status, string $code, string $message, array $extra = []): void
    {
        http_response_code($status);
        echo json_encode(['error' => ['code' => $code, 'message' => $message] + $extra], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        exit;
    }

    private function invalid(array $fields): void
    {
        $this->fail(422, 'invalid', 'Some fields need fixing.', ['fields' => $fields]);
    }

    // ---- Keys, scopes and the rate limit -------------------------------------------------------

    private function presentedKey(): string
    {
        $h = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
        if ($h === '' && function_exists('getallheaders')) {
            foreach (getallheaders() as $name => $value) {
                if (strcasecmp($name, 'Authorization') === 0) {
                    $h = $value;
                }
            }
        }
        if (stripos($h, 'Bearer ') === 0) {
            return trim(substr($h, 7));
        }
        return trim((string) ($_SERVER['HTTP_X_API_KEY'] ?? ''));
    }

    private function authenticate(string $need): void
    {
        $token = $this->presentedKey();
        if ($token === '') {
            header('WWW-Authenticate: Bearer');
            $this->fail(401, 'no_key', 'Send your API key: Authorization: Bearer lx_...');
        }
        $s = db()->prepare("SELECT k.id AS key_id, k.scope, k.expires_at AS key_expires_at, k.last_used_at AS key_used_at, u.*
            FROM api_keys k JOIN users u ON u.id = k.user_id WHERE k.token_hash = ? LIMIT 1");
        $s->execute([hash('sha256', $token)]);
        $row = $s->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            header('WWW-Authenticate: Bearer error="invalid_token"');
            $this->fail(401, 'bad_key', 'This API key is not valid. It may have been revoked.');
        }
        if (!empty($row['key_expires_at']) && strtotime($row['key_expires_at']) <= time()) {
            header('WWW-Authenticate: Bearer error="invalid_token"');
            $this->fail(401, 'key_expired', 'This API key has expired. Make a new one on your profile page.');
        }
        $this->key = ['id' => (int) $row['key_id'], 'scope' => $row['scope']];
        // An admin key works only while its owner is still an admin (with two-step sign-in on,
        // when the site asks admins for it)
        $scope = $row['scope'] === 'admin' && ($row['role'] !== 'Admin' || (twofa_required_for($row) && !twofa_enabled($row)))
            ? 'write' : $row['scope'];
        $this->user = $row;
        $this->rateLimit((int) $row['key_id']);
        if ((self::SCOPES[$scope] ?? 0) < self::SCOPES[$need]) {
            $this->fail(403, 'scope', "This key can't do that: it needs the \"$need\" scope.");
        }
        // Last use, written at most once a minute
        if (empty($row['key_used_at']) || strtotime($row['key_used_at']) < time() - 60) {
            db()->prepare("UPDATE api_keys SET last_used_at = NOW(), last_used_ip = ? WHERE id = ?")
                ->execute([substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45), $row['key_id']]);
        }
    }

    // A fixed window per key per minute, kept in a small file under tmp/ (no database write)
    private function rateLimit(int $keyId): void
    {
        $limit = max(1, (int) setting('api_rate_limit', '120'));
        $dir = ROOT_PATH . '/tmp/api_rate';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $window = intdiv(time(), 60);
        $fh = @fopen("$dir/$keyId", 'c+');
        if (!$fh) {
            return;
        }
        flock($fh, LOCK_EX);
        [$w, $n] = array_map('intval', explode(' ', (string) stream_get_contents($fh)) + [0, 0]);
        $n = $w === $window ? $n + 1 : 1;
        ftruncate($fh, 0);
        rewind($fh);
        fwrite($fh, "$window $n");
        flock($fh, LOCK_UN);
        fclose($fh);
        $reset = ($window + 1) * 60;
        header("X-RateLimit-Limit: $limit");
        header('X-RateLimit-Remaining: ' . max(0, $limit - $n));
        header("X-RateLimit-Reset: $reset");
        if ($n > $limit) {
            header('Retry-After: ' . max(1, $reset - time()));
            $this->fail(429, 'rate_limited', "Too many requests: this key may make $limit a minute.");
        }
    }

    private function readBody(): array
    {
        $raw = (string) file_get_contents('php://input');
        $type = strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? ''));
        if ($raw !== '' && (str_contains($type, 'json') || $type === '' || ltrim($raw)[0] === '{')) {
            $data = json_decode($raw, true);
            if (!is_array($data)) {
                $this->fail(400, 'bad_json', 'The body is not valid JSON.');
            }
            return $data;
        }
        if (str_contains($type, 'x-www-form-urlencoded')) {
            parse_str($raw, $data);
            return $data;
        }
        return $_POST;
    }

    private function str(string $field, int $max, bool $required = false, array &$errors = []): ?string
    {
        if (!array_key_exists($field, $this->body) || $this->body[$field] === null) {
            if ($required) {
                $errors[$field] = 'Required.';
            }
            return null;
        }
        if (!is_scalar($this->body[$field])) {
            $errors[$field] = 'Must be text.';
            return null;
        }
        $v = trim((string) $this->body[$field]);
        if ($required && $v === '') {
            $errors[$field] = 'Required.';
        } elseif (mb_strlen($v) > $max) {
            $errors[$field] = "At most $max characters.";
        }
        return $v;
    }

    // ---- Lists ---------------------------------------------------------------------------------

    private function paged(string $from, string $where, array $params, string $order, callable $map): void
    {
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $per = min(100, max(1, (int) ($_GET['per_page'] ?? 25)));
        $c = db()->prepare("SELECT COUNT(*) FROM $from WHERE $where");
        $c->execute($params);
        $total = (int) $c->fetchColumn();
        $s = db()->prepare("SELECT * FROM $from WHERE $where ORDER BY $order LIMIT $per OFFSET " . (($page - 1) * $per));
        $s->execute($params);
        $rows = array_map($map, $s->fetchAll(PDO::FETCH_ASSOC));
        $this->ok($rows, 200, ['page' => $page, 'per_page' => $per, 'total' => $total, 'pages' => (int) ceil($total / $per)]);
    }

    private static function time(?string $t): ?string
    {
        return $t ? gmdate('c', strtotime($t)) : null;
    }

    public static function money($amount, ?string $code): array
    {
        $code = strtoupper((string) ($code ?: default_currency()['code']));
        return ['amount' => round((float) $amount, currency_decimals($code)), 'currency' => $code, 'formatted' => format_currency($amount, $code)];
    }

    private function since(string $column, array &$where, array &$params): void
    {
        if (!empty($_GET['since'])) {
            $t = strtotime((string) $_GET['since']);
            if ($t === false) {
                $this->invalid(['since' => 'A date or time, such as 2026-12-01 or 2026-12-01T09:00:00Z.']);
            }
            $where[] = "$column >= ?";
            $params[] = date('Y-m-d H:i:s', $t);
        }
    }

    // ---- Public --------------------------------------------------------------------------------

    private function index(): void
    {
        $this->ok([
            'name' => setting('app_name', 'LaunchX'),
            'api' => 'v1',
            'docs' => 'https://github.com/zaimzamzuri/launch-x/blob/main/docs/API.md',
            'signed_in' => $this->user ? ['id' => (int) $this->user['id'], 'scope' => $this->key['scope']] : null,
            'time' => gmdate('c'),
        ]);
    }

    private function plans(): void
    {
        $code = strtoupper(trim((string) ($_GET['currency'] ?? '')));
        if ($code === '') {
            $code = $this->user['currency_code'] ?? default_currency()['code'];
        }
        $enabled = array_map(fn($c) => strtoupper((string) $c['code']), array_filter(get_currency_map(), fn($c) => !empty($c['enabled'])));
        if ($enabled && !in_array($code, $enabled, true)) {
            $this->invalid(['currency' => 'One of: ' . implode(', ', $enabled) . '.']);
        }
        $rows = db()->query("SELECT * FROM subscription_plans WHERE is_active = 1 ORDER BY amount ASC")->fetchAll(PDO::FETCH_ASSOC);
        $out = [];
        foreach ($rows as $p) {
            $offer = plan_offer($p, $code);
            $features = array_values(array_filter(array_map(
                fn($f) => trim((string) preg_replace('/^[\p{So}\x{2022}\x{FE0F}*\-\s]+/u', '', $f)),
                preg_split('/\r?\n/', (string) $p['features']))));
            $out[] = [
                'id' => (int) $p['id'],
                'name' => $p['name'],
                'price' => self::money($offer['price'], $code),
                'was' => $offer['was'] !== null ? self::money($offer['was'], $code) : null,
                'sale' => $offer['sale'],
                'days' => (int) $p['duration_days'],
                'seats' => max(1, (int) ($p['seats'] ?? 1)),
                'limits' => Limits::forTier(Limits::planTier((int) $p['id'])),
                'features' => $features,
            ];
        }
        $this->ok($out);
    }

    // ---- The key's owner -----------------------------------------------------------------------

    private function subscriptionOf(array $u): array
    {
        $plan = null;
        if (!empty($u['plan_id'])) {
            $s = db()->prepare("SELECT id, name FROM subscription_plans WHERE id = ?");
            $s->execute([$u['plan_id']]);
            $p = $s->fetch(PDO::FETCH_ASSOC);
            $plan = $p ? ['id' => (int) $p['id'], 'name' => $p['name']] : null;
        }
        $until = access_until($u);
        $team = team_access_for($u);
        return [
            'active' => user_has_active_access($u),
            'plan' => $plan,
            'access_until' => self::time($until),
            'days_left' => $until ? max(0, (int) ceil((strtotime($until) - time()) / 86400)) : null,
            'team' => $team ? ['id' => $team['team_id'], 'name' => $team['team'], 'owner' => $team['owner'], 'has_seat' => $team['seat'], 'active' => $team['active']] : null,
        ];
    }

    private function me(): void
    {
        $this->ok(Webhooks::userData($this->user) + ['subscription' => $this->subscriptionOf($this->user)]);
    }

    private function updateMe(): void
    {
        $errors = [];
        $sets = [];
        $params = [];
        $name = $this->str('name', 100, false, $errors);
        if ($name !== null && !isset($errors['name'])) {
            if ($name === '') {
                $errors['name'] = 'Required.';
            } else {
                $sets[] = 'name = ?';
                $params[] = $name;
            }
        }
        if (array_key_exists('phone', $this->body)) {
            $raw = $this->str('phone', 40, false, $errors);
            if ($raw === null || $raw === '') {
                $sets[] = 'phone = NULL';
            } elseif (!isset($errors['phone'])) {
                $phone = phone_e164(default_country(), $raw);
                if ($phone === null) {
                    $errors['phone'] = 'Not a phone number. Give it in international form, such as +14155550123.';
                } else {
                    $taken = db()->prepare("SELECT id FROM users WHERE phone = ? AND id <> ?");
                    $taken->execute([$phone, $this->user['id']]);
                    if ($taken->fetchColumn()) {
                        $errors['phone'] = 'Another account has this number.';
                    }
                    $sets[] = 'phone = ?';
                    $params[] = $phone;
                }
            }
        }
        if (array_key_exists('timezone', $this->body)) {
            $tz = $this->body['timezone'];
            if ($tz === null || $tz === '') {
                if (!str_starts_with((string) ($this->user['timezone'] ?? ''), 'auto:')) {
                    $sets[] = 'timezone = NULL';
                }
            } elseif (!is_string($tz) || !valid_timezone($tz)) {
                $errors['timezone'] = 'A time zone name such as Europe/London or Asia/Kuala_Lumpur, or null for automatic.';
            } else {
                $sets[] = 'timezone = ?';
                $params[] = $tz;
            }
        }
        if (array_key_exists('locale', $this->body)) {
            $lc = $this->body['locale'];
            if ($lc === null || $lc === '') {
                $sets[] = 'locale = NULL';
            } elseif (valid_locale($lc) === null) {
                $errors['locale'] = 'One of the languages this site offers: ' . implode(', ', array_keys(enabled_locales())) . ', or null for the default.';
            } else {
                $sets[] = 'locale = ?';
                $params[] = $lc;
            }
        }
        $news = null;
        if (array_key_exists('email_news', $this->body)) {
            if (!is_bool($this->body['email_news'])) {
                $errors['email_news'] = 'true (news and offers by email) or false.';
            } else {
                $news = $this->body['email_news'];
            }
        }
        if ($errors) {
            $this->invalid($errors);
        }
        if ($sets) {
            $params[] = $this->user['id'];
            db()->prepare("UPDATE users SET " . implode(', ', $sets) . " WHERE id = ?")->execute($params);
        }
        if ($news !== null) {
            Broadcasts::setNews((int) $this->user['id'], $news);
        }
        $u = Webhooks::userById((int) $this->user['id']);
        $this->ok($u + ['subscription' => $this->subscriptionOf(array_merge($this->user, ['expires_at' => $this->user['expires_at']]))]);
    }

    private function mySubscription(): void
    {
        $this->ok($this->subscriptionOf($this->user));
    }

    public static function paymentData(array $s): array
    {
        return [
            'id' => (int) $s['id'],
            'order_number' => $s['order_number'],
            'user_id' => (int) $s['user_id'],
            'plan' => ['id' => $s['plan_id'] ? (int) $s['plan_id'] : null, 'name' => $s['plan_name']],
            'price' => self::money($s['amount'], $s['currency_code']),
            'days' => (int) $s['duration_days'],
            'status' => $s['status'],
            'gateway' => $s['gateway'] ?? null,
            'discount' => !empty($s['coupon_code']) ? ['code' => $s['coupon_code'], 'amount' => self::money($s['discount_amount'] ?? 0, $s['currency_code'])] : null,
            'credit' => (float) ($s['credit_amount'] ?? 0) > 0 ? ['amount' => self::money($s['credit_amount'], $s['currency_code']), 'from_plan' => ($s['credit_note'] ?? '') ?: null] : null,
            'tax' => (float) ($s['tax_amount'] ?? 0) > 0 ? ['name' => $s['tax_name'], 'rate' => (float) $s['tax_rate'], 'included' => (int) ($s['tax_included'] ?? 0) === 1,
                'amount' => self::money($s['tax_amount'], $s['currency_code'])] : null,
            'invoice' => self::invoiceRef('plan', (string) $s['order_number']),
            'access_until' => self::time($s['expires_at'] ?? null),
            'created_at' => self::time($s['created_at']),
        ];
    }

    private function myPayments(): void
    {
        $this->paged('subscriptions', 'user_id = ?', [$this->user['id']], 'id DESC', [self::class, 'paymentData']);
    }

    public static function orderData(array $o, bool $full = false): array
    {
        $items = json_decode((string) ($o['items'] ?? ''), true);
        $out = [
            'order_number' => $o['order_number'],
            'status' => $o['status'],
            'items' => is_array($items) && $items
                ? array_map(fn($i) => ['name' => $i['name'] ?? '', 'quantity' => (int) ($i['qty'] ?? $i['quantity'] ?? 1)], $items)
                : [['name' => $o['product_name'], 'quantity' => 1]],
            'total' => self::money($o['total'], $o['currency_code']),
            'discount' => !empty($o['coupon_code']) ? ['code' => $o['coupon_code'], 'amount' => self::money($o['discount_amount'] ?? 0, $o['currency_code'])] : null,
            'gateway' => $o['gateway'],
            'invoice' => self::invoiceRef('store', (string) $o['order_number']),
            'created_at' => self::time($o['created_at']),
        ];
        if ($full) {
            $out += [
                'buyer' => ['name' => $o['buyer_name'], 'email' => $o['buyer_email'], 'phone' => $o['buyer_phone']],
                'user_id' => $o['user_id'] ? (int) $o['user_id'] : null,
                'subtotal' => self::money($o['subtotal'], $o['currency_code']),
                'tax' => self::money($o['tax_amount'], $o['currency_code']),
                'shipping' => self::money($o['shipping_amount'], $o['currency_code']),
                'fee' => self::money($o['fee_amount'], $o['currency_code']),
                'shipping_address' => json_decode((string) $o['shipping'], true) ?: null,
                'custom_fields' => json_decode((string) $o['custom_fields'], true) ?: null,
                'delivered' => (bool) $o['delivered'],
                'payment_id' => $o['payment_id'],
                'updated_at' => self::time($o['updated_at']),
            ];
        }
        return $out;
    }

    // The invoice of a payment or order, in short: number, status and links (null when it has none)
    private static function invoiceRef(string $kind, string $ref): ?array
    {
        $inv = $ref !== '' ? Invoices::find($kind, $ref) : null;
        return $inv ? ['number' => $inv['number'], 'status' => $inv['status'], 'url' => Invoices::url($inv), 'pdf_url' => Invoices::url($inv, true)] : null;
    }

    private function myInvoices(): void
    {
        $this->paged('invoices', 'user_id = ?', [$this->user['id']], 'id DESC', [Invoices::class, 'apiData']);
    }

    private function myOrders(): void
    {
        $this->paged('orders', 'user_id = ?', [$this->user['id']], 'id DESC', fn($o) => self::orderData($o));
    }

    private function myNotifications(): void
    {
        [$where, $params] = notifications_visible_to($this->user);
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $per = min(100, max(1, (int) ($_GET['per_page'] ?? 25)));
        $c = db()->prepare("SELECT COUNT(*) FROM notifications n WHERE $where");
        $c->execute($params);
        $total = (int) $c->fetchColumn();
        $s = db()->prepare("SELECT n.*, nr.read_at FROM notifications n
            LEFT JOIN notification_reads nr ON nr.notification_id = n.id AND nr.user_id = ?
            WHERE $where ORDER BY n.created_at DESC, n.id DESC LIMIT $per OFFSET " . (($page - 1) * $per));
        $s->execute(array_merge([$this->user['id']], $params));
        $rows = array_map(fn($n) => [
            'id' => (int) $n['id'], 'title' => $n['title'], 'body' => $n['body'], 'url' => $n['url'] ?: null,
            'read' => $n['read_at'] !== null, 'created_at' => self::time($n['created_at']),
        ], $s->fetchAll(PDO::FETCH_ASSOC));
        $this->ok($rows, 200, ['page' => $page, 'per_page' => $per, 'total' => $total, 'pages' => (int) ceil($total / $per)]);
    }

    private function readNotifications(): void
    {
        [$where, $params] = notifications_visible_to($this->user);
        $ids = $this->body['ids'] ?? null;
        if ($ids !== null) {
            if (!is_array($ids) || array_filter($ids, fn($i) => !is_numeric($i))) {
                $this->invalid(['ids' => 'A list of notification ids, or leave it out to mark them all read.']);
            }
            $ids = array_map('intval', $ids);
            $where .= $ids ? ' AND n.id IN (' . implode(',', $ids) . ')' : ' AND 0';
        }
        $s = db()->prepare("INSERT IGNORE INTO notification_reads (user_id, notification_id) SELECT ?, n.id FROM notifications n WHERE $where");
        $s->execute(array_merge([$this->user['id']], $params));
        $this->ok(['marked' => $s->rowCount()]);
    }

    public static function ticketData(array $t, bool $full = false): array
    {
        $replies = json_decode((string) ($t['replies'] ?? '[]'), true) ?: [];
        $out = [
            'id' => (int) $t['id'],
            'subject' => $t['subject'],
            'status' => $t['status'],
            'replies' => count($replies),
            'created_at' => self::time($t['created_at']),
        ];
        if ($full) {
            $out['user_id'] = $t['user_id'] ? (int) $t['user_id'] : null;
            $out['message'] = $t['message'];
            $out['replies'] = array_map(fn($r) => [
                'from' => !empty($r['is_admin']) ? 'support' : 'user',
                'message' => $r['message'] ?? '',
                'created_at' => self::time($r['created_at'] ?? null),
            ], $replies);
        }
        return $out;
    }

    private function myTickets(): void
    {
        $this->paged('support_tickets', 'user_id = ?', [$this->user['id']], 'id DESC', fn($t) => self::ticketData($t));
    }

    private function ownTicket($id): array
    {
        $s = db()->prepare("SELECT * FROM support_tickets WHERE id = ? AND user_id = ?");
        $s->execute([(int) $id, $this->user['id']]);
        $t = $s->fetch(PDO::FETCH_ASSOC);
        if (!$t) {
            $this->fail(404, 'not_found', 'You have no ticket with that id.');
        }
        return $t;
    }

    private function myTicket($id): void
    {
        $this->ok(self::ticketData($this->ownTicket($id), true));
    }

    private function createTicket(): void
    {
        $errors = [];
        $subject = $this->str('subject', 255, true, $errors);
        $message = $this->str('message', 10000, true, $errors);
        if ($errors) {
            $this->invalid($errors);
        }
        if (!Limits::builtIn('support_tickets', $this->user)) {
            $this->fail(402, 'limit_reached', 'This account has opened all the support tickets its plan includes for now.', ['usage' => self::usageData(Limits::item('support_tickets', $this->user))]);
        }
        db()->prepare("INSERT INTO support_tickets (user_id, name, email, subject, message, status) VALUES (?, ?, ?, ?, ?, 'open')")
            ->execute([$this->user['id'], $this->user['name'], $this->user['email'], $subject, $message]);
        $id = (int) db()->lastInsertId();
        $t = $this->ownTicket($id);
        Webhooks::event('ticket.created', self::ticketData($t, true));
        $this->ok(self::ticketData($t, true), 201);
    }

    private function replyTicket($id): void
    {
        $t = $this->ownTicket($id);
        $errors = [];
        $message = $this->str('message', 10000, true, $errors);
        if ($errors) {
            $this->invalid($errors);
        }
        $replies = json_decode((string) ($t['replies'] ?? '[]'), true) ?: [];
        $replies[] = ['user_id' => $this->user['id'], 'is_admin' => 0, 'message' => $message, 'created_at' => date('Y-m-d H:i:s')];
        db()->prepare("UPDATE support_tickets SET replies = ?, status = ? WHERE id = ?")
            ->execute([json_encode($replies), $t['status'] === 'closed' ? 'open' : $t['status'], $t['id']]);
        $this->ok(self::ticketData($this->ownTicket($id), true), 201);
    }

    // ---- Admin ---------------------------------------------------------------------------------

    private function stats(): void
    {
        $db = db();
        $one = fn($sql) => (int) $db->query($sql)->fetchColumn();
        $sums = function ($sql) use ($db) {
            $out = [];
            foreach ($db->query($sql)->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $out[] = self::money($r['total'], $r['code']);
            }
            return $out;
        };
        $month = date('Y-m-01 00:00:00');
        $this->ok([
            'users' => [
                'total' => $one("SELECT COUNT(*) FROM users"),
                'new_last_30_days' => $one("SELECT COUNT(*) FROM users WHERE created_at >= NOW() - INTERVAL 30 DAY"),
                'with_access' => $one("SELECT COUNT(*) FROM users WHERE expires_at > NOW()"),
            ],
            'this_month' => [
                'since' => self::time($month),
                'plan_payments' => $sums("SELECT COALESCE(NULLIF(currency_code, ''), '" . addslashes(default_currency()['code']) . "') code, SUM(amount) total FROM subscriptions WHERE status = 'paid' AND created_at >= '$month' GROUP BY code"),
                'store_orders' => $sums("SELECT currency_code code, SUM(total) total FROM orders WHERE status = 'paid' AND created_at >= '$month' GROUP BY currency_code"),
            ],
            'open_tickets' => $one("SELECT COUNT(*) FROM support_tickets WHERE status <> 'closed'"),
        ]);
    }

    private function users(): void
    {
        $where = ['1'];
        $params = [];
        if (($q = trim((string) ($_GET['search'] ?? ''))) !== '') {
            $where[] = '(name LIKE ? OR email LIKE ? OR phone LIKE ?)';
            array_push($params, "%$q%", "%$q%", "%$q%");
        }
        if (!empty($_GET['role'])) {
            $where[] = 'role = ?';
            $params[] = (string) $_GET['role'];
        }
        if (isset($_GET['active'])) {
            $where[] = in_array(strtolower((string) $_GET['active']), ['1', 'true', 'yes'], true) ? 'expires_at > NOW()' : '(expires_at IS NULL OR expires_at <= NOW())';
        }
        $this->since('created_at', $where, $params);
        $this->paged('users', implode(' AND ', $where), $params, 'id DESC', [Webhooks::class, 'userData']);
    }

    private function findUser($id): array
    {
        $s = db()->prepare("SELECT * FROM users WHERE id = ?");
        $s->execute([(int) $id]);
        $u = $s->fetch(PDO::FETCH_ASSOC);
        if (!$u) {
            $this->fail(404, 'not_found', 'There is no user with that id.');
        }
        return $u;
    }

    // ---- Plan limits and usage (services/Limits.php) ------------------------------------------

    public static function usageData(array $it): array
    {
        $switch = $it['kind'] === 'switch';
        return [
            'key' => $it['key'],
            'name' => $it['name'],
            'kind' => $it['kind'],
            'included' => $it['on'],
            'limit' => $switch ? null : $it['limit'],
            'used' => $switch ? null : $it['used'],
            'left' => $it['left'],
            'resets_at' => self::time($it['resets_at']),
        ];
    }

    private function myUsage(): void
    {
        $this->ok(array_map([self::class, 'usageData'], Limits::overview($this->user)));
    }

    private function userUsage($id): void
    {
        $this->ok(array_map([self::class, 'usageData'], Limits::overview($this->findUser($id))));
    }

    // Count a member's use from your own server: {"key": "api_calls", "amount": 1, "mode": "try"}.
    // try (the default) counts only within the limit, and answers 402 limit_reached when it won't
    // fit; add counts whatever the limit (a negative amount gives some back); set says what it is now.
    private function countUsage($id): void
    {
        $u = $this->findUser($id);
        $key = is_string($this->body['key'] ?? null) ? strtolower(trim($this->body['key'])) : '';
        $mode = is_string($this->body['mode'] ?? null) ? $this->body['mode'] : 'try';
        $amount = $this->body['amount'] ?? 1;
        $errors = [];
        if (!preg_match(Limits::KEY_PATTERN, $key)) {
            $errors['key'] = 'A limit key: lowercase letters, digits and _, starting with a letter.';
        } elseif ((Limits::find($key)['kind'] ?? '') === 'switch') {
            $errors['key'] = 'This limit is on or off: there is nothing to count.';
        }
        if (!in_array($mode, ['try', 'add', 'set'], true)) {
            $errors['mode'] = 'One of: try, add, set.';
        }
        if (!is_int($amount) && !(is_string($amount) && preg_match('/^-?\d{1,13}$/', $amount))) {
            $errors['amount'] = 'A whole number.';
        } elseif (($mode === 'try' || $mode === 'set') && (int) $amount < 0) {
            $errors['amount'] = 'At least 0 here; use "add" with a negative amount to give some back.';
        }
        if ($errors) {
            $this->invalid($errors);
        }
        $amount = (int) $amount;
        if ($mode === 'try' && !Limits::tryUse($key, $amount, $u)) {
            $this->fail(402, 'limit_reached', 'This would go over their limit, so nothing was counted.', ['usage' => self::usageData(Limits::item($key, $u))]);
        }
        if ($mode === 'add') {
            Limits::add($key, $amount, $u);
        } elseif ($mode === 'set') {
            Limits::set($key, $amount, $u);
        }
        $this->ok(self::usageData(Limits::item($key, $u)));
    }

    private function user($id): void
    {
        $u = $this->findUser($id);
        $this->ok(Webhooks::userData($u) + ['subscription' => $this->subscriptionOf($u)]);
    }

    // The fields an admin may set on a user; returns [sets, params]
    private function userFields(array &$errors, ?array $existing): array
    {
        $sets = [];
        $params = [];
        $name = $this->str('name', 100, $existing === null, $errors);
        if ($name !== null && !isset($errors['name'])) {
            $sets['name'] = $name;
        }
        $email = $this->str('email', 100, $existing === null, $errors);
        if ($email !== null && !isset($errors['email'])) {
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $errors['email'] = 'Not an email address.';
            } else {
                $taken = db()->prepare("SELECT id FROM users WHERE email = ? AND id <> ?");
                $taken->execute([$email, $existing['id'] ?? 0]);
                if ($taken->fetchColumn()) {
                    $errors['email'] = 'Another account has this email.';
                }
                $sets['email'] = $email;
            }
        }
        if (array_key_exists('phone', $this->body)) {
            $raw = $this->str('phone', 40, false, $errors);
            if ($raw === null || $raw === '') {
                $sets['phone'] = null;
            } elseif (!isset($errors['phone'])) {
                $phone = phone_e164(default_country(), $raw);
                $taken = db()->prepare("SELECT id FROM users WHERE phone = ? AND id <> ?");
                $taken->execute([$phone, $existing['id'] ?? 0]);
                if ($phone === null) {
                    $errors['phone'] = 'Not a phone number. Give it in international form, such as +14155550123.';
                } elseif ($taken->fetchColumn()) {
                    $errors['phone'] = 'Another account has this number.';
                } else {
                    $sets['phone'] = $phone;
                }
            }
        }
        if (array_key_exists('role', $this->body)) {
            $role = $this->str('role', 50, false, $errors);
            if (!in_array($role, ['User', 'Admin'], true)) {
                $errors['role'] = 'User or Admin.';
            } elseif ($existing && (int) $existing['id'] === (int) $this->user['id'] && $role !== 'Admin') {
                $errors['role'] = "A key can't take away its own owner's admin role.";
            } else {
                $sets['role'] = $role;
            }
        }
        if (array_key_exists('plan_id', $this->body)) {
            $pid = $this->body['plan_id'];
            if ($pid === null || $pid === '') {
                $sets['plan_id'] = null;
            } else {
                $p = db()->prepare("SELECT id FROM subscription_plans WHERE id = ?");
                $p->execute([(int) $pid]);
                if (!$p->fetchColumn()) {
                    $errors['plan_id'] = 'There is no plan with that id.';
                } else {
                    $sets['plan_id'] = (int) $pid;
                }
            }
        }
        if (array_key_exists('access_until', $this->body)) {
            $v = $this->body['access_until'];
            if ($v === null || $v === '') {
                $sets['expires_at'] = null;
            } elseif (!is_string($v) || strtotime($v) === false) {
                $errors['access_until'] = 'A date or time, such as 2027-01-31 or 2027-01-31T23:59:59Z, or null to end access.';
            } else {
                $sets['expires_at'] = date('Y-m-d H:i:s', strtotime($v));
            }
        }
        if (array_key_exists('add_days', $this->body)) {
            $d = $this->body['add_days'];
            if (!is_numeric($d) || (int) $d != $d || abs((int) $d) > 36500) {
                $errors['add_days'] = 'A whole number of days (negative takes days away).';
            } else {
                $from = $sets['expires_at'] ?? ($existing['expires_at'] ?? null);
                $base = $from && strtotime($from) > time() ? strtotime($from) : time();
                $sets['expires_at'] = date('Y-m-d H:i:s', $base + (int) $d * 86400);
            }
        }
        return $sets;
    }

    private function createUser(): void
    {
        $errors = [];
        $sets = $this->userFields($errors, null);
        $password = $this->str('password', 200, false, $errors);
        if ($password !== null && $password !== '' && strlen($password) < 8) {
            $errors['password'] = 'At least 8 characters, or leave it out: they can set one with "Forgot password".';
        }
        if ($errors) {
            $this->invalid($errors);
        }
        $sets += ['role' => 'User'];
        $sets['password'] = password_hash($password ?: bin2hex(random_bytes(24)), PASSWORD_DEFAULT);
        $sets['email_verified_at'] = date('Y-m-d H:i:s');
        $cur = default_currency();
        $sets += ['currency_code' => $cur['code'], 'currency_symbol' => $cur['symbol'], 'currency_position' => $cur['position']];
        db()->prepare("INSERT INTO users (" . implode(', ', array_keys($sets)) . ") VALUES (" . implode(', ', array_fill(0, count($sets), '?')) . ")")
            ->execute(array_values($sets));
        $u = $this->findUser((int) db()->lastInsertId());
        admin_log('user.created', ['user', $u['id'], $u['email']], ['role' => $u['role']], 'api', $this->user);
        Webhooks::event('user.created', Webhooks::userData($u) + ['source' => 'api']);
        $this->ok(Webhooks::userData($u) + ['subscription' => $this->subscriptionOf($u)], 201);
    }

    private function updateUser($id): void
    {
        $existing = $this->findUser($id);
        $errors = [];
        $sets = $this->userFields($errors, $existing);
        if ($errors) {
            $this->invalid($errors);
        }
        if ($sets) {
            $cols = implode(', ', array_map(fn($c) => "$c = ?", array_keys($sets)));
            db()->prepare("UPDATE users SET $cols WHERE id = ?")->execute([...array_values($sets), $existing['id']]);
            $changes = admin_log_changes($existing, $sets);
            if ($changes) {
                admin_log('user.updated', ['user', $existing['id'], $sets['email'] ?? $existing['email']], ['changes' => $changes], 'api', $this->user);
            }
        }
        $u = $this->findUser($id);
        $this->ok(Webhooks::userData($u) + ['subscription' => $this->subscriptionOf($u)]);
    }

    private function deleteUser($id): void
    {
        $u = $this->findUser($id);
        if ((int) $u['id'] === (int) $this->user['id']) {
            $this->fail(409, 'own_account', "A key can't delete its own owner.");
        }
        delete_user_account((int) $u['id'], 'api');
        admin_log('user.deleted', ['user', $u['id'], $u['email']], ['name' => $u['name'], 'role' => $u['role']], 'api', $this->user);
        $this->ok(['id' => (int) $u['id'], 'deleted' => true]);
    }

    private function payments(): void
    {
        $where = ['1'];
        $params = [];
        if (!empty($_GET['status'])) {
            $where[] = 'status = ?';
            $params[] = (string) $_GET['status'];
        }
        if (!empty($_GET['user_id'])) {
            $where[] = 'user_id = ?';
            $params[] = (int) $_GET['user_id'];
        }
        $this->since('created_at', $where, $params);
        $this->paged('subscriptions', implode(' AND ', $where), $params, 'id DESC', [self::class, 'paymentData']);
    }

    private function orders(): void
    {
        $where = ['1'];
        $params = [];
        if (!empty($_GET['status'])) {
            $where[] = 'status = ?';
            $params[] = (string) $_GET['status'];
        }
        if (!empty($_GET['email'])) {
            $where[] = 'buyer_email = ?';
            $params[] = (string) $_GET['email'];
        }
        $this->since('created_at', $where, $params);
        $this->paged('orders', implode(' AND ', $where), $params, 'id DESC', fn($o) => self::orderData($o, true));
    }

    private function order($number): void
    {
        $s = db()->prepare("SELECT * FROM orders WHERE order_number = ?");
        $s->execute([$number]);
        $o = $s->fetch(PDO::FETCH_ASSOC);
        if (!$o) {
            $this->fail(404, 'not_found', 'There is no order with that number.');
        }
        $this->ok(self::orderData($o, true));
    }

    private function invoices(): void
    {
        $where = ['1'];
        $params = [];
        if (!empty($_GET['status'])) {
            $where[] = 'status = ?';
            $params[] = (string) $_GET['status'];
        }
        if (!empty($_GET['user_id'])) {
            $where[] = 'user_id = ?';
            $params[] = (int) $_GET['user_id'];
        }
        $this->since('issued_at', $where, $params);
        $this->paged('invoices', implode(' AND ', $where), $params, 'id DESC', [Invoices::class, 'apiData']);
    }

    private function invoice($number): void
    {
        $s = db()->prepare("SELECT * FROM invoices WHERE number = ?");
        $s->execute([$number]);
        $inv = $s->fetch(PDO::FETCH_ASSOC);
        if (!$inv) {
            $this->fail(404, 'not_found', 'There is no invoice with that number.');
        }
        $this->ok(Invoices::apiData($inv));
    }

    private function tickets(): void
    {
        $where = ['1'];
        $params = [];
        if (!empty($_GET['status'])) {
            $where[] = 'status = ?';
            $params[] = (string) $_GET['status'];
        }
        $this->since('created_at', $where, $params);
        $this->paged('support_tickets', implode(' AND ', $where), $params, 'id DESC', fn($t) => self::ticketData($t, true) + ['email' => $t['email']]);
    }

    private function sendNotification(): void
    {
        $errors = [];
        $title = $this->str('title', 255, true, $errors);
        $body = $this->str('body', 5000, true, $errors);
        $url = $this->str('url', 500, false, $errors);
        if ($url !== null && $url !== '' && !preg_match('#^(https?://|/)#i', $url)) {
            $errors['url'] = 'An address starting with https:// or /.';
        }
        $audience = $this->str('audience', 10, false, $errors) ?: 'all';
        if (!in_array($audience, ['all', 'pro', 'free', 'user'], true)) {
            $errors['audience'] = 'all, pro (users with access), free (without), or user (one user: give user_id).';
        }
        $userId = null;
        if ($audience === 'user') {
            $userId = (int) ($this->body['user_id'] ?? 0);
            if (!$userId) {
                $errors['user_id'] = 'Required when the audience is user.';
            } else {
                $this->findUser($userId);
            }
        }
        // How it goes out: the inbox unless told otherwise; push and email when asked, and set up
        $channels = $this->body['channels'] ?? ['inbox'];
        if (!is_array($channels) || !$channels || array_diff($channels, Broadcasts::CHANNELS)) {
            $errors['channels'] = 'A list of one or more of: inbox, push, email.';
        } elseif (in_array('email', $channels, true) && !Broadcasts::emailReady()) {
            $errors['channels'] = 'Email is not set up: give a From address in Admin > Settings > Email.';
        } elseif (in_array('push', $channels, true) && !Broadcasts::pushReady()) {
            $errors['channels'] = 'Push notifications are not set up (Admin > Settings > Push notifications).';
        }
        // Narrowing it down
        $filters = [];
        foreach (['plan_ids' => 'plans', 'locales' => 'locales', 'countries' => 'countries'] as $in => $key) {
            if (array_key_exists($in, $this->body)) {
                if (!is_array($this->body[$in])) {
                    $errors[$in] = 'A list.';
                } else {
                    $filters[$key] = $this->body[$in];
                }
            }
        }
        if (array_key_exists('seen', $this->body)) {
            $days = $this->body['days'] ?? null;
            if (!in_array($this->body['seen'], ['within', 'over'], true)) {
                $errors['seen'] = 'within (seen in the last `days` days) or over (not seen for `days` days or more).';
            } elseif (!(is_int($days) || (is_string($days) && ctype_digit($days))) || (int) $days < 1 || (int) $days > 3650) {
                $errors['days'] = 'A number of days, from 1 to 3650.';
            } else {
                $filters['seen'] = $this->body['seen'];
                $filters['days'] = (int) $days;
            }
        }
        if ($errors) {
            $this->invalid($errors);
        }
        $a = Broadcasts::audience(['access' => ['all' => 'all', 'pro' => 'paid', 'free' => 'free', 'user' => 'all'][$audience], 'user' => $userId] + $filters);
        $wrong = ['plans' => ['plan_ids', 'Ids of plans that exist.'], 'locales' => ['locales', 'Languages this site offers: ' . implode(', ', array_keys(available_locales())) . '.'],
            'countries' => ['countries', 'Two-letter country codes, such as MY or GB.']];
        foreach ($wrong as $key => [$in, $msg]) {
            if (isset($filters[$key]) && count(array_unique(array_map(fn($v) => strtoupper((string) $v), $filters[$key]))) !== count($a[$key])) {
                $errors[$in] = $msg;
            }
        }
        if ($errors) {
            $this->invalid($errors);
        }
        $r = Broadcasts::send($title, $body, $url ?: null, $channels, $a, (int) $this->user['id']);
        admin_log('notification.sent', ['notification', $r['id'], $title], ['to' => Broadcasts::describe(['audience' => json_encode($a)]), 'by' => implode(', ', $channels), 'members' => $r['members']], 'api', $this->user);
        $this->ok(['id' => $r['id'], 'title' => $title, 'body' => $body, 'url' => $url ?: null, 'audience' => $audience, 'user_id' => $userId,
            'channels' => array_values(array_intersect(Broadcasts::CHANNELS, $channels)), 'members' => $r['members'],
            'emails_queued' => $r['emails'], 'pushed' => $r['pushed']], 201);
    }
}
