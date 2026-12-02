<?php ob_start(); ?>
<div class="page" style="max-width: 800px; margin: 0 auto;">
    <div class="page-header" style="text-align: center; margin-bottom: 40px;">
        <h1 class="page-title" style="font-size: 32px;">Create a user</h1>
        <div class="page-desc">Add a new user manually. They will be automatically verified.</div>
    </div>

    <?php if (!empty($error)): ?>
        <div class="alert alert-error"
            style="margin-bottom: 24px; border-radius: 12px; padding: 16px 20px; font-weight: 500;">
            <i class="fa-solid fa-circle-exclamation" style="margin-right: 8px;"></i>
            <?= htmlspecialchars($error) ?>
        </div>
    <?php endif; ?>

    <div class="card"
        style="box-shadow: 0 10px 40px rgba(0,0,0,0.05); border: none; overflow: hidden; border-radius: 20px;">
        <div class="card-header" style="background: rgba(0,0,0,0.02); padding: 24px;">
            <h3 class="card-title" style="font-size: 18px;"><i class="fa-solid fa-user-plus"
                    style="color: var(--accent-ink); margin-right: 8px;"></i> User details</h3>
        </div>

        <div class="card-body" style="padding: 32px;">
            <form method="POST" action="<?= url('admin/users/create') ?>">
                <?php csrf_field(); ?>

                <div class="form-group" style="margin-bottom: 24px;">
                    <label for="cu-name" class="form-label" style="font-weight: 600; color: var(--text-2); margin-bottom: 8px;">Full name</label>
                    <input id="cu-name" type="text" name="name" class="form-input"
                        style="padding: 14px 18px; border-radius: 12px; background: var(--surface-2); border: 2px solid var(--border);"
                        required>
                </div>

                <div class="form-group" style="margin-bottom: 24px;">
                    <label for="cu-email" class="form-label" style="font-weight: 600; color: var(--text-2); margin-bottom: 8px;">Email address</label>
                    <input id="cu-email" type="email" name="email" class="form-input"
                        style="padding: 14px 18px; border-radius: 12px; background: var(--surface-2); border: 2px solid var(--border);"
                        required>
                </div>

                <div class="form-group" style="margin-bottom: 24px;">
                    <label for="cu-phone" class="form-label" style="font-weight: 600; color: var(--text-2); margin-bottom: 8px;">Phone number (optional)</label>
                    <input id="cu-phone" type="tel" name="phone" class="form-input" placeholder="+1 415 555 0123"
                        style="padding: 14px 18px; border-radius: 12px; background: var(--surface-2); border: 2px solid var(--border);">
                </div>

                <div class="form-group" style="margin-bottom: 24px;">
                    <label for="cu-password" class="form-label"
                        style="font-weight: 600; color: var(--text-2); margin-bottom: 8px;">Password</label>
                    <input id="cu-password" type="text" name="password" class="form-input"
                        style="padding: 14px 18px; border-radius: 12px; background: var(--surface-2); border: 2px solid var(--border);"
                        value="<?= htmlspecialchars(rtrim(strtr(base64_encode(random_bytes(12)), '+/', '-_'), '=')) ?>" autocomplete="off"
                        required>
                    <small style="color: var(--text-3); font-size: 12px; margin-top: 6px; display: block;"><i
                            class="fa-solid fa-circle-info"></i> A strong password is filled in for you. Change it if you
                        like, and give it to the new user safely.</small>
                </div>

                <div class="form-group" style="margin-bottom: 24px;">
                    <label for="cu-role" class="form-label"
                        style="font-weight: 600; color: var(--text-2); margin-bottom: 8px;">Role</label>
                    <select id="cu-role" name="role" class="form-input"
                        style="padding: 14px 18px; border-radius: 12px; background: var(--surface-2); border: 2px solid var(--border);">
                        <option value="User">User</option>
                        <option value="Admin">Admin</option>
                    </select>
                </div>

                <?php if (setting('billing_enabled', '1') === '1'): ?>
                <div class="divider" style="height: 1px; background: var(--border); margin: 32px 0;"></div>

                <div class="form-group" style="margin-bottom: 32px;">
                    <label for="cu-pro-days" class="form-label" style="font-weight: 600; color: var(--text-2); margin-bottom: 8px;">Paid plan days (optional)</label>
                    <input id="cu-pro-days" type="number" name="pro_days" class="form-input" placeholder="e.g. 30" min="0" style="padding: 14px 18px; border-radius: 12px; background: var(--surface-2); border: 2px solid var(--border);">
                    <small style="color: var(--text-3); font-size: 12px; margin-top: 6px; display: block;"><i class="fa-solid fa-circle-info"></i> Leave empty or 0 to start on the free plan.</small>
                </div>
                <?php endif; ?>

                <div style="display: flex; gap: 16px; margin-top: 40px;">
                    <a href="<?= url('admin/users') ?>" class="btn btn-ghost"
                        style="flex: 1; padding: 16px; border-radius: 50px; text-align: center; font-weight: 700;">Cancel</a>
                    <button type="submit" class="btn btn-primary"
                        style="flex: 2; padding: 16px; border-radius: 50px; font-weight: 700; box-shadow: 0 10px 20px var(--accent-soft);">
                        Create user
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php $content = ob_get_clean(); ?>
<?php require __DIR__ . '/../../layout.php'; ?>