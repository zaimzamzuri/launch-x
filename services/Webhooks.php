<?php
// Webhooks: LaunchX tells another app when something happens (a sign-up, a payment, an order...).
// Admin > Developer sets the address, the secret and the events. Each event is kept in
// webhook_deliveries and sent once the visitor's page is done, so nobody waits for it; one that
// fails is sent again by the cron job, later each time (1 min, 5 min, 30 min, 2 h, 12 h), then given up.
//
// What's sent: POST, JSON {"id": "evt_...", "type": "order.paid", "created": "2026-12-03T10:00:00+00:00", "data": {...}}
// with X-LaunchX-Event, X-LaunchX-Delivery, and X-LaunchX-Signature: t=<unix time>,v1=<hex HMAC-SHA256
// of "<t>.<body>" with the secret>. See docs/API.md for checking the signature.
final class Webhooks
{
    public const EVENTS = [
        'user.created' => 'Someone signed up, or an admin added a user',
        'user.deleted' => 'A member deleted their account, or an admin deleted it',
        'payment.succeeded' => 'A plan was paid for (a first payment or a renewal)',
        'payment.refunded' => 'A plan payment was refunded or disputed, and its access taken back',
        'payment.failed' => 'A Stripe renewal failed; the member keeps access through the grace period while Stripe tries again',
        'plan.changed' => 'A member moved to another plan, with the unused days of the old one taken off the price',
        'trial.started' => 'A member started a free trial',
        'subscription.expired' => "A user's plan ran out",
        'order.paid' => 'A store order was paid',
        'order.refunded' => 'A store order paid with Stripe was refunded or disputed',
        'invoice.issued' => 'An invoice was issued for a paid plan payment or store order',
        'ticket.created' => 'A support ticket was opened',
        'team.member_joined' => "Someone joined a team with an invite, and now shares the owner's plan",
        'team.member_left' => 'Someone left a team, or its owner removed them',
        'backup.failed' => 'A backup could not be made, or its copy could not be sent offsite',
        'usage.limit_reached' => 'A member used all of a limit on their plan (once a month for a monthly limit)',
    ];
    private const RETRY_AFTER = [60, 300, 1800, 7200, 43200];   // seconds, after each failed try
    private static array $queued = [];
    private static bool $flushing = false;

    public static function enabled(): bool
    {
        return setting('webhooks_enabled', '0') === '1' && self::url() !== '';
    }

    public static function url(): string
    {
        return trim((string) setting('webhook_url', ''));
    }

    // Record an event and send it when this request is done. Never throws: a webhook must not
    // break a payment or a sign-up.
    public static function event(string $type, array $data): void
    {
        try {
            if (!self::enabled() || !isset(self::EVENTS[$type])) {
                return;
            }
            $events = array_filter(explode(',', (string) setting('webhook_events', implode(',', array_keys(self::EVENTS)))));
            if (!in_array($type, $events, true)) {
                return;
            }
            $id = 'evt_' . bin2hex(random_bytes(12));
            $payload = json_encode(['id' => $id, 'type' => $type, 'created' => gmdate('c'), 'data' => $data],
                JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            db()->prepare("INSERT INTO webhook_deliveries (event_id, event, payload, status, next_attempt_at) VALUES (?, ?, ?, 'pending', NOW())")
                ->execute([$id, $type, $payload]);
            self::$queued[] = (int) db()->lastInsertId();
            if (count(self::$queued) === 1) {
                register_shutdown_function([self::class, 'flush']);
            }
        } catch (Throwable $e) {
            logSystemError('Warning', 'Webhook not recorded: ' . $e->getMessage(), __FILE__, __LINE__);
        }
    }

    // After the page is sent: deliver what this request recorded
    public static function flush(): void
    {
        if (self::$flushing) {
            return;
        }
        self::$flushing = true;
        if (function_exists('fastcgi_finish_request')) {
            @fastcgi_finish_request();
        }
        foreach (self::$queued as $id) {
            self::deliver($id);
        }
        self::$queued = [];
    }

    // The cron job: send again what failed and is due (at most 50 a run)
    public static function retryDue(): int
    {
        if (!self::enabled()) {
            return 0;
        }
        $ids = db()->query("SELECT id FROM webhook_deliveries WHERE status = 'pending' AND next_attempt_at <= NOW() ORDER BY id LIMIT 50")
            ->fetchAll(PDO::FETCH_COLUMN);
        foreach ($ids as $id) {
            self::deliver((int) $id);
        }
        // Keep 30 days of history
        db()->exec("DELETE FROM webhook_deliveries WHERE created_at < NOW() - INTERVAL 30 DAY");
        return count($ids);
    }

    // One try. A 2xx answer within 10 seconds counts as delivered.
    public static function deliver(int $id): bool
    {
        $row = db()->prepare("SELECT * FROM webhook_deliveries WHERE id = ?");
        $row->execute([$id]);
        $d = $row->fetch(PDO::FETCH_ASSOC);
        if (!$d || $d['status'] === 'delivered') {
            return true;
        }
        [$code, $body, $error] = self::post(self::url(), $d['event'], $d['event_id'], $d['payload']);
        $ok = $code >= 200 && $code < 300;
        $attempts = (int) $d['attempts'] + 1;
        if ($ok) {
            db()->prepare("UPDATE webhook_deliveries SET status = 'delivered', attempts = ?, response_code = ?, response_body = ?, delivered_at = NOW(), next_attempt_at = NULL WHERE id = ?")
                ->execute([$attempts, $code, mb_substr($body, 0, 500), $id]);
        } else {
            $wait = self::RETRY_AFTER[$attempts - 1] ?? null;
            db()->prepare("UPDATE webhook_deliveries SET status = ?, attempts = ?, response_code = ?, response_body = ?, next_attempt_at = " . ($wait ? "NOW() + INTERVAL $wait SECOND" : 'NULL') . " WHERE id = ?")
                ->execute([$wait ? 'pending' : 'failed', $attempts, $code ?: null, mb_substr($error !== '' ? $error : $body, 0, 500), $id]);
        }
        return $ok;
    }

    public static function signature(string $payload, int $time, string $secret): string
    {
        return 't=' . $time . ',v1=' . hash_hmac('sha256', $time . '.' . $payload, $secret);
    }

    // [status code (0 when there was no answer), body, error]
    private static function post(string $url, string $event, string $eventId, string $payload): array
    {
        if (!preg_match('#^https?://#i', $url)) {
            return [0, '', 'The webhook address must start with https:// or http://'];
        }
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'User-Agent: LaunchX-Webhooks/1',
                'X-LaunchX-Event: ' . $event,
                'X-LaunchX-Delivery: ' . $eventId,
                'X-LaunchX-Signature: ' . self::signature($payload, time(), (string) setting('webhook_secret', '')),
            ],
        ]);
        $body = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $error = $body === false ? curl_error($ch) : '';
        curl_close($ch);
        return [$code, is_string($body) ? $body : '', $error];
    }

    // What a user looks like in events and in the API
    public static function userData(array $u): array
    {
        // Access from their own plan or a team seat, whichever lasts longer
        $until = access_until($u);
        $team = team_access_for($u);
        return [
            'id' => (int) $u['id'],
            'name' => $u['name'],
            'email' => $u['email'],
            'phone' => $u['phone'] ?? null,
            'role' => $u['role'] ?? 'User',
            'email_verified' => !empty($u['email_verified_at']),
            'plan_id' => !empty($u['plan_id']) ? (int) $u['plan_id'] : null,
            'access_until' => $until !== null ? gmdate('c', strtotime($until)) : null,
            'active' => ($until !== null && strtotime($until) > time()) || ($team !== null && $team['active']),
            'renews' => (int) ($u['auto_renew'] ?? 0) === 1,
            'payment_failed' => !empty($u['payment_failed_at']),
            'trial_used' => !empty($u['trial_used_at']),
            'currency' => $u['currency_code'] ?? null,
            'timezone' => user_timezone($u),
            'locale' => user_locale($u),
            'country' => strtoupper((string) ($u['billing_country'] ?? '')) ?: ($u['country'] ?? null),
            'email_news' => (int) ($u['email_news'] ?? 1) === 1,
            'created_at' => !empty($u['created_at']) ? gmdate('c', strtotime($u['created_at'])) : null,
        ];
    }

    public static function userById(int $id): ?array
    {
        $s = db()->prepare("SELECT * FROM users WHERE id = ?");
        $s->execute([$id]);
        $u = $s->fetch(PDO::FETCH_ASSOC);
        return $u ? self::userData($u) : null;
    }
}
