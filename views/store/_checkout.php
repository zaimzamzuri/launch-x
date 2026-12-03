<?php
/**
 * Shared checkout box. Used by a custom page's checkout section (one or more products — the buyer
 * picks one) and the standalone product page (single product). Expects $co with either:
 *   'products' => [ ['product'=>.., 'totals'=>..], ... ]   (one or more)
 *   or single 'product' + 'totals' (normalized below to a 1-item list).
 * Plus: cur, currencies, gateways, fields, heading, hidden, redirect, show_switcher.
 */
$items = $co['products'] ?? [['product' => $co['product'], 'totals' => $co['totals']]];
$cur = $co['cur'];
$gateways = $co['gateways'];
$fields = $co['fields'] ?? [];
$currencies = $co['currencies'] ?? [];
$err = flash_take('error') ?? (isset($_GET['cancelled']) ? t('Payment cancelled.') : '');
$multi = count($items) > 1;
$first = $items[0];
$p = $first['product'];
$totals = $first['totals'];

// Render the totals breakdown for a given totals array (the same lines a discount code's preview gets).
$breakdownHtml = fn($t) => StoreController::breakdownHtml($t, $cur);

// Per-product data for the JS switcher (price headline, breakdown, shipping flag, raw total for pixels).
$pdata = [];
foreach ($items as $it) {
    $pr = $it['product']; $t = $it['totals'];
    $pdata[$pr['slug']] = [
        'requiresShipping' => (int) $pr['requires_shipping'] === 1,
        'subtotal' => format_currency($t['subtotal'], $cur['code']),
        'total' => format_currency($t['total'], $cur['code']),
        'totalRaw' => $t['total'],
        'breakdown' => $breakdownHtml($t),
    ];
}
?>
<div style="background:var(--surface);border:1px solid var(--border);border-radius:16px;padding:24px;">
    <?php if ($err): ?>
        <div class="alert alert-error" style="margin-bottom:16px;"><i class="fa-solid fa-triangle-exclamation" style="margin-right:8px;"></i><?= htmlspecialchars($err) ?></div>
    <?php endif; ?>

    <?php if (!empty($co['show_switcher']) && count($currencies) > 1): ?>
        <form method="POST" action="<?= url('store/set-currency') ?>" style="margin-bottom:16px;text-align:right;">
            <?php csrf_field(); ?>
            <input type="hidden" name="redirect" value="<?= htmlspecialchars($co['redirect'] ?? '') ?>">
            <select name="currency" class="form-input" style="width:auto;display:inline-block;" onchange="this.form.submit()">
                <?php foreach ($currencies as $c): ?>
                    <option value="<?= htmlspecialchars($c['code']) ?>" <?= $c['code'] === $cur['code'] ? 'selected' : '' ?>><?= htmlspecialchars($c['code']) ?> (<?= htmlspecialchars($c['symbol']) ?>)</option>
                <?php endforeach; ?>
            </select>
        </form>
    <?php endif; ?>

    <?php if (!empty($co['heading'])): ?>
        <h2 style="font-size:22px;font-weight:800;margin:0 0 12px;"><?= htmlspecialchars($co['heading']) ?></h2>
    <?php endif; ?>

    <?php if ($multi): ?>
        <div style="display:flex;flex-direction:column;gap:8px;margin-bottom:16px;">
            <?php foreach ($items as $i => $it): $pr = $it['product']; $t = $it['totals']; ?>
                <label class="co-opt" style="display:flex;align-items:center;gap:10px;padding:11px 14px;border:1px solid var(--border);border-radius:10px;cursor:pointer;">
                    <input type="radio" name="co_product" value="<?= htmlspecialchars($pr['slug']) ?>" <?= $i === 0 ? 'checked' : '' ?>>
                    <span style="font-weight:600;flex:1;"><?= htmlspecialchars($pr['name']) ?></span>
                    <span style="color:var(--accent-ink);font-weight:700;"><?= format_currency($t['subtotal'], $cur['code']) ?></span>
                </label>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <div style="font-weight:700;font-size:15px;margin:0 0 2px;"><?= htmlspecialchars($p['name']) ?></div>
    <?php endif; ?>

    <div id="coPrice" style="color:var(--accent-ink);font-weight:800;font-size:26px;margin-bottom:18px;"><?= format_currency($totals['subtotal'], $cur['code']) ?></div>

    <form method="POST" action="<?= url('store/checkout') ?>" id="buyForm">
        <?php csrf_field(); ?>
        <?php foreach (($co['hidden'] ?? []) as $hk => $hv): ?>
            <input type="hidden" name="<?= htmlspecialchars($hk) ?>" value="<?= htmlspecialchars($hv) ?>">
        <?php endforeach; ?>
        <input type="hidden" name="product" id="coSelProduct" value="<?= htmlspecialchars($p['slug']) ?>">

        <div class="form-group"><label for="coBuyerName" class="form-label"><?= te('Name') ?></label><input id="coBuyerName" type="text" name="buyer_name" class="form-input" placeholder="<?= te('Your name') ?>" autocomplete="name" value="<?= empty($co['preview']) ? htmlspecialchars((string) (auth()['name'] ?? '')) : '' ?>"></div>
        <div class="form-group"><label for="coBuyerEmail" class="form-label"><?= te('Email') ?> <span style="color:var(--error)">*</span></label><input id="coBuyerEmail" type="email" name="buyer_email" class="form-input" required placeholder="you@example.com" autocomplete="email" value="<?= empty($co['preview']) ? htmlspecialchars((string) (auth()['email'] ?? '')) : '' ?>"></div>

        <?php foreach ($fields as $f): ?>
            <div class="form-group">
                <?php $fid = 'co-cf-' . preg_replace('/[^A-Za-z0-9_-]/', '', (string) $f['key']); ?>
                <label for="<?= $fid ?>" class="form-label"><?= htmlspecialchars($f['label']) ?><?= !empty($f['required']) ? ' <span style="color:var(--error)">*</span>' : '' ?></label>
                <?php $req = !empty($f['required']) ? 'required' : ''; $nm = 'cf[' . htmlspecialchars($f['key']) . ']'; ?>
                <?php if ($f['type'] === 'textarea'): ?>
                    <textarea id="<?= $fid ?>" name="<?= $nm ?>" class="form-input" rows="3" <?= $req ?>></textarea>
                <?php elseif ($f['type'] === 'select'): ?>
                    <select id="<?= $fid ?>" name="<?= $nm ?>" class="form-input" <?= $req ?>><option value=""><?= te('— choose —') ?></option><?php foreach (($f['options'] ?? []) as $o): ?><option><?= htmlspecialchars($o) ?></option><?php endforeach; ?></select>
                <?php else: ?>
                    <input id="<?= $fid ?>" type="<?= in_array($f['type'], ['email', 'number'], true) ? $f['type'] : 'text' ?>" name="<?= $nm ?>" class="form-input" <?= $req ?>>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>

        <?php $preview = !empty($co['preview']); require __DIR__ . '/_billing.php'; ?>

        <?php // Shipping block: always rendered, shown/required toggled by JS per selected product. ?>
        <div id="coShipping" style="<?= (int) $p['requires_shipping'] === 1 ? '' : 'display:none;' ?>">
            <div style="font-weight:700;font-size:13px;margin:18px 0 8px;color:var(--text-2);"><?= te('Shipping address') ?></div>
            <div class="form-group"><input type="text" name="ship[name]" class="form-input" placeholder="<?= te('Recipient name') ?>"></div>
            <div class="form-group"><input type="text" name="ship[address]" class="form-input" placeholder="<?= te('Address') ?>"></div>
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">
                <div class="form-group"><input type="text" name="ship[city]" class="form-input" placeholder="<?= te('City') ?>"></div>
                <div class="form-group"><input type="text" name="ship[postcode]" class="form-input" placeholder="<?= te('Postcode') ?>"></div>
            </div>
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">
                <div class="form-group"><input type="text" name="ship[state]" class="form-input" placeholder="<?= te('State') ?>"></div>
                <div class="form-group"><input type="text" name="ship[country]" class="form-input" placeholder="<?= te('Country') ?>"></div>
            </div>
        </div>

        <?php if (count($gateways) > 0): ?>
            <div style="font-weight:700;font-size:13px;margin:18px 0 8px;color:var(--text-2);"><?= te('Payment method') ?></div>
            <?php foreach ($gateways as $i => $g): ?>
                <label style="display:flex;align-items:center;gap:10px;padding:11px 14px;border:1px solid var(--border);border-radius:10px;margin-bottom:8px;cursor:pointer;">
                    <input type="radio" name="gateway" value="<?= htmlspecialchars($g) ?>" <?= $i === 0 ? 'checked' : '' ?> required>
                    <?php $gw = payment_gateway($g); ?>
                    <span style="font-weight:600;"><i class="<?= htmlspecialchars($gw['icon'] ?? 'fa-solid fa-credit-card') ?>" style="margin-right:6px;color:var(--text-3);"></i><?= htmlspecialchars($gw['name'] ?? $g) ?></span>
                </label>
            <?php endforeach; ?>
        <?php else: ?>
            <div style="color:var(--error);font-size:13px;margin:14px 0;"><?= te('No payment method is available right now.') ?></div>
        <?php endif; ?>

        <?php require __DIR__ . '/_code.php'; ?>

        <div id="coBreakdown" style="border-top:1px solid var(--border);margin-top:16px;padding-top:14px;font-size:14px;">
            <?= $breakdownHtml($totals) ?>
        </div>

        <?php if (!empty($co['preview'])): ?>
            <button type="button" disabled class="btn btn-primary" style="width:100%;margin-top:18px;padding:13px;font-weight:700;opacity:.65;cursor:not-allowed;"><?= th('Pay {amount} · preview', ['amount' => '<span id="coPayLabel">' . format_currency($totals['total'], $cur['code']) . '</span>']) ?></button>
        <?php elseif (count($gateways) > 0): ?>
            <button type="submit" class="btn btn-primary" style="width:100%;margin-top:18px;padding:13px;font-weight:700;"><?= th('Pay {amount}', ['amount' => '<span id="coPayLabel">' . format_currency($totals['total'], $cur['code']) . '</span>']) ?></button>
        <?php endif; ?>
        <div style="text-align:center;font-size:11px;color:var(--text-3);margin-top:10px;"><i class="fa-solid fa-lock"></i> <?= te('Secure checkout') ?></div>
    </form>
</div>
<script>
    (function () {
        var data = <?= json_encode($pdata) ?>;
        var form = document.getElementById('buyForm');
        if (!form) return;
        var sel = document.getElementById('coSelProduct');
        var price = document.getElementById('coPrice');
        var breakdown = document.getElementById('coBreakdown');
        var payLabel = document.getElementById('coPayLabel');
        var shipping = document.getElementById('coShipping');

        function setShippingRequired(on) {
            if (!shipping) return;
            ['ship[address]', 'ship[country]'].forEach(function (n) {
                var el = shipping.querySelector('[name="' + n + '"]');
                if (el) { on ? el.setAttribute('required', 'required') : el.removeAttribute('required'); }
            });
        }
        function select(slug) {
            var d = data[slug]; if (!d) return;
            sel.value = slug;
            if (price) price.textContent = d.subtotal;
            if (breakdown) breakdown.innerHTML = d.breakdown;
            if (payLabel) payLabel.textContent = d.total;
            if (shipping) { shipping.style.display = d.requiresShipping ? '' : 'none'; setShippingRequired(d.requiresShipping); }
        }
        form.querySelectorAll('input[name=co_product]').forEach(function (r) {
            r.addEventListener('change', function () { if (r.checked) { select(r.value); codeSays(); } });
        });
        select(sel.value); // initialise (single product or first option)

        // A discount code: the server works out each product's lines with it
        var base = Object.assign({}, data), codeData = null;
        var codeMsg = document.getElementById('coCodeMsg');
        function codeSays() {
            if (!codeMsg || !codeData) return;
            var d = codeData.products[sel.value];
            codeMsg.style.color = d && d.applies ? 'var(--success)' : 'var(--text-2)';
            codeMsg.textContent = d && d.applies ? codeData.message : <?= json_encode(t("The code {code} doesn't apply to this item."), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?>.replace('{code}', codeData.code);
        }
        LX_CODE(form, function (res) {
            codeData = res && res.ok ? res : null;
            data = Object.assign({}, base, codeData ? codeData.products : {});
            select(sel.value);
            if (codeData) codeSays();
        });
<?php if (Tax::on('store')): ?>
        // The tax follows the country picked (and a business's tax ID): the server works the lines out again
        var quoteUrl = <?= json_encode(url('store/quote'), JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?>;
        function quote(withCode) {
            var fd = new FormData(form);
            if (!withCode) fd.delete('coupon');
            return fetch(quoteUrl, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); });
        }
        function requote() {
            quote(false).then(function (res) {
                if (!res || !res.ok) return;
                base = res.products;
                return codeData ? quote(true).then(function (res2) { if (res2 && res2.ok && codeData) codeData.products = res2.products; }) : null;
            }).then(function () {
                data = Object.assign({}, base, codeData ? codeData.products : {});
                select(sel.value);
            }).catch(function () {});
        }
        ['bill[country]', 'bill[tax_id]'].forEach(function (n) {
            var el = form.querySelector('[name="' + n + '"]');
            if (el) el.addEventListener('change', requote);
        });
<?php endif; ?>

        form.addEventListener('submit', function () {
            var d = data[sel.value] || {}; var v = d.totalRaw || 0; var c = <?= json_encode($cur['code']) ?>;
            try { if (window.fbq) fbq('track', 'InitiateCheckout', { value: v, currency: c }); } catch (e) {}
            try { if (window.ttq) ttq.track('InitiateCheckout', { value: v, currency: c }); } catch (e) {}
        });
    })();
</script>
