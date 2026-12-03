<?php ob_start(); $tabTitle = 'Invoices'; ?>
<style>
    .iv-table { width: 100%; border-collapse: collapse; }
    .iv-table th { padding: 12px 16px; text-align: left; font-size: 12px; text-transform: uppercase; color: var(--text-2); letter-spacing: .03em; }
    .iv-table td { padding: 12px 16px; border-top: 1px solid var(--border); vertical-align: top; font-size: 14px; }
    .iv-num { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-weight: 700; color: var(--text); }
    .iv-sub { font-size: 12px; color: var(--text-2); margin-top: 2px; overflow-wrap: anywhere; }
    .iv-state { display: inline-flex; align-items: center; gap: 6px; padding: 3px 10px; border-radius: 50px; font-size: 12px; font-weight: 700; white-space: nowrap; }
    .iv-state::before { content: ''; width: 6px; height: 6px; border-radius: 50%; background: currentColor; }
    .iv-paid { background: var(--success-soft); color: var(--success); }
    .iv-off { background: var(--error-soft); color: var(--error); }
    .iv-act { padding: 6px 12px; font-size: 12px; font-weight: 600; border-radius: 8px; min-height: 32px; white-space: nowrap; }
    .iv-filter { display: flex; flex-wrap: wrap; gap: 10px; align-items: flex-end; }
    .iv-filter .form-group { margin: 0; }
    .iv-filter .form-label { font-size: 12px; margin-bottom: 4px; }
    .iv-filter .form-input, .iv-filter .btn { height: 40px; box-sizing: border-box; }
    .iv-sums { display: flex; flex-wrap: wrap; gap: 12px; margin-bottom: 18px; }
    .iv-sum { flex: 1 1 200px; padding: 14px 18px; border: 1px solid var(--border); border-radius: 12px; background: var(--surface); }
    .iv-sum b { display: block; font-size: 18px; color: var(--text); }
    .iv-sum span { font-size: 12.5px; color: var(--text-2); }
    @media (max-width: 760px) {
        .iv-table thead { display: none; }
        .iv-table, .iv-table tbody, .iv-table tr, .iv-table td { display: block; width: 100%; }
        .iv-table tr { border-top: 1px solid var(--border); padding: 8px 0; }
        .iv-table td { border-top: none; padding: 4px 16px; }
        .iv-hide-sm { display: none !important; }
    }
</style>
<?php
$q = $f['q']; $qs = fn(array $extra) => http_build_query(array_filter(array_merge($f, $extra), fn($v) => $v !== '' && $v !== null));
?>
<div class="page">
    <div class="page-header" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 16px;">
        <div>
            <h1 class="page-title">Invoices</h1>
            <div class="page-desc">One for each paid plan payment and store order, numbered in order. Buyers find theirs in their billing history or on their order page.</div>
        </div>
        <div style="display: flex; gap: 10px; flex-wrap: wrap;">
            <a href="<?= htmlspecialchars(url('admin/invoices/export?' . $qs([]))) ?>" class="btn btn-ghost" style="border: 1px solid var(--input-border);"><i class="fas fa-download" aria-hidden="true"></i> Download CSV</a>
            <a href="<?= url('admin/invoices/settings') ?>" class="btn btn-primary"><i class="fas fa-gear" aria-hidden="true"></i> Invoice and tax settings</a>
        </div>
    </div>

    <?php if (!Invoices::enabled()): ?>
        <div class="alert alert-error" style="margin-bottom: 16px;">Invoices are turned off: new payments get none. Turn them on in <a href="<?= url('admin/invoices/settings') ?>" style="color: inherit; font-weight: 700;">Invoice and tax settings</a>.</div>
    <?php endif; ?>

    <?php if ($sums): ?>
        <div class="iv-sums" aria-label="Paid invoices in this list, by currency">
            <?php foreach ($sums as $s): ?>
                <div class="iv-sum">
                    <b><?= format_currency((float) $s['total'], $s['currency_code']) ?></b>
                    <span><?= (int) $s['n'] ?> paid <?= (int) $s['n'] === 1 ? 'invoice' : 'invoices' ?> in <?= htmlspecialchars($s['currency_code']) ?><?php if ((float) $s['tax'] > 0): ?>, with <?= format_currency((float) $s['tax'], $s['currency_code']) ?> tax<?php endif; ?></span>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <div class="card">
        <div class="card-header">
            <form method="GET" action="<?= url('admin/invoices') ?>" class="iv-filter">
                <div class="form-group"><label class="form-label" for="iv-q">Search</label><input id="iv-q" type="search" name="q" value="<?= htmlspecialchars($q) ?>" class="form-input" placeholder="Number, name or email" style="min-width: 260px;"></div>
                <div class="form-group"><label class="form-label" for="iv-status">Status</label>
                    <select id="iv-status" name="status" class="form-input">
                        <option value="">All</option>
                        <?php foreach (['paid' => 'Paid', 'refunded' => 'Refunded', 'disputed' => 'Disputed'] as $k => $l): ?>
                            <option value="<?= $k ?>" <?= $f['status'] === $k ? 'selected' : '' ?>><?= $l ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group"><label class="form-label" for="iv-from">From</label><input id="iv-from" type="date" name="from" value="<?= htmlspecialchars($f['from']) ?>" class="form-input"></div>
                <div class="form-group"><label class="form-label" for="iv-to">To</label><input id="iv-to" type="date" name="to" value="<?= htmlspecialchars($f['to']) ?>" class="form-input"></div>
                <button type="submit" class="btn btn-primary">Filter</button>
                <?php if (array_filter($f)): ?><a href="<?= url('admin/invoices') ?>" class="btn btn-ghost">Clear</a><?php endif; ?>
            </form>
        </div>
        <div class="card-body" style="padding: 0;">
            <?php if (!$invoices): ?>
                <div style="padding: 56px 24px; text-align: center; color: var(--text-2);">
                    <i class="fas fa-file-invoice" aria-hidden="true" style="font-size: 36px; opacity: .4; display: block; margin-bottom: 14px;"></i>
                    <?= array_filter($f) ? 'No invoices match.' : 'No invoices yet. The next paid plan or store order gets the first one.' ?>
                </div>
            <?php else: ?>
                <table class="iv-table">
                    <thead>
                        <tr><th>Invoice</th><th>Buyer</th><th class="iv-hide-sm">For</th><th>Total</th><th>Status</th><th style="text-align: right;"><span class="sr-only">Actions</span></th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($invoices as $inv): ?>
                            <tr>
                                <td>
                                    <div class="iv-num"><?= htmlspecialchars($inv['number']) ?></div>
                                    <div class="iv-sub"><time datetime="<?= htmlspecialchars(iso_date($inv['issued_at'])) ?>"><?= local_date($inv['issued_at'], 'j M Y') ?></time></div>
                                </td>
                                <td>
                                    <div style="font-weight: 600; overflow-wrap: anywhere;"><?= htmlspecialchars((string) $inv['buyer_name']) ?></div>
                                    <div class="iv-sub"><?= htmlspecialchars((string) $inv['buyer_email']) ?></div>
                                </td>
                                <td class="iv-hide-sm">
                                    <div><?= $inv['kind'] === 'plan' ? 'Plan payment' : 'Store order' ?></div>
                                    <div class="iv-sub" style="font-family: ui-monospace, monospace;"><?= htmlspecialchars($inv['ref']) ?></div>
                                </td>
                                <td>
                                    <div style="font-weight: 700;"><?= format_currency((float) $inv['total'], $inv['currency_code']) ?></div>
                                    <?php if ((float) $inv['tax_amount'] > 0): ?><div class="iv-sub"><?= format_currency((float) $inv['tax_amount'], $inv['currency_code']) ?> tax</div><?php endif; ?>
                                </td>
                                <td><span class="iv-state <?= $inv['status'] === 'paid' ? 'iv-paid' : 'iv-off' ?>"><?= htmlspecialchars(ucfirst($inv['status'])) ?></span></td>
                                <td style="text-align: right;">
                                    <div style="display: inline-flex; gap: 6px; flex-wrap: wrap; justify-content: flex-end;">
                                        <a href="<?= htmlspecialchars(Invoices::url($inv)) ?>" target="_blank" rel="noopener" class="btn btn-ghost iv-act" style="border: 1px solid var(--input-border);" aria-label="View invoice <?= htmlspecialchars($inv['number']) ?> (opens in a new tab)">View</a>
                                        <a href="<?= htmlspecialchars(Invoices::url($inv, true)) ?>" class="btn btn-ghost iv-act" style="border: 1px solid var(--input-border);" aria-label="Download invoice <?= htmlspecialchars($inv['number']) ?> as PDF">PDF</a>
                                        <a href="<?= url('admin/invoices/' . (int) $inv['id']) ?>" class="btn btn-ghost iv-act" style="border: 1px solid var(--input-border);" aria-label="Correct the buyer on invoice <?= htmlspecialchars($inv['number']) ?>">Edit buyer</a>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
        <?php if ($pages > 1): ?>
            <div class="card-footer" style="padding: 14px 20px; display: flex; justify-content: center; gap: 6px; flex-wrap: wrap;">
                <?php for ($i = max(1, $page - 4); $i <= min($pages, $page + 4); $i++): ?>
                    <a href="<?= htmlspecialchars(url('admin/invoices?' . $qs(['page' => $i]))) ?>" class="btn <?= $i === $page ? 'btn-primary' : 'btn-ghost' ?> btn-sm" aria-label="Page <?= $i ?>"<?= $i === $page ? ' aria-current="page"' : '' ?>><?= $i ?></a>
                <?php endfor; ?>
            </div>
        <?php endif; ?>
    </div>
</div>
<?php $content = ob_get_clean(); require ROOT_PATH . '/views/layout.php'; ?>
