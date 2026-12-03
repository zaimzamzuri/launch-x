<?php
// The invoice page: a sheet of paper (white in both themes, as printed) with Download PDF and Print.
// $doc comes from Invoices::document(); every value is escaped here.
$e = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$favicon = setting('app_favicon') ?: (file_exists(ROOT_PATH . '/public/assets/favicon.webp') ? 'assets/favicon.webp' : 'assets/favicon.png');
?>
<!DOCTYPE html>
<html lang="<?= htmlspecialchars(current_locale()) ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title><?= te('Invoice {number}', ['number' => $doc['number']]) ?> · <?= $e($doc['seller_name']) ?></title>
    <link rel="icon" href="<?= $e(url($favicon)) ?>">
    <script>
        (function () {
            try {
                var saved = localStorage.getItem('theme');
                if (saved === 'dark' || (!saved && window.matchMedia('(prefers-color-scheme: dark)').matches)) {
                    document.documentElement.classList.add('dark');
                }
            } catch (err) {}
        })();
    </script>
    <style>
        :root { --bg: #eef0f4; --bar: #ffffff; --bar-text: #1f2937; --bar-border: #d8dce3; color-scheme: light; }
        html.dark { --bg: #0f1218; --bar: #171b23; --bar-text: #e5e7eb; --bar-border: #2a303b; color-scheme: dark; }
        * { box-sizing: border-box; }
        body { margin: 0; background: var(--bg); font: 14px/1.5 -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, "Noto Sans", sans-serif; color: #111827; }
        .bar { position: sticky; top: 0; z-index: 2; display: flex; flex-wrap: wrap; gap: 10px; align-items: center; justify-content: space-between; padding: 12px 20px; background: var(--bar); color: var(--bar-text); border-bottom: 1px solid var(--bar-border); }
        .bar strong { font-size: 15px; }
        .bar .actions { display: flex; gap: 8px; flex-wrap: wrap; }
        .btn { display: inline-flex; align-items: center; gap: 6px; padding: 8px 16px; border-radius: 8px; font-family: inherit; font-weight: 600; font-size: 14px; line-height: 1.2; text-decoration: none; cursor: pointer; border: 1px solid var(--bar-border); background: transparent; color: var(--bar-text); min-height: 38px; }
        .btn-primary { background: #1d4ed8; border-color: #1d4ed8; color: #ffffff; }
        .btn:focus-visible { outline: 3px solid #60a5fa; outline-offset: 2px; }
        .paper { max-width: 820px; margin: 28px auto 48px; background: #ffffff; color: #111827; padding: 48px 52px; border-radius: 6px; box-shadow: 0 1px 3px rgba(0,0,0,.08), 0 8px 30px rgba(0,0,0,.08); }
        .top { display: flex; justify-content: space-between; gap: 32px; flex-wrap: wrap; }
        .seller-name { font-size: 22px; font-weight: 800; margin: 0 0 6px; letter-spacing: -.01em; }
        .muted { color: #4b5563; }
        .lines-of { margin: 0; padding: 0; list-style: none; font-size: 13.5px; }
        .lines-of li { overflow-wrap: anywhere; }
        .title { text-align: right; }
        .title h1 { font-size: 30px; font-weight: 800; margin: 0 0 10px; letter-spacing: .04em; }
        .meta { border-collapse: collapse; margin-left: auto; font-size: 13.5px; }
        .meta th { text-align: right; font-weight: 400; color: #4b5563; padding: 2px 12px 2px 0; white-space: nowrap; }
        .meta td { text-align: right; padding: 2px 0; font-weight: 600; overflow-wrap: anywhere; }
        .status-paid { color: #15803d; }
        .status-off { color: #b91c1c; }
        .billto { margin: 34px 0 26px; }
        .label { font-size: 11.5px; font-weight: 800; letter-spacing: .08em; text-transform: uppercase; color: #4b5563; margin-bottom: 4px; }
        .buyer-name { font-size: 16px; font-weight: 700; overflow-wrap: anywhere; }
        table.items { width: 100%; border-collapse: collapse; font-size: 14px; }
        table.items th { background: #f1f3f6; text-align: left; font-size: 12.5px; padding: 10px 12px; font-weight: 700; }
        table.items td { padding: 12px; border-bottom: 1px solid #e5e7eb; vertical-align: top; overflow-wrap: anywhere; }
        table.items .num { text-align: right; white-space: nowrap; }
        .totals { margin: 18px 0 0 auto; width: 100%; max-width: 340px; border-collapse: collapse; font-size: 14px; }
        .totals th { text-align: left; font-weight: 400; color: #4b5563; padding: 5px 12px 5px 0; }
        .totals td { text-align: right; padding: 5px 12px 5px 0; white-space: nowrap; }
        .totals tr.grand th, .totals tr.grand td { font-size: 17px; font-weight: 800; color: #111827; border-top: 2px solid #111827; padding-top: 10px; }
        .notes { margin-top: 32px; font-size: 13px; color: #4b5563; white-space: pre-line; overflow-wrap: anywhere; }
        .stamp { display: inline-block; margin-top: 4px; padding: 3px 10px; border: 2px solid #b91c1c; color: #b91c1c; border-radius: 6px; font-weight: 800; font-size: 13px; letter-spacing: .06em; text-transform: uppercase; }
        @media (max-width: 640px) {
            .paper { margin: 0; border-radius: 0; padding: 26px 18px; box-shadow: none; }
            .title { text-align: left; }
            .meta { margin-left: 0; }
            .meta th { text-align: left; }
            .meta td { text-align: left; }
            table.items .qty, table.items .unit { display: none; }
            .seller-name { font-size: 19px; }
        }
        @media print {
            body { background: #ffffff; }
            .bar { display: none; }
            .paper { margin: 0; max-width: none; box-shadow: none; padding: 0; }
            @page { size: A4; margin: 16mm; }
        }
    </style>
</head>
<body>
    <div class="bar">
        <strong><?= te('Invoice {number}', ['number' => $doc['number']]) ?></strong>
        <div class="actions">
            <a class="btn btn-primary" href="<?= $e(Invoices::url($inv, true)) ?>"><?= te('Download PDF') ?></a>
            <button type="button" class="btn" onclick="window.print()"><?= te('Print') ?></button>
        </div>
    </div>
    <main class="paper">
        <div class="top">
            <div style="flex: 1 1 260px; min-width: 0;">
                <p class="seller-name"><?= $e($doc['seller_name']) ?></p>
                <ul class="lines-of muted">
                    <?php foreach ($doc['seller_lines'] as $l): ?><li><?= $e($l) ?></li><?php endforeach; ?>
                </ul>
            </div>
            <div class="title" style="flex: 0 1 auto;">
                <h1><?= $e(mb_strtoupper(t('Invoice'))) ?></h1>
                <table class="meta">
                    <tr><th scope="row"><?= te('Invoice number') ?></th><td><?= $e($doc['number']) ?></td></tr>
                    <tr><th scope="row"><?= te('Date') ?></th><td><?= $e($doc['date']) ?></td></tr>
                    <tr><th scope="row"><?= te('Order') ?></th><td><?= $e($doc['order']) ?></td></tr>
                    <?php if ($doc['paid_with'] !== ''): ?><tr><th scope="row"><?= te('Paid with') ?></th><td><?= $e($doc['paid_with']) ?></td></tr><?php endif; ?>
                    <tr><th scope="row"><?= te('Status') ?></th><td class="<?= $doc['paid'] ? 'status-paid' : 'status-off' ?>"><?= $e($doc['status']) ?></td></tr>
                </table>
            </div>
        </div>

        <div class="billto">
            <div class="label"><?= te('Bill to') ?></div>
            <div class="buyer-name"><?= $e($doc['buyer_name']) ?></div>
            <ul class="lines-of muted">
                <?php foreach ($doc['buyer_lines'] as $l): ?><li><?= $e($l) ?></li><?php endforeach; ?>
            </ul>
        </div>

        <table class="items">
            <thead>
                <tr><th scope="col"><?= te('Description') ?></th><th scope="col" class="num qty"><?= te('Qty') ?></th><th scope="col" class="num unit"><?= te('Unit price') ?></th><th scope="col" class="num"><?= te('Amount') ?></th></tr>
            </thead>
            <tbody>
                <?php foreach ($doc['rows'] as [$desc, $qty, $unit, $amount]): ?>
                    <tr>
                        <td><?= $e($desc) ?><?php if ($qty !== '1'): ?><span class="muted" style="display: none;" data-sm> × <?= $e($qty) ?></span><?php endif; ?></td>
                        <td class="num qty"><?= $e($qty) ?></td>
                        <td class="num unit"><?= $e($unit) ?></td>
                        <td class="num"><?= $e($amount) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <table class="totals">
            <?php foreach ($doc['totals'] as [$label, $value, $strong]): ?>
                <tr<?= $strong ? ' class="grand"' : '' ?>><th scope="row"><?= $e($label) ?></th><td><?= $e($value) ?></td></tr>
            <?php endforeach; ?>
        </table>

        <?php if (!$doc['paid']): ?>
            <p style="text-align: right; margin: 14px 0 0;"><span class="stamp"><?= $e($doc['status']) ?></span></p>
        <?php endif; ?>

        <?php if ($doc['notes']): ?>
            <div class="notes"><?php foreach ($doc['notes'] as $n): ?><p style="margin: 0 0 8px;"><?= $e($n) ?></p><?php endforeach; ?></div>
        <?php endif; ?>
    </main>
    <style>@media (max-width: 640px) { [data-sm] { display: inline !important; } }</style>
</body>
</html>
