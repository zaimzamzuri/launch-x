<?php

// Consent for ads and analytics (see consent_required() in helpers.php).
//
// - users.tracking_ok: the account holder's answer (1 yes, 0 no), so purchase events sent from the
//   server, as from a payment provider's notification, follow it. NULL for accounts made before.
// - orders.tracking_ok: the buyer's answer when they ordered, for a store order's purchase events.

return new class {
    private function hasColumn($pdo, $table, $column)
    {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?");
        $stmt->execute([$table, $column]);
        return (int) $stmt->fetchColumn() > 0;
    }

    public function up($pdo)
    {
        foreach (['users', 'orders'] as $table) {
            if (!$this->hasColumn($pdo, $table, 'tracking_ok')) {
                $pdo->exec("ALTER TABLE `$table` ADD COLUMN tracking_ok TINYINT(1) NULL");
            }
        }
    }

    public function down($pdo)
    {
        foreach (['users', 'orders'] as $table) {
            if ($this->hasColumn($pdo, $table, 'tracking_ok')) {
                $pdo->exec("ALTER TABLE `$table` DROP COLUMN tracking_ok");
            }
        }
    }
};
