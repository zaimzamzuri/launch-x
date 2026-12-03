<?php

class AdminController
{
    public function settings()
    {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $settings = [];

            // Whitelist of all setting keys to prevent malicious injection
            $allowedKeys = [
                'theme_color', 'app_name', 'seo_title', 'seo_description', 'currency_code',
                'currency_symbol', 'currency_position', 'currency_map', 'pricing_model', 'daily_price',
                'discount_enabled', 'discount_30_89', 'discount_90_179', 'discount_180_364',
                'discount_365', 'ipinfo_token', 'privacy_policy', 'terms_conditions',
                'announcement_enabled', 'announcement_text', 'announcement_btn_text',
                'announcement_btn_url', 'announcement_bg_color', 'announcement_text_color',
                'announcement_btn_color', 'promo_enabled', 'promo_link', 'maintenance_enabled',
                'maintenance_until', 'maintenance_secret', 'campaign_enabled', 'campaign_start',
                'campaign_end', 'campaign_text', 'campaign_bg_color', 'campaign_text_color',
                'campaign_accent_color', 'campaign_btn_text', 'campaign_btn_url',
                'campaign_discount_30_89', 'campaign_discount_90_179', 'campaign_discount_180_364',
                'campaign_discount_365', 'gateway_bayarcash_enabled', 'gateway_stripe_enabled',
                'stripe_sandbox', 'stripe_pk_live', 'stripe_sk_live', 'stripe_webhook_secret_live',
                'stripe_pk_test', 'stripe_sk_test', 'stripe_webhook_secret_test', 'stripe_methods',
                'bayarcash_api_token_live', 'bayarcash_api_secret_live', 'bayarcash_portal_key_live',
                'bayarcash_api_token_sandbox', 'bayarcash_api_secret_sandbox', 'bayarcash_portal_key_sandbox',
                'bayarcash_base_uri_live', 'bayarcash_base_uri_sandbox',
                'bayarcash_sandbox', 'payment_debug', 'billing_enabled', 'affiliate_enabled', 'affiliate_rate_pro',
                'affiliate_rate_free', 'affiliate_payout_day', 'affiliate_minimum_payout',
                'affiliate_cookies_enabled', 'affiliate_cookie_duration', 'mail_mailer',
                'mail_host', 'mail_port', 'mail_username', 'mail_password', 'mail_encryption',
                'mail_from_address', 'mail_from_name', 'disable_email_verify',
                'turnstile_enabled', 'turnstile_site_key', 'turnstile_secret_key', 'stripe_portal_url', 'pwa_enabled', 'pwa_name',
                'pwa_short_name', 'pwa_description', 'pwa_theme_color', 'pwa_bg_color',
                'fcm_vapid_key', 'fcm_api_key', 'fcm_project_id', 'fcm_sender_id',
                'fcm_auth_domain', 'fcm_storage_bucket', 'fcm_app_id', 'fcm_enabled',
                'app_timezone', 'default_country', 'signup_phone', 'consent_mode', 'og_locale', 'meta_pixel_id_cold', 'meta_capi_token_cold',
                'meta_test_event_cold', 'meta_pixel_id_registered', 'meta_capi_token_registered',
                'meta_test_event_registered', 'meta_pixel_paid_enabled', 'meta_pixel_id_paid',
                'meta_capi_token_paid', 'meta_test_event_paid', 'tiktok_pixel_id_cold',
                'tiktok_access_token_cold', 'tiktok_test_event_cold', 'tiktok_pixel_id_registered',
                'tiktok_access_token_registered', 'tiktok_test_event_registered', 'tiktok_pixel_id_paid',
                'tiktok_access_token_paid', 'tiktok_test_event_paid', 'custom_script_cold',
                'custom_script_registered', 'custom_script_paid', 'meta_domain_verification',
                'extension_enabled',
                'home_enabled',
                'docs_enabled',
                'app_url',
                'ext_name',
                'ext_description',
                'ext_version',
                'ext_min_version',
                'ext_last_updated',
                'ext_mirror_link',
                'bayarcash_redeem_portals',
                'trial_days',
                'billing_grace_days',
                'default_locale',
                'locale_detect'
            ];

            // Social & SSO sign-in (views/admin/_sso_settings.php)
            $allowedKeys[] = 'sso_signup_enabled';
            $allowedKeys[] = 'twofa_admins_required';
            $allowedKeys[] = 'sso_link_by_email';
            foreach (SocialAuthService::names() as $p) {
                $allowedKeys[] = "sso_{$p}_enabled";
                $allowedKeys[] = "sso_{$p}_client_id";
                if ($p !== 'apple') {
                    $allowedKeys[] = "sso_{$p}_client_secret";
                }
            }
            array_push($allowedKeys, 'sso_microsoft_tenant', 'sso_apple_team_id', 'sso_apple_key_id', 'sso_apple_private_key',
                'sso_oidc_issuer', 'sso_oidc_label', 'sso_oidc_trust_email');

            // Gateways in payments/: their on/off switch and the settings their fields() ask for
            foreach (payment_gateways() as $gid => $gw) {
                if ($gw['builtin']) {
                    continue;
                }
                $allowedKeys[] = "gateway_{$gid}_enabled";
                try {
                    foreach ($gw['gateway']->fields() as $f) {
                        if (preg_match('/^[a-z][a-z0-9_]{0,40}$/', (string) ($f['key'] ?? ''))) {
                            $allowedKeys[] = "pay_{$gid}_" . $f['key'];
                        }
                    }
                } catch (Throwable $e) {
                    logSystemError('error', $gw['name'] . ': fields() failed: ' . $e->getMessage());
                }
            }

            // Add payment channel keys to whitelist
            $channels = ['1', '12', '16', '18', '21', '6', '17'];
            foreach ($channels as $id) {
                $allowedKeys[] = "bayarcash_channel_$id";
            }

            // Only process keys that are actually in POST
            foreach ($allowedKeys as $key) {
                if (isset($_POST[$key])) {
                    $settings[$key] = $_POST[$key];
                }
            }

            // Colours must be #rrggbb (or #rgb): they go into the pages' CSS and the app manifest.
            foreach (['theme_color', 'pwa_theme_color', 'pwa_bg_color'] as $key) {
                if (isset($settings[$key])) {
                    $settings[$key] = trim((string) $settings[$key]);
                    if (!preg_match('/^#([0-9a-f]{3}|[0-9a-f]{6})$/i', $settings[$key])) {
                        unset($settings[$key]);
                    }
                }
            }

            // Minimum payouts for currencies other than the default one: code => amount, blank = none
            if (isset($_POST['affiliate_min_payout']) && is_array($_POST['affiliate_min_payout'])) {
                $mins = [];
                foreach ($_POST['affiliate_min_payout'] as $mc => $mv) {
                    $mc = strtoupper(trim((string) $mc));
                    $mv = trim((string) $mv);
                    if (preg_match('/^[A-Z]{3}$/', $mc) && $mv !== '' && is_numeric($mv) && (float) $mv >= 0) {
                        $mins[$mc] = round((float) $mv, currency_decimals($mc));
                    }
                }
                $settings['affiliate_minimum_payouts'] = json_encode($mins);
            }

            if (isset($settings['default_country'])) {
                $settings['default_country'] = strtoupper(trim((string) $settings['default_country']));
                if (!isset(countries()[$settings['default_country']])) {
                    unset($settings['default_country']);
                }
            }
            // Languages: a file in lang/ for the default; the ones ticked (all ticked = "" so a new
            // file in lang/ is offered at once)
            if (isset($settings['default_locale']) && !isset(available_locales()[(string) $settings['default_locale']])) {
                unset($settings['default_locale']);
            }
            if (isset($settings['locale_detect'])) {
                $settings['locale_detect'] = $settings['locale_detect'] === '1' ? '1' : '0';
            }
            if (!empty($_POST['locales_form'])) {
                $ticked = array_values(array_intersect(array_keys(available_locales()), array_map('strval', (array) ($_POST['locales_enabled'] ?? []))));
                $settings['locales_enabled'] = count($ticked) === count(available_locales()) ? '' : implode(',', $ticked ?: [(string) ($settings['default_locale'] ?? default_locale())]);
            }
            if (isset($settings['signup_phone']) && !in_array($settings['signup_phone'], ['optional', 'required', 'off'], true)) {
                unset($settings['signup_phone']);
            }
            if (isset($settings['consent_mode']) && !in_array($settings['consent_mode'], ['eu', 'all', 'off'], true)) {
                unset($settings['consent_mode']);
            }

            // Store only the bare token even if the whole <meta> tag was pasted.
            if (isset($settings['meta_domain_verification'])) {
                $settings['meta_domain_verification'] = fb_domain_verification_token($settings['meta_domain_verification']);
            }

            // The legal pages say when they last changed: remember the day their text really changed
            foreach (['privacy_policy', 'terms_conditions'] as $key) {
                if (isset($settings[$key]) && trim((string) $settings[$key]) !== trim((string) setting($key, ''))) {
                    $settings[$key . '_updated'] = date('Y-m-d');
                }
            }

            // Image uploads: checked by their contents, saved under fixed names in public/uploads/brand
            // (never over the defaults that ship in public/assets, so deploys keep them).
            $uploadProblems = [];
            $images = [
                // field => [setting, file name, allowed types, name in messages]
                'favicon' => ['app_favicon', 'favicon', ['png', 'ico', 'jpg', 'webp'], 'The favicon'],
                'sharing_banner' => ['app_sharing_banner', 'og_banner', ['png', 'jpg', 'webp'], 'The sharing banner'],
                'promo_image' => ['promo_image', 'promo_banner', ['png', 'jpg', 'webp'], 'The promo image'],
                'og_logo' => ['og_logo_path', 'og_logo', ['png', 'jpg', 'webp'], 'The sharing logo'],
                'pwa_icon_192' => ['pwa_icon_192', 'icon_192', ['png'], 'The 192 px app icon'],
                'pwa_icon_512' => ['pwa_icon_512', 'icon_512', ['png'], 'The 512 px app icon'],
                'pwa_screenshot_desktop' => ['pwa_screenshot_desktop', 'ss_desktop', ['png', 'jpg', 'webp'], 'The desktop screenshot'],
                'pwa_screenshot_mobile' => ['pwa_screenshot_mobile', 'ss_mobile', ['png', 'jpg', 'webp'], 'The mobile screenshot'],
                'ext_icon' => ['ext_icon', 'ext-icon', ['png'], 'The extension icon'],
            ];
            foreach ($images as $field => [$key, $name, $allowed, $label]) {
                $problem = null;
                $saved = store_uploaded_image($field, 'uploads/brand/' . $name, $allowed, $label, $problem);
                if (is_string($saved)) {
                    $settings[$key] = $saved;
                } elseif ($saved === false) {
                    $uploadProblems[] = $problem;
                }
            }

            // Handle FCM Service Account JSON Upload (kept in config/, outside the public folder)
            if (isset($_FILES['fcm_service_account']) && $_FILES['fcm_service_account']['error'] === UPLOAD_ERR_OK) {
                $json = json_decode((string) @file_get_contents($_FILES['fcm_service_account']['tmp_name']), true);
                if (!is_array($json) || ($json['type'] ?? '') !== 'service_account' || empty($json['private_key']) || empty($json['client_email'])) {
                    $uploadProblems[] = "The Firebase key wasn't saved: please choose the service account JSON file from the Firebase console.";
                } else {
                    $uploadDir = ROOT_PATH . '/config';
                    if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);
                    $uploadPath = $uploadDir . '/fcm-auth.json';

                    if (move_uploaded_file($_FILES['fcm_service_account']['tmp_name'], $uploadPath)) {
                        @chmod($uploadPath, 0600);
                        $settings['fcm_service_account_path'] = 'config/fcm-auth.json';
                    }
                }
            }

            // Handle FCM JSON Deletion
            $logNotes = [];
            if (isset($_POST['delete_fcm_json']) && $_POST['delete_fcm_json'] === '1') {
                $logNotes[] = 'Firebase key removed';
                $path = setting('fcm_service_account_path');
                if ($path && file_exists(ROOT_PATH . '/' . $path)) {
                    unlink(ROOT_PATH . '/' . $path);
                }
                db()->prepare("DELETE FROM settings WHERE `key` = 'fcm_service_account_path'")->execute();
                $settings['fcm_enabled'] = '0'; // Disable FCM if key is deleted
            }

            // Handle User Extension ZIP Upload
            if (isset($_FILES['ext_zip']) && $_FILES['ext_zip']['error'] === UPLOAD_ERR_OK) {
                $file = $_FILES['ext_zip'];
                $ext = pathinfo($file['name'], PATHINFO_EXTENSION);

                if (strtolower($ext) === 'zip') {
                    $zip = new ZipArchive();
                    if ($zip->open($file['tmp_name']) === TRUE) {
                        $extractPath = ROOT_PATH . '/extensions/ext-app';
                        
                        // Create directory if it doesn't exist
                        if (!is_dir($extractPath)) {
                            mkdir($extractPath, 0755, true);
                        }
                        
                        // Extract files
                        $zip->extractTo($extractPath);
                        $zip->close();
                        
                        // Also save the filename/date as meta
                        $settings['ext_last_upload_file'] = $file['name'];
                        $settings['ext_last_upload_time'] = date('Y-m-d H:i:s');
                    }
                }
            }

            if (($_POST['form_section'] ?? '') === 'sso') {
                foreach ($settings as $key => $value) {
                    if (str_starts_with($key, 'sso_') && is_string($value)) {
                        $settings[$key] = trim($value);
                    }
                }
                if (isset($settings['sso_oidc_issuer'])) {
                    $settings['sso_oidc_issuer'] = rtrim($settings['sso_oidc_issuer'], '/');
                }
            }

            $before = [];
            if ($settings) {
                $stmt = db()->prepare("SELECT `key`, `value` FROM settings WHERE `key` IN (" . implode(',', array_fill(0, count($settings), '?')) . ")");
                $stmt->execute(array_keys($settings));
                $before = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
            }

            foreach ($settings as $key => $value) {
                $stmt = db()->prepare("INSERT INTO settings (`key`, `value`) VALUES (?, ?) ON DUPLICATE KEY UPDATE `value` = ?");
                $stmt->execute([$key, $value, $value]);
            }

            $changes = admin_log_changes($before, $settings);
            unset($changes['privacy_policy_updated'], $changes['terms_conditions_updated'], $changes['ext_last_upload_time']);
            if ($changes || $logNotes) {
                admin_log('settings.saved', ['settings', (string) ($_POST['form_section'] ?? ''), ''], array_filter(['changes' => $changes, 'notes' => $logNotes]));
            }

            if (($_POST['form_section'] ?? '') === 'sso') {
                $this->checkSsoSettings();
            }

            $currentSection = $_POST['form_section'] ?? '';
            $back = url('admin/settings?section=' . urlencode($currentSection));
            if ($uploadProblems) {
                redirect_with($back, 'error', 'The other settings were saved. ' . implode(' ', $uploadProblems));
            }
            redirect_with($back, 'success', 'Settings saved successfully.');
        }

        view('admin/settings', ['success' => flash_take('success')]);
    }

    // After the sign-in settings are saved: warn about switched-on providers that can't work yet, and
    // load the OpenID Connect provider's settings now so a wrong issuer shows up here, not at sign-in.
    private function checkSsoSettings()
    {
        db()->prepare("DELETE FROM settings WHERE `key` = 'sso_oidc_discovery'")->execute();
        settings_forget();
        $problems = [];
        foreach (SocialAuthService::names() as $p) {
            $on = setting("sso_{$p}_enabled", "0") === "1";
            if (!$on) {
                continue;
            }
            $label = $p === 'oidc' ? 'OpenID Connect' : SocialAuthService::label($p);
            if (!SocialAuthService::configured($p)) {
                $problems[] = "$label is switched on but some of its keys are empty, so its button stays hidden.";
                continue;
            }
            try {
                if ($p === 'oidc') {
                    SocialAuthService::discovery(true);
                } elseif ($p === 'apple') {
                    SocialAuthService::appleClientSecret();
                }
            } catch (SocialAuthException $e) {
                $problems[] = $label . ': ' . $e->getMessage();
            }
        }
        if ($problems) {
            flash('error', implode(' ', $problems));
        }
    }

    public function testEmail()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            abort(403);
        }

        $email = $_POST['test_email'] ?? '';
        if (empty($email)) {
            echo json_encode(['success' => false, 'message' => 'Please provide a recipient email.']);
            return;
        }

        $config = [
            'mailer' => $_POST['mail_mailer'] ?? 'smtp',
            'host' => $_POST['mail_host'] ?? '',
            'port' => $_POST['mail_port'] ?? '587',
            'user' => $_POST['mail_username'] ?? '',
            'pass' => $_POST['mail_password'] ?? '',
            'encryption' => $_POST['mail_encryption'] ?? 'tls',
            'from_address' => $_POST['mail_from_address'] ?? setting('mail_from_address', ''),
            'from_name' => $_POST['mail_from_name'] ?? setting('mail_from_name', setting('app_name', 'LaunchX'))
        ];

        $subject = 'Test email from ' . ($config['from_name'] ?: setting('app_name', 'LaunchX'));
        $body = '<p>Hello!</p><p>This is a test email to confirm that your email settings work.</p>'
            . '<p>Sent: ' . htmlspecialchars(date('Y-m-d H:i:s T')) . '</p><p>If you received this, everything is set up.</p>';

        $result = send_mail($email, $subject, $body, [], $config);

        if ($result === true) {
            echo json_encode(['success' => true, 'message' => 'Test email sent to ' . $email]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Failed to send email: ' . $result]);
        }
    }

    public function statistics()
    {
        $db = db();

        // Total Users
        $totalUsers = $db->query("SELECT COUNT(*) FROM users")->fetchColumn();

        // Active Pro Users
        $now = date('Y-m-d H:i:s');
        $proStmt = $db->prepare("SELECT COUNT(*) FROM users WHERE expires_at > ?");
        $proStmt->execute([$now]);
        $activeProUsers = $proStmt->fetchColumn();

        // Individual cards revenue 
        $todayStart = date('Y-m-d 00:00:00');

        // Users Logged In Today
        $loginStmt = $db->prepare("SELECT COUNT(*) FROM users WHERE last_login_at >= ?");
        $loginStmt->execute([$todayStart]);
        $loginsToday = $loginStmt->fetchColumn();

        // Date range for daily report
        $from = date_param($_GET['from'] ?? '', date('Y-m-01'));
        $to = date_param($_GET['to'] ?? '', date('Y-m-d'));

        // Revenue is shown in one currency at a time: adding dollars to ringgit gives a number that means
        // nothing. The picker lists every currency that has payments, the default one first.
        $defCode = default_currency()['code'];
        $curSql = "COALESCE(NULLIF(currency_code, ''), " . $db->quote($defCode) . ")";
        $revCurrencies = $db->query("SELECT DISTINCT $curSql FROM subscriptions WHERE status = 'paid'")->fetchAll(PDO::FETCH_COLUMN);
        $revCurrencies = array_values(array_unique(array_merge([$defCode], array_map('strtoupper', $revCurrencies))));
        $cur = strtoupper(trim((string) ($_GET['cur'] ?? '')));
        if (!in_array($cur, $revCurrencies, true)) {
            $cur = $defCode;
        }

        // Revenue (Completed Subscriptions)
        $allRevStmt = $db->prepare("SELECT SUM(amount) FROM subscriptions WHERE status = 'paid' AND $curSql = ?");
        $allRevStmt->execute([$cur]);
        $revenue = $allRevStmt->fetchColumn() ?: 0;

        // Detailed daily summary for table
        $stmt = $db->prepare("
            SELECT 
                DATE(created_at) as date, 
                COUNT(*) as tx_count, 
                SUM(amount) as total_amount 
            FROM subscriptions 
            WHERE status = 'paid'
            AND created_at BETWEEN ? AND ?
            AND $curSql = ?
            GROUP BY DATE(created_at)
            ORDER BY date DESC
        ");
        $stmt->execute([$from . ' 00:00:00', $to . ' 23:59:59', $cur]);
        $dailyTransactions = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Individual cards revenue
        $todayStart = date('Y-m-d 00:00:00');
        $todayRevStmt = $db->prepare("SELECT SUM(amount) FROM subscriptions WHERE status = 'paid' AND created_at >= ? AND $curSql = ?");
        $todayRevStmt->execute([$todayStart, $cur]);
        $revenueToday = $todayRevStmt->fetchColumn() ?: 0;

        // Revenue This Month
        $monthStart = date('Y-m-01 00:00:00');
        $monthRevStmt = $db->prepare("SELECT SUM(amount) FROM subscriptions WHERE status = 'paid' AND created_at >= ? AND $curSql = ?");
        $monthRevStmt->execute([$monthStart, $cur]);
        $revenueMonth = $monthRevStmt->fetchColumn() ?: 0;

        // Affiliate payouts, processing and paid, in the currency picked for the page
        $payStmt = $db->prepare("SELECT status, SUM(amount) FROM payouts WHERE status IN ('processing', 'completed') AND UPPER(currency_code) = ? GROUP BY status");
        $payStmt->execute([$cur]);
        $paySums = $payStmt->fetchAll(PDO::FETCH_KEY_PAIR);
        $payoutsProcessing = (float) ($paySums['processing'] ?? 0);
        $payoutsCompleted = (float) ($paySums['completed'] ?? 0);

        // Joined Today
        $joinedStmt = $db->prepare("SELECT COUNT(*) FROM users WHERE created_at >= ?");
        $joinedStmt->execute([$todayStart]);
        $joinedToday = $joinedStmt->fetchColumn();

        // Joined This Month
        $joinedThisMonthStmt = $db->prepare("SELECT COUNT(*) FROM users WHERE created_at >= ?");
        $joinedThisMonthStmt->execute([$monthStart]);
        $joinedThisMonth = $joinedThisMonthStmt->fetchColumn();

        // Revenue - Past 12 Months for Chart
        $chartData = [];
        $chartLabels = [];
        for ($i = 11; $i >= 0; $i--) {
            $monthStart = date('Y-m-01 00:00:00', strtotime("-$i months"));
            $monthEnd = date('Y-m-t 23:59:59', strtotime("-$i months"));
            $label = date('M Y', strtotime("-$i months"));

            $revStmt = $db->prepare("SELECT SUM(amount) FROM subscriptions WHERE status = 'paid' AND created_at BETWEEN ? AND ? AND $curSql = ?");
            $revStmt->execute([$monthStart, $monthEnd, $cur]);
            $monthRev = $revStmt->fetchColumn() ?: 0;

            $chartData[] = (float) $monthRev;
            $chartLabels[] = $label;
        }

        view('admin/statistics', compact(
            'totalUsers',
            'activeProUsers',
            'loginsToday',
            'revenue',
            'revenueToday',
            'revenueMonth',
            'payoutsProcessing',
            'payoutsCompleted',
            'joinedToday',
            'joinedThisMonth',
            'chartData',
            'chartLabels',
            'dailyTransactions',
            'from',
            'to',
            'cur',
            'revCurrencies'
        ));
    }

    public function transactions()
    {
        if (setting('billing_enabled', '1') !== '1') {
            redirect(url('admin/settings'));
        }
        $db = db();
        $page = (int)($_GET['page'] ?? 1);
        if ($page < 1) $page = 1;
        $limit = 20;
        $offset = ($page - 1) * $limit;
        
        [$where, $params, $search, $from, $to, $status] = $this->paymentFilter();

        $totalStmt = $db->prepare("SELECT COUNT(*) FROM subscriptions s LEFT JOIN users u ON s.user_id = u.id $where");
        $totalStmt->execute($params);
        $total = (int)$totalStmt->fetchColumn();
        $totalPages = ceil($total / $limit);

        $query = "
            SELECT s.*, u.name as user_name, u.email as user_email 
            FROM subscriptions s 
            LEFT JOIN users u ON s.user_id = u.id 
            $where
            ORDER BY s.created_at DESC 
            LIMIT ? OFFSET ?
        ";
        $stmt = $db->prepare($query);
        $i = 1;
        foreach ($params as $val) {
            $stmt->bindValue($i++, $val);
        }
        $stmt->bindValue($i++, $limit, PDO::PARAM_INT);
        $stmt->bindValue($i++, $offset, PDO::PARAM_INT);
        $stmt->execute();
        $transactions = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Calculate Stats (Respect filters for revenue overview if desired, or keep global? Usually filters should reflect stats too)
        $statsStmt = $db->prepare("
            SELECT 
                SUM(CASE WHEN status = 'paid' THEN amount ELSE 0 END) as total_revenue,
                COUNT(CASE WHEN status = 'paid' THEN 1 END) as paid_count,
                COUNT(CASE WHEN status = 'pending' THEN 1 END) as pending_count,
                COUNT(CASE WHEN status IN ('failed', 'cancelled') THEN 1 END) as failed_count
            FROM subscriptions s
            LEFT JOIN users u ON s.user_id = u.id
            $where
        ");
        $statsStmt->execute($params);
        $stats = $statsStmt->fetch(PDO::FETCH_ASSOC);
        // Revenue per currency: amounts in different currencies are never added together
        $revStmt = $db->prepare("SELECT COALESCE(NULLIF(s.currency_code, ''), " . $db->quote(default_currency()['code']) . ") code, SUM(s.amount) total
            FROM subscriptions s LEFT JOIN users u ON s.user_id = u.id $where AND s.status = 'paid' GROUP BY code ORDER BY SUM(s.amount) DESC");
        $revStmt->execute($params);
        $revenueByCurrency = $revStmt->fetchAll(PDO::FETCH_KEY_PAIR);
        $invoices = Invoices::forRefs('plan', array_column($transactions, 'order_number'));

        view('admin/transactions', compact('transactions', 'page', 'totalPages', 'total', 'search', 'stats', 'from', 'to', 'status', 'revenueByCurrency', 'invoices'));
    }

    // The payments list's filters from the address (search, from, to, status), for the page and its CSV.
    private function paymentFilter(): array
    {
        $search = trim((string) ($_GET['search'] ?? ''));
        $from = date_param($_GET['from'] ?? '');
        $to = date_param($_GET['to'] ?? '');
        $status = (string) ($_GET['status'] ?? '');
        $where = " WHERE 1=1";
        $params = [];
        if ($search !== '') {
            $where .= " AND (s.order_number LIKE ? OR s.payment_id LIKE ? OR u.email LIKE ? OR u.name LIKE ? OR s.plan_name LIKE ?)";
            $like = '%' . addcslashes($search, '%_\\') . '%';
            array_push($params, $like, $like, $like, $like, $like);
        }
        if ($from) {
            $where .= " AND s.created_at >= ?";
            $params[] = $from . ' 00:00:00';
        }
        if ($to) {
            $where .= " AND s.created_at <= ?";
            $params[] = $to . ' 23:59:59';
        }
        if ($status !== '') {
            $where .= " AND s.status = ?";
            $params[] = $status;
        }
        return [$where, $params, $search, $from, $to, $status];
    }

    public function exportPayments()
    {
        if (setting('billing_enabled', '1') !== '1') {
            redirect(url('admin/settings'));
        }
        [$where, $params, $search, $from, $to, $status] = $this->paymentFilter();
        $stmt = db()->prepare("SELECT s.*, u.name AS user_name, u.email AS user_email FROM subscriptions s LEFT JOIN users u ON s.user_id = u.id
            $where ORDER BY s.created_at DESC, s.id DESC");
        $stmt->execute($params);
        admin_log('payments.exported', null, array_filter(['search' => $search, 'from' => $from, 'to' => $to, 'status' => $status]));
        $rows = (function () use ($stmt) {
            while ($s = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $code = $s['currency_code'] ?: default_currency()['code'];
                yield [
                    iso_date($s['created_at']), $s['order_number'], $s['status'], $s['plan_name'], $s['duration_days'],
                    number_format((float) $s['amount'], currency_decimals($code), '.', ''), strtoupper($code), $s['gateway'],
                    $s['payment_id'], $s['user_name'], $s['user_email'], iso_date($s['expires_at'] ?? ''),
                ];
            }
        })();
        csv_download('payments-' . date('Y-m-d') . '.csv',
            ['Date', 'Order number', 'Status', 'Plan', 'Days', 'Amount', 'Currency', 'Payment method', 'Payment id', 'Name', 'Email', 'Access until'], $rows);
    }

    public function exportPayouts()
    {
        if (setting('billing_enabled', '1') !== '1' || setting('affiliate_enabled', '1') !== '1') {
            redirect(url('admin/settings'));
        }
        $stmt = db()->query("SELECT p.*, u.name AS user_name, u.email AS user_email FROM payouts p LEFT JOIN users u ON u.id = p.user_id ORDER BY p.created_at DESC, p.id DESC");
        admin_log('payouts.exported');
        $rows = (function () use ($stmt) {
            while ($p = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $code = row_currency($p);
                yield [
                    iso_date($p['created_at']), $p['id'], $p['status'], number_format((float) $p['amount'], currency_decimals($code), '.', ''), $code,
                    $p['user_name'], $p['user_email'], $p['payout_method'], $p['bank_name'], $p['bank_account_number'], $p['bank_account_holder'],
                    $p['bank_country'], $p['bank_swift_code'], $p['paypal_email'], $p['wise_email'], $p['crypto_wallet_address'], $p['crypto_network'],
                    $p['notes'], iso_date($p['updated_at'] ?? ''),
                ];
            }
        })();
        csv_download('payouts-' . date('Y-m-d') . '.csv', ['Date', 'Payout', 'Status', 'Amount', 'Currency', 'Name', 'Email', 'Method',
            'Bank name', 'Bank account number', 'Bank account holder', 'Bank country', 'SWIFT code', 'PayPal email', 'Wise email',
            'Crypto wallet', 'Crypto network', 'Notes', 'Updated'], $rows);
    }

    public function traffic()
    {
        $db = db();

        $isHomeDisabled = setting('home_enabled', '1') !== '1';

        $from = date_param($_GET['from'] ?? '', date('Y-m-d', strtotime('-6 days')));
        $to = date_param($_GET['to'] ?? '', date('Y-m-d'));

        // Get list of unique tracked pages
        $availablePaths = $db->query("SELECT DISTINCT path FROM traffic_logs ORDER BY path ASC")->fetchAll(PDO::FETCH_COLUMN) ?: ['/home/index'];

        $selectedPath = $_GET['path'] ?? null;
        if ($selectedPath === null) {
            if ($isHomeDisabled && count($availablePaths) > 1) {
                // Find first non-home path to default to
                foreach ($availablePaths as $path) {
                    if ($path !== '/home/index') {
                        $selectedPath = $path;
                        break;
                    }
                }
            }
            if ($selectedPath === null) {
                $selectedPath = '/home/index';
            }
        }

        $showDisabledModal = $isHomeDisabled && (count($availablePaths) === 1 && $availablePaths[0] === '/home/index');

        $fromTime = $from . ' 00:00:00';
        $toTime = $to . ' 23:59:59';

        $todayStart = date('Y-m-d 00:00:00');

        // Visitors Today (Always today, but filtered by path)
        $stmt = $db->prepare("SELECT COUNT(*) FROM traffic_logs WHERE path = ? AND created_at >= ?");
        $stmt->execute([$selectedPath, $todayStart]);
        $visitorsToday = $stmt->fetchColumn();

        // Total Visitors All Time (Filtered by path)
        $stmt = $db->prepare("SELECT COUNT(*) FROM traffic_logs WHERE path = ?");
        $stmt->execute([$selectedPath]);
        $totalVisitorsAllTime = $stmt->fetchColumn();

        // Total Visitors in Range (Filtered by path)
        $stmt = $db->prepare("SELECT COUNT(*) FROM traffic_logs WHERE path = ? AND created_at BETWEEN ? AND ?");
        $stmt->execute([$selectedPath, $fromTime, $toTime]);
        $visitorsRange = $stmt->fetchColumn();

        // Unique visitors to the selected page in these dates (one per IP address)
        $stmt = $db->prepare("SELECT COUNT(DISTINCT ip) FROM traffic_logs WHERE path = ? AND created_at BETWEEN ? AND ?");
        $stmt->execute([$selectedPath, $fromTime, $toTime]);
        $totalUniques = $stmt->fetchColumn();

        // Graph data (Filtered by path)
        $stmt = $db->prepare("
            SELECT DATE(created_at) as date, COUNT(*) as views 
            FROM traffic_logs 
            WHERE path = ? AND created_at BETWEEN ? AND ? 
            GROUP BY DATE(created_at) 
            ORDER BY date ASC
        ");
        $stmt->execute([$selectedPath, $fromTime, $toTime]);
        $periodData = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $chartLabels = [];
        $chartData = [];
        $currentDate = strtotime($from);
        $endDate = strtotime($to);
        $mappedData = [];
        foreach ($periodData as $row) {
            $mappedData[$row['date']] = $row['views'];
        }

        while ($currentDate <= $endDate) {
            $dateStr = date('Y-m-d', $currentDate);
            $chartLabels[] = date('M d', $currentDate);
            $chartData[] = $mappedData[$dateStr] ?? 0;
            $currentDate = strtotime('+1 day', $currentDate);
        }

        // Top 10 Referrers (Domains) (Filtered by path)
        $stmt = $db->prepare("
            SELECT referrer, COUNT(*) as count 
            FROM traffic_logs 
            WHERE path = ? AND created_at BETWEEN ? AND ? AND referrer != '' 
            GROUP BY referrer 
            ORDER BY count DESC 
            LIMIT 10
        ");
        $stmt->execute([$selectedPath, $fromTime, $toTime]);
        $rawReferrers = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Top 10 Full Referrer URLs - Deep Dive (Filtered by path)
        $stmt = $db->prepare("
            SELECT referrer as url, COUNT(*) as count 
            FROM traffic_logs 
            WHERE path = ? AND created_at BETWEEN ? AND ? AND referrer != '' 
            GROUP BY referrer 
            ORDER BY count DESC 
            LIMIT 10
        ");
        $stmt->execute([$selectedPath, $fromTime, $toTime]);
        $topFullReferrers = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Tech Analytics (Filtered by path)
        $stmt = $db->prepare("SELECT user_agent, language FROM traffic_logs WHERE path = ? AND created_at BETWEEN ? AND ?");
        $stmt->execute([$selectedPath, $fromTime, $toTime]);
        $techLogs = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $platforms = ['Windows' => 0, 'Mac' => 0, 'Linux' => 0, 'iOS' => 0, 'Android' => 0, 'Other' => 0];
        $browsers = ['Chrome' => 0, 'Safari' => 0, 'Firefox' => 0, 'Edge' => 0, 'Opera' => 0, 'Other' => 0];
        $devices = ['Desktop' => 0, 'Mobile' => 0, 'Tablet' => 0];
        $langCounts = [];

        foreach ($techLogs as $log) {
            $ua = strtolower($log['user_agent']);

            // Language counting
            $primaryLang = explode(',', $log['language'] ?: 'Unknown')[0];
            if ($primaryLang !== 'Unknown') {
                $langCounts[$primaryLang] = ($langCounts[$primaryLang] ?? 0) + 1;
            }

            // Platform
            if (strpos($ua, 'windows') !== false)
                $platforms['Windows']++;
            elseif (strpos($ua, 'mac') !== false && strpos($ua, 'iphone') === false && strpos($ua, 'ipad') === false)
                $platforms['Mac']++;
            elseif (strpos($ua, 'linux') !== false && strpos($ua, 'android') === false)
                $platforms['Linux']++;
            elseif (strpos($ua, 'iphone') !== false || strpos($ua, 'ipad') !== false)
                $platforms['iOS']++;
            elseif (strpos($ua, 'android') !== false)
                $platforms['Android']++;
            else
                $platforms['Other']++;

            // Browser
            if (strpos($ua, 'edg/') !== false)
                $browsers['Edge']++;
            elseif (strpos($ua, 'opr/') !== false || strpos($ua, 'opera') !== false)
                $browsers['Opera']++;
            elseif (strpos($ua, 'chrome') !== false)
                $browsers['Chrome']++;
            elseif (strpos($ua, 'safari') !== false)
                $browsers['Safari']++;
            elseif (strpos($ua, 'firefox') !== false)
                $browsers['Firefox']++;
            else
                $browsers['Other']++;

            // Device Type
            if (strpos($ua, 'tablet') !== false || strpos($ua, 'ipad') !== false || (strpos($ua, 'android') !== false && strpos($ua, 'mobile') === false))
                $devices['Tablet']++;
            elseif (strpos($ua, 'mobile') !== false || strpos($ua, 'iphone') !== false || strpos($ua, 'android') !== false)
                $devices['Mobile']++;
            else
                $devices['Desktop']++;
        }

        arsort($platforms);
        $topPlatforms = array_slice(array_filter($platforms), 0, 10);
        arsort($browsers);
        $topBrowsers = array_slice(array_filter($browsers), 0, 10);
        arsort($devices);
        $topDevices = array_filter($devices);
        arsort($langCounts);
        $topLanguages = [];
        foreach (array_slice($langCounts, 0, 10) as $l => $c)
            $topLanguages[] = ['language' => $l, 'count' => $c];

        // Top 10 Countries (Filtered by path)
        $stmt = $db->prepare("
            SELECT country, COUNT(*) as count 
            FROM traffic_logs 
            WHERE path = ? AND created_at BETWEEN ? AND ? AND country != 'Unknown' 
            GROUP BY country 
            ORDER BY count DESC 
            LIMIT 10
        ");
        $stmt->execute([$selectedPath, $fromTime, $toTime]);
        $topCountries = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Hourly Traffic Data (Filtered by path)
        $stmt = $db->prepare("
            SELECT HOUR(created_at) as hour, COUNT(*) as count 
            FROM traffic_logs 
            WHERE path = ? AND created_at BETWEEN ? AND ? 
            GROUP BY HOUR(created_at) 
            ORDER BY hour ASC
        ");
        $stmt->execute([$selectedPath, $fromTime, $toTime]);
        $hourResults = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $hourlyData = array_fill(0, 24, 0);
        foreach ($hourResults as $row) {
            $hourlyData[(int) $row['hour']] = (int) $row['count'];
        }

        $hourlyLabels = [];
        for ($i = 0; $i < 24; $i++) {
            $h = $i;
            $suffix = $h >= 12 ? 'PM' : 'AM';
            $h = $h % 12;
            $h = $h ? $h : 12;
            $hourlyLabels[] = $h . ' ' . $suffix;
        }

        // Clean Referrers Summary
        $cleanedReferrers = [];
        foreach ($rawReferrers as $ref) {
            $parsed = parse_url($ref['referrer']);
            $host = $parsed['host'] ?? $ref['referrer'];
            if (!isset($cleanedReferrers[$host]))
                $cleanedReferrers[$host] = 0;
            $cleanedReferrers[$host] += $ref['count'];
        }
        arsort($cleanedReferrers);
        $topReferrers = array_slice($cleanedReferrers, 0, 10);

        view('admin/traffic', compact(
            'from',
            'to',
            'selectedPath',
            'availablePaths',
            'visitorsToday',
            'totalVisitorsAllTime',
            'visitorsRange',
            'chartLabels',
            'chartData',
            'topReferrers',
            'topPlatforms',
            'topFullReferrers',
            'topBrowsers',
            'topDevices',
            'topCountries',
            'topLanguages',
            'hourlyData',
            'hourlyLabels',
            'totalUniques',
            'showDisabledModal'
        ));
    }

    public function users()
    {
        $currentMonth = date('Y-m-01 00:00:00');
        $search = $_GET['q'] ?? '';

        // Pagination logic
        $page = isset($_GET['p']) ? (int) $_GET['p'] : 1;
        $perPage = 50;
        $offset = ($page - 1) * $perPage;

        $whereClause = "";
        $searchParams = [];

        if (!empty($search)) {
            $whereClause = " WHERE (u.name LIKE ? OR u.email LIKE ? OR r.name LIKE ? OR r.email LIKE ?)";
            $searchParam = "%$search%";
            $searchParams = [$searchParam, $searchParam, $searchParam, $searchParam];
        }

        // Get total count
        $countQuery = "SELECT COUNT(*) FROM users u LEFT JOIN users r ON u.affiliate_id = r.id" . $whereClause;
        $countStmt = db()->prepare($countQuery);
        $countStmt->execute($searchParams);
        $totalUsers = $countStmt->fetchColumn();

        $totalPages = ceil($totalUsers / $perPage);

        $stmt = db()->prepare("
            SELECT u.*, r.name as inviter_name, r.email as inviter_email,
            sp.name as plan_name
            FROM users u 
            LEFT JOIN users r ON u.affiliate_id = r.id 
            LEFT JOIN subscription_plans sp ON u.plan_id = sp.id
            $whereClause
            ORDER BY u.created_at DESC
            LIMIT ? OFFSET ?
        ");

        $paramIndex = 1;
        foreach ($searchParams as $sParam) {
            $stmt->bindValue($paramIndex++, $sParam);
        }
        $stmt->bindValue($paramIndex++, (int) $perPage, PDO::PARAM_INT);
        $stmt->bindValue($paramIndex++, (int) $offset, PDO::PARAM_INT);
        $stmt->execute();
        $users = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Each user's commissions this month and in all, per currency (code => amount)
        $comm = [];
        if ($ids = array_column($users, 'id')) {
            $in = implode(',', array_fill(0, count($ids), '?'));
            $q = db()->prepare("SELECT affiliate_id, UPPER(currency_code) c, SUM(commission_amount) t,
                SUM(CASE WHEN created_at >= ? THEN commission_amount ELSE 0 END) m
                FROM affiliate_earnings WHERE affiliate_id IN ($in) GROUP BY affiliate_id, UPPER(currency_code) ORDER BY t DESC");
            $q->execute(array_merge([$currentMonth], $ids));
            foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $comm[$r['affiliate_id']]['life'][row_currency(['currency_code' => $r['c']])] = (float) $r['t'];
                if ((float) $r['m'] > 0) {
                    $comm[$r['affiliate_id']]['month'][row_currency(['currency_code' => $r['c']])] = (float) $r['m'];
                }
            }
        }
        foreach ($users as &$listed) {
            $listed['lifetime_comm'] = $comm[$listed['id']]['life'] ?? [];
            $listed['monthly_comm'] = $comm[$listed['id']]['month'] ?? [];
        }
        unset($listed);

        $plans = db()->query("SELECT * FROM subscription_plans ORDER BY amount ASC")->fetchAll(PDO::FETCH_ASSOC);

        view('admin/users/index', [
            'plans' => $plans,
            'users' => $users,
            'currentPage' => $page,
            'totalPages' => $totalPages,
            'totalUsers' => $totalUsers,
            'search' => $search
        ]);
    }

    public function exportUsers()
    {
        $type = $_GET['type'] ?? 'all';
        $now = date('Y-m-d H:i:s');

        $query = "SELECT 
                    u.name, u.email, u.phone, u.role, u.email_verified_at, u.affiliate_tag,
                    u.last_login_at, u.created_at, u.expires_at, 
                    u.bank_name, u.bank_account_number, u.bank_account_holder, u.payout_method,
                    u.bank_country, u.bank_swift_code, u.paypal_email, u.wise_email,
                    u.crypto_wallet_address, u.crypto_network, u.customer_value,
                    sp.name as plan_name,
                    inv.email as inviter_email
                  FROM users u 
                  LEFT JOIN subscription_plans sp ON u.plan_id = sp.id
                  LEFT JOIN users inv ON u.affiliate_id = inv.id";
        $params = [];

        if ($type === 'free') {
            $query .= " WHERE u.expires_at IS NULL OR u.expires_at <= ?";
            $params[] = $now;
        } elseif ($type === 'paid') {
            $query .= " WHERE u.expires_at > ?";
            $params[] = $now;
        }

        $query .= " ORDER BY u.created_at DESC";

        $stmt = db()->prepare($query);
        $stmt->execute($params);
        $users = $stmt->fetchAll(PDO::FETCH_ASSOC);
        admin_log('users.exported', null, ['which' => $type, 'rows' => count($users)]);

        $rows = (function () use ($users) {
            foreach ($users as $user) {
                $isPaid = $user['expires_at'] && strtotime($user['expires_at']) > time();
                yield [
                    $user['name'], $user['email'], $user['phone'], $user['role'], iso_date($user['email_verified_at'] ?? ''),
                    $user['affiliate_tag'], iso_date($user['last_login_at'] ?? ''), iso_date($user['created_at'] ?? ''),
                    iso_date($user['expires_at'] ?? ''), $isPaid ? 'Paid' : 'Free', $user['plan_name'] ?: '', $user['inviter_email'] ?: '',
                    $user['bank_name'], $user['bank_account_number'], $user['bank_account_holder'], $user['payout_method'],
                    $user['bank_country'], $user['bank_swift_code'], $user['paypal_email'], $user['wise_email'],
                    $user['crypto_wallet_address'], $user['crypto_network'], $user['customer_value'],
                ];
            }
        })();
        csv_download('users-' . $type . '-' . date('Y-m-d') . '.csv', [
            'Name', 'Email', 'Phone', 'Role', 'Email verified', 'Affiliate tag',
            'Last sign-in', 'Joined', 'Access until', 'Status',
            'Plan', 'Invited by', 'Bank name', 'Bank account number', 'Bank account holder',
            'Payout method', 'Bank country', 'SWIFT code', 'PayPal email', 'Wise email',
            'Crypto wallet', 'Crypto network', 'Customer value',
        ], $rows);
    }

    public function editUser($id)
    {
        $user = User::find($id);
        if (!$user) {
            redirect_with(url('admin/users'), 'error', 'User not found.');
        }

        $success = flash_take('success');
        $error = flash_take('error');

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $name = $_POST['name'] ?? '';
            $email = $_POST['email'] ?? '';
            $phone = trim((string) ($_POST['phone'] ?? ''));
            $role = $_POST['role'] ?? 'User';
            $password = $_POST['password'] ?? '';
            $expires_at = !empty($_POST['expires_at']) ? $_POST['expires_at'] : null;
            $bank_name = $_POST['bank_name'] ?? '';
            $bank_account_number = $_POST['bank_account_number'] ?? '';
            $bank_account_holder = $_POST['bank_account_holder'] ?? '';
            $payout_method = $_POST['payout_method'] ?? 'local_bank';
            $bank_country = $_POST['bank_country'] ?? '';
            $bank_swift_code = $_POST['bank_swift_code'] ?? '';
            $paypal_email = $_POST['paypal_email'] ?? '';
            $wise_email = $_POST['wise_email'] ?? '';
            $crypto_wallet_address = $_POST['crypto_wallet_address'] ?? '';
            $crypto_network = $_POST['crypto_network'] ?? '';
            $plan_id = !empty($_POST['plan_id']) ? (int)$_POST['plan_id'] : null;
            $extension = isset($_POST['extension']) ? (int)$_POST['extension'] : 0;

            try {
                if ($phone !== '') {
                    $phone = phone_e164(default_country(), $phone) ?? throw new Exception("Please enter a valid phone number, with its country code (for example +1 415 555 0123).");
                    $existingPhone = User::where('phone', '=', $phone);
                    if (!empty($existingPhone) && $existingPhone[0]['id'] != $id) {
                        throw new Exception("Phone number is already registered by another user.");
                    }
                }

                if (!empty($password)) {
                    if (strlen($password) < 8) {
                        throw new Exception("Password must be at least 8 characters long.");
                    }
                    $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
                    $stmt = db()->prepare("UPDATE users SET 
                        name = ?, 
                        email = ?, 
                        phone = ?,
                        role = ?, 
                        password = ?,
                        expires_at = ?, 
                        bank_name = ?, 
                        bank_account_number = ?, 
                        bank_account_holder = ?,
                        payout_method = ?,
                        bank_country = ?,
                        bank_swift_code = ?,
                        paypal_email = ?,
                        wise_email = ?,
                        crypto_wallet_address = ?,
                        crypto_network = ?,
                        plan_id = ?,
                        extension = ?
                        WHERE id = ?");

                    $stmt->execute([
                        $name,
                        $email,
                        $phone !== '' ? $phone : null,
                        $role,
                        $hashedPassword,
                        $expires_at,
                        $bank_name,
                        $bank_account_number,
                        $bank_account_holder,
                        $payout_method,
                        $bank_country,
                        $bank_swift_code,
                        $paypal_email,
                        $wise_email,
                        $crypto_wallet_address,
                        $crypto_network,
                        $plan_id,
                        $extension,
                        $id
                    ]);
                } else {
                    $stmt = db()->prepare("UPDATE users SET 
                        name = ?, 
                        email = ?, 
                        phone = ?,
                        role = ?, 
                        expires_at = ?, 
                        bank_name = ?, 
                        bank_account_number = ?, 
                        bank_account_holder = ?,
                        payout_method = ?,
                        bank_country = ?,
                        bank_swift_code = ?,
                        paypal_email = ?,
                        wise_email = ?,
                        crypto_wallet_address = ?,
                        crypto_network = ?,
                        plan_id = ?,
                        extension = ?
                        WHERE id = ?");

                    $stmt->execute([
                        $name,
                        $email,
                        $phone !== '' ? $phone : null,
                        $role,
                        $expires_at,
                        $bank_name,
                        $bank_account_number,
                        $bank_account_holder,
                        $payout_method,
                        $bank_country,
                        $bank_swift_code,
                        $paypal_email,
                        $wise_email,
                        $crypto_wallet_address,
                        $crypto_network,
                        $plan_id,
                        $extension,
                        $id
                    ]);
                }

                $changes = admin_log_changes($user, [
                    'name' => $name, 'email' => $email, 'phone' => $phone !== '' ? $phone : null, 'role' => $role,
                    'expires_at' => $expires_at, 'plan_id' => $plan_id, 'extension' => $extension,
                    'payout_method' => $payout_method, 'bank_name' => $bank_name, 'bank_account_number' => $bank_account_number,
                    'bank_account_holder' => $bank_account_holder, 'bank_country' => $bank_country, 'bank_swift_code' => $bank_swift_code,
                    'paypal_email' => $paypal_email, 'wise_email' => $wise_email,
                    'crypto_wallet_address' => $crypto_wallet_address, 'crypto_network' => $crypto_network,
                ], ['bank_account_number', 'bank_swift_code', 'paypal_email', 'wise_email', 'crypto_wallet_address']);
                if (isset($changes['expires_at']) && strtotime((string) $user['expires_at']) === strtotime((string) $expires_at)) {
                    unset($changes['expires_at']);
                }
                if ($password !== '') {
                    $changes['password'] = null;
                }
                if ($changes) {
                    admin_log('user.updated', ['user', $id, $email], ['changes' => $changes]);
                }

                if ((int) $id === (int) auth()['id']) {
                    auth_restamp(); // an admin who changed their own password stays signed in here
                }
                redirect_with(url('admin/users/edit/' . $id), 'success', 'User updated successfully.');
            } catch (Exception $e) {
                $error = "Update failed: " . $e->getMessage();
            }
        }

        $plans = db()->query("SELECT * FROM subscription_plans ORDER BY amount ASC")->fetchAll(PDO::FETCH_ASSOC);

        view('admin/users/edit', [
            'user' => $user,
            'success' => $success,
            'error' => $error,
            'plans' => $plans
        ]);
    }

    public function createUser()
    {
        $error = null;

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $name = trim($_POST['name'] ?? '');
            $email = trim($_POST['email'] ?? '');
            $phone = trim($_POST['phone'] ?? '');
            $password = $_POST['password'] ?? '';
            $role = $_POST['role'] ?? 'User';
            $proDays = (int) ($_POST['pro_days'] ?? 0);

            $phoneE164 = $phone === '' ? '' : phone_e164(default_country(), $phone);
            if (empty($name) || empty($email) || empty($password)) {
                $error = "Name, email and password are required.";
            } elseif ($phoneE164 === null) {
                $error = "Please enter a valid phone number, with its country code (for example +1 415 555 0123).";
            } else {
                $phone = $phoneE164;
                // Check if email or phone exists
                $existingEmail = User::where('email', '=', $email);
                $existingPhone = !empty($phone) ? User::where('phone', '=', $phone) : [];

                if (!empty($existingEmail)) {
                    $error = "Email is already registered.";
                } elseif (!empty($existingPhone)) {
                    $error = "Phone number is already registered.";
                } else {
                    try {
                        $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
                        $expiresAt = $proDays > 0 ? date('Y-m-d H:i:s', strtotime("+$proDays days")) : null;
                        // Admin-created users get the site's default currency (no region URL involved).
                        $dc = default_currency();

                        $stmt = db()->prepare("
                            INSERT INTO users (name, email, phone, password, role, currency_code, currency_symbol, currency_position, email_verified_at, expires_at, created_at)
                            VALUES (?, ?, ?, ?, ?, ?, ?, ?, CURRENT_TIMESTAMP, ?, CURRENT_TIMESTAMP)
                        ");

                        $stmt->execute([
                            $name,
                            $email,
                            $phone !== '' ? $phone : null,
                            $hashedPassword,
                            $role,
                            $dc['code'],
                            $dc['symbol'],
                            $dc['position'],
                            $expiresAt
                        ]);
                        $newId = (int) db()->lastInsertId();
                        admin_log('user.created', ['user', $newId, $email], array_filter(['role' => $role, 'days' => $proDays]));
                        Webhooks::event('user.created', (Webhooks::userById($newId) ?? []) + ['source' => 'admin']);

                        redirect_with(url('admin/users'), 'success', 'User created successfully.');
                    } catch (Exception $e) {
                        $error = "Creation failed: " . $e->getMessage();
                    }
                }
            }
        }

        view('admin/users/create', [
            'error' => $error
        ]);
    }

    public function impersonate($id)
    {
        $user = User::find($id);
        // Not another admin: acting as one would hide who really did what.
        if ($user && $user['id'] != auth()['id'] && ($user['role'] ?? '') !== 'Admin' && !isImpersonating()) {
            admin_log('user.impersonated', ['user', $user['id'], $user['email']]);
            impersonateUser($user);
            redirect(url('dashboard'));
        }
        redirect_with(url('admin/users'), 'error', "That account can't be opened as its user.");
    }

    // Before the File Manager or SQLite Explorer: the admin types their password again (good for
    // 15 minutes), so a session left open, or taken, can't change the site's files.
    public function confirmPassword()
    {
        $next = (string) ($_POST['next'] ?? $_GET['next'] ?? '');
        $path = (string) parse_url($next, PHP_URL_PATH);
        if (!preg_match('#^/admin/(file-manager|sqlite-explorer)(/|$)#', $path) || str_starts_with($next, '//')) {
            $next = '/admin/file-manager';
        }
        $toolName = str_starts_with($path, '/admin/sqlite-explorer') ? 'The SQLite explorer' : 'The file manager';
        if (password_recently_confirmed()) {
            redirect(url(ltrim($next, '/')));
        }

        $stmt = db()->prepare("SELECT password FROM users WHERE id = ?");
        $stmt->execute([auth()['id']]);
        $hash = $stmt->fetchColumn();
        $error = null;

        if ($_SERVER['REQUEST_METHOD'] === 'POST' && $hash) {
            $key = 'confirm-password:' . auth()['id'];
            if (rate_limited($key, 5)) {
                $error = 'Too many tries. Please wait 15 minutes.';
            } elseif (password_verify((string) ($_POST['password'] ?? ''), $hash)) {
                rate_limit_clear($key);
                if (session_status() === PHP_SESSION_ACTIVE && !headers_sent()) {
                    session_regenerate_id(true);
                }
                $_SESSION['password_confirmed_at'] = time();
                redirect(url(ltrim($next, '/')));
            } else {
                rate_limit_hit($key, 5, 900);
                $error = "That password isn't right.";
            }
        }

        view('admin/confirm-password', ['next' => $next, 'toolName' => $toolName, 'hasPassword' => (bool) $hash, 'error' => $error]);
    }

    // The activity log's kinds: [name, the action prefixes they cover]. 'system' is what the app
    // did on its own, such as a refund Stripe reported.
    private const LOG_GROUPS = [
        'settings' => ['Settings', ['settings.']],
        'users' => ['Accounts', ['user.', 'users.']],
        'signins' => ['Sign-ins', ['admin.signed_in', 'user.impersonat']],
        'money' => ['Payments, plans and payouts', ['payment.', 'payments.', 'payout.', 'payouts.', 'plan.', 'coupon.', 'invoice.', 'subscription.']],
        'store' => ['Store', ['product.', 'page.', 'orders.']],
        'files' => ['Files and backups', ['file.', 'files.', 'folder.', 'trash.', 'backup.']],
        'database' => ['Databases', ['sqlite.']],
        'system' => ['Done by the app', []],
    ];

    // The filters in the address: q (an email, a name, a file), group and actor.
    private function activityFilter(): array
    {
        $where = [];
        $params = [];
        $q = trim((string) ($_GET['q'] ?? ''));
        if ($q !== '') {
            $like = '%' . addcslashes($q, '%_\\') . '%';
            $where[] = '(l.actor_email LIKE ? OR l.target_label LIKE ? OR l.target_id = ? OR l.action LIKE ? OR l.detail LIKE ?)';
            array_push($params, $like, $like, $q, $like, $like);
        }
        $group = (string) ($_GET['group'] ?? '');
        if ($group === 'system') {
            $where[] = "l.via = 'system'";
        } elseif (isset(self::LOG_GROUPS[$group])) {
            $or = [];
            foreach (self::LOG_GROUPS[$group][1] as $prefix) {
                $or[] = 'l.action LIKE ?';
                $params[] = $prefix . '%';
            }
            $where[] = '(' . implode(' OR ', $or) . ')';
        }
        $actor = (int) ($_GET['actor'] ?? 0);
        if ($actor > 0) {
            $where[] = 'l.actor_id = ?';
            $params[] = $actor;
        }
        return [$where ? 'WHERE ' . implode(' AND ', $where) : '', $params];
    }

    public function activity()
    {
        [$where, $params] = $this->activityFilter();
        $perPage = 50;
        $count = db()->prepare("SELECT COUNT(*) FROM admin_log l $where");
        $count->execute($params);
        $total = (int) $count->fetchColumn();
        $pages = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, (int) ($_GET['page'] ?? 1)), $pages);

        $stmt = db()->prepare("SELECT l.*, u.name AS actor_name FROM admin_log l LEFT JOIN users u ON u.id = l.actor_id
            $where ORDER BY l.id DESC LIMIT $perPage OFFSET " . (($page - 1) * $perPage));
        $stmt->execute($params);
        $entries = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $actors = db()->query("SELECT l.actor_id, MAX(COALESCE(u.email, l.actor_email)) AS email FROM admin_log l
            LEFT JOIN users u ON u.id = l.actor_id WHERE l.actor_id IS NOT NULL GROUP BY l.actor_id ORDER BY email LIMIT 500")->fetchAll(PDO::FETCH_KEY_PAIR);

        view('admin/activity', [
            'entries' => $entries, 'total' => $total, 'page' => $page, 'pages' => $pages,
            'actors' => $actors, 'groups' => self::LOG_GROUPS,
        ]);
    }

    public function exportActivity()
    {
        [$where, $params] = $this->activityFilter();
        $stmt = db()->prepare("SELECT l.* FROM admin_log l $where ORDER BY l.id DESC LIMIT 200000");
        $stmt->execute($params);
        $tz = date_default_timezone_get();
        $rows = (function () use ($stmt, $tz) {
            while ($e = $stmt->fetch(PDO::FETCH_ASSOC)) {
                yield [
                    iso_date($e['created_at']), admin_log_actor($e), $e['via'], $e['action'], admin_log_label($e['action']),
                    $e['target_type'], $e['target_id'], $e['target_label'], admin_log_detail_text($e['detail']), $e['ip'],
                ];
            }
        })();
        csv_download('activity-' . date('Y-m-d') . '.csv',
            ['Time', 'Who', 'Via', 'Action', 'What', 'Target type', 'Target id', 'Target', 'Details', 'IP'], $rows);
    }

    public function activityRetention()
    {
        $days = (int) ($_POST['admin_log_days'] ?? 365);
        if (!in_array($days, [90, 180, 365, 730, 1825], true)) {
            $days = 365;
        }
        $old = (string) setting('admin_log_days', '365');
        if ($old !== (string) $days) {
            setting_set('admin_log_days', (string) $days);
            admin_log('settings.saved', ['settings', 'activity_log', ''], ['changes' => ['admin_log_days' => [$old, (string) $days]]]);
        }
        redirect_with(url('admin/activity'), 'success', 'Saved. Entries older than ' . $days . ' days are deleted by the cron job.');
    }

    public function stopImpersonating()
    {
        if (isImpersonating() && auth()) {
            admin_log('user.impersonation_ended', ['user', auth()['id'], auth()['email']]);
        }
        stopImpersonating();
        redirect(url('admin/users'));
    }

    public function addProDays($id)
    {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $days = (int) ($_POST['days'] ?? 0);
            $plan_id = !empty($_POST['plan_id']) ? (int)$_POST['plan_id'] : null;
            if ($days <= 0) {
                redirect_with(url('admin/users'), 'error', 'Invalid number of days.');
            }

            $user = User::find($id);
            if (!$user) {
                redirect_with(url('admin/users'), 'error', 'User not found.');
            }

            $now = time();
            $currentExpiry = $user['expires_at'] ? strtotime($user['expires_at']) : 0;

            $newExpiry = date('Y-m-d H:i:s', time() + ($days * 86400));

            $stmt = db()->prepare("UPDATE users SET expires_at = ?, plan_id = ? WHERE id = ?");
            $stmt->execute([$newExpiry, $plan_id, $id]);
            admin_log('user.access_given', ['user', $id, $user['email']], array_filter(['days' => $days, 'plan_id' => $plan_id, 'until' => $newExpiry]));

            redirect_with(url('admin/users'), 'success', 'Updated ' . $user['name'] . ' to ' . $days . ' days of access.');
        }
    }

    public function removePlan($id)
    {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            // All paid access: the plan, its expiry and lifetime extension access (isPro() counts
            // extension = 1, so leaving it set kept lifetime buyers Pro)
            $removed = User::find($id);
            $stmt = db()->prepare("UPDATE users SET plan_id = NULL, expires_at = NULL, extension = 0 WHERE id = ?");
            $stmt->execute([$id]);
            if ($removed) {
                admin_log('user.access_removed', ['user', $id, $removed['email']]);
            }

            $referer = $_SERVER['HTTP_REFERER'] ?? '';
            if (strpos($referer, '/edit/') !== false) {
                redirect_with(url('admin/users/edit/' . $id), 'success', 'User plan and PRO access removed.');
            } else {
                redirect_with(url('admin/users'), 'success', 'User plan and PRO access removed.');
            }
        }
    }

    public function verifyUser($id)
    {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $user = User::find($id);
            if (!$user) {
                redirect_with(url('admin/users'), 'error', 'User not found.');
            }

            $stmt = db()->prepare("UPDATE users SET email_verified_at = CURRENT_TIMESTAMP, verification_token = NULL, verification_otp = NULL WHERE id = ?");
            $stmt->execute([$id]);
            admin_log('user.verified', ['user', $id, $user['email']]);

            redirect_with(url('admin/users'), 'success', $user['name'] . ' has been verified.');
        }
    }

    public function deleteUser($id)
    {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $user = User::find($id);
            if (!$user) {
                redirect_with(url('admin/users'), 'error', 'User not found.');
            }

            // Never allow an admin to delete their own account from the panel.
            if ($user['id'] == auth()['id']) {
                redirect_with(url('admin/users'), 'error', 'You cannot delete your own account.');
            }

            delete_user_account((int) $user['id']);
            admin_log('user.deleted', ['user', $user['id'], $user['email']], ['name' => $user['name'], 'role' => $user['role']]);

            redirect_with(url('admin/users'), 'success', $user['name'] . ' has been deleted.');
        }
    }

    public function payouts()
    {
        if (setting('billing_enabled', '1') !== '1' || setting('affiliate_enabled', '1') !== '1') {
            redirect(url('admin/settings'));
        }
        $db = db();

        // 1. Payout records (for status management), the ones still processing first, 25 a page
        $perPage = 25;
        $totalPayouts = (int) $db->query("SELECT COUNT(*) FROM payouts p JOIN users u ON p.user_id = u.id")->fetchColumn();
        $totalPages = max(1, (int) ceil($totalPayouts / $perPage));
        $page = min($totalPages, max(1, (int) ($_GET['page'] ?? 1)));
        $stmt = $db->prepare("
            SELECT p.*, u.name as user_name, u.email as user_email
            FROM payouts p
            JOIN users u ON p.user_id = u.id
            ORDER BY CASE WHEN p.status = 'processing' THEN 0 ELSE 1 END, p.created_at DESC, p.id DESC
            LIMIT $perPage OFFSET " . (($page - 1) * $perPage));
        $stmt->execute();
        $payouts = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // 2. Every unpaid balance, even below the minimum: one row per affiliate and currency, since each
        // currency is paid on its own
        $stmt = $db->prepare("
            SELECT u.id, u.name, u.email, u.payout_method, u.paypal_email, u.wise_email, u.crypto_wallet_address, u.crypto_network, u.bank_country, u.bank_swift_code, u.bank_name, u.bank_account_number, u.bank_account_holder,
                   UPPER(ae.currency_code) AS currency_code,
                   SUM(ae.commission_amount) as unpaid_balance,
                   COUNT(ae.id) as earnings_count
            FROM users u
            JOIN affiliate_earnings ae ON u.id = ae.affiliate_id
            WHERE ae.payout_id IS NULL
            GROUP BY u.id, UPPER(ae.currency_code)
            HAVING unpaid_balance > 0
            ORDER BY u.name, unpaid_balance DESC
        ");
        $stmt->execute();
        $affiliates = $stmt->fetchAll(PDO::FETCH_ASSOC);

        view('admin/payouts', [
            'payouts' => $payouts,
            'affiliates' => $affiliates,
            'page' => $page,
            'totalPages' => $totalPages,
            'totalPayouts' => $totalPayouts,
        ]);
    }

    public function updatePayout($id)
    {
        if (setting('billing_enabled', '1') !== '1' || setting('affiliate_enabled', '1') !== '1') {
            redirect(url('admin/settings'));
        }
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $status = $_POST['status'] ?? 'processing';
            $notes = $_POST['notes'] ?? '';
            if (!in_array($status, ['processing', 'completed', 'failed'], true)) {
                redirect_with(url('admin/payouts'), 'error', 'Invalid payout status.');
            }
            $db = db();

            // Read the current status first: we must NOT un-link earnings from an already-completed
            // (paid) payout, which would make paid commission payable again → double pay.
            $cur = $db->prepare("SELECT status FROM payouts WHERE id = ?");
            $cur->execute([$id]);
            $prevStatus = $cur->fetchColumn();
            if ($prevStatus === false) {
                redirect_with(url('admin/payouts'), 'error', 'Payout not found.');
            }

            $stmt = $db->prepare("UPDATE payouts SET status = ?, notes = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?");
            $stmt->execute([$status, $notes, $id]);
            if ($prevStatus !== $status) {
                admin_log('payout.updated', ['payout', $id, '#' . $id], ['changes' => ['status' => [$prevStatus, $status]]]);
            }

            // Revert earnings only when FAILING a payout that wasn't already completed, so they reappear
            // in "Unpaid Balances" for a fresh attempt.
            if ($status === 'failed' && $prevStatus !== 'completed') {
                $stmt = $db->prepare("UPDATE affiliate_earnings SET payout_id = NULL WHERE payout_id = ?");
                $stmt->execute([$id]);
            }

            redirect_with(url('admin/payouts'), 'success', 'Payout status updated.');
        }
    }

    public function manualPayout($userId)
    {
        if (setting('billing_enabled', '1') !== '1' || setting('affiliate_enabled', '1') !== '1') {
            redirect(url('admin/settings'));
        }
        $db = db();

        // Serialize against auto-generation (and other manual payouts) with the SAME advisory lock, so the
        // balance we read is the balance we link — no concurrent run can pay the same earnings twice. Wait
        // up to 5s if a run is in progress. All redirects happen AFTER the lock is released.
        try { $locked = (int) $db->query("SELECT GET_LOCK('affiliate_payout_run', 5)")->fetchColumn(); }
        catch (Throwable $e) { $locked = 0; }
        if ($locked !== 1) {
            redirect_with(url('admin/payouts'), 'error', 'A payout run is in progress — please try again in a moment.');
        }

        $result = ['error', 'Could not process the payout.'];
        try {
            // Pays one currency: the one on the row the admin clicked (or the only one with a balance)
            $unpaid = affiliate_totals((int) $userId, 'AND payout_id IS NULL');
            $code = strtoupper(trim((string) ($_POST['currency'] ?? '')));
            if ($code === '' && count($unpaid) === 1) {
                $code = (string) array_key_first($unpaid);
            }
            $amount = (float) ($unpaid[$code] ?? 0);

            if ($code === '' && count($unpaid) > 1) {
                $result = ['error', 'This affiliate has balances in more than one currency. Pay each one from its own row.'];
            } elseif ($amount <= 0) {
                $result = ['error', 'No unpaid balance to process.'];
            } else {
                $stmtUser = $db->prepare("SELECT payout_method, paypal_email, wise_email, crypto_wallet_address, crypto_network, bank_country, bank_swift_code, bank_name, bank_account_number, bank_account_holder FROM users WHERE id = ?");
                $stmtUser->execute([$userId]);
                $ui = $stmtUser->fetch(PDO::FETCH_ASSOC) ?: [];

                // Create the payout AND link its earnings in one transaction (no partial-failure double-pay).
                $db->beginTransaction();
                try {
                    $stmtP = $db->prepare("INSERT INTO payouts (user_id, amount, currency_code, status, payout_method, paypal_email, wise_email, crypto_wallet_address, crypto_network, bank_country, bank_swift_code, bank_name, bank_account_number, bank_account_holder, created_at, updated_at) VALUES (?, ?, ?, 'processing', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)");
                    $stmtP->execute([$userId, $amount, $code, $ui['payout_method'] ?? 'local_bank', $ui['paypal_email'] ?? '', $ui['wise_email'] ?? '', $ui['crypto_wallet_address'] ?? '', $ui['crypto_network'] ?? '', $ui['bank_country'] ?? '', $ui['bank_swift_code'] ?? '', $ui['bank_name'] ?? 'N/A', $ui['bank_account_number'] ?? 'N/A', $ui['bank_account_holder'] ?? 'N/A']);
                    $pId = $db->lastInsertId();
                    $stmtL = $db->prepare("UPDATE affiliate_earnings SET payout_id = ? WHERE affiliate_id = ? AND payout_id IS NULL AND UPPER(currency_code) = ?");
                    $stmtL->execute([$pId, $userId, $code]);
                    $db->commit();
                    $result = ['success', 'Payout record created.'];
                    $payee = User::find($userId);
                    admin_log('payout.created', ['payout', $pId, $payee['email'] ?? '#' . $userId], ['amount' => round($amount, currency_decimals($code)), 'currency' => $code]);
                } catch (Throwable $e) {
                    $db->rollBack();
                    logSystemError('error', 'manualPayout failed for ' . $userId . ': ' . $e->getMessage(), __FILE__, __LINE__, $e->getTraceAsString());
                    $result = ['error', 'Failed to create the payout.'];
                }
            }
        } finally {
            try { $db->query("SELECT RELEASE_LOCK('affiliate_payout_run')"); } catch (Throwable $e) { /* ignore */ }
        }

        redirect_with(url('admin/payouts'), $result[0], $result[1]);
    }

    public function plans()
    {
        if (setting('billing_enabled', '1') !== '1') {
            redirect(url('admin/settings'));
        }
        $stmt = db()->query("SELECT * FROM subscription_plans ORDER BY id ASC");
        $plans = $stmt->fetchAll(PDO::FETCH_ASSOC);

        view('admin/plans/index', [
            'plans' => $plans
        ]);
    }

    public function createPlan()
    {
        if (setting('billing_enabled', '1') !== '1') {
            redirect(url('admin/settings'));
        }
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $name = $_POST['name'] ?? '';
            $amount = $_POST['amount'] ?? 0;
            $normalDiscountType = $_POST['normal_discount_type'] ?? 'none';
            $normalDiscountValue = $_POST['normal_discount_value'] ?? 0;
            $durationDays = $_POST['duration_days'] ?? 30;
            $features = $_POST['features'] ?? '';
            $isActive = isset($_POST['is_active']) ? 1 : 0;
            
            $campaignDiscountType = $_POST['campaign_discount_type'] ?? 'percentage';
            $campaignDiscountValue = $_POST['campaign_discount_value'] ?? 0;
            $paymentLinkUrl = trim($_POST['payment_link_url'] ?? '');
            $stripePromoCode = trim($_POST['stripe_promo_code'] ?? '');
            $recurringTracking = isset($_POST['recurring_tracking']) ? 1 : 0;
            $stripePriceId = trim($_POST['stripe_price_id'] ?? '');
            $trialDays = max(0, min(365, (int) ($_POST['trial_days'] ?? 0)));
            $seats = max(1, min(Teams::MAX_SEATS, (int) ($_POST['seats'] ?? 1)));

            // Per-currency prices: prices[USD]=12.00, prices[MYR]=50.00, ... The legacy `amount`
            // column is kept = the default currency's price (also the fallback when a user's
            // currency has no explicit price).
            [$pricesJson, $amount] = $this->parsePlanPrices($_POST['prices'] ?? [], $amount);

            if (!empty($name)) {
                $stmt = db()->prepare("INSERT INTO subscription_plans (name, amount, prices, normal_discount_type, normal_discount_value, duration_days, features, is_active, campaign_discount_type, campaign_discount_value, payment_link_url, stripe_promo_code, recurring_tracking, stripe_price_id, trial_days, seats) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $stmt->execute([$name, $amount, $pricesJson, $normalDiscountType, $normalDiscountValue, $durationDays, $features, $isActive, $campaignDiscountType, $campaignDiscountValue, $paymentLinkUrl, $stripePromoCode, $recurringTracking, $stripePriceId, $trialDays, $seats]);
                admin_log('plan.created', ['plan', db()->lastInsertId(), $name], array_filter(['prices' => $pricesJson, 'days' => (int) $durationDays, 'trial_days' => $trialDays, 'seats' => $seats > 1 ? $seats : 0]));

                redirect(url('admin/plans'));
            }
        }

        view('admin/plans/create');
    }

    public function editPlan($id)
    {
        if (setting('billing_enabled', '1') !== '1') {
            redirect(url('admin/settings'));
        }
        $stmt = db()->prepare("SELECT * FROM subscription_plans WHERE id = ?");
        $stmt->execute([$id]);
        $plan = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$plan) {
            abort(404, 'Plan not found');
        }

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $name = $_POST['name'] ?? '';
            $amount = $_POST['amount'] ?? 0;
            $normalDiscountType = $_POST['normal_discount_type'] ?? 'none';
            $normalDiscountValue = $_POST['normal_discount_value'] ?? 0;
            $durationDays = $_POST['duration_days'] ?? 30;
            $features = $_POST['features'] ?? '';
            $isActive = isset($_POST['is_active']) ? 1 : 0;
            
            $campaignDiscountType = $_POST['campaign_discount_type'] ?? 'percentage';
            $campaignDiscountValue = $_POST['campaign_discount_value'] ?? 0;
            $paymentLinkUrl = trim($_POST['payment_link_url'] ?? '');
            $stripePromoCode = trim($_POST['stripe_promo_code'] ?? '');
            $recurringTracking = isset($_POST['recurring_tracking']) ? 1 : 0;
            $stripePriceId = trim($_POST['stripe_price_id'] ?? '');
            $trialDays = max(0, min(365, (int) ($_POST['trial_days'] ?? 0)));
            $seats = max(1, min(Teams::MAX_SEATS, (int) ($_POST['seats'] ?? ($plan['seats'] ?? 1))));

            [$pricesJson, $amount] = $this->parsePlanPrices($_POST['prices'] ?? [], $amount);

            if (!empty($name)) {
                $stmt = db()->prepare("UPDATE subscription_plans SET name = ?, amount = ?, prices = ?, normal_discount_type = ?, normal_discount_value = ?, duration_days = ?, features = ?, is_active = ?, campaign_discount_type = ?, campaign_discount_value = ?, payment_link_url = ?, stripe_promo_code = ?, recurring_tracking = ?, stripe_price_id = ?, trial_days = ?, seats = ? WHERE id = ?");
                $stmt->execute([$name, $amount, $pricesJson, $normalDiscountType, $normalDiscountValue, $durationDays, $features, $isActive, $campaignDiscountType, $campaignDiscountValue, $paymentLinkUrl, $stripePromoCode, $recurringTracking, $stripePriceId, $trialDays, $seats, $id]);
                $changes = admin_log_changes($plan, [
                    'name' => $name, 'amount' => $amount, 'prices' => $pricesJson, 'normal_discount_type' => $normalDiscountType,
                    'normal_discount_value' => $normalDiscountValue, 'duration_days' => $durationDays, 'features' => $features,
                    'is_active' => $isActive, 'campaign_discount_type' => $campaignDiscountType, 'campaign_discount_value' => $campaignDiscountValue,
                    'payment_link_url' => $paymentLinkUrl, 'stripe_promo_code' => $stripePromoCode,
                    'recurring_tracking' => $recurringTracking, 'stripe_price_id' => $stripePriceId, 'trial_days' => $trialDays, 'seats' => $seats,
                ]);
                if ($changes) {
                    admin_log('plan.updated', ['plan', $id, $name], ['changes' => $changes]);
                }

                redirect(url('admin/plans'));
            }
        }

        view('admin/plans/edit', [
            'plan' => $plan
        ]);
    }

    // Normalize submitted per-currency prices into [json, defaultAmount].
    // $prices is the POSTed prices[CODE] => value map; $fallbackAmount is used when none are set.
    private function parsePlanPrices($prices, $fallbackAmount = 0)
    {
        $clean = [];
        if (is_array($prices)) {
            foreach ($prices as $code => $val) {
                $code = strtoupper(trim((string) $code));
                if ($code === '' || $val === '' || $val === null) {
                    continue;
                }
                $clean[$code] = round((float) $val, 2);
            }
        }
        $defaultCode = strtoupper(default_currency()['code']);
        if (isset($clean[$defaultCode])) {
            $amount = $clean[$defaultCode];
        } elseif (!empty($clean)) {
            $amount = reset($clean);
        } else {
            $amount = (float) $fallbackAmount;
        }
        return [empty($clean) ? null : json_encode($clean), round((float) $amount, 2)];
    }

    public function deletePlan($id)
    {
        if (setting('billing_enabled', '1') !== '1') {
            redirect(url('admin/settings'));
        }
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $stmt = db()->prepare("SELECT name FROM subscription_plans WHERE id = ?");
            $stmt->execute([$id]);
            $planName = $stmt->fetchColumn();
            $stmt = db()->prepare("DELETE FROM subscription_plans WHERE id = ?");
            $stmt->execute([$id]);
            try {
                db()->prepare("DELETE FROM plan_limit_values WHERE tier = ?")->execute([Limits::planTier((int) $id)]);
            } catch (Throwable $e) {
            }
            if ($planName !== false) {
                admin_log('plan.deleted', ['plan', $id, $planName]);
            }
        }
        redirect(url('admin/plans'));
    }

    public function notifications()
    {
        if (setting('fcm_enabled', '0') !== '1') {
            redirect(url('admin/settings'));
        }

        if (isset($_GET['delete_all'])) {
            db()->query("DELETE FROM notifications");
            db()->query("DELETE FROM notification_reads");
            redirect_with(url('admin/notifications'), 'success', 'All notifications deleted.');
        }

        // Pagination
        $page = (int)($_GET['page'] ?? 1);
        if ($page < 1) $page = 1;
        $limit = 10;
        $offset = ($page - 1) * $limit;

        $db = db();
        $total = $db->query("SELECT COUNT(*) FROM notifications")->fetchColumn();
        $totalPages = ceil($total / $limit);

        $stmt = $db->prepare("SELECT * FROM notifications ORDER BY created_at DESC LIMIT ? OFFSET ?");
        $stmt->bindValue(1, $limit, PDO::PARAM_INT);
        $stmt->bindValue(2, $offset, PDO::PARAM_INT);
        $stmt->execute();
        $notifications = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        $success = flash_take('success');
        $error = flash_take('error');

        view('admin/notifications', compact('notifications', 'success', 'error', 'page', 'totalPages', 'total'));
    }

    public function deleteNotification($id)
    {
        $stmt = db()->prepare("SELECT title FROM notifications WHERE id = ?");
        $stmt->execute([(int) $id]);
        $title = $stmt->fetchColumn();
        if ($title !== false) {
            db()->prepare("DELETE FROM notifications WHERE id = ?")->execute([(int) $id]);
            admin_log('notification.deleted', ['notification', (int) $id, $title]);
        }
        redirect_with(url('admin/notifications'), 'success', 'Notification deleted.');
    }

    public function sendNotification()
    {
        if (setting('fcm_enabled', '0') !== '1') {
            redirect(url('admin/settings'));
        }
        $title = trim($_POST['title'] ?? '');
        $message = trim($_POST['message'] ?? '');
        $link = trim($_POST['link'] ?? '');

        if (empty($title) || empty($message)) {
            redirect_with(url('admin/notifications'), 'error', 'Title and message are required.');
        }

        $targetType = $_POST['target_group'] ?? 'all';

        // Save to DB
        $stmt = db()->prepare("INSERT INTO notifications (title, body, target_type, url) VALUES (?, ?, ?, ?)");
        $stmt->execute([$title, $message, $targetType, $link]);
        admin_log('notification.sent', ['notification', db()->lastInsertId(), $title], ['to' => $targetType]);

        // Send FCM v1
        $jsonPath = setting('fcm_service_account_path');

        if (setting('fcm_enabled', '0') === '1' && !empty($jsonPath)) {
            require_once ROOT_PATH . '/services/FcmService.php';
            
            $db = db();
            $query = "SELECT pt.token FROM push_tokens pt JOIN users u ON pt.user_id = u.id";
            $where = [];
            $params = [];

            if ($targetType === 'pro') {
                $where[] = "u.expires_at IS NOT NULL AND u.expires_at > CURRENT_TIMESTAMP";
            } elseif ($targetType === 'free') {
                $where[] = "(u.expires_at IS NULL OR u.expires_at <= CURRENT_TIMESTAMP)";
            }

            if (!empty($where)) {
                $query .= " WHERE " . implode(" AND ", $where);
            }

            $tokens = $db->prepare($query);
            $tokens->execute($params);
            $tokens = $tokens->fetchAll(PDO::FETCH_COLUMN);
            if (!empty($tokens)) {
                $fcm = new FcmService(ROOT_PATH . '/' . $jsonPath);
                $results = $fcm->send($tokens, $title, $message, $link);
                
                // Cleanup stale tokens
                if (is_array($results)) {
                    $toDelete = [];
                    foreach ($results as $token => $res) {
                        if (isset($res['error']['details'])) {
                            foreach ($res['error']['details'] as $detail) {
                                if (isset($detail['errorCode']) && ($detail['errorCode'] === 'UNREGISTERED' || $detail['errorCode'] === 'INVALID_ARGUMENT')) {
                                    $toDelete[] = $token;
                                    break;
                                }
                            }
                        }
                    }
                    
                    if (!empty($toDelete)) {
                        $placeholders = implode(',', array_fill(0, count($toDelete), '?'));
                        $stmt = db()->prepare("DELETE FROM push_tokens WHERE token IN ($placeholders)");
                        $stmt->execute($toDelete);
                    }
                }
            }
        }

        redirect_with(url('admin/notifications'), 'success', 'Notification sent successfully.');
    }
    public function errors()
    {
        $dbFile = ROOT_PATH . '/database/system_errors.sqlite';
        $errors = [];
        $total = 0;
        $page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
        $limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 50;
        $offset = ($page - 1) * $limit;

        if (file_exists($dbFile)) {
            $db = new PDO("sqlite:" . $dbFile);
            $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

            $stmt = $db->prepare("SELECT * FROM system_errors ORDER BY created_at DESC LIMIT :limit OFFSET :offset");
            $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
            $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
            $stmt->execute();
            $errors = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $total = $db->query("SELECT COUNT(*) FROM system_errors")->fetchColumn();
        }

        $totalPages = ceil($total / $limit);
        
        // Ensure current page is within bounds
        if ($page > $totalPages && $totalPages > 0) {
            redirect(url('admin/errors?page=' . $totalPages));
        }

        view('admin/errors', compact('errors', 'page', 'totalPages', 'total', 'limit'));
    }

    public function clearErrors()
    {
        $dbFile = ROOT_PATH . '/database/system_errors.sqlite';
        if (file_exists($dbFile)) {
            $db = new PDO("sqlite:" . $dbFile);
            $db->exec("DELETE FROM system_errors");
            // Optional: vacuum to shrink file size
            $db->exec("VACUUM");
        }
        admin_log('errors.cleared');
        redirect_with(url('admin/errors'), 'success', 'Error logs cleared successfully.');
    }

    public function toggleDebugMode()
    {
        $file = ROOT_PATH . '/database/debug_mode.on';
        if (file_exists($file)) {
            unlink($file);
            $msg = "Debug mode is off. Errors are hidden from users again.";
        } else {
            file_put_contents($file, '1');
            $msg = "Debug mode is on. Errors now show on screen.";
        }
        admin_log(file_exists($file) ? 'debug.on' : 'debug.off');
        redirect_with(url('admin/errors'), 'success', $msg);
    }

    public function cronLogs()
    {
        $logs = [];
        $total = 0;
        $page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
        $limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 50;
        $offset = ($page - 1) * $limit;

        try {
            $db = db();
            // Use MySQL specific limit/offset syntax (which PDO handles with bindValue)
            $stmt = $db->prepare("SELECT * FROM cron_logs ORDER BY created_at DESC LIMIT :limit OFFSET :offset");
            $stmt->bindValue(':limit', (int)$limit, PDO::PARAM_INT);
            $stmt->bindValue(':offset', (int)$offset, PDO::PARAM_INT);
            $stmt->execute();
            $logs = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $total = $db->query("SELECT COUNT(*) FROM cron_logs")->fetchColumn();
        } catch (Exception $e) {
            // Table might not exist yet or connection error
        }

        $totalPages = ceil($total / $limit);
        
        if ($page > $totalPages && $totalPages > 0) {
            redirect(url('admin/cron-logs?page=' . $totalPages . '&limit=' . $limit));
        }

        view('admin/cron-logs', compact('logs', 'page', 'totalPages', 'total', 'limit'));
    }

    public function clearCronLogs()
    {
        try {
            $db = db();
            $db->exec("TRUNCATE TABLE cron_logs");
        } catch (Exception $e) {}
        admin_log('cron_logs.cleared');

        redirect_with(url('admin/cron-logs'), 'success', 'Cron logs cleared successfully.');
    }

    public function previewPage($slug)
    {
        $allowed = ['403', '404', '419', '500', 'maintenance'];
        if (!in_array($slug, $allowed)) {
            abort(404);
        }
        view('home/' . $slug, ['isPreview' => true]);
    }
}
