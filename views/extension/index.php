<?php ob_start(); ?>
<div class="page">
    <div class="page-header">
        <h1 class="page-title"><?= htmlspecialchars($extName) ?></h1>
        <div class="page-desc">Install the browser extension and sign in with your account.</div>
    </div>

    <?php if (!$hasAccess): ?>
        <div class="card" style="max-width: 560px; text-align: center; border-color: #fca5a5; background: rgba(239, 68, 68, 0.05);">
            <div class="card-body" style="padding: 32px;">
                <div style="font-size: 40px; color: var(--error); margin-bottom: 16px;">
                    <i class="fas fa-lock"></i>
                </div>
                <h3 style="margin-bottom: 8px; font-size: 18px; font-weight: 700;">Subscription required</h3>
                <p style="color: var(--text-2); font-size: 13px; margin-bottom: 24px;">
                    An active subscription is required to download and use the extension.
                </p>
                <a href="<?= url('subscription') ?>" class="btn btn-primary" style="width: 100%; justify-content: center;">
                    View plans
                </a>
            </div>
        </div>
    <?php else: ?>
        <div class="grid grid-2" style="align-items: start; gap: 16px;">
            <!-- Status + download -->
            <div class="card">
                <div class="card-header">
                    <div class="card-title">
                        <i class="fas fa-circle-check" style="margin-right: 8px; color: var(--success);"></i>
                        Access active
                    </div>
                </div>
                <div class="card-body">
                    <p style="margin: 0 0 16px 0; font-size: 13px; color: var(--text-2);">
                        <?php if (!empty($expiresAt)): ?>
                            <strong><?= (int) $daysLeft ?> day<?= (int) $daysLeft === 1 ? '' : 's' ?> left</strong>
                            until <?= htmlspecialchars(date('d M Y', strtotime($expiresAt))) ?>.
                        <?php else: ?>
                            <strong>Full access.</strong>
                        <?php endif; ?>
                    </p>

                    <a href="<?= url('extension/download') ?>" class="btn btn-primary"
                        style="width: 100%; justify-content: center;">
                        <i class="fas fa-download"></i> Download extension
                    </a>
                    <div style="text-align: center; margin-top: 10px;">
                        <span class="badge" style="background: var(--surface-2); color: var(--text-3); font-size: 10px;">
                            v<?= htmlspecialchars($version) ?>
                        </span>
                    </div>

                    <p style="margin: 20px 0 0 0; font-size: 11px; color: var(--text-3); line-height: 1.6;">
                        <i class="fas fa-circle-info"></i> The extension only runs while your browser is open.
                    </p>
                </div>
            </div>

            <!-- Install & sign in -->
            <div class="card">
                <div class="card-header">
                    <div class="card-title">
                        <i class="fas fa-book-open" style="margin-right: 8px; color: var(--accent-ink);"></i>
                        How to install &amp; sign in
                    </div>
                </div>
                <div class="card-body">
                    <ol style="margin: 0; padding-left: 18px; font-size: 13px; color: var(--text-2); line-height: 1.9;">
                        <li>Download the ZIP and unzip it to a permanent folder.</li>
                        <li>Open <code style="background: var(--surface-2); padding: 1px 6px; border-radius: 4px;">chrome://extensions</code> and turn on <strong>Developer mode</strong>.</li>
                        <li>Click <strong>Load unpacked</strong> and select the unzipped folder.</li>
                        <li>Open the extension's <strong>side panel</strong>.</li>
                        <li>Sign in with your <?= htmlspecialchars(setting('app_name', 'App')) ?> email &amp; password — no key needed.</li>
                    </ol>
                </div>
            </div>
        </div>
    <?php endif; ?>
</div>
<?php $content = ob_get_clean(); ?>
<?php require __DIR__ . '/../layout.php'; ?>
