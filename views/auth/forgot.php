<?php ob_start(); ?>
<div class="page" style="max-width:440px;">
    <div style="margin-bottom:32px;text-align:center;">
        <div
            style="width:36px;height:36px;border-radius:8px;background:var(--accent-fill);display:inline-flex;align-items:center;justify-content:center;margin-bottom:16px;">
            <svg width="18" height="18" fill="none" stroke="#fff" stroke-width="2.5" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round"
                    d="M15 7a2 2 0 012 2m4 0a6 6 0 01-7.743 5.743L11 17H9v2H7v2H4a1 1 0 01-1-1v-2.586a1 1 0 01.293-.707l5.964-5.964A6 6 0 1121 9z" />
            </svg>
        </div>
        <h1 class="page-title"><?= te('Reset password') ?></h1>
        <div class="page-desc"><?= te("Enter your email and we'll send you a reset link.") ?></div>
    </div>

    <?php if (!empty($success)): ?>
        <div class="alert alert-success"><?= htmlspecialchars($success) ?></div>
    <?php endif; ?>

    <?php if (!empty($error)): ?>
        <div class="alert alert-error"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <div class="card">
        <div class="card-body">
            <form method="POST">
                <?php csrf_field(); ?>
                <div class="form-group">
                    <label for="f-email" class="form-label"><?= te('Email address') ?></label>
                    <input id="f-email" name="email" type="email" class="form-input" placeholder="<?= te('you@company.com') ?>" required>
                </div>
                <button type="submit" class="btn btn-primary" style="width:100%;justify-content:center;"><?= te('Send reset link') ?></button>
            </form>
        </div>
    </div>

    <div style="text-align:center;margin-top:20px;font-size:13px;color:var(--text-2);">
        <a href="<?= url('login') ?>" style="color:var(--accent-ink);font-weight:600;text-decoration:none;">← <?= te('Back to sign in') ?></a>
    </div>
</div>
<?php $content = ob_get_clean(); ?>
<?php require __DIR__ . '/../layout.php'; ?>