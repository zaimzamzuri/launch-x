<?php ob_start(); ?>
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
        text-align: center;
    }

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
        background: #ef4444;
        /* Error red */
        filter: blur(80px);
        opacity: 0.15;
    }

    .auth-icon {
        width: 64px;
        height: 64px;
        border-radius: 20px;
        background: linear-gradient(135deg, #ef4444, #dc2626);
        /* Error red gradient */
        display: inline-flex;
        align-items: center;
        justify-content: center;
        margin-bottom: 24px;
        box-shadow: 0 12px 24px rgba(239, 68, 68, 0.2);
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

    .auth-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
        width: 100%;
        padding: 16px;
        border-radius: 14px;
        font-size: 16px;
        font-weight: 700;
        background: var(--surface-2);
        color: var(--text);
        border: 1px solid var(--border);
        text-decoration: none;
        cursor: pointer;
        transition: all 0.2s;
        position: relative;
        z-index: 1;
    }

    .auth-btn:hover {
        background: var(--border);
        transform: translateY(-2px);
    }
</style>

<div class="auth-container">
    <div class="auth-card">
        <div class="auth-card-glow"></div>
        <div style="position: relative; z-index: 1;">
            <div class="auth-icon">
                <i class="fa-solid fa-robot" style="color: white; font-size: 26px;"></i>
            </div>
            <h1 class="auth-title"><?= te('Action blocked') ?></h1>
            <p class="auth-desc"><?= te('Our systems have detected suspicious activity and blocked this registration attempt to protect our community.') ?></p>

            <a href="<?= url('register') ?>" class="auth-btn">
                <i class="fa-solid fa-arrow-left"></i>
                <?= te('Go back and try again') ?>
            </a>
        </div>
    </div>
</div>

<?php $content = ob_get_clean(); ?>
<?php require __DIR__ . '/../layout.php'; ?>