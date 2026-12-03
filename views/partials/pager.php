<?php
// Page links under a list. Set before including:
//   $pagerPage   the page shown (from 1)          $pagerPages  how many pages there are
//   $pagerTotal  how many rows in all (optional)  $pagerUrl    fn(int $page): string, the address of a page
if (($pagerPages ?? 1) <= 1) {
    return;
}
$pagerStart = max(1, $pagerPage - 1);
$pagerEnd = min($pagerPages, $pagerPage + 1);
?>
<nav aria-label="<?= te('Pages') ?>" style="margin-top: 24px; display: flex; justify-content: center; align-items: center; gap: 4px; flex-wrap: wrap;">
    <?php if ($pagerPage > 1): ?>
        <a href="<?= htmlspecialchars($pagerUrl($pagerPage - 1)) ?>" class="btn btn-ghost" style="padding: 8px 12px;" aria-label="<?= te('Previous page') ?>"><i class="fas fa-chevron-left" aria-hidden="true"></i></a>
    <?php endif; ?>
    <?php if ($pagerStart > 1): ?>
        <a href="<?= htmlspecialchars($pagerUrl(1)) ?>" class="btn btn-ghost" style="min-width: 40px; justify-content: center;">1</a>
        <?php if ($pagerStart > 2): ?><span style="color: var(--text-3); padding: 0 4px;">…</span><?php endif; ?>
    <?php endif; ?>
    <?php for ($p = $pagerStart; $p <= $pagerEnd; $p++): ?>
        <a href="<?= htmlspecialchars($pagerUrl($p)) ?>" class="btn <?= $p === $pagerPage ? 'btn-primary' : 'btn-ghost' ?>"
            style="min-width: 40px; justify-content: center;" <?= $p === $pagerPage ? 'aria-current="page"' : '' ?>><?= $p ?></a>
    <?php endfor; ?>
    <?php if ($pagerEnd < $pagerPages): ?>
        <?php if ($pagerEnd < $pagerPages - 1): ?><span style="color: var(--text-3); padding: 0 4px;">…</span><?php endif; ?>
        <a href="<?= htmlspecialchars($pagerUrl($pagerPages)) ?>" class="btn btn-ghost" style="min-width: 40px; justify-content: center;"><?= $pagerPages ?></a>
    <?php endif; ?>
    <?php if ($pagerPage < $pagerPages): ?>
        <a href="<?= htmlspecialchars($pagerUrl($pagerPage + 1)) ?>" class="btn btn-ghost" style="padding: 8px 12px;" aria-label="<?= te('Next page') ?>"><i class="fas fa-chevron-right" aria-hidden="true"></i></a>
    <?php endif; ?>
</nav>
<div style="text-align: center; margin-top: 10px; font-size: 12px; color: var(--text-3);">
    <?= isset($pagerTotal)
        ? te('Page {page} of {pages} · {n} in all', ['page' => (int) $pagerPage, 'pages' => (int) $pagerPages, 'n' => number_format((int) $pagerTotal)])
        : te('Page {page} of {pages}', ['page' => (int) $pagerPage, 'pages' => (int) $pagerPages]) ?>
</div>
