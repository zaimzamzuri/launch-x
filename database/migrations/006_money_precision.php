<?php

// Money columns hold three decimals and larger amounts, for every currency.
//
// Kuwaiti, Bahraini, Omani, Jordanian, Iraqi, Libyan and Tunisian money has three decimals (1.995 KWD),
// and some currencies count in large numbers (2,500,000 VND). DECIMAL(10,2) rounded the first and
// stopped at 99,999,999.99; DECIMAL(15,3) keeps both. Amounts already stored are unchanged.

return new class {
    // table => [column => the rest of its definition]
    private const COLUMNS = [
        'users' => ['customer_value' => 'DEFAULT 0'],
        'subscription_plans' => ['amount' => 'NOT NULL', 'normal_discount_value' => 'DEFAULT 0', 'campaign_discount_value' => 'DEFAULT 0'],
        'subscriptions' => ['amount' => 'DEFAULT 99.00'],
        'affiliate_earnings' => ['transaction_amount' => 'NOT NULL', 'commission_amount' => 'NOT NULL'],
        'payouts' => ['amount' => 'NOT NULL'],
        'products' => ['amount' => 'NOT NULL DEFAULT 0'],
        'orders' => ['subtotal' => 'DEFAULT 0', 'tax_amount' => 'DEFAULT 0', 'shipping_amount' => 'DEFAULT 0', 'fee_amount' => 'DEFAULT 0', 'total' => 'DEFAULT 0'],
    ];

    private function scale($pdo, $table, $column)
    {
        $stmt = $pdo->prepare("SELECT NUMERIC_PRECISION p, NUMERIC_SCALE s FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?");
        $stmt->execute([$table, $column]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    private function change($pdo, $type, callable $needed)
    {
        foreach (self::COLUMNS as $table => $columns) {
            $parts = [];
            foreach ($columns as $column => $rest) {
                $now = $this->scale($pdo, $table, $column);
                if ($now !== null && $needed($now)) {
                    $parts[] = "MODIFY `$column` $type $rest";
                }
            }
            if ($parts) {
                $pdo->exec("ALTER TABLE `$table` " . implode(', ', $parts));
            }
        }
    }

    public function up($pdo)
    {
        $this->change($pdo, 'DECIMAL(15,3)', fn($c) => (int) $c['s'] < 3 || (int) $c['p'] < 15);
    }

    public function down($pdo)
    {
        $this->change($pdo, 'DECIMAL(10,2)', fn($c) => (int) $c['s'] !== 2 || (int) $c['p'] !== 10);
    }
};
