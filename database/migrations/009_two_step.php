<?php
// Two-step sign-in: a code from an authenticator app after the password, with single-use
// recovery codes (kept as SHA-256 hashes) for a lost phone.
return new class {
    public function up($pdo) {
        $cols = $pdo->query("SHOW COLUMNS FROM users")->fetchAll(PDO::FETCH_COLUMN);
        $add = [
            'totp_secret' => "ADD COLUMN totp_secret VARCHAR(64) NULL",
            'totp_enabled_at' => "ADD COLUMN totp_enabled_at DATETIME NULL",
            'totp_last_step' => "ADD COLUMN totp_last_step BIGINT NULL",
            'recovery_codes' => "ADD COLUMN recovery_codes TEXT NULL",
        ];
        foreach ($add as $col => $sql) {
            if (!in_array($col, $cols, true)) {
                $pdo->exec("ALTER TABLE users $sql");
            }
        }
    }

    public function down($pdo) {
        foreach (['totp_secret', 'totp_enabled_at', 'totp_last_step', 'recovery_codes'] as $col) {
            $pdo->exec("ALTER TABLE users DROP COLUMN $col");
        }
    }
};
