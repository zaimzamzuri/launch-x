<?php
// The admin activity log: who changed settings, edited or deleted users, signed in as someone
// else, refunded a payment, and so on. The actor's email and the target's label are copied in,
// so an entry still reads right after the account or item is gone.
return new class {
    public function up($pdo) {
        $pdo->exec("CREATE TABLE IF NOT EXISTS admin_log (
            id BIGINT AUTO_INCREMENT PRIMARY KEY,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            actor_id INT NULL,
            actor_email VARCHAR(190) NOT NULL DEFAULT '',
            via VARCHAR(10) NOT NULL DEFAULT 'web',
            action VARCHAR(60) NOT NULL,
            target_type VARCHAR(30) NULL,
            target_id VARCHAR(64) NULL,
            target_label VARCHAR(190) NULL,
            detail TEXT NULL,
            ip VARCHAR(45) NULL,
            INDEX (created_at),
            INDEX (actor_id, created_at),
            INDEX (action, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");
    }

    public function down($pdo) {
        $pdo->exec("DROP TABLE IF EXISTS admin_log;");
    }
};
