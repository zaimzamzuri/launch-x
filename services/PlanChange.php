<?php

// Changing plans while paid time is left. The unused days of the current plan are worth what the
// member paid for them, and that comes off the new plan's price: they pay the difference and the new
// plan starts today. When the credit covers the new plan, the switch is free and they get as many
// whole days of it as the credit buys. Only money really paid counts: free trials, days an admin
// gave and what discount codes took off are worth nothing, so a credit is never more than was paid.
//
// A member whose plan renews by itself with Stripe switches through Stripe instead, which works out
// the same for its own subscriptions (SubscriptionController::stripeChange).
final class PlanChange
{
    public const MAX_DAYS = 36500;

    // What the unused days of a member's current plan are worth in $currency, or null when nothing:
    // ['plan_id', 'plan' => its name, 'days' => the days left that were paid for (a part day counts as
    //  one, as the plan page counts them), 'credit', 'kept' => whole days left that weren't paid for
    //  (given by an admin, a trial's...), which a switch keeps as days on top of the new plan,
    //  'expires_at']. Time is counted to the second, the way Stripe prorates.
    public static function credit(int $userId, string $currency): ?array
    {
        if (setting('pricing_model', 'flexible') !== 'fixed') {
            return null;
        }
        $u = db()->prepare("SELECT plan_id, expires_at, grace_from FROM users WHERE id = ?");
        $u->execute([$userId]);
        $u = $u->fetch(PDO::FETCH_ASSOC);
        if (!$u || empty($u['plan_id']) || empty($u['expires_at'])) {
            return null;
        }
        $now = time();
        // In a grace period after a failed renewal, the days after grace_from weren't paid for
        $paidThrough = strtotime((string) ($u['grace_from'] ?: $u['expires_at']));
        $left = $paidThrough - $now; // seconds
        if ($left <= 0) {
            return null;
        }
        $planId = (int) $u['plan_id'];
        $currency = strtoupper($currency);

        // The payments for this plan since the member moved to it, newest first: the days left are
        // the ones bought last. A payment's days are worth what it cost (as the price was shown: with
        // the tax when prices include it, without when tax is added), with any credit it used, and
        // none of them can still be unused once its own period is over.
        $rows = db()->prepare("SELECT plan_id, plan_name, amount, tax_amount, tax_included, credit_amount, duration_days, currency_code, expires_at, created_at
            FROM subscriptions WHERE user_id = ? AND status = 'paid' ORDER BY id DESC LIMIT 100");
        $rows->execute([$userId]);
        $credit = 0.0;
        $counted = 0; // seconds
        $name = null;
        foreach ($rows->fetchAll(PDO::FETCH_ASSOC) as $r) {
            if ((int) $r['plan_id'] !== $planId || row_currency($r) !== $currency) {
                break; // another plan (or currency) before this one: older payments were for that
            }
            $name = $name ?? (string) $r['plan_name'];
            $days = (int) $r['duration_days'];
            if ($days <= 0) {
                continue;
            }
            // Where its days end: kept since 1.9.0; for older payments, as if they started when paid
            $end = !empty($r['expires_at']) ? strtotime((string) $r['expires_at']) : strtotime((string) $r['created_at']) + $days * 86400;
            if ($end <= $now) {
                break; // used up, and so are the ones before it
            }
            $unused = max(0, min($days * 86400, $end - $now, $left - $counted));
            $tax = (int) ($r['tax_included'] ?? 0) === 1 ? 0.0 : (float) ($r['tax_amount'] ?? 0);
            $value = max(0.0, (float) $r['amount'] - $tax + (float) ($r['credit_amount'] ?? 0));
            $credit += $value * $unused / ($days * 86400);
            $counted += $unused;
            if ($counted >= $left) {
                break;
            }
        }
        $dp = currency_decimals($currency);
        $credit = floor($credit * 10 ** $dp + 1e-6) / 10 ** $dp; // never a cent more than was paid
        if ($credit <= 0) {
            return null;
        }
        $p = db()->prepare("SELECT name FROM subscription_plans WHERE id = ?");
        $p->execute([$planId]);
        return [
            'plan_id' => $planId,
            'plan' => (string) ($p->fetchColumn() ?: $name),
            'days' => (int) ceil($counted / 86400),
            'credit' => $credit,
            'kept' => (int) floor(max(0, $left - $counted) / 86400),
            'expires_at' => (string) $u['expires_at'],
        ];
    }

    // What moving a member to $plan costs now, in $currency, with the discount code $coupon (already
    // checked for this plan) or null. Null when it isn't a switch with credit: no paid time left on
    // another plan, or a code that pays for all of it. Then the plan is bought as usual and its days
    // are added to any the member has. Otherwise:
    // ['credit' => credit(), 'price' => the plan's price after its sale, 'discount' => what the code
    //  takes off, 'coupon' => the code used (null when the credit covers the price without it, so
    //  it's kept for later), 'net' => what's left to pay, before tax as prices are, 'free' => bool,
    //  'days' => days of the new plan from today, 'until' => the new end date, with the days left
    //  that weren't paid for kept on top]
    public static function quote(int $userId, array $plan, string $currency, ?array $coupon = null): ?array
    {
        if (self::stripeSubscription($userId) !== null) {
            return null;
        }
        $credit = self::credit($userId, $currency);
        if (!$credit || $credit['plan_id'] === (int) $plan['id']) {
            return null;
        }
        $dp = currency_decimals($currency);
        $price = round((float) plan_offer($plan, $currency)['price'], $dp);
        $days = max(1, (int) $plan['duration_days']);
        if ($price <= 0) {
            return null;
        }
        $discount = 0.0;
        if ($credit['credit'] < $price && $coupon) {
            $discount = round(min($price, Coupons::discount($coupon, $price, $currency)), $dp);
            if ($price - $discount <= 0) {
                return null;
            }
        } else {
            $coupon = null;
        }
        $after = round($price - $discount, $dp);
        $out = ['credit' => $credit, 'price' => $price, 'discount' => $discount, 'coupon' => $discount > 0 ? $coupon : null];
        if ($credit['credit'] >= $after) {
            // The credit pays for the new plan, and more: as many whole days of it as it buys
            $out += ['net' => 0.0, 'free' => true, 'days' => min(self::MAX_DAYS, max($days, (int) floor($credit['credit'] * $days / $after + 1e-9)))];
        } else {
            $out += ['net' => round($after - $credit['credit'], $dp), 'free' => false, 'days' => $days];
        }
        $out['until'] = date('Y-m-d H:i:s', strtotime('+' . ($out['days'] + $credit['kept']) . ' days'));
        return $out;
    }

    // The Stripe subscription a member's plan renews with, or null when it doesn't renew by itself
    public static function stripeSubscription(int $userId): ?string
    {
        $u = db()->prepare("SELECT auto_renew, expires_at FROM users WHERE id = ?");
        $u->execute([$userId]);
        $u = $u->fetch(PDO::FETCH_ASSOC);
        if (!$u || (int) $u['auto_renew'] !== 1 || empty($u['expires_at']) || strtotime((string) $u['expires_at']) <= time()) {
            return null;
        }
        $s = db()->prepare("SELECT stripe_subscription_id FROM subscriptions WHERE user_id = ? AND stripe_subscription_id IS NOT NULL ORDER BY id DESC LIMIT 1");
        $s->execute([$userId]);
        return ((string) $s->fetchColumn()) ?: null;
    }

    // How many people on the member's team would lose their seat on $plan (the ones who joined last)
    public static function seatsLost(array $user, array $plan): int
    {
        if (!class_exists('Teams', false) || !Teams::enabled()) {
            return 0;
        }
        $team = Teams::ofOwner((int) $user['id']);
        if (!$team) {
            return 0;
        }
        $s = db()->prepare("SELECT COUNT(*) FROM team_members WHERE team_id = ? AND joined_at IS NOT NULL");
        $s->execute([(int) $team['id']]);
        $joined = (int) $s->fetchColumn();
        $now = min($joined, Teams::seatsOf($user) - 1);
        $then = min($joined, max(1, min(Teams::MAX_SEATS, (int) ($plan['seats'] ?? 1))) - 1);
        return max(0, $now - $then);
    }
}
