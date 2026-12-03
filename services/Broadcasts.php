<?php
// Broadcasts: one message to the members you pick, in their inbox, as a push notification and by
// email (Admin > Broadcast, or POST /api/v1/admin/notifications).
//
// The audience: everyone, paying members (team seats count) or free members, narrowed by plan,
// language, country (the billing country, else where they signed up from) and when they were last
// seen. Only verified accounts. Emails go only to members who haven't unsubscribed (users.email_news);
// every one carries an unsubscribe link and the List-Unsubscribe headers mail programs show as a button.
//
// Emails are queued in broadcast_outbox and sent in the background (scripts/broadcast.php), at the
// rate the admin sets. Where the host can't start background jobs, the cron job sends them, and so
// does the Broadcast page while it's open. One sender at a time (a lock file), so none goes twice.
class Broadcasts
{
    public const CHANNELS = ['inbox', 'push', 'email'];
    public const SEEN = ['any', 'within', 'over'];

    // Email can go out: a From address is set (Admin > Settings > Email)
    public static function emailReady(): bool
    {
        return filter_var(trim((string) setting('mail_from_address', '')), FILTER_VALIDATE_EMAIL) !== false;
    }

    // Push can go out: turned on, with the service account file Firebase needs to send
    public static function pushReady(): bool
    {
        return setting('fcm_enabled', '0') === '1' && trim((string) setting('fcm_service_account_path', '')) !== '';
    }

    // Emails a minute (0: as fast as the server sends them)
    public static function perMinute(): int
    {
        return max(0, min(6000, (int) setting('broadcast_per_minute', '60')));
    }

    // ---- Who it's for ----------------------------------------------------------------------

    // The audience the admin picked, cleaned: anything unknown is dropped.
    public static function audience(array $in): array
    {
        $access = (string) ($in['access'] ?? 'all');
        $access = in_array($access, ['all', 'paid', 'free'], true) ? $access : 'all';
        $plans = array_values(array_unique(array_filter(array_map('intval', (array) ($in['plans'] ?? [])))));
        if ($plans) {
            $known = db()->query("SELECT id FROM subscription_plans")->fetchAll(PDO::FETCH_COLUMN);
            $plans = array_values(array_intersect($plans, array_map('intval', $known)));
        }
        $locales = array_values(array_intersect(array_map('strval', (array) ($in['locales'] ?? [])), array_keys(available_locales())));
        $countries = array_values(array_intersect(array_map(fn($c) => strtoupper(trim((string) $c)), (array) ($in['countries'] ?? [])), array_keys(countries())));
        $seen = (string) ($in['seen'] ?? 'any');
        $seen = in_array($seen, self::SEEN, true) ? $seen : 'any';
        $days = max(1, min(3650, (int) ($in['days'] ?? 30)));
        if ($plans) {
            $access = 'paid'; // members on a plan are paying for it
        }
        $user = (int) ($in['user'] ?? 0);
        return ['access' => $access, 'plans' => $plans, 'locales' => $locales, 'countries' => $countries, 'seen' => $seen, 'days' => $seen === 'any' ? null : $days]
            + ($user > 0 ? ['user' => $user] : []);
    }

    // Everyone, all paying or all free members: the inbox can use its own audience, no list needed
    public static function simple(array $a): bool
    {
        return empty($a['user']) && !$a['plans'] && !$a['locales'] && !$a['countries'] && $a['seen'] === 'any';
    }

    // The ids of the members it reaches
    public static function members(array $a): array
    {
        $where = ['u.email_verified_at IS NOT NULL'];
        $p = [];
        if (!empty($a['user'])) {
            $where[] = 'u.id = ?';
            $p[] = (int) $a['user'];
        }
        if ($a['locales']) {
            $def = default_locale();
            $where[] = '(u.locale IN (' . self::marks($a['locales']) . ')' . (in_array($def, $a['locales'], true) ? " OR u.locale IS NULL OR u.locale = ''" : '') . ')';
            array_push($p, ...$a['locales']);
        }
        if ($a['countries']) {
            $where[] = "COALESCE(NULLIF(u.billing_country, ''), u.country) IN (" . self::marks($a['countries']) . ')';
            array_push($p, ...$a['countries']);
        }
        if ($a['seen'] !== 'any') {
            // within: seen in the last N days; over: not seen for N days or more
            $cut = date('Y-m-d', strtotime('-' . (int) $a['days'] . ' days'));
            $where[] = $a['seen'] === 'within' ? 'u.last_seen_at > ?' : '(u.last_seen_at IS NULL OR u.last_seen_at <= ?)';
            $p[] = $cut;
        }
        $s = db()->prepare("SELECT u.id, u.plan_id, u.expires_at, u.extension FROM users u WHERE " . implode(' AND ', $where) . " ORDER BY u.id");
        $s->execute($p);
        $rows = $s->fetchAll(PDO::FETCH_ASSOC);
        if ($a['access'] === 'all' && !$a['plans']) {
            return array_map(fn($r) => (int) $r['id'], $rows);
        }

        // Paying or not: their own plan, or a seat on a team whose owner's plan is on
        $billingOff = setting('billing_enabled', '1') !== '1';
        $onTeam = array_flip(array_map('intval', db()->query("SELECT user_id FROM team_members WHERE joined_at IS NOT NULL AND user_id IS NOT NULL")->fetchAll(PDO::FETCH_COLUMN)));
        $ownerPlan = [];
        $ids = [];
        foreach ($rows as $r) {
            $id = (int) $r['id'];
            $own = (int) ($r['extension'] ?? 0) === 1 || (!empty($r['expires_at']) && strtotime($r['expires_at']) > time());
            $planIds = $own && $r['plan_id'] !== null ? [(int) $r['plan_id']] : [];
            $paid = $billingOff || $own;
            if (isset($onTeam[$id]) && (!$own || $a['plans'])) {
                $t = Teams::access($id);
                if ($t && $t['active']) {
                    $paid = true;
                    if (!array_key_exists($t['owner_id'], $ownerPlan)) {
                        $o = db()->prepare("SELECT plan_id FROM users WHERE id = ?");
                        $o->execute([$t['owner_id']]);
                        $ownerPlan[$t['owner_id']] = ($v = $o->fetchColumn()) !== false && $v !== null ? (int) $v : null;
                    }
                    if ($ownerPlan[$t['owner_id']] !== null) {
                        $planIds[] = $ownerPlan[$t['owner_id']];
                    }
                }
            }
            if ($a['plans']) {
                if ($paid && array_intersect($planIds, $a['plans'])) {
                    $ids[] = $id;
                }
            } elseif ($a['access'] === 'paid' ? $paid : !$paid) {
                $ids[] = $id;
            }
        }
        return $ids;
    }

    // How many it reaches: members, and of them, how many by email and on a device for push
    public static function reach(array $a): array
    {
        $ids = self::members($a);
        $email = 0;
        $push = 0;
        foreach (array_chunk($ids, 1000) as $chunk) {
            $in = self::marks($chunk);
            $s = db()->prepare("SELECT COUNT(*) FROM users WHERE id IN ($in) AND email_news = 1 AND email IS NOT NULL AND email <> ''");
            $s->execute($chunk);
            $email += (int) $s->fetchColumn();
            $s = db()->prepare("SELECT COUNT(DISTINCT user_id) FROM push_tokens WHERE user_id IN ($in)");
            $s->execute($chunk);
            $push += (int) $s->fetchColumn();
        }
        return ['members' => count($ids), 'email' => $email, 'push' => $push, 'ids' => $ids];
    }

    // The audience in a few words, for the list of sent broadcasts (admin only, so English)
    public static function describe(array $n): string
    {
        $a = json_decode((string) ($n['audience'] ?? ''), true);
        if (!is_array($a)) {
            return match ($n['target_type'] ?? 'all') {
                'pro' => 'Paying members',
                'free' => 'Free members',
                'specific' => 'One member',
                default => 'Everyone',
            };
        }
        if (!empty($a['user'])) {
            return 'One member';
        }
        $parts = [['all' => 'Everyone', 'paid' => 'Paying members', 'free' => 'Free members'][$a['access'] ?? 'all'] ?? 'Everyone'];
        if (!empty($a['plans'])) {
            $s = db()->prepare("SELECT name FROM subscription_plans WHERE id IN (" . self::marks($a['plans']) . ") ORDER BY amount");
            $s->execute($a['plans']);
            $names = $s->fetchAll(PDO::FETCH_COLUMN);
            $parts = ['On ' . ($names ? implode(', ', $names) : 'a deleted plan')];
        }
        if (!empty($a['locales'])) {
            $all = available_locales();
            $parts[] = implode(', ', array_map(fn($c) => $all[$c]['english'] ?? $c, $a['locales']));
        }
        if (!empty($a['countries'])) {
            $parts[] = implode(', ', $a['countries']);
        }
        if (($a['seen'] ?? 'any') === 'within') {
            $parts[] = 'seen in the last ' . (int) $a['days'] . ' days';
        } elseif (($a['seen'] ?? 'any') === 'over') {
            $parts[] = 'not seen for ' . (int) $a['days'] . '+ days';
        }
        return implode(' · ', $parts);
    }

    // ---- Sending ---------------------------------------------------------------------------

    // Send it: kept for the inbox when asked, pushed to devices, and emails queued for the
    // background sender. Returns the notification's id and its numbers.
    public static function send(string $title, string $body, ?string $url, array $channels, array $a, ?int $by = null): array
    {
        $channels = array_values(array_intersect(self::CHANNELS, $channels));
        $reach = self::reach($a);
        $ids = $reach['ids'];
        $type = !empty($a['user']) ? 'specific' : (self::simple($a) ? ['all' => 'all', 'paid' => 'pro', 'free' => 'free'][$a['access']] : 'list');
        $inbox = in_array('inbox', $channels, true);
        db()->prepare("INSERT INTO notifications (user_id, title, body, url, target_type, in_inbox, channels, audience, recipients, sent_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)")
            ->execute([!empty($a['user']) ? (int) $a['user'] : null, $title, $body, $url ?: null, $type, $inbox ? 1 : 0, implode(',', $channels),
                json_encode($a, JSON_UNESCAPED_UNICODE), count($ids), $by]);
        $nid = (int) db()->lastInsertId();

        if ($inbox && $type === 'list') {
            foreach (array_chunk($ids, 500) as $chunk) {
                $rows = implode(',', array_fill(0, count($chunk), '(?, ?)'));
                $vals = [];
                foreach ($chunk as $uid) {
                    array_push($vals, $nid, $uid);
                }
                db()->prepare("INSERT IGNORE INTO notification_recipients (notification_id, user_id) VALUES $rows")->execute($vals);
            }
        }

        $pushed = null;
        if (in_array('push', $channels, true) && self::pushReady()) {
            $pushed = self::push($title, $body, (string) $url, $ids);
            db()->prepare("UPDATE notifications SET pushed = ? WHERE id = ?")->execute([$pushed, $nid]);
        }

        $queued = 0;
        if (in_array('email', $channels, true) && self::emailReady()) {
            foreach (array_chunk($ids, 1000) as $chunk) {
                $s = db()->prepare("INSERT INTO broadcast_outbox (notification_id, user_id) SELECT ?, id FROM users
                    WHERE id IN (" . self::marks($chunk) . ") AND email_news = 1 AND email IS NOT NULL AND email <> '' ORDER BY id");
                $s->execute(array_merge([$nid], $chunk));
                $queued += $s->rowCount();
            }
            db()->prepare("UPDATE notifications SET emails_queued = ? WHERE id = ?")->execute([$queued, $nid]);
            if ($queued > 0) {
                self::kick();
            }
        }
        return ['id' => $nid, 'members' => count($ids), 'pushed' => $pushed, 'emails' => $queued, 'type' => $type];
    }

    // Push to the devices of these members (Firebase Cloud Messaging). The number of devices.
    public static function push(string $title, string $body, string $url, array $ids): int
    {
        $path = trim((string) setting('fcm_service_account_path', ''));
        if ($path === '' || !$ids) {
            return 0;
        }
        require_once ROOT_PATH . '/services/FcmService.php';
        $tokens = [];
        foreach (array_chunk($ids, 1000) as $chunk) {
            $s = db()->prepare("SELECT token FROM push_tokens WHERE user_id IN (" . self::marks($chunk) . ")");
            $s->execute($chunk);
            array_push($tokens, ...$s->fetchAll(PDO::FETCH_COLUMN));
        }
        if (!$tokens) {
            return 0;
        }
        $results = (new FcmService(ROOT_PATH . '/' . $path))->send($tokens, $title, $body, $url);
        // Forget devices Firebase says are gone
        if (is_array($results)) {
            $gone = [];
            foreach ($results as $token => $res) {
                foreach ($res['error']['details'] ?? [] as $d) {
                    if (in_array($d['errorCode'] ?? '', ['UNREGISTERED', 'INVALID_ARGUMENT'], true)) {
                        $gone[] = $token;
                        break;
                    }
                }
            }
            foreach (array_chunk($gone, 500) as $chunk) {
                db()->prepare("DELETE FROM push_tokens WHERE token IN (" . self::marks($chunk) . ")")->execute($chunk);
            }
        }
        return count($tokens);
    }

    // Emails waiting to be sent, across all broadcasts
    public static function queued(): int
    {
        return (int) db()->query("SELECT COUNT(*) FROM broadcast_outbox WHERE status = 'queued'")->fetchColumn();
    }

    // Start the background sender (scripts/broadcast.php). False where the host doesn't allow it.
    public static function kick(): bool
    {
        if (!php_function_enabled('popen')) {
            return false;
        }
        // The site's address goes along, for the links in the emails (config.php's APP_URL wins)
        $args = escapeshellarg(php_cli_binary()) . ' ' . escapeshellarg(ROOT_PATH . '/scripts/broadcast.php') . ' ' . escapeshellarg(BASE_URL);
        $p = @popen(PHP_OS_FAMILY === 'Windows' ? 'start /B "" ' . $args : $args . ' > /dev/null 2>&1 &', 'r');
        if ($p === false) {
            return false;
        }
        pclose($p);
        return true;
    }

    // Send queued emails for up to $seconds, at the rate set. Returns how many went (sent or
    // failed), or null when another sender already holds the lock.
    public static function work(int $seconds, ?int $max = null): ?int
    {
        $dir = ROOT_PATH . '/tmp';
        if (!is_dir($dir)) {
            @mkdir($dir, 0700, true);
        }
        $lock = @fopen($dir . '/broadcast.lock', 'c');
        if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
            if ($lock) {
                fclose($lock);
            }
            return null;
        }
        $end = microtime(true) + $seconds;
        $per = self::perMinute();
        $gap = $per > 0 ? 60 / $per : 0;
        $done = 0;
        $failsInARow = 0;
        try {
            while (microtime(true) < $end && ($max === null || $done < $max)) {
                $row = db()->query("SELECT id, notification_id, user_id, attempts FROM broadcast_outbox WHERE status = 'queued' ORDER BY attempts, id LIMIT 1")->fetch(PDO::FETCH_ASSOC);
                if (!$row) {
                    break;
                }
                $t0 = microtime(true);
                $ok = self::deliver($row);
                $done++;
                // The mail server keeps refusing: stop for now, and try again on the next run
                $failsInARow = $ok === false ? $failsInARow + 1 : 0;
                if ($failsInARow >= 5) {
                    break;
                }
                if ($gap > 0) {
                    $wait = $gap - (microtime(true) - $t0);
                    if ($wait > 0 && microtime(true) + $wait < $end) {
                        usleep((int) ($wait * 1000000));
                    }
                }
            }
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
        return $done;
    }

    // One queued email: sent (true), failed for now (false), or skipped (null: they unsubscribed
    // or the account is gone).
    private static function deliver(array $row): ?bool
    {
        static $notes = [];
        $nid = (int) $row['notification_id'];
        if (!array_key_exists($nid, $notes)) {
            $s = db()->prepare("SELECT * FROM notifications WHERE id = ?");
            $s->execute([$nid]);
            $notes[$nid] = $s->fetch(PDO::FETCH_ASSOC) ?: null;
        }
        $u = User::find((int) $row['user_id']);
        if (!$notes[$nid] || !$u || (int) ($u['email_news'] ?? 1) !== 1 || empty($u['email'])) {
            db()->prepare("UPDATE broadcast_outbox SET status = 'skipped' WHERE id = ?")->execute([$row['id']]);
            return null;
        }
        $mail = self::email($notes[$nid], $u);
        $sent = $mail ? send_mail($u['email'], $mail[0], $mail[1], $mail[2], [], 'broadcast') : 'The "broadcast" email template is missing.';
        if ($sent === true) {
            db()->prepare("UPDATE broadcast_outbox SET status = 'sent', sent_at = NOW(), attempts = attempts + 1, error = NULL WHERE id = ?")->execute([$row['id']]);
            db()->prepare("UPDATE notifications SET emails_sent = emails_sent + 1 WHERE id = ?")->execute([$nid]);
            return true;
        }
        $tries = (int) $row['attempts'] + 1;
        $error = mb_substr((string) $sent, 0, 250);
        if ($tries >= 3) {
            db()->prepare("UPDATE broadcast_outbox SET status = 'failed', attempts = ?, error = ? WHERE id = ?")->execute([$tries, $error, $row['id']]);
            db()->prepare("UPDATE notifications SET emails_failed = emails_failed + 1 WHERE id = ?")->execute([$nid]);
        } else {
            db()->prepare("UPDATE broadcast_outbox SET attempts = ?, error = ? WHERE id = ?")->execute([$tries, $error, $row['id']]);
        }
        return false;
    }

    // The email for one member: [subject, HTML, headers], in their language
    public static function email(array $n, array $u): ?array
    {
        $locale = user_locale($u);
        $unsub = self::unsubscribeUrl($u, (int) ($n['id'] ?? 0));
        return with_locale($locale, function () use ($n, $u, $locale, $unsub) {
            $link = self::absolute((string) ($n['url'] ?? ''));
            $button = $link === '' ? '' : "<p style='text-align: center;'><a href='" . htmlspecialchars($link, ENT_QUOTES) . "' class='btn'>" . te('Open') . '</a></p>';
            $first = trim(explode(' ', trim((string) ($u['name'] ?? '')))[0] ?? '');
            $mail = email_template_render($u['email'], 'broadcast', [
                'locale' => $locale,
                'name' => htmlspecialchars($first !== '' ? $first : t('there')),
                'title' => htmlspecialchars((string) $n['title']),
                'message' => self::html((string) $n['body']),
                'button' => $button,
                'unsubscribe_url' => htmlspecialchars($unsub, ENT_QUOTES),
            ]);
            if ($mail === null) {
                return null;
            }
            // The subject is a header, not HTML: take the escaping back off
            $subject = html_entity_decode($mail[0], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            return [$subject, $mail[1], [
                'List-Unsubscribe' => '<' . $unsub . '>',
                'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
            ]];
        });
    }

    // A message as HTML: escaped, links made clickable, a blank line starts a paragraph
    public static function html(string $text): string
    {
        $out = '';
        foreach (preg_split('/\R\s*\R/', trim($text)) ?: [] as $para) {
            $h = htmlspecialchars(trim($para), ENT_QUOTES, 'UTF-8');
            $h = preg_replace('~\bhttps?://[^\s<]+?(?=[.,;:!?)\]]*(?:\s|$|<))~i', '<a href="$0">$0</a>', $h);
            $out .= '<p>' . nl2br($h, false) . '</p>';
        }
        return $out;
    }

    // A link from the form, as a full address (a path on this site gets the site's address)
    public static function absolute(string $link): string
    {
        $link = trim($link);
        if ($link === '') {
            return '';
        }
        if (str_starts_with($link, '/') && !str_starts_with($link, '//')) {
            return url(ltrim($link, '/'));
        }
        return preg_match('#^https?://#i', $link) ? $link : '';
    }

    // ---- Unsubscribing ---------------------------------------------------------------------

    // The member's unsubscribe link (made the first time), naming the broadcast it came from
    public static function unsubscribeUrl(array $u, int $nid = 0): string
    {
        $token = (string) ($u['unsubscribe_token'] ?? '');
        if (!preg_match('/^[a-f0-9]{32}$/', $token)) {
            $token = bin2hex(random_bytes(16));
            db()->prepare("UPDATE users SET unsubscribe_token = ? WHERE id = ? AND unsubscribe_token IS NULL")->execute([$token, $u['id']]);
            $s = db()->prepare("SELECT unsubscribe_token FROM users WHERE id = ?");
            $s->execute([$u['id']]);
            $token = (string) $s->fetchColumn();
        }
        return url('unsubscribe/' . $token) . ($nid > 0 ? '?b=' . $nid : '');
    }

    public static function byToken(string $token): ?array
    {
        if (!preg_match('/^[a-f0-9]{32}$/', $token)) {
            return null;
        }
        $s = db()->prepare("SELECT * FROM users WHERE unsubscribe_token = ?");
        $s->execute([$token]);
        return $s->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    // Turn a member's broadcast emails on or off. Off also drops the ones still queued for them and,
    // from a link in a broadcast, counts toward that broadcast's unsubscribes. True when it changed.
    public static function setNews(int $userId, bool $on, ?int $fromBroadcast = null): bool
    {
        $s = db()->prepare("UPDATE users SET email_news = ?, email_news_at = NOW() WHERE id = ? AND email_news <> ?");
        $s->execute([$on ? 1 : 0, $userId, $on ? 1 : 0]);
        if ($s->rowCount() === 0) {
            return false;
        }
        if (!$on) {
            db()->prepare("UPDATE broadcast_outbox SET status = 'skipped' WHERE user_id = ? AND status = 'queued'")->execute([$userId]);
            if ($fromBroadcast) {
                db()->prepare("UPDATE notifications SET unsubscribes = unsubscribes + 1 WHERE id = ?")->execute([$fromBroadcast]);
            }
        }
        return true;
    }

    // Whether the sign-up form's "Email me news" box starts ticked: 'ticked', 'unticked' (only
    // those who tick it get news; what the law asks in the EU and UK) or 'off' (no box: everyone gets
    // news until they unsubscribe).
    public static function signupBox(): string
    {
        $v = (string) setting('news_signup', 'ticked');
        return in_array($v, ['ticked', 'unticked', 'off'], true) ? $v : 'ticked';
    }

    private static function marks(array $list): string
    {
        return implode(',', array_fill(0, max(1, count($list)), '?'));
    }
}
