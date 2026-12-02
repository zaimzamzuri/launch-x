<?php ob_start(); $tabTitle = 'Discount codes'; ?>
<style>
    .cp-table { width: 100%; border-collapse: collapse; }
    .cp-table th { padding: 14px 16px; text-align: left; font-size: 12px; text-transform: uppercase; color: var(--text-2); letter-spacing: .03em; }
    .cp-table td { padding: 14px 16px; border-top: 1px solid var(--border); vertical-align: top; font-size: 14px; }
    .cp-code { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-weight: 800; font-size: 15px; color: var(--text); letter-spacing: .02em; }
    .cp-sub { font-size: 12px; color: var(--text-2); margin-top: 3px; }
    .cp-state { display: inline-flex; align-items: center; gap: 6px; padding: 3px 10px; border-radius: 50px; font-size: 12px; font-weight: 700; white-space: nowrap; }
    .cp-state::before { content: ''; width: 6px; height: 6px; border-radius: 50%; background: currentColor; }
    .cp-on { background: var(--success-soft); color: var(--success); }
    .cp-wait { background: var(--accent-soft); color: var(--accent-ink); }
    .cp-muted { background: var(--surface-2); color: var(--text-2); }
    .cp-act { padding: 6px 14px; font-size: 12px; font-weight: 600; border-radius: 8px; min-height: 32px; white-space: nowrap; }
    .cp-del { color: var(--error); border-color: color-mix(in srgb, var(--error) 35%, var(--border)); padding: 6px 10px; min-width: 32px; }
    @media (max-width: 760px) {
        .cp-table thead { display: none; }
        .cp-table, .cp-table tbody, .cp-table tr, .cp-table td { display: block; width: 100%; }
        .cp-table tr { border-top: 1px solid var(--border); padding: 10px 0; }
        .cp-table td { border-top: none; padding: 6px 16px; }
        .cp-hide-sm { display: none !important; }
    }
</style>
<div class="page">
    <div class="page-header" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 16px;">
        <div>
            <h1 class="page-title">Discount codes</h1>
            <div class="page-desc">Codes members type on their plan page, and buyers type at the store's checkout. They work with every payment method.</div>
        </div>
        <a href="<?= url('admin/coupons/new') ?>" class="btn btn-primary" style="padding: 10px 20px; border-radius: 50px;">
            <i class="fas fa-plus" aria-hidden="true"></i> New code
        </a>
    </div>

    <div class="card" style="margin-top: 8px;">
        <div class="card-body" style="padding: 0;">
            <?php if (empty($coupons)): ?>
                <div style="padding: 56px 24px; text-align: center; color: var(--text-2);">
                    <i class="fas fa-tags" aria-hidden="true" style="font-size: 36px; opacity: .4; display: block; margin-bottom: 14px;"></i>
                    No codes yet. Make one for a launch, a newsletter or a partner.
                </div>
            <?php else: ?>
                <table class="cp-table">
                    <thead>
                        <tr>
                            <th>Code</th>
                            <th>Discount</th>
                            <th class="cp-hide-sm">For</th>
                            <th>Used</th>
                            <th>Status</th>
                            <th style="text-align: right;"><span class="sr-only">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($coupons as $c): [$stateLabel, $tone] = CouponController::state($c); ?>
                            <tr>
                                <td>
                                    <div class="cp-code"><?= htmlspecialchars($c['code']) ?></div>
                                    <?php if (!empty($c['note'])): ?><div class="cp-sub"><?= htmlspecialchars($c['note']) ?></div><?php endif; ?>
                                </td>
                                <td>
                                    <div style="font-weight: 700; color: var(--text);"><?= htmlspecialchars(Coupons::label($c)) ?></div>
                                    <?php if ((int) $c['first_purchase']): ?><div class="cp-sub">First purchase only</div><?php endif; ?>
                                </td>
                                <td class="cp-hide-sm">
                                    <div><?= ['all' => 'Plans and the store', 'plan' => 'Plans', 'store' => 'The store'][$c['applies_to']] ?? 'Plans and the store' ?></div>
                                    <?php $n = count(Coupons::ids($c['plan_ids'])) + count(Coupons::ids($c['product_ids'])); ?>
                                    <?php if ($n): ?><div class="cp-sub">Only <?= $n ?> chosen <?= $n === 1 ? 'item' : 'items' ?></div><?php endif; ?>
                                    <?php if (!empty($c['ends_at'])): ?><div class="cp-sub">Until <?= htmlspecialchars(local_date($c['ends_at'], 'M j, Y H:i')) ?></div><?php endif; ?>
                                </td>
                                <td>
                                    <span style="font-weight: 700; color: var(--text);"><?= (int) $c['times_used'] ?></span><?php if ($c['max_uses'] !== null): ?><span style="color: var(--text-2);"> of <?= (int) $c['max_uses'] ?></span><?php endif; ?>
                                    <div class="cp-sub"><?= $c['max_per_user'] === null ? 'No limit per person' : ((int) $c['max_per_user'] === 1 ? 'Once per person' : (int) $c['max_per_user'] . ' times per person') ?></div>
                                </td>
                                <td><span class="cp-state cp-<?= $tone ?>"><?= htmlspecialchars($stateLabel) ?></span></td>
                                <td style="text-align: right;">
                                    <div style="display: inline-flex; gap: 8px;">
                                        <a href="<?= url('admin/coupons/' . (int) $c['id']) ?>" class="btn btn-ghost cp-act" aria-label="Edit <?= htmlspecialchars($c['code']) ?>">Edit</a>
                                        <form action="<?= url('admin/coupons/' . (int) $c['id'] . '/delete') ?>" method="POST" style="margin: 0;"
                                            onsubmit="return confirm('Delete the code <?= htmlspecialchars($c['code']) ?>? Orders that used it keep showing it.');">
                                            <?php csrf_field(); ?>
                                            <button type="submit" class="btn btn-ghost cp-act cp-del" aria-label="Delete <?= htmlspecialchars($c['code']) ?>"><i class="far fa-trash-alt" aria-hidden="true"></i></button>
                                        </form>
                                    </div>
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
