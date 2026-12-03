<?php
// Admin > Broadcast: write one message and send it to the members you pick, in their inbox, as a
// push notification and by email (services/Broadcasts.php). Also the unsubscribe page every
// broadcast email links to, and the member's own "News by email" switch on their profile.
class BroadcastController
{
    public function index()
    {
        $db = db();
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $perPage = 10;
        $total = (int) $db->query("SELECT COUNT(*) FROM notifications")->fetchColumn();
        $totalPages = max(1, (int) ceil($total / $perPage));
        $page = min($page, $totalPages);
        $s = $db->prepare("SELECT * FROM notifications ORDER BY created_at DESC, id DESC LIMIT ? OFFSET ?");
        $s->bindValue(1, $perPage, PDO::PARAM_INT);
        $s->bindValue(2, ($page - 1) * $perPage, PDO::PARAM_INT);
        $s->execute();
        $sent = $s->fetchAll(PDO::FETCH_ASSOC);
        foreach ($sent as &$n) {
            $n['to'] = Broadcasts::describe($n);
            $n['queued'] = $this->queuedFor((int) $n['id']);
        }
        unset($n);

        $plans = $db->query("SELECT id, name, is_active FROM subscription_plans ORDER BY is_active DESC, amount ASC")->fetchAll(PDO::FETCH_ASSOC);
        // Countries members are in, most first
        $countries = [];
        $names = countries();
        foreach ($db->query("SELECT COALESCE(NULLIF(billing_country, ''), country) c, COUNT(*) n FROM users WHERE email_verified_at IS NOT NULL
            GROUP BY c HAVING c IS NOT NULL ORDER BY n DESC, c")->fetchAll(PDO::FETCH_ASSOC) as $r) {
            if (isset($names[$r['c']])) {
                $countries[$r['c']] = ['name' => $names[$r['c']][0], 'n' => (int) $r['n']];
            }
        }
        $locales = array_intersect_key(available_locales(), array_flip(enabled_locales()));
        view('admin/broadcast', [
            'sent' => $sent,
            'page' => $page,
            'totalPages' => $totalPages,
            'total' => $total,
            'plans' => $plans,
            'countries' => $countries,
            'locales' => $locales,
            'emailReady' => Broadcasts::emailReady(),
            'pushReady' => Broadcasts::pushReady(),
            'billing' => setting('billing_enabled', '1') === '1',
            'everyone' => Broadcasts::reach(Broadcasts::audience([])),
        ]);
    }

    // How many the audience on the form reaches (the page asks as the admin changes it)
    public function reach()
    {
        $r = Broadcasts::reach(Broadcasts::audience($_POST));
        unset($r['ids']);
        header('Content-Type: application/json');
        echo json_encode($r);
        exit;
    }

    public function send()
    {
        $title = trim((string) ($_POST['title'] ?? ''));
        $body = trim((string) ($_POST['message'] ?? ''));
        $link = trim((string) ($_POST['link'] ?? ''));
        $channels = array_values(array_intersect(Broadcasts::CHANNELS, (array) ($_POST['channels'] ?? [])));
        $back = url('admin/notifications');
        if ($title === '' || $body === '') {
            redirect_with($back, 'error', 'Give the broadcast a title and a message.');
        }
        if (mb_strlen($title) > 150) {
            redirect_with($back, 'error', 'Keep the title under 150 characters: it is the email subject and the notification heading.');
        }
        if ($link !== '' && Broadcasts::absolute($link) === '') {
            redirect_with($back, 'error', 'The link must start with https://, http:// or / (a page on this site).');
        }
        if (!Broadcasts::emailReady()) {
            $channels = array_values(array_diff($channels, ['email']));
        }
        if (!Broadcasts::pushReady()) {
            $channels = array_values(array_diff($channels, ['push']));
        }
        if (!$channels) {
            redirect_with($back, 'error', 'Pick at least one way to send it.');
        }
        $a = Broadcasts::audience($_POST);
        $r = Broadcasts::send($title, $body, $link === '' ? null : $link, $channels, $a, (int) auth()['id']);
        admin_log('notification.sent', ['notification', $r['id'], $title], [
            'to' => Broadcasts::describe(['audience' => json_encode($a)]),
            'by' => implode(', ', $channels),
            'members' => $r['members'],
        ]);
        $parts = [number_format($r['members']) . ' ' . ($r['members'] === 1 ? 'member' : 'members')];
        if ($r['emails']) {
            $parts[] = number_format($r['emails']) . ' ' . ($r['emails'] === 1 ? 'email' : 'emails') . ' on their way';
        }
        if ($r['pushed'] !== null) {
            $parts[] = 'pushed to ' . number_format($r['pushed']) . ' ' . ($r['pushed'] === 1 ? 'device' : 'devices');
        }
        redirect_with($back, 'success', 'Sent to ' . implode(', ', $parts) . '.');
    }

    // The email, to the admin only, to see it before members do
    public function test()
    {
        $title = trim((string) ($_POST['title'] ?? ''));
        $body = trim((string) ($_POST['message'] ?? ''));
        header('Content-Type: application/json');
        if ($title === '' || $body === '') {
            echo json_encode(['ok' => false, 'message' => 'Write a title and a message first.']);
            exit;
        }
        if (!Broadcasts::emailReady()) {
            echo json_encode(['ok' => false, 'message' => 'Set the From address in Settings > Email first.']);
            exit;
        }
        $me = User::find((int) auth()['id']);
        $mail = Broadcasts::email(['id' => 0, 'title' => '[Test] ' . $title, 'body' => $body, 'url' => trim((string) ($_POST['link'] ?? ''))], $me);
        $ok = $mail ? send_mail($me['email'], $mail[0], $mail[1], $mail[2], [], 'broadcast') : 'The "broadcast" email template is missing.';
        echo json_encode($ok === true
            ? ['ok' => true, 'message' => 'Sent to ' . $me['email'] . '.']
            : ['ok' => false, 'message' => 'It did not go: ' . $ok]);
        exit;
    }

    // Where the emails stand. While some wait and no background sender is running (a host that
    // can't start one, or one that stopped), this sends the next few itself, so an open page keeps
    // them going.
    public function progress()
    {
        $worked = null;
        if (Broadcasts::queued() > 0) {
            $worked = Broadcasts::work(8);
        }
        $ids = array_filter(array_map('intval', explode(',', (string) ($_POST['ids'] ?? ''))));
        $out = [];
        if ($ids) {
            $s = db()->prepare("SELECT id, emails_queued, emails_sent, emails_failed, unsubscribes FROM notifications WHERE id IN (" . implode(',', array_fill(0, count($ids), '?')) . ")");
            $s->execute(array_values($ids));
            foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $n) {
                $out[] = ['id' => (int) $n['id'], 'queued' => $this->queuedFor((int) $n['id']), 'sent' => (int) $n['emails_sent'],
                    'failed' => (int) $n['emails_failed'], 'total' => (int) $n['emails_queued'], 'unsubscribes' => (int) $n['unsubscribes']];
            }
        }
        header('Content-Type: application/json');
        echo json_encode(['broadcasts' => $out, 'sending' => $worked !== null || Broadcasts::queued() > 0]);
        exit;
    }

    public function settings()
    {
        $per = (string) max(0, min(6000, (int) ($_POST['broadcast_per_minute'] ?? 60)));
        $box = (string) ($_POST['news_signup'] ?? 'ticked');
        $box = in_array($box, ['ticked', 'unticked', 'off'], true) ? $box : 'ticked';
        $before = ['broadcast_per_minute' => Broadcasts::perMinute(), 'news_signup' => Broadcasts::signupBox()];
        setting_set('broadcast_per_minute', $per);
        setting_set('news_signup', $box);
        $changes = admin_log_changes($before, ['broadcast_per_minute' => (int) $per, 'news_signup' => $box]);
        if ($changes) {
            admin_log('settings.saved', ['settings', 'broadcast', ''], ['changes' => $changes]);
        }
        redirect_with(url('admin/notifications'), 'success', 'Broadcast settings saved.');
    }

    public function delete($id)
    {
        $s = db()->prepare("SELECT title FROM notifications WHERE id = ?");
        $s->execute([(int) $id]);
        $title = $s->fetchColumn();
        if ($title !== false) {
            db()->prepare("DELETE FROM notifications WHERE id = ?")->execute([(int) $id]);
            admin_log('notification.deleted', ['notification', (int) $id, $title]);
        }
        redirect_with(url('admin/notifications'), 'success', 'Deleted. Emails it hadn\'t sent yet won\'t go.');
    }

    public function deleteAll()
    {
        $n = (int) db()->query("SELECT COUNT(*) FROM notifications")->fetchColumn();
        db()->exec("DELETE FROM notifications");
        db()->exec("DELETE FROM notification_reads");
        admin_log('notification.deleted', ['notification', 0, 'every broadcast'], ['count' => $n]);
        redirect_with(url('admin/notifications'), 'success', 'Every broadcast deleted.');
    }

    private function queuedFor(int $id): int
    {
        $s = db()->prepare("SELECT COUNT(*) FROM broadcast_outbox WHERE notification_id = ? AND status = 'queued'");
        $s->execute([$id]);
        return (int) $s->fetchColumn();
    }

    // ---- Members ---------------------------------------------------------------------------

    // The link in every broadcast email. Opening it asks to confirm (mail scanners open links); the
    // button, and the one-click unsubscribe mail programs send (RFC 8058), post to the same address.
    public function unsubscribe($token)
    {
        $u = Broadcasts::byToken((string) $token);
        if (!$u) {
            abort(404);
        }
        $done = null;
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            $again = ($_POST['again'] ?? '') === '1';
            $from = (int) ($_GET['b'] ?? 0);
            Broadcasts::setNews((int) $u['id'], $again, $again ? null : ($from ?: null));
            $done = $again ? 'on' : 'off';
            $u['email_news'] = $again ? 1 : 0;
        }
        with_locale(user_locale($u), function () use ($u, $done, $token) {
            view('home/unsubscribe', [
                'member' => $u,
                'done' => $done,
                'action' => url('unsubscribe/' . $token) . (isset($_GET['b']) ? '?b=' . (int) $_GET['b'] : ''),
                'tabTitle' => t('Email preferences'),
            ]);
        });
        exit;
    }

    // The member's own switch (profile > Emails)
    public function news()
    {
        $me = auth();
        $on = ($_POST['email_news'] ?? '') === '1';
        Broadcasts::setNews((int) $me['id'], $on);
        redirect_with(url('user/' . hash_id($me['id'])) . '#emails', 'success', $on
            ? t("You'll get our news by email.")
            : t("You won't get our news by email any more."));
    }
}
