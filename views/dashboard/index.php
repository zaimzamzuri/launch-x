<?php ob_start(); ?>
<?php
$tabTitle = t('Dashboard');
$name = trim(auth()['name'] ?? '');
$first = $name !== '' ? explode(' ', $name)[0] : '';
$billing = setting('billing_enabled', '1') === '1';
$payStatus = ['pending' => t('Pending'), 'failed' => t('Failed'), 'refunded' => t('Refunded'), 'disputed' => t('Disputed'), 'cancelled' => t('Cancelled'), 'expired' => t('Expired')];
?>
<style>
    .dash-tiles { display: grid; grid-template-columns: repeat(auto-fill, minmax(185px, 1fr)); gap: 16px; margin-top: 8px; }
    .dash-tile { display: flex; flex-direction: column; gap: 6px; padding: 20px; background: var(--surface); border: 1px solid var(--border); border-radius: 14px; text-decoration: none; color: var(--text); transition: border-color .15s, transform .15s; }
    .dash-tile:hover { border-color: var(--accent-ink); transform: translateY(-1px); }
    .dash-tile .dt-icon { width: 36px; height: 36px; border-radius: 10px; display: inline-flex; align-items: center; justify-content: center; background: var(--accent-soft); color: var(--accent-ink); margin-bottom: 6px; }
    .dash-tile .dt-label { font-size: 12px; font-weight: 600; color: var(--text-2); }
    .dash-tile .dt-value { font-size: 18px; font-weight: 800; line-height: 1.3; }
    .dash-tile .dt-note { font-size: 13px; color: var(--text-2); }
    .dash-tile .dt-go { margin-top: auto; padding-top: 8px; font-size: 13px; font-weight: 700; color: var(--accent-ink); }
    @media (max-width: 600px) {
        /* On a phone: the icon beside the text, so four tiles fit on about one screen */
        .dash-tiles { gap: 12px; }
        .dash-tile { display: grid; grid-template-columns: 36px 1fr; column-gap: 14px; row-gap: 2px; padding: 16px; }
        .dash-tile > * { grid-column: 2; }
        .dash-tile .dt-icon { grid-column: 1; grid-row: 1 / span 4; margin: 0; }
        .dash-tile .dt-go { padding-top: 6px; }
    }
    .dash-lists { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(320px, 100%), 1fr)); gap: 16px; margin-top: 16px; }
    .dash-list .card-header { display: flex; align-items: center; justify-content: space-between; gap: 12px; }
    .dash-list .card-header a { font-size: 13px; font-weight: 700; color: var(--accent-ink); text-decoration: none; white-space: nowrap; }
    .dash-list ul { list-style: none; margin: 0; padding: 0; }
    .dash-list li { display: flex; justify-content: space-between; align-items: center; gap: 12px; padding: 12px 20px; border-top: 1px solid var(--border); }
    .dash-list li:first-child { border-top: 0; }
    @media (max-width: 768px) { .dash-list li { padding: 12px 16px; } } /* line up with the card header */
    .dash-list .dl-main { min-width: 0; }
    .dash-list .dl-title { font-weight: 600; font-size: 14px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .dash-list .dl-sub { font-size: 12px; color: var(--text-2); margin-top: 2px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .dash-list .dl-side { text-align: right; flex-shrink: 0; font-size: 14px; font-weight: 700; font-variant-numeric: tabular-nums; }
    .dash-list .dl-new { display: inline-block; width: 8px; height: 8px; border-radius: 50%; background: var(--accent-ink); margin-right: 8px; vertical-align: middle; }
</style>
<div class="page">
    <div class="page-header">
        <h1 class="page-title"><?= $first !== '' ? te('Welcome back, {name}', ['name' => $first]) : te('Welcome back') ?></h1>
        <div class="page-desc"><?= te('Your account at a glance.') ?></div>
    </div>

    <div class="dash-tiles">
        <?php if ($billing): ?>
            <a class="dash-tile" href="<?= url('subscription') ?>">
                <span class="dt-icon"><i class="fa-solid fa-crown" aria-hidden="true"></i></span>
                <span class="dt-label"><?= te('Your plan') ?></span>
                <?php if ($active): ?>
                    <span class="dt-value"><?= htmlspecialchars($planName ?: t('Active')) ?></span>
                    <span class="dt-note"><?= $expires ? te('Active until {date}', ['date' => local_date($expires, 'M j, Y')]) : te('Active') ?></span>
                    <span class="dt-go"><?= te('Extend or change') ?> &rarr;</span>
                <?php else: ?>
                    <span class="dt-value"><?= te('Free') ?></span>
                    <span class="dt-note"><?= $expires ? te('Your plan ended on {date}.', ['date' => local_date($expires, 'M j, Y')]) : te('Upgrade to get everything.') ?></span>
                    <span class="dt-go"><?= te('See plans') ?> &rarr;</span>
                <?php endif; ?>
            </a>
        <?php endif; ?>

        <?php if (!empty($usageTop)): ?>
        <a class="dash-tile" href="<?= url('usage') ?>">
            <span class="dt-icon"><i class="fa-solid fa-gauge-high" aria-hidden="true"></i></span>
            <span class="dt-label"><?= te('Usage') ?></span>
            <?php if ($usageTop['percent'] !== null): ?>
                <span class="dt-value"><?= te('{n}% used', ['n' => $usageTop['percent'] === 0 && $usageTop['used'] > 0 ? '<1' : (int) $usageTop['percent']]) ?></span>
                <span class="dt-note"><?= te('{name}: {used} of {limit}', ['name' => $usageTop['name'], 'used' => number_format($usageTop['used']), 'limit' => number_format((int) $usageTop['limit'])]) ?></span>
            <?php else: ?>
                <span class="dt-value"><?= te('Within your plan') ?></span>
            <?php endif; ?>
            <span class="dt-go"><?= te('See your usage') ?> &rarr;</span>
        </a>
        <?php endif; ?>

        <?php if ($inbox): ?>
        <a class="dash-tile" href="<?= url('notifications') ?>">
            <span class="dt-icon"><i class="fa-solid fa-bell" aria-hidden="true"></i></span>
            <span class="dt-label"><?= te('Notifications') ?></span>
            <span class="dt-value"><?= $unread ? te('{n} unread', ['n' => (int) $unread]) : te('All read') ?></span>
            <span class="dt-go"><?= te('Open inbox') ?> &rarr;</span>
        </a>
        <?php endif; ?>

        <a class="dash-tile" href="<?= url('support') ?>">
            <span class="dt-icon"><i class="fa-solid fa-headset" aria-hidden="true"></i></span>
            <span class="dt-label"><?= te('Support') ?></span>
            <span class="dt-value"><?= $openTickets ? htmlspecialchars(tn('{n} open ticket', '{n} open tickets', $openTickets)) : te('No open tickets') ?></span>
            <span class="dt-go"><?= $openTickets ? te('See your tickets') : te('Ask a question') ?> &rarr;</span>
        </a>

        <a class="dash-tile" href="<?= url('user/' . hash_id(auth()['id'])) ?>#two-step">
            <span class="dt-icon"><i class="fa-solid fa-shield-halved" aria-hidden="true"></i></span>
            <span class="dt-label"><?= te('Two-step sign-in') ?></span>
            <span class="dt-value"><?= $twofa ? te('On') : te('Off') ?></span>
            <span class="dt-note"><?= $twofa ? te('Your account asks for a code after the password.') : te('Add a code from your phone, so a password alone can\'t open your account.') ?></span>
            <span class="dt-go"><?= $twofa ? te('Manage') : te('Turn it on') ?> &rarr;</span>
        </a>
    </div>

    <?php if ($payments || $notices): ?>
    <div class="dash-lists">
        <?php if ($payments): ?>
        <section class="card dash-list" aria-labelledby="dl-pay">
            <div class="card-header">
                <h2 class="card-title" id="dl-pay"><?= te('Recent payments') ?></h2>
                <a href="<?= url('subscription') ?>"><?= te('All payments') ?> &rarr;</a>
            </div>
            <ul>
                <?php foreach ($payments as $p): ?>
                <li>
                    <div class="dl-main">
                        <div class="dl-title"><?= htmlspecialchars($p['plan_name'] ?: t('Plan')) ?></div>
                        <div class="dl-sub"><?= local_date($p['created_at'], 'M j, Y') ?><?= $p['status'] !== 'paid' ? ' · ' . htmlspecialchars($payStatus[$p['status']] ?? ucfirst($p['status'])) : '' ?></div>
                    </div>
                    <div class="dl-side"><?= htmlspecialchars(format_currency($p['amount'], $p['currency_code'] ?: null)) ?></div>
                </li>
                <?php endforeach; ?>
            </ul>
        </section>
        <?php endif; ?>
        <?php if ($notices): ?>
        <section class="card dash-list" aria-labelledby="dl-news">
            <div class="card-header">
                <h2 class="card-title" id="dl-news"><?= te('Latest notices') ?></h2>
                <a href="<?= url('notifications') ?>"><?= te('Inbox') ?> &rarr;</a>
            </div>
            <ul>
                <?php foreach ($notices as $n): ?>
                <li>
                    <div class="dl-main">
                        <div class="dl-title"><?php if (!$n['read_at']): ?><span class="dl-new" aria-hidden="true"></span><span class="sr-only"><?= te('New:') ?> </span><?php endif; ?><?= htmlspecialchars($n['title']) ?></div>
                        <div class="dl-sub"><?= htmlspecialchars($n['body']) ?></div>
                    </div>
                    <div class="dl-side" style="font-weight: 400; font-size: 12px; color: var(--text-2);"><?= local_date($n['created_at'], 'M j') ?></div>
                </li>
                <?php endforeach; ?>
            </ul>
        </section>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <?php if (billing_portal_available(auth())): ?>
        <form method="POST" action="<?= url('subscription/billing') ?>" style="margin-top: 20px;">
            <?php csrf_field(); ?>
            <button type="submit" class="btn btn-ghost" style="border: 1px solid var(--input-border); font-weight: 700;">
                <i class="fas fa-gear" aria-hidden="true"></i> <?= te('Manage billing') ?>
            </button>
        </form>
    <?php endif; ?>
</div>

<?php $content = ob_get_clean(); ?>
<?php require __DIR__ . '/../layout.php'; ?>
