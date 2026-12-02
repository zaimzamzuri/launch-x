<?php ob_start();
// $coupon: the code being edited (or what was typed, after an error); $id: null for a new one
$c = $coupon ?? [];
$tabTitle = $id ? 'Edit ' . ($c['code'] ?? 'code') : 'New discount code';
$err = fn($k) => !empty($errors[$k]) ? '<div class="cf-err" id="err-' . $k . '">' . htmlspecialchars($errors[$k]) . '</div>' : '';
$val = fn($k, $d = '') => htmlspecialchars((string) ($c[$k] ?? $d));
$kind = ($c['kind'] ?? 'percent') === 'fixed' ? 'fixed' : 'percent';
$applies = $c['applies_to'] ?? 'all';
$amounts = json_decode((string) ($c['amounts'] ?? ''), true) ?: [];
$amounts = array_change_key_case(is_array($amounts) ? $amounts : [], CASE_UPPER);
$planIds = Coupons::ids($c['plan_ids'] ?? null);
$productIds = Coupons::ids($c['product_ids'] ?? null);
$currencies = array_values(array_filter(get_currency_map(), fn($x) => !empty($x['enabled'])));
if (!$currencies) {
    $g = global_currency();
    $currencies = [['code' => $g['code'], 'symbol' => $g['symbol']]];
}
$billingOn = setting('billing_enabled', '1') === '1';
$storeOn = setting('store_enabled', '1') === '1';
$localInput = fn($v) => !empty($v) ? local_date($v, 'Y-m-d\TH:i') : '';
?>
<style>
    .cf-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 16px 20px; }
    .cf-hint { font-size: 12px; color: var(--text-2); margin-top: 6px; line-height: 1.5; }
    .cf-err { font-size: 12.5px; color: var(--error); font-weight: 600; margin-top: 6px; }
    .cf-seg { display: inline-flex; border: 1px solid var(--input-border); border-radius: 10px; overflow: hidden; flex-wrap: wrap; }
    .cf-seg label { display: flex; align-items: center; gap: 6px; padding: 9px 14px; cursor: pointer; font-size: 14px; font-weight: 600; color: var(--text-2); }
    .cf-seg input { accent-color: var(--accent); }
    .cf-seg label:has(input:checked) { background: var(--accent-soft); color: var(--accent-ink); }
    .cf-checks { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 8px; }
    .cf-checks label { display: inline-flex; align-items: center; gap: 8px; padding: 7px 12px; border: 1px solid var(--border); border-radius: 8px; font-size: 13.5px; cursor: pointer; color: var(--text); }
    .cf-checks label:has(input:checked) { border-color: var(--accent); background: var(--accent-soft); }
    .cf-toggle { display: flex; gap: 12px; align-items: flex-start; padding: 12px 0; border-top: 1px solid var(--border); }
    .cf-toggle:first-child { border-top: none; }
    .cf-toggle input { margin-top: 3px; width: 18px; height: 18px; accent-color: var(--accent); flex-shrink: 0; }
    .cf-toggle b { color: var(--text); font-size: 14px; }
    .cf-link { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 12.5px; background: var(--surface-2); border: 1px solid var(--border); border-radius: 6px; padding: 6px 10px; word-break: break-all; color: var(--text); user-select: all; }
    .cf-table { width: 100%; border-collapse: collapse; font-size: 13.5px; }
    .cf-table th { text-align: left; font-size: 12px; text-transform: uppercase; color: var(--text-2); padding: 10px 16px; }
    .cf-table td { padding: 10px 16px; border-top: 1px solid var(--border); }
</style>
<div class="page" style="max-width: 900px;">
    <div class="page-header" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
        <div>
            <h1 class="page-title"><?= $id ? 'Edit code ' . $val('code') : 'New discount code' ?></h1>
            <div class="page-desc">A percentage or an amount off a plan or a store order. It works with every payment method.</div>
        </div>
        <a href="<?= url('admin/coupons') ?>" class="btn btn-ghost"><i class="fas fa-arrow-left" aria-hidden="true" style="margin-right: 8px;"></i> All codes</a>
    </div>

    <?php if ($errors): ?>
        <div class="alert alert-error" role="alert">Please check the fields marked below.</div>
    <?php endif; ?>

    <form method="POST" action="<?= url($id ? 'admin/coupons/' . $id : 'admin/coupons/new') ?>" novalidate>
        <?php csrf_field(); ?>

        <div class="card" style="margin-bottom: 20px;">
            <div class="card-header"><h2 class="card-title">The code</h2></div>
            <div class="card-body">
                <div class="cf-grid">
                    <div class="form-group" style="margin: 0;">
                        <label for="f_code" class="form-label">Code</label>
                        <div style="display: flex; gap: 8px;">
                            <input id="f_code" type="text" name="code" class="form-input" value="<?= $val('code') ?>" maxlength="40" required
                                autocomplete="off" spellcheck="false" autocapitalize="characters" style="text-transform: uppercase; font-family: ui-monospace, monospace; flex: 1; min-width: 0;"
                                <?= !empty($errors['code']) ? 'aria-invalid="true" aria-describedby="err-code"' : 'aria-describedby="h-code"' ?>>
                            <button type="button" class="btn btn-ghost" style="border: 1px solid var(--input-border); white-space: nowrap;" onclick="cfMakeCode()">Make one up</button>
                        </div>
                        <?= $err('code') ?>
                        <div class="cf-hint" id="h-code">Letters, digits, - and _. Upper or lower case is the same.</div>
                    </div>
                    <div class="form-group" style="margin: 0;">
                        <label for="f_note" class="form-label">Note <span style="font-weight: 400; color: var(--text-2);">(only admins see it)</span></label>
                        <input id="f_note" type="text" name="note" class="form-input" value="<?= $val('note') ?>" maxlength="190" placeholder="e.g. Newsletter, March">
                    </div>
                </div>

                <fieldset style="border: none; padding: 0; margin: 22px 0 0;">
                    <legend class="form-label" style="padding: 0;">Discount</legend>
                    <div class="cf-seg" role="radiogroup">
                        <label><input type="radio" name="kind" value="percent" <?= $kind === 'percent' ? 'checked' : '' ?> onchange="cfKind()"> Percentage off</label>
                        <label><input type="radio" name="kind" value="fixed" <?= $kind === 'fixed' ? 'checked' : '' ?> onchange="cfKind()"> Amount off</label>
                    </div>
                </fieldset>
                <div id="cf-percent" style="margin-top: 14px; max-width: 220px; <?= $kind === 'fixed' ? 'display: none;' : '' ?>">
                    <label for="f_percent" class="form-label">Percentage</label>
                    <div style="position: relative;">
                        <input id="f_percent" type="number" name="percent" class="form-input" value="<?= isset($c['percent']) ? htmlspecialchars(rtrim(rtrim((string) $c['percent'], '0'), '.')) : '' ?>"
                            min="0.01" max="100" step="0.01" style="padding-right: 36px;" <?= !empty($errors['percent']) ? 'aria-invalid="true" aria-describedby="err-percent"' : '' ?>>
                        <span aria-hidden="true" style="position: absolute; right: 14px; top: 50%; transform: translateY(-50%); font-weight: 800; color: var(--text-2);">%</span>
                    </div>
                    <?= $err('percent') ?>
                </div>
                <div id="cf-fixed" style="margin-top: 14px; <?= $kind === 'percent' ? 'display: none;' : '' ?>">
                    <div class="cf-hint" style="margin: 0 0 10px;">The amount in each currency. The code works only in the currencies it has an amount for.</div>
                    <div class="cf-grid" style="grid-template-columns: repeat(auto-fill, minmax(160px, 1fr));">
                        <?php foreach ($currencies as $cur): $cc = strtoupper($cur['code']); ?>
                            <div>
                                <label for="f_amount_<?= htmlspecialchars($cc) ?>" class="form-label" style="font-size: 12.5px;"><?= htmlspecialchars($cc) ?> <span style="font-weight: 400; color: var(--text-2);">(<?= htmlspecialchars($cur['symbol'] ?? $cc) ?>)</span></label>
                                <input id="f_amount_<?= htmlspecialchars($cc) ?>" type="number" name="amounts[<?= htmlspecialchars($cc) ?>]" class="form-input" min="0" step="<?= currency_step($cc) ?>"
                                    value="<?= isset($amounts[$cc]) ? htmlspecialchars((string) $amounts[$cc]) : '' ?>" placeholder="<?= number_format(0, currency_decimals($cc)) ?>">
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <?= $err('amounts') ?>
                </div>
            </div>
        </div>

        <div class="card" style="margin-bottom: 20px;">
            <div class="card-header"><h2 class="card-title">Where it works</h2></div>
            <div class="card-body">
                <fieldset style="border: none; padding: 0; margin: 0;">
                    <legend class="form-label" style="padding: 0;">For</legend>
                    <div class="cf-seg">
                        <label><input type="radio" name="applies_to" value="all" <?= $applies === 'all' ? 'checked' : '' ?> onchange="cfApplies()"> Plans and the store</label>
                        <label><input type="radio" name="applies_to" value="plan" <?= $applies === 'plan' ? 'checked' : '' ?> onchange="cfApplies()"> Plans</label>
                        <label><input type="radio" name="applies_to" value="store" <?= $applies === 'store' ? 'checked' : '' ?> onchange="cfApplies()"> The store</label>
                    </div>
                    <?php if (!$billingOn || !$storeOn): ?>
                        <div class="cf-hint"><?= !$billingOn ? 'Paid plans are turned off in Settings, so only the store uses codes now.' : 'The store is turned off, so only plans use codes now.' ?></div>
                    <?php endif; ?>
                </fieldset>

                <?php if ($plans): ?>
                    <fieldset id="cf-plans" style="border: none; padding: 0; margin: 20px 0 0; <?= $applies === 'store' ? 'display: none;' : '' ?>">
                        <legend class="form-label" style="padding: 0;">Only these plans <span style="font-weight: 400; color: var(--text-2);">(none ticked: every plan, and pay as you go)</span></legend>
                        <div class="cf-checks">
                            <?php foreach ($plans as $p): ?>
                                <label><input type="checkbox" name="plan_ids[]" value="<?= (int) $p['id'] ?>" <?= in_array((int) $p['id'], $planIds, true) ? 'checked' : '' ?>>
                                    <?= htmlspecialchars($p['name']) ?><?= (int) $p['is_active'] ? '' : ' <span style="color: var(--text-2);">(hidden)</span>' ?></label>
                            <?php endforeach; ?>
                        </div>
                    </fieldset>
                <?php endif; ?>
                <?php if ($products): ?>
                    <fieldset id="cf-products" style="border: none; padding: 0; margin: 20px 0 0; <?= $applies === 'plan' ? 'display: none;' : '' ?>">
                        <legend class="form-label" style="padding: 0;">Only these products <span style="font-weight: 400; color: var(--text-2);">(none ticked: everything in the store)</span></legend>
                        <div class="cf-checks">
                            <?php foreach ($products as $p): ?>
                                <label><input type="checkbox" name="product_ids[]" value="<?= (int) $p['id'] ?>" <?= in_array((int) $p['id'], $productIds, true) ? 'checked' : '' ?>> <?= htmlspecialchars($p['name']) ?></label>
                            <?php endforeach; ?>
                        </div>
                    </fieldset>
                <?php endif; ?>

                <div class="cf-grid" style="margin-top: 22px;">
                    <div>
                        <label for="f_starts" class="form-label">Starts <span style="font-weight: 400; color: var(--text-2);">(optional)</span></label>
                        <input id="f_starts" type="datetime-local" name="starts_at" class="form-input" value="<?= htmlspecialchars($localInput($c['starts_at'] ?? null)) ?>">
                    </div>
                    <div>
                        <label for="f_ends" class="form-label">Ends <span style="font-weight: 400; color: var(--text-2);">(optional)</span></label>
                        <input id="f_ends" type="datetime-local" name="ends_at" class="form-input" value="<?= htmlspecialchars($localInput($c['ends_at'] ?? null)) ?>"
                            <?= !empty($errors['ends_at']) ? 'aria-invalid="true" aria-describedby="err-ends_at"' : '' ?>>
                        <?= $err('ends_at') ?>
                    </div>
                </div>
                <div class="cf-hint">In your time zone, <?= htmlspecialchars(str_replace('_', ' ', user_timezone())) ?>.</div>
            </div>
        </div>

        <div class="card" style="margin-bottom: 20px;">
            <div class="card-header"><h2 class="card-title">Limits</h2></div>
            <div class="card-body">
                <div class="cf-grid">
                    <div>
                        <label for="f_max" class="form-label">Uses in all <span style="font-weight: 400; color: var(--text-2);">(empty: no limit)</span></label>
                        <input id="f_max" type="number" name="max_uses" class="form-input" min="1" step="1" value="<?= $val('max_uses') ?>">
                    </div>
                    <div>
                        <label for="f_per" class="form-label">Uses per person <span style="font-weight: 400; color: var(--text-2);">(empty: no limit)</span></label>
                        <input id="f_per" type="number" name="max_per_user" class="form-input" min="1" step="1" value="<?= $id || $errors ? $val('max_per_user') : '1' ?>">
                    </div>
                </div>
                <div class="cf-hint">A use counts once the order is paid, and is given back when Stripe refunds it.</div>

                <div style="margin-top: 14px;">
                    <label class="cf-toggle"><input type="checkbox" name="first_purchase" value="1" <?= !empty($c['first_purchase']) ? 'checked' : '' ?>>
                        <span><b>First purchase only</b><br><span class="cf-hint" style="margin: 0;">For someone who hasn't paid for a plan (or, in the store, bought anything) before.</span></span></label>
                    <label class="cf-toggle"><input type="checkbox" name="on_stripe_links" value="1" <?= !empty($c['on_stripe_links']) ? 'checked' : '' ?>>
                        <span><b>Also on Stripe subscription links</b><br><span class="cf-hint" style="margin: 0;">For plans billed with a Stripe payment link, Stripe takes the payment, so it needs the code too:
                            in Stripe, make a promotion code with the same code, and turn on <i>Allow promotion codes</i> on the link. LaunchX fills it in at Stripe's checkout.</span></span></label>
                    <label class="cf-toggle"><input type="checkbox" name="is_active" value="1" <?= !$id && !$errors || !empty($c['is_active']) ? 'checked' : '' ?>>
                        <span><b>On</b><br><span class="cf-hint" style="margin: 0;">Turn it off to stop it working, and keep its history.</span></span></label>
                </div>
            </div>
        </div>

        <div style="display: flex; gap: 12px; justify-content: flex-end; margin-bottom: 28px;">
            <a href="<?= url('admin/coupons') ?>" class="btn btn-ghost">Cancel</a>
            <button type="submit" class="btn btn-primary"><?= $id ? 'Save the code' : 'Make the code' ?></button>
        </div>
    </form>

    <?php if ($id): ?>
        <div class="card" style="margin-bottom: 20px;">
            <div class="card-header"><h2 class="card-title">Links that apply it</h2></div>
            <div class="card-body">
                <div class="cf-hint" style="margin-top: 0;">Share a link: the code is filled in for whoever opens it.</div>
                <?php if ($billingOn && ($c['applies_to'] ?? 'all') !== 'store'): ?>
                    <div style="margin-top: 12px;"><div class="form-label" style="font-size: 12.5px;">Plans (after signing in)</div>
                        <div class="cf-link"><?= htmlspecialchars(url('subscription?code=' . rawurlencode((string) $c['code']))) ?></div></div>
                <?php endif; ?>
                <?php if ($storeOn && ($c['applies_to'] ?? 'all') !== 'plan'): ?>
                    <div style="margin-top: 12px;"><div class="form-label" style="font-size: 12.5px;">The store: add this to the address of any product or page</div>
                        <div class="cf-link">?code=<?= htmlspecialchars(rawurlencode((string) $c['code'])) ?></div></div>
                <?php endif; ?>
            </div>
        </div>

        <div class="card" style="margin-bottom: 28px;">
            <div class="card-header" style="display: flex; justify-content: space-between; align-items: center;">
                <h2 class="card-title">Used <?= (int) ($c['times_used'] ?? 0) ?> <?= (int) ($c['times_used'] ?? 0) === 1 ? 'time' : 'times' ?></h2>
                <?php if (count($redemptions) >= 25): ?><span class="cf-hint" style="margin: 0;">The latest 25</span><?php endif; ?>
            </div>
            <div class="card-body" style="padding: 0;">
                <?php if (!$redemptions): ?>
                    <div style="padding: 24px; color: var(--text-2); font-size: 14px;">Nobody has paid with it yet.</div>
                <?php else: ?>
                    <div style="overflow-x: auto;">
                        <table class="cf-table" style="min-width: 520px;">
                            <thead><tr><th>When</th><th>Who</th><th>Order</th><th style="text-align: right;">Took off</th></tr></thead>
                            <tbody>
                                <?php foreach ($redemptions as $r): ?>
                                    <tr>
                                        <td style="white-space: nowrap;"><?= htmlspecialchars(local_date($r['created_at'], 'M j, Y H:i')) ?></td>
                                        <td><?= htmlspecialchars($r['user_name'] ?: ($r['email'] ?: '—')) ?><?php if ($r['user_name'] && $r['email']): ?><div class="cf-hint" style="margin: 0;"><?= htmlspecialchars($r['email']) ?></div><?php endif; ?></td>
                                        <td style="font-family: ui-monospace, monospace; font-size: 12.5px;"><?= htmlspecialchars($r['order_number']) ?></td>
                                        <td style="text-align: right; white-space: nowrap;"><?= htmlspecialchars(format_currency((float) $r['amount_off'], (string) ($r['currency_code'] ?: global_currency()['code']))) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
</div>
<script>
    function cfKind() {
        var fixed = document.querySelector('input[name=kind][value=fixed]').checked;
        document.getElementById('cf-percent').style.display = fixed ? 'none' : '';
        document.getElementById('cf-fixed').style.display = fixed ? '' : 'none';
    }
    function cfApplies() {
        var v = document.querySelector('input[name=applies_to]:checked').value;
        var p = document.getElementById('cf-plans'), s = document.getElementById('cf-products');
        if (p) p.style.display = v === 'store' ? 'none' : '';
        if (s) s.style.display = v === 'plan' ? 'none' : '';
    }
    function cfMakeCode() {
        // Easy to read out and type: no 0/O or 1/I
        var abc = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789', out = '', r = new Uint32Array(8);
        crypto.getRandomValues(r);
        for (var i = 0; i < 8; i++) out += abc[r[i] % abc.length];
        var el = document.getElementById('f_code');
        el.value = out;
        el.focus();
    }
</script>
<?php $content = ob_get_clean(); ?>
<?php require __DIR__ . '/../../layout.php'; ?>
