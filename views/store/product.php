<?php ob_start(); ?>
<?php
$purl = url('store/' . $product['slug']);
$pixelEvent = 'ViewContent';
$pixelData = ['content_name' => $product['name'], 'value' => $totals['subtotal'], 'currency' => $cur['code']];
include __DIR__ . '/_pixels.php';
$co = [
    'product' => $product,
    'cur' => $cur,
    'currencies' => $currencies,
    'totals' => $totals,
    'gateways' => $gateways,
    'fields' => $fields,
    'heading' => '',
    'hidden' => ['slug' => $product['slug']],
    'redirect' => $purl,
    'show_switcher' => false, // the top bar already has a switcher
];
?>
<div style="max-width:920px;margin:0 auto;padding:28px 20px;">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:20px;flex-wrap:wrap;gap:12px;">
        <a href="<?= url('store') ?>" style="color:var(--text-2);text-decoration:none;font-weight:600;"><i class="fa-solid fa-arrow-left"></i> <?= te('Store') ?></a>
        <?php if (count($currencies) > 1): ?>
            <form method="POST" action="<?= url('store/set-currency') ?>">
                <?php csrf_field(); ?>
                <input type="hidden" name="redirect" value="<?= htmlspecialchars($purl) ?>">
                <select name="currency" class="form-input" style="width:auto;" onchange="this.form.submit()">
                    <?php foreach ($currencies as $c): ?>
                        <option value="<?= htmlspecialchars($c['code']) ?>" <?= $c['code'] === $cur['code'] ? 'selected' : '' ?>><?= htmlspecialchars($c['code']) ?> (<?= htmlspecialchars($c['symbol']) ?>)</option>
                    <?php endforeach; ?>
                </select>
            </form>
        <?php endif; ?>
    </div>

    <div style="display:grid;grid-template-columns:1fr 1fr;gap:30px;align-items:start;" class="sq-prod-grid">
        <div>
            <?php if ($product['image_path']): ?>
                <img src="<?= htmlspecialchars(url($product['image_path'])) ?>" alt="" style="width:100%;border-radius:14px;border:1px solid var(--border);">
            <?php endif; ?>
            <?php if (trim((string) $product['description']) !== ''): ?>
                <div style="margin-top:18px;color:var(--text-2);line-height:1.7;"><?= nl2br(htmlspecialchars($product['description'])) ?></div>
            <?php endif; ?>
        </div>

        <?php if (empty($priced) || !empty($soldOut)): ?>
            <div style="background:var(--surface);border:1px solid var(--border);border-radius:16px;padding:24px;align-self:start;">
                <div style="font-weight:700;margin-bottom:6px;"><?= !empty($soldOut) ? te('Sold out') : te('Not sold in {currency}', ['currency' => $cur['code']]) ?></div>
                <p style="color:var(--text-2);margin:0;"><?= !empty($soldOut) ? te('This item is sold out for now. Please check back later.') : te('Please choose another currency to buy this item.') ?></p>
                <?php if (empty($soldOut) && count($currencies) > 1): ?>
                    <form method="POST" action="<?= url('store/set-currency') ?>" style="margin-top:14px;">
                        <?php csrf_field(); ?>
                        <input type="hidden" name="redirect" value="<?= htmlspecialchars($purl) ?>">
                        <select name="currency" class="form-input" aria-label="<?= te('Currency') ?>" style="width:auto;" onchange="this.form.submit()">
                            <?php foreach ($currencies as $c): ?>
                                <option value="<?= htmlspecialchars($c['code']) ?>" <?= $c['code'] === $cur['code'] ? 'selected' : '' ?>><?= htmlspecialchars($c['code']) ?> (<?= htmlspecialchars($c['symbol']) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </form>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <?php include __DIR__ . '/_checkout.php'; ?>
        <?php endif; ?>
    </div>
</div>
<style>@media(max-width:760px){.sq-prod-grid{grid-template-columns:1fr !important;}}</style>
<?php $content = ob_get_clean(); ?>
<?php require __DIR__ . '/../layout.php'; ?>
