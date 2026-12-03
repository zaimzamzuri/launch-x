<?php ob_start(); ?>
<?php
$o = $order;
$cur = $o['currency_code'];
$custom = !empty($o['custom_fields']) ? json_decode($o['custom_fields'], true) : [];
$ship = !empty($o['shipping']) ? json_decode($o['shipping'], true) : [];
$row = function ($l, $v) { echo '<div style="display:flex;justify-content:space-between;gap:12px;padding:7px 0;font-size:14px;border-bottom:1px solid var(--border);"><span style="color:var(--text-3);">' . $l . '</span><span style="font-weight:600;text-align:right;overflow-wrap:anywhere;min-width:0;">' . $v . '</span></div>'; };
?>
<div class="page" style="max-width:760px;">
    <div class="page-header" style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;">
        <h1 class="page-title" style="overflow-wrap:anywhere;">Order <?= htmlspecialchars($o['order_number']) ?></h1>
        <a href="<?= url('admin/store/orders') ?>" class="btn btn-ghost" style="white-space:nowrap;">Back to orders</a>
    </div>

    <div class="card" style="margin-bottom:18px;"><div class="card-header"><h2 class="card-title">Summary</h2></div><div class="card-body">
        <?php $row('Status', '<span class="badge ' . ($o['status'] === 'paid' ? 'badge-green' : 'badge-gray') . '">' . htmlspecialchars(ucfirst((string) $o['status'])) . '</span>'); ?>
        <?php $row('Product', htmlspecialchars($o['product_name'])); ?>
        <?php $row('Subtotal', format_currency((float) $o['subtotal'], $cur)); ?>
        <?php if (!empty($o['coupon_code'])) $row('Code ' . htmlspecialchars((string) $o['coupon_code']), '−' . format_currency((float) $o['discount_amount'], $cur)); ?>
        <?php if ((float) $o['tax_amount'] > 0) $row(htmlspecialchars(Tax::label(['name' => $o['tax_name'] ?? 'Tax', 'rate' => $o['tax_rate'] ?? 0])) . (!empty($o['tax_included']) ? ' (included)' : ''), format_currency((float) $o['tax_amount'], $cur)); ?>
        <?php if ((float) $o['shipping_amount'] > 0) $row('Shipping', format_currency((float) $o['shipping_amount'], $cur)); ?>
        <?php if ((float) $o['fee_amount'] > 0) $row('Fee', format_currency((float) $o['fee_amount'], $cur)); ?>
        <?php $row('Total', format_currency((float) $o['total'], $cur)); ?>
        <?php $row('Paid with', htmlspecialchars(ucfirst((string) $o['gateway']))); ?>
        <?php $row('Payment ID', htmlspecialchars((string) ($o['payment_id'] ?: '—'))); ?>
        <?php $row('Date', local_date($o['created_at'], 'M j, Y, g:i A')); ?>
        <?php if (!empty($invoice)) $row('Invoice', '<a href="' . htmlspecialchars(Invoices::url($invoice)) . '" target="_blank" rel="noopener" style="color:var(--accent-ink);">' . htmlspecialchars($invoice['number']) . '</a> · <a href="' . htmlspecialchars(Invoices::url($invoice, true)) . '" style="color:var(--accent-ink);">PDF</a>'); ?>
    </div></div>

    <div class="card" style="margin-bottom:18px;"><div class="card-header"><h2 class="card-title">Buyer</h2></div><div class="card-body">
        <?php $row('Name', htmlspecialchars($o['buyer_name'] ?: '—')); ?>
        <?php $row('Email', htmlspecialchars($o['buyer_email'])); ?>
        <?php if ($o['buyer_phone']) $row('Phone', htmlspecialchars($o['buyer_phone'])); ?>
        <?php foreach (($custom ?: []) as $f): ?><?php $row(htmlspecialchars($f['label'] ?? ''), htmlspecialchars($f['value'] ?? '')); ?><?php endforeach; ?>
    </div></div>

    <?php if (!empty($ship)): ?>
        <div class="card" style="margin-bottom:18px;"><div class="card-header"><h2 class="card-title">Shipping</h2></div><div class="card-body">
            <?php foreach ($ship as $k => $v): if ($v !== '') $row(ucfirst($k), htmlspecialchars($v)); endforeach; ?>
        </div></div>
    <?php endif; ?>

    <?php if (!empty($o['delivered'])): ?>
        <div class="card"><div class="card-header"><h2 class="card-title">Delivered</h2></div><div class="card-body">
            <div style="font-family:monospace;font-size:13px;word-break:break-all;white-space:pre-wrap;"><?= htmlspecialchars($o['delivered']) ?></div>
        </div></div>
    <?php endif; ?>
</div>
<?php $content = ob_get_clean(); ?>
<?php require __DIR__ . '/../../layout.php'; ?>
