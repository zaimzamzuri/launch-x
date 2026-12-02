<?php
/** @var string $type */
/** @var int|null $userRank */
/** @var array $user */
/** @var float $userTotal */
/** @var array $topRankings */

$type = $type ?? 'monthly';
$userRank = $userRank ?? null;
$user = $user ?? auth();
$userTotal = $userTotal ?? 0.0;
$topRankings = $topRankings ?? [];

ob_start(); ?>
<div class="page">
    <div class="page-header">
        <h1 class="page-title">Affiliate rankings</h1>
        <div class="page-desc">Top performers in the <?= htmlspecialchars(setting('app_name', 'LaunchX')) ?> affiliate
            program.</div>
    </div>

    <div class="card" style="margin-bottom: 24px;">
        <div class="card-body" style="padding: 12px;">
            <div style="display: flex; gap: 8px;">
                <a href="<?= url('affiliate/rankings?type=monthly') ?>"
                    class="btn <?= $type === 'monthly' ? 'btn-primary' : 'btn-ghost' ?>"
                    style="flex: 1; padding: 10px;">Monthly rankings</a>
                <a href="<?= url('affiliate/rankings?type=lifetime') ?>"
                    class="btn <?= $type === 'lifetime' ? 'btn-primary' : 'btn-ghost' ?>"
                    style="flex: 1; padding: 10px;">Lifetime rankings</a>
            </div>
        </div>
    </div>

    <?php if ($userRank): ?>
        <div class="card" style="margin-bottom: 24px; border: 2px solid var(--accent); background: var(--accent-soft);">
            <div class="card-body"
                style="display: flex; align-items: center; justify-content: space-between; padding: 20px;">
                <div style="display: flex; align-items: center; gap: 16px;">
                    <div style="font-size: 24px; font-weight: 800; color: var(--accent-ink);">#
                        <?= $userRank ?>
                    </div>
                    <div>
                        <div style="font-size: 11px; font-weight: 700; color: var(--accent-ink); text-transform: uppercase;">
                            Your position</div>
                        <div style="font-size: 18px; font-weight: 700; color: var(--text);">
                            <?= htmlspecialchars($user['name']) ?> (You)
                        </div>
                    </div>
                </div>
                <div style="text-align: right;">
                    <div style="font-size: 11px; font-weight: 700; color: var(--accent-ink); text-transform: uppercase;">Total
                        commissions</div>
                    <div style="font-size: 20px; font-weight: 800; color: var(--text);">
                        <?= format_currency($userTotal) ?>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <div class="card">
        <div class="card-header">
            <h3 class="card-title">Top 10 affiliates</h3>
        </div>
        <div class="card-body" style="padding: 0;">
            <div style="overflow-x: auto;">
                <table style="width: 100%; border-collapse: collapse;">
                    <thead>
                        <tr style="border-bottom: 1px solid var(--border); background: var(--surface-2);">
                            <th style="padding: 16px; text-align: left; width: 80px;">Rank</th>
                            <th style="padding: 16px; text-align: left;">Affiliate</th>
                            <th style="padding: 16px; text-align: right;">Commission earned</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($topRankings)): ?>
                            <tr>
                                <td colspan="3" style="padding: 40px; text-align: center; color: var(--text-3);">No rankings
                                    data available yet.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($topRankings as $index => $row): ?>
                                <?php $isCurrentUser = ($row['id'] === $user['id']); ?>
                                <tr
                                    style="border-bottom: 1px solid var(--border); <?= $isCurrentUser ? 'background: var(--accent-soft);' : '' ?>">
                                    <td
                                        style="padding: 16px; font-weight: 800; color: <?= $index < 3 ? 'var(--accent-ink)' : 'var(--text-3)' ?>;">
                                        #
                                        <?= $index + 1 ?>
                                    </td>
                                    <td style="padding: 16px;">
                                        <div style="font-weight: 600; color: var(--text);">
                                            <?= htmlspecialchars($row['name']) ?>
                                            <?= $isCurrentUser ? '<span style="color: var(--accent-ink); font-size: 11px;">(you)</span>' : '' ?>
                                        </div>
                                    </td>
                                    <td style="padding: 16px; text-align: right; font-weight: 700; color: var(--success);">
                                        <?= format_currency($row['total_earnings']) ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div style="margin-top: 24px; text-align: center;">
        <a href="<?= url('affiliate') ?>" class="btn btn-ghost">← Back to the affiliate program</a>
    </div>
</div>
<?php $content = ob_get_clean(); ?>
<?php require __DIR__ . '/../layout.php'; ?>