<?php
// Admin > Discount codes: make, change and delete the codes members type on their plan page and
// buyers type at the store's checkout. services/Coupons.php checks and counts them.
class CouponController
{
    public function index()
    {
        $coupons = db()->query("SELECT * FROM coupons ORDER BY is_active DESC, created_at DESC, id DESC")->fetchAll(PDO::FETCH_ASSOC);
        view('admin/coupons/index', ['coupons' => $coupons]);
    }

    public function create()
    {
        $errors = [];
        $coupon = null;
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            [$coupon, $errors] = $this->read(null);
            if (!$errors) {
                $cols = array_keys($coupon);
                db()->prepare("INSERT INTO coupons (" . implode(', ', $cols) . ") VALUES (" . implode(', ', array_fill(0, count($cols), '?')) . ")")
                    ->execute(array_values($coupon));
                $id = (int) db()->lastInsertId();
                admin_log('coupon.created', ['coupon', $id, $coupon['code']], ['discount' => with_locale('en', fn() => Coupons::label($coupon))]);
                redirect_with(url('admin/coupons'), 'success', 'The code ' . $coupon['code'] . ' is ready.');
            }
        }
        view('admin/coupons/form', ['coupon' => $coupon, 'errors' => $errors, 'id' => null, 'redemptions' => [],
            'plans' => $this->plans(), 'products' => $this->products()]);
    }

    public function edit($id)
    {
        $current = $this->find((int) $id);
        $errors = [];
        $coupon = $current;
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            [$coupon, $errors] = $this->read($current);
            if (!$errors) {
                $sets = implode(', ', array_map(fn($c) => "$c = ?", array_keys($coupon)));
                db()->prepare("UPDATE coupons SET $sets WHERE id = ?")->execute([...array_values($coupon), $current['id']]);
                if ($changes = admin_log_changes($current, $coupon)) {
                    admin_log('coupon.updated', ['coupon', $current['id'], $coupon['code']], ['changes' => $changes]);
                }
                redirect_with(url('admin/coupons'), 'success', 'The code ' . $coupon['code'] . ' was saved.');
            }
        }
        $s = db()->prepare("SELECT r.*, u.name AS user_name FROM coupon_redemptions r LEFT JOIN users u ON u.id = r.user_id
            WHERE r.coupon_id = ? ORDER BY r.created_at DESC, r.id DESC LIMIT 25");
        $s->execute([$current['id']]);
        view('admin/coupons/form', ['coupon' => $coupon, 'errors' => $errors, 'id' => (int) $current['id'], 'redemptions' => $s->fetchAll(PDO::FETCH_ASSOC),
            'plans' => $this->plans(), 'products' => $this->products()]);
    }

    public function delete($id)
    {
        $c = $this->find((int) $id);
        db()->prepare("DELETE FROM coupons WHERE id = ?")->execute([$c['id']]);
        admin_log('coupon.deleted', ['coupon', $c['id'], $c['code']], ['used' => (int) $c['times_used']]);
        redirect_with(url('admin/coupons'), 'success', 'The code ' . $c['code'] . ' was deleted. Orders that used it still show it.');
    }

    private function find(int $id): array
    {
        $s = db()->prepare("SELECT * FROM coupons WHERE id = ?");
        $s->execute([$id]);
        $c = $s->fetch(PDO::FETCH_ASSOC);
        if (!$c) {
            abort(404);
        }
        return $c;
    }

    private function plans(): array
    {
        return db()->query("SELECT id, name, is_active FROM subscription_plans ORDER BY amount ASC, id ASC")->fetchAll(PDO::FETCH_ASSOC);
    }

    private function products(): array
    {
        try {
            return db()->query("SELECT id, name FROM products ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            return [];
        }
    }

    // The form, checked: [the coupon's columns, errors by field]
    private function read(?array $current): array
    {
        $errors = [];
        $code = Coupons::normalize((string) ($_POST['code'] ?? ''));
        if (strlen($code) < 3) {
            $errors['code'] = 'At least 3 characters: letters, digits, - and _.';
        } else {
            $s = db()->prepare("SELECT id FROM coupons WHERE code = ? AND id <> ?");
            $s->execute([$code, $current['id'] ?? 0]);
            if ($s->fetchColumn()) {
                $errors['code'] = "There's already a code $code.";
            }
        }

        $kind = ($_POST['kind'] ?? '') === 'fixed' ? 'fixed' : 'percent';
        $percent = null;
        $amounts = null;
        if ($kind === 'percent') {
            $percent = round((float) ($_POST['percent'] ?? 0), 2);
            if ($percent <= 0 || $percent > 100) {
                $errors['percent'] = 'A percentage from 0.01 to 100.';
            }
        } else {
            $clean = [];
            foreach ((array) ($_POST['amounts'] ?? []) as $cc => $v) {
                $cc = strtoupper(trim((string) $cc));
                $v = trim((string) $v);
                if ($v === '' || !preg_match('/^[A-Z]{3}$/', $cc)) {
                    continue;
                }
                if (!is_numeric($v) || (float) $v <= 0) {
                    $errors['amounts'] = 'Each amount is a number above 0.';
                    continue;
                }
                $clean[$cc] = round((float) $v, currency_decimals($cc));
            }
            if (!$clean && !isset($errors['amounts'])) {
                $errors['amounts'] = 'An amount in at least one currency. The code works only in the currencies it has an amount for.';
            }
            $amounts = $clean ? json_encode($clean) : null;
        }

        $applies = in_array($_POST['applies_to'] ?? '', ['plan', 'store'], true) ? $_POST['applies_to'] : 'all';
        $pick = function ($posted, array $rows) {
            $known = array_map(fn($r) => (int) $r['id'], $rows);
            $ids = array_values(array_intersect(array_map('intval', (array) $posted), $known));
            return $ids ? json_encode($ids) : null;
        };
        $planIds = $applies === 'store' ? null : $pick($_POST['plan_ids'] ?? [], $this->plans());
        $productIds = $applies === 'plan' ? null : $pick($_POST['product_ids'] ?? [], $this->products());

        $starts = $this->when($_POST['starts_at'] ?? '');
        $ends = $this->when($_POST['ends_at'] ?? '');
        if ($starts && $ends && strtotime($ends) <= strtotime($starts)) {
            $errors['ends_at'] = 'The end comes after the start.';
        }
        $limit = function ($v) {
            $v = trim((string) $v);
            return $v === '' ? null : max(1, (int) $v);
        };

        return [[
            'code' => $code,
            'note' => mb_substr(trim((string) ($_POST['note'] ?? '')), 0, 190) ?: null,
            'kind' => $kind,
            'percent' => $percent,
            'amounts' => $amounts,
            'applies_to' => $applies,
            'plan_ids' => $planIds,
            'product_ids' => $productIds,
            'starts_at' => $starts,
            'ends_at' => $ends,
            'max_uses' => $limit($_POST['max_uses'] ?? ''),
            'max_per_user' => $limit($_POST['max_per_user'] ?? ''),
            'first_purchase' => !empty($_POST['first_purchase']) ? 1 : 0,
            'on_stripe_links' => !empty($_POST['on_stripe_links']) ? 1 : 0,
            'is_active' => !empty($_POST['is_active']) ? 1 : 0,
        ], $errors];
    }

    // A date and time typed in the admin's own time zone, kept in the site's
    private function when($typed): ?string
    {
        $typed = trim((string) $typed);
        if ($typed === '') {
            return null;
        }
        try {
            $d = new DateTime($typed, new DateTimeZone(user_timezone()));
            $d->setTimezone(new DateTimeZone(date_default_timezone_get()));
            return $d->format('Y-m-d H:i:s');
        } catch (Exception $e) {
            return null;
        }
    }

    // What a code's state is now, for the list: [label, tone]
    public static function state(array $c): array
    {
        $now = time();
        if (!(int) $c['is_active']) {
            return ['Off', 'muted'];
        }
        if (!empty($c['ends_at']) && strtotime($c['ends_at']) <= $now) {
            return ['Ended', 'muted'];
        }
        if ($c['max_uses'] !== null && (int) $c['times_used'] >= (int) $c['max_uses']) {
            return ['Used up', 'muted'];
        }
        if (!empty($c['starts_at']) && strtotime($c['starts_at']) > $now) {
            return ['Starts ' . local_date($c['starts_at'], 'M j'), 'wait'];
        }
        return ['Active', 'on'];
    }
}
