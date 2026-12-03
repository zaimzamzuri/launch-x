<?php
// Passkeys (services/Passkeys.php): adding, renaming and removing them on the profile, signing in
// with one on the sign-in page, and the admin's "Remove passkeys" for a member who lost a device.
// The browser side is public/assets/passkeys.js; every endpoint here answers JSON except the forms.
class PasskeyController
{
    private const LOGIN_MAX_PER_IP = 30;

    // POST user/passkeys/options: what the browser needs to make one. An account with a password
    // types it first (once per 15 minutes), so someone at an unlocked computer can't add theirs.
    public function options()
    {
        $me = User::find((int) auth()['id']);
        $this->guard();
        if (!empty($me['password']) && !password_recently_confirmed()) {
            $key = 'confirm-password:' . $me['id'];
            if (rate_limited($key, 5)) {
                $this->json(['ok' => false, 'error' => t('Too many tries. Please wait 15 minutes.'), 'password' => true], 429);
            }
            if (!password_verify((string) ($_POST['password'] ?? ''), (string) $me['password'])) {
                rate_limit_hit($key, 5, 900);
                $this->json(['ok' => false, 'error' => ($_POST['password'] ?? '') === '' ? t('Enter your password first.') : t("That password isn't right."), 'password' => true]);
            }
            rate_limit_clear($key);
            $_SESSION['password_confirmed_at'] = time();
        }
        if (Passkeys::count((int) $me['id']) >= Passkeys::MAX_PER_USER) {
            $this->json(['ok' => false, 'error' => t('You have {n} passkeys, the most an account can have. Remove one first.', ['n' => Passkeys::MAX_PER_USER])]);
        }
        $this->json(['ok' => true, 'options' => Passkeys::registerOptions($me)]);
    }

    // POST user/passkeys: the browser's new passkey
    public function add()
    {
        $me = User::find((int) auth()['id']);
        $this->guard();
        try {
            $pk = Passkeys::register($me, (array) ($_POST['credential'] ?? []), (string) ($_POST['name'] ?? ''));
        } catch (PasskeyError $e) {
            $this->json(['ok' => false, 'error' => $e->getMessage()]);
        }
        // A heads-up by email, in their language, in case it wasn't them
        send_template_mail_bg((string) $me['email'], 'passkey_added', with_locale(user_locale($me), fn () => [
            'name' => (string) $me['name'],
            'passkey' => (string) $pk['name'],
            'time' => local_date($pk['created_at'], 'M j, Y, H:i', $me),
            'profile_url' => url('user/' . hash_id($me['id'])) . '#passkeys',
        ]));
        $_SESSION['passkey_msg'] = ['success', t('Passkey added. Next time, sign in with it: no password needed.')];
        $this->json(['ok' => true, 'redirect' => url('user/' . hash_id($me['id'])) . '#passkeys']);
    }

    // POST user/passkeys/{id}/rename
    public function rename($id)
    {
        $me = auth();
        $name = mb_substr(trim(preg_replace('/\s+/', ' ', strip_tags((string) ($_POST['name'] ?? '')))), 0, 100);
        if ($name !== '') {
            db()->prepare("UPDATE passkeys SET name = ? WHERE id = ? AND user_id = ?")->execute([$name, (int) $id, $me['id']]);
            $_SESSION['passkey_msg'] = ['success', t('Saved.')];
        }
        $this->back();
    }

    // POST user/passkeys/{id}/delete: it stops working at once, and other devices signed in are
    // signed out (one of them may be the lost one); this one stays signed in
    public function delete($id)
    {
        $me = auth();
        if (Passkeys::remove((int) $me['id'], (int) $id) > 0) {
            $this->signOutOtherDevices((int) $me['id']);
            $_SESSION['passkey_msg'] = ['success', t('Passkey removed. Other devices that were signed in are signed out.')];
        }
        $this->back();
    }

    // POST login/passkey/options: a challenge for the sign-in page
    public function loginOptions()
    {
        if (!Passkeys::available()) {
            $this->json(['ok' => false, 'error' => t("Passkeys aren't available on this site.")], 404);
        }
        $this->json(['ok' => true, 'options' => Passkeys::loginOptions()]);
    }

    // POST login/passkey: the signed challenge. A passkey proves both steps (the device, and the
    // face, finger or PIN), so two-step sign-in doesn't ask for a code after it.
    public function login()
    {
        if (!Passkeys::available()) {
            $this->json(['ok' => false, 'error' => t("Passkeys aren't available on this site.")], 404);
        }
        $ipKey = 'passkey-ip:' . client_ip();
        if (rate_limited($ipKey, self::LOGIN_MAX_PER_IP)) {
            $this->json(['ok' => false, 'error' => t('Too many sign-in attempts. Please wait 15 minutes and try again, or reset your password.')], 429);
        }
        try {
            $user = Passkeys::login((array) ($_POST['credential'] ?? []));
        } catch (PasskeyError $e) {
            rate_limit_hit($ipKey, self::LOGIN_MAX_PER_IP, 900);
            $this->json(['ok' => false, 'error' => $e->getMessage()]);
        }
        if ($user['email_verified_at'] === null && setting('disable_email_verify', '0') !== '1') {
            $this->json(['ok' => false, 'error' => t('Please verify your email address before signing in.')]);
        }
        unset($_SESSION['twofa_pending']);
        loginUser($user, 'passkey');
        if (!empty($_POST['remember'])) {
            remember_issue($user['id']);
        }
        $this->json(['ok' => true, 'redirect' => url('dashboard')]);
    }

    // POST admin/users/passkeys-reset/{id}: for a member who lost the device their passkeys were on
    public function adminReset($id)
    {
        $user = User::find((int) $id);
        if (!$user) {
            redirect_with(url('admin/users'), 'error', 'User not found.');
        }
        $n = Passkeys::remove((int) $user['id']);
        remember_forget_all((int) $user['id']);
        admin_log('user.passkeys_removed', ['user', $user['id'], $user['email']], ['count' => $n]);
        redirect_with(url('admin/users/edit/' . (int) $user['id']), 'success',
            'Removed ' . $n . ' ' . ($n === 1 ? 'passkey' : 'passkeys') . ' from ' . $user['name'] . ', and signed them out everywhere. They sign in another way until they add a new one.');
    }

    // Adding one needs passkeys on, and the member themselves: an admin viewing the site as them
    // can't leave a passkey of their own on the account
    private function guard(): void
    {
        if (!Passkeys::available()) {
            $this->json(['ok' => false, 'error' => t("Passkeys aren't available on this site.")], 400);
        }
        if (!empty($_SESSION['original_admin_id'])) {
            $this->json(['ok' => false, 'error' => t("You're viewing the site as this member. Only they can add a passkey.")], 403);
        }
    }

    private function signOutOtherDevices(int $userId): void
    {
        $here = isset($_COOKIE[REMEMBER_COOKIE]);
        remember_forget_all($userId);
        if ($here) {
            remember_issue($userId);
        }
        auth_restamp();
    }

    private function back()
    {
        redirect(url('user/' . hash_id(auth()['id'])) . '#passkeys');
    }

    private function json(array $data, int $status = 200)
    {
        http_response_code($status);
        header('Content-Type: application/json');
        header('Cache-Control: no-store');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
}
