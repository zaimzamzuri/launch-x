<?php ob_start(); ?>
<?php
$cur = array_values(array_filter(get_currency_map(), fn($c) => !empty($c['enabled'])));
if (empty($cur)) { $g = global_currency(); $cur = [['code' => $g['code'], 'symbol' => $g['symbol']]]; }
$feeFixed = array_change_key_case((array) (json_decode(setting('store_fee_fixed', '') ?: '[]', true) ?: []), CASE_UPPER);
$shipFee = array_change_key_case((array) (json_decode(setting('store_shipping_fee', '') ?: '[]', true) ?: []), CASE_UPPER);
$toggle = function ($key, $default = '1') {
    $on = setting($key, $default) === '1';
    echo '<input type="hidden" name="' . $key . '" value="0"><input type="checkbox" class="ss-check" name="' . $key . '" value="1" ' . ($on ? 'checked' : '') . '>';
};
?>
<div class="page" style="max-width:760px;">
    <style>
        .ss-toggle { display:flex; align-items:center; gap:8px; margin-bottom:14px; cursor:pointer; }
        .ss-check { width:18px; height:18px; flex-shrink:0; margin:0; }
        @media (max-width: 600px) { .ss-pair { grid-template-columns:1fr !important; gap:0 !important; } }
    </style>
    <div class="page-header"><h1 class="page-title">Store settings</h1></div>
    <form method="POST" action="<?= url('admin/store/settings') ?>">
        <?php csrf_field(); ?>

        <div class="card" style="margin-bottom:18px;"><div class="card-header"><h2 class="card-title">General</h2></div><div class="card-body">
            <label class="ss-toggle"><?php $toggle('store_enabled'); ?> Turn the store on (the shop and the Store menu)</label>
            <label class="ss-toggle"><?php $toggle('store_currency_switcher'); ?> Let buyers switch currency in the shop</label>
            <div class="form-group"><label for="ss_store_page_prefix" class="form-label">Address prefix for pages</label><input id="ss_store_page_prefix" type="text" name="store_page_prefix" class="form-input" style="max-width:200px;" value="<?= htmlspecialchars(setting('store_page_prefix', 'p')) ?>" placeholder="p"><div style="font-size:12px;color:var(--text-3);margin-top:4px;">Pages live at <code>/{prefix}/{slug}</code>. Leave it blank for <code>/{slug}</code>.</div></div>
        </div></div>

        <div class="card" style="margin-bottom:18px;"><div class="card-header"><h2 class="card-title">Tax</h2></div><div class="card-body">
            <label class="ss-toggle"><?php $toggle('store_tax_enabled', '0'); ?> Add tax to products marked for tax</label>
            <div class="ss-pair" style="display:grid;grid-template-columns:2fr 1fr;gap:14px;">
                <div class="form-group"><label for="ss_store_tax_name" class="form-label">Tax name</label><input id="ss_store_tax_name" type="text" name="store_tax_name" class="form-input" value="<?= htmlspecialchars(setting('store_tax_name', 'Tax')) ?>"></div>
                <div class="form-group"><label for="ss_store_tax_rate" class="form-label">Tax rate (%)</label><input id="ss_store_tax_rate" type="number" step="0.01" name="store_tax_rate" class="form-input" value="<?= htmlspecialchars(setting('store_tax_rate', '0')) ?>"></div>
            </div>
        </div></div>

        <div class="card" style="margin-bottom:18px;"><div class="card-header"><h2 class="card-title">Payment fee paid by the buyer</h2></div><div class="card-body">
            <label class="ss-toggle"><?php $toggle('store_fee_enabled', '0'); ?> Add a payment fee at checkout</label>
            <div class="ss-pair" style="display:grid;grid-template-columns:2fr 1fr;gap:14px;">
                <div class="form-group"><label for="ss_store_fee_label" class="form-label">Fee label</label><input id="ss_store_fee_label" type="text" name="store_fee_label" class="form-input" value="<?= htmlspecialchars(setting('store_fee_label', 'Processing fee')) ?>"></div>
                <div class="form-group"><label for="ss_store_fee_percent" class="form-label">Fee (%)</label><input id="ss_store_fee_percent" type="number" step="0.01" name="store_fee_percent" class="form-input" value="<?= htmlspecialchars(setting('store_fee_percent', '0')) ?>"></div>
            </div>
            <div class="form-label" style="margin-top:6px;">Fixed fee in each currency</div>
            <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(150px,1fr));gap:10px;">
                <?php foreach ($cur as $c): $code = strtoupper($c['code']); ?>
                    <div class="form-group" style="margin:0;"><label for="ss_store_fee_fixed_<?= htmlspecialchars($code) ?>" class="form-label" style="font-size:12px;"><span style="position:absolute;left:0;top:0;width:1px;height:1px;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;">Fixed fee, </span><?= htmlspecialchars($code) ?></label><input id="ss_store_fee_fixed_<?= htmlspecialchars($code) ?>" type="number" step="<?= currency_step($code) ?>" min="0" name="store_fee_fixed[<?= htmlspecialchars($code) ?>]" class="form-input" value="<?= htmlspecialchars((string) ($feeFixed[$code] ?? '')) ?>"></div>
                <?php endforeach; ?>
            </div>
        </div></div>

        <div class="card" style="margin-bottom:18px;"><div class="card-header"><h2 class="card-title">Shipping fee in each currency</h2></div><div class="card-body">
            <div style="font-size:12px;color:var(--text-3);margin-bottom:10px;">Added to products that need shipping.</div>
            <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(150px,1fr));gap:10px;">
                <?php foreach ($cur as $c): $code = strtoupper($c['code']); ?>
                    <div class="form-group" style="margin:0;"><label for="ss_store_shipping_fee_<?= htmlspecialchars($code) ?>" class="form-label" style="font-size:12px;"><span style="position:absolute;left:0;top:0;width:1px;height:1px;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;">Shipping fee, </span><?= htmlspecialchars($code) ?></label><input id="ss_store_shipping_fee_<?= htmlspecialchars($code) ?>" type="number" step="<?= currency_step($code) ?>" min="0" name="store_shipping_fee[<?= htmlspecialchars($code) ?>]" class="form-input" value="<?= htmlspecialchars((string) ($shipFee[$code] ?? '')) ?>"></div>
                <?php endforeach; ?>
            </div>
        </div></div>

        <button type="submit" class="btn btn-primary" style="padding:12px 30px;">Save settings</button>
    </form>
</div>
<?php $content = ob_get_clean(); ?>
<?php require __DIR__ . '/../../layout.php'; ?>
