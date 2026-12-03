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
            <h1 class="page-title">This invite isn't valid</h1>
            <div class="page-desc">It may have been used already, cancelled, or replaced by a newer invite. Ask the person who sent it for a new one.</div>
        <?php else: ?>
            <h1 class="page-title">Join <?= htmlspecialchars($invite['team_name']) ?></h1>
            <div class="page-desc"><?= htmlspecialchars($invite['owner_name'] ?: $invite['owner_email']) ?> invited <strong><?= htmlspecialchars($invite['email']) ?></strong> to share their <?= htmlspecialchars(setting('app_name', 'LaunchX')) ?> plan.</div>
        <?php endif; ?>
    </div>

    <?php if ($invite): ?>
        <div class="card">
            <div class="card-body">
                <?php if ($invite['expired']): ?>
                    <p style="margin: 0; color: var(--text); font-size: 14px; text-align: center;">This invite ran out on <?= local_date($invite['invite_expires_at'], 'j M Y') ?>. Ask <?= htmlspecialchars($invite['owner_name'] ?: 'the owner') ?> to send it again.</p>
                <?php elseif (!$user): ?>
                    <p style="margin: 0 0 18px; color: var(--text-2); font-size: 14px; text-align: center;">Sign in, or create a free account, with <strong style="color: var(--text);"><?= htmlspecialchars($invite['email']) ?></strong>. You'll come straight back here to join.</p>
                    <div style="display: grid; gap: 10px;">
                        <a href="<?= url('login') ?>" class="btn btn-primary" style="justify-content: center;">Sign in</a>
                        <a href="<?= url('register') ?>" class="btn btn-ghost" style="justify-content: center; border: 1px solid var(--border);">Create an account</a>
                    </div>
                <?php elseif ($problem): ?>
                    <div class="alert alert-error" style="animation: none; margin: 0;"><?= htmlspecialchars($problem) ?></div>
                    <?php if (strtolower($user['email']) !== strtolower($invite['email'])): ?>
                        <p style="margin: 14px 0 0; font-size: 13px; color: var(--text-2); text-align: center;">You're signed in as <?= htmlspecialchars($user['email']) ?>.</p>
                    <?php endif; ?>
                <?php else: ?>
                    <ul style="margin: 0 0 20px; padding-left: 20px; color: var(--text); font-size: 14px; line-height: 1.7;">
                        <li>You get the same access as <?= htmlspecialchars($invite['owner_name'] ?: 'the owner') ?>, for as long as their plan lasts.</li>
                        <li>You keep your own account, sign-in and data.</li>
                        <li>You pay nothing. You can leave at any time from the Team page.</li>
                    </ul>
                    <form method="POST" action="<?= url('team/join/' . $token) ?>">
                        <?php csrf_field(); ?>
                        <button type="submit" class="btn btn-primary" style="width: 100%; justify-content: center;">Join the team</button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
</div>
<?php
$content = ob_get_clean();
require __DIR__ . '/../layout.php';
