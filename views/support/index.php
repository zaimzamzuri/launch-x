<?php ob_start(); ?>
<div class="page" style="max-width: 700px;">
    <div class="page-header" style="text-align: center; margin-bottom: 32px;">
        <h1 class="page-title" style="font-size: 28px;"><?= te('Customer support') ?></h1>
        <div class="page-desc"><?= te('Have a question or need help? Send us a message and we\'ll reply as soon as we can.') ?></div>
    </div>

    <?php if (isset($success) && $success): ?>
        <div class="card"
            style="text-align: center; padding: 48px 24px; border: 2px solid #10b981; background: rgba(16, 185, 129, 0.05);">
            <div
                style="width: 64px; height: 64px; background: #10b981; color: #fff; border-radius: 50%; display: flex; align-items: center; justify-content: center; margin: 0 auto 24px; font-size: 32px;">
                <i class="fa-solid fa-check"></i>
            </div>
            <h2 style="font-size: 24px; font-weight: 700; margin-bottom: 12px; color: var(--text);"><?= te('Message received') ?></h2>
            <p style="color: var(--text-2); margin-bottom: 32px; font-size: 16px;"><?= te('Thanks for getting in touch. We\'ve got your ticket and will reply soon.') ?></p>
            <div style="display: flex; gap: 12px; justify-content: center;">
                <a href="<?= url('dashboard') ?>" class="btn btn-ghost"
                    style="padding: 12px 32px; border-radius: 50px; border: 1px solid var(--border);"><?= te('Back to dashboard') ?></a>
                <a href="<?= url('support') ?>" class="btn btn-primary"
                    style="padding: 12px 32px; border-radius: 50px;"><?= te('View my tickets') ?></a>
            </div>
        </div>
    <?php else: ?>
        <div style="display: flex; justify-content: flex-end; margin-bottom: 20px;">
            <a href="<?= url('support') ?>" class="btn btn-ghost" style="font-size: 13px; font-weight: 700; border: 1px solid var(--border); border-radius: 10px;">
                <i class="fas fa-list-ul" style="margin-right: 8px;"></i> <?= te('View my tickets') ?>
            </a>
        </div>
        <?php if (isset($error)): ?>
            <div class="alert alert-error">
                        <?= htmlspecialchars($error) ?>
            </div>
        <?php endif; ?>

        <div class="card" style="border-radius: 20px; overflow: hidden; box-shadow: 0 10px 30px rgba(0,0,0,0.05);">
            <div class="card-header" style="padding: 24px; background: rgba(0,0,0,0.02);">
                <h3 class="card-title" style="font-size: 18px;"><i class="fa-solid fa-paper-plane"
                        style="color: var(--accent-ink); margin-right: 10px;"></i> <?= te('Send a ticket') ?></h3>
            </div>
            <div class="card-body" style="padding: 32px;">
                <form action="<?= url('support/create') ?>" method="POST">
                    <?php csrf_field(); ?>

                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 24px;">
                        <div class="form-group" style="margin-bottom: 0;">
                            <label for="f-name" class="form-label" style="font-weight: 600;"><?= te('Name') ?></label>
                            <input id="f-name" type="text" name="name" class="form-input"
                                value="<?= htmlspecialchars($user['name'] ?? '') ?>"
                                style="padding: 12px 16px; border-radius: 12px;" required>
                        </div>
                        <div class="form-group" style="margin-bottom: 0;">
                            <label for="f-email" class="form-label" style="font-weight: 600;"><?= te('Email') ?></label>
                            <input id="f-email" type="email" name="email" class="form-input"
                                value="<?= htmlspecialchars($user['email'] ?? '') ?>"
                                style="padding: 12px 16px; border-radius: 12px;" required>
                        </div>
                    </div>

                    <div class="form-group" style="margin-bottom: 24px;">
                        <label for="f-subject" class="form-label" style="font-weight: 600;"><?= te('Subject') ?></label>
                        <input id="f-subject" type="text" name="subject" class="form-input" placeholder="<?= te('What can we help you with?') ?>"
                            style="padding: 12px 16px; border-radius: 12px;" required>
                    </div>

                    <div class="form-group" style="margin-bottom: 32px;">
                        <label for="f-message" class="form-label" style="font-weight: 600;"><?= te('Message') ?></label>
                        <textarea id="f-message" name="message" class="form-input"
                            style="padding: 16px; border-radius: 12px; min-height: 180px; resize: vertical;"
                            placeholder="<?= te('Describe your issue or question in detail...') ?>" required></textarea>
                    </div>

                    <button type="submit" class="btn btn-primary"
                        style="width: 100%; padding: 16px; border-radius: 50px; font-weight: 700; font-size: 16px; box-shadow: 0 10px 20px var(--accent-soft);">
                        <?= te('Send ticket') ?>
                    </button>
                </form>
            </div>
        </div>
    <?php endif; ?>
</div>
<?php $content = ob_get_clean(); ?>
<?php require __DIR__ . '/../layout.php'; ?>