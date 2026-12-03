<?php
// Passkeys (services/Passkeys.php):
// - passkeys: one row per passkey a member added, with its public key (never a secret) and counter.
// - users.passkey_handle: the random id the member's passkeys know them by; passkeys_reset_at:
//   when one was last removed (it ends sessions on other devices, see auth_stamp()).
// - the "passkey_added" email, with a Malay copy: a heads-up to the member when one is added.
return new class {
    public function up($pdo) {
        $pdo->exec("CREATE TABLE IF NOT EXISTS passkeys (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            credential_hash CHAR(64) NOT NULL,
            credential_id VARCHAR(1400) NOT NULL,
            public_key TEXT NOT NULL,
            alg SMALLINT NOT NULL,
            sign_count INT UNSIGNED NOT NULL DEFAULT 0,
            transports VARCHAR(100) NULL,
            aaguid CHAR(36) NULL,
            backup_eligible TINYINT(1) NOT NULL DEFAULT 0,
            backed_up TINYINT(1) NOT NULL DEFAULT 0,
            name VARCHAR(100) NOT NULL,
            created_at DATETIME NOT NULL,
            last_used_at DATETIME NULL,
            UNIQUE KEY passkeys_credential (credential_hash),
            INDEX passkeys_user (user_id),
            CONSTRAINT fk_passkeys_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $cols = $pdo->query("SHOW COLUMNS FROM users")->fetchAll(PDO::FETCH_COLUMN);
        if (!in_array('passkey_handle', $cols, true)) {
            $pdo->exec("ALTER TABLE users ADD COLUMN passkey_handle VARCHAR(64) NULL, ADD UNIQUE KEY users_passkey_handle (passkey_handle)");
        }
        if (!in_array('passkeys_reset_at', $cols, true)) {
            $pdo->exec("ALTER TABLE users ADD COLUMN passkeys_reset_at DATETIME NULL");
        }

        $this->seedEmail($pdo);
    }

    private function seedEmail($pdo): void
    {
        $exists = $pdo->prepare("SELECT id FROM email_templates WHERE slug = ?");
        $exists->execute(['passkey_added']);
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
        .box { background: #f9fafb; border: 1px solid #e5e7eb; border-radius: 8px; padding: 14px 18px; margin: 18px 0; }
        .footer { padding: 20px 30px 28px; text-align: center; color: #6b7280; font-size: 12px; }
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
                <h2>A passkey was added to your account</h2>
                <p>Hi {{name}},</p>
                <p>A passkey was added to your {{app_name}} account. It can sign in without your password.</p>
                <div class='box'><strong>{{passkey}}</strong><br>{{time}}</div>
                <p>If this was you, there's nothing to do. If it wasn't, remove it on your profile page and change your password.</p>
                <p style='text-align: center;'><a href='{{profile_url}}' class='btn'>Review your passkeys</a></p>
            </div>
            <div class='footer'>
                We send this to keep your account safe.
            </div>
        </div>
    </div>
</body>
</html>";
            $pdo->prepare("INSERT INTO email_templates (slug, subject, body, description, placeholders) VALUES (?, ?, ?, ?, ?)")->execute([
                'passkey_added',
                'A passkey was added to your {{app_name}} account',
                $body,
                'Sent to a member when a passkey is added to their account, so they notice one they didn\'t add.',
                'name, passkey, time, profile_url, app_name',
            ]);
        }
        try {
            $exists->execute(['passkey_added']);
            $id = (int) $exists->fetchColumn();
            $has = $pdo->prepare("SELECT COUNT(*) FROM email_template_translations WHERE template_id = ? AND locale = 'ms'");
            $has->execute([$id]);
            if ($id && (int) $has->fetchColumn() === 0) {
                $b = $pdo->prepare("SELECT body FROM email_templates WHERE id = ?");
                $b->execute([$id]);
                $body = (string) $b->fetchColumn();
                $lines = [
                    '<h2>A passkey was added to your account</h2>' => '<h2>Kunci laluan telah ditambah pada akaun anda</h2>',
                    '<p>Hi {{name}},</p>' => '<p>Hai {{name}},</p>',
                    '<p>A passkey was added to your {{app_name}} account. It can sign in without your password.</p>'
                        => '<p>Kunci laluan telah ditambah pada akaun {{app_name}} anda. Ia boleh log masuk tanpa kata laluan anda.</p>',
                    "<p>If this was you, there's nothing to do. If it wasn't, remove it on your profile page and change your password.</p>"
                        => '<p>Jika ini anda, tiada apa-apa yang perlu dilakukan. Jika bukan, buang kunci laluan itu di halaman profil anda dan tukar kata laluan anda.</p>',
                    'Review your passkeys' => 'Semak kunci laluan anda',
                    'We send this to keep your account safe.' => 'Kami menghantar e-mel ini untuk memastikan akaun anda selamat.',
                ];
                foreach ($lines as $en => $ms) {
                    if (!str_contains($body, $en)) {
                        return; // the admin rewrote it: they write their own copy
                    }
                    $body = str_replace($en, $ms, $body);
                }
                $pdo->prepare("INSERT INTO email_template_translations (template_id, locale, subject, body) VALUES (?, 'ms', ?, ?)")
                    ->execute([$id, 'Kunci laluan telah ditambah pada akaun {{app_name}} anda', str_replace('<html>', '<html lang="ms">', $body)]);
            }
        } catch (Throwable $e) {
            // no languages table: nothing to translate into
        }
    }
};
