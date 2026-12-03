<?php

// "Continue with Google / GitHub / Microsoft / Apple / Facebook / your SSO" for the site's users.
// The provider side lives in services/SocialAuthService.php; this file decides which local account a
// returning visitor gets:
//
//   1. The outside account is already connected to a user: sign that user in.
//   2. Otherwise, the provider vouches for the email address and a user has it: connect and sign in.
//      Admin accounts are never connected this way; an admin connects providers from their profile.
//      If that user had never confirmed their email, the password they set is cleared, because
//      whoever made the account without owning the address could otherwise still sign in with it.
//   3. Otherwise, if sign-up through providers is on: make a new, already verified account.

class SocialAuthController
{
    // GET auth/{provider}: send the visitor to the provider.
    public function redirect($provider)
    {
        if (auth()) {
            redirect(url('dashboard'));
        }
        if (!SocialAuthService::enabled($provider)) {
            abort(404);
        }
        if (!rate_limit_hit('sso-start:' . client_ip(), 30, 600)) {
            $this->fail(t('Too many sign-in attempts. Please wait a few minutes and try again.'));
        }
        $region = strtolower((string) ($_GET['region'] ?? ''));
        $region = preg_match('/^[a-z0-9_-]{1,20}$/', $region) ? $region : null;

        try {
            redirect(SocialAuthService::authorizeUrl($provider, ['mode' => 'login', 'region' => $region]));
        } catch (SocialAuthException $e) {
            $this->fail($e->getMessage(), 'login', $e->setupProblem, $provider);
        }
    }

    // POST auth/{provider}/link: connect an outside account to the signed-in user (profile page).
    public function link($provider)
    {
        if (!SocialAuthService::enabled($provider)) {
            abort(404);
        }
        try {
            redirect(SocialAuthService::authorizeUrl($provider, ['mode' => 'link', 'user_id' => (int) auth()['id']]));
        } catch (SocialAuthException $e) {
            $this->fail($e->getMessage(), 'link', $e->setupProblem, $provider);
        }
    }

    // POST auth/{provider}/unlink: disconnect it again.
    public function unlink($provider)
    {
        if (!array_key_exists($provider, SocialAuthService::definitions())) {
            abort(404);
        }
        $user = User::find(auth()['id']);
        $db = db();
        $stmt = $db->prepare("SELECT COUNT(*) FROM user_identities WHERE user_id = ?");
        $stmt->execute([$user['id']]);
        $count = (int) $stmt->fetchColumn();

        if (empty($user['password']) && $count <= 1) {
            $this->fail(t('Set a password first, so you can still sign in after disconnecting {provider}.', ['provider' => SocialAuthService::label($provider)]), 'link');
        }
        $db->prepare("DELETE FROM user_identities WHERE user_id = ? AND provider = ?")->execute([$user['id'], $provider]);
        flash('success', t('{provider} is disconnected.', ['provider' => SocialAuthService::label($provider)]));
        redirect(url('user/' . hash_id($user['id'])));
    }

    // GET auth/{provider}/callback: the visitor is back from the provider.
    // (Apple comes back with a POST; public/index.php turns that into this GET first.)
    public function callback($provider)
    {
        if (!array_key_exists($provider, SocialAuthService::definitions())) {
            abort(404);
        }
        try {
            $result = SocialAuthService::complete($provider, $_GET);
        } catch (SocialAuthException $e) {
            $this->fail($e->getMessage(), auth() ? 'link' : 'login', $e->setupProblem, $provider);
        }

        $flow = $result['flow'];
        $profile = $result['profile'];
        if (($flow['mode'] ?? '') === 'link') {
            $this->finishLink($provider, $profile, $flow);
        }
        if (!SocialAuthService::enabled($provider)) {
            $this->fail(t('Sign-in with {provider} is turned off.', ['provider' => SocialAuthService::label($provider)]));
        }
        $this->finishLogin($provider, $profile, $flow);
    }

    private function finishLogin($provider, array $profile, array $flow)
    {
        $label = SocialAuthService::label($provider);
        $db = db();

        // 1. Already connected
        $stmt = $db->prepare("SELECT u.* FROM user_identities i JOIN users u ON u.id = i.user_id WHERE i.provider = ? AND i.subject = ?");
        $stmt->execute([$provider, $profile['subject']]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($user) {
            $db->prepare("UPDATE user_identities SET last_used_at = NOW(), email = ?, name = ? WHERE provider = ? AND subject = ?")
                ->execute([$profile['email'] ?: null, $profile['name'] ?: null, $provider, $profile['subject']]);
            $this->signIn($user, $profile);
        }

        if ($profile['email'] === '') {
            $this->fail(t("Your {provider} account didn't share an email address, so we can't sign you in with it. Sign in another way, or allow {provider} to share your email.", ['provider' => $label]));
        }
        if (!$profile['email_verified']) {
            $this->fail(t("The email address on your {provider} account isn't verified. Verify it with {provider} first, or sign in another way.", ['provider' => $label]));
        }

        // 2. An account with this email
        $existing = User::where('email', '=', $profile['email'])[0] ?? null;
        if ($existing) {
            if ($existing['role'] === 'Admin' || setting('sso_link_by_email', '1') !== '1') {
                $this->fail(t('An account with this email already exists. Sign in with your password, then connect {provider} on your profile page.', ['provider' => $label]));
            }
            try {
                $db->beginTransaction();
                $this->insertIdentity($existing['id'], $provider, $profile);
                if (empty($existing['email_verified_at'])) {
                    // Whoever set this password never proved they own the address; the provider just did.
                    $db->prepare("UPDATE users SET email_verified_at = NOW(), password = NULL, verification_token = NULL, verification_otp = NULL, verification_expires = NULL WHERE id = ?")
                        ->execute([$existing['id']]);
                    remember_forget_all($existing['id']);
                }
                $db->commit();
            } catch (PDOException $e) {
                $db->rollBack();
                if ($e->getCode() === '23000') {
                    $this->fail(t('This account is already connected to a different {provider} account. Sign in with that one, or with your password.', ['provider' => $label]));
                }
                throw $e;
            }
            $this->signIn(User::find($existing['id']), $profile);
        }

        // 3. A new account
        if (setting('sso_signup_enabled', '1') !== '1') {
            $this->fail(t("There's no account for {email} yet, and new sign-ups with {provider} are turned off.", ['email' => $profile['email'], 'provider' => $label]));
        }
        if (strlen($profile['email']) > 100) {
            $this->fail(t('That email address is too long for an account here.'));
        }

        $currency = currency_for_region($flow['region'] ?? null);
        $affiliateId = null;
        $tag = (string) ($_COOKIE['aff_tag'] ?? '');
        if ($tag !== '' && setting('affiliate_enabled', '1') === '1') {
            $ref = User::where('affiliate_tag', '=', $tag)[0] ?? null;
            $affiliateId = $ref['id'] ?? null;
        }
        $name = $profile['name'] !== '' ? $profile['name'] : explode('@', $profile['email'])[0];

        try {
            $db->beginTransaction();
            $db->prepare("INSERT INTO users (name, email, phone, password, role, affiliate_id, currency_code, currency_symbol, currency_position, email_verified_at) VALUES (?, ?, NULL, NULL, 'User', ?, ?, ?, ?, NOW())")
                ->execute([$name, $profile['email'], $affiliateId, $currency['code'], $currency['symbol'], $currency['position']]);
            $userId = (int) $db->lastInsertId();
            // No form to tick: news unless the site asks for a ticked box (Admin > Broadcast > Settings)
            $db->prepare("UPDATE users SET tracking_ok = ?, locale = ?, email_news = ?, country = ? WHERE id = ?")
                ->execute([tracking_allowed() ? 1 : 0, signup_locale(), Broadcasts::signupBox() === 'unticked' ? 0 : 1, signup_country(), $userId]);
            $this->insertIdentity($userId, $provider, $profile);
            $db->commit();
        } catch (PDOException $e) {
            $db->rollBack();
            if ($e->getCode() === '23000') {
                // Someone made the same account a moment ago (double click): sign in instead.
                $stmt = $db->prepare("SELECT u.* FROM user_identities i JOIN users u ON u.id = i.user_id WHERE i.provider = ? AND i.subject = ?");
                $stmt->execute([$provider, $profile['subject']]);
                if ($again = $stmt->fetch(PDO::FETCH_ASSOC)) {
                    $this->signIn($again);
                }
                $this->fail(t('Your account could not be created. Please try again.'));
            }
            throw $e;
        }

        Webhooks::event('user.created', (Webhooks::userById($userId) ?? []) + ['source' => $provider]);
        flash('success', t('Welcome! Your account has been created.'));
        $this->signIn(User::find($userId));
    }

    private function finishLink($provider, array $profile, array $flow)
    {
        $label = SocialAuthService::label($provider);
        $me = auth();
        if (!$me || (int) $me['id'] !== (int) ($flow['user_id'] ?? 0)) {
            $this->fail(t('You were signed out while connecting {provider}. Sign in and try again.', ['provider' => $label]));
        }
        $db = db();
        $stmt = $db->prepare("SELECT user_id FROM user_identities WHERE provider = ? AND subject = ?");
        $stmt->execute([$provider, $profile['subject']]);
        $owner = $stmt->fetchColumn();
        if ($owner !== false) {
            if ((int) $owner === (int) $me['id']) {
                flash('success', t('{provider} is already connected.', ['provider' => $label]));
                redirect(url('user/' . hash_id($me['id'])));
            }
            $this->fail(t('That {provider} account is already connected to another account here.', ['provider' => $label]), 'link');
        }
        try {
            $this->insertIdentity($me['id'], $provider, $profile);
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                $this->fail(t('You already have a {provider} account connected. Disconnect it first to connect a different one.', ['provider' => $label]), 'link');
            }
            throw $e;
        }
        flash('success', t('{provider} is connected. You can now sign in with it.', ['provider' => $label]));
        redirect(url('user/' . hash_id($me['id'])));
    }

    private function insertIdentity($userId, $provider, array $profile)
    {
        db()->prepare("INSERT INTO user_identities (user_id, provider, subject, email, name, last_used_at) VALUES (?, ?, ?, ?, ?, NOW())")
            ->execute([$userId, $provider, $profile['subject'], $profile['email'] ?: null, $profile['name'] ?: null]);
    }

    private function signIn($user, array $profile = [])
    {
        if (empty($user['email_verified_at'])) {
            if (!empty($profile['email_verified']) && strcasecmp($profile['email'], (string) $user['email']) === 0) {
                // The provider just vouched for this account's own address.
                db()->prepare("UPDATE users SET email_verified_at = NOW(), verification_token = NULL, verification_otp = NULL, verification_expires = NULL WHERE id = ?")->execute([$user['id']]);
                $user = User::find($user['id']);
            } elseif (setting('disable_email_verify', '0') !== '1') {
                $this->fail(t('Please verify your email address before signing in. Check your inbox for the code we sent.'));
            }
        }
        // A sign-in provider stands in for the password, not for the second step
        twofa_begin($user);
        loginUser($user, 'sso');
        redirect(url('dashboard'));
    }

    private function fail($message, $mode = 'login', $setupProblem = false, $provider = null)
    {
        if ($setupProblem) {
            logSystemError('Warning', 'Sign-in with ' . ($provider ? SocialAuthService::label($provider) : 'a provider') . ': ' . $message, __FILE__, __LINE__);
            $message = $message . (hasRole('Admin') ? '' : ' (The site admin has been told.)');
        }
        if ($mode === 'link' && auth()) {
            flash('error', $message);
            redirect(url('user/' . hash_id(auth()['id'])));
        }
        flash('error', $message);
        redirect(url('login'));
    }
}
