<?php

// Plan limits (Admin > Plans > Limits) and each member's Usage page. The rules are in
// services/Limits.php; the helpers your code calls (plan_limit, usage_try...) in helpers.php.
class LimitController
{
    // The grid's columns, tier => label, in order. With billing off, one column for everyone.
    public static function tiers(): array
    {
        if (setting('billing_enabled', '1') !== '1') {
            return ['paid' => 'Everyone'];
        }
        $cols = ['free' => 'Free'];
        foreach (db()->query("SELECT id, name, is_active FROM subscription_plans ORDER BY id")->fetchAll(PDO::FETCH_ASSOC) as $p) {
            $cols[Limits::planTier((int) $p['id'])] = $p['name'] . ((int) $p['is_active'] ? '' : ' (inactive)');
        }
        $cols['paid'] = setting('pricing_model', 'flexible') === 'fixed' ? 'Other paid access' : 'Pay as you go';
        return $cols;
    }

    // A value as the activity log shows it
    private static function shown(array $def, ?int $v): string
    {
        if ($def['kind'] === 'switch') {
            return $v === null || $v > 0 ? 'on' : 'off';
        }
        return $v === null ? 'no limit' : number_format($v);
    }

    public function index()
    {
        view('admin/limits', [
            'limits' => array_values(Limits::all()),
            'tiers' => self::tiers(),
            'unlisted' => Limits::unlisted(),
        ]);
    }

    public function create()
    {
        $label = trim((string) ($_POST['label'] ?? ''));
        $key = strtolower(trim((string) ($_POST['key'] ?? '')));
        if ($key === '') {
            $key = trim((string) preg_replace('/[^a-z0-9]+/', '_', strtolower($label)), '_');
            $key = substr($key, 0, 40);
        }
        $kind = (string) ($_POST['kind'] ?? 'monthly');
        $back = url('admin/limits');
        if ($label === '' || mb_strlen($label) > 100) {
            redirect_with($back, 'error', 'Give the limit a name of up to 100 characters, the way members will read it ("API calls").');
        }
        if (!preg_match(Limits::KEY_PATTERN, $key)) {
            redirect_with($back, 'error', 'The key is the name your code uses: up to 40 lowercase letters, digits and _, starting with a letter (api_calls).');
        }
        if (!isset(Limits::KINDS[$kind])) {
            $kind = 'monthly';
        }
        if (Limits::find($key)) {
            redirect_with($back, 'error', "There's already a limit with the key $key.");
        }
        $sort = (int) db()->query("SELECT COALESCE(MAX(sort), 0) + 1 FROM plan_limits")->fetchColumn();
        db()->prepare("INSERT INTO plan_limits (`key`, label, kind, on_cards, sort) VALUES (?, ?, ?, ?, ?)")
            ->execute([$key, $label, $kind, empty($_POST['on_cards']) ? 0 : 1, $sort]);
        $id = (int) db()->lastInsertId();
        Limits::forget();
        admin_log('limit.created', ['limit', $id, $label], ['key' => $key, 'kind' => Limits::KINDS[$kind]]);
        redirect_with($back . '#limit-' . $key, 'success', $kind === 'switch'
            ? "Added $label, on for everyone. Untick the plans that don't include it, then save."
            : "Added $label, with no limit yet. Type what each plan includes, then save.");
    }

    public function save()
    {
        $tiers = self::tiers();
        $before = [];
        $after = [];
        $bad = false;
        $db = db();
        $set = $db->prepare("INSERT INTO plan_limit_values (limit_id, tier, value) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE value = ?");
        $clear = $db->prepare("DELETE FROM plan_limit_values WHERE limit_id = ? AND tier = ?");
        $db->beginTransaction();
        try {
            foreach (Limits::all() as $key => $def) {
                $id = (int) $def['id'];
                $label = trim((string) ($_POST['label'][$id] ?? $def['label']));
                $label = $label === '' ? $def['label'] : mb_substr($label, 0, 100);
                $onCards = isset($_POST['on_cards'][$id]) ? ((string) $_POST['on_cards'][$id] === '1' ? 1 : 0) : (int) $def['on_cards'];
                $before[$def['label'] . ' · name'] = $def['label'];
                $after[$def['label'] . ' · name'] = $label;
                $before[$def['label'] . ' · on plan cards'] = (int) $def['on_cards'] ? 'yes' : 'no';
                $after[$def['label'] . ' · on plan cards'] = $onCards ? 'yes' : 'no';
                if ($label !== $def['label'] || $onCards !== (int) $def['on_cards']) {
                    $db->prepare("UPDATE plan_limits SET label = ?, on_cards = ? WHERE id = ?")->execute([$label, $onCards, $id]);
                }
                foreach ($tiers as $tier => $tierLabel) {
                    if (!isset($_POST['v'][$id]) || !is_array($_POST['v'][$id]) || !array_key_exists($tier, $_POST['v'][$id])) {
                        continue;
                    }
                    $raw = $_POST['v'][$id][$tier];
                    $old = Limits::tierValue($def, $tier);
                    if ($def['kind'] === 'switch') {
                        $new = (string) $raw === '1' ? null : 0;
                    } else {
                        $raw = str_replace([',', ' ', '_'], '', trim((string) $raw));
                        if ($raw === '') {
                            $new = null;
                        } elseif (!ctype_digit($raw)) {
                            $bad = true;
                            continue;
                        } else {
                            $raw = ltrim($raw, '0');
                            $new = strlen($raw) > 13 ? Limits::MAX : min(Limits::MAX, (int) $raw);
                        }
                    }
                    if ($new === null) {
                        $clear->execute([$id, $tier]);
                    } else {
                        $set->execute([$id, $tier, $new, $new]);
                    }
                    $before[$def['label'] . ' · ' . $tierLabel] = self::shown($def, $old);
                    $after[$def['label'] . ' · ' . $tierLabel] = self::shown($def, $new);
                }
            }
            $db->commit();
        } catch (Throwable $e) {
            $db->rollBack();
            throw $e;
        }
        Limits::forget();
        if ($changes = admin_log_changes($before, $after)) {
            admin_log('limits.updated', ['limits', 0, 'the plan limits'], ['changes' => $changes]);
        }
        redirect_with(url('admin/limits'), $bad ? 'error' : 'success', $bad
            ? 'Saved, except boxes that weren\'t a whole number of 0 or more: they kept their value. Leave a box empty for no limit.'
            : 'Saved the plan limits.');
    }

    public function delete($id)
    {
        $s = db()->prepare("SELECT * FROM plan_limits WHERE id = ?");
        $s->execute([(int) $id]);
        $def = $s->fetch(PDO::FETCH_ASSOC);
        if ($def) {
            db()->prepare("DELETE FROM plan_limits WHERE id = ?")->execute([(int) $id]);
            Limits::forget();
            admin_log('limit.deleted', ['limit', (int) $id, $def['label']], ['key' => $def['key']]);
        }
        redirect_with(url('admin/limits'), 'success', $def
            ? 'Removed ' . $def['label'] . '. It has no limit now. What members used stays counted, should you add it back with the same key.'
            : 'That limit was already gone.');
    }

    // Admin > Users > Edit: start a member's count for this period again
    public function resetUsage($id)
    {
        $user = User::find((int) $id);
        $key = strtolower(trim((string) ($_POST['key'] ?? '')));
        if (!$user || !preg_match(Limits::KEY_PATTERN, $key)) {
            abort(404);
        }
        Limits::reset($key, (int) $user['id']);
        admin_log('usage.reset', ['user', (int) $user['id'], $user['email']], ['limit' => (Limits::find($key)['label'] ?? $key)]);
        redirect_with(url('admin/users/edit/' . (int) $user['id']) . '#usage', 'success', 'Their count of ' . (Limits::find($key)['label'] ?? $key) . ' starts again from 0.');
    }

    // The member's own Usage page
    public function usage()
    {
        if (!Limits::any()) {
            redirect(url('dashboard'));
        }
        $user = auth();
        view('usage/index', [
            'items' => Limits::overview($user),
            'planLabel' => self::planLabel($user),
            'billing' => setting('billing_enabled', '1') === '1',
        ]);
    }

    // Where a member's limits come from, in words: "Pro", "Studio, shared by Lindqvist Studio",
    // "Free". Empty while billing is off.
    public static function planLabel(array $user): string
    {
        if (setting('billing_enabled', '1') !== '1') {
            return '';
        }
        $name = function ($planId) {
            if (!empty($planId)) {
                $s = db()->prepare("SELECT name FROM subscription_plans WHERE id = ?");
                $s->execute([(int) $planId]);
                if ($n = $s->fetchColumn()) {
                    return (string) $n;
                }
            }
            return t('Paid access');
        };
        $parts = [];
        if (Teams::ownAccess($user)) {
            $parts[] = $name($user['plan_id'] ?? null);
        }
        $team = team_access_for($user);
        if ($team !== null && $team['active']) {
            $s = db()->prepare("SELECT plan_id FROM users WHERE id = ?");
            $s->execute([$team['owner_id']]);
            $parts[] = t('{plan}, shared by {team}', ['plan' => $name($s->fetchColumn() ?: null), 'team' => $team['team']]);
        }
        return $parts ? implode(' + ', $parts) : t('Free');
    }
}
