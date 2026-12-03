<?php
/** @var array $member */
/** @var string|null $done 'off' or 'on' after the button, null before */
/** @var string $action */
ob_start();
$on = (int) ($member['email_news'] ?? 1) === 1;
$email = (string) ($member['email'] ?? '');
$app = setting('app_name', 'LaunchX');
?>
<style>
    .un-card { max-width: 520px; margin: 24px auto 40px; text-align: center; padding: 36px 28px; }
    .un-icon { width: 56px; height: 56px; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center; font-size: 22px; background: var(--accent-soft); color: var(--accent-ink); margin-bottom: 16px; }
    .un-icon.done { background: var(--success-soft, var(--accent-soft)); color: var(--success); }
    .un-card h1 { font-size: 22px; margin: 0 0 8px; color: var(--text); }
    .un-card p { margin: 0 auto; color: var(--text-2); font-size: 15px; max-width: 420px; line-height: 1.55; }
    .un-card p + p { margin-top: 10px; }
    .un-card strong { color: var(--text); overflow-wrap: anywhere; }
    .un-card form { margin: 24px 0 0; }
    .un-small { font-size: 13px !important; margin-top: 18px !important; }
</style>
<div class="page">
    <div class="card un-card">
        <?php if ($done === 'off'): ?>
            <div class="un-icon done" aria-hidden="true"><i class="fas fa-circle-check"></i></div>
            <h1><?= te("You're unsubscribed") ?></h1>
            <p><?= th("{email} won't get our news by email any more.", ['email' => '<strong>' . htmlspecialchars($email) . '</strong>']) ?></p>
            <p><?= te('Emails about your account, like receipts and password resets, still come.') ?></p>
            <form method="POST" action="<?= htmlspecialchars($action) ?>">
                <input type="hidden" name="again" value="1">
                <button type="submit" class="btn btn-ghost" style="border: 1px solid var(--input-border);"><?= te('Changed your mind? Subscribe again') ?></button>
            </form>
        <?php elseif ($done === 'on' || ($done === null && !$on)): ?>
            <div class="un-icon<?= $done === 'on' ? ' done' : '' ?>" aria-hidden="true"><i class="fas <?= $done === 'on' ? 'fa-circle-check' : 'fa-envelope' ?>"></i></div>
            <h1><?= $done === 'on' ? te("You're subscribed again") : te("You're not getting our news") ?></h1>
            <p><?= $done === 'on'
                ? th('{email} gets our news by email again.', ['email' => '<strong>' . htmlspecialchars($email) . '</strong>'])
                : th("{email} doesn't get our news by email.", ['email' => '<strong>' . htmlspecialchars($email) . '</strong>']) ?></p>
            <form method="POST" action="<?= htmlspecialchars($action) ?>">
                <input type="hidden" name="again" value="<?= $done === 'on' ? '0' : '1' ?>">
                <button type="submit" class="btn btn-ghost" style="border: 1px solid var(--input-border);"><?= $done === 'on' ? te('Unsubscribe') : te('Subscribe again') ?></button>
            </form>
        <?php else: ?>
            <div class="un-icon" aria-hidden="true"><i class="fas fa-envelope"></i></div>
            <h1><?= te('Unsubscribe from our news?') ?></h1>
            <p><?= th('{email} will stop getting news and offers from {app} by email.', ['email' => '<strong>' . htmlspecialchars($email) . '</strong>', 'app' => htmlspecialchars($app)]) ?></p>
            <form method="POST" action="<?= htmlspecialchars($action) ?>">
                <input type="hidden" name="again" value="0">
                <button type="submit" class="btn btn-primary"><?= te('Unsubscribe') ?></button>
            </form>
            <p class="un-small"><?= te('Emails about your account, like receipts and password resets, still come.') ?></p>
        <?php endif; ?>
    </div>
</div>
<?php $content = ob_get_clean(); ?>
<?php require __DIR__ . '/../layout.php'; ?>
