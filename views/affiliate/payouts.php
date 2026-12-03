<?php
/** @var array $payouts */
/** @var int $totalPages */
/** @var int $currentPage */

$payouts = $payouts ?? [];
$totalPages = $totalPages ?? 1;
$currentPage = $currentPage ?? 1;

ob_start(); ?>
<div class="page">
    <div class="page-header"
        style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 16px;">
        <div>
            <h1 class="page-title"><?= te('Withdrawal history') ?></h1>
            <div class="page-desc"><?= te('Complete record of your payout requests and their status.') ?></div>
        </div>
        <a href="<?= url('affiliate') ?>" class="btn btn-ghost" style="font-size: 13px;">
            <i class="fas fa-arrow-left" style="margin-right: 8px;"></i> <?= te('Back to the affiliate program') ?>
        </a>
    </div>

    <div class="card">
        <div class="card-body" style="padding: 0;">
            <div style="overflow-x: auto;">
                <table style="width: 100%; border-collapse: collapse;">
                    <thead>
                        <tr style="border-bottom: 1px solid var(--border); background: var(--surface-2);">
                            <th
                                style="padding: 16px; text-align: left; font-size: 11px; color: var(--text-3); text-transform: uppercase;">
                                <?= te('Date') ?></th>
                            <th
                                style="padding: 16px; text-align: left; font-size: 11px; color: var(--text-3); text-transform: uppercase;">
                                <?= te('Amount') ?></th>
                            <th
                                style="padding: 16px; text-align: left; font-size: 11px; color: var(--text-3); text-transform: uppercase;">
                                <?= te('Status') ?></th>
                            <th
                                style="padding: 16px; text-align: left; font-size: 11px; color: var(--text-3); text-transform: uppercase;">
                                <?= te('Notes') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($payouts)): ?>
                            <tr>
                                <td colspan="4" style="padding: 40px 16px; text-align: center; color: var(--text-3);">
                                    <p><?= te('No withdrawals yet.') ?></p>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($payouts as $pr): ?>
                                <tr style="border-bottom: 1px solid var(--border);">
                                    <td style="padding: 16px 16px; font-size: 13px; color: var(--text);">
                                        <?= local_date($pr['created_at'], 'M j, Y') ?>
                                    </td>
                                    <td style="padding: 16px 16px; font-size: 13px; font-weight: 700;">
                                        <?= htmlspecialchars(format_currency($pr['amount'], row_currency($pr))) ?>
                                    </td>
                                    <td style="padding: 16px 16px;">
                                        <?php
                                        $sClass = 'badge-gray';
                                        if ($pr['status'] === 'completed')
                                            $sClass = 'badge-green';
                                        if ($pr['status'] === 'failed')
                                            $sClass = 'badge-accent';
                                        if ($pr['status'] === 'processing')
                                            $sClass = 'badge-accent';
                                        ?>
                                        <span class="badge <?= $sClass ?>" style="font-size: 10px;">
                                            <?= htmlspecialchars(mb_strtoupper(['processing' => t('Processing'), 'completed' => t('Completed'), 'failed' => t('Failed')][$pr['status']] ?? (string) $pr['status'])) ?>
                                        </span>
                                    </td>
                                    <td style="padding: 16px 16px; font-size: 12px; color: var(--text-2);">
                                        <?php if ($pr['status'] === 'failed' && !empty($pr['notes'])): ?>
                                            <span style="color: var(--error); font-weight: 600;"><?= te('Action needed:') ?></span>
                                            <?= htmlspecialchars($pr['notes']) ?>
                                        <?php elseif (($pr['status'] === 'completed' || $pr['status'] === 'processing') && !empty($pr['bank_name'])): ?>
                                            <div style="font-size: 11px; line-height: 1.2;">
                                                <span style="color: var(--text-3); font-size: 10px;"><?= te('Sent to:') ?></span><br>
                                                <strong><?= htmlspecialchars($pr['bank_name']) ?></strong> (<?= htmlspecialchars($pr['bank_account_number']) ?>)
                                            </div>
                                        <?php else: ?>
                                            <?= htmlspecialchars($pr['notes'] ?? '-') ?>
                                        <?php endif; ?>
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
                    <a href="<?= url('affiliate/payouts?p=' . $i) ?>"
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
