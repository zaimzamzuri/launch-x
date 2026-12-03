<?php
class ExtAuthController {
    private function cors() {
        header('Access-Control-Allow-Origin: *');
        header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
        header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Auth-Token, X-Ext-Version');
        header('Content-Type: application/json');
        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') { http_response_code(204); exit; }
    }

    private function gatePayload($user) {
        $exp = access_until($user);   // their own plan or a team seat, whichever lasts longer
        $daysLeft = !empty($exp) ? max(0, (int) ceil((strtotime($exp) - time()) / 86400)) : null;
        // users has no plan_name column: look the name up from the user's plan
        $planName = null;
        if (!empty($user['plan_id'])) {
            $ps = db()->prepare("SELECT name FROM subscription_plans WHERE id = ?");
            $ps->execute([$user['plan_id']]);
            $planName = $ps->fetchColumn() ?: null;
        }
        $extVersion = $_SERVER['HTTP_X_EXT_VERSION'] ?? ($_GET['ev'] ?? '0');
        $min = setting('ext_min_version', '1.0.0');
        $base = rtrim(setting('app_url', url('')), '/');
        return [
            'subscription' => [
                'active'     => user_has_active_access($user),
                'plan_name'  => $planName,
                'expires_at' => $exp,
                'days_left'  => $daysLeft,
            ],
            'version' => [
                'min'          => $min,
                'latest'       => ltrim(setting('ext_version', '1.0.0'), 'vV'),
                'download_url' => $base . '/extension',
                'blocked'      => !version_gte($extVersion, $min),
            ],
        ];
    }

    public function login() {
        $this->cors();
        $email = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';
        $client = substr(trim($_POST['client'] ?? 'ext'), 0, 40);
        if ($email === '' || $password === '') { echo json_encode(['success'=>false,'error'=>'Email and password are required.']); return; }
        // Throttle this unauthenticated, CSRF-excluded credential endpoint (per IP+email AND per IP).
        if (!$this->loginThrottleOk($email)) { echo json_encode(['success'=>false,'error'=>'Too many attempts. Please try again in a few minutes.']); return; }
        $stmt = db()->prepare("SELECT * FROM users WHERE email = ? LIMIT 1");
        $stmt->execute([$email]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$user || !password_verify($password, $user['password'])) { echo json_encode(['success'=>false,'error'=>'Invalid credentials.']); return; }
        if (setting('disable_email_verify','0') !== '1' && empty($user['email_verified_at'])) { echo json_encode(['success'=>false,'error'=>'Please verify your email first.']); return; }
        $this->loginThrottleClear($email); // good credentials — reset this pair's counter
        if (twofa_enabled($user)) {
            $code = trim((string) ($_POST['code'] ?? ''));
            if ($code === '') {
                echo json_encode(['success' => false, 'two_step_required' => true, 'error' => 'Enter the code from your authenticator app.']);
                return;
            }
            if (!rate_limit_hit('twofa:' . $user['id'], 10, 900)) {
                echo json_encode(['success' => false, 'two_step_required' => true, 'error' => 'Too many wrong codes. Please wait 15 minutes.']);
                return;
            }
            if (!twofa_check($user, $code)) {
                echo json_encode(['success' => false, 'two_step_required' => true, 'error' => "That code didn't work. Use the newest code from your app, or a recovery code."]);
                return;
            }
            rate_limit_clear('twofa:' . $user['id']);
        }
        $token = bin2hex(random_bytes(32));
        db()->prepare("INSERT INTO api_tokens (user_id, token, client) VALUES (?, ?, ?)")->execute([$user['id'], api_token_hash($token), $client]);
        echo json_encode(array_merge(['success'=>true, 'token'=>$token, 'user'=>['name'=>$user['name'] ?? '', 'email'=>$user['email']]], $this->gatePayload($user)));
    }

    public function session() {
        $this->cors();
        $user = api_user_by_token();
        if (!$user) { http_response_code(401); echo json_encode(['success'=>false,'error'=>'Invalid or missing token.']); return; }
        echo json_encode(array_merge(['success'=>true, 'user'=>['name'=>$user['name'] ?? '', 'email'=>$user['email']]], $this->gatePayload($user)));
    }

    public function logout() {
        $this->cors();
        $token = $_POST['token'] ?? ($_SERVER['HTTP_AUTHORIZATION'] ?? '');
        if (stripos($token, 'Bearer ') === 0) { $token = substr($token, 7); }
        $token = trim($token);
        if ($token !== '') { db()->prepare("DELETE FROM api_tokens WHERE token = ?")->execute([api_token_hash($token)]); }
        echo json_encode(['success'=>true]);
    }

    // ── Login throttle ─────────────────────────────────────────────────────
    // File-based counters under tmp/ (outside the web root). No DB, no Composer —
    // works on locked-down shared hosting. Generic error on trip.
    private function throttleDir() {
        $dir = ROOT_PATH . '/tmp/ext_login_throttle';
        if (!is_dir($dir)) { @mkdir($dir, 0775, true); }
        return $dir;
    }

    // Increment a bucket's counter; true while still within $max over $window seconds.
    private function throttleBump($bucket, $max, $window) {
        $file = $this->throttleDir() . '/' . hash('sha256', $bucket) . '.json';
        $now = time();
        $count = 1; $start = $now;
        if (is_file($file)) {
            $raw = json_decode((string) @file_get_contents($file), true);
            if (is_array($raw) && ($now - (int) ($raw['start'] ?? 0)) < $window) {
                $count = (int) ($raw['count'] ?? 0) + 1;
                $start = (int) ($raw['start'] ?? $now);
            }
        }
        @file_put_contents($file, json_encode(['count' => $count, 'start' => $start]), LOCK_EX);
        return $count <= $max;
    }

    private function loginThrottleOk($email) {
        $ip = $_SERVER['REMOTE_ADDR'] ?? 'cli';
        $email = strtolower((string) $email);
        if (function_exists('mt_rand') && mt_rand(1, 50) === 1) { $this->throttleGc(900); }
        // Targeted brute force (one account) and spray (many accounts from one IP).
        $okPair = $this->throttleBump('pair|' . $ip . '|' . $email, 8, 900);   // 8 / 15 min
        $okIp   = $this->throttleBump('ip|' . $ip, 30, 900);                    // 30 / 15 min
        return $okPair && $okIp;
    }

    private function loginThrottleClear($email) {
        $ip = $_SERVER['REMOTE_ADDR'] ?? 'cli';
        $file = $this->throttleDir() . '/' . hash('sha256', 'pair|' . $ip . '|' . strtolower((string) $email)) . '.json';
        if (is_file($file)) { @unlink($file); }
    }

    // Opportunistic cleanup of stale counter files so tmp/ doesn't grow unbounded.
    private function throttleGc($window) {
        foreach (glob($this->throttleDir() . '/*.json') ?: [] as $f) {
            if (@filemtime($f) < time() - $window) { @unlink($f); }
        }
    }
}
