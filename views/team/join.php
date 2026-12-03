<?php
/** @var array|null $invite */
/** @var array|null $user */
/** @var string $token */
/** @var string|null $problem */

ob_start(); ?>
<div class="page" style="max-width: 480px;">
    <div style="margin-bottom: 28px; text-align: center;">
        <div style="width: 44px; height: 44px; border-radius: 12px; background: var(--accent-fill); display: inline-flex; align-items: center; justify-content: center; margin-bottom: 16px; color: #fff; font-size: 18px;" aria-hidden="true">
            <i class="fas fa-users"></i>
        </div>
        <?php if (!$invite): ?>
            <h1 class="page-title"><?= te("This invite isn't valid") ?></h1>
            <div class="page-desc"><?= te('It may have been used already, cancelled, or replaced by a newer invite. Ask the person who sent it for a new one.') ?></div>
        <?php else: ?>
            <h1 class="page-title"><?= te('Join {team}', ['team' => $invite['team_name']]) ?></h1>
            <div class="page-desc"><?= th('{owner} invited {email} to share their {app} plan.', ['owner' => htmlspecialchars($invite['owner_name'] ?: $invite['owner_email']), 'email' => '<strong>' . htmlspecialchars($invite['email']) . '</strong>', 'app' => htmlspecialchars(setting('app_name', 'LaunchX'))]) ?></div>
        <?php endif; ?>
    </div>

    <?php if ($invite): ?>
        <div class="card">
            <div class="card-body">
                <?php if ($invite['expired']): ?>
                    <p style="margin: 0; color: var(--text); font-size: 14px; text-align: center;"><?= te('This invite ran out on {date}. Ask {owner} to send it again.', ['date' => local_date($invite['invite_expires_at'], 'j M Y'), 'owner' => $invite['owner_name'] ?: t('the owner')]) ?></p>
                <?php elseif (!$user): ?>
                    <p style="margin: 0 0 18px; color: var(--text-2); font-size: 14px; text-align: center;"><?= th("Sign in, or create a free account, with {email}. You'll come straight back here to join.", ['email' => '<strong style="color: var(--text);">' . htmlspecialchars($invite['email']) . '</strong>']) ?></p>
                    <div style="display: grid; gap: 10px;">
                        <a href="<?= url('login') ?>" class="btn btn-primary" style="justify-content: center;"><?= te('Sign in') ?></a>
                        <a href="<?= url('register') ?>" class="btn btn-ghost" style="justify-content: center; border: 1px solid var(--border);"><?= te('Create an account') ?></a>
                    </div>
                <?php elseif ($problem): ?>
                    <div class="alert alert-error" style="animation: none; margin: 0;"><?= htmlspecialchars($problem) ?></div>
                    <?php if (strtolower($user['email']) !== strtolower($invite['email'])): ?>
                        <p style="margin: 14px 0 0; font-size: 13px; color: var(--text-2); text-align: center;"><?= te("You're signed in as {email}.", ['email' => $user['email']]) ?></p>
                    <?php endif; ?>
                <?php else: ?>
                    <ul style="margin: 0 0 20px; padding-left: 20px; color: var(--text); font-size: 14px; line-height: 1.7;">
                        <li><?= te('You get the same access as {owner}, for as long as their plan lasts.', ['owner' => $invite['owner_name'] ?: t('the owner')]) ?></li>
                        <li><?= te('You keep your own account, sign-in and data.') ?></li>
                        <li><?= te('You pay nothing. You can leave at any time from the Team page.') ?></li>
                    </ul>
                    <form method="POST" action="<?= url('team/join/' . $token) ?>">
                        <?php csrf_field(); ?>
                        <button type="submit" class="btn btn-primary" style="width: 100%; justify-content: center;"><?= te('Join the team') ?></button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
</div>
<?php
$content = ob_get_clean();
require __DIR__ . '/../layout.php';
