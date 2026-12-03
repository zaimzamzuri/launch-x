<?php

class AuthController
{
    // Failed sign-ins allowed before a pause: per email address (from any address) and per IP.
    const LOGIN_MAX_PER_EMAIL = 5;
    const LOGIN_MAX_PER_IP = 30;
    const LOGIN_WINDOW = 900;
    // A verification code lives this long and may be tried this many times.
    const OTP_TTL_MINUTES = 30;
    const OTP_MAX_TRIES = 5;

    public function login($secret = null)
    {
        if (auth()) {
            redirect(url('dashboard'));
        }

        $error = flash_take('error');
        $success = flash_take('success');
        $verifyEmail = null;

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $email = strtolower(trim((string) ($_POST['email'] ?? '')));
            $password = (string) ($_POST['password'] ?? '');
            $emailKey = 'login-email:' . $email;
            $ipKey = 'login-ip:' . client_ip();

            if (rate_limited($emailKey, self::LOGIN_MAX_PER_EMAIL) || rate_limited($ipKey, self::LOGIN_MAX_PER_IP)) {
                view('auth/login', ['error' => t('Too many sign-in attempts. Please wait 15 minutes and try again, or reset your password.')]);
                return;
            }

            if (!verify_turnstile($_POST['cf-turnstile-response'] ?? '')) {
                view('auth/login', ['error' => t('Captcha verification failed. Please complete the challenge and try again.')]);
                return;
            }

            $user = $email !== '' ? (User::where('email', '=', $email)[0] ?? null) : null;

            // Accounts made through a sign-in provider have no password until their owner sets one.
            if ($user && !empty($user['password']) && password_verify($password, $user['password'])) {
                if ($user['email_verified_at'] === null && setting('disable_email_verify', '0') !== '1') {
                    $error = t('Please verify your email address before signing in.');
                    $verifyEmail = $user['email'];
                } else {
                    rate_limit_clear($emailKey);
                    if (password_needs_rehash($user['password'], PASSWORD_DEFAULT)) {
                        db()->prepare("UPDATE users SET password = ? WHERE id = ?")->execute([password_hash($password, PASSWORD_DEFAULT), $user['id']]);
                    }
                    // With two-step sign-in on, this goes to the code page and stops here
                    twofa_begin($user, !empty($_POST['remember']));
                    loginUser($user);
                    if (!empty($_POST['remember'])) {
                        remember_issue($user['id']);
                    }
                    redirect(url('dashboard'));
                }
            } else {
                rate_limit_hit($emailKey, self::LOGIN_MAX_PER_EMAIL, self::LOGIN_WINDOW);
                rate_limit_hit($ipKey, self::LOGIN_MAX_PER_IP, self::LOGIN_WINDOW);
                $error = t('Invalid email or password.');
                if ($user && empty($user['password'])) {
                    $error = t('This account signs in with a connected provider. Use the button above, or reset your password to set one.');
                }
            }
        }

        view('auth/login', ['error' => $error, 'success' => $success, 'verifyEmail' => $verifyEmail]);
    }

    public function register($region = null)
    {
        if (auth()) {
            redirect(url('dashboard'));
        }

        $error = null;

        // Currency is tied to the account at registration via the /register/{region} segment.
        // The form posts back to the same path, so $region is present on POST. The session fallback
        // applies ONLY on POST (re-render after a validation error) — on GET we always honor the URL
        // so navigating from /register/en to plain /register doesn't carry a stale region.
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $region = $region !== null ? $region : ($_SESSION['reg_region'] ?? null);
        }
        $regCurrency = currency_for_region($region);

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            // Anti-Bot Checks
            $websiteUrl = $_POST['website_url'] ?? '';
            $startTime = $_SESSION['register_start_time'] ?? time();

            // Check if honeypot is filled or if submission was too fast (< 5s)
            if (!empty($websiteUrl) || (time() - $startTime < 5)) {
                http_response_code(403);
                view('auth/bot_detected');
                return;
            }

            if (!rate_limit_hit('register-ip:' . client_ip(), 10, 3600)) {
                view('auth/register', ['error' => t('Too many sign-ups from your network. Please try again in an hour.'), 'regCurrency' => $regCurrency]);
                return;
            }

            if (!verify_turnstile($_POST['cf-turnstile-response'] ?? '')) {
                view('auth/register', ['error' => t('Captcha verification failed. Please complete the challenge and try again.'), 'regCurrency' => $regCurrency]);
                return;
            }

            $name = trim((string) ($_POST['name'] ?? ''));
            $email = strtolower(trim((string) ($_POST['email'] ?? '')));
            // The phone number (Settings > General: asked for, needed, or not at all), as +<country><number>
            $signupPhone = setting('signup_phone', 'optional');
            $phoneNumber = $signupPhone === 'off' ? '' : trim((string) ($_POST['phone_number'] ?? ''));
            $phone = $phoneNumber === '' ? null : phone_e164((string) ($_POST['phone_number_country'] ?? default_country()), $phoneNumber);

            $password = (string) ($_POST['password'] ?? '');

            if (empty($name) || empty($email) || empty($password) || ($signupPhone === 'required' && $phoneNumber === '')) {
                $error = t("All fields are required.");
            } elseif ($phoneNumber !== '' && $phone === null) {
                $error = t("Please enter a valid phone number.");
            } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 100) {
                $error = t("Please enter a valid email address.");
            } elseif (mb_strlen($name) > 100) {
                $error = t("Please enter a shorter name.");
            } elseif (strlen($password) < 8) {
                $error = t("Password must be at least 8 characters.");
            } else {
                $existingEmail = User::where('email', '=', $email);
                $existingPhone = $phone === null ? [] : User::where('phone', '=', $phone);

                if (!empty($existingEmail)) {
                    $error = t("Email address is already registered.");
                } elseif (!empty($existingPhone)) {
                    $error = t("Phone number is already registered.");
                } else {
                    $affiliateId = null;
                    if (!empty($_POST['affiliate_tag'])) {
                        $referrer = User::where('affiliate_tag', '=', $_POST['affiliate_tag']);
                        if (!empty($referrer)) {
                            $affiliateId = $referrer[0]['id'];
                        }
                    }

                    $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
                    $skipVerify = setting('disable_email_verify', '0') === '1';

                    if ($skipVerify) {
                        // Email verification disabled by admin: create the account already verified.
                        $stmt = db()->prepare("INSERT INTO users (name, email, phone, password, role, affiliate_id, currency_code, currency_symbol, currency_position, email_verified_at) VALUES (?, ?, ?, ?, 'User', ?, ?, ?, ?, CURRENT_TIMESTAMP)");
                        $created = $stmt->execute([$name, $email, $phone, $hashedPassword, $affiliateId, $regCurrency['code'], $regCurrency['symbol'], $regCurrency['position']]);
                    } else {
                        // The link token is stored hashed; the code is short-lived and tries are limited.
                        $verificationToken = bin2hex(random_bytes(32));
                        $verificationOtp = new_otp();
                        $stmt = db()->prepare("INSERT INTO users (name, email, phone, password, role, affiliate_id, currency_code, currency_symbol, currency_position, verification_token, verification_otp, verification_expires) VALUES (?, ?, ?, ?, 'User', ?, ?, ?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL " . self::OTP_TTL_MINUTES . " MINUTE))");
                        $created = $stmt->execute([$name, $email, $phone, $hashedPassword, $affiliateId, $regCurrency['code'], $regCurrency['symbol'], $regCurrency['position'], hash('sha256', $verificationToken), $verificationOtp]);
                    }

                    if ($created) {
                        $newId = (int) db()->lastInsertId();
                        // News by email: the box on the form (Admin > Broadcast > Settings); where they're from
                        $box = Broadcasts::signupBox();
                        $news = $box === 'off' || ($_POST['news'] ?? '') === '1' ? 1 : 0;
                        $phoneCountry = $phone !== null ? (string) ($_POST['phone_number_country'] ?? '') : null;
                        db()->prepare("UPDATE users SET tracking_ok = ?, locale = ?, email_news = ?, email_news_at = NOW(), country = ? WHERE id = ?")
                            ->execute([tracking_allowed() ? 1 : 0, signup_locale(), $news, signup_country($phoneCountry), $newId]);
                        Webhooks::event('user.created', (Webhooks::userById($newId) ?? []) + ['source' => 'signup']);
                        if ($skipVerify) {
                            // No verification step — sign the new user straight in.
                            loginUser(User::find($newId));
                            flash('success', t('Welcome! Your account has been created.'));
                            redirect(url('dashboard'));
                        }

                        send_template_mail_bg($email, 'email_verification', [
                            'name' => $name,
                            'verify_url' => url("verify/$verificationToken"),
                            'otp' => $verificationOtp
                        ]);

                        view('auth/verify_notice', ['email' => $email]);
                        return;
                    } else {
                        $error = t("Failed to create account. Please try again.");
                    }
                }
            }
        } else {
            // Track when the user opens the page for time-based bot detection
            $_SESSION['register_start_time'] = time();
            // Remember the region so the POST (and a re-render) resolve the same currency.
            $_SESSION['reg_region'] = $region;
        }

        view('auth/register', ['error' => $error, 'regCurrency' => $regCurrency]);
    }

    public function verify($token)
    {
        $stmt = db()->prepare("SELECT * FROM users WHERE verification_token = ? AND email_verified_at IS NULL AND (verification_expires IS NULL OR verification_expires > NOW())");
        $stmt->execute([hash('sha256', (string) $token)]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$user) {
            flash('error', t('That verification link is invalid or has expired. Sign in to get a new one.'));
            redirect(url('login'));
        }

        $this->markVerified($user['id']);
        twofa_begin(User::find($user['id']));
        loginUser(User::find($user['id']), 'email');
        flash('success', t('Email verified successfully!'));
        redirect(url('dashboard'));
    }

    public function verifyOtp()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(url('login'));
        }

        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        $otp = trim((string) ($_POST['otp'] ?? ''));
        $key = 'otp:' . $email;

        if (!rate_limit_hit($key, self::OTP_MAX_TRIES, self::OTP_TTL_MINUTES * 60) || !rate_limit_hit('otp-ip:' . client_ip(), 30, 900)) {
            view('auth/verify_notice', ['email' => $email, 'error' => t('Too many wrong codes. Ask for a new code below.')]);
            return;
        }

        $user = $email !== '' ? (User::where('email', '=', $email)[0] ?? null) : null;
        $valid = $user
            && $user['email_verified_at'] === null
            && is_string($user['verification_otp']) && $user['verification_otp'] !== ''
            && preg_match('/^\d{6}$/', $otp)
            && hash_equals($user['verification_otp'], $otp)
            && (empty($user['verification_expires']) || strtotime($user['verification_expires']) > time());

        if (!$valid) {
            $expired = $user && !empty($user['verification_expires']) && strtotime($user['verification_expires']) <= time();
            view('auth/verify_notice', [
                'email' => $email,
                'error' => $expired ? t('That code has expired. Ask for a new code below.') : t('Invalid code. Please check your email and try again.'),
            ]);
            return;
        }

        rate_limit_clear($key);
        $this->markVerified($user['id']);
        twofa_begin(User::find($user['id']));
        loginUser(User::find($user['id']), 'email');
        flash('success', t('Welcome! Your account is now verified.'));
        redirect(url('dashboard'));
    }

    public function verifyNotice()
    {
        if (auth()) {
            redirect(url('dashboard'));
        }

        $email = (string) ($_GET['email'] ?? '');
        view('auth/verify_notice', ['email' => $email]);
    }

    public function resendVerification()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(url('login'));
        }

        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        if (!rate_limit_hit('resend:' . $email, 3, 900) || !rate_limit_hit('resend-ip:' . client_ip(), 10, 900)) {
            view('auth/verify_notice', ['email' => $email, 'error' => t('A code was sent recently. Please wait a few minutes before asking again.')]);
            return;
        }

        $user = $email !== '' ? (User::where('email', '=', $email)[0] ?? null) : null;

        if ($user && $user['email_verified_at'] === null) {
            $verificationToken = bin2hex(random_bytes(32));
            $verificationOtp = new_otp();

            $stmt = db()->prepare("UPDATE users SET verification_token = ?, verification_otp = ?, verification_expires = DATE_ADD(NOW(), INTERVAL " . self::OTP_TTL_MINUTES . " MINUTE) WHERE id = ?");
            $stmt->execute([hash('sha256', $verificationToken), $verificationOtp, $user['id']]);
            rate_limit_clear('otp:' . $email);

            send_template_mail_bg($user['email'], 'email_verification', [
                'name' => $user['name'],
                'verify_url' => url("verify/$verificationToken"),
                'otp' => $verificationOtp
            ]);
        }

        // Same answer whether or not the address has an account, so this can't be used to probe emails.
        view('auth/verify_notice', [
            'email' => $email,
            'success' => t('If that address has an account waiting for verification, a new code is on its way.'),
        ]);
    }

    public function forgotPassword()
    {
        if (auth()) {
            redirect(url('dashboard'));
        }

        $success = flash_take('success');
        $error = flash_take('error');

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $email = strtolower(trim((string) ($_POST['email'] ?? '')));

            if (!rate_limit_hit('forgot-ip:' . client_ip(), 10, 900)) {
                view('auth/forgot', ['error' => t('Too many requests. Please wait 15 minutes and try again.')]);
                return;
            }

            $user = $email !== '' ? (User::where('email', '=', $email)[0] ?? null) : null;

            // One email per address per 15 minutes, silently, so a mailbox can't be flooded.
            if ($user && rate_limit_hit('forgot:' . $email, 1, 900)) {
                // Only a hash of the token is kept, so a copy of the database can't reset passwords.
                $token = bin2hex(random_bytes(32));
                $stmt = db()->prepare("UPDATE users SET reset_token = ?, reset_expires = DATE_ADD(NOW(), INTERVAL 1 HOUR) WHERE id = ?");
                $stmt->execute([hash('sha256', $token), $user['id']]);

                send_template_mail_bg($user['email'], 'forgot_password', [
                    'name' => $user['name'],
                    'reset_url' => url("reset-password/$token")
                ]);
            }

            // Always show success to prevent email enumeration
            $success = t("If an account exists with that email, a reset link has been sent.");
        }

        view('auth/forgot', ['success' => $success, 'error' => $error]);
    }

    public function resetPassword($token)
    {
        if (auth()) {
            redirect(url('dashboard'));
        }

        $stmt = db()->prepare("SELECT * FROM users WHERE reset_token = ? AND reset_expires > NOW()");
        $stmt->execute([hash('sha256', (string) $token)]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$user) {
            flash('error', t('That reset link is invalid or has expired. Ask for a new one below.'));
            redirect(url('forgot-password'));
        }

        $error = null;

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $password = (string) ($_POST['password'] ?? '');
            $confirm = (string) ($_POST['password_confirmation'] ?? '');

            if (strlen($password) < 8) {
                $error = t("Password must be at least 8 characters.");
            } elseif ($password !== $confirm) {
                $error = t("Passwords do not match.");
            } else {
                $hashed = password_hash($password, PASSWORD_DEFAULT);
                // The link proved the address, so the account counts as verified from here on.
                $stmt = db()->prepare("UPDATE users SET password = ?, reset_token = NULL, reset_expires = NULL, email_verified_at = COALESCE(email_verified_at, NOW()) WHERE id = ?");
                $stmt->execute([$hashed, $user['id']]);
                // Sign out every remembered device: whoever had the old password is out.
                remember_forget_all($user['id']);
                rate_limit_clear('login-email:' . strtolower($user['email']));

                flash('success', t('Password updated. You can now sign in.'));
                redirect(url('login'));
            }
        }

        view('auth/reset', ['error' => $error, 'token' => $token]);
    }

    public function logout()
    {
        remember_forget();
        logoutUser();
        redirect(url('login'));
    }

    private function markVerified($userId)
    {
        db()->prepare("UPDATE users SET email_verified_at = CURRENT_TIMESTAMP, verification_token = NULL, verification_otp = NULL, verification_expires = NULL WHERE id = ?")
            ->execute([$userId]);
    }
}
