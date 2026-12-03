<?php
/** @var string $limitName */
/** @var string $message */
/** @var int|null $limit */
/** @var int $used */
/** @var bool $switch */
/** @var string|null $resetsAt */
/** @var bool $billing */
ob_start();
$tabTitle = t('Limit reached');
?>
<style>
    .lr-card { max-width: 560px; margin: 24px auto 40px; text-align: center; padding: 36px 28px; }
    .lr-icon { width: 56px; height: 56px; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center; font-size: 22px; background: var(--warning-soft); color: var(--warning); margin-bottom: 16px; }
    .lr-card h1 { font-size: 22px; margin: 0 0 8px; color: var(--text); }
    .lr-card p { margin: 0 auto; color: var(--text-2); font-size: 15px; max-width: 440px; }
    .lr-acts { display: flex; justify-content: center; gap: 10px; flex-wrap: wrap; margin-top: 24px; }
</style>
<div class="page">
    <div class="card lr-card">
        <div class="lr-icon" aria-hidden="true"><i class="fas <?= $switch ? 'fa-lock' : 'fa-gauge-high' ?>"></i></div>
        <h1><?= htmlspecialchars($message) ?></h1>
        <?php if ($switch): ?>
            <p><?= $billing ? te('A plan that includes it unlocks it right away.') : te('Ask the site owner if you need it.') ?></p>
        <?php else: ?>
            <p><?= te('{used} of {limit} used.', ['used' => number_format($used), 'limit' => number_format((int) $limit)]) ?>
                <?php if ($resetsAt): ?><?= te('It starts again on {date}.', ['date' => local_date($resetsAt, 'M j, Y')]) ?><?php endif; ?>
                <?php if ($billing): ?><?= te('A bigger plan lets you keep going now.') ?><?php endif; ?></p>
        <?php endif; ?>
        <div class="lr-acts">
            <?php if ($billing): ?>
                <a href="<?= url('subscription') ?>" class="btn btn-primary"><?= te('See plans') ?></a>
            <?php endif; ?>
            <?php if (auth() && Limits::any()): ?>
                <a href="<?= url('usage') ?>" class="btn btn-ghost" style="border: 1px solid var(--input-border);"><?= te('See your usage') ?></a>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php $content = ob_get_clean(); ?>
<?php require __DIR__ . '/../layout.php'; ?>
