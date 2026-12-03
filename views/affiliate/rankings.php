<?php
/** @var string $type */
/** @var int|null $userRank */
/** @var array $user */
/** @var float $userTotal */
/** @var string $cur */
/** @var array $currencies */
/** @var array $topRankings */

$type = $type ?? 'monthly';
$userRank = $userRank ?? null;
$user = $user ?? auth();
$userTotal = $userTotal ?? 0.0;
$topRankings = $topRankings ?? [];

ob_start(); ?>
<div class="page">
    <div class="page-header">
        <h1 class="page-title"><?= te('Affiliate rankings') ?></h1>
        <div class="page-desc"><?= te('Top performers in the {app} affiliate program.', ['app' => setting('app_name', 'LaunchX')]) ?></div>
    </div>

    <div class="card" style="margin-bottom: 24px;">
        <div class="card-body" style="padding: 12px;">
            <div style="display: flex; gap: 8px;">
                <a href="<?= url('affiliate/rankings?type=monthly&cur=' . urlencode($cur)) ?>"
                    class="btn <?= $type === 'monthly' ? 'btn-primary' : 'btn-ghost' ?>"
                    style="flex: 1; padding: 10px;"><?= te('Monthly rankings') ?></a>
                <a href="<?= url('affiliate/rankings?type=lifetime&cur=' . urlencode($cur)) ?>"
                    class="btn <?= $type === 'lifetime' ? 'btn-primary' : 'btn-ghost' ?>"
                    style="flex: 1; padding: 10px;"><?= te('Lifetime rankings') ?></a>
            </div>
            <?php if (count($currencies) > 1): ?>
                <form method="GET" action="<?= url('affiliate/rankings') ?>" style="display: flex; align-items: center; gap: 10px; margin-top: 12px; flex-wrap: wrap;">
                    <input type="hidden" name="type" value="<?= htmlspecialchars($type) ?>">
                    <label for="rank-cur" style="font-size: 13px; font-weight: 600; color: var(--text-2);"><?= te('Commissions in') ?></label>
                    <select id="rank-cur" name="cur" class="form-input" style="width: auto; min-width: 110px;" onchange="this.form.submit()">
                        <?php foreach ($currencies as $c): ?>
                            <option value="<?= htmlspecialchars($c) ?>" <?= $c === $cur ? 'selected' : '' ?>><?= htmlspecialchars($c) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <noscript><button type="submit" class="btn btn-ghost"><?= te('Show') ?></button></noscript>
                    <span style="font-size: 12px; color: var(--text-3);"><?= te('Each currency is ranked on its own.') ?></span>
                </form>
            <?php endif; ?>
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
                            <?= te('Your position') ?></div>
                        <div style="font-size: 18px; font-weight: 700; color: var(--text);">
                            <?= te('{name} (You)', ['name' => $user['name']]) ?>
                        </div>
                    </div>
                </div>
                <div style="text-align: right;">
                    <div style="font-size: 11px; font-weight: 700; color: var(--accent-ink); text-transform: uppercase;"><?= te('Total commissions') ?></div>
                    <div style="font-size: 20px; font-weight: 800; color: var(--text);">
                        <?= format_currency($userTotal, $cur) ?>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <div class="card">
        <div class="card-header">
            <h3 class="card-title"><?= te('Top 10 affiliates') ?></h3>
        </div>
        <div class="card-body" style="padding: 0;">
            <div style="overflow-x: auto;">
                <table style="width: 100%; border-collapse: collapse;">
                    <thead>
                        <tr style="border-bottom: 1px solid var(--border); background: var(--surface-2);">
                            <th style="padding: 16px; text-align: left; width: 80px;"><?= te('Rank') ?></th>
                            <th style="padding: 16px; text-align: left;"><?= te('Affiliate') ?></th>
                            <th style="padding: 16px; text-align: right;"><?= te('Commission earned') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($topRankings)): ?>
                            <tr>
                                <td colspan="3" style="padding: 40px; text-align: center; color: var(--text-3);"><?= te('No rankings data available yet.') ?></td>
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
                                            <?= $isCurrentUser ? '<span style="color: var(--accent-ink); font-size: 11px;">' . te('(you)') . '</span>' : '' ?>
                                        </div>
                                    </td>
                                    <td style="padding: 16px; text-align: right; font-weight: 700; color: var(--success);">
                                        <?= format_currency($row['total_earnings'], $cur) ?>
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
        <a href="<?= url('affiliate') ?>" class="btn btn-ghost">← <?= te('Back to the affiliate program') ?></a>
    </div>
</div>
<?php $content = ob_get_clean(); ?>
<?php require __DIR__ . '/../layout.php'; ?>