<?php

// Payment methods: the built-in Stripe and Bayarcash, plus each gateway added as one file in payments/.
// docs/PAYMENT_GATEWAY_BLUEPRINT.md explains how to add one. Admin > Settings > Payment Gateways
// gives the same guide ("Add a payment method"), ready to paste into an AI assistant.
//
// A gateway in payments/ only talks to its payment service. LaunchX does the rest, the same way for
// every one: it makes the order, checks that what the gateway confirms is that order's amount in its
// currency, grants the plan or delivers the product exactly once, and shows the buyer the result.

// BLUEPRINT:BEGIN
/**
 * The base of every payment gateway in payments/. A gateway is one file, payments/{Name}Gateway.php,
 * holding one class, {Name}Gateway, that extends this one.
 */
abstract class PaymentGateway
{
    // ---- What it is ------------------------------------------------------------------------------

    /**
     * A short id: lowercase letters, digits and _, starting with a letter, at most 32 characters
     * (e.g. 'paypal'). It names the gateway's settings and its addresses (/pay/paypal/return,
     * /pay/paypal/notify), so never change it once the gateway is in use.
     */
    abstract public function id(): string;

    /** The name buyers and the admin see (e.g. 'PayPal'). */
    abstract public function name(): string;

    /** One short line under the name at checkout (e.g. 'Card, PayPal balance or Pay Later'). */
    public function description(): string
    {
        return '';
    }

    /** A Font Awesome 6 icon class for the checkout option (e.g. 'fa-brands fa-paypal'). */
    public function icon(): string
    {
        return 'fa-solid fa-credit-card';
    }

    /**
     * The currencies it can charge in, as ISO 4217 codes (e.g. ['USD', 'EUR']). An empty list means
     * any currency. Checkout offers the gateway only for orders in these currencies.
     */
    public function currencies(): array
    {
        return [];
    }

    /**
     * What the admin fills in under Settings > Payment Gateways. A list of fields, each:
     *   'key'         => 'secret_key'      lowercase letters, digits and _
     *   'label'       => 'Secret key'
     *   'type'        => 'text' | 'secret' | 'textarea' | 'toggle' | 'select'
     *                    (secret: hidden as it's typed; toggle: '1' or '0';
     *                     select: with 'options' => ['value' => 'Label', ...])
     *   'help'        => 'Developers > API keys in your dashboard'   (optional)
     *   'default'     => ''                                         (optional)
     *   'placeholder' => 'sk_live_...'                               (optional)
     * Read a saved value with $this->setting('secret_key').
     */
    public function fields(): array
    {
        return [];
    }

    // ---- What it does ----------------------------------------------------------------------------

    /**
     * Start a payment. Called when a buyer chooses this gateway and confirms. $payment holds:
     *   'order'        LaunchX's order number, unique (e.g. 'TX-123456-261203'). Send it to the
     *                  gateway as your reference, so it comes back in its confirmations.
     *   'amount'       the amount in major units, as text with the currency's decimals
     *                  ('49.90'; '5000' for JPY; '1.500' for KWD)
     *   'amount_minor' the same amount in minor units, as an integer (4990; 5000; 1500)
     *   'currency'     ISO 4217 code, upper case ('USD')
     *   'description'  what is being bought ('Pro plan')
     *   'customer'     ['name' => '...', 'email' => '...']
     *   'return_url'   where the gateway must send the buyer back, paid or not
     *   'cancel_url'   where to send a buyer who cancels
     *   'notify_url'   where the gateway must send its server-to-server notifications (webhooks)
     *
     * Return ['url' => the gateway's payment page, 'reference' => the gateway's id for this payment
     * (or null)]. LaunchX keeps the reference with the order and sends the buyer to the url.
     * Throw an exception when the payment can't start: the buyer sees "Could not start the payment"
     * and the exception's message goes to Admin > Errors.
     */
    abstract public function start(array $payment): array;

    /**
     * Read a buyer coming back (kind 'return') or a notification from the gateway (kind 'notify'),
     * and say what it proves. $request holds:
     *   'kind'       'return' or 'notify'
     *   'query'      the address's query fields ($_GET)
     *   'post'       the form fields ($_POST; a JSON body is decoded into it too)
     *   'body'       the raw request body, exactly as sent (for signatures over the body)
     *   'headers'    the request headers, names in lower case (['x-signature' => '...'])
     *   'order'      for a return: the order number LaunchX put in return_url (else '')
     *   'reference'  for a return: the 'reference' start() returned for that order (else null)
     *
     * Return null when it proves nothing (no valid signature, a payment the gateway doesn't know).
     * Otherwise return:
     *   ['order' => the order number, 'status' => 'paid' | 'pending' | 'failed' | 'cancelled',
     *    'amount' => the amount paid in major units, 'currency' => its ISO code,
     *    'reference' => the gateway's id for the payment]
     *
     * Say 'paid' only for a payment you verified with the gateway itself: a valid signature made with
     * a secret only the gateway and this site know, or the gateway's API asked directly with your
     * secret key. Never trust the fields of a return address on their own: anyone can type an address.
     * LaunchX then checks the amount and currency against the order, and grants it only once.
     */
    abstract public function confirm(array $request): ?array;

    /** The body LaunchX answers a notification with after handling it ('OK' unless the gateway wants another). */
    public function acknowledge(?array $result): string
    {
        return 'OK';
    }

    // ---- Tools for a gateway ---------------------------------------------------------------------

    /** A setting from fields(), as the admin saved it (or the field's default). */
    protected function setting(string $key, string $default = ''): string
    {
        foreach ($this->fields() as $f) {
            if (($f['key'] ?? null) === $key && $default === '' && isset($f['default'])) {
                $default = (string) $f['default'];
            }
        }
        return (string) setting('pay_' . $this->id() . '_' . $key, $default);
    }

    /**
     * An HTTPS request with sensible time limits (10 s to connect, 30 s in all), certificates checked.
     * $body: an array is sent as JSON, or as a form when $headers has 'Content-Type:
     * application/x-www-form-urlencoded'; a string is sent as it is.
     * Returns ['status' => 200, 'body' => '...', 'json' => decoded array or null, 'headers' => [lower-case name => value]].
     * Throws a RuntimeException when no answer came (network error, time limit).
     */
    protected function http(string $method, string $url, array $headers = [], $body = null): array
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $local = in_array($host, ['localhost', '127.0.0.1', '[::1]'], true);
        if (parse_url($url, PHP_URL_SCHEME) !== 'https' && !$local) {
            throw new RuntimeException('Only HTTPS addresses can be called: ' . $url);
        }
        $form = (bool) preg_grep('#^content-type:\s*application/x-www-form-urlencoded#i', $headers);
        if (is_array($body)) {
            if ($form) {
                $body = http_build_query($body);
            } else {
                $body = json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                if (!preg_grep('/^content-type:/i', $headers)) {
                    $headers[] = 'Content-Type: application/json';
                }
            }
        }
        if (!preg_grep('/^accept:/i', $headers)) {
            $headers[] = 'Accept: application/json';
        }
        $answerHeaders = [];
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => strtoupper($method),
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_USERAGENT => 'LaunchX',
            CURLOPT_HEADERFUNCTION => function ($ch, $line) use (&$answerHeaders) {
                if (strpos($line, ':') !== false) {
                    [$name, $value] = explode(':', $line, 2);
                    $answerHeaders[strtolower(trim($name))] = trim($value);
                }
                return strlen($line);
            },
        ]);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, (string) $body);
        }
        $out = curl_exec($ch);
        if ($out === false) {
            $error = curl_error($ch);
            curl_close($ch);
            throw new RuntimeException($this->name() . ' could not be reached: ' . $error);
        }
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        $json = json_decode((string) $out, true);
        return ['status' => $status, 'body' => (string) $out, 'json' => is_array($json) ? $json : null, 'headers' => $answerHeaders];
    }

    /** A note in Admin > Errors: level 'info', 'warning' or 'error'. Never log keys, secrets or card details. */
    protected function log(string $message, string $level = 'warning'): void
    {
        logSystemError($level, $this->name() . ': ' . $message);
    }
}
// BLUEPRINT:END

// ---- The registry ----------------------------------------------------------------------------------

// Every payment method by id: the built-in ones first, then each gateway in payments/. An entry:
// id, name, description, icon, currencies ([] = any), builtin, gateway (the object; null for built-ins).
function payment_gateways(): array
{
    static $all = null;
    if ($all !== null) {
        return $all;
    }
    $all = [
        'stripe' => ['id' => 'stripe', 'name' => 'Stripe', 'description' => t('Card, Apple Pay, Google Pay and local methods'),
            'icon' => 'fa-brands fa-stripe', 'currencies' => [], 'builtin' => true, 'gateway' => null],
        'bayarcash' => ['id' => 'bayarcash', 'name' => 'Bayarcash', 'description' => t('FPX online banking and DuitNow (Malaysia)'),
            'icon' => 'fa-solid fa-building-columns', 'currencies' => ['MYR'], 'builtin' => true, 'gateway' => null],
    ];
    $problems = &payment_gateway_problems();
    foreach (payment_gateway_files() as $class => $file) {
        $problem = null;
        $g = payment_gateway_load($class, $file, $problem);
        if ($g === null) {
            $problems[$class] = $problem;
            continue;
        }
        try {
            $id = $g->id();
            if (!preg_match('/^[a-z][a-z0-9_]{0,31}$/', $id)) {
                throw new RuntimeException("its id '" . substr($id, 0, 40) . "' must be lowercase letters, digits and _, starting with a letter");
            }
            if (isset($all[$id])) {
                throw new RuntimeException("its id '$id' is already used by " . $all[$id]['name']);
            }
            $currencies = array_values(array_filter(array_map(fn($c) => strtoupper(trim((string) $c)), $g->currencies()),
                fn($c) => preg_match('/^[A-Z]{3}$/', $c)));
            $all[$id] = ['id' => $id, 'name' => trim($g->name()) ?: $id, 'description' => trim($g->description()),
                'icon' => preg_match('/^[a-z0-9 -]+$/', $g->icon()) ? $g->icon() : 'fa-solid fa-credit-card',
                'currencies' => $currencies, 'builtin' => false, 'gateway' => $g, 'file' => "payments/$class.php"];
        } catch (Throwable $e) {
            $problems[$class] = "payments/$class.php is not used: " . $e->getMessage();
        }
    }
    return $all;
}

// Gateways in payments/ that couldn't be used, as class => what is wrong, for Settings to show.
function &payment_gateway_problems(): array
{
    static $problems = [];
    return $problems;
}

// payments/*Gateway.php, as class name => file.
function payment_gateway_files(): array
{
    $out = [];
    foreach (glob(ROOT_PATH . '/payments/*Gateway.php') ?: [] as $file) {
        $class = basename($file, '.php');
        if (preg_match('/^[A-Z][A-Za-z0-9]{0,60}Gateway$/', $class)) {
            $out[$class] = $file;
        }
    }
    return $out;
}

// Load one gateway file. A file that stops PHP while loading (a fatal error, such as a method whose
// signature doesn't match PaymentGateway's) would stop every payment page with it. So a mark is left
// in tmp/ while it loads: if the mark is still there more than 10 seconds later, the load never
// finished, and the file is skipped until it changes. The error itself is in Admin > Errors.
function payment_gateway_load(string $class, string $file, ?string &$problem)
{
    $stamp = @filemtime($file) . '-' . @filesize($file);
    $marks = ROOT_PATH . '/tmp/payments';
    $mark = "$marks/$class.loading";
    if (is_file($mark)) {
        if (trim((string) @file_get_contents($mark)) === $stamp) {
            if (@filemtime($mark) < time() - 10) {
                $problem = "payments/$class.php is turned off: it stopped PHP the last time it loaded (see Admin > Errors). Fix it and upload it again.";
                return null;
            }
        } else {
            @unlink($mark);
        }
    }
    if (!is_dir($marks)) {
        @mkdir($marks, 0755, true);
    }
    if (!is_file($mark) && ($h = @fopen($mark, 'x'))) {
        fwrite($h, $stamp);
        fclose($h);
    }
    try {
        require_once $file;
        if (!class_exists($class, false)) {
            $problem = "payments/$class.php is not used: it has no class named $class.";
            return null;
        }
        if (!is_subclass_of($class, 'PaymentGateway')) {
            $problem = "payments/$class.php is not used: $class must extend PaymentGateway.";
            return null;
        }
        return new $class();
    } catch (Throwable $e) {
        $problem = "payments/$class.php is not used: " . $e->getMessage() . ' (line ' . $e->getLine() . ').';
        return null;
    } finally {
        @unlink($mark);
    }
}

function payment_gateway(string $id): ?array
{
    return payment_gateways()[$id] ?? null;
}

// Whether the admin turned the method on (Settings > Payment Gateways). Every method starts off.
function payment_gateway_enabled(string $id): bool
{
    return payment_gateway($id) !== null && setting('gateway_' . $id . '_enabled', '0') === '1';
}

function payment_gateway_takes(string $id, string $currency): bool
{
    $g = payment_gateway($id);
    return $g !== null && ($g['currencies'] === [] || in_array(strtoupper($currency), $g['currencies'], true));
}

// The methods turned on, that can charge $currency (any, when null), limited to $only ids when given.
function payment_gateways_for(?string $currency = null, ?array $only = null): array
{
    $out = [];
    foreach (payment_gateways() as $id => $g) {
        if (!payment_gateway_enabled($id) || ($only !== null && !in_array($id, $only, true))) {
            continue;
        }
        if ($currency !== null && !payment_gateway_takes($id, $currency)) {
            continue;
        }
        $out[$id] = $g;
    }
    return $out;
}

// Start a payment with a gateway from payments/. $order: order, amount, currency, description,
// customer (name, email), cancel_url. Returns ['url' => ..., 'reference' => ...]; throws if it can't.
function payment_start(array $entry, array $order): array
{
    $g = $entry['gateway'];
    $currency = strtoupper((string) $order['currency']);
    $decimals = currency_decimals($currency);
    $id = $entry['id'];
    $res = $g->start([
        'order' => (string) $order['order'],
        'amount' => number_format((float) $order['amount'], $decimals, '.', ''),
        'amount_minor' => money_to_minor($order['amount'], $currency),
        'currency' => $currency,
        'description' => (string) $order['description'],
        'customer' => ['name' => (string) ($order['customer']['name'] ?? ''), 'email' => (string) ($order['customer']['email'] ?? '')],
        'return_url' => url("pay/$id/return?order=" . rawurlencode((string) $order['order'])),
        'cancel_url' => (string) $order['cancel_url'],
        'notify_url' => url("pay/$id/notify"),
    ]);
    $to = is_array($res) ? (string) ($res['url'] ?? '') : '';
    if (!filter_var($to, FILTER_VALIDATE_URL) || !in_array(strtolower((string) parse_url($to, PHP_URL_SCHEME)), ['https', 'http'], true)) {
        throw new RuntimeException($entry['name'] . ' gave no payment page address: ' . substr((string) json_encode($res), 0, 300));
    }
    $ref = $res['reference'] ?? null;
    return ['url' => $to, 'reference' => is_scalar($ref) && (string) $ref !== '' ? substr((string) $ref, 0, 100) : null];
}

// The blueprint for adding a payment method (docs/PAYMENT_GATEWAY_BLUEPRINT.md), with the code of
// PaymentGateway and of the example gateway, and this site's currencies, filled in. Settings gives it
// to the admin to paste into an AI assistant.
function payment_blueprint(): string
{
    $doc = (string) @file_get_contents(ROOT_PATH . '/docs/PAYMENT_GATEWAY_BLUEPRINT.md');
    $doc = trim(preg_replace('/^<!-- TEMPLATE.*?TEMPLATE -->\s*/s', '', $doc));

    $self = (string) file_get_contents(__FILE__);
    $a = strpos($self, '// BLUEPRINT:BEGIN');
    $b = strpos($self, '// BLUEPRINT:END');
    $base = ($a !== false && $b !== false) ? trim(substr($self, $a + 18, $b - $a - 18)) : '(see services/PaymentGateway.php)';
    $example = trim((string) @file_get_contents(ROOT_PATH . '/payments/examples/ExampleGateway.php'));

    $codes = [];
    foreach (get_currency_map() as $c) {
        if (!empty($c['enabled']) && !empty($c['code'])) {
            $codes[] = strtoupper((string) $c['code']);
        }
    }
    $site = global_currency()['code'];
    $codes = array_values(array_unique(array_merge([$site], $codes)));
    $taken = array_keys(array_filter(payment_gateways(), fn($g) => !$g['builtin']));

    return strtr($doc, [
        '{{BASE_CLASS}}' => "<?php\n\n" . $base,
        '{{EXAMPLE}}' => $example,
        '{{SITE_CURRENCY}}' => $site,
        '{{CURRENCIES}}' => implode(', ', $codes),
        '{{PHP_VERSION}}' => 'PHP ' . PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION,
        '{{EXISTING_IDS}}' => $taken ? ', or one this site already has (' . implode(', ', $taken) . ')' : '',
    ]) . "\n";
}
