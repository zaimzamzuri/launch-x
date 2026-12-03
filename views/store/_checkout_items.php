<?php
/**
 * Public itemized checkout (inline "Set items on form"). Expects $co with:
 *   mode='items', items=[ itemView + index ], cur, currencies, gateways, fields,
 *   heading, hidden=['page'=>slug], redirect, show_switcher.
 */
$cur = $co['cur'];
$sym = $cur['symbol'] ?? $cur['code'];
$items = $co['items'];
$gateways = $co['gateways'];
$fields = $co['fields'] ?? [];
$currencies = $co['currencies'] ?? [];
$err = flash_take('error') ?? (isset($_GET['cancelled']) ? t('Payment cancelled.') : '');
$dp = currency_decimals($cur['code']);
$money = fn($v) => number_format((float) $v, $dp);
$preview = !empty($co['preview']);
// Tax and the payment fee, worked out the way checkout charges them (StoreController::checkoutItems)
$taxTable = Tax::table('store') + ['guess' => Tax::guessCountry(auth())];
$feePct = 0.0;
$feeFixed = 0.0;
if (setting('store_fee_enabled', '0') === '1') {
    $feePct = (float) setting('store_fee_percent', '0');
    $fixedAll = json_decode((string) setting('store_fee_fixed', ''), true);
    foreach (is_array($fixedAll) ? $fixedAll : [] as $k => $v) {
        if (strtoupper((string) $k) === strtoupper($cur['code']) && $v !== '' && $v !== null) {
            $feeFixed = round((float) $v, $dp);
        }
    }
}
$hasFee = $feePct > 0 || $feeFixed > 0;
?>
<div style="background:var(--surface);border:1px solid var(--border);border-radius:16px;padding:24px;max-width:560px;margin:0 auto;">
    <?php if ($err): ?>
        <div class="alert alert-error" style="margin-bottom:16px;"><i class="fa-solid fa-triangle-exclamation" style="margin-right:8px;"></i><?= htmlspecialchars($err) ?></div>
    <?php endif; ?>

    <?php if (!empty($co['show_switcher']) && count($currencies) > 1): ?>
        <form method="POST" action="<?= url('store/set-currency') ?>" style="margin-bottom:16px;text-align:right;">
            <?php csrf_field(); ?>
            <input type="hidden" name="redirect" value="<?= htmlspecialchars($co['redirect'] ?? '') ?>">
            <select name="currency" class="form-input" aria-label="<?= te('Currency') ?>" style="width:auto;display:inline-block;" onchange="this.form.submit()">
                <?php foreach ($currencies as $c): ?>
                    <option value="<?= htmlspecialchars($c['code']) ?>" <?= $c['code'] === $cur['code'] ? 'selected' : '' ?>><?= htmlspecialchars($c['code']) ?> (<?= htmlspecialchars($c['symbol']) ?>)</option>
                <?php endforeach; ?>
            </select>
        </form>
    <?php endif; ?>

    <?php if (!empty($co['heading'])): ?>
        <h2 style="font-size:22px;font-weight:800;margin:0 0 16px;"><?= htmlspecialchars($co['heading']) ?></h2>
    <?php endif; ?>

    <form method="POST" action="<?= url('store/checkout') ?>" id="ckForm">
        <?php csrf_field(); ?>
        <?php foreach (($co['hidden'] ?? []) as $hk => $hv): ?>
            <input type="hidden" name="<?= htmlspecialchars($hk) ?>" value="<?= htmlspecialchars($hv) ?>">
        <?php endforeach; ?>

        <div class="form-group"><label for="f-buyer-name" class="form-label"><?= te('Name') ?> <span style="color:var(--error)">*</span></label><input id="f-buyer-name" type="text" name="buyer_name" class="form-input" required autocomplete="name" value="<?= $preview ? '' : htmlspecialchars((string) (auth()['name'] ?? '')) ?>" <?= $preview ? 'disabled' : '' ?>></div>
        <div class="form-group"><label class="form-label"><?= te('Phone number') ?> <span style="color:var(--error)">*</span></label>
            <?php
            $phoneName = 'buyer_phone';
            $phoneValue = (string) (auth()['phone'] ?? '');
            $phoneRequired = true;
            $phoneClass = 'form-input';
            $phoneStyle = '';
            $phoneDisabled = $preview;
            require __DIR__ . '/../partials/phone.php';
            ?>
        </div>
        <div class="form-group"><label for="f-buyer-email" class="form-label"><?= te('Email') ?> <span style="color:var(--error)">*</span></label><input id="f-buyer-email" type="email" name="buyer_email" class="form-input" required autocomplete="email" placeholder="you@example.com" value="<?= $preview ? '' : htmlspecialchars((string) (auth()['email'] ?? '')) ?>" <?= $preview ? 'disabled' : '' ?>></div>

        <?php foreach ($fields as $f): ?>
            <div class="form-group">
                <?php $fid = 'cf-' . preg_replace('/[^A-Za-z0-9_-]/', '', (string) $f['key']); ?>
                <label for="<?= $fid ?>" class="form-label"><?= htmlspecialchars($f['label']) ?><?= !empty($f['required']) ? ' <span style="color:var(--error)">*</span>' : '' ?></label>
                <?php $req = !empty($f['required']) ? 'required' : ''; $nm = 'cf[' . htmlspecialchars($f['key']) . ']'; ?>
                <?php if ($f['type'] === 'textarea'): ?>
                    <textarea id="<?= $fid ?>" name="<?= $nm ?>" class="form-input" rows="3" <?= $req ?> <?= $preview ? 'disabled' : '' ?>></textarea>
                <?php elseif ($f['type'] === 'select'): ?>
                    <select id="<?= $fid ?>" name="<?= $nm ?>" class="form-input" <?= $req ?> <?= $preview ? 'disabled' : '' ?>><option value=""><?= te('— choose —') ?></option><?php foreach (($f['options'] ?? []) as $o): ?><option><?= htmlspecialchars($o) ?></option><?php endforeach; ?></select>
                <?php else: ?>
                    <input id="<?= $fid ?>" type="<?= in_array($f['type'], ['email', 'number'], true) ? $f['type'] : 'text' ?>" name="<?= $nm ?>" class="form-input" <?= $req ?> <?= $preview ? 'disabled' : '' ?>>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>

        <table style="width:100%;border-collapse:collapse;font-size:14px;margin:8px 0 4px;">
            <thead><tr style="text-align:left;color:var(--text-2);font-size:12px;border-bottom:1px solid var(--border);">
                <th style="padding:10px 8px;"><?= te('Item') ?></th><th style="padding:10px 8px;text-align:center;"><?= te('Qty') ?></th><th style="padding:10px 8px;text-align:right;"><?= te('Amount') ?></th>
            </tr></thead>
            <tbody>
                <?php foreach ($items as $it): $i = $it['index']; ?>
                    <tr style="border-bottom:1px solid var(--border);">
                        <td style="padding:12px 8px;vertical-align:top;">
                            <?php if ($it['badge']): ?><span style="display:inline-block;font-size:9px;font-weight:700;text-transform:uppercase;color:#fff;background:<?= htmlspecialchars($it['badge_color']) ?>;padding:2px 7px;border-radius:4px;margin-bottom:5px;"><?= htmlspecialchars($it['badge']) ?></span><br><?php endif; ?>
                            <div style="font-weight:700;"><?= htmlspecialchars($it['name']) ?></div>
                            <div style="margin-top:2px;">
                                <?php if ($it['compare'] !== null): ?><span style="text-decoration:line-through;color:var(--text-3);"><?= htmlspecialchars(currency_join($sym, $money($it['compare']))) ?></span> <?php endif; ?>
                                <?php if ($it['priced']): ?><span style="color:<?= $it['free'] ? 'var(--success)' : 'var(--accent-ink)' ?>;font-weight:700;"><?= htmlspecialchars(currency_join($sym, $it['free'] ? $money(0) : $money($it['price']))) ?></span><?php endif; ?>
                            </div>
                            <?php if ($it['subtitle']): ?><div style="font-size:12px;color:var(--text-3);margin-top:3px;"><?= htmlspecialchars($it['subtitle']) ?></div><?php endif; ?>
                        </td>
                        <td style="padding:12px 8px;text-align:center;vertical-align:top;">
                            <?php if ($it['coming_soon']): ?>
                                <span style="color:var(--info);font-weight:600;"><?= te('Coming soon') ?></span>
                            <?php elseif (!$it['priced']): ?>
                                <span style="color:var(--text-2);font-weight:600;"><?= te('Not sold in {currency}', ['currency' => $cur['code']]) ?></span>
                            <?php elseif (!$it['available']): ?>
                                <span style="color:var(--error);font-weight:600;"><?= te('Out of stock') ?></span>
                            <?php elseif ($it['qty_enabled']): ?>
                                <span style="display:inline-flex;align-items:stretch;border:1px solid var(--input-border);border-radius:8px;overflow:hidden;">
                                    <button type="button" class="ck-dec" data-i="<?= $i ?>" aria-label="<?= te('One fewer') ?>" style="border:none;background:var(--surface-2);color:var(--text);min-width:32px;min-height:32px;padding:0 10px;cursor:pointer;font-size:16px;line-height:1;">−</button>
                                    <input type="number" name="item_qty[<?= $i ?>]" class="ck-qty" data-i="<?= $i ?>" value="1" min="1" aria-label="<?= isset($it['name']) ? te('Quantity of {item}', ['item' => $it['name']]) : te('Quantity of this item') ?>" <?= $it['stock'] !== null ? 'max="' . (int) $it['stock'] . '"' : '' ?> style="width:46px;min-height:32px;border:none;text-align:center;background:transparent;color:var(--text);font-size:14px;" <?= $preview ? 'disabled' : '' ?>>
                                    <button type="button" class="ck-inc" data-i="<?= $i ?>" aria-label="<?= te('One more') ?>" style="border:none;background:var(--surface-2);color:var(--text);min-width:32px;min-height:32px;padding:0 10px;cursor:pointer;font-size:16px;line-height:1;">+</button>
                                </span>
                                <?php if ($it['stock'] !== null): ?><div style="font-size:11px;color:var(--text-3);margin-top:3px;"><?= te('{n} available', ['n' => (int) $it['stock']]) ?></div><?php endif; ?>
                            <?php else: ?>
                                1<input type="hidden" name="item_qty[<?= $i ?>]" value="1">
                            <?php endif; ?>
                        </td>
                        <td style="padding:12px 8px;text-align:right;vertical-align:top;font-weight:700;">
                            <?php if ($it['coming_soon'] || !$it['available']): ?>
                                —
                            <?php elseif ($it['free']): ?>
                                <span style="color:var(--success);"><?= te('Free') ?></span>
                            <?php else: ?>
                                <span class="ck-amt" data-i="<?= $i ?>"><?= htmlspecialchars(currency_join($sym, $money($it['price']))) ?></span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <div style="margin-top:16px;"><?php require __DIR__ . '/_billing.php'; ?></div>

        <?php if (count($gateways) > 0): ?>
            <div style="font-weight:700;font-size:14px;margin:18px 0 8px;"><?= te('Payment method') ?></div>
            <?php foreach ($gateways as $idx => $g): ?>
                <label style="display:block;border:1px solid <?= $idx === 0 ? 'var(--accent)' : 'var(--border)' ?>;border-radius:10px;margin-bottom:10px;cursor:pointer;overflow:hidden;">
                    <span style="display:flex;align-items:center;gap:10px;padding:12px 14px;background:<?= $idx === 0 ? 'color-mix(in srgb,var(--accent) 7%,transparent)' : 'transparent' ?>;">
                        <?php $gw = payment_gateway($g); ?>
                        <input type="radio" name="gateway" value="<?= htmlspecialchars($g) ?>" <?= $idx === 0 ? 'checked' : '' ?> required <?= $preview ? 'disabled' : '' ?>>
                        <span style="font-weight:700;flex:1;"><?= htmlspecialchars($gw['name'] ?? $g) ?></span>
                        <i class="<?= htmlspecialchars($gw['icon'] ?? 'fa-solid fa-credit-card') ?>" style="color:var(--text-3);"></i>
                    </span>
                    <?php if (!empty($gw['description'])): ?><span style="display:block;padding:0 14px 12px;font-size:12px;color:var(--text-3);"><?= htmlspecialchars($gw['description']) ?></span><?php endif; ?>
                </label>
            <?php endforeach; ?>
        <?php else: ?>
            <div style="color:var(--error);font-size:13px;margin:14px 0;"><?= te('No payment method is available right now.') ?></div>
        <?php endif; ?>

        <?php require __DIR__ . '/_code.php'; ?>

        <div style="border-top:1px solid var(--border);margin-top:8px;padding-top:14px;">
            <div style="display:flex;justify-content:space-between;font-size:14px;color:var(--text-2);padding:3px 0;"><span><?= te('Subtotal') ?></span><span id="ckSubtotal"><?= htmlspecialchars(currency_join($sym, $money(0))) ?></span></div>
            <div id="ckDiscountRow" style="display:none;justify-content:space-between;font-size:14px;color:var(--text-2);padding:3px 0;"><span id="ckDiscountName"><?= te('Code') ?></span><span id="ckDiscount"></span></div>
            <div id="ckTaxRow" style="display:none;justify-content:space-between;font-size:14px;color:var(--text-2);padding:3px 0;"><span id="ckTaxName"><?= te('Tax') ?></span><span id="ckTax"><?= htmlspecialchars(currency_join($sym, $money(0))) ?></span></div>
            <?php if ($hasFee): ?><div style="display:flex;justify-content:space-between;font-size:14px;color:var(--text-2);padding:3px 0;"><span><?= te('Payment fee') ?></span><span id="ckFee"><?= htmlspecialchars(currency_join($sym, $money(0))) ?></span></div><?php endif; ?>
            <div style="display:flex;justify-content:space-between;font-weight:800;font-size:20px;margin-top:6px;"><span><?= te('Total') ?></span><span id="ckTotal"><?= htmlspecialchars(currency_join($sym, $money(0))) ?></span></div>
            <div id="ckTaxInRow" style="display:none;justify-content:space-between;font-size:12.5px;color:var(--text-2);padding:4px 0 0;"><span id="ckTaxInName"><?= te('Includes tax') ?></span><span id="ckTaxIn"></span></div>
        </div>

        <?php if (count($gateways) > 0): ?>
            <div style="text-align:center;font-size:12px;color:var(--text-2);margin:16px 0;"><i class="fa-solid fa-shield-halved" aria-hidden="true" style="color:var(--success);margin-right:6px;"></i><?= te("You pay on the payment provider's secure page") ?></div>
        <?php endif; ?>

        <?php if ($preview): ?>
            <button type="button" disabled class="btn" style="width:100%;padding:14px;font-weight:800;background:#166534;color:#fff;border:none;border-radius:10px;cursor:not-allowed;"><?= te('Complete payment (preview)') ?></button>
        <?php elseif (count($gateways) > 0): ?>
            <button type="submit" class="btn" style="width:100%;padding:14px;font-weight:800;background:#166534;color:#fff;border:none;border-radius:10px;"><?= te('Complete payment') ?></button>
        <?php endif; ?>
    </form>
    <div style="text-align:center;font-size:12px;color:var(--text-2);margin-top:14px;"><?= te('Check your email address: we send your receipt and download link there.') ?></div>
</div>
<script>
    (function () {
        var L = <?= json_encode(['reverse' => t('{tax}, reverse charge'), 'includes' => t('Includes {tax}'), 'code' => t('Code {code}')], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?>;
        var DATA = <?= json_encode(array_values(array_map(fn($it) => ['index' => $it['index'], 'price' => $it['price'], 'qty' => $it['qty_enabled'], 'avail' => $it['available'] && !$it['coming_soon']], $items))) ?>;
        var code = <?= json_encode($cur['code']) ?>, sym = <?= json_encode($sym) ?>;
        var form = document.getElementById('ckForm'); if (!form) return;
        var dp = <?= (int) $dp ?>, unit = Math.pow(10, dp);
        var TAX = <?= json_encode($taxTable, JSON_HEX_TAG | JSON_HEX_AMP) ?>, feePct = <?= json_encode($feePct) ?>, feeFixed = <?= json_encode($feeFixed) ?>;
        // The tax for the country picked (as Tax::rate() works it out): null for none
        function taxNow() {
            if (!TAX.on) return null;
            var cs = form.querySelector('[name="bill[country]"]');
            var cc = cs && cs.value ? cs.value : TAX.guess;
            var rule = TAX.rules[cc] || TAX['default'];
            if (!rule || !(rule[0] > 0)) return null;
            var tid = form.querySelector('[name="bill[tax_id]"]');
            if (TAX.reverse && tid && tid.value.trim() !== '' && cc && cc !== TAX.seller) return { rate: 0, name: rule[1], reverse: true };
            return { rate: rule[0], name: rule[1] };
        }
        function r(v) { return Math.round(v * unit) / unit; }
        function fmt(v) { return sym + (/\p{L}$/u.test(sym) ? ' ' : '') + (Math.round(v * unit) / unit).toLocaleString('en-US', { minimumFractionDigits: dp, maximumFractionDigits: dp }); }
        function qtyOf(d) {
            if (!d.avail) return 0;
            if (!d.qty) return 1;
            var el = form.querySelector('.ck-qty[data-i="' + d.index + '"]');
            return el ? Math.max(parseInt(el.min || '1'), parseInt(el.value) || 0) : 1;
        }
        function recalc() {
            var subtotal = 0;
            DATA.forEach(function (d) {
                var q = qtyOf(d), line = d.price * q;
                if (d.avail && d.price > 0) {
                    var amt = form.querySelector('.ck-amt[data-i="' + d.index + '"]');
                    if (amt) amt.textContent = fmt(line);
                }
                if (d.avail) subtotal += line;
            });
            subtotal = r(subtotal);
            // A discount code comes off before tax, as checkout takes it
            var off = coupon ? (coupon.percent > 0 ? r(subtotal * coupon.percent / 100) : Math.min(coupon.amount, subtotal)) : 0;
            var net = r(subtotal - off);
            var t = taxNow(), tax = 0;
            if (t && t.rate > 0) tax = TAX.included ? r(net - net / (1 + t.rate / 100)) : r(net * t.rate / 100);
            var added = TAX.included ? 0 : tax;
            var fee = net + added > 0 && (feePct > 0 || feeFixed > 0) ? r((net + added) * feePct / 100 + feeFixed) : 0;
            var total = r(net + added + fee);
            var label = t ? (t.reverse ? L.reverse : '{tax}').replace('{tax}', t.name + ' ' + (+t.rate) + '%') : '';
            var tr = document.getElementById('ckTaxRow'), ti = document.getElementById('ckTaxInRow');
            tr.style.display = t && (t.reverse || (tax > 0 && !TAX.included)) ? 'flex' : 'none';
            document.getElementById('ckTaxName').textContent = label;
            ti.style.display = t && tax > 0 && TAX.included ? 'flex' : 'none';
            document.getElementById('ckTaxInName').textContent = L.includes.replace('{tax}', label);
            document.getElementById('ckTaxIn').textContent = fmt(tax);
            document.getElementById('ckSubtotal').textContent = fmt(subtotal);
            var dr = document.getElementById('ckDiscountRow');
            if (dr) {
                dr.style.display = coupon ? 'flex' : 'none';
                document.getElementById('ckDiscountName').textContent = coupon ? L.code.replace('{code}', coupon.code) : '';
                document.getElementById('ckDiscount').textContent = '−' + fmt(off);
            }
            var te = document.getElementById('ckTax'); if (te) te.textContent = fmt(tax);
            var fe = document.getElementById('ckFee'); if (fe) fe.textContent = fmt(fee);
            document.getElementById('ckTotal').textContent = fmt(total);
            lastTotal = total;
        }
        var coupon = null, lastTotal = 0;
        form.addEventListener('submit', function () {
            try {
                if (window.fbq) fbq('track', 'InitiateCheckout', { value: lastTotal, currency: code });
                if (window.ttq) ttq.track('InitiateCheckout', { value: lastTotal, currency: code });
            } catch (e) {}
        });
        LX_CODE(form, function (res) { coupon = res && res.ok ? res : null; recalc(); });
        form.addEventListener('click', function (e) {
            var b = e.target.closest('.ck-inc, .ck-dec'); if (!b) return;
            var el = form.querySelector('.ck-qty[data-i="' + b.dataset.i + '"]'); if (!el) return;
            var v = parseInt(el.value) || 0, min = parseInt(el.min || '1'), max = el.max ? parseInt(el.max) : null;
            v += b.classList.contains('ck-inc') ? 1 : -1;
            if (v < min) v = min; if (max != null && v > max) v = max;
            el.value = v; recalc();
        });
        form.addEventListener('input', function (e) { if (e.target.classList.contains('ck-qty')) recalc(); });
        form.addEventListener('change', function (e) { if (e.target.name === 'bill[country]' || e.target.name === 'bill[tax_id]') recalc(); });
        recalc();
    })();
</script>
