<?php

// Payment methods from payments/ (see services/PaymentGateway.php).
//
// - subscriptions.gateway: which payment method an order was started with ('stripe', 'bayarcash',
//   or a gateway id from payments/). A gateway's confirmation counts only for orders started with it.
//   Older orders keep NULL.

return new class {
    private function hasColumn($pdo, $table, $column)
    {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?");
        $stmt->execute([$table, $column]);
        return (int) $stmt->fetchColumn() > 0;
    }

    public function up($pdo)
    {
        if (!$this->hasColumn($pdo, 'subscriptions', 'gateway')) {
            $pdo->exec("ALTER TABLE subscriptions ADD COLUMN gateway VARCHAR(32) NULL AFTER payment_id");
        }
    }

    public function down($pdo)
    {
        if ($this->hasColumn($pdo, 'subscriptions', 'gateway')) {
            $pdo->exec("ALTER TABLE subscriptions DROP COLUMN gateway");
        }
    }
};
