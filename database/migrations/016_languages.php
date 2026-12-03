<?php
// Languages: each member's own language (users.locale, empty = the site's default), and emails in
// each language (a translation of a template's subject and body; none = the template itself).
// Malay copies of the shipped emails are added for every template whose text is still the
// shipped one; a template the admin rewrote is left for them to translate.
return new class {
    public function up($pdo) {
        $cols = $pdo->query("SHOW COLUMNS FROM users")->fetchAll(PDO::FETCH_COLUMN);
        if (!in_array('locale', $cols, true)) {
            $pdo->exec("ALTER TABLE users ADD COLUMN locale VARCHAR(10) NULL AFTER timezone");
        }

        $pdo->exec("CREATE TABLE IF NOT EXISTS email_template_translations (
            template_id INT NOT NULL,
            locale VARCHAR(10) NOT NULL,
            subject VARCHAR(255) NOT NULL,
            body MEDIUMTEXT NOT NULL,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (template_id, locale),
            CONSTRAINT ett_template FOREIGN KEY (template_id) REFERENCES email_templates(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->seedMalay($pdo);
    }

    public function down($pdo) {
        $pdo->exec("DROP TABLE IF EXISTS email_template_translations");
        $pdo->exec("ALTER TABLE users DROP COLUMN locale");
    }

    // slug => [subject, [English => Malay, ...] every one of which must be in the body]
    private function malay(): array
    {
        return [
            'email_verification' => ['Sahkan alamat e-mel anda', [
                'Welcome, {{name}}!' => 'Selamat datang, {{name}}!',
                "Thanks for joining us. We're excited to have you on board! Before we get started, please verify your email address." => 'Terima kasih kerana menyertai kami. Kami gembira anda bersama kami! Sebelum bermula, sila sahkan alamat e-mel anda.',
                'Your 6-Digit Verification Code:' => 'Kod pengesahan 6 digit anda:',
                'Enter this code in your browser, or click the button below to verify automatically:' => 'Masukkan kod ini dalam pelayar anda, atau klik butang di bawah untuk mengesahkan secara automatik:',
                '>Verify Email Address</a>' => '>Sahkan alamat e-mel</a>',
                'If you did not create an account, no further action is required.' => 'Jika anda tidak mendaftar akaun, anda tidak perlu berbuat apa-apa.',
            ]],
            'forgot_password' => ['Tetapkan semula kata laluan anda', [
                '<h2>Reset Your Password</h2>' => '<h2>Tetapkan semula kata laluan anda</h2>',
                'Hello {{name}}, you are receiving this email because we received a password reset request for your account.' => 'Hai {{name}}, anda menerima e-mel ini kerana kami menerima permintaan untuk menetapkan semula kata laluan akaun anda.',
                '>Reset Password</a>' => '>Tetapkan semula kata laluan</a>',
                'This password reset link will expire in 60 minutes. If you did not request a password reset, no further action is required.' => 'Pautan ini tamat tempoh dalam 60 minit. Jika anda tidak meminta untuk menetapkan semula kata laluan, anda tidak perlu berbuat apa-apa.',
            ]],
            'plan_expiry_warning' => ['Langganan anda akan tamat tidak lama lagi', [
                '<h2>Subscription Expiring Soon</h2>' => '<h2>Langganan anda akan tamat tidak lama lagi</h2>',
                'Hello {{name}}, this is a friendly reminder that your <strong>{{plan_name}}</strong> plan will expire in 3 days.' => 'Hai {{name}}, ini peringatan mesra bahawa pelan <strong>{{plan_name}}</strong> anda akan tamat dalam 3 hari.',
                'To ensure uninterrupted service and keep your features active, please renew your subscription via the billing portal below:' => 'Supaya perkhidmatan tidak terganggu dan semua ciri kekal aktif, sila perbaharui langganan anda melalui portal bil di bawah:',
                '>Renew Subscription</a>' => '>Perbaharui langganan</a>',
                'If you have already renewed, please ignore this email.' => 'Jika anda sudah memperbaharuinya, abaikan sahaja e-mel ini.',
            ]],
            'plan_expired' => ['Langganan anda telah tamat', [
                '<h2>Your Subscription Has Expired</h2>' => '<h2>Langganan anda telah tamat</h2>',
                'Hello {{name}}, your <strong>{{plan_name}}</strong> plan has officially expired.' => 'Hai {{name}}, pelan <strong>{{plan_name}}</strong> anda telah tamat.',
                'Your account features have been limited. You can restore your access at any time by choosing a new plan in your dashboard:' => 'Ciri akaun anda kini terhad. Anda boleh mendapatkan semula akses pada bila-bila masa dengan memilih pelan baharu di papan pemuka anda:',
                '>View Plans & Pricing</a>' => '>Lihat pelan dan harga</a>',
            ]],
            'order_confirmation' => ['Pesanan anda {{order_number}}', [
                'Thank you for your order, {{name}}!' => 'Terima kasih atas pesanan anda, {{name}}!',
                'Your payment was received. Here are your order details:' => 'Bayaran anda telah diterima. Berikut butiran pesanan anda:',
                '>Order</td>' => '>Pesanan</td>',
                '>Total</td>' => '>Jumlah</td>',
                '>View your order</a>' => '>Lihat pesanan anda</a>',
            ]],
            'payment_failed' => ['Bayaran untuk {{plan_name}} tidak berjaya', [
                "<h2>Your payment didn't go through</h2>" => '<h2>Bayaran anda tidak berjaya</h2>',
                "Hello {{name}}, we tried to take {{amount}} for your <strong>{{plan_name}}</strong> plan, but the payment didn't go through." => 'Hai {{name}}, kami cuba mengambil bayaran {{amount}} untuk pelan <strong>{{plan_name}}</strong> anda, tetapi bayaran itu tidak berjaya.',
                "We'll try again over the next few days. Your access stays on until <strong>{{access_until}}</strong>. To keep it after that, please pay now or update your card:" => 'Kami akan cuba lagi dalam beberapa hari akan datang. Akses anda kekal hingga <strong>{{access_until}}</strong>. Untuk terus menggunakannya selepas itu, sila bayar sekarang atau kemas kini kad anda:',
                '>Pay now</a>' => '>Bayar sekarang</a>',
                "If you've already updated your card, you can ignore this email." => 'Jika anda sudah mengemas kini kad anda, abaikan sahaja e-mel ini.',
            ]],
            'payment_retry_reminder' => ['Akses anda tamat pada {{access_until}}', [
                "<h2>We still couldn't take your payment</h2>" => '<h2>Bayaran anda masih belum berjaya</h2>',
                "Hello {{name}}, the payment for your <strong>{{plan_name}}</strong> plan still hasn't gone through." => 'Hai {{name}}, bayaran untuk pelan <strong>{{plan_name}}</strong> anda masih belum berjaya.',
                'Your access ends on <strong>{{access_until}}</strong> unless it does. Please pay now or update your card:' => 'Akses anda akan tamat pada <strong>{{access_until}}</strong> jika bayaran tidak dibuat. Sila bayar sekarang atau kemas kini kad anda:',
                '>Pay now</a>' => '>Bayar sekarang</a>',
            ]],
            'trial_ending' => ['Percubaan percuma anda tamat dalam {{days_left}} hari', [
                '<h2>Your free trial ends soon</h2>' => '<h2>Percubaan percuma anda akan tamat</h2>',
                'Hello {{name}}, your free trial of <strong>{{plan_name}}</strong> ends on <strong>{{access_until}}</strong>.' => 'Hai {{name}}, percubaan percuma <strong>{{plan_name}}</strong> anda tamat pada <strong>{{access_until}}</strong>.',
                'To keep your access, choose a plan before then:' => 'Untuk mengekalkan akses anda, pilih pelan sebelum tarikh itu:',
                '>Choose a plan</a>' => '>Pilih pelan</a>',
            ]],
            'team_invite' => ['{{owner_name}} menjemput anda ke {{team_name}}', [
                "<h2>You're invited to {{team_name}}</h2>" => '<h2>Anda dijemput ke {{team_name}}</h2>',
                '{{owner_name}} added you to their <strong>{{app_name}}</strong> plan. Join the team to get the same access, at no cost to you.' => '{{owner_name}} menambah anda ke pelan <strong>{{app_name}}</strong> mereka. Sertai pasukan untuk mendapat akses yang sama, tanpa sebarang kos kepada anda.',
                '>Join the team</a>' => '>Sertai pasukan</a>',
                "Sign in or create an account with this email address ({{email}}). The invite works for {{days}} days. If you weren't expecting it, you can ignore this email." => 'Log masuk atau daftar akaun dengan alamat e-mel ini ({{email}}). Jemputan ini sah selama {{days}} hari. Jika anda tidak menjangkakannya, abaikan sahaja e-mel ini.',
            ]],
        ];
    }

    private function seedMalay($pdo)
    {
        $find = $pdo->prepare("SELECT id, body FROM email_templates WHERE slug = ?");
        $has = $pdo->prepare("SELECT COUNT(*) FROM email_template_translations WHERE template_id = ? AND locale = 'ms'");
        $add = $pdo->prepare("INSERT INTO email_template_translations (template_id, locale, subject, body) VALUES (?, 'ms', ?, ?)");
        foreach ($this->malay() as $slug => [$subject, $lines]) {
            $find->execute([$slug]);
            $t = $find->fetch(PDO::FETCH_ASSOC);
            if (!$t) {
                continue;
            }
            $has->execute([$t['id']]);
            if ((int) $has->fetchColumn() > 0) {
                continue;
            }
            $body = (string) $t['body'];
            foreach ($lines as $en => $ms) {
                if (!str_contains($body, $en)) {
                    continue 2; // rewritten by the admin: theirs to translate
                }
                $body = str_replace($en, $ms, $body);
            }
            $body = str_replace(['All rights reserved.', '<html>'], ['Hak cipta terpelihara.', '<html lang="ms">'], $body);
            $add->execute([$t['id'], $subject, $body]);
        }
    }
};
