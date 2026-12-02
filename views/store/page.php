<?php ob_start(); ?>
<?php
$fullCanvas = !empty($page['full_canvas']); // read by layout.php to drop navbar + footer
$hasCheckout = !empty($checkout);
$checkoutMode = $hasCheckout ? ($checkout['mode'] ?? 'products') : '';
$checkoutPartial = $checkoutMode === 'items' ? __DIR__ . '/_checkout_items.php' : __DIR__ . '/_checkout.php';

$pixelEvent = $hasCheckout ? 'ViewContent' : '';
$pixelData = [];
if ($hasCheckout) {
    if ($checkoutMode === 'items') {
        $first = $checkout['items'][0] ?? [];
        $pixelData = ['content_name' => $first['name'] ?? $page['title'], 'value' => $first['price'] ?? 0, 'currency' => $checkout['cur']['code']];
    } else {
        $pixelData = ['content_name' => $checkout['product']['name'], 'value' => $checkout['totals']['subtotal'], 'currency' => $checkout['cur']['code']];
    }
}
include __DIR__ . '/_pixels.php';
?>
<?php if (!empty($preview)): ?>
    <div style="position:sticky;top:0;z-index:60;background:#f59e0b;color:#1f2937;text-align:center;padding:9px 14px;font-weight:700;font-size:13px;">
        <i class="fa-solid fa-eye" style="margin-right:6px;"></i>Preview — this page has not been saved. Close this tab to return to the editor.<?= $fullCanvas ? ' · Full-canvas layout' : '' ?>
    </div>
<?php endif; ?>

<?php if ($fullCanvas): ?>
    <style>.cms-canvas img { max-width: 100%; height: auto; }</style>
    <div class="cms-canvas"><?= $page['content'] ?></div>
    <?php if ($hasCheckout): ?>
        <div style="margin:36px auto;padding:0 16px;<?= $checkoutMode === 'items' ? '' : 'max-width:520px;' ?>">
            <?php $co = $checkout; include $checkoutPartial; ?>
        </div>
    <?php endif; ?>
<?php else: ?>
    <div style="max-width:820px;margin:0 auto;padding:40px 20px;">
        <h1 style="font-size:30px;font-weight:800;margin:0 0 20px;"><?= htmlspecialchars($page['title']) ?></h1>
        <style>
            .cms-prose > :first-child { margin-top: 0; }
            .cms-prose p { margin: 0 0 1em; }
            .cms-prose ul, .cms-prose ol { margin: 0 0 1em; padding-left: 1.4em; }
            .cms-prose img { max-width: 100%; height: auto; }
            .cms-prose a { color: var(--accent-ink); }
        </style>
        <div class="cms-prose" style="color:var(--text-2);line-height:1.8;font-size:16px;"><?= $page['content'] ?></div>

        <?php if ($hasCheckout): ?>
            <div style="margin-top:40px;<?= $checkoutMode === 'items' ? '' : 'max-width:520px;' ?>">
                <?php $co = $checkout; include $checkoutPartial; ?>
            </div>
        <?php endif; ?>
    </div>
<?php endif; ?>
<?php $content = ob_get_clean(); ?>
<?php require __DIR__ . '/../layout.php'; ?>
