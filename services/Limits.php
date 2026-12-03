<?php

// Plan limits: what each plan includes, and how much of it each member has used.
//
// The admin lists the limits under Admin > Plans > Limits. Each has a key your code uses and a kind:
//   - monthly  a number that starts again on the 1st of each month (API calls, exports, messages)
//   - total    a number in all, which your code counts up and down (projects, boards, storage in MB)
//   - switch   a feature that's on or off (custom domain, priority support)
// and a value for each plan, for members with no plan ("Free"), and for paid access that isn't a
// plan (pay as you go, lifetime access, or everyone while billing is off). An empty value is no limit.
//
// A member's limits come from their plan while their access lasts and from the team plan they hold a
// seat on, the more generous of the two; with neither, the Free column. Admins have no limits. Each person on a team has a
// count of their own. A key the admin hasn't listed has no limit, but its use is still counted, so
// the numbers are there when they add it.
//
// In code: plan_limit('projects'), plan_allows('custom_domain'), usage_try('api_calls') (false, and
// nothing counted, when it would go over), usage_add('storage_mb', $n), usage_set('projects', $n),
// usage_left('api_calls'), and limit_reached('api_calls') for the page that says so.
final class Limits
{
    public const KINDS = ['monthly' => 'Each month', 'total' => 'In all', 'switch' => 'On or off'];
    public const KEY_PATTERN = '/^[a-z][a-z0-9_]{0,39}$/';
    public const MAX = 1000000000000; // the largest value the admin can type

    // Keys LaunchX counts on its own once the admin lists them: key => [name, kind, what it counts]
    public const BUILT_IN = [
        'api_requests' => ['API requests', 'monthly', "Calls to the developer API with a member's key (admin keys don't count)"],
        'support_tickets' => ['Support tickets', 'monthly', 'Support tickets a member opens'],
    ];

    private static ?array $defs = null;   // key => row
    private static ?array $values = null; // limit_id => [tier => value|null]

    public static function forget(): void
    {
        self::$defs = null;
        self::$values = null;
    }

    // Every limit the admin listed, key => row (id, key, label, kind, on_cards, sort), in their order.
    public static function all(): array
    {
        if (self::$defs === null) {
            self::$defs = [];
            try {
                foreach (db()->query("SELECT * FROM plan_limits ORDER BY sort, id")->fetchAll(PDO::FETCH_ASSOC) as $r) {
                    self::$defs[$r['key']] = $r;
                }
            } catch (Throwable $e) {
                // before the migration
            }
        }
        return self::$defs;
    }

    public static function find(string $key): ?array
    {
        return self::all()[$key] ?? null;
    }

    public static function any(): bool
    {
        return self::all() !== [];
    }

    // limit_id => [tier => value]; a missing tier is no limit
    private static function values(): array
    {
        if (self::$values === null) {
            self::$values = [];
            try {
                foreach (db()->query("SELECT limit_id, tier, value FROM plan_limit_values")->fetchAll(PDO::FETCH_ASSOC) as $r) {
                    self::$values[(int) $r['limit_id']][$r['tier']] = $r['value'] === null ? null : (int) $r['value'];
                }
            } catch (Throwable $e) {
            }
        }
        return self::$values;
    }

    // The value a column gives a limit: a number, or null for no limit (a switch: 1 on, 0 off).
    public static function tierValue(array $def, string $tier): ?int
    {
        $v = self::values()[(int) $def['id']] ?? [];
        return array_key_exists($tier, $v) ? $v[$tier] : null;
    }

    // The columns: 'free', 'paid' (access without a plan) and 'p<id>' for each plan.
    public static function planTier(int $planId): string
    {
        return 'p' . $planId;
    }

    // Which columns apply to a user row: their own plan while it lasts, a team seat's plan, else free.
    public static function tiersOf(array $user): array
    {
        if (setting('billing_enabled', '1') !== '1') {
            return ['paid'];
        }
        $tiers = [];
        $planOf = function ($planId) {
            if (empty($planId)) {
                return 'paid';
            }
            static $exists = [];
            $planId = (int) $planId;
            if (!array_key_exists($planId, $exists)) {
                $s = db()->prepare("SELECT 1 FROM subscription_plans WHERE id = ?");
                $s->execute([$planId]);
                $exists[$planId] = (bool) $s->fetchColumn();
            }
            return $exists[$planId] ? self::planTier($planId) : 'paid';
        };
        $ownOn = (int) ($user['extension'] ?? 0) === 1 || (!empty($user['expires_at']) && strtotime((string) $user['expires_at']) > time());
        if ($ownOn) {
            $tiers[] = $planOf($user['plan_id'] ?? null);
        }
        $team = team_access_for($user);
        if ($team !== null && $team['active']) {
            $s = db()->prepare("SELECT plan_id FROM users WHERE id = ?");
            $s->execute([$team['owner_id']]);
            $tiers[] = $planOf($s->fetchColumn() ?: null);
        }
        return $tiers ? array_values(array_unique($tiers)) : ['free'];
    }

    // A user's limit for a key: a number, or null for no limit. The most generous of their columns.
    // Admins have none (to see a member's, sign in as them from Admin > Users).
    public static function limitFor(string $key, array $user): ?int
    {
        $def = self::find($key);
        if ($def === null || ($user['role'] ?? '') === 'Admin') {
            return null;
        }
        $best = 0;
        foreach (self::tiersOf($user) as $tier) {
            $v = self::tierValue($def, $tier);
            if ($v === null) {
                return null;
            }
            $best = max($best, $v);
        }
        return $best;
    }

    // For LaunchX's own counts: true when the key isn't listed (nothing to limit or count), or when
    // one more fits (and is counted).
    public static function builtIn(string $key, array $user): bool
    {
        return self::find($key) === null || empty($user['id']) || self::tryUse($key, 1, $user);
    }

    public static function allows(string $key, array $user): bool
    {
        $limit = self::limitFor($key, $user);
        return $limit === null || $limit > 0;
    }

    // The count a key is kept in now: this month's for a monthly limit (and a key that isn't
    // listed), 'all' for the rest.
    public static function period(string $key): string
    {
        $def = self::find($key);
        return $def === null || $def['kind'] === 'monthly' ? date('Y-m') : 'all';
    }

    // When a monthly count starts again (the 1st of next month, 00:00 server time), or null.
    public static function resetsAt(string $key): ?string
    {
        $def = self::find($key);
        if ($def !== null && $def['kind'] !== 'monthly') {
            return null;
        }
        return date('Y-m-d H:i:s', mktime(0, 0, 0, (int) date('n') + 1, 1, (int) date('Y')));
    }

    public static function used(string $key, int $userId): int
    {
        $s = db()->prepare("SELECT used FROM usage_counters WHERE user_id = ? AND limit_key = ? AND period = ?");
        $s->execute([$userId, $key, self::period($key)]);
        return (int) ($s->fetchColumn() ?: 0);
    }

    // Count $n uses if they fit in the user's limit. False, with nothing counted, when they don't.
    public static function tryUse(string $key, int $n, array $user): bool
    {
        $n = max(0, $n);
        $userId = (int) $user['id'];
        $limit = self::limitFor($key, $user);
        if ($limit === null) {
            self::add($key, $n, $user);
            return true;
        }
        if ($n === 0) {
            return self::used($key, $userId) <= $limit;
        }
        $period = self::period($key);
        // One statement: a new count when $n fits, else 1 more only while it stays within the limit
        $s = db()->prepare("INSERT INTO usage_counters (user_id, limit_key, period, used) SELECT ?, ?, ?, ? FROM DUAL WHERE ? <= ?
            ON DUPLICATE KEY UPDATE used = IF(used + ? <= ?, used + ?, used)");
        $s->execute([$userId, $key, $period, $n, $n, $limit, $n, $limit, $n]);
        $ok = $s->rowCount() > 0;
        $used = self::used($key, $userId);
        if (!$ok || $used >= $limit) {
            self::reached($key, $user, $limit, $used);
        }
        return $ok;
    }

    // Count $n uses whatever the limit (negative gives some back; never below 0). The new count.
    public static function add(string $key, int $n, array $user): int
    {
        $userId = (int) $user['id'];
        $period = self::period($key);
        db()->prepare("INSERT INTO usage_counters (user_id, limit_key, period, used) VALUES (?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE used = GREATEST(0, used + ?)")->execute([$userId, $key, $period, max(0, $n), $n]);
        return self::after($key, $user);
    }

    // Set the count to what your code counted itself (the projects a member has now, say).
    public static function set(string $key, int $value, array $user): int
    {
        $userId = (int) $user['id'];
        $value = max(0, $value);
        db()->prepare("INSERT INTO usage_counters (user_id, limit_key, period, used) VALUES (?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE used = ?")->execute([$userId, $key, self::period($key), $value, $value]);
        return self::after($key, $user);
    }

    // After a count changed: tell the member when it reached the limit, and let them be told again
    // once it's back under.
    private static function after(string $key, array $user): int
    {
        $used = self::used($key, (int) $user['id']);
        $limit = self::limitFor($key, $user);
        if ($limit !== null && $used >= $limit) {
            self::reached($key, $user, $limit, $used);
        } elseif ($limit === null || $used < $limit) {
            db()->prepare("UPDATE usage_counters SET notified_at = NULL WHERE user_id = ? AND limit_key = ? AND period = ? AND notified_at IS NOT NULL")
                ->execute([(int) $user['id'], $key, self::period($key)]);
        }
        return $used;
    }

    // Start a member's count for this period again (Admin > Users).
    public static function reset(string $key, int $userId): void
    {
        db()->prepare("DELETE FROM usage_counters WHERE user_id = ? AND limit_key = ? AND period = ?")
            ->execute([$userId, $key, self::period($key)]);
    }

    // The first time in a period a member reaches a limit of more than 0: the "usage_limit_reached"
    // email and the usage.limit_reached webhook. Once per period, again after it went back under.
    private static function reached(string $key, array $user, int $limit, int $used): void
    {
        $def = self::find($key);
        if ($def === null || $limit <= 0 || $def['kind'] === 'switch') {
            return;
        }
        $userId = (int) $user['id'];
        $period = self::period($key);
        db()->prepare("INSERT IGNORE INTO usage_counters (user_id, limit_key, period, used) VALUES (?, ?, ?, 0)")->execute([$userId, $key, $period]);
        $s = db()->prepare("UPDATE usage_counters SET notified_at = NOW() WHERE user_id = ? AND limit_key = ? AND period = ? AND notified_at IS NULL");
        $s->execute([$userId, $key, $period]);
        if ($s->rowCount() === 0) {
            return;
        }
        $resets = self::resetsAt($key);
        Webhooks::event('usage.limit_reached', [
            'user' => Webhooks::userById($userId),
            'limit' => ['key' => $key, 'name' => $def['label'], 'kind' => $def['kind'], 'value' => $limit],
            'used' => $used,
            'period' => $period,
            'resets_at' => $resets ? date('c', strtotime($resets)) : null,
        ]);
        $row = User::find($userId);
        if (!$row || empty($row['email'])) {
            return;
        }
        $billing = setting('billing_enabled', '1') === '1';
        $data = with_locale(user_locale($row), fn() => [
            'name' => $row['name'] ?? '',
            'limit_name' => $def['label'],
            'limit' => number_format($limit),
            'used' => number_format($used),
            'when' => $resets
                ? t('It starts again on {date}.', ['date' => local_date($resets, 'M j, Y', $row)])
                : t('Free some up, or move to a plan with more.'),
            'action_url' => url($billing ? 'subscription' : 'usage'),
            'action_text' => $billing ? t('See plans') : t('See your usage'),
        ]);
        send_template_mail_bg($row['email'], 'usage_limit_reached', $data);
    }

    // One key for a member: their limit, how much they used and what's left. A key that isn't
    // listed has no limit (and counts by the month).
    public static function item(string $key, array $user): array
    {
        $def = self::find($key) ?? ['key' => $key, 'label' => $key, 'kind' => 'monthly'];
        $switch = $def['kind'] === 'switch';
        $limit = self::limitFor($key, $user);
        $used = $switch || empty($user['id']) ? 0 : self::used($key, (int) $user['id']);
        return [
            'key' => $key,
            'name' => $def['label'],
            'kind' => $def['kind'],
            'limit' => $limit,
            'used' => $used,
            'left' => $switch || $limit === null ? null : max(0, $limit - $used),
            'on' => $limit === null || $limit > 0,
            // A limit of 0 is "not in your plan", like a switch that's off: no percentage
            'percent' => !$switch && $limit !== null && $limit > 0 ? min(100, (int) floor($used * 100 / $limit)) : null,
            'resets_at' => $switch ? null : self::resetsAt($key),
        ];
    }

    // Each listed limit for a member, for their Usage page and the API.
    public static function overview(array $user): array
    {
        return array_map(fn($key) => self::item((string) $key, $user), array_keys(self::all()));
    }

    // What a column includes, for the API: [key, name, kind, limit (null: no limit), included].
    public static function forTier(string $tier): array
    {
        $out = [];
        foreach (self::all() as $key => $def) {
            $v = self::tierValue($def, $tier);
            $out[] = ['key' => $key, 'name' => $def['label'], 'kind' => $def['kind'],
                'limit' => $def['kind'] === 'switch' ? null : $v, 'included' => $v === null || $v > 0];
        }
        return $out;
    }

    // The lines a plan card shows for a column (limits marked for the cards), as plain text.
    public static function cardLines(string $tier): array
    {
        $lines = [];
        foreach (self::all() as $def) {
            if (!(int) $def['on_cards']) {
                continue;
            }
            $v = self::tierValue($def, $tier);
            $label = $def['label'];
            if ($def['kind'] === 'switch') {
                if ($v === null || $v > 0) {
                    $lines[] = $label;
                }
                continue;
            }
            if ($v === 0) {
                continue; // not in this plan
            }
            if ($v === null) {
                $lines[] = t('{label}: unlimited', ['label' => $label]);
            } elseif ($def['kind'] === 'monthly') {
                $lines[] = t('{label}: {n} a month', ['label' => $label, 'n' => number_format($v)]);
            } else {
                $lines[] = t('{label}: {n}', ['label' => $label, 'n' => number_format($v)]);
            }
        }
        return $lines;
    }

    // Keys your code counted that aren't listed (so they have no limit yet).
    public static function unlisted(): array
    {
        try {
            $keys = db()->query("SELECT DISTINCT limit_key FROM usage_counters ORDER BY limit_key")->fetchAll(PDO::FETCH_COLUMN);
        } catch (Throwable $e) {
            return [];
        }
        return array_values(array_diff($keys, array_keys(self::all())));
    }

    // A member's counts for their data download and the admin: [key, period, used] newest first.
    public static function history(int $userId, int $months = 12): array
    {
        $s = db()->prepare("SELECT limit_key, period, used, updated_at FROM usage_counters WHERE user_id = ?
            AND (period = 'all' OR period >= ?) ORDER BY period = 'all' DESC, period DESC, limit_key");
        $s->execute([$userId, date('Y-m', strtotime('first day of -' . max(0, $months - 1) . ' month'))]);
        return $s->fetchAll(PDO::FETCH_ASSOC);
    }

    // Monthly counts older than 13 months go (cron).
    public static function prune(): void
    {
        try {
            db()->prepare("DELETE FROM usage_counters WHERE period <> 'all' AND period < ?")
                ->execute([date('Y-m', strtotime('first day of -13 month'))]);
        } catch (Throwable $e) {
        }
    }
}
