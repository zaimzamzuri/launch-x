<?php ob_start(); ?>
<div class="page" style="max-width: 560px;">
    <div style="margin-bottom: 24px;">
        <h1 class="page-title">Confirm your password</h1>
        <p class="page-desc"><?= htmlspecialchars($toolName) ?> can change any file or database of this site. Type your password again to open it; you won't be asked again for 15 minutes.</p>
    </div>

    <div class="card">
        <div class="card-body" style="padding: 24px;">
            <?php if (!empty($error)): ?>
                <div class="alert alert-error" style="margin-bottom: 18px;"><?= htmlspecialchars($error) ?></div>
            <?php endif; ?>

            <?php if ($hasPassword): ?>
                <form method="POST" action="<?= url('admin/confirm-password') ?>">
                    <?php csrf_field(); ?>
                    <input type="hidden" name="next" value="<?= htmlspecialchars($next) ?>">
                    <label for="confirmPassword" style="display: block; font-weight: 600; margin-bottom: 8px;">Password for <?= htmlspecialchars(auth()['email']) ?></label>
                    <input type="password" name="password" id="confirmPassword" class="form-input" style="width: 100%; margin-bottom: 18px;"
                        autocomplete="current-password" required autofocus>
                    <button type="submit" class="btn btn-primary">Confirm and continue</button>
                    <a href="<?= url('dashboard') ?>" class="btn btn-ghost" style="margin-left: 8px;">Cancel</a>
                </form>
            <?php else: ?>
                <p style="margin: 0 0 16px;">Your account signs in with another service and has no password here yet. Set one on your profile, then come back.</p>
                <a href="<?= url('user/' . hash_id(auth()['id'])) ?>" class="btn btn-primary">Set a password</a>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php $content = ob_get_clean(); ?>
<?php require __DIR__ . '/../layout.php'; ?>
