<?php
// Invoices: one for each paid plan payment and each paid store order, issued the moment it's paid.
// Numbers come from one series with no gaps (Admin > Invoices > Settings: a prefix such as
// INV-{YYYY}- and the next number). An invoice keeps a copy of the seller, the buyer and the lines as
// they were when it was issued; a refund marks it refunded and never deletes it.
// Anyone with an invoice's link (a long random token) can see it and download its PDF: the buyer
// gets it in their billing history or on the order page.
final class Invoices
{
    public static function enabled(): bool
    {
        return setting('invoices_enabled', '1') === '1';
    }

    // The number for counter $n, issued at $time: INV-{YYYY}-00042
    public static function format(int $n, ?int $time = null): string
    {
        $time ??= time();
        $prefix = strtr((string) setting('invoice_prefix', 'INV-{YYYY}-'), [
            '{YYYY}' => date('Y', $time), '{YY}' => date('y', $time), '{MM}' => date('m', $time),
        ]);
        $digits = max(1, min(12, (int) setting('invoice_digits', '5')));
        return mb_substr($prefix, 0, 27) . str_pad((string) max(1, $n), $digits, '0', STR_PAD_LEFT);
    }

    public static function nextNumber(): int
    {
        return max(1, (int) setting('invoice_next_number', '1'));
    }

    public static function find(string $kind, string $ref): ?array
    {
        $s = db()->prepare("SELECT * FROM invoices WHERE kind = ? AND ref = ?");
        $s->execute([$kind, $ref]);
        return $s->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public static function byToken(string $token): ?array
    {
        if (!preg_match('/^[a-f0-9]{32}$/', $token)) {
            return null;
        }
        $s = db()->prepare("SELECT * FROM invoices WHERE token = ?");
        $s->execute([$token]);
        return $s->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public static function url(array $inv, bool $pdf = false): string
    {
        return url('invoice/' . $inv['token'] . ($pdf ? '/pdf' : ''));
    }

    // Invoices for some orders at once: [ref => invoice]
    public static function forRefs(string $kind, array $refs): array
    {
        $refs = array_values(array_unique(array_filter(array_map('strval', $refs))));
        if (!$refs) {
            return [];
        }
        $s = db()->prepare("SELECT * FROM invoices WHERE kind = ? AND ref IN (" . implode(',', array_fill(0, count($refs), '?')) . ")");
        $s->execute(array_merge([$kind], $refs));
        $out = [];
        foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $out[$row['ref']] = $row;
        }
        return $out;
    }

    // The seller as the settings say now
    public static function seller(): array
    {
        return [
            'name' => trim((string) setting('invoice_seller_name', '')) ?: (string) setting('app_name', 'LaunchX'),
            'address' => trim((string) setting('invoice_seller_address', '')),
            'country' => Tax::sellerCountry(),
            'tax_id' => trim((string) setting('invoice_seller_tax_id', '')),
            'email' => trim((string) setting('invoice_seller_email', '')),
        ];
    }

    // A plan payment, once it's paid. Nothing for a payment of 0 with no discount code (days an
    // admin gave), or while invoices are off.
    public static function forPayment(string $orderNumber): ?array
    {
        if (!self::enabled() || $orderNumber === '') {
            return null;
        }
        if ($have = self::find('plan', $orderNumber)) {
            return $have;
        }
        $s = db()->prepare("SELECT * FROM subscriptions WHERE order_number = ? AND status = 'paid'");
        $s->execute([$orderNumber]);
        $sub = $s->fetch(PDO::FETCH_ASSOC);
        if (!$sub || ((float) $sub['amount'] <= 0 && empty($sub['coupon_code']) && (float) ($sub['credit_amount'] ?? 0) <= 0)) {
            return null;
        }
        $user = User::find((int) $sub['user_id']);
        if (!$user) {
            return null;
        }
        $code = strtoupper((string) ($sub['currency_code'] ?: global_currency()['code']));
        $dp = currency_decimals($code);
        $total = round((float) $sub['amount'], $dp);
        $tax = round((float) ($sub['tax_amount'] ?? 0), $dp);
        $included = (int) ($sub['tax_included'] ?? 0) === 1;
        $discount = round((float) ($sub['discount_amount'] ?? 0), $dp);
        $credit = round((float) ($sub['credit_amount'] ?? 0), $dp); // the unused days of the plan left
        $goods = $included ? $total : round($total - $tax, $dp); // after the discount and the credit
        $subtotal = round($goods + $discount + $credit, $dp);
        $days = (int) ($sub['duration_days'] ?? 0);
        $desc = (string) $sub['plan_name'];
        if ($days > 0 && $sub['plan_name'] !== 'Extension Lifetime' && !preg_match('/\b' . $days . ' days\b/i', $desc)) {
            $desc .= ' · ' . $days . ' ' . ($days === 1 ? 'day' : 'days');
        }
        if (!empty($sub['stripe_subscription_id'])) {
            $desc .= ' · renews automatically';
        }
        $buyer = [
            'name' => trim((string) ($user['billing_name'] ?? '')) ?: (string) $user['name'],
            'contact' => trim((string) ($user['billing_name'] ?? '')) !== '' && trim((string) $user['billing_name']) !== trim((string) $user['name']) ? (string) $user['name'] : '',
            'email' => (string) $user['email'],
            'address' => trim((string) ($user['billing_address'] ?? '')),
            'country' => Tax::country($user['billing_country'] ?? '') ?: (string) ($sub['tax_country'] ?? ''),
            'tax_id' => trim((string) ($user['tax_id'] ?? '')),
        ];
        return self::issue('plan', $orderNumber, (int) $user['id'], $buyer, $code, [
            ['description' => $desc, 'qty' => 1, 'unit' => $subtotal, 'amount' => $subtotal],
        ], [
            'subtotal' => $subtotal,
            'discount' => $discount,
            'discount_code' => (string) ($sub['coupon_code'] ?? ''),
            'credit' => $credit,
            'credit_from' => (string) ($sub['credit_note'] ?? ''),
            'shipping' => 0.0,
            'fee' => 0.0,
            'tax' => $tax,
            'total' => $total,
        ], self::taxOf($sub), self::paidWith($sub['gateway'] ?? '', !empty($sub['stripe_subscription_id'])), (string) $sub['created_at']);
    }

    // A store order, once it's paid
    public static function forOrder(string $orderNumber): ?array
    {
        if (!self::enabled() || $orderNumber === '') {
            return null;
        }
        if ($have = self::find('store', $orderNumber)) {
            return $have;
        }
        $s = db()->prepare("SELECT * FROM orders WHERE order_number = ? AND status = 'paid'");
        $s->execute([$orderNumber]);
        $o = $s->fetch(PDO::FETCH_ASSOC);
        if (!$o || ((float) $o['total'] <= 0 && empty($o['coupon_code']))) {
            return null;
        }
        $code = strtoupper((string) $o['currency_code']);
        $dp = currency_decimals($code);
        $lines = [];
        $items = !empty($o['items']) ? json_decode((string) $o['items'], true) : null;
        if (is_array($items) && $items) {
            foreach ($items as $li) {
                $lines[] = [
                    'description' => (string) ($li['name'] ?? 'Item'),
                    'qty' => max(1, (int) ($li['qty'] ?? 1)),
                    'unit' => round((float) ($li['unit'] ?? 0), $dp),
                    'amount' => round((float) ($li['total'] ?? 0), $dp),
                ];
            }
        } else {
            $lines[] = ['description' => (string) ($o['product_name'] ?: 'Order ' . $o['order_number']), 'qty' => 1,
                'unit' => round((float) $o['subtotal'], $dp), 'amount' => round((float) $o['subtotal'], $dp)];
        }
        $bill = !empty($o['billing']) ? (json_decode((string) $o['billing'], true) ?: []) : [];
        $ship = !empty($o['shipping']) ? (json_decode((string) $o['shipping'], true) ?: []) : [];
        $address = trim((string) ($bill['address'] ?? ''));
        if ($address === '' && $ship) {
            $address = implode("\n", array_filter([
                trim((string) ($ship['address'] ?? '')),
                trim(trim((string) ($ship['postcode'] ?? '')) . ' ' . trim((string) ($ship['city'] ?? ''))),
                trim((string) ($ship['state'] ?? '')),
                trim((string) ($ship['country'] ?? '')),
            ]));
        }
        $company = trim((string) ($bill['company'] ?? ''));
        $buyer = [
            'name' => $company !== '' ? $company : ((string) $o['buyer_name'] ?: (string) $o['buyer_email']),
            'contact' => $company !== '' ? (string) $o['buyer_name'] : '',
            'email' => (string) $o['buyer_email'],
            'address' => $address,
            'country' => Tax::country($bill['country'] ?? '') ?: (string) ($o['tax_country'] ?? ''),
            'tax_id' => trim((string) ($bill['tax_id'] ?? '')),
        ];
        return self::issue('store', $o['order_number'], $o['user_id'] ? (int) $o['user_id'] : null, $buyer, $code, $lines, [
            'subtotal' => round((float) $o['subtotal'], $dp),
            'discount' => round((float) ($o['discount_amount'] ?? 0), $dp),
            'discount_code' => (string) ($o['coupon_code'] ?? ''),
            'shipping' => round((float) $o['shipping_amount'], $dp),
            'fee' => round((float) $o['fee_amount'], $dp),
            'fee_label' => (string) setting('store_fee_label', 'Processing fee'),
            'tax' => round((float) $o['tax_amount'], $dp),
            'total' => round((float) $o['total'], $dp),
        ], self::taxOf($o), self::paidWith($o['gateway'] ?? '', false), (string) $o['created_at']);
    }

    private static function taxOf(array $row): array
    {
        return [
            'rate' => (float) ($row['tax_rate'] ?? 0),
            'name' => (string) ($row['tax_name'] ?? ''),
            'country' => (string) ($row['tax_country'] ?? ''),
            'included' => (int) ($row['tax_included'] ?? 0) === 1,
            'reverse' => ($row['tax_name'] ?? '') !== '' && (float) ($row['tax_rate'] ?? 0) <= 0,
        ];
    }

    private static function paidWith(string $gateway, bool $stripeRenewal): string
    {
        if ($stripeRenewal || $gateway === '') {
            return $stripeRenewal ? 'Stripe' : '';
        }
        if ($gateway === 'coupon') {
            return 'Discount code';
        }
        if ($gateway === 'credit') {
            return 'Credit for unused days';
        }
        $g = function_exists('payment_gateway') ? payment_gateway($gateway) : null;
        return (string) ($g['name'] ?? ucfirst($gateway));
    }

    // Write the invoice with the next number. The counter row is locked until the invoice is in, so
    // two payments at once never share a number, and a failure gives the number back.
    private static function issue(string $kind, string $ref, ?int $userId, array $buyer, string $currency, array $lines, array $money, array $tax, string $paidWith, string $orderDate): ?array
    {
        $data = [
            'seller' => self::seller(),
            'buyer' => $buyer,
            'lines' => $lines,
            'money' => $money,
            'tax' => $tax,
            'paid_with' => $paidWith,
            'order_date' => $orderDate,
            'notes' => trim((string) setting('invoice_notes', '')),
        ];
        $db = db();
        try {
            $db->beginTransaction();
            $db->exec("INSERT IGNORE INTO settings (`key`, `value`) VALUES ('invoice_next_number', '1')");
            $n = max(1, (int) $db->query("SELECT `value` FROM settings WHERE `key` = 'invoice_next_number' FOR UPDATE")->fetchColumn());
            $used = $db->prepare("SELECT 1 FROM invoices WHERE number = ?");
            $number = self::format($n);
            for ($i = 0; $i < 10000; $i++) { // the counter was set back below numbers already used
                $used->execute([$number]);
                if (!$used->fetchColumn()) {
                    break;
                }
                $number = self::format(++$n);
            }
            $db->prepare("INSERT INTO invoices (number, kind, ref, user_id, token, buyer_name, buyer_email, currency_code, subtotal, discount, tax_amount, total, status, data, issued_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'paid', ?, NOW())")
                ->execute([$number, $kind, $ref, $userId, bin2hex(random_bytes(16)), mb_substr($buyer['name'], 0, 190), mb_substr($buyer['email'], 0, 190),
                    $currency, $money['subtotal'], $money['discount'], $money['tax'], $money['total'], json_encode($data, JSON_UNESCAPED_UNICODE)]);
            $db->prepare("UPDATE settings SET `value` = ? WHERE `key` = 'invoice_next_number'")->execute([(string) ($n + 1)]);
            $db->commit();
            $cache = &settings_cache();
            $cache['invoice_next_number'] = (string) ($n + 1);
        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            if ($e instanceof PDOException && (int) ($e->errorInfo[1] ?? 0) === 1062) {
                return self::find($kind, $ref); // issued a moment ago by the other delivery
            }
            logSystemError('error', 'Issuing the invoice for ' . $kind . ' ' . $ref . ' failed: ' . $e->getMessage(), __FILE__, __LINE__);
            return null;
        }
        $inv = self::find($kind, $ref);
        if ($inv && class_exists('Webhooks')) {
            Webhooks::event('invoice.issued', self::apiData($inv));
        }
        return $inv;
    }

    // A refund (or a dispute) marks the invoice; it keeps its number
    public static function refunded(string $kind, string $ref, string $status = 'refunded'): void
    {
        db()->prepare("UPDATE invoices SET status = ?, refunded_at = NOW() WHERE kind = ? AND ref = ? AND status = 'paid'")
            ->execute([$status === 'disputed' ? 'disputed' : 'refunded', $kind, $ref]);
    }

    // The invoice for the API and webhooks
    public static function apiData(array $inv): array
    {
        $d = json_decode((string) $inv['data'], true) ?: [];
        $money = fn($v) => ApiController::money($v, $inv['currency_code']);
        return [
            'number' => $inv['number'],
            'kind' => $inv['kind'] === 'plan' ? 'payment' : 'order',
            'order_number' => $inv['ref'],
            'status' => $inv['status'],
            'issued_at' => iso_date($inv['issued_at']),
            'currency' => $inv['currency_code'],
            'subtotal' => $money($inv['subtotal']),
            'discount' => $money($inv['discount']),
            'credit' => (float) ($d['money']['credit'] ?? 0) > 0 ? ['amount' => $money($d['money']['credit']), 'from_plan' => ($d['money']['credit_from'] ?? '') ?: null] : null,
            'tax' => $money($inv['tax_amount']),
            'tax_rate' => (float) ($d['tax']['rate'] ?? 0),
            'tax_name' => (string) ($d['tax']['name'] ?? ''),
            'total' => $money($inv['total']),
            'buyer' => [
                'name' => $d['buyer']['name'] ?? $inv['buyer_name'],
                'email' => $d['buyer']['email'] ?? $inv['buyer_email'],
                'country' => ($d['buyer']['country'] ?? '') ?: null,
                'tax_id' => ($d['buyer']['tax_id'] ?? '') ?: null,
            ],
            'url' => self::url($inv),
            'pdf_url' => self::url($inv, true),
        ];
    }

    // What an invoice says, line by line, for the page and the PDF alike. $money formats an amount.
    public static function document(array $inv, callable $money): array
    {
        $d = json_decode((string) $inv['data'], true) ?: [];
        $seller = $d['seller'] ?? [];
        $buyer = $d['buyer'] ?? [];
        $m = $d['money'] ?? [];
        $t = $d['tax'] ?? [];
        $cur = $inv['currency_code'];
        $fmt = fn($v) => $money((float) $v, $cur);
        $place = function (array $who) {
            $out = [];
            foreach (preg_split('/\r?\n/', (string) ($who['address'] ?? '')) as $l) {
                if (trim($l) !== '') {
                    $out[] = trim($l);
                }
            }
            if (!empty($who['country'])) {
                $out[] = country_name((string) $who['country']);
            }
            return $out;
        };
        $sellerLines = $place($seller);
        if (!empty($seller['tax_id'])) {
            $sellerLines[] = Tax::idLabel() . ': ' . $seller['tax_id'];
        }
        if (!empty($seller['email'])) {
            $sellerLines[] = $seller['email'];
        }
        $buyerLines = [];
        if (!empty($buyer['contact'])) {
            $buyerLines[] = $buyer['contact'];
        }
        $buyerLines = array_merge($buyerLines, $place($buyer));
        if (!empty($buyer['tax_id'])) {
            $buyerLines[] = Tax::idLabel() . ': ' . $buyer['tax_id'];
        }
        if (!empty($buyer['email'])) {
            $buyerLines[] = $buyer['email'];
        }

        $rows = [];
        foreach ($d['lines'] ?? [] as $l) {
            $rows[] = [(string) $l['description'], (string) (int) $l['qty'], $fmt($l['unit']), $fmt($l['amount'])];
        }

        $tax = (float) ($m['tax'] ?? 0);
        $taxLabel = Tax::label($t);
        $totals = [];
        $totals[] = [t('Subtotal'), $fmt($m['subtotal'] ?? 0), false];
        if ((float) ($m['discount'] ?? 0) > 0) {
            $totals[] = [(string) ($m['discount_code'] ?? '') !== '' ? t('Discount {code}', ['code' => $m['discount_code']]) : t('Discount'), '−' . $fmt($m['discount']), false];
        }
        if ((float) ($m['credit'] ?? 0) > 0) {
            $totals[] = [(string) ($m['credit_from'] ?? '') !== '' ? t('Unused days of {plan}', ['plan' => $m['credit_from']]) : t('Credit for unused days'), '−' . $fmt($m['credit']), false];
        }
        if ((float) ($m['shipping'] ?? 0) > 0) {
            $totals[] = [t('Shipping'), $fmt($m['shipping']), false];
        }
        if ((float) ($m['fee'] ?? 0) > 0) {
            $totals[] = [(string) ($m['fee_label'] ?? t('Processing fee')), $fmt($m['fee']), false];
        }
        if ($tax > 0 && empty($t['included'])) {
            $totals[] = [$taxLabel, $fmt($tax), false];
        } elseif (!empty($t['reverse'])) {
            $totals[] = [trim(($t['name'] ?? '') ?: t('Tax')) . ' 0%', $fmt(0), false];
        }
        $totals[] = [t('Total'), $fmt($m['total'] ?? 0), true];
        if ($tax > 0 && !empty($t['included'])) {
            $totals[] = [t('Includes {tax}', ['tax' => $taxLabel]), $fmt($tax), false];
            $totals[] = [t('Total before tax'), $fmt(((float) ($m['total'] ?? 0)) - $tax), false];
        }

        $notes = [];
        if (!empty($t['reverse'])) {
            $notes[] = t('Reverse charge: the buyer accounts for the tax.');
        }
        if (!empty($d['notes'])) {
            $notes[] = (string) $d['notes'];
        }
        $refundedAt = $inv['refunded_at'] ? locale_format((new DateTime())->setTimestamp(strtotime($inv['refunded_at'])), 'j M Y') : '';
        $status = $inv['status'] === 'paid' ? t('Paid') : ($inv['status'] === 'disputed'
            ? ($refundedAt ? t('Disputed on {date}', ['date' => $refundedAt]) : t('Disputed'))
            : ($refundedAt ? t('Refunded on {date}', ['date' => $refundedAt]) : t('Refunded')));

        return [
            'number' => $inv['number'],
            'date' => locale_format((new DateTime())->setTimestamp(strtotime($inv['issued_at'])), 'j M Y'),
            'status' => $status,
            'paid' => $inv['status'] === 'paid',
            'order' => $inv['ref'],
            'paid_with' => in_array((string) ($d['paid_with'] ?? ''), ['Discount code', 'Credit for unused days'], true) ? t((string) $d['paid_with']) : (string) ($d['paid_with'] ?? ''),
            'seller_name' => (string) ($seller['name'] ?? ''),
            'seller_lines' => $sellerLines,
            'buyer_name' => (string) ($buyer['name'] ?? $inv['buyer_name']),
            'buyer_lines' => $buyerLines,
            'rows' => $rows,
            'totals' => $totals,
            'notes' => $notes,
            'currency' => $cur,
        ];
    }

    // An amount the PDF's fonts can write: with the currency's symbol when they have it, else its code
    public static function pdfMoney(float $amount, string $code): string
    {
        $s = format_currency($amount, $code);
        if (InvoicePdf::writable($s)) {
            return $s;
        }
        return number_format($amount, currency_decimals($code)) . ' ' . $code;
    }
}
