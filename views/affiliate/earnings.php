<?php
/** @var array $earnings */
/** @var int $totalPages */
/** @var int $currentPage */

$earnings = $earnings ?? [];
$totalPages = $totalPages ?? 1;
$currentPage = $currentPage ?? 1;

ob_start(); ?>
<div class="page">
    <div class="page-header"
        style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 16px;">
        <div>
            <h1 class="page-title">Earnings history</h1>
            <div class="page-desc">Detailed log of all commissions earned from your referrals.</div>
        </div>
        <a href="<?= url('affiliate') ?>" class="btn btn-ghost" style="font-size: 13px;">
            <i class="fas fa-arrow-left" style="margin-right: 8px;"></i> Back to the affiliate program
        </a>
    </div>

    <div class="card">
        <div class="card-body" style="padding: 0;">
            <div style="overflow-x: auto;">
                <table style="width: 100%; border-collapse: collapse;">
                    <thead>
                        <tr style="border-bottom: 1px solid var(--border); background: var(--surface-2);">
                            <th style="padding: 16px; text-align: left; font-size: 13px; color: var(--text-3);">Date
                            </th>
                            <th style="padding: 16px; text-align: left; font-size: 13px; color: var(--text-3);">
                                Transaction</th>
                            <th style="padding: 16px; text-align: center; font-size: 13px; color: var(--text-3);">Rate
                            </th>
                            <th style="padding: 16px; text-align: right; font-size: 13px; color: var(--text-3);">
                                Commission earned</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($earnings)): ?>
                            <tr>
                                <td colspan="4" style="padding: 40px 16px; text-align: center; color: var(--text-3);">
                                    <p>No earnings history found.</p>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($earnings as $earning): ?>
                                <tr style="border-bottom: 1px solid var(--border);">
                                    <td style="padding: 16px; color: var(--text-2); font-size: 13px;">
                                        <?= date('M d, Y h:i A', strtotime($earning['created_at'])) ?>
                                    </td>
                                    <td style="padding: 16px;">
                                        <div style="font-weight: 600; color: var(--text);"><?= htmlspecialchars(global_currency()['symbol']) ?>
                                            <?= number_format($earning['transaction_amount'], 2) ?>
                                        </div>
                                    </td>
                                    <td style="padding: 16px; text-align: center;">
                                        <span class="badge badge-gray">
                                            <?= (float) $earning['commission_rate'] ?>%
                                        </span>
                                    </td>
                                    <td style="padding: 16px; text-align: right; font-weight: 700; color: var(--success);">
                                        +<?= htmlspecialchars(global_currency()['symbol']) ?>
                                        <?= number_format($earning['commission_amount'], 2) ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php if ($totalPages > 1): ?>
            <div class="card-footer" style="padding: 15px 24px; display: flex; justify-content: center; gap: 8px;">
                <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                    <a href="<?= url('affiliate/earnings?p=' . $i) ?>"
                        class="btn <?= $currentPage == $i ? 'btn-primary' : 'btn-ghost' ?>"
                        style="padding: 6px 12px; font-size: 13px;">
                        <?= $i ?>
                    </a>
                <?php endfor; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php $content = ob_get_clean(); ?>
<?php require __DIR__ . '/../layout.php'; ?>
