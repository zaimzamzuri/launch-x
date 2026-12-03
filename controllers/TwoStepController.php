<?php

// Two-step sign-in: the code page after the password, and turning it on and off from the profile
// page. The helpers (totp_*, twofa_*) are in helpers.php.
class TwoStepController
{
    // How long the code page waits after the password, and how many wrong codes it takes
    const PENDING_SECONDS = 600;
    const PENDING_TRIES = 5;

    // GET/POST login/two-step
    public function challenge()
    {
        $p = $_SESSION['twofa_pending'] ?? null;
        if (auth() && !$p) {
            redirect(url('dashboard'));
        }
        if (!$p || time() - (int) $p['at'] > self::PENDING_SECONDS) {
            unset($_SESSION['twofa_pending']);
            if ($p) {
                flash('error', t('That took too long. Please sign in again.'));
            }
            redirect(url('login'));
        }
        $user = User::find($p['id']);
        if (!$user || !twofa_enabled($user)) {
            unset($_SESSION['twofa_pending']);
            redirect(url('login'));
        }

        $error = null;
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $code = trim((string) ($_POST['code'] ?? ''));
            $key = 'twofa:' . $user['id'];
            if (!rate_limit_hit($key, 10, 900)) {
                unset($_SESSION['twofa_pending']);
                flash('error', t('Too many wrong codes. Please wait 15 minutes and sign in again.'));
                redirect(url('login'));
            }
            if ($code !== '' && twofa_check($user, $code)) {
                rate_limit_clear($key);
                unset($_SESSION['twofa_pending']);
                loginUser(User::find($user['id']), 'two-step');
                if (!empty($p['remember'])) {
                    remember_issue($user['id']);
                }
                if (!twofa_is_app_code($code)) {
                    $left = twofa_recovery_left((int) $user['id']);
                    flash($left > 2 ? 'success' : 'error', $left > 2
                        ? t('You signed in with a recovery code. You have {n} left.', ['n' => $left])
                        : t('You signed in with a recovery code. You have {n} left: make new ones on your profile page.', ['n' => $left]));
                }
                redirect(url('dashboard'));
            }
            $_SESSION['twofa_pending']['tries'] = (int) ($p['tries'] ?? 0) + 1;
            if ($_SESSION['twofa_pending']['tries'] >= self::PENDING_TRIES) {
                unset($_SESSION['twofa_pending']);
                flash('error', t('Too many wrong codes. Please sign in again.'));
                redirect(url('login'));
            }
            $error = twofa_is_app_code($code)
                ? t("That code didn't work. Check that your phone's clock is right, and use the newest code.")
                : t("That code didn't work. Enter the 6-digit code from your app, or one of your recovery codes.");
        }

        view('auth/two_step', ['error' => $error]);
    }

    // POST login/two-step/cancel: back to the sign-in page
    public function cancel()
    {
        unset($_SESSION['twofa_pending']);
        redirect(url('login'));
    }

    // POST user/two-step/start: a new secret, kept in the session until a code from it is given
    public function start()
    {
        $me = User::find(auth()['id']);
        if (!twofa_enabled($me)) {
            $_SESSION['twofa_setup'] = ['secret' => base32_encode(random_bytes(20)), 'at' => time()];
        }
        $this->back();
    }

    // POST user/two-step/cancel-setup
    public function cancelSetup()
    {
        unset($_SESSION['twofa_setup']);
        $this->back();
    }

    // POST user/two-step/confirm: the first code from the app turns it on
    public function confirm()
    {
        $me = User::find(auth()['id']);
        $setup = $_SESSION['twofa_setup'] ?? null;
        if (twofa_enabled($me)) {
            $this->back();
        }
        if (!$setup || time() - (int) $setup['at'] > 1800) {
            unset($_SESSION['twofa_setup']);
            $this->back('error', t('That took too long. Please start again.'));
        }
        if (!rate_limit_hit('twofa-manage:' . $me['id'], 10, 900)) {
            $this->back('error', t('Too many wrong codes. Please wait 15 minutes and try again.'));
        }
        $step = totp_match($setup['secret'], (string) ($_POST['code'] ?? ''));
        if ($step === null) {
            $this->back('error', t("That code didn't work. Check that your phone's clock is right, and enter the newest code."));
        }
        rate_limit_clear('twofa-manage:' . $me['id']);
        db()->prepare("UPDATE users SET totp_secret = ?, totp_enabled_at = NOW(), totp_last_step = ? WHERE id = ?")
            ->execute([$setup['secret'], $step, $me['id']]);
        unset($_SESSION['twofa_setup']);
        $_SESSION['twofa_codes'] = twofa_new_recovery_codes((int) $me['id']);
        $this->signOutOtherDevices((int) $me['id']);
        $_SESSION['user']['totp_enabled_at'] = date('Y-m-d H:i:s');
        $this->back('success', t('Two-step sign-in is on. Save your recovery codes now.'));
    }

    // POST user/two-step/disable: needs a code from the app or a recovery code
    public function disable()
    {
        $me = User::find(auth()['id']);
        if (!twofa_enabled($me)) {
            $this->back();
        }
        if (twofa_required_for($me)) {
            $this->back('error', t('This site asks admins to keep two-step sign-in on.'));
        }
        if (!rate_limit_hit('twofa-manage:' . $me['id'], 10, 900)) {
            $this->back('error', t('Too many wrong codes. Please wait 15 minutes and try again.'));
        }
        if (!twofa_check($me, (string) ($_POST['code'] ?? ''))) {
            $this->back('error', t("That code didn't work, so two-step sign-in is still on."));
        }
        rate_limit_clear('twofa-manage:' . $me['id']);
        twofa_clear((int) $me['id']);
        $_SESSION['user']['totp_enabled_at'] = null;
        $this->back('success', t('Two-step sign-in is off.'));
    }

    // POST user/two-step/recovery-codes: ten new codes; the old ones stop working
    public function recoveryCodes()
    {
        $me = User::find(auth()['id']);
        if (!twofa_enabled($me)) {
            $this->back();
        }
        if (!rate_limit_hit('twofa-manage:' . $me['id'], 10, 900)) {
            $this->back('error', t('Too many wrong codes. Please wait 15 minutes and try again.'));
        }
        $code = (string) ($_POST['code'] ?? '');
        if (!twofa_is_app_code($code) || !twofa_check($me, $code)) {
            $this->back('error', t('Enter the 6-digit code your app shows now to make new recovery codes.'));
        }
        rate_limit_clear('twofa-manage:' . $me['id']);
        $_SESSION['twofa_codes'] = twofa_new_recovery_codes((int) $me['id']);
        $this->back('success', t('Here are your new recovery codes. The old ones no longer work.'));
    }

    // POST admin/users/two-step-reset/{id}: for someone who lost their phone and their codes
    public function adminReset($id)
    {
        $user = User::find((int) $id);
        if (!$user) {
            redirect_with(url('admin/users'), 'error', 'User not found.');
        }
        twofa_clear((int) $user['id']);
        remember_forget_all((int) $user['id']);
        admin_log('user.two_step_reset', ['user', $user['id'], $user['email']]);
        redirect_with(url('admin/users/edit/' . (int) $user['id']), 'success',
            'Two-step sign-in is off for ' . $user['name'] . '. They sign in with their password alone until they turn it on again.');
    }

    // Devices that stayed signed in ("Remember me") skipped the new step: sign them out, but keep this one
    private function signOutOtherDevices(int $userId): void
    {
        $here = isset($_COOKIE[REMEMBER_COOKIE]);
        remember_forget_all($userId);
        if ($here) {
            remember_issue($userId);
        }
    }

    private function back(?string $type = null, ?string $message = null)
    {
        auth_restamp(); // a change made here doesn't sign out this session
        if ($type) {
            $_SESSION['twofa_msg'] = [$type, $message];
        }
        redirect(url('user/' . hash_id(auth()['id'])) . '#two-step');
    }
}
