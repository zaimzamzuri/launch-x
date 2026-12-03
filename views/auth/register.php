<?php ob_start(); $tabTitle = t('Create an account'); ?>
<style>
    .auth-container {
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        min-height: calc(100vh - 160px);
        padding: 40px 20px;
    }

    .auth-card {
        width: 100%;
        max-width: 460px;
        background: var(--surface);
        border: 1px solid var(--border);
        border-radius: 24px;
        box-shadow: 0 24px 48px -12px rgba(0, 0, 0, 0.15);
        padding: 48px 40px;
        position: relative;
        overflow: visible !important;
        /* Ensure absolute children aren't clipped */
    }

    /* Container for clipped glow */
    .auth-card-glow {
        position: absolute;
        inset: 0;
        border-radius: 24px;
        overflow: hidden;
        pointer-events: none;
        z-index: 0;
    }

    .auth-card-glow::after {
        content: '';
        position: absolute;
        top: -100px;
        right: -100px;
        width: 250px;
        height: 250px;
        background: var(--accent-fill);
        filter: blur(80px);
        opacity: 0.15;
    }

    .auth-icon {
        width: 64px;
        height: 64px;
        border-radius: 20px;
        background: linear-gradient(135deg, var(--accent-fill), var(--accent-hover));
        display: inline-flex;
        align-items: center;
        justify-content: center;
        margin-bottom: 24px;
        box-shadow: 0 12px 24px var(--accent-soft);
        position: relative;
        z-index: 1;
    }

    .auth-title {
        font-size: 32px;
        font-weight: 800;
        color: var(--text);
        margin-bottom: 8px;
        letter-spacing: -0.03em;
        position: relative;
        z-index: 1;
    }

    .auth-desc {
        font-size: 16px;
        color: var(--text-2);
        margin-bottom: 36px;
        position: relative;
        z-index: 1;
    }

    .auth-form {
        position: relative;
        z-index: 5;
        overflow: visible !important;
    }

    .auth-input-wrapper {
        position: relative;
        margin-bottom: 20px;
    }

    .auth-input-wrapper i.fa-solid {
        position: absolute;
        left: 20px;
        top: 50%;
        transform: translateY(-50%);
        color: var(--text-3);
        font-size: 16px;
        transition: color 0.3s, transform 0.3s;
    }

    .auth-input {
        width: 100%;
        padding: 16px 20px 16px 52px;
        border-radius: 14px;
        border: 2px solid var(--input-border);
        background: var(--surface-2);
        color: var(--text);
        font-size: 15px;
        font-weight: 500;
        transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
    }

    .auth-input::placeholder {
        color: var(--text-3);
        font-weight: 400;
    }

    .auth-input:focus {
        border-color: var(--accent-ink);
        background: var(--surface);
        box-shadow: 0 0 0 4px var(--accent-soft);
        outline: none;
    }

    .auth-input:focus+i.fa-solid {
        color: var(--accent-ink);
        transform: translateY(-50%) scale(1.1);
    }

    .auth-btn {
        width: 100%;
        padding: 16px;
        border-radius: 14px;
        font-size: 16px;
        font-weight: 700;
        margin-top: 12px;
        background: linear-gradient(135deg, var(--accent-fill), var(--accent-hover));
        border: none;
        color: white;
        cursor: pointer;
        transition: all 0.2s;
        box-shadow: 0 8px 20px var(--accent-soft);
    }

    .auth-btn:hover {
        transform: translateY(-2px);
        box-shadow: 0 12px 24px var(--accent-soft);
    }

    .auth-btn:active {
        transform: translateY(1px);
        box-shadow: 0 4px 10px var(--accent-soft);
    }

    .auth-alert {
        border-radius: 14px;
        padding: 16px 20px;
        margin-bottom: 24px;
        font-size: 14px;
        font-weight: 500;
        display: flex;
        align-items: center;
        gap: 12px;
        line-height: 1.5;
        position: relative;
        z-index: 1;
    }

    .auth-alert-error {
        background: rgba(239, 68, 68, 0.08);
        color: var(--error);
        border: 1px solid rgba(239, 68, 68, 0.2);
    }

    .auth-link {
        color: var(--accent-ink);
        font-weight: 600;
        text-decoration: none;
        transition: opacity 0.2s;
    }

    .auth-link:hover {
        opacity: 0.8;
    }

    .auth-footer {
        text-align: center;
        margin-top: 32px;
        font-size: 15px;
        color: var(--text-2);
        position: relative;
        z-index: 1;
    }
</style>

<div class="auth-container">
    <div class="auth-card">
        <div class="auth-card-glow"></div>
        <div style="text-align: center; position: relative; z-index: 1;">
            <div class="auth-icon">
                <i class="fa-solid fa-user-plus" style="color: white; font-size: 26px;"></i>
            </div>
            <h1 class="auth-title"><?= te('Create account') ?></h1>
            <p class="auth-desc"><?= te('Get started with your free account today.') ?></p>
        </div>

        <?php if (!empty($error)): ?>
            <div class="auth-alert auth-alert-error" role="alert">
                <i class="fa-solid fa-circle-exclamation" style="font-size: 20px;"></i>
                <div><?= htmlspecialchars($error) ?></div>
            </div>
        <?php endif; ?>

        <?php $socialRegion = $_SESSION['reg_region'] ?? null; require __DIR__ . '/_social.php'; ?>

        <form method="POST" class="auth-form">
            <?php csrf_field(); ?>
            <input type="hidden" name="affiliate_tag" value="<?= htmlspecialchars($_GET['i'] ?? $_COOKIE['aff_tag'] ?? '') ?>">

            <!-- Honeypot Field (Invisible to real users) -->
            <input type="text" name="website_url" tabindex="-1" autocomplete="off" aria-hidden="true"
                style="position: absolute; left: -9999px; top: -9999px;">

            <div class="auth-input-wrapper">
                <input aria-label="<?= te('Full name') ?>" name="name" type="text" class="auth-input" placeholder="<?= te('Full name') ?>" autocomplete="name" maxlength="100"
                    value="<?= htmlspecialchars((string) ($_POST['name'] ?? '')) ?>" required>
                <i class="fa-solid fa-user"></i>
            </div>

            <div class="auth-input-wrapper">
                <input aria-label="<?= te('Email address') ?>" name="email" type="email" class="auth-input" placeholder="<?= te('Email address') ?>" autocomplete="email"
                    maxlength="100" value="<?= htmlspecialchars((string) ($_POST['email'] ?? '')) ?>" required>
                <i class="fa-solid fa-envelope"></i>
            </div>

            <?php $signupPhone = setting('signup_phone', 'optional'); ?>
            <?php if ($signupPhone !== 'off'): ?>
                <div style="margin-bottom: 20px;">
                    <?php
                    $phoneName = 'phone_number';
                    $phoneValue = '';
                    $phoneRequired = $signupPhone === 'required';
                    $phoneClass = 'auth-input';
                    $phoneStyle = 'padding-left: 18px;';
                    require __DIR__ . '/../partials/phone.php';
                    ?>
                </div>
            <?php endif; ?>

            <div class="auth-input-wrapper">
                <input aria-label="<?= te('Password (at least 8 characters)') ?>" name="password" type="password" class="auth-input" placeholder="<?= te('Password (at least 8 characters)') ?>"
                    autocomplete="new-password" required>
                <i class="fa-solid fa-lock"></i>
            </div>

            <?php $newsBox = Broadcasts::signupBox(); ?>
            <?php if ($newsBox !== 'off'): ?>
                <label style="display: flex; gap: 10px; align-items: flex-start; margin: 0 0 20px; font-size: 14px; line-height: 1.45; color: var(--text-2); cursor: pointer; text-align: left;">
                    <input type="checkbox" name="news" value="1" <?= $newsBox === 'ticked' ? 'checked' : '' ?> style="margin-top: 2px; width: 17px; height: 17px; accent-color: var(--accent-fill); flex-shrink: 0;">
                    <span><?= te('Email me news and offers. Unsubscribe any time.') ?></span>
                </label>
            <?php endif; ?>

            <?php if (turnstile_enabled()): ?>
                <div class="cf-turnstile" data-sitekey="<?= htmlspecialchars(setting('turnstile_site_key')) ?>" data-theme="auto"
                    style="margin-bottom: 20px; display: flex; justify-content: center;"></div>
                <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
            <?php endif; ?>

            <button type="submit" class="auth-btn"><?= te('Create your account') ?></button>
        </form>

        <div class="auth-footer">
            <?= te('Already have an account?') ?>
            <a href="<?= url('login') ?>" class="auth-link"><?= te('Sign in here') ?></a>
        </div>
    </div>
</div>

<?php $content = ob_get_clean(); ?>
<?php require __DIR__ . '/../layout.php'; ?>