<?php
// 1.7.0: broadcasts by email, push and the inbox, to the members you pick (services/Broadcasts.php).
// - notifications: which channels a broadcast used, who it was for (audience, as JSON) and its
//   numbers. target_type 'list' means only the members in notification_recipients see it.
// - broadcast_outbox: one row per email still to send (or sent, or failed), worked through in the
//   background (scripts/broadcast.php, or the cron job).
// - users.email_news: whether the member gets broadcast emails (1 until they unsubscribe);
//   unsubscribe_token: the secret in their unsubscribe link; country: where they signed up from
//   (the billing country wins when there is one); last_seen_at: the last day they used the site.
// - the "broadcast" email, with a Malay copy.
return new class {
    public function up($pdo) {
        $cols = fn($t) => $pdo->query("SHOW COLUMNS FROM `$t`")->fetchAll(PDO::FETCH_COLUMN);

        $pdo->exec("ALTER TABLE notifications MODIFY target_type ENUM('all','free','pro','specific','list') DEFAULT 'all'");
        $n = $cols('notifications');
        $add = [
            'in_inbox' => "TINYINT(1) NOT NULL DEFAULT 1",
            'channels' => "VARCHAR(40) NULL",
            'audience' => "TEXT NULL",
            'recipients' => "INT NULL",
            'pushed' => "INT NULL",
            'emails_queued' => "INT NOT NULL DEFAULT 0",
            'emails_sent' => "INT NOT NULL DEFAULT 0",
            'emails_failed' => "INT NOT NULL DEFAULT 0",
            'unsubscribes' => "INT NOT NULL DEFAULT 0",
            'sent_by' => "INT NULL",
        ];
        foreach ($add as $c => $def) {
            if (!in_array($c, $n, true)) {
                $pdo->exec("ALTER TABLE notifications ADD COLUMN $c $def");
            }
        }

        $pdo->exec("CREATE TABLE IF NOT EXISTS notification_recipients (
            notification_id INT NOT NULL,
            user_id INT NOT NULL,
            PRIMARY KEY (notification_id, user_id),
            INDEX notification_recipients_user (user_id),
            CONSTRAINT fk_nrec_notification FOREIGN KEY (notification_id) REFERENCES notifications(id) ON DELETE CASCADE,
            CONSTRAINT fk_nrec_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $pdo->exec("CREATE TABLE IF NOT EXISTS broadcast_outbox (
            id INT AUTO_INCREMENT PRIMARY KEY,
            notification_id INT NOT NULL,
            user_id INT NOT NULL,
            status ENUM('queued','sent','failed','skipped') NOT NULL DEFAULT 'queued',
            attempts TINYINT NOT NULL DEFAULT 0,
            error VARCHAR(255) NULL,
            sent_at DATETIME NULL,
            INDEX broadcast_outbox_status (status, id),
            INDEX broadcast_outbox_notification (notification_id, status),
            CONSTRAINT fk_outbox_notification FOREIGN KEY (notification_id) REFERENCES notifications(id) ON DELETE CASCADE,
            CONSTRAINT fk_outbox_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $u = $cols('users');
        if (!in_array('email_news', $u, true)) {
            $pdo->exec("ALTER TABLE users ADD COLUMN email_news TINYINT(1) NOT NULL DEFAULT 1, ADD COLUMN email_news_at DATETIME NULL");
        }
        if (!in_array('unsubscribe_token', $u, true)) {
            $pdo->exec("ALTER TABLE users ADD COLUMN unsubscribe_token CHAR(32) NULL, ADD UNIQUE KEY users_unsubscribe_token (unsubscribe_token)");
        }
        if (!in_array('country', $u, true)) {
            $pdo->exec("ALTER TABLE users ADD COLUMN country CHAR(2) NULL");
            $this->fillCountries($pdo);
        }
        if (!in_array('last_seen_at', $u, true)) {
            $pdo->exec("ALTER TABLE users ADD COLUMN last_seen_at DATE NULL, ADD INDEX users_last_seen (last_seen_at)");
            $pdo->exec("UPDATE users SET last_seen_at = DATE(COALESCE(last_login_at, created_at))");
        }

        $this->seedEmail($pdo);
    }

    public function down($pdo) {
        $pdo->exec("DROP TABLE IF EXISTS broadcast_outbox");
        $pdo->exec("DROP TABLE IF EXISTS notification_recipients");
        $pdo->exec("DELETE FROM notifications WHERE target_type = 'list'");
        $pdo->exec("ALTER TABLE notifications DROP COLUMN in_inbox, DROP COLUMN channels, DROP COLUMN audience, DROP COLUMN recipients, DROP COLUMN pushed,
            DROP COLUMN emails_queued, DROP COLUMN emails_sent, DROP COLUMN emails_failed, DROP COLUMN unsubscribes, DROP COLUMN sent_by");
        $pdo->exec("ALTER TABLE notifications MODIFY target_type ENUM('all','free','pro','specific') DEFAULT 'all'");
        $pdo->exec("ALTER TABLE users DROP COLUMN email_news, DROP COLUMN email_news_at, DROP INDEX users_unsubscribe_token, DROP COLUMN unsubscribe_token,
            DROP COLUMN country, DROP INDEX users_last_seen, DROP COLUMN last_seen_at");
        $pdo->exec("DELETE FROM email_templates WHERE slug = 'broadcast'");
    }

    // Members who signed up before: the billing country they gave, else their phone number's
    private function fillCountries($pdo): void
    {
        $pdo->exec("UPDATE users SET country = UPPER(billing_country) WHERE billing_country REGEXP '^[A-Za-z]{2}$'");
        $list = @include dirname(__DIR__, 2) . '/data/countries.php';
        if (!is_array($list)) {
            return;
        }
        $byCode = [];
        foreach ($list as $iso => $c) {
            $byCode[$c[1]][] = $iso;
        }
        $main = ['1' => 'US', '7' => 'RU', '39' => 'IT', '44' => 'GB', '47' => 'NO', '61' => 'AU', '212' => 'MA', '262' => 'RE', '358' => 'FI', '590' => 'GP', '599' => 'CW'];
        $set = $pdo->prepare("UPDATE users SET country = ? WHERE id = ?");
        foreach ($pdo->query("SELECT id, phone FROM users WHERE country IS NULL AND phone LIKE '+%'")->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $digits = preg_replace('/\D+/', '', (string) $r['phone']);
            for ($len = 3; $len >= 1; $len--) {
                $code = substr($digits, 0, $len);
                if (isset($byCode[$code])) {
                    $set->execute([$main[$code] ?? $byCode[$code][0], $r['id']]);
                    break;
                }
            }
        }
    }

    private function seedEmail($pdo): void
    {
        $exists = $pdo->prepare("SELECT id FROM email_templates WHERE slug = ?");
        $exists->execute(['broadcast']);
        if (!$exists->fetchColumn()) {
            $body = "<!DOCTYPE html>
<html>
<head>
    <meta name='viewport' content='width=device-width, initial-scale=1'>
    <style>
        body { font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; line-height: 1.6; color: #374151; margin: 0; padding: 0; }
        .wrapper { background-color: #f3f4f6; padding: 40px 20px; }
        .container { max-width: 600px; margin: 0 auto; background: #ffffff; border-radius: 12px; overflow: hidden; box-shadow: 0 10px 15px -3px rgba(0,0,0,0.1); }
        .header { background: #2563eb; padding: 30px; text-align: center; color: #ffffff; }
        .content { padding: 40px; }
        .content h2 { margin-top: 0; color: #111827; }
        .footer { padding: 20px 30px 28px; text-align: center; color: #6b7280; font-size: 12px; }
        .footer a { color: #4b5563; }
        .btn { display: inline-block; padding: 12px 24px; background: #2563eb; color: #ffffff !important; text-decoration: none; border-radius: 6px; font-weight: 700; margin-top: 12px; }
    </style>
</head>
<body>
    <div class='wrapper'>
        <div class='container'>
            <div class='header'>
                <h1 style='margin:0; font-size: 24px; color:#ffffff;'>{{app_name}}</h1>
            </div>
            <div class='content'>
                <h2>{{title}}</h2>
                <p>Hi {{name}},</p>
                {{message}}
                {{button}}
            </div>
            <div class='footer'>
                You're getting this email because you have an account at {{app_name}}.<br>
                <a href='{{unsubscribe_url}}'>Unsubscribe</a> from these emails.
            </div>
        </div>
    </div>
</body>
</html>";
            $pdo->prepare("INSERT INTO email_templates (slug, subject, body, description, placeholders) VALUES (?, ?, ?, ?, ?)")->execute([
                'broadcast',
                '{{title}}',
                $body,
                'Every broadcast sent by email (Admin > Broadcast). {{message}} and {{button}} are filled with the message and its link; keep {{unsubscribe_url}}: the law asks for it.',
                'name, title, message, button, unsubscribe_url, app_name',
            ]);
        }
        try {
            $exists->execute(['broadcast']);
            $id = (int) $exists->fetchColumn();
            $has = $pdo->prepare("SELECT COUNT(*) FROM email_template_translations WHERE template_id = ? AND locale = 'ms'");
            $has->execute([$id]);
            if ($id && (int) $has->fetchColumn() === 0) {
                $b = $pdo->prepare("SELECT body FROM email_templates WHERE id = ?");
                $b->execute([$id]);
                $body = (string) $b->fetchColumn();
                $lines = [
                    '<p>Hi {{name}},</p>' => '<p>Hai {{name}},</p>',
                    "You're getting this email because you have an account at {{app_name}}." => 'Anda menerima e-mel ini kerana anda mempunyai akaun di {{app_name}}.',
                    "<a href='{{unsubscribe_url}}'>Unsubscribe</a> from these emails." => "<a href='{{unsubscribe_url}}'>Berhenti melanggan</a> e-mel seperti ini.",
                ];
                foreach ($lines as $en => $ms) {
                    if (!str_contains($body, $en)) {
                        return;
                    }
                    $body = str_replace($en, $ms, $body);
                }
                $pdo->prepare("INSERT INTO email_template_translations (template_id, locale, subject, body) VALUES (?, 'ms', ?, ?)")
                    ->execute([$id, '{{title}}', str_replace('<html>', '<html lang="ms">', $body)]);
            }
        } catch (Throwable $e) {
            // no languages table: nothing to translate into
        }
    }
};
