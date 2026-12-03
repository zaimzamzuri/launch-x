<?php
// 1.6.0: plan limits and usage (services/Limits.php).
// - plan_limits: the limits the admin lists, each with the key code uses and a kind: monthly (starts
//   again each month), total (counted up and down by code) or switch (on or off).
// - plan_limit_values: a value per column: 'free' (no plan), 'paid' (access without a plan) and
//   'p<plan id>'. No row, or NULL, is no limit.
// - usage_counters: each member's count per key and period ('2026-12' for a monthly limit, 'all'
//   for the rest). notified_at: when they were told they reached the limit in that period.
// - the "usage_limit_reached" email, with a Malay copy.
return new class {
    public function up($pdo) {
        $pdo->exec("CREATE TABLE IF NOT EXISTS plan_limits (
            id INT AUTO_INCREMENT PRIMARY KEY,
            `key` VARCHAR(40) NOT NULL,
            label VARCHAR(100) NOT NULL,
            kind VARCHAR(10) NOT NULL DEFAULT 'monthly',
            on_cards TINYINT(1) NOT NULL DEFAULT 1,
            sort INT NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY plan_limits_key (`key`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $pdo->exec("CREATE TABLE IF NOT EXISTS plan_limit_values (
            limit_id INT NOT NULL,
            tier VARCHAR(20) NOT NULL,
            value BIGINT NULL,
            PRIMARY KEY (limit_id, tier),
            CONSTRAINT fk_plan_limit_values FOREIGN KEY (limit_id) REFERENCES plan_limits(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $pdo->exec("CREATE TABLE IF NOT EXISTS usage_counters (
            user_id INT NOT NULL,
            limit_key VARCHAR(40) NOT NULL,
            period VARCHAR(7) NOT NULL,
            used BIGINT NOT NULL DEFAULT 0,
            notified_at DATETIME NULL,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (user_id, limit_key, period),
            INDEX usage_counters_key (limit_key, period),
            CONSTRAINT fk_usage_counters_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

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
        $exists = $pdo->prepare("SELECT id FROM email_templates WHERE slug = ?");
        $exists->execute(['usage_limit_reached']);
        if (!$exists->fetchColumn()) {
            $pdo->prepare("INSERT INTO email_templates (slug, subject, body, description, placeholders) VALUES (?, ?, ?, ?, ?)")->execute([
                'usage_limit_reached',
                "You've reached your {{limit_name}} limit",
                $start . "<h2>You've reached a limit on your plan</h2>
                <p>Hi {{name}},</p>
                <p>You've used all of <strong>{{limit_name}}</strong> on your plan: {{used}} of {{limit}}. {{when}}</p>
                <div style='text-align: center;'>
                    <a href='{{action_url}}' class='btn'>{{action_text}}</a>
                </div>" . $end,
                'Sent the first time in a period a member uses all of a limit on their plan (Admin > Plans > Limits).',
                'name, limit_name, used, limit, when, action_url, action_text, app_name',
            ]);
        }

        // The Malay copy, when the languages table is there and the email is still the shipped one
        try {
            $exists->execute(['usage_limit_reached']);
            $id = (int) $exists->fetchColumn();
            $has = $pdo->prepare("SELECT COUNT(*) FROM email_template_translations WHERE template_id = ? AND locale = 'ms'");
            $has->execute([$id]);
            if ($id && (int) $has->fetchColumn() === 0) {
                $b = $pdo->prepare("SELECT body FROM email_templates WHERE id = ?");
                $b->execute([$id]);
                $body = (string) $b->fetchColumn();
                $lines = [
                    "<h2>You've reached a limit on your plan</h2>" => '<h2>Anda telah mencapai had pelan anda</h2>',
                    '<p>Hi {{name}},</p>' => '<p>Hai {{name}},</p>',
                    "You've used all of <strong>{{limit_name}}</strong> on your plan: {{used}} of {{limit}}. {{when}}" => 'Anda telah menggunakan semua <strong>{{limit_name}}</strong> dalam pelan anda: {{used}} daripada {{limit}}. {{when}}',
                ];
                $whole = true;
                foreach ($lines as $en => $ms) {
                    if (!str_contains($body, $en)) {
                        $whole = false;
                        break;
                    }
                    $body = str_replace($en, $ms, $body);
                }
                if ($whole) {
                    $pdo->prepare("INSERT INTO email_template_translations (template_id, locale, subject, body) VALUES (?, 'ms', ?, ?)")
                        ->execute([$id, 'Anda telah mencapai had {{limit_name}}', str_replace('<html>', '<html lang="ms">', $body)]);
                }
            }
        } catch (Throwable $e) {
            // no languages table: nothing to translate into
        }
    }

    public function down($pdo) {
        $pdo->exec("DROP TABLE IF EXISTS usage_counters");
        $pdo->exec("DROP TABLE IF EXISTS plan_limit_values");
        $pdo->exec("DROP TABLE IF EXISTS plan_limits");
        $pdo->exec("DELETE FROM email_templates WHERE slug = 'usage_limit_reached'");
    }
};
