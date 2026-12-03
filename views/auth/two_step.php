<?php ob_start(); ?>
<div class="page" style="max-width:440px;">
    <div style="margin-bottom:32px;text-align:center;">
        <div
            style="width:36px;height:36px;border-radius:8px;background:var(--accent-fill);display:inline-flex;align-items:center;justify-content:center;margin-bottom:16px;">
            <svg width="18" height="18" fill="none" stroke="#fff" stroke-width="2.5" viewBox="0 0 24 24" aria-hidden="true">
                <rect x="6" y="2" width="12" height="20" rx="2.5" />
                <path stroke-linecap="round" d="M11 18h2" />
            </svg>
        </div>
        <h1 class="page-title"><?= te('Two-step sign-in') ?></h1>
        <div class="page-desc"><?= te('Open your authenticator app and enter the 6-digit code it shows for this site.') ?></div>
    </div>

    <?php if (!empty($error)): ?>
        <div class="alert alert-error" role="alert"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <div class="card">
        <div class="card-body">
            <form action="<?= url('login/two-step') ?>" method="POST">
                <?php csrf_field(); ?>
                <div class="form-group">
                    <label class="form-label" for="twofa-code"><?= te('Code from your app') ?></label>
                    <input type="text" id="twofa-code" name="code" maxlength="7" class="form-input" inputmode="numeric"
                        autocomplete="one-time-code" pattern="[0-9 ]{6,7}"
                        style="text-align:center; font-size: 24px; letter-spacing: 8px; font-weight: 800; height: 60px;"
                        placeholder="000000" required autofocus>
                </div>
                <button type="submit" class="btn btn-primary" style="width:100%; justify-content:center;"><?= te('Continue') ?></button>
            </form>

            <details style="margin-top: 20px; border-top: 1px solid var(--border); padding-top: 16px;">
                <summary style="cursor: pointer; font-size: 13px; font-weight: 600; color: var(--accent-ink);"><?= te('Lost your phone? Use a recovery code') ?></summary>
                <form action="<?= url('login/two-step') ?>" method="POST" style="margin-top: 14px;">
                    <?php csrf_field(); ?>
                    <div class="form-group">
                        <label class="form-label" for="twofa-recovery"><?= te('Recovery code') ?></label>
                        <input type="text" id="twofa-recovery" name="code" maxlength="20" class="form-input"
                            autocomplete="off" autocapitalize="off" spellcheck="false" placeholder="xxxx-xxxx" required
                            style="font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;">
                        <div style="font-size: 12px; color: var(--text-2); margin-top: 6px;"><?= te('One of the ten codes you saved when you turned on two-step sign-in. Each works once.') ?></div>
                    </div>
                    <button type="submit" class="btn btn-ghost" style="width:100%; justify-content:center;"><?= te('Use recovery code') ?></button>
                </form>
                <p style="font-size: 12px; color: var(--text-2); margin: 12px 0 0;"><?= te("No codes either? Ask the site's support team to turn off two-step sign-in for your account.") ?></p>
            </details>
        </div>
    </div>

    <form action="<?= url('login/two-step/cancel') ?>" method="POST" style="text-align:center;margin-top:20px;">
        <?php csrf_field(); ?>
        <button type="submit" class="btn btn-ghost" style="font-size:13px;">&larr; <?= te('Back to sign in') ?></button>
    </form>
</div>
<?php $content = ob_get_clean(); ?>
<?php require __DIR__ . '/../layout.php'; ?>
