<?php ob_start(); ?>
<div class="page">
    <div class="page-header" style="display:flex;justify-content:space-between;align-items:flex-start;flex-wrap:wrap;gap:12px;">
        <div><h1 class="page-title">Store orders</h1><div class="page-desc"><?= number_format($total) ?> <?= (int) $total === 1 ? 'order' : 'orders' ?>, <?php if (!$revenue): ?><?= format_currency(0, default_currency()['code']) ?><?php else: ?><?= implode(' + ', array_map(fn($c, $t) => format_currency($t, $c ?: default_currency()['code']), array_keys($revenue), $revenue)) ?><?php endif; ?> paid</div></div>
        <a class="btn btn-ghost" href="<?= url('admin/store/orders/export') . (($q = http_build_query(array_filter(['q' => $search, 'status' => $status]))) ? '?' . $q : '') ?>"><i class="fas fa-download" aria-hidden="true"></i> Download CSV</a>
    </div>

    <div class="card" style="margin-bottom:18px;"><div class="card-body">
        <form method="GET" action="<?= url('admin/store/orders') ?>" style="display:flex;gap:10px;flex-wrap:wrap;">
            <input type="search" name="q" class="form-input" style="flex:1;min-width:200px;" placeholder="Order number, email, name or product" aria-label="Search orders" value="<?= htmlspecialchars($search) ?>">
            <select name="status" class="form-input" style="width:auto;" aria-label="Status">
                <?php foreach (['' => 'All statuses', 'paid' => 'Paid', 'pending' => 'Pending', 'failed' => 'Failed', 'cancelled' => 'Cancelled', 'refunded' => 'Refunded', 'disputed' => 'Disputed'] as $k => $lbl): ?>
                    <option value="<?= $k ?>" <?= $status === $k ? 'selected' : '' ?>><?= $lbl ?></option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="btn btn-primary">Apply</button>
        </form>
    </div></div>

    <div class="card"><div class="card-body" style="padding:0;overflow-x:auto;">
        <?php if (empty($orders)): ?>
            <div style="padding:40px;text-align:center;color:var(--text-3);">No orders yet.</div>
        <?php else: ?>
            <table style="width:100%;border-collapse:collapse;font-size:14px;">
                <thead><tr style="background:var(--surface-2);text-align:left;"><th style="padding:12px 16px;">Order</th><th style="padding:12px 16px;">Buyer</th><th style="padding:12px 16px;">Product</th><th style="padding:12px 16px;">Total</th><th style="padding:12px 16px;">Status</th><th style="padding:12px 16px;">Date</th><th style="padding:12px 16px;"><span style="position:absolute;left:0;top:0;width:1px;height:1px;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;">Action</span></th></tr></thead>
                <tbody>
                    <?php $badge = ['paid' => 'badge-green', 'pending' => 'badge-gray', 'failed' => 'badge-danger', 'cancelled' => 'badge-danger', 'refunded' => 'badge-danger', 'disputed' => 'badge-danger']; ?>
                    <?php foreach ($orders as $o): ?>
                        <tr style="border-top:1px solid var(--border);">
                            <td style="padding:12px 16px;font-family:monospace;font-size:12px;"><?= htmlspecialchars($o['order_number']) ?></td>
                            <td style="padding:12px 16px;"><?= htmlspecialchars($o['buyer_name'] ?: '—') ?><div style="font-size:12px;color:var(--text-3);"><?= htmlspecialchars($o['buyer_email']) ?></div></td>
                            <td style="padding:12px 16px;"><?= htmlspecialchars($o['product_name']) ?></td>
                            <td style="padding:12px 16px;font-weight:600;"><?= format_currency((float) $o['total'], $o['currency_code']) ?></td>
                            <td style="padding:12px 16px;"><span class="badge <?= $badge[$o['status']] ?? 'badge-gray' ?>"><?= htmlspecialchars(ucfirst((string) $o['status'])) ?></span></td>
                            <td style="padding:12px 16px;color:var(--text-3);font-size:12px;white-space:nowrap;"><?= local_date($o['created_at'], 'M j, Y, g:i A') ?></td>
                            <td style="padding:12px 16px;text-align:right;"><a href="<?= url('admin/store/orders/' . $o['id']) ?>" class="btn btn-ghost btn-sm" style="white-space:nowrap;" aria-label="View order <?= htmlspecialchars($o['order_number']) ?>">View</a></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div></div>

    <?php if ($totalPages > 1): ?>
        <nav aria-label="Pages" style="display:flex;gap:8px;justify-content:center;flex-wrap:wrap;margin-top:18px;">
            <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                <a href="<?= url('admin/store/orders?page=' . $i . '&q=' . urlencode($search) . '&status=' . urlencode($status)) ?>" class="btn <?= $i === $page ? 'btn-primary' : 'btn-ghost' ?> btn-sm" aria-label="Page <?= $i ?>"<?= $i === $page ? ' aria-current="page"' : '' ?>><?= $i ?></a>
            <?php endfor; ?>
        </nav>
    <?php endif; ?>
</div>
<?php $content = ob_get_clean(); ?>
<?php require __DIR__ . '/../../layout.php'; ?>
