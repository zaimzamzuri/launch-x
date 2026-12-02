<?php
// 1.2.0: discount codes, free trials and failed renewals.
// - coupons and coupon_redemptions. A plan payment or store order remembers the code it used and
//   what the code took off, so the record still reads right after the code is changed or deleted.
// - subscription_plans.trial_days, and users.trial_used_at (one free trial per member).
// - users.grace_from: the date paid access really ended, while Stripe retries a failed renewal and
//   the member keeps access for the grace period. users.payment_failed_at: when the last renewal
//   failed. users.auto_renew: their Stripe subscription renews by itself (no "renew now" emails).
// - subscriptions and orders .stripe_payment_intent, to find a one-time Stripe payment that's refunded.
// - The emails payment_failed, payment_retry_reminder and trial_ending.
return new class {
    private function columns($pdo, string $table, array $defs): void
    {
        $have = $pdo->query("SHOW COLUMNS FROM `$table`")->fetchAll(PDO::FETCH_COLUMN);
        foreach ($defs as $name => $def) {
            if (!in_array($name, $have, true)) {
                $pdo->exec("ALTER TABLE `$table` ADD COLUMN `$name` $def");
            }
        }
    }

    private function index($pdo, string $table, string $name, string $cols): void
    {
        $s = $pdo->prepare("SHOW INDEX FROM `$table` WHERE Key_name = ?");
        $s->execute([$name]);
        if (!$s->fetch()) {
            $pdo->exec("ALTER TABLE `$table` ADD INDEX `$name` ($cols)");
        }
    }

    public function up($pdo) {
        $pdo->exec("CREATE TABLE IF NOT EXISTS coupons (
            id INT AUTO_INCREMENT PRIMARY KEY,
            code VARCHAR(40) NOT NULL,
            note VARCHAR(190) NULL,
            kind VARCHAR(10) NOT NULL DEFAULT 'percent',
            percent DECIMAL(5,2) NULL,
            amounts TEXT NULL,
            applies_to VARCHAR(10) NOT NULL DEFAULT 'all',
            plan_ids TEXT NULL,
            product_ids TEXT NULL,
            starts_at DATETIME NULL,
            ends_at DATETIME NULL,
            max_uses INT NULL,
            max_per_user INT NULL,
            first_purchase TINYINT(1) NOT NULL DEFAULT 0,
            on_stripe_links TINYINT(1) NOT NULL DEFAULT 0,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            times_used INT NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY coupons_code (code)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

        $pdo->exec("CREATE TABLE IF NOT EXISTS coupon_redemptions (
            id INT AUTO_INCREMENT PRIMARY KEY,
            coupon_id INT NOT NULL,
            kind VARCHAR(10) NOT NULL,
            order_number VARCHAR(64) NOT NULL,
            user_id INT NULL,
            email VARCHAR(190) NULL,
            amount_off DECIMAL(15,3) NOT NULL DEFAULT 0,
            currency_code VARCHAR(10) NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY redemption_order (kind, order_number),
            INDEX (coupon_id, created_at),
            INDEX (user_id),
            INDEX (email)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

        $money = [
            'coupon_id' => 'INT NULL',
            'coupon_code' => 'VARCHAR(40) NULL',
            'discount_amount' => 'DECIMAL(15,3) NULL',
            'stripe_payment_intent' => 'VARCHAR(64) NULL',
        ];
        $this->columns($pdo, 'subscriptions', $money);
        $this->columns($pdo, 'orders', $money);
        $this->index($pdo, 'subscriptions', 'subscriptions_payment_intent', 'stripe_payment_intent');
        $this->index($pdo, 'orders', 'orders_payment_intent', 'stripe_payment_intent');

        $this->columns($pdo, 'subscription_plans', ['trial_days' => 'INT NOT NULL DEFAULT 0']);
        $this->columns($pdo, 'users', [
            'trial_used_at' => 'DATETIME NULL',
            'grace_from' => 'DATETIME NULL',
            'payment_failed_at' => 'DATETIME NULL',
            'auto_renew' => 'TINYINT(1) NOT NULL DEFAULT 0',
        ]);

        // Members paying now through a Stripe subscription renew by themselves
        $pdo->exec("UPDATE users u SET u.auto_renew = 1 WHERE u.expires_at > NOW() AND EXISTS (
            SELECT 1 FROM subscriptions s WHERE s.user_id = u.id AND s.status = 'paid' AND s.stripe_subscription_id IS NOT NULL
            AND s.id = (SELECT MAX(s2.id) FROM subscriptions s2 WHERE s2.user_id = u.id AND s2.status = 'paid'))");

        $start = "<!DOCTYPE html>
<html>
<head>
    <style>
        body { font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; line-height: 1.6; color: #374151; margin: 0; padding: 0; }
        .wrapper { background-color: #f3f4f6; padding: 40px 20px; }
        .container { max-width: 600px; margin: 0 auto; background: #ffffff; border-radius: 12px; overflow: hidden; box-shadow: 0 10px 15px -3px rgba(0,0,0,0.1); }
        .header { background: #2563eb; padding: 30px; text-align: center; color: #ffffff; }
        .content { padding: 40px; }
        .footer { padding: 20px; text-align: center; color: #6b7280; font-size: 12px; }
        .btn { display: inline-block; padding: 12px 24px; background: #2563eb; color: #ffffff !important; text-decoration: none; border-radius: 6px; font-weight: 700; margin-top: 20px; }
    </style>
</head>
<body>
    <div class='wrapper'>
        <div class='container'>
            <div class='header'>
                <h1 style='margin:0; font-size: 24px; color:#ffffff;'>{{app_name}}</h1>
            </div>
            <div class='content'>";
        $end = "</div>
            <div class='footer'>{{app_name}}</div>
        </div>
    </div>
</body>
</html>";
        $templates = [
            [
                'payment_failed',
                "We couldn't take your payment for {{plan_name}}",
                $start . "<h2>Your payment didn't go through</h2>
                <p>Hello {{name}}, we tried to take {{amount}} for your <strong>{{plan_name}}</strong> plan, but the payment didn't go through.</p>
                <p>We'll try again over the next few days. Your access stays on until <strong>{{access_until}}</strong>. To keep it after that, please pay now or update your card:</p>
                <div style='text-align: center;'>
                    <a href='{{pay_url}}' class='btn'>Pay now</a>
                </div>
                <p style='margin-top: 30px;'>If you've already updated your card, you can ignore this email.</p>" . $end,
                'Sent when a Stripe renewal fails. The member keeps access through the grace period (Settings > Pricing).',
                'name, plan_name, amount, access_until, pay_url, app_name',
            ],
            [
                'payment_retry_reminder',
                'Your access ends on {{access_until}}',
                $start . "<h2>We still couldn't take your payment</h2>
                <p>Hello {{name}}, the payment for your <strong>{{plan_name}}</strong> plan still hasn't gone through.</p>
                <p>Your access ends on <strong>{{access_until}}</strong> unless it does. Please pay now or update your card:</p>
                <div style='text-align: center;'>
                    <a href='{{pay_url}}' class='btn'>Pay now</a>
                </div>" . $end,
                'Sent a few days before the grace period after a failed renewal ends.',
                'name, plan_name, access_until, pay_url, app_name',
            ],
            [
                'trial_ending',
                'Your free trial ends in {{days_left}} days',
                $start . "<h2>Your free trial ends soon</h2>
                <p>Hello {{name}}, your free trial of <strong>{{plan_name}}</strong> ends on <strong>{{access_until}}</strong>.</p>
                <p>To keep your access, choose a plan before then:</p>
                <div style='text-align: center;'>
                    <a href='{{billing_url}}' class='btn'>Choose a plan</a>
                </div>" . $end,
                'Sent a few days before a free trial ends.',
                'name, plan_name, days_left, access_until, billing_url, app_name',
            ],
        ];
        $exists = $pdo->prepare("SELECT COUNT(*) FROM email_templates WHERE slug = ?");
        $insert = $pdo->prepare("INSERT INTO email_templates (slug, subject, body, description, placeholders) VALUES (?, ?, ?, ?, ?)");
        foreach ($templates as $t) {
            $exists->execute([$t[0]]);
            if ((int) $exists->fetchColumn() === 0) {
                $insert->execute($t);
            }
        }
    }

    public function down($pdo) {
        $pdo->exec("DROP TABLE IF EXISTS coupon_redemptions");
        $pdo->exec("DROP TABLE IF EXISTS coupons");
        foreach (['subscriptions', 'orders'] as $t) {
            $pdo->exec("ALTER TABLE `$t` DROP COLUMN coupon_id, DROP COLUMN coupon_code, DROP COLUMN discount_amount, DROP COLUMN stripe_payment_intent");
        }
        $pdo->exec("ALTER TABLE subscription_plans DROP COLUMN trial_days");
        $pdo->exec("ALTER TABLE users DROP COLUMN trial_used_at, DROP COLUMN grace_from, DROP COLUMN payment_failed_at, DROP COLUMN auto_renew");
        $pdo->exec("DELETE FROM email_templates WHERE slug IN ('payment_failed', 'payment_retry_reminder', 'trial_ending')");
    }
};
