<?php ob_start(); ?>
<?php
$p = $product;
$isEdit = !empty($p);
$cur = array_values(array_filter(get_currency_map(), fn($c) => !empty($c['enabled'])));
if (empty($cur)) { $g = global_currency(); $cur = [['code' => $g['code'], 'symbol' => $g['symbol']]]; }
$defaultCode = strtoupper(default_currency()['code']);
$prices = $isEdit && !empty($p['prices']) ? array_change_key_case(json_decode($p['prices'], true) ?: [], CASE_UPPER) : [];
$dtype = $p['delivery_type'] ?? 'none';
$val = fn($k, $d = '') => htmlspecialchars((string) ($p[$k] ?? $d));
?>
<div class="page" style="max-width:920px;">
    <div class="page-header" style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;">
        <h1 class="page-title"><?= $isEdit ? 'Edit product' : 'New product' ?></h1>
        <a href="<?= url('admin/store/products') ?>" class="btn btn-ghost" style="white-space:nowrap;">Back to products</a>
    </div>

    <form method="POST" enctype="multipart/form-data">
        <?php csrf_field(); ?>

        <div class="card" style="margin-bottom:20px;"><div class="card-header"><h2 class="card-title">General</h2></div><div class="card-body">
            <div class="form-group"><label for="pr_name" class="form-label">Name</label><input id="pr_name" type="text" name="name" class="form-input" required value="<?= $val('name') ?>"></div>
            <div class="form-group"><label for="pr_slug" class="form-label">Address <span style="color:var(--text-3);font-weight:400;">(optional, made from the name if blank)</span></label><input id="pr_slug" type="text" name="slug" class="form-input" value="<?= $val('slug') ?>"></div>
            <div class="form-group"><label for="pr_description" class="form-label">Description</label><textarea id="pr_description" name="description" class="form-input" rows="4"><?= $val('description') ?></textarea></div>
            <div class="form-group"><label for="pr_image" class="form-label">Image</label>
                <?php if ($isEdit && $p['image_path']): ?><div style="margin-bottom:8px;"><img src="<?= htmlspecialchars(url($p['image_path'])) ?>" alt="Current product image" style="height:70px;border-radius:8px;"></div><?php endif; ?>
                <input id="pr_image" type="file" name="image" accept="image/png,image/jpeg,image/gif,image/webp" class="form-input">
            </div>
            <div class="form-group"><label for="pr_sort" class="form-label">Sort order</label><input id="pr_sort" type="number" name="sort" class="form-input" style="max-width:120px;" value="<?= $val('sort', '0') ?>"></div>
        </div></div>

        <div class="card" style="margin-bottom:20px;"><div class="card-header"><h2 class="card-title">Price in each currency</h2></div><div class="card-body">
            <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(180px,1fr));gap:14px;">
                <?php foreach ($cur as $c): $code = strtoupper($c['code']); $v = $prices[$code] ?? ($code === $defaultCode && $isEdit ? number_format((float) $p['amount'], currency_decimals($code), '.', '') : ''); ?>
                    <div class="form-group" style="margin:0;">
                        <label for="pr_prices_<?= htmlspecialchars($code) ?>" class="form-label" style="font-size:12px;"><?= htmlspecialchars($code) ?> (<?= htmlspecialchars($c['symbol'] ?? $code) ?>)<?= $code === $defaultCode ? ' <span style="color:var(--accent-ink)">(default)</span>' : '' ?></label>
                        <input id="pr_prices_<?= htmlspecialchars($code) ?>" type="number" step="<?= currency_step($code) ?>" min="0" name="prices[<?= htmlspecialchars($code) ?>]" class="form-input" value="<?= htmlspecialchars((string) $v) ?>" <?= $code === $defaultCode ? 'required' : '' ?>>
                    </div>
                <?php endforeach; ?>
            </div>
        </div></div>

        <div class="card" style="margin-bottom:20px;"><div class="card-header"><h2 class="card-title">Delivery</h2></div><div class="card-body">
            <div class="form-group"><label for="dtype" class="form-label">Type</label>
                <select name="delivery_type" class="form-input" id="dtype" onchange="dToggle()">
                    <option value="none" <?= $dtype === 'none' ? 'selected' : '' ?>>None (you deliver it)</option>
                    <option value="download" <?= $dtype === 'download' ? 'selected' : '' ?>>Download or link</option>
                    <option value="text" <?= $dtype === 'text' ? 'selected' : '' ?>>Licence text (the same for every buyer)</option>
                    <option value="keys" <?= $dtype === 'keys' ? 'selected' : '' ?>>Licence keys (one used per sale)</option>
                </select>
            </div>
            <div class="form-group d-content" style="<?= in_array($dtype, ['download', 'text']) ? '' : 'display:none;' ?>"><label for="pr_delivery_content" class="form-label" id="dcLabel"><?= $dtype === 'download' ? 'Link' : 'Licence text' ?></label><textarea id="pr_delivery_content" name="delivery_content" class="form-input" rows="2"><?= $val('delivery_content') ?></textarea></div>
            <div class="form-group d-keys" style="<?= $dtype === 'keys' ? '' : 'display:none;' ?>">
                <label for="pr_new_keys" class="form-label">Add licence keys <span style="color:var(--text-3);font-weight:400;">(one per line, added to the stock)</span></label>
                <?php if ($isEdit): ?><div style="font-size:12px;color:var(--text-3);margin-bottom:6px;"><?= (int) ($stock ?? 0) ?> available of <?= (int) ($totalKeys ?? 0) ?> total</div><?php endif; ?>
                <textarea id="pr_new_keys" name="new_keys" class="form-input" rows="4" placeholder="KEY-AAA-111&#10;KEY-BBB-222"></textarea>
            </div>
        </div></div>

        <div class="card" style="margin-bottom:20px;"><div class="card-header"><h2 class="card-title">Options</h2></div><div class="card-body">
            <label class="pr-check" style="margin-bottom:10px;"><input type="checkbox" name="is_active" <?= !$isEdit || $p['is_active'] ? 'checked' : '' ?>> On sale</label>
            <label class="pr-check" style="margin-bottom:10px;"><input type="checkbox" name="taxable" <?= !$isEdit || $p['taxable'] ? 'checked' : '' ?>> Add store tax</label>
            <label class="pr-check"><input type="checkbox" name="requires_shipping" <?= $isEdit && $p['requires_shipping'] ? 'checked' : '' ?>> Needs shipping (asks for an address)</label>
            <div style="font-size:12px;color:var(--text-3);margin-top:12px;border-top:1px solid var(--border);padding-top:12px;">Payment methods, extra checkout fields, search settings and tracking pixels are set on the page that sells this product, in <a href="<?= url('admin/store/pages') ?>">Store, Pages</a>.</div>
        </div></div>

        <button type="submit" class="btn btn-primary" style="padding:12px 30px;">Save product</button>
    </form>
</div>

<script>
    function dToggle() {
        var t = document.getElementById('dtype').value;
        document.querySelector('.d-content').style.display = (t === 'download' || t === 'text') ? '' : 'none';
        document.querySelector('.d-keys').style.display = (t === 'keys') ? '' : 'none';
        document.getElementById('dcLabel').textContent = (t === 'download') ? 'Link' : 'Licence text';
    }
</script>
<style>
    .pr-check { display:flex; align-items:center; gap:8px; cursor:pointer; }
    .pr-check input[type="checkbox"] { width:18px; height:18px; flex-shrink:0; margin:0; }
</style>
<?php $content = ob_get_clean(); ?>
<?php require __DIR__ . '/../../layout.php'; ?>
