<?php
// The developer API's pages: a user's API keys (on their profile), and Admin > Developer
// (the API on or off, its rate limit, webhooks and their deliveries, and every key there is).
class DeveloperController
{
    private const EXPIRY = ['never' => null, '30' => 30, '90' => 90, '365' => 365];

    private function back(): string
    {
        return url('user/' . hash_id(auth()['id'])) . '#api-keys';
    }

    // ---- A user's keys -------------------------------------------------------------------------

    public function createKey()
    {
        $user = auth();
        if (setting('api_enabled', '0') !== '1') {
            redirect_with($this->back(), 'error', 'The API is turned off.');
        }
        $name = trim((string) ($_POST['name'] ?? ''));
        $scope = (string) ($_POST['scope'] ?? 'read');
        $expiry = (string) ($_POST['expires'] ?? 'never');
        if ($name === '' || mb_strlen($name) > 80) {
            redirect_with($this->back(), 'error', 'Give the key a name (up to 80 characters), such as the app that will use it.');
        }
        if (!in_array($scope, ['read', 'write', 'admin'], true) || ($scope === 'admin' && ($user['role'] ?? '') !== 'Admin')) {
            redirect_with($this->back(), 'error', 'Choose what the key may do.');
        }
        if (!array_key_exists($expiry, self::EXPIRY)) {
            $expiry = 'never';
        }
        $count = db()->prepare("SELECT COUNT(*) FROM api_keys WHERE user_id = ?");
        $count->execute([$user['id']]);
        if ((int) $count->fetchColumn() >= 20) {
            redirect_with($this->back(), 'error', 'You have 20 keys. Revoke one you no longer use first.');
        }
        $token = 'lx_' . bin2hex(random_bytes(20));
        $days = self::EXPIRY[$expiry];
        db()->prepare("INSERT INTO api_keys (user_id, name, prefix, token_hash, scope, expires_at) VALUES (?, ?, ?, ?, ?, " . ($days ? "NOW() + INTERVAL $days DAY" : 'NULL') . ")")
            ->execute([$user['id'], $name, substr($token, 0, 10), hash('sha256', $token), $scope]);
        // Shown once, on the next page: only its hash is kept
        $_SESSION['new_api_key'] = $token;
        redirect_with($this->back(), 'success', 'Key made. Copy it now: it won\'t be shown again.');
    }

    public function revokeKey($id)
    {
        $user = auth();
        $s = db()->prepare("DELETE FROM api_keys WHERE id = ? AND user_id = ?");
        $s->execute([(int) $id, $user['id']]);
        redirect_with($this->back(), $s->rowCount() ? 'success' : 'error', $s->rowCount() ? 'Key revoked. Apps using it can no longer sign in.' : 'No such key.');
    }

    // ---- Admin > Developer ---------------------------------------------------------------------

    public function admin()
    {
        if (setting('webhook_secret', '') === '') {
            setting_set('webhook_secret', 'whsec_' . bin2hex(random_bytes(24)));
        }
        $keys = db()->query("SELECT k.id, k.name, k.prefix, k.scope, k.created_at, k.expires_at, k.last_used_at, k.last_used_ip, u.name AS user_name, u.email AS user_email, u.role
            FROM api_keys k JOIN users u ON u.id = k.user_id ORDER BY k.last_used_at IS NULL, k.last_used_at DESC, k.id DESC LIMIT 200")->fetchAll(PDO::FETCH_ASSOC);
        $deliveries = db()->query("SELECT id, event_id, event, status, attempts, response_code, response_body, next_attempt_at, delivered_at, created_at
            FROM webhook_deliveries ORDER BY id DESC LIMIT 25")->fetchAll(PDO::FETCH_ASSOC);
        view('admin/developer', ['keys' => $keys, 'deliveries' => $deliveries, 'title' => 'Developer']);
    }

    public function save()
    {
        $url = trim((string) ($_POST['webhook_url'] ?? ''));
        if ($url !== '' && (!preg_match('#^https?://#i', $url) || !filter_var($url, FILTER_VALIDATE_URL))) {
            redirect_with(url('admin/developer'), 'error', 'The webhook address must be a full address starting with https://');
        }
        $limit = (int) ($_POST['api_rate_limit'] ?? 120);
        if ($limit < 1 || $limit > 100000) {
            redirect_with(url('admin/developer'), 'error', 'Requests a minute: from 1 to 100000.');
        }
        $events = array_values(array_intersect(array_keys(Webhooks::EVENTS), (array) ($_POST['webhook_events'] ?? [])));
        $logged = ['api_enabled', 'api_rate_limit', 'webhooks_enabled', 'webhook_url', 'webhook_events'];
        $before = [];
        foreach ($logged as $k) {
            $before[$k] = setting($k, '');
        }
        setting_set('api_enabled', !empty($_POST['api_enabled']) ? '1' : '0');
        setting_set('api_rate_limit', (string) $limit);
        setting_set('webhooks_enabled', !empty($_POST['webhooks_enabled']) ? '1' : '0');
        setting_set('webhook_url', $url);
        setting_set('webhook_events', implode(',', $events));
        if (!empty($_POST['new_secret'])) {
            setting_set('webhook_secret', 'whsec_' . bin2hex(random_bytes(24)));
        }
        $after = [];
        foreach ($logged as $k) {
            $after[$k] = setting($k, '');
        }
        $changes = admin_log_changes($before, $after);
        if (!empty($_POST['new_secret'])) {
            $changes['webhook_secret'] = null;
        }
        if ($changes) {
            admin_log('settings.saved', ['settings', 'developer', ''], ['changes' => $changes]);
        }
        redirect_with(url('admin/developer'), 'success', 'Developer settings saved.');
    }

    public function test()
    {
        if (!Webhooks::enabled()) {
            redirect_with(url('admin/developer'), 'error', 'Turn webhooks on and give their address first.');
        }
        $id = 'evt_' . bin2hex(random_bytes(12));
        $payload = json_encode(['id' => $id, 'type' => 'ping', 'created' => gmdate('c'),
            'data' => ['message' => 'A test from ' . setting('app_name', 'LaunchX') . '. If you can read this, webhooks work.']], JSON_UNESCAPED_SLASHES);
        db()->prepare("INSERT INTO webhook_deliveries (event_id, event, payload, status, next_attempt_at) VALUES (?, 'ping', ?, 'pending', NOW())")
            ->execute([$id, $payload]);
        $ok = Webhooks::deliver((int) db()->lastInsertId());
        $row = db()->prepare("SELECT response_code, response_body FROM webhook_deliveries WHERE event_id = ?");
        $row->execute([$id]);
        $r = $row->fetch(PDO::FETCH_ASSOC);
        redirect_with(url('admin/developer') . '#deliveries', $ok ? 'success' : 'error', $ok
            ? 'The test event was delivered (HTTP ' . (int) $r['response_code'] . ').'
            : 'The test event wasn\'t delivered: ' . ($r['response_code'] ? 'HTTP ' . (int) $r['response_code'] : mb_substr((string) $r['response_body'], 0, 200)) . '. It will be tried again.');
    }

    public function retry($id)
    {
        db()->prepare("UPDATE webhook_deliveries SET status = 'pending' WHERE id = ? AND status <> 'delivered'")->execute([(int) $id]);
        $ok = Webhooks::deliver((int) $id);
        redirect_with(url('admin/developer') . '#deliveries', $ok ? 'success' : 'error', $ok ? 'Delivered.' : 'Still not delivered. See the answer in the list.');
    }

    public function adminRevokeKey($id)
    {
        $key = db()->prepare("SELECT k.name, k.prefix, u.email FROM api_keys k JOIN users u ON u.id = k.user_id WHERE k.id = ?");
        $key->execute([(int) $id]);
        $key = $key->fetch(PDO::FETCH_ASSOC);
        db()->prepare("DELETE FROM api_keys WHERE id = ?")->execute([(int) $id]);
        if ($key) {
            admin_log('api_key.revoked', ['api_key', (int) $id, $key['name'] . ' (' . $key['prefix'] . '…)'], ['owner' => $key['email']]);
        }
        redirect_with(url('admin/developer') . '#keys', 'success', 'Key revoked.');
    }
}
