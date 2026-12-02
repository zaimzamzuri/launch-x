<?php
// The developer API: users' API keys (kept as SHA-256 hashes, never as they are), webhook
// deliveries with their retries, and the browser extension's sign-in tokens hashed the same way.
return new class {
    public function up($pdo) {
        $pdo->exec("CREATE TABLE IF NOT EXISTS api_keys (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            name VARCHAR(80) NOT NULL,
            prefix VARCHAR(16) NOT NULL,
            token_hash CHAR(64) NOT NULL UNIQUE,
            scope VARCHAR(10) NOT NULL DEFAULT 'read',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            expires_at DATETIME NULL,
            last_used_at DATETIME NULL,
            last_used_ip VARCHAR(45) NULL,
            INDEX (user_id),
            CONSTRAINT fk_api_keys_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

        $pdo->exec("CREATE TABLE IF NOT EXISTS webhook_deliveries (
            id INT AUTO_INCREMENT PRIMARY KEY,
            event_id VARCHAR(40) NOT NULL UNIQUE,
            event VARCHAR(40) NOT NULL,
            payload MEDIUMTEXT NOT NULL,
            status VARCHAR(10) NOT NULL DEFAULT 'pending',
            attempts INT NOT NULL DEFAULT 0,
            response_code INT NULL,
            response_body VARCHAR(500) NULL,
            next_attempt_at DATETIME NULL,
            delivered_at DATETIME NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX (status, next_attempt_at),
            INDEX (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

        // The extension's tokens: from now on only their hash is kept, so a copy of the
        // database can't be used to sign in. Tokens already given keep working.
        $pdo->exec("ALTER TABLE api_tokens MODIFY token VARCHAR(80) NOT NULL");
        $pdo->exec("UPDATE api_tokens SET token = CONCAT('sha256:', SHA2(token, 256)) WHERE token NOT LIKE 'sha256:%'");
    }

    public function down($pdo) {
        $pdo->exec("DROP TABLE IF EXISTS webhook_deliveries;");
        $pdo->exec("DROP TABLE IF EXISTS api_keys;");
        // The extension's tokens stay hashed: their old values can't be brought back.
    }
};
