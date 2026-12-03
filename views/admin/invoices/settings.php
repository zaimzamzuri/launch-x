<?php ob_start(); $tabTitle = 'Invoice and tax settings'; ?>
<?php
$v = $values;
$checked = fn($k) => ($v[$k] ?? '0') === '1' ? 'checked' : '';
$countryOptions = function (string $selected, string $empty) {
    $h = '<option value="">' . htmlspecialchars($empty) . '</option>';
    foreach (countries() as $cc => $c) {
        $h .= '<option value="' . $cc . '"' . ($cc === $selected ? ' selected' : '') . '>' . htmlspecialchars($c[0]) . '</option>';
    }
    return $h;
};
$rows = $rules ?: [];
$rows[] = ['country' => '', 'name' => '', 'rate' => '']; // one empty row to add a country
$preview = Invoices::format((int) ($v['invoice_next_number'] ?: 1));
?>
<div class="page" style="max-width: 820px;">
    <style>
        .is-toggle { display: flex; align-items: flex-start; gap: 10px; margin-bottom: 14px; cursor: pointer; }
        .is-check { width: 18px; height: 18px; flex-shrink: 0; margin: 2px 0 0; }
        .is-help { font-size: 12.5px; color: var(--text-2); margin-top: 4px; }
        .is-pair { display: grid; grid-template-columns: 1fr 1fr; gap: 14px; }
        .is-rule { display: grid; grid-template-columns: 2fr 1.4fr 1fr auto; gap: 10px; align-items: end; margin-bottom: 10px; }
        .is-rule .form-group { margin: 0; }
        .is-mode { display: flex; flex-direction: column; gap: 8px; margin: 6px 0 16px; }
        .is-mode label { display: flex; gap: 10px; align-items: flex-start; cursor: pointer; }
        .is-mode input { margin-top: 3px; }
        .is-del { color: var(--error); border: 1px solid color-mix(in srgb, var(--error) 35%, var(--border)); min-height: 40px; }
        /* On wide screens the rows line up under the first row's labels; the others stay for screen readers */
        @media (min-width: 641px) {
            .is-rule + .is-rule .form-label { position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0 0 0 0); white-space: nowrap; }
        }
        @media (max-width: 640px) {
            .is-pair { grid-template-columns: 1fr; gap: 0; }
            .is-rule { grid-template-columns: 1fr 1fr; padding-bottom: 12px; border-bottom: 1px solid var(--border); }
            .is-rule .is-country { grid-column: 1 / -1; }
        }
    </style>
    <div class="page-header">
        <h1 class="page-title">Invoice and tax settings</h1>
        <div class="page-desc">What every new invoice says, and the tax charged on plans and in the store. Invoices already issued keep what they said.</div>
    </div>

    <?php if ($errors): ?>
        <div class="alert alert-error" role="alert" style="margin-bottom: 16px;">
            <?php foreach ($errors as $err): ?><div><?= htmlspecialchars($err) ?></div><?php endforeach; ?>
        </div>
    <?php endif; ?>

    <form method="POST" action="<?= url('admin/invoices/settings') ?>">
        <?php csrf_field(); ?>

        <div class="card" style="margin-bottom: 18px;"><div class="card-header"><h2 class="card-title">Invoices</h2></div><div class="card-body">
            <label class="is-toggle"><input type="checkbox" class="is-check" name="invoices_enabled" value="1" <?= $checked('invoices_enabled') ?>>
                <span>Issue an invoice for every paid plan payment and store order<span class="is-help" style="display: block;">Buyers find it in their billing history or on their order page, as a page and a PDF.</span></span></label>
            <div class="is-pair">
                <div class="form-group"><label for="is-prefix" class="form-label">Number prefix</label>
                    <input id="is-prefix" type="text" name="invoice_prefix" class="form-input" maxlength="20" value="<?= htmlspecialchars($v['invoice_prefix']) ?>" aria-describedby="is-prefix-help">
                    <div class="is-help" id="is-prefix-help">{YYYY}, {YY} and {MM} become the year and month.</div></div>
                <div class="is-pair" style="gap: 10px;">
                    <div class="form-group"><label for="is-next" class="form-label">Next number</label>
                        <input id="is-next" type="number" min="1" step="1" name="invoice_next_number" class="form-input" value="<?= htmlspecialchars($v['invoice_next_number']) ?>"></div>
                    <div class="form-group"><label for="is-digits" class="form-label">Digits</label>
                        <input id="is-digits" type="number" min="1" max="12" step="1" name="invoice_digits" class="form-input" value="<?= htmlspecialchars($v['invoice_digits']) ?>"></div>
                </div>
            </div>
            <div class="is-help" style="margin-top: -4px;">The next invoice will be <strong style="color: var(--text);"><?= htmlspecialchars($preview) ?></strong>. Numbers never repeat and leave no gaps.</div>
        </div></div>

        <div class="card" style="margin-bottom: 18px;"><div class="card-header"><h2 class="card-title">Seller</h2></div><div class="card-body">
            <div class="is-pair">
                <div class="form-group"><label for="is-sname" class="form-label">Business name</label>
                    <input id="is-sname" type="text" name="invoice_seller_name" class="form-input" maxlength="190" value="<?= htmlspecialchars($v['invoice_seller_name']) ?>" placeholder="<?= htmlspecialchars(setting('app_name', 'LaunchX')) ?>"></div>
                <div class="form-group"><label for="is-scountry" class="form-label">Country</label>
                    <select id="is-scountry" name="invoice_seller_country" class="form-input"><?= $countryOptions(strtoupper($v['invoice_seller_country']), 'The site\'s default country') ?></select></div>
            </div>
            <div class="form-group"><label for="is-saddr" class="form-label">Address</label>
                <textarea id="is-saddr" name="invoice_seller_address" class="form-input" rows="3" maxlength="500"><?= htmlspecialchars($v['invoice_seller_address']) ?></textarea></div>
            <div class="is-pair">
                <div class="form-group"><label for="is-staxid" class="form-label">Your tax ID</label>
                    <input id="is-staxid" type="text" name="invoice_seller_tax_id" class="form-input" maxlength="64" value="<?= htmlspecialchars($v['invoice_seller_tax_id']) ?>" placeholder="VAT, GST or SST number"></div>
                <div class="form-group"><label for="is-semail" class="form-label">Email on invoices</label>
                    <input id="is-semail" type="email" name="invoice_seller_email" class="form-input" maxlength="190" value="<?= htmlspecialchars($v['invoice_seller_email']) ?>" placeholder="billing@example.com"></div>
            </div>
            <div class="form-group" style="margin-bottom: 0;"><label for="is-notes" class="form-label">Note at the bottom</label>
                <textarea id="is-notes" name="invoice_notes" class="form-input" rows="2" maxlength="1000" placeholder="Thank you for your business."><?= htmlspecialchars($v['invoice_notes']) ?></textarea></div>
        </div></div>

        <div class="card" style="margin-bottom: 18px;"><div class="card-header"><h2 class="card-title">Tax by country</h2></div><div class="card-body">
            <label class="is-toggle"><input type="checkbox" class="is-check" name="tax_enabled" value="1" <?= $checked('tax_enabled') ?>>
                <span>Charge tax<span class="is-help" style="display: block;">At the rate for the buyer's country: their billing details, else the country they're browsing from.</span></span></label>
            <div style="display: flex; gap: 22px; flex-wrap: wrap; margin: 0 0 6px 28px;">
                <label class="is-toggle" style="margin-bottom: 8px;"><input type="checkbox" class="is-check" name="tax_plans" value="1" <?= $checked('tax_plans') ?>> On plans</label>
                <label class="is-toggle" style="margin-bottom: 8px;"><input type="checkbox" class="is-check" name="tax_store" value="1" <?= $checked('tax_store') ?>> In the store (products marked for tax)</label>
            </div>
            <fieldset style="border: 0; padding: 0; margin: 0;">
                <legend class="form-label" style="padding: 0;">Prices</legend>
                <div class="is-mode">
                    <label><input type="radio" name="tax_included" value="0" <?= $v['tax_included'] !== '1' ? 'checked' : '' ?>><span>Tax is added at checkout<span class="is-help" style="display: block;">A price of 20.00 with 8% tax costs 21.60.</span></span></label>
                    <label><input type="radio" name="tax_included" value="1" <?= $v['tax_included'] === '1' ? 'checked' : '' ?>><span>Prices include tax<span class="is-help" style="display: block;">A price of 21.60 with 8% tax costs 21.60, and the invoice shows the 1.60 tax in it.</span></span></label>
                </div>
            </fieldset>

            <div class="form-label">Rates</div>
            <div class="is-help" style="margin: -2px 0 10px;">A rate for each country you charge tax in. Leave the list empty to charge one rate everywhere.</div>
            <div id="is-rules">
                <?php foreach ($rows as $i => $r): ?>
                    <div class="is-rule">
                        <div class="form-group is-country"><label class="form-label" for="is-rc-<?= $i ?>" style="font-size: 12px;">Country</label>
                            <select id="is-rc-<?= $i ?>" name="rule_country[]" class="form-input"><?= $countryOptions(strtoupper((string) $r['country']), 'Choose a country') ?></select></div>
                        <div class="form-group"><label class="form-label" for="is-rn-<?= $i ?>" style="font-size: 12px;">Tax name</label>
                            <input id="is-rn-<?= $i ?>" type="text" name="rule_name[]" class="form-input" maxlength="40" value="<?= htmlspecialchars((string) $r['name']) ?>" placeholder="VAT"></div>
                        <div class="form-group"><label class="form-label" for="is-rr-<?= $i ?>" style="font-size: 12px;">Rate (%)</label>
                            <input id="is-rr-<?= $i ?>" type="number" min="0" max="100" step="0.001" name="rule_rate[]" class="form-input" value="<?= htmlspecialchars((string) $r['rate']) ?>"></div>
                        <button type="button" class="btn btn-ghost is-del" onclick="lxDropRule(this)" aria-label="Remove this rate"><i class="fas fa-trash" aria-hidden="true"></i></button>
                    </div>
                <?php endforeach; ?>
            </div>
            <button type="button" class="btn btn-ghost" style="border: 1px solid var(--input-border); margin-bottom: 18px;" onclick="lxAddRule()"><i class="fas fa-plus" aria-hidden="true"></i> Add a country</button>

            <div class="is-pair">
                <div class="form-group"><label for="is-drate" class="form-label">Rate everywhere else (%)</label>
                    <input id="is-drate" type="number" min="0" max="100" step="0.001" name="tax_default_rate" class="form-input" value="<?= htmlspecialchars($v['tax_default_rate']) ?>"></div>
                <div class="form-group"><label for="is-dname" class="form-label">Its name</label>
                    <input id="is-dname" type="text" name="tax_default_name" class="form-input" maxlength="40" value="<?= htmlspecialchars($v['tax_default_name']) ?>"></div>
            </div>
            <label class="is-toggle"><input type="checkbox" class="is-check" name="tax_reverse_charge" value="1" <?= $checked('tax_reverse_charge') ?>>
                <span>Reverse charge for businesses abroad<span class="is-help" style="display: block;">A buyer who gives a tax ID, in another country than yours, pays no tax; the invoice says they account for it.</span></span></label>
            <div class="form-group" style="margin-bottom: 0; max-width: 360px;"><label for="is-idlabel" class="form-label">What buyers' tax IDs are called</label>
                <input id="is-idlabel" type="text" name="tax_id_label" class="form-input" maxlength="40" value="<?= htmlspecialchars($v['tax_id_label']) ?>" placeholder="VAT number"></div>
        </div></div>

        <div style="display: flex; gap: 10px; flex-wrap: wrap;">
            <button type="submit" class="btn btn-primary">Save settings</button>
            <a href="<?= url('admin/invoices') ?>" class="btn btn-ghost">Back to invoices</a>
        </div>
    </form>
</div>
<script>
    function lxAddRule() {
        var box = document.getElementById('is-rules');
        var rows = box.querySelectorAll('.is-rule');
        var copy = rows[rows.length - 1].cloneNode(true);
        var n = Date.now();
        copy.querySelectorAll('select, input').forEach(function (el) {
            el.value = '';
            var old = el.id; el.id = old.replace(/-\d+$/, '-' + n);
            var lab = copy.querySelector('label[for="' + old + '"]'); if (lab) lab.setAttribute('for', el.id);
        });
        box.appendChild(copy);
        copy.querySelector('select').focus();
    }
    function lxDropRule(btn) {
        var box = document.getElementById('is-rules');
        var row = btn.closest('.is-rule');
        if (box.querySelectorAll('.is-rule').length > 1) { row.remove(); return; }
        row.querySelectorAll('select, input').forEach(function (el) { el.value = ''; });
    }
</script>
<?php $content = ob_get_clean(); require ROOT_PATH . '/views/layout.php'; ?>
