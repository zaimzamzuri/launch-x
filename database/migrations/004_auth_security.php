<?php

// Sign-in hardening and social / SSO sign-in.
//
// - user_identities: outside accounts (Google, GitHub, Microsoft, Apple, Facebook, OpenID Connect)
//   linked to a user. One provider account links to one user.
// - remember_tokens: "Remember me" as selector + hashed validator, one row per device, so a leaked
//   database can't be replayed as login cookies and a password change can sign every device out.
//   The old plaintext users.remember_token column is dropped, which signs out every remembered device.
// - rate_limits: counters for login, registration, OTP and password-reset attempts.
// - users.verification_expires: one-time codes now expire.
// - users.password may be NULL: an account made through a sign-in provider has no password until
//   its owner sets one.

return new class {
    private function hasColumn($pdo, $table, $column)
    {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?");
        $stmt->execute([$table, $column]);
        return (int) $stmt->fetchColumn() > 0;
    }

    public function up($pdo)
    {
        $pdo->exec("CREATE TABLE IF NOT EXISTS user_identities (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            provider VARCHAR(32) NOT NULL,
            subject VARCHAR(191) NOT NULL,
            email VARCHAR(191) NULL,
            name VARCHAR(191) NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            last_used_at DATETIME NULL,
            UNIQUE KEY uniq_provider_subject (provider, subject),
            UNIQUE KEY uniq_user_provider (user_id, provider),
            CONSTRAINT fk_user_identities_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

        $pdo->exec("CREATE TABLE IF NOT EXISTS remember_tokens (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            selector CHAR(24) NOT NULL,
            validator_hash CHAR(64) NOT NULL,
            user_agent VARCHAR(255) NULL,
            expires_at DATETIME NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uniq_selector (selector),
            INDEX (user_id),
            CONSTRAINT fk_remember_tokens_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

        $pdo->exec("CREATE TABLE IF NOT EXISTS rate_limits (
            `key` CHAR(64) NOT NULL PRIMARY KEY,
            hits INT NOT NULL DEFAULT 0,
            reset_at INT NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

        if (!$this->hasColumn($pdo, 'users', 'verification_expires')) {
            $pdo->exec("ALTER TABLE users ADD COLUMN verification_expires DATETIME NULL AFTER verification_otp");
        }
        $pdo->exec("ALTER TABLE users MODIFY password VARCHAR(255) NULL");
        if ($this->hasColumn($pdo, 'users', 'remember_token')) {
            $pdo->exec("ALTER TABLE users DROP COLUMN remember_token");
        }
        // Codes sent before this change never expire; give them the new 30-minute life from now.
        $pdo->exec("UPDATE users SET verification_expires = DATE_ADD(NOW(), INTERVAL 30 MINUTE) WHERE verification_otp IS NOT NULL AND verification_expires IS NULL");
        // Verification and password-reset tokens are now stored as SHA-256 hashes. Hash the ones already
        // out in people's inboxes so those links keep working.
        $pdo->exec("UPDATE users SET verification_token = SHA2(verification_token, 256) WHERE verification_token IS NOT NULL AND verification_token <> ''");
        $pdo->exec("UPDATE users SET reset_token = SHA2(reset_token, 256) WHERE reset_token IS NOT NULL AND reset_token <> ''");
    }

    public function down($pdo)
    {
        $pdo->exec("DROP TABLE IF EXISTS user_identities;");
        $pdo->exec("DROP TABLE IF EXISTS remember_tokens;");
        $pdo->exec("DROP TABLE IF EXISTS rate_limits;");
        if ($this->hasColumn($pdo, 'users', 'verification_expires')) {
            $pdo->exec("ALTER TABLE users DROP COLUMN verification_expires");
        }
        if (!$this->hasColumn($pdo, 'users', 'remember_token')) {
            $pdo->exec("ALTER TABLE users ADD COLUMN remember_token VARCHAR(255) NULL AFTER affiliate_id");
        }
    }
};
