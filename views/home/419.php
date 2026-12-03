<?php ob_start(); ?>
<div class="error-wrapper">
    <div class="error-background">
        <div class="blob blob-1"></div>
        <div class="blob blob-2"></div>
    </div>

    <div class="error-card">
        <div class="error-code" aria-hidden="true">419</div>
        <h1 class="error-title"><?= te('This page has expired') ?></h1>
        <p class="error-text"><?= te('For your security, forms stop working after a while. Reload the page and try again.') ?></p>
        <div class="actions">
            <button type="button" onclick="location.reload()" class="btn-premium">
                <i class="fas fa-rotate-right" aria-hidden="true"></i>
                <?= te('Reload the page') ?>
            </button>
            <a href="<?= url('') ?>" class="btn-outline">
                <i class="fas fa-house" aria-hidden="true"></i>
                <?= te('Home page') ?>
            </a>
        </div>
    </div>
</div>

<style>
    .error-wrapper {
        min-height: 80vh;
        width: 100%;
        display: flex;
        align-items: center;
        justify-content: center;
        position: relative;
        font-family: var(--font-sans);
    }

    .error-background {
        position: absolute;
        inset: 0;
        z-index: 0;
        pointer-events: none;
    }

    .blob {
        position: absolute;
        width: 300px;
        height: 300px;
        border-radius: 50%;
        filter: blur(80px);
        opacity: 0.1;
    }

    .blob-1 {
        top: 10%;
        left: 10%;
        background: #3b82f6;
    }

    .blob-2 {
        bottom: 10%;
        right: 10%;
        background: #2dd4bf;
    }

    .error-card {
        position: relative;
        z-index: 10;
        width: 100%;
        max-width: 500px;
        background: var(--surface);
        border: 1px solid var(--border);
        border-radius: 32px;
        padding: 60px 40px;
        text-align: center;
        box-shadow: 0 20px 40px rgba(0, 0, 0, 0.05);
    }

    .error-code {
        font-size: 120px;
        font-weight: 900;
        line-height: 1;
        margin-bottom: 20px;
        letter-spacing: -5px;
        color: var(--accent-ink);
    }

    .error-title {
        font-size: 32px;
        font-weight: 800;
        color: var(--text);
        margin-bottom: 20px;
        letter-spacing: -1px;
    }

    .error-title span {
        color: var(--info);
    }

    .error-text {
        font-size: 16px;
        color: var(--text-2);
        line-height: 1.6;
        margin-bottom: 40px;
    }

    .actions {
        display: flex;
        gap: 15px;
        justify-content: center;
        margin-bottom: 40px;
    }

    .btn-premium {
        color: #fff;
        padding: 12px 24px;
        border-radius: 14px;
        text-decoration: none;
        font-weight: 700;
        font-size: 14px;
        display: flex;
        align-items: center;
        gap: 10px;
        transition: all 0.2s;
    }

    .btn-premium:hover {
        transform: translateY(-2px);
        opacity: 0.9;
    }

    .btn-outline {
        background: transparent;
        border: 1px solid var(--border);
        color: var(--text);
        padding: 12px 24px;
        border-radius: 14px;
        cursor: pointer;
        font-weight: 600;
        font-size: 14px;
        display: flex;
        align-items: center;
        gap: 10px;
        transition: all 0.2s;
        text-decoration: none;
    }

    .btn-outline:hover {
        background: var(--surface-2);
        border-color: var(--text-3);
    }

    .card-footer {
        display: flex;
        align-items: center;
        gap: 15px;
        color: var(--text-3);
        font-size: 10px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.15em;
    }

    .footer-line {
        flex: 1;
        height: 1px;
        background: var(--border);
    }

    @media (max-width: 500px) {
        .actions {
            flex-direction: column;
        }

        .error-code {
            font-size: 80px;
        }
    }
</style>
<?php $content = ob_get_clean(); ?>
<?php require __DIR__ . '/../layout.php'; ?>
