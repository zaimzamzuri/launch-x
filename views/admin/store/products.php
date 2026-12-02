<?php ob_start(); ?>
<div class="page">
    <div class="page-header" style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;">
        <div>
            <h1 class="page-title">Products</h1>
            <div class="page-desc">The products in your store. Your shop is at <a href="<?= url('store') ?>" target="_blank" rel="noopener">/store</a>.</div>
        </div>
        <a href="<?= url('admin/store/products/create') ?>" class="btn btn-primary" style="white-space:nowrap;"><i class="fa-solid fa-plus" style="margin-right:6px;" aria-hidden="true"></i>New product</a>
    </div>

    <div class="card">
        <div class="card-body" style="padding:0;overflow-x:auto;">
            <?php if (empty($products)): ?>
                <div style="padding:40px;text-align:center;color:var(--text-3);">No products yet.</div>
            <?php else: ?>
                <table style="width:100%;border-collapse:collapse;font-size:14px;">
                    <thead><tr style="background:var(--surface-2);text-align:left;">
                        <th style="padding:12px 16px;">Product</th><th style="padding:12px 16px;">Price</th>
                        <th style="padding:12px 16px;">Delivery</th><th style="padding:12px 16px;">Status</th>
                        <th style="padding:12px 16px;text-align:right;"><span style="position:absolute;left:0;top:0;width:1px;height:1px;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;">Actions</span></th>
                    </tr></thead>
                    <tbody>
                        <?php foreach ($products as $p): ?>
                            <tr style="border-top:1px solid var(--border);">
                                <td style="padding:12px 16px;">
                                    <div style="display:flex;align-items:center;gap:12px;">
                                        <?php if ($p['image_path']): ?><img src="<?= htmlspecialchars(url($p['image_path'])) ?>" alt="" style="width:42px;height:42px;border-radius:8px;object-fit:cover;"><?php else: ?><div style="width:42px;height:42px;border-radius:8px;background:var(--surface-2);display:flex;align-items:center;justify-content:center;color:var(--text-3);"><i class="fa-solid fa-box" aria-hidden="true"></i></div><?php endif; ?>
                                        <div><div style="font-weight:600;"><?= htmlspecialchars($p['name']) ?></div><div style="font-size:12px;color:var(--text-3);font-family:monospace;">/store/<?= htmlspecialchars($p['slug']) ?></div></div>
                                    </div>
                                </td>
                                <td style="padding:12px 16px;font-weight:600;"><?= format_currency((float) $p['amount'], default_currency()['code']) ?></td>
                                <td style="padding:12px 16px;color:var(--text-2);"><?= htmlspecialchars(ucfirst($p['delivery_type'] ?: 'none')) ?><?php if ($p['delivery_type'] === 'keys'): ?> <span style="font-size:11px;color:var(--text-3);">(<?= (int) ($stock[$p['id']] ?? 0) ?> in stock)</span><?php endif; ?></td>
                                <td style="padding:12px 16px;"><span class="badge <?= $p['is_active'] ? 'badge-green' : 'badge-gray' ?>"><?= $p['is_active'] ? 'On sale' : 'Hidden' ?></span></td>
                                <td style="padding:12px 16px;text-align:right;white-space:nowrap;">
                                    <a href="<?= url('admin/store/products/edit/' . $p['id']) ?>" class="btn btn-ghost btn-sm" aria-label="Edit <?= htmlspecialchars($p['name']) ?>">Edit</a>
                                    <form method="POST" action="<?= url('admin/store/products/delete/' . $p['id']) ?>" style="display:inline;" onsubmit="return confirm('Delete this product?')"><?php csrf_field(); ?><button type="submit" class="btn btn-ghost btn-sm" style="color:var(--error);" aria-label="Delete <?= htmlspecialchars($p['name']) ?>">Delete</button></form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php $content = ob_get_clean(); ?>
<?php require __DIR__ . '/../../layout.php'; ?>
