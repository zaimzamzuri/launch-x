<?php
// Plan changes that count the unused days (services/PlanChange.php):
// - subscriptions.credit_amount: what the unused days of the plan a member left were worth, taken
//   off this payment; credit_note: the name of that plan, for the invoice.
return new class {
    public function up($pdo) {
        $cols = $pdo->query("SHOW COLUMNS FROM subscriptions")->fetchAll(PDO::FETCH_COLUMN);
        if (!in_array('credit_amount', $cols, true)) {
            $pdo->exec("ALTER TABLE subscriptions ADD COLUMN credit_amount DECIMAL(12,2) NULL");
        }
        if (!in_array('credit_note', $cols, true)) {
            $pdo->exec("ALTER TABLE subscriptions ADD COLUMN credit_note VARCHAR(190) NULL");
        }
    }
};
