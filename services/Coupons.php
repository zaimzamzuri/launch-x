<?php
// Discount codes: a percentage or an amount (one per currency) off a plan or a store order, with
// every payment method. Admin > Discount codes makes them (CouponController).
//
// A code is checked when it's typed and again at checkout, which keeps the code and what it took
// off on the order (coupon_id, coupon_code, discount_amount). It counts as used once the order is
// paid (redeem(), once per order) and is given back when that payment is refunded (release()).
final class Coupons
{
    // What a typed code becomes: upper case; letters, digits, - and _ only.
    public static function normalize(string $code): string
    {
        return strtoupper(substr((string) preg_replace('/[^A-Za-z0-9_-]/', '', $code), 0, 40));
    }

    public static function find(string $code): ?array
    {
        $code = self::normalize($code);
        if ($code === '') {
            return null;
        }
        $s = db()->prepare("SELECT * FROM coupons WHERE code = ?");
        $s->execute([$code]);
        return $s->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    // Whether any code could be typed for 'plan' or 'store' now, so the field is shown only then
    public static function offered(string $kind): bool
    {
        try {
            $s = db()->prepare("SELECT 1 FROM coupons WHERE is_active = 1 AND applies_to IN ('all', ?)
                AND (starts_at IS NULL OR starts_at <= NOW()) AND (ends_at IS NULL OR ends_at > NOW())
                AND (max_uses IS NULL OR times_used < max_uses) LIMIT 1");
            $s->execute([$kind]);
            return (bool) $s->fetchColumn();
        } catch (Throwable $e) {
            return false; // before the migration
        }
    }

    // The plans or products a code is limited to (ids); empty: all of them
    public static function ids($json): array
    {
        $a = json_decode((string) $json, true);
        return is_array($a) ? array_values(array_unique(array_map('intval', $a))) : [];
    }

    // A fixed code's amount in $currency, or null when it has none in it
    public static function amountIn(array $c, string $currency): ?float
    {
        $a = json_decode((string) ($c['amounts'] ?? ''), true);
        foreach (is_array($a) ? $a : [] as $k => $v) {
            if (strtoupper((string) $k) === strtoupper($currency) && is_numeric($v) && (float) $v > 0) {
                return round((float) $v, currency_decimals($currency));
            }
        }
        return null;
    }

    // Why $c can't be used, or null when it can. $kind: 'plan' or 'store'. $itemId: the plan or
    // product it's for (0: none, as in pay-as-you-go or a page's own items; null: not chosen yet).
    // $currency: null when not known yet. The buyer: $userId and/or $email.
    public static function problem(array $c, string $kind, ?int $itemId = null, ?string $currency = null, ?int $userId = null, ?string $email = null): ?string
    {
        $code = $c['code'];
        $now = time();
        if (!(int) $c['is_active'] || (!empty($c['starts_at']) && strtotime($c['starts_at']) > $now)) {
            return t("The code {code} isn't valid right now.", ['code' => $code]);
        }
        if (!empty($c['ends_at']) && strtotime($c['ends_at']) <= $now) {
            return t('The code {code} has ended.', ['code' => $code]);
        }
        if ($c['applies_to'] !== 'all' && $c['applies_to'] !== $kind) {
            return $kind === 'plan' ? t('The code {code} is for the store, not for plans.', ['code' => $code]) : t('The code {code} is for plans, not for the store.', ['code' => $code]);
        }
        if ($c['max_uses'] !== null && (int) $c['times_used'] >= (int) $c['max_uses']) {
            return t('The code {code} has been used up.', ['code' => $code]);
        }
        $only = self::ids($kind === 'plan' ? $c['plan_ids'] : $c['product_ids']);
        if ($itemId !== null && $only && !in_array($itemId, $only, true)) {
            return $kind === 'plan' ? t("The code {code} doesn't apply to this plan.", ['code' => $code]) : t("The code {code} doesn't apply to this item.", ['code' => $code]);
        }
        if ($currency !== null && $c['kind'] === 'fixed' && self::amountIn($c, $currency) === null) {
            return t("The code {code} doesn't work in {currency}.", ['code' => $code, 'currency' => strtoupper($currency)]);
        }
        $email = $email !== null ? strtolower(trim($email)) : null;
        if (($userId || $email) && $c['max_per_user'] !== null) {
            $s = db()->prepare("SELECT COUNT(*) FROM coupon_redemptions WHERE coupon_id = ? AND (user_id = ? OR email = ?)");
            $s->execute([$c['id'], $userId ?: 0, $email ?? '']);
            if ((int) $s->fetchColumn() >= (int) $c['max_per_user']) {
                return t("You've already used the code {code}.", ['code' => $code]);
            }
        }
        if ((int) $c['first_purchase'] && ($userId || $email) && self::hasBought($kind, $userId, $email)) {
            return t('The code {code} is for a first purchase.', ['code' => $code]);
        }
        return null;
    }

    private static function hasBought(string $kind, ?int $userId, ?string $email): bool
    {
        if ($kind === 'plan') {
            $s = db()->prepare("SELECT 1 FROM subscriptions WHERE user_id = ? AND status IN ('paid', 'refunded', 'disputed') LIMIT 1");
            $s->execute([$userId ?: 0]);
        } else {
            $s = db()->prepare("SELECT 1 FROM orders WHERE status IN ('paid', 'refunded') AND (user_id = ? OR buyer_email = ?) LIMIT 1");
            $s->execute([$userId ?: 0, $email ?? '']);
        }
        return (bool) $s->fetchColumn();
    }

    // What $c takes off $amount, in $currency: never more than the amount
    public static function discount(array $c, float $amount, string $currency): float
    {
        $off = $c['kind'] === 'fixed' ? (self::amountIn($c, $currency) ?? 0.0) : $amount * (float) $c['percent'] / 100;
        return round(min(max($off, 0.0), $amount), currency_decimals($currency));
    }

    // "20% off", or "RM 10 off" in $currency (all its amounts when no currency is given)
    public static function label(array $c, ?string $currency = null): string
    {
        if ($c['kind'] !== 'fixed') {
            return t('{pct}% off', ['pct' => rtrim(rtrim(number_format((float) $c['percent'], 2, '.', ''), '0'), '.')]);
        }
        if ($currency !== null && ($a = self::amountIn($c, $currency)) !== null) {
            return t('{amount} off', ['amount' => format_currency($a, $currency)]);
        }
        $all = json_decode((string) $c['amounts'], true);
        $parts = [];
        foreach (is_array($all) ? $all : [] as $k => $v) {
            if (is_numeric($v) && (float) $v > 0) {
                $parts[] = format_currency((float) $v, (string) $k);
            }
        }
        return t('{amount} off', ['amount' => $parts ? implode(' / ', $parts) : '0']);
    }

    // A paid order that used a code: count the use, once per order
    public static function redeem($couponId, string $kind, string $orderNumber, $userId, $email, $off, $currency): void
    {
        if (!$couponId) {
            return;
        }
        try {
            $ins = db()->prepare("INSERT IGNORE INTO coupon_redemptions (coupon_id, kind, order_number, user_id, email, amount_off, currency_code) VALUES (?, ?, ?, ?, ?, ?, ?)");
            $ins->execute([(int) $couponId, $kind, $orderNumber, $userId ? (int) $userId : null, $email ? strtolower(trim((string) $email)) : null, (float) $off, $currency]);
            if ($ins->rowCount() > 0) {
                db()->prepare("UPDATE coupons SET times_used = times_used + 1 WHERE id = ?")->execute([(int) $couponId]);
            }
        } catch (Throwable $e) {
            logSystemError('warning', 'Counting the code used on ' . $orderNumber . ': ' . $e->getMessage(), __FILE__, __LINE__);
        }
    }

    // A refunded order gives its use back
    public static function release(string $kind, string $orderNumber): void
    {
        try {
            $s = db()->prepare("SELECT id, coupon_id FROM coupon_redemptions WHERE kind = ? AND order_number = ?");
            $s->execute([$kind, $orderNumber]);
            if ($r = $s->fetch(PDO::FETCH_ASSOC)) {
                db()->prepare("DELETE FROM coupon_redemptions WHERE id = ?")->execute([$r['id']]);
                db()->prepare("UPDATE coupons SET times_used = GREATEST(times_used - 1, 0) WHERE id = ?")->execute([$r['coupon_id']]);
            }
        } catch (Throwable $e) {
            logSystemError('warning', 'Giving back the code used on ' . $orderNumber . ': ' . $e->getMessage(), __FILE__, __LINE__);
        }
    }

    // The code a member applied on their plan page (kept in their session), when it can still be used
    public static function forPlans(?array $user = null): ?array
    {
        $user ??= auth();
        $code = (string) ($_SESSION['plan_coupon'] ?? '');
        if ($code === '' || !$user) {
            return null;
        }
        $c = self::find($code);
        if (!$c || self::problem($c, 'plan', null, null, (int) $user['id'], $user['email'] ?? null) !== null) {
            unset($_SESSION['plan_coupon']);
            return null;
        }
        return $c;
    }
}
