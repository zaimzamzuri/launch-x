<?php
// 1.3.0: invoices and tax by country.
// - invoices: one per paid plan payment or store order, with a number from one gap-free series
//   (settings invoice_next_number, taken inside the same transaction that writes the invoice). The
//   seller, buyer and lines are a copy made when it's issued: later changes to the settings, the
//   member's details or a product don't change an invoice already issued.
// - users: billing details for their invoices (name or company, address, country, tax ID).
// - subscriptions and orders: the tax charged (rate, name, the buyer's country, included in the price
//   or added to it). orders.billing: the buyer's business details typed at checkout.
// - The store's single tax rate (store_tax_*) becomes the default rate of tax by country, for the
//   store only, so a store that charged tax charges the same after the upgrade.
return new class {
    private function columns($pdo, string $table, array $defs): void
    {
        $have = $pdo->query("SHOW COLUMNS FROM `$table`")->fetchAll(PDO::FETCH_COLUMN);
        foreach ($defs as $name => $def) {
            if (!in_array($name, $have, true)) {
                $pdo->exec("ALTER TABLE `$table` ADD COLUMN `$name` $def");
            }
        }
    }

    public function up($pdo) {
        $pdo->exec("CREATE TABLE IF NOT EXISTS invoices (
            id INT AUTO_INCREMENT PRIMARY KEY,
            number VARCHAR(40) NOT NULL,
            kind VARCHAR(10) NOT NULL,
            ref VARCHAR(100) NOT NULL,
            user_id INT NULL,
            token VARCHAR(40) NOT NULL,
            buyer_name VARCHAR(190) NULL,
            buyer_email VARCHAR(190) NULL,
            currency_code VARCHAR(10) NOT NULL,
            subtotal DECIMAL(15,3) NOT NULL DEFAULT 0,
            discount DECIMAL(15,3) NOT NULL DEFAULT 0,
            tax_amount DECIMAL(15,3) NOT NULL DEFAULT 0,
            total DECIMAL(15,3) NOT NULL DEFAULT 0,
            status VARCHAR(12) NOT NULL DEFAULT 'paid',
            data LONGTEXT NULL,
            issued_at DATETIME NOT NULL,
            refunded_at DATETIME NULL,
            UNIQUE KEY invoices_number (number),
            UNIQUE KEY invoices_ref (kind, ref),
            UNIQUE KEY invoices_token (token),
            INDEX (user_id, issued_at),
            INDEX (issued_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

        $this->columns($pdo, 'users', [
            'billing_name' => 'VARCHAR(190) NULL',
            'billing_address' => 'TEXT NULL',
            'billing_country' => 'CHAR(2) NULL',
            'tax_id' => 'VARCHAR(64) NULL',
        ]);
        $tax = [
            'tax_rate' => 'DECIMAL(6,3) NULL',
            'tax_name' => 'VARCHAR(40) NULL',
            'tax_country' => 'CHAR(2) NULL',
            'tax_included' => 'TINYINT(1) NOT NULL DEFAULT 0',
        ];
        $this->columns($pdo, 'subscriptions', $tax + ['tax_amount' => 'DECIMAL(15,3) NULL']);
        $this->columns($pdo, 'orders', $tax + ['billing' => 'TEXT NULL']);

        // The store's one tax rate, kept: it becomes the rate for every country, on store orders only
        $get = $pdo->prepare("SELECT `value` FROM settings WHERE `key` = ?");
        $read = function ($k) use ($get) {
            $get->execute([$k]);
            $v = $get->fetchColumn();
            return $v === false ? null : (string) $v;
        };
        if ($read('tax_enabled') === null && $read('store_tax_enabled') === '1') {
            $put = $pdo->prepare("INSERT INTO settings (`key`, `value`) VALUES (?, ?) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)");
            $put->execute(['tax_enabled', '1']);
            $put->execute(['tax_plans', '0']);
            $put->execute(['tax_store', '1']);
            $put->execute(['tax_included', '0']);
            $put->execute(['tax_default_rate', (string) (float) ($read('store_tax_rate') ?? '0')]);
            $put->execute(['tax_default_name', trim((string) ($read('store_tax_name') ?? '')) ?: 'Tax']);
        }
    }

    public function down($pdo) {
        $pdo->exec("DROP TABLE IF EXISTS invoices");
        $pdo->exec("ALTER TABLE users DROP COLUMN billing_name, DROP COLUMN billing_address, DROP COLUMN billing_country, DROP COLUMN tax_id");
        $pdo->exec("ALTER TABLE subscriptions DROP COLUMN tax_rate, DROP COLUMN tax_name, DROP COLUMN tax_country, DROP COLUMN tax_included, DROP COLUMN tax_amount");
        $pdo->exec("ALTER TABLE orders DROP COLUMN tax_rate, DROP COLUMN tax_name, DROP COLUMN tax_country, DROP COLUMN tax_included, DROP COLUMN billing");
    }
};
