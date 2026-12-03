<?php ob_start(); ?>
<?php
$cur = $order['currency_code'];
$paid = $order['status'] === 'paid';
$delivered = (string) ($order['delivered'] ?? '');
$isUrl = $delivered !== '' && preg_match('#^https?://#i', $delivered);
if ($paid) {
    $pixelEvent = 'Purchase';
    $pixelData = ['value' => (float) $order['total'], 'currency' => $cur, 'content_name' => $order['product_name']];
    $pixelEventId = $order['order_number'];
    include __DIR__ . '/_pixels.php';
}
?>
<div style="max-width:620px;margin:0 auto;padding:48px 20px;">
    <div style="text-align:center;margin-bottom:26px;">
        <div style="width:64px;height:64px;border-radius:50%;background:<?= $paid ? 'color-mix(in srgb,var(--accent) 14%,transparent)' : 'var(--surface-2)' ?>;display:flex;align-items:center;justify-content:center;margin:0 auto 16px;">
            <i class="fa-solid <?= $paid ? 'fa-check' : 'fa-clock' ?>" style="font-size:26px;color:<?= $paid ? 'var(--accent)' : 'var(--text-3)' ?>;"></i>
        </div>
        <h1 style="font-size:26px;font-weight:800;margin:0 0 6px;"><?= $paid ? te('Thank you!') : te('Order received') ?></h1>
        <p style="color:var(--text-3);margin:0;"><?= $paid ? te('Your payment was successful.') : te('We are confirming your payment…') ?></p>
    </div>

    <div style="background:var(--surface);border:1px solid var(--border);border-radius:16px;padding:24px;">
        <?php $row = function ($l, $v) { echo '<div style="display:flex;justify-content:space-between;padding:7px 0;font-size:14px;"><span style="color:var(--text-3);">' . $l . '</span><span style="font-weight:600;text-align:right;">' . $v . '</span></div>'; }; ?>
        <?php $row(te('Order'), htmlspecialchars($order['order_number'])); ?>
        <?php
        $lineItems = !empty($order['items']) ? json_decode((string) $order['items'], true) : null;
        if (is_array($lineItems) && $lineItems):
            foreach ($lineItems as $li):
                $label = htmlspecialchars($li['name'] ?? '') . ((int) ($li['qty'] ?? 1) > 1 ? ' × ' . (int) $li['qty'] : '');
                $amt = (float) ($li['total'] ?? 0) <= 0 ? te('Free') : format_currency((float) $li['total'], $cur);
                $row($label, $amt);
            endforeach;
        else:
            $row(te('Item'), htmlspecialchars($order['product_name']));
        endif;
        ?>
        <?php $row(te('Total'), format_currency((float) $order['total'], $cur)); ?>
        <?php $statusLabels = ['paid' => t('Paid'), 'pending' => t('Pending'), 'failed' => t('Failed'), 'cancelled' => t('Cancelled'), 'refunded' => t('Refunded'), 'disputed' => t('Disputed')]; ?>
        <?php $row(te('Status'), htmlspecialchars($statusLabels[$order['status']] ?? ucfirst((string) $order['status']))); ?>

        <?php if ($paid && $delivered !== ''): ?>
            <div style="margin-top:18px;padding:16px;background:color-mix(in srgb,var(--accent) 7%,transparent);border:1px solid color-mix(in srgb,var(--accent) 25%,transparent);border-radius:12px;">
                <div style="font-weight:700;font-size:13px;margin-bottom:8px;"><i class="fa-solid fa-gift" style="margin-right:6px;color:var(--accent-ink);"></i><?= te('Your delivery') ?></div>
                <?php if ($isUrl): ?>
                    <a href="<?= htmlspecialchars($delivered) ?>" class="btn btn-primary" target="_blank" rel="noopener"><i class="fa-solid fa-download" style="margin-right:6px;"></i><?= te('Download or open') ?></a>
                <?php else: ?>
                    <div style="font-family:monospace;font-size:14px;background:var(--surface);border:1px solid var(--border);border-radius:8px;padding:10px 12px;word-break:break-all;white-space:pre-wrap;"><?= htmlspecialchars($delivered) ?></div>
                <?php endif; ?>
                <div style="font-size:11px;color:var(--text-3);margin-top:8px;"><?= te('A copy has been emailed to {email}.', ['email' => $order['buyer_email']]) ?></div>
            </div>
        <?php endif; ?>
    </div>

    <?php if (!empty($invoice)): ?>
        <div style="display:flex;gap:10px;flex-wrap:wrap;justify-content:center;margin-top:18px;">
            <a href="<?= htmlspecialchars(Invoices::url($invoice)) ?>" target="_blank" rel="noopener" class="btn btn-ghost" style="border:1px solid var(--input-border);"><i class="fa-solid fa-file-invoice" aria-hidden="true" style="margin-right:6px;"></i><?= te('Invoice {number}', ['number' => $invoice['number']]) ?></a>
            <a href="<?= htmlspecialchars(Invoices::url($invoice, true)) ?>" class="btn btn-ghost" style="border:1px solid var(--input-border);"><i class="fa-solid fa-download" aria-hidden="true" style="margin-right:6px;"></i><?= te('Download PDF') ?></a>
        </div>
    <?php endif; ?>

    <div style="text-align:center;margin-top:22px;"><a href="<?= url('store') ?>" style="color:var(--text-2);text-decoration:none;font-weight:600;">← <?= te('Back to store') ?></a></div>
</div>
<?php $content = ob_get_clean(); ?>
<?php require __DIR__ . '/../layout.php'; ?>
