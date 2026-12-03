<?php ob_start(); ?>
<div style="max-width:1100px;margin:0 auto;padding:32px 20px;">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:28px;flex-wrap:wrap;gap:12px;">
        <a href="<?= url('/') ?>" style="font-size:22px;font-weight:800;color:var(--text);text-decoration:none;"><?= htmlspecialchars(setting('app_name', 'Store')) ?></a>
        <?php if (count($currencies) > 1): ?>
            <form method="POST" action="<?= url('store/set-currency') ?>">
                <?php csrf_field(); ?>
                <input type="hidden" name="redirect" value="<?= htmlspecialchars(url('store')) ?>">
                <select name="currency" class="form-input" aria-label="<?= te('Currency') ?>" style="width:auto;" onchange="this.form.submit()">
                    <?php foreach ($currencies as $c): ?>
                        <option value="<?= htmlspecialchars($c['code']) ?>" <?= $c['code'] === $cur['code'] ? 'selected' : '' ?>><?= htmlspecialchars($c['code']) ?> (<?= htmlspecialchars($c['symbol']) ?>)</option>
                    <?php endforeach; ?>
                </select>
            </form>
        <?php endif; ?>
    </div>

    <h1 style="font-size:28px;font-weight:800;margin-bottom:24px;"><?= te('Store') ?></h1>

    <?php if (empty($products)): ?>
        <p style="color:var(--text-3);"><?= te('No products available yet.') ?></p>
    <?php else: ?>
        <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(240px,1fr));gap:20px;">
            <?php foreach ($products as $p): ?>
                <a href="<?= url('store/' . $p['slug']) ?>" style="border:1px solid var(--border);border-radius:14px;overflow:hidden;text-decoration:none;color:var(--text);background:var(--surface);display:block;">
                    <?php if ($p['image_path']): ?>
                        <img src="<?= htmlspecialchars(url($p['image_path'])) ?>" alt="" style="width:100%;aspect-ratio:16/10;object-fit:cover;display:block;">
                    <?php else: ?>
                        <div style="aspect-ratio:16/10;background:var(--surface-2);display:flex;align-items:center;justify-content:center;color:var(--text-3);"><i class="fa-solid fa-box" style="font-size:30px;"></i></div>
                    <?php endif; ?>
                    <div style="padding:14px;">
                        <div style="font-weight:700;margin-bottom:6px;"><?= htmlspecialchars($p['name']) ?></div>
                        <?php $pp = explicit_price($p, $cur['code']); ?>
                        <?php if ($pp === null): ?>
                            <div style="color:var(--text-2);font-weight:600;"><?= te('Not sold in {currency}', ['currency' => $cur['code']]) ?></div>
                        <?php else: ?>
                            <div style="color:var(--accent-ink);font-weight:800;font-size:18px;"><?= format_currency($pp, $cur['code']) ?></div>
                        <?php endif; ?>
                    </div>
                </a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
<?php $content = ob_get_clean(); ?>
<?php require __DIR__ . '/../layout.php'; ?>
