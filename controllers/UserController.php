<?php

class UserController
{
    public function show($hash)
    {
        $id = (int) decode_id($hash);
        $me = auth();
        // A profile holds payout and bank details: only its owner and admins may open it.
        if ((int) $me['id'] !== $id && ($me['role'] ?? '') !== 'Admin') {
            abort(404);
        }
        $user = User::find($id);

        if (!$user) {
            abort(404);
        }

        $affiliateName = null;
        if (!empty($user['affiliate_id'])) {
            $affiliate = User::find($user['affiliate_id']);
            if ($affiliate) {
                $affiliateName = $affiliate['name'];
            }
        }

        $isOwn = (int) $me['id'] === (int) $user['id'];
        $hasPassword = !empty($user['password']);
        $identities = [];
        try {
            $stmt = db()->prepare("SELECT provider, email, name, created_at, last_used_at FROM user_identities WHERE user_id = ?");
            $stmt->execute([$user['id']]);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $identities[$row['provider']] = $row;
            }
        } catch (Exception $e) {
            // Table not migrated yet.
        }
        $socialProviders = SocialAuthService::enabledProviders();
        $apiKeys = [];
        $newApiKey = null;
        if ($isOwn && setting('api_enabled', '0') === '1') {
            $k = db()->prepare("SELECT id, name, prefix, scope, created_at, expires_at, last_used_at FROM api_keys WHERE user_id = ? ORDER BY id DESC");
            $k->execute([$user['id']]);
            $apiKeys = $k->fetchAll(PDO::FETCH_ASSOC);
            $newApiKey = $_SESSION['new_api_key'] ?? null;
            unset($_SESSION['new_api_key']);
        }

        // Two-step sign-in: its state, a setup in progress (secret and QR code), new recovery codes to show once
        $twofa = null;
        if ($isOwn) {
            $setup = $_SESSION['twofa_setup'] ?? null;
            if ($setup && time() - (int) $setup['at'] > 1800) {
                unset($_SESSION['twofa_setup']);
                $setup = null;
            }
            $on = twofa_enabled($user);
            $twofa = [
                'enabled' => $on,
                'since' => $user['totp_enabled_at'] ?? null,
                'left' => $on ? twofa_recovery_left((int) $user['id']) : 0,
                'required' => twofa_required_for($user),
                'secret' => $on ? null : ($setup['secret'] ?? null),
                'qr' => !$on && $setup ? QrCode::svg(totp_uri($setup['secret'], (string) $user['email']), ['size' => 176, 'label' => t('QR code for your authenticator app')]) : null,
                'codes' => $_SESSION['twofa_codes'] ?? null,
                'message' => $_SESSION['twofa_msg'] ?? null,
            ];
            unset($_SESSION['twofa_codes'], $_SESSION['twofa_msg']);
        }

        // Passkeys: the member's list, and whether adding one asks for their password first
        $passkeys = null;
        if ($isOwn && Passkeys::available()) {
            $passkeys = [
                'list' => Passkeys::forUser((int) $user['id']),
                'askPassword' => $hasPassword && !password_recently_confirmed(),
                'twofa' => twofa_enabled($user),
                'viewingAs' => !empty($_SESSION['original_admin_id']),
                'message' => $_SESSION['passkey_msg'] ?? null,
            ];
            unset($_SESSION['passkey_msg']);
        }

        // "Your data": download it, or delete the account
        $dataCard = null;
        if ($isOwn) {
            $dataCard = [
                'message' => $_SESSION['data_msg'] ?? null,
                'onlyAdmin' => ($user['role'] ?? '') === 'Admin'
                    && (int) db()->query("SELECT COUNT(*) FROM users WHERE role = 'Admin'")->fetchColumn() <= 1,
                'viewingAs' => !empty($_SESSION['original_admin_id']),
            ];
            unset($_SESSION['data_msg']);
        }

        view('user/profile', compact('hash', 'user', 'affiliateName', 'isOwn', 'hasPassword', 'identities', 'socialProviders', 'apiKeys', 'newApiKey', 'twofa', 'passkeys', 'dataCard'));
    }

    public function update($hash)
    {
        $id = (int) decode_id($hash);
        $sessionUser = auth();
        $isOwn = (int) $sessionUser['id'] === $id;
        if (!$isOwn && $sessionUser['role'] !== 'Admin') {
            redirect(url('dashboard'));
        }
        $target = User::find($id);
        if (!$target) {
            abort(404);
        }
        $back = url("user/$hash");

        $name = trim((string) ($_POST['name'] ?? ''));
        $phone = trim((string) ($_POST['phone'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        $payoutMethod = $_POST['payout_method'] ?? ($target['payout_method'] ?: 'local_bank');
        $bankName = trim((string) ($_POST['bank_name'] ?? ''));
        $bankNumber = trim((string) ($_POST['bank_account_number'] ?? ''));
        $bankHolder = trim((string) ($_POST['bank_account_holder'] ?? ''));
        $bankCountry = trim((string) ($_POST['bank_country'] ?? ''));
        $bankSwift = trim((string) ($_POST['bank_swift_code'] ?? ''));
        $paypalEmail = trim((string) ($_POST['paypal_email'] ?? ''));
        $wiseEmail = trim((string) ($_POST['wise_email'] ?? ''));
        $cryptoWallet = trim((string) ($_POST['crypto_wallet_address'] ?? ''));
        $cryptoNetwork = trim((string) ($_POST['crypto_network'] ?? ''));
        // A chosen zone, or "" for automatic (keep the zone the browser last reported)
        $timezone = $target['timezone'] ?? null;
        if (array_key_exists('timezone', $_POST)) {
            $picked = trim((string) $_POST['timezone']);
            if ($picked === '') {
                $timezone = str_starts_with((string) $timezone, 'auto:') ? $timezone : null;
            } elseif (valid_timezone($picked)) {
                $timezone = $picked;
            }
        }
        // The language for pages and emails: one the site offers, or "" for the site's default
        $locale = $target['locale'] ?? null;
        if (array_key_exists('locale', $_POST)) {
            $pickedLocale = trim((string) $_POST['locale']);
            $locale = $pickedLocale === '' ? null : (valid_locale($pickedLocale) ?? $locale);
        }

        if ($name === '') {
            flash('error', t('Name cannot be empty.'));
            redirect($back);
        }
        if (mb_strlen($name) > 100) {
            flash('error', t('Please enter a shorter name.'));
            redirect($back);
        }
        if (!in_array($payoutMethod, ['local_bank', 'international_bank', 'e_wallet', 'bank', 'paypal', 'wise', 'crypto'], true)) {
            $payoutMethod = 'local_bank';
        }

        if ($phone !== '') {
            $typed = $phone;
            $phone = phone_e164(default_country(), $typed) ?? '';
            if ($phone === '') {
                flash('error', t('Please enter a valid phone number, with its country code (for example +1 415 555 0123).'));
                redirect($back);
            }
            $existingPhone = User::where('phone', '=', $phone);
            // Make sure it's not another user's phone
            if (!empty($existingPhone) && (int) $existingPhone[0]['id'] !== $id) {
                flash('error', t('Phone number is already registered by another user.'));
                redirect($back);
            }
        }

        $changePassword = $password !== '';
        if ($changePassword) {
            if (strlen($password) < 8) {
                flash('error', t('Password must be at least 8 characters.'));
                redirect($back);
            }
            // Changing your own password needs the current one (when there is one), so a session
            // left open on a shared computer can't be used to take the account over.
            if ($isOwn && !empty($target['password'])) {
                if (!rate_limit_hit('pwchange:' . $id, 5, 900)) {
                    flash('error', t('Too many attempts. Please wait 15 minutes.'));
                    redirect($back);
                }
                if (!password_verify((string) ($_POST['current_password'] ?? ''), $target['password'])) {
                    flash('error', t('Your current password is not correct.'));
                    redirect($back);
                }
            }
        }

        $stmt = db()->prepare("UPDATE users SET name = ?, phone = ?, payout_method = ?, bank_name = ?, bank_account_number = ?, bank_account_holder = ?, bank_country = ?, bank_swift_code = ?, paypal_email = ?, wise_email = ?, crypto_wallet_address = ?, crypto_network = ?, timezone = ?, locale = ? WHERE id = ?");
        $stmt->execute([$name, $phone !== '' ? $phone : null, $payoutMethod, $bankName, $bankNumber, $bankHolder, $bankCountry, $bankSwift, $paypalEmail, $wiseEmail, $cryptoWallet, $cryptoNetwork, $timezone, $locale, $id]);

        if ($changePassword) {
            db()->prepare("UPDATE users SET password = ? WHERE id = ?")->execute([password_hash($password, PASSWORD_DEFAULT), $id]);
            // Every remembered device signs in again with the new password.
            remember_forget_all($id);
            if ($isOwn) {
                remember_forget();
                if (session_status() === PHP_SESSION_ACTIVE) {
                    session_regenerate_id(true);
                }
            }
        }

        if ($isOwn) {
            // Keep the signed-in copy of the user in step with the change.
            $_SESSION['user'] = session_user(User::find($id));
            auth_restamp();
            if ($locale !== null && !isImpersonating()) {
                remember_locale($locale); // and the message below in the new language
            }
        }

        flash('success', $changePassword ? t('Profile and password updated.') : t('Profile updated successfully!'));
        redirect($back);
    }

    // POST user/timezone: the browser reports its time zone (layout.php). Kept only while the member's
    // time zone is automatic, and never while an admin is signed in as them.
    public function reportTimezone()
    {
        $tz = (string) ($_POST['timezone'] ?? '');
        $me = auth();
        $saved = (string) ($me['timezone'] ?? '');
        if (!isImpersonating() && valid_timezone($tz) && ($saved === '' || (str_starts_with($saved, 'auto:') && $saved !== 'auto:' . $tz))) {
            db()->prepare("UPDATE users SET timezone = ? WHERE id = ?")->execute(['auto:' . $tz, $me['id']]);
        }
        http_response_code(204);
        exit;
    }

    // POST locale: the language menu, for guests and members. A member's choice is saved to their
    // account (while an admin is signed in as them, it lasts only for that visit); a guest's is kept
    // in a cookie. Then back to the page it was picked on.
    public function setLocale()
    {
        $code = valid_locale($_POST['locale'] ?? null);
        if ($code !== null) {
            $me = auth();
            if ($me && isImpersonating()) {
                $_SESSION['view_locale'] = $code;
            } else {
                remember_locale($code);
                if ($me) {
                    db()->prepare("UPDATE users SET locale = ? WHERE id = ?")->execute([$code, $me['id']]);
                    $_SESSION['user']['locale'] = $code;
                }
            }
        }
        // Only a page of this site, without its ?lang=
        $back = (string) ($_POST['back'] ?? '');
        if (!preg_match('#^/(?![/\\\\])\S*$#', $back)) {
            $back = url('');
        } else {
            $path = (string) parse_url($back, PHP_URL_PATH);
            parse_str((string) parse_url($back, PHP_URL_QUERY), $q);
            unset($q['lang']);
            $back = $path . ($q ? '?' . http_build_query($q) : '');
        }
        header('Cache-Control: no-store');
        header('Location: ' . $back, true, 303);
        exit;
    }

    public function saveFcmToken()
    {
        header('Content-Type: application/json');
        
        $user = auth();
        if (!$user) {
            echo json_encode(['success' => false, 'message' => 'Unauthorized']);
            exit;
        }

        // Use $_POST instead of re-reading php://input, 
        // as php://input was already consumed by verify_csrf in helpers.php
        $token = $_POST['token'] ?? '';

        if (empty($token)) {
            echo json_encode(['success' => false, 'message' => 'Token missing']);
            exit;
        }

        // Save or update token (Ensures ownership swap if a different user logs in on same device)
        $stmt = db()->prepare("INSERT INTO push_tokens (user_id, token) VALUES (?, ?) 
                               ON DUPLICATE KEY UPDATE user_id = VALUES(user_id), last_used_at = CURRENT_TIMESTAMP");
        $stmt->execute([$user['id'], $token]);

        echo json_encode(['success' => true]);
        exit;
    }

    public function deleteFcmToken()
    {
        $token = $_POST['token'] ?? '';
        
        $user = auth();
        if ($user) {
            $db = db();
            if (!empty($token)) {
                $stmt = $db->prepare("DELETE FROM push_tokens WHERE user_id = ? AND token = ?");
                $stmt->execute([$user['id'], $token]);
            } else {
                $stmt = $db->prepare("DELETE FROM push_tokens WHERE user_id = ?");
                $stmt->execute([$user['id']]);
            }
        }

        header('Content-Type: application/json');
        echo json_encode(['status' => 'success']);
        exit;
    }
}
