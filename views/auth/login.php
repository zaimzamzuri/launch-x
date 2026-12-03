<?php ob_start(); $tabTitle = t('Sign in'); ?>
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
        overflow: hidden;
    }

    .auth-card::after {
        content: '';
        position: absolute;
        top: -100px;
        right: -100px;
        width: 250px;
        height: 250px;
        background: var(--accent-fill);
        filter: blur(80px);
        opacity: 0.15;
        z-index: 0;
        pointer-events: none;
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
        z-index: 1;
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

    .auth-alert-success {
        background: rgba(16, 185, 129, 0.08);
        color: var(--success);
        border: 1px solid rgba(16, 185, 129, 0.2);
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

    .checkbox-wrap {
        display: flex;
        align-items: center;
        gap: 10px;
        cursor: pointer;
        font-size: 14px;
        color: var(--text-2);
        font-weight: 500;
        user-select: none;
    }

    .checkbox-wrap input {
        width: 18px;
        height: 18px;
        border-radius: 6px;
        border: 2px solid var(--input-border);
        appearance: none;
        cursor: pointer;
        position: relative;
        background: var(--surface-2);
        transition: all 0.2s;
    }

    .checkbox-wrap input:checked {
        background: var(--accent-fill);
        border-color: var(--accent-fill);
    }

    .checkbox-wrap input:focus-visible {
        outline: 2px solid var(--accent-ink);
        outline-offset: 2px;
    }

    .pk-login { position: relative; z-index: 1; }
    .pk-divider { display: flex; align-items: center; gap: 14px; margin: 24px 0 20px; color: var(--text-2); font-size: 13px; font-weight: 600; text-transform: uppercase; letter-spacing: .06em; }
    .pk-divider::before, .pk-divider::after { content: ''; flex: 1; height: 1px; background: var(--border); }
    .pk-btn {
        display: flex; align-items: center; justify-content: center; gap: 10px;
        width: 100%; min-height: 50px; padding: 12px 16px; border-radius: 14px;
        border: 2px solid var(--input-border); background: var(--surface); color: var(--text);
        font: inherit; font-size: 15px; font-weight: 600; cursor: pointer; transition: border-color .2s, background .2s;
    }
    .pk-btn:hover { border-color: var(--accent-ink); background: var(--surface-2); }
    .pk-btn:focus-visible { outline: 2px solid var(--accent-ink); outline-offset: 2px; }
    .pk-btn:disabled { opacity: .65; cursor: progress; }
    .pk-btn i { color: var(--accent-ink); font-size: 18px; }
    .pk-hint { margin: 10px 0 0; text-align: center; font-size: 13px; color: var(--text-2); }
    .auth-card [hidden] { display: none !important; }

    .checkbox-wrap input:checked::after {
        content: '';
        position: absolute;
        width: 5px;
        height: 10px;
        border: solid white;
        border-width: 0 2px 2px 0;
        transform: rotate(45deg);
        top: 1px;
        left: 5px;
    }
</style>

<div class="auth-container">
    <div class="auth-card">
        <div style="text-align: center;">
            <div class="auth-icon">
                <i class="fa-solid fa-fingerprint" style="color: white; font-size: 28px;"></i>
            </div>
            <h1 class="auth-title"><?= te('Welcome back') ?></h1>
            <p class="auth-desc"><?= te('Enter your credentials to access your account.') ?></p>
        </div>

        <?php if (!empty($error)): ?>
            <div class="auth-alert auth-alert-error" role="alert">
                <i class="fa-solid fa-circle-exclamation" style="font-size: 20px;"></i>
                <div>
                    <?= htmlspecialchars($error) ?>
                    <?php if (!empty($verifyEmail)): ?>
                        <a href="<?= htmlspecialchars(url('verify-notice?email=' . urlencode($verifyEmail))) ?>"
                            style="color:inherit;text-decoration:underline;font-weight:700;"><?= te('Verify now') ?></a>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>

        <?php if (!empty($success)): ?>
            <div class="auth-alert auth-alert-success" role="status">
                <i class="fa-solid fa-circle-check" style="font-size: 20px;"></i>
                <div><?= htmlspecialchars($success) ?></div>
            </div>
        <?php endif; ?>

        <?php $passkeys = Passkeys::available(); ?>
        <?php if ($passkeys): ?>
            <div id="pk-login-error" class="auth-alert auth-alert-error" data-class="auth-alert auth-alert-error" role="alert" hidden>
                <i class="fa-solid fa-circle-exclamation" style="font-size: 20px;" aria-hidden="true"></i>
                <div data-text></div>
            </div>
        <?php endif; ?>

        <?php require __DIR__ . '/_social.php'; ?>

        <form method="POST" class="auth-form">
            <?php csrf_field(); ?>

            <div class="auth-input-wrapper">
                <input aria-label="<?= te('Email address') ?>" name="email" type="email" class="auth-input" placeholder="<?= te('Email address') ?>" autocomplete="username webauthn"
                    value="<?= htmlspecialchars((string) ($_POST['email'] ?? '')) ?>" required>
                <i class="fa-solid fa-envelope"></i>
            </div>

            <div class="auth-input-wrapper">
                <input aria-label="<?= te('Password') ?>" name="password" type="password" class="auth-input" placeholder="<?= te('Password') ?>"
                    autocomplete="current-password" required>
                <i class="fa-solid fa-lock"></i>
            </div>

            <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:24px;">
                <label class="checkbox-wrap">
                    <input type="checkbox" name="remember">
                    <span><?= te('Remember me') ?></span>
                </label>
                <a href="<?= url('forgot-password') ?>" class="auth-link" style="font-size:14px; display:inline-flex; align-items:center; min-height:32px;"><?= te('Forgot password?') ?></a>
            </div>

            <?php if (turnstile_enabled()): ?>
                <div class="cf-turnstile" data-sitekey="<?= htmlspecialchars(setting('turnstile_site_key')) ?>" data-theme="auto"
                    style="margin-bottom: 20px; display: flex; justify-content: center;"></div>
                <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
            <?php endif; ?>

            <button type="submit" class="auth-btn"><?= te('Sign in to your account') ?></button>
        </form>

        <?php if ($passkeys): ?>
            <!-- Shown by assets/passkeys.js when the browser can use passkeys -->
            <div id="pk-login" class="pk-login" hidden
                data-options="<?= htmlspecialchars(url('login/passkey/options')) ?>"
                data-login="<?= htmlspecialchars(url('login/passkey')) ?>"
                data-msgs="<?= js(['failed' => t("Signing in with a passkey didn't work. Please try again, or use your password."), 'cancelled' => t('No passkey was picked. Try again, or sign in with your password.')]) ?>">
                <div class="pk-divider"><span><?= te('or') ?></span></div>
                <button type="button" class="pk-btn"><i class="fa-solid fa-fingerprint" aria-hidden="true"></i> <?= te('Sign in with a passkey') ?></button>
                <p class="pk-hint"><?= te('Use your face, fingerprint or device PIN. No password needed.') ?></p>
            </div>
            <script src="<?= htmlspecialchars(url('assets/passkeys.js')) ?>?v=<?= (int) @filemtime(ROOT_PATH . '/public/assets/passkeys.js') ?>" defer></script>
        <?php endif; ?>

        <div class="auth-footer">
            <?= te("Don't have an account?") ?>
            <a href="<?= url('register' . (!empty($_GET['i']) ? '?i=' . urlencode($_GET['i']) : '')) ?>"
                class="auth-link"><?= te('Create one') ?></a>
        </div>
    </div>
</div>

<?php $content = ob_get_clean(); ?>
<?php require __DIR__ . '/../layout.php'; ?>