<?php ob_start(); ?>
<div class="page" style="max-width:440px;">
    <div style="margin-bottom:32px;text-align:center;">
        <div
            style="width:36px;height:36px;border-radius:8px;background:var(--accent-fill);display:inline-flex;align-items:center;justify-content:center;margin-bottom:16px;">
            <svg width="18" height="18" fill="none" stroke="#fff" stroke-width="2.5" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round"
                    d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z" />
            </svg>
        </div>
        <h1 class="page-title"><?= te('Check your email') ?></h1>
        <div class="page-desc"><?= th("We've sent a 6-digit verification code to {email}.", ['email' => '<strong>' . htmlspecialchars($email ?? '') . '</strong>']) ?>
        </div>
    </div>

    <?php if (!empty($success)): ?>
        <div class="alert alert-success"><?= htmlspecialchars($success) ?></div>
    <?php endif; ?>

    <?php if (!empty($error)): ?>
        <div class="alert alert-error"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <div class="card">
        <div class="card-body" style="text-align:center;">
            <p style="margin-bottom:20px; color:var(--text-3); font-size: 14px;"><?= te('Enter the code below or click the link in your email to verify your account.') ?></p>

            <form action="<?= url('verify-otp') ?>" method="POST" style="margin-bottom: 20px;">
                <?php csrf_field(); ?>
                <input type="hidden" name="email" value="<?= htmlspecialchars($email ?? '') ?>">
                <div class="form-group">
                    <input type="text" name="otp" maxlength="6" class="form-input" inputmode="numeric"
                        autocomplete="one-time-code" pattern="[0-9]{6}" aria-label="<?= te('6-digit code') ?>"
                        style="text-align:center; font-size: 24px; letter-spacing: 8px; font-weight: 800; height: 60px;"
                        placeholder="000000" required autofocus>
                </div>
                <button type="submit" class="btn btn-primary" style="width:100%; justify-content:center;"><?= te('Verify account') ?></button>
            </form>

            <div style="margin-bottom: 20px;">
                <p style="font-size: 13px; color: var(--text-2); margin-bottom: 8px;"><?= te("Didn't receive the code?") ?></p>
                <form action="<?= url('resend-verification') ?>" method="POST">
                    <?php csrf_field(); ?>
                    <input type="hidden" name="email" value="<?= htmlspecialchars($email ?? '') ?>">
                    <button type="submit" class="btn btn-ghost"
                        style="font-size: 13px; font-weight: 600; color: var(--accent-ink);"><?= te('Resend verification code') ?></button>
                </form>
            </div>

            <div style="border-top: 1px solid var(--border); padding-top: 15px;">
                <a href="<?= url('login') ?>" class="btn btn-ghost" style="width:100%;justify-content:center;"><?= te('Back to login') ?></a>
            </div>
        </div>
    </div>
</div>
<?php $content = ob_get_clean(); ?>
<?php require __DIR__ . '/../layout.php'; ?>