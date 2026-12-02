<?php

// ── Single consolidated schema migration ──────────────────────────────────────
// All historical migrations (the old 001–013) are folded into this one file so a
// fresh `php migrate` builds the complete, final schema in one shot. Tables use
// CREATE TABLE IF NOT EXISTS, so this also stays safe to re-run.
//
// Settings are NOT seeded here on purpose — `setting($key, $default)` self-heals
// (it inserts a missing key with its default on first access), and `php seed`
// loads the demo/admin data. Only the email templates (functional content the app
// needs to send mail before seeding) are seeded below, each guarded by slug.

return new class {
    public function up($pdo)
    {
        $tables = [
            "users" => "CREATE TABLE IF NOT EXISTS users (
                id INT AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(100),
                email VARCHAR(100) UNIQUE,
                phone VARCHAR(20) UNIQUE NULL,
                password VARCHAR(255),
                role VARCHAR(50) DEFAULT 'User',
                email_verified_at DATETIME NULL,
                verification_token VARCHAR(255) NULL,
                verification_otp VARCHAR(6) NULL,
                affiliate_tag VARCHAR(50) UNIQUE NULL,
                affiliate_id INT NULL,
                remember_token VARCHAR(255) NULL,
                last_login_at DATETIME NULL,
                reset_token VARCHAR(255) NULL,
                reset_expires DATETIME NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                expires_at DATETIME NULL,
                currency_code VARCHAR(10) NULL,
                currency_symbol VARCHAR(10) NULL,
                currency_position VARCHAR(10) NULL,
                plan_id INT NULL,
                customer_value DECIMAL(10, 2) DEFAULT 0.00,
                bank_name VARCHAR(255) NULL,
                bank_account_number VARCHAR(255) NULL,
                bank_account_holder VARCHAR(255) NULL,
                payout_method VARCHAR(50) DEFAULT 'local_bank',
                bank_country VARCHAR(100) NULL,
                bank_swift_code VARCHAR(100) NULL,
                paypal_email VARCHAR(255) NULL,
                wise_email VARCHAR(255) NULL,
                crypto_wallet_address VARCHAR(255) NULL,
                crypto_network VARCHAR(50) NULL,
                expiry_notice_sent_at TIMESTAMP NULL DEFAULT NULL,
                expired_notice_sent_at TIMESTAMP NULL DEFAULT NULL,
                extension TINYINT(1) DEFAULT 0,
                license_key VARCHAR(50) NULL,
                stripe_customer_id VARCHAR(100) NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;",

            "settings" => "CREATE TABLE IF NOT EXISTS settings (
                id INT AUTO_INCREMENT PRIMARY KEY,
                `key` VARCHAR(100) UNIQUE NOT NULL,
                `value` TEXT NOT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;",

            "subscription_plans" => "CREATE TABLE IF NOT EXISTS subscription_plans (
                id INT AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(255) NOT NULL,
                amount DECIMAL(10, 2) NOT NULL,
                prices TEXT NULL,
                duration_days INT NOT NULL,
                normal_discount_type VARCHAR(20) DEFAULT 'none',
                normal_discount_value DECIMAL(10, 2) DEFAULT 0,
                campaign_discount_type VARCHAR(20) DEFAULT 'percentage',
                campaign_discount_value DECIMAL(10, 2) DEFAULT 0,
                features TEXT NULL,
                payment_link_url VARCHAR(500) NULL,
                stripe_price_id VARCHAR(100) NULL,
                stripe_promo_code VARCHAR(100) NULL,
                recurring_tracking TINYINT(1) DEFAULT 0,
                is_active TINYINT(1) DEFAULT 1,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;",

            "subscriptions" => "CREATE TABLE IF NOT EXISTS subscriptions (
                id INT AUTO_INCREMENT PRIMARY KEY,
                user_id INT NOT NULL,
                plan_id INT NULL,
                plan_name VARCHAR(100) DEFAULT 'Pro Plan',
                amount DECIMAL(10,2) DEFAULT 99.00,
                currency_code VARCHAR(10) NULL,
                duration_days INT DEFAULT 0,
                status VARCHAR(50) DEFAULT 'pending',
                status_description VARCHAR(255) NULL,
                meta TEXT NULL,
                order_number VARCHAR(100) UNIQUE,
                payment_id VARCHAR(100) NULL,
                stripe_subscription_id VARCHAR(100) NULL,
                stripe_invoice_id VARCHAR(100) NULL,
                expires_at DATETIME NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY uniq_stripe_invoice (stripe_invoice_id),
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;",

            "affiliate_earnings" => "CREATE TABLE IF NOT EXISTS affiliate_earnings (
                id INT AUTO_INCREMENT PRIMARY KEY,
                affiliate_id INT NOT NULL,
                referred_user_id INT NOT NULL,
                transaction_amount DECIMAL(10,2) NOT NULL,
                commission_rate DECIMAL(5,2) NOT NULL,
                commission_amount DECIMAL(10,2) NOT NULL,
                payout_id INT NULL,
                source_invoice_id VARCHAR(100) NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_source_invoice (source_invoice_id),
                FOREIGN KEY (affiliate_id) REFERENCES users(id) ON DELETE CASCADE,
                FOREIGN KEY (referred_user_id) REFERENCES users(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;",

            "payouts" => "CREATE TABLE IF NOT EXISTS payouts (
                id INT AUTO_INCREMENT PRIMARY KEY,
                user_id INT NOT NULL,
                amount DECIMAL(10,2) NOT NULL,
                status VARCHAR(50) DEFAULT 'processing',
                payout_method VARCHAR(50) DEFAULT 'local_bank',
                bank_name VARCHAR(100) NULL,
                bank_account_number VARCHAR(100) NULL,
                bank_account_holder VARCHAR(100) NULL,
                bank_country VARCHAR(100) NULL,
                bank_swift_code VARCHAR(100) NULL,
                paypal_email VARCHAR(255) NULL,
                wise_email VARCHAR(255) NULL,
                crypto_wallet_address VARCHAR(255) NULL,
                crypto_network VARCHAR(50) NULL,
                notes TEXT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;",

            "traffic_logs" => "CREATE TABLE IF NOT EXISTS traffic_logs (
                id INT AUTO_INCREMENT PRIMARY KEY,
                path VARCHAR(255) NOT NULL,
                ip VARCHAR(45) NOT NULL,
                user_agent TEXT NULL,
                referrer TEXT NULL,
                country VARCHAR(100) DEFAULT 'Unknown',
                language VARCHAR(50) DEFAULT 'Unknown',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;",

            "support_tickets" => "CREATE TABLE IF NOT EXISTS support_tickets (
                id INT AUTO_INCREMENT PRIMARY KEY,
                user_id INT NULL,
                name VARCHAR(255) NOT NULL,
                email VARCHAR(255) NOT NULL,
                subject VARCHAR(255) NOT NULL,
                message TEXT NOT NULL,
                status VARCHAR(50) DEFAULT 'open',
                replies LONGTEXT NULL,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;",

            "email_templates" => "CREATE TABLE IF NOT EXISTS email_templates (
                id INT AUTO_INCREMENT PRIMARY KEY,
                slug VARCHAR(100) UNIQUE NOT NULL,
                subject VARCHAR(255) NOT NULL,
                body TEXT NOT NULL,
                description VARCHAR(255),
                placeholders VARCHAR(255),
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            );",

            "email_logs" => "CREATE TABLE IF NOT EXISTS email_logs (
                id INT AUTO_INCREMENT PRIMARY KEY,
                recipient VARCHAR(255) NOT NULL,
                subject VARCHAR(255) NOT NULL,
                template_slug VARCHAR(100),
                status ENUM('success', 'failed') DEFAULT 'success',
                error_message TEXT,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            );",

            "cron_logs" => "CREATE TABLE IF NOT EXISTS cron_logs (
                id INT AUTO_INCREMENT PRIMARY KEY,
                status VARCHAR(20) DEFAULT NULL,
                message TEXT DEFAULT NULL,
                execution_time VARCHAR(50) DEFAULT NULL,
                ip_address VARCHAR(50) DEFAULT NULL,
                user_agent TEXT DEFAULT NULL,
                location VARCHAR(100) DEFAULT NULL,
                job_name VARCHAR(100) DEFAULT NULL,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;",

            "notifications" => "CREATE TABLE IF NOT EXISTS notifications (
                id INT AUTO_INCREMENT PRIMARY KEY,
                user_id INT DEFAULT NULL,
                target_type ENUM('all','free','pro','specific') DEFAULT 'all',
                title VARCHAR(255) NOT NULL,
                body TEXT NOT NULL,
                url VARCHAR(255) DEFAULT '/dashboard',
                is_read TINYINT(1) DEFAULT 0,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;",

            "notification_reads" => "CREATE TABLE IF NOT EXISTS notification_reads (
                user_id INT NOT NULL,
                notification_id INT NOT NULL,
                read_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (user_id, notification_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;",

            "push_tokens" => "CREATE TABLE IF NOT EXISTS push_tokens (
                id INT AUTO_INCREMENT PRIMARY KEY,
                user_id INT DEFAULT NULL,
                token TEXT NOT NULL,
                last_used_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;",

            // ── Store: products, license-key stock, guest orders, CMS pages ──
            "products" => "CREATE TABLE IF NOT EXISTS products (
                id INT AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(255) NOT NULL,
                slug VARCHAR(255) UNIQUE NOT NULL,
                description TEXT NULL,
                image_path VARCHAR(255) NULL,
                amount DECIMAL(10,2) NOT NULL DEFAULT 0,
                prices TEXT NULL,
                is_active TINYINT(1) DEFAULT 1,
                requires_shipping TINYINT(1) DEFAULT 0,
                taxable TINYINT(1) DEFAULT 1,
                gateways VARCHAR(255) NULL,
                delivery_type VARCHAR(20) DEFAULT 'none',
                delivery_content TEXT NULL,
                custom_fields TEXT NULL,
                seo_title VARCHAR(255) NULL,
                seo_description VARCHAR(500) NULL,
                og_image VARCHAR(255) NULL,
                meta_pixel_id VARCHAR(100) NULL,
                meta_capi_token TEXT NULL,
                tiktok_pixel_id VARCHAR(100) NULL,
                tiktok_capi_token TEXT NULL,
                sort INT DEFAULT 0,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;",

            "product_keys" => "CREATE TABLE IF NOT EXISTS product_keys (
                id INT AUTO_INCREMENT PRIMARY KEY,
                product_id INT NOT NULL,
                key_value TEXT NOT NULL,
                order_id INT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_pk_product (product_id),
                INDEX idx_pk_order (order_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;",

            "orders" => "CREATE TABLE IF NOT EXISTS orders (
                id INT AUTO_INCREMENT PRIMARY KEY,
                order_number VARCHAR(100) UNIQUE NOT NULL,
                token VARCHAR(64) NOT NULL,
                product_id INT NULL,
                product_name VARCHAR(255) NULL,
                buyer_name VARCHAR(255) NULL,
                buyer_email VARCHAR(255) NULL,
                buyer_phone VARCHAR(50) NULL,
                currency_code VARCHAR(10) NULL,
                subtotal DECIMAL(10,2) DEFAULT 0,
                tax_amount DECIMAL(10,2) DEFAULT 0,
                shipping_amount DECIMAL(10,2) DEFAULT 0,
                fee_amount DECIMAL(10,2) DEFAULT 0,
                total DECIMAL(10,2) DEFAULT 0,
                gateway VARCHAR(50) NULL,
                status VARCHAR(50) DEFAULT 'pending',
                status_description VARCHAR(255) NULL,
                payment_id VARCHAR(100) NULL,
                user_id INT NULL,
                page_id INT NULL,
                shipping TEXT NULL,
                custom_fields TEXT NULL,
                delivered TEXT NULL,
                items LONGTEXT NULL,
                meta TEXT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                INDEX idx_orders_token (token),
                INDEX idx_orders_status (status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;",

            "custom_pages" => "CREATE TABLE IF NOT EXISTS custom_pages (
                id INT AUTO_INCREMENT PRIMARY KEY,
                slug VARCHAR(255) UNIQUE NOT NULL,
                title VARCHAR(255) NOT NULL,
                content LONGTEXT NULL,
                is_active TINYINT(1) DEFAULT 1,
                product_id INT NULL,
                product_ids TEXT NULL,
                gateways VARCHAR(255) NULL,
                custom_fields TEXT NULL,
                checkout_heading VARCHAR(255) NULL,
                checkout_items LONGTEXT NULL,
                full_canvas TINYINT(1) NOT NULL DEFAULT 0,
                seo_title VARCHAR(255) NULL,
                seo_description VARCHAR(500) NULL,
                og_image VARCHAR(255) NULL,
                meta_pixel_id VARCHAR(100) NULL,
                meta_capi_token TEXT NULL,
                tiktok_pixel_id VARCHAR(100) NULL,
                tiktok_capi_token TEXT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;",
        ];

        foreach ($tables as $sql) {
            $pdo->exec($sql);
        }

        $this->seedEmailTemplates($pdo);
    }

    public function down($pdo)
    {
        $tables = [
            'product_keys', 'orders', 'products', 'custom_pages',
            'push_tokens', 'notification_reads', 'notifications', 'cron_logs',
            'email_logs', 'email_templates',
            'support_tickets', 'traffic_logs', 'payouts',
            'affiliate_earnings', 'subscriptions', 'subscription_plans', 'settings', 'users',
        ];
        foreach ($tables as $table) {
            $pdo->exec("DROP TABLE IF EXISTS `$table`");
        }
    }

    // Seed the default email templates. Each is inserted only if its slug is absent,
    // so this is idempotent and won't clash with the data seeder's INSERT IGNORE copy.
    private function seedEmailTemplates($pdo)
    {
        $wrapper_start = "<!DOCTYPE html>
<html>
<head>
    <style>
        body { font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; line-height: 1.6; color: #374151; margin: 0; padding: 0; }
        .wrapper { background-color: #f3f4f6; padding: 40px 20px; }
        .container { max-width: 600px; margin: 0 auto; background: #ffffff; border-radius: 12px; overflow: hidden; box-shadow: 0 10px 15px -3px rgba(0,0,0,0.1); }
        .header { background: #2563eb; padding: 30px; text-align: center; color: #ffffff; }
        .content { padding: 40px; }
        .footer { padding: 20px; text-align: center; color: #9ca3af; font-size: 12px; }
        .btn { display: inline-block; padding: 12px 24px; background: #2563eb; color: #ffffff !important; text-decoration: none; border-radius: 6px; font-weight: 700; margin-top: 20px; }
        .otp-box { background: #f3f4f6; border: 1px dashed #cbd5e1; border-radius: 8px; padding: 15px; font-size: 24px; font-weight: 800; letter-spacing: 4px; text-align: center; color: #1e3a8a; margin: 20px 0; }
    </style>
</head>
<body>
    <div class='wrapper'>
        <div class='container'>
            <div class='header'>
                <h1 style='margin:0; font-size: 24px; color:#ffffff;'>{{app_name}}</h1>
            </div>
            <div class='content'>";

        $wrapper_end = "</div>
            <div class='footer'>
                &copy; " . date('Y') . " {{app_name}}. All rights reserved.
            </div>
        </div>
    </div>
</body>
</html>";

        $templates = [
            [
                'slug' => 'email_verification',
                'subject' => 'Verify Your Email Address',
                'body' => $wrapper_start . "<h2>Welcome, {{name}}!</h2>
                <p>Thanks for joining us. We're excited to have you on board! Before we get started, please verify your email address.</p>

                <p style='margin-bottom: 5px;'><strong>Your 6-Digit Verification Code:</strong></p>
                <div class='otp-box'>{{otp}}</div>
                <p style='font-size: 13px; color: #64748b;'>Enter this code in your browser, or click the button below to verify automatically:</p>

                <div style='text-align: center;'>
                    <a href='{{verify_url}}' class='btn'>Verify Email Address</a>
                </div>
                <p style='margin-top: 30px;'>If you did not create an account, no further action is required.</p>" . $wrapper_end,
                'description' => 'Sent to new users to verify their email address.',
                'placeholders' => 'name, app_name, verify_url, otp'
            ],
            [
                'slug' => 'forgot_password',
                'subject' => 'Reset Password Notification',
                'body' => $wrapper_start . "<h2>Reset Your Password</h2>
                <p>Hello {{name}}, you are receiving this email because we received a password reset request for your account.</p>
                <div style='text-align: center;'>
                    <a href='{{reset_url}}' class='btn'>Reset Password</a>
                </div>
                <p style='margin-top: 30px;'>This password reset link will expire in 60 minutes. If you did not request a password reset, no further action is required.</p>" . $wrapper_end,
                'description' => 'Sent when a user requests a password reset.',
                'placeholders' => 'name, reset_url'
            ],
            [
                'slug' => 'plan_expiry_warning',
                'subject' => 'Your subscription is expiring soon',
                'body' => $wrapper_start . "<h2>Subscription Expiring Soon</h2>
                <p>Hello {{name}}, this is a friendly reminder that your <strong>{{plan_name}}</strong> plan will expire in 3 days.</p>
                <p>To ensure uninterrupted service and keep your features active, please renew your subscription via the billing portal below:</p>
                <div style='text-align: center;'>
                    <a href='{{billing_url}}' class='btn'>Renew Subscription</a>
                </div>
                <p style='margin-top: 30px;'>If you have already renewed, please ignore this email.</p>" . $wrapper_end,
                'description' => 'Sent 3 days before a subscription expires.',
                'placeholders' => 'name, plan_name, app_name, billing_url'
            ],
            [
                'slug' => 'plan_expired',
                'subject' => 'Your subscription has expired',
                'body' => $wrapper_start . "<h2>Your Subscription Has Expired</h2>
                <p>Hello {{name}}, your <strong>{{plan_name}}</strong> plan has officially expired.</p>
                <p>Your account features have been limited. You can restore your access at any time by choosing a new plan in your dashboard:</p>
                <div style='text-align: center;'>
                    <a href='{{billing_url}}' class='btn'>View Plans & Pricing</a>
                </div>" . $wrapper_end,
                'description' => 'Sent immediately when a subscription expires.',
                'placeholders' => 'name, plan_name, app_name, billing_url'
            ],
            [
                'slug' => 'order_confirmation',
                'subject' => 'Your order {{order_number}}',
                'body' => "<div style=\"font-family:Arial,sans-serif;max-width:560px;margin:0 auto;color:#1f2937;\">
                <h2 style=\"color:#111827;\">Thank you for your order, {{name}}!</h2>
                <p>Your payment was received. Here are your order details:</p>
                <table style=\"width:100%;border-collapse:collapse;font-size:14px;\">
                    <tr><td style=\"padding:6px 0;color:#6b7280;\">Order</td><td style=\"padding:6px 0;text-align:right;font-weight:600;\">{{order_number}}</td></tr>
                    <tr><td style=\"padding:6px 0;color:#6b7280;\">Item</td><td style=\"padding:6px 0;text-align:right;\">{{product_name}}</td></tr>
                    <tr><td style=\"padding:6px 0;color:#6b7280;\">Total</td><td style=\"padding:6px 0;text-align:right;font-weight:700;\">{{total}}</td></tr>
                </table>
                {{delivery}}
                <p style=\"margin-top:20px;\"><a href=\"{{order_url}}\" style=\"background:#2563eb;color:#fff;padding:10px 18px;border-radius:8px;text-decoration:none;\">View your order</a></p>
                <p style=\"color:#9ca3af;font-size:12px;margin-top:24px;\">{{app_name}}</p>
            </div>",
                'description' => 'Sent to the buyer after a successful store purchase (includes download link / license key).',
                'placeholders' => 'name, order_number, product_name, total, delivery, order_url, app_name'
            ],
        ];

        $exists = $pdo->prepare("SELECT COUNT(*) FROM email_templates WHERE slug = ?");
        $insert = $pdo->prepare("INSERT INTO email_templates (slug, subject, body, description, placeholders) VALUES (?, ?, ?, ?, ?)");
        foreach ($templates as $t) {
            $exists->execute([$t['slug']]);
            if ((int) $exists->fetchColumn() === 0) {
                $insert->execute([$t['slug'], $t['subject'], $t['body'], $t['description'], $t['placeholders']]);
            }
        }
    }
};
