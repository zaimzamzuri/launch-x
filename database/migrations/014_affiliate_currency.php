<?php
// Affiliate money per currency. A commission is in the currency of the payment it came from, and a
// payout pays one currency. Amounts in different currencies were added together before; this fills in
// each existing row's currency from the payment it came from, else the default currency.
return new class {
    public function up($pdo) {
        foreach (['affiliate_earnings', 'payouts'] as $table) {
            $cols = $pdo->query("SHOW COLUMNS FROM $table")->fetchAll(PDO::FETCH_COLUMN);
            if (!in_array('currency_code', $cols, true)) {
                $pdo->exec("ALTER TABLE $table ADD COLUMN currency_code VARCHAR(10) NULL AFTER " . ($table === 'payouts' ? 'amount' : 'commission_amount'));
            }
        }

        $pdo->exec("UPDATE affiliate_earnings ae JOIN subscriptions s ON s.order_number = ae.source_invoice_id
            SET ae.currency_code = UPPER(s.currency_code)
            WHERE (ae.currency_code IS NULL OR ae.currency_code = '') AND s.currency_code IS NOT NULL AND s.currency_code <> ''");
        $default = $this->defaultCurrency($pdo);
        $pdo->prepare("UPDATE affiliate_earnings SET currency_code = ? WHERE currency_code IS NULL OR currency_code = ''")->execute([$default]);

        $pdo->exec("UPDATE payouts p SET currency_code = (SELECT MIN(ae.currency_code) FROM affiliate_earnings ae WHERE ae.payout_id = p.id)
            WHERE p.currency_code IS NULL OR p.currency_code = ''");
        $pdo->prepare("UPDATE payouts SET currency_code = ? WHERE currency_code IS NULL OR currency_code = ''")->execute([$default]);

        $idx = $pdo->query("SHOW INDEX FROM affiliate_earnings WHERE Key_name = 'aff_currency'")->fetchAll();
        if (!$idx) {
            $pdo->exec("ALTER TABLE affiliate_earnings ADD INDEX aff_currency (affiliate_id, currency_code, payout_id)");
        }
    }

    // The same choice as default_currency() in helpers.php, read straight from the settings table.
    private function defaultCurrency($pdo): string {
        $get = $pdo->prepare("SELECT `value` FROM settings WHERE `key` = ?");
        $get->execute(['currency_map']);
        $map = json_decode((string) $get->fetchColumn(), true);
        if (is_array($map)) {
            foreach ([true, false] as $wantDefault) {
                foreach ($map as $c) {
                    if (is_array($c) && !empty($c['enabled']) && (!$wantDefault || !empty($c['is_default'])) && !empty($c['code'])) {
                        return strtoupper((string) $c['code']);
                    }
                }
            }
        }
        $get->execute(['currency_code']);
        $code = strtoupper(trim((string) $get->fetchColumn()));
        return $code !== '' ? $code : 'USD';
    }

    public function down($pdo) {
        $pdo->exec("ALTER TABLE affiliate_earnings DROP INDEX aff_currency");
        $pdo->exec("ALTER TABLE affiliate_earnings DROP COLUMN currency_code");
        $pdo->exec("ALTER TABLE payouts DROP COLUMN currency_code");
    }
};
