<?php ob_start(); ?>
<div class="page" style="max-width:440px;">
    <div style="margin-bottom:32px;text-align:center;">
        <div
            style="width:36px;height:36px;border-radius:8px;background:var(--accent-fill);display:inline-flex;align-items:center;justify-content:center;margin-bottom:16px;">
            <svg width="18" height="18" fill="none" stroke="#fff" stroke-width="2.5" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round"
                    d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
            </svg>
        </div>
        <h1 class="page-title"><?= te('Set new password') ?></h1>
        <div class="page-desc"><?= te('Please enter your new password below.') ?></div>
    </div>

    <?php if (!empty($error)): ?>
        <div class="alert alert-error">
            <?= htmlspecialchars($error) ?>
        </div>
    <?php endif; ?>

    <div class="card">
        <div class="card-body">
            <form method="POST">
                <?php csrf_field(); ?>
                <div class="form-group">
                    <label for="f-password" class="form-label"><?= te('New password') ?></label>
                    <input id="f-password" name="password" type="password" class="form-input" placeholder="<?= te('At least 8 characters') ?>"
                        required minlength="8">
                </div>
                <div class="form-group">
                    <label for="f-password-confirmation" class="form-label"><?= te('Type it again') ?></label>
                    <input id="f-password-confirmation" name="password_confirmation" type="password" class="form-input"
                        placeholder="<?= te('Repeat new password') ?>" required>
                </div>
                <button type="submit" class="btn btn-primary" style="width:100%;justify-content:center;"><?= te('Reset password') ?></button>
            </form>
        </div>
    </div>
</div>
<?php $content = ob_get_clean(); ?>
<?php require __DIR__ . '/../layout.php'; ?>