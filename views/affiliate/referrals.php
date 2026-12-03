<?php
/** @var bool $isPro */
/** @var array $referrals */
/** @var int $totalPages */
/** @var int $currentPage */

$isPro = $isPro ?? false;
$referrals = $referrals ?? [];
$totalPages = $totalPages ?? 1;
$currentPage = $currentPage ?? 1;

ob_start(); ?>
<div class="page">
    <div class="page-header"
        style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 16px;">
        <div>
            <h1 class="page-title"><?= te('All referrals') ?></h1>
            <div class="page-desc"><?= te('Complete list of people who registered using your link.') ?></div>
        </div>
        <div style="display: flex; gap: 12px; align-items: center;">
            <?php if (!$isPro): ?>
                <a href="<?= url('subscription') ?>" class="btn btn-primary" style="padding: 10px 20px; font-size: 13px;">
                    <?= te('Upgrade to see user details') ?>
                </a>
            <?php endif; ?>
            <a href="<?= url('affiliate') ?>" class="btn btn-ghost" style="font-size: 13px;">
                <i class="fas fa-arrow-left" style="margin-right: 8px;"></i> <?= te('Back to the affiliate program') ?>
            </a>
        </div>
    </div>

    <div class="card">
        <div class="card-body" style="padding: 0;">
            <div style="overflow-x: auto;">
                <table style="width: 100%; border-collapse: collapse;">
                    <thead>
                        <tr style="border-bottom: 1px solid var(--border); background: var(--surface-2);">
                            <th style="padding: 16px; text-align: left; font-size: 13px; color: var(--text-3);"><?= te('User') ?>
                            </th>
                            <th style="padding: 16px; text-align: left; font-size: 13px; color: var(--text-3);"><?= te('Email') ?>
                            </th>
                            <th style="padding: 16px; text-align: right; font-size: 13px; color: var(--text-3);"><?= te('Joined') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($referrals)): ?>
                            <tr>
                                <td colspan="3" style="padding: 40px 16px; text-align: center; color: var(--text-3);">
                                    <p><?= te('No referrals found.') ?></p>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($referrals as $rUser): ?>
                                <tr style="border-bottom: 1px solid var(--border);">
                                    <td style="padding: 16px;">
                                        <div style="font-weight: 600; color: var(--text);">
                                                    <?php if ($isPro): ?>
                                                <?= htmlspecialchars($rUser['name']) ?>
                                        <?php else: ?>
                                                            <?= substr(htmlspecialchars($rUser['name']), 0, 1) . str_repeat('*', 4) . substr(htmlspecialchars($rUser['name']), -1) ?>
                                                    <?php endif; ?>
                                                </div>
                                    </td>
                                    <td style="padding: 16px;">
                                        <div style="color: var(--text-2); font-size: 13px;">
                                            <?php if ($isPro): ?>
                                                            <?= htmlspecialchars($rUser['email']) ?>
                                        <?php else: ?>
                                                            <?php
                                                            $parts = explode('@', $rUser['email']);
                                                            $name = $parts[0];
                                                            $domain = $parts[1] ?? 'gmail.com';
                                                            echo htmlspecialchars(mb_substr($name, 0, 1) . str_repeat('*', 4) . mb_substr($name, -1) . '@' . $domain);
                                                            ?>
                                                    <?php endif; ?>
                                                </div>
                                    </td>
                                    <td style="padding: 16px; text-align: right; color: var(--text-2); font-size: 13px;">
                                        <?= local_date($rUser['created_at'], 'M d, Y') ?>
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
                            <a href="<?= url('affiliate/referrals?p=' . $i) ?>"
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
