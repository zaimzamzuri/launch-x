<?php
/** @var array $items */
/** @var string $planLabel */
/** @var bool $billing */
ob_start();
$tabTitle = t('Usage');
$tight = false;
foreach ($items as $it) {
    if (($it['percent'] !== null && $it['percent'] >= 80) || !$it['on']) {
        $tight = true;
    }
}
$fmt = fn($n) => number_format((int) $n);
?>
<style>
    .us-plan { display: flex; align-items: center; justify-content: space-between; gap: 14px; flex-wrap: wrap; }
    .us-plan .us-k { font-size: 12.5px; font-weight: 600; color: var(--text-2); }
    .us-plan .us-v { font-size: 18px; font-weight: 800; color: var(--text); overflow-wrap: anywhere; }
    .us-list { list-style: none; margin: 0; padding: 0; }
    .us-item { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: 4px 16px; align-items: center; padding: 18px 20px; border-top: 1px solid var(--border); }
    .us-item:first-child { border-top: 0; }
    .us-name { font-weight: 700; font-size: 15px; color: var(--text); overflow-wrap: anywhere; }
    .us-sub { font-size: 13px; color: var(--text-2); font-variant-numeric: tabular-nums; }
    .us-side { grid-row: 1 / span 2; grid-column: 2; font-weight: 800; font-size: 15px; font-variant-numeric: tabular-nums; color: var(--text); text-align: right; white-space: nowrap; }
    .us-side.on { color: var(--success); }
    .us-side.off { color: var(--text-2); font-weight: 700; }
    .us-side.full { color: var(--error); }
    .us-bar { grid-column: 1 / -1; height: 8px; border-radius: 99px; background: var(--surface-2); border: 1px solid var(--border); overflow: hidden; margin-top: 8px; }
    .us-bar i { display: block; height: 100%; border-radius: 99px; background: var(--accent-fill); }
    .us-bar.warn i { background: var(--warning); }
    .us-bar.full i { background: var(--error); }
    .us-reset { grid-column: 1 / -1; font-size: 12px; color: var(--text-2); margin-top: 4px; }
    .us-more { display: flex; align-items: center; justify-content: space-between; gap: 14px; flex-wrap: wrap; margin-top: 16px; padding: 16px 20px; border-radius: 14px; background: var(--accent-soft); border: 1px solid var(--accent-border); color: var(--text); font-size: 14px; }
    @media (max-width: 600px) { .us-item { padding: 16px; } }
</style>
<div class="page">
    <div class="page-header">
        <h1 class="page-title"><?= te('Usage') ?></h1>
        <div class="page-desc"><?= te("What your plan includes, and how much of it you've used.") ?></div>
    </div>

    <?php if ($planLabel !== ''): ?>
    <div class="card" style="margin-bottom: 16px;">
        <div class="card-body us-plan">
            <div>
                <div class="us-k"><?= te('Your plan') ?></div>
                <div class="us-v"><?= htmlspecialchars($planLabel) ?></div>
            </div>
            <a href="<?= url('subscription') ?>" class="btn btn-ghost" style="border: 1px solid var(--input-border); font-weight: 700;"><?= te('See plans') ?></a>
        </div>
    </div>
    <?php endif; ?>

    <section class="card" aria-labelledby="us-h">
        <div class="card-header"><h2 class="card-title" id="us-h"><?= te('Your limits') ?></h2></div>
        <ul class="us-list">
            <?php foreach ($items as $it):
                $monthly = $it['kind'] === 'monthly';
                $limit = $it['limit'];
                $p = $it['percent'];
                $tone = $p === null ? '' : ($p >= 100 ? 'full' : ($p >= 80 ? 'warn' : ''));
            ?>
            <li class="us-item">
                <div class="us-name"><?= htmlspecialchars($it['name']) ?></div>
                <?php if ($it['kind'] === 'switch' || !$it['on']): ?>
                    <div class="us-side <?= $it['on'] ? 'on' : 'off' ?>"><i class="fas <?= $it['on'] ? 'fa-circle-check' : 'fa-lock' ?>" aria-hidden="true"></i></div>
                    <div class="us-sub"><?= $it['on'] ? te('Included in your plan') : te('Not in your plan') ?></div>
                <?php elseif ($limit === null): ?>
                    <div class="us-side"><?= te('No limit') ?></div>
                    <div class="us-sub"><?= $monthly ? te('{used} used this month', ['used' => $fmt($it['used'])]) : te('{used} used', ['used' => $fmt($it['used'])]) ?></div>
                <?php else: ?>
                    <div class="us-side <?= $tone === 'full' ? 'full' : '' ?>"><?= $p === 0 && $it['used'] > 0 ? '&lt;1%' : (int) $p . '%' ?></div>
                    <div class="us-sub"><?= $monthly
                        ? te('{used} of {limit} used this month', ['used' => $fmt($it['used']), 'limit' => $fmt($limit)])
                        : te('{used} of {limit} used', ['used' => $fmt($it['used']), 'limit' => $fmt($limit)]) ?></div>
                    <div class="us-bar <?= $tone ?>" aria-hidden="true"><i style="width: <?= $it['used'] > 0 ? max(1, min(100, (int) $p)) : 0 ?>%;"></i></div>
                <?php endif; ?>
                <?php if ($monthly && $it['resets_at'] && $it['on'] && $limit !== null): ?>
                    <div class="us-reset"><?= te('Starts again on {date}', ['date' => local_date($it['resets_at'], 'M j, Y')]) ?></div>
                <?php endif; ?>
            </li>
            <?php endforeach; ?>
        </ul>
    </section>

    <?php if ($tight && $billing): ?>
    <div class="us-more">
        <span><?= te('Need more room? Other plans include more.') ?></span>
        <a href="<?= url('subscription') ?>" class="btn btn-primary"><?= te('See plans') ?></a>
    </div>
    <?php endif; ?>
</div>
<?php $content = ob_get_clean(); ?>
<?php require __DIR__ . '/../layout.php'; ?>
