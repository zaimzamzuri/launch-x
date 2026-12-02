<?php ob_start(); ?>
<div class="page" style="max-width: 720px;">
    <div style="margin-bottom: 24px;">
        <h1 class="page-title">File manager and SQLite explorer are turned off</h1>
        <p class="page-desc">They can change any file or database of this site, which is the same as running any code on the server. So they stay off unless whoever runs the server turns them on.</p>
    </div>

    <div class="card">
        <div class="card-body" style="padding: 24px;">
            <p style="margin-top: 0;">To turn them on, add this line to <code>config.php</code> on the server:</p>
            <pre style="background: var(--surface-2); border: 1px solid var(--border); border-radius: 8px; padding: 12px 14px; overflow-x: auto;"><code>define('ADMIN_FILE_TOOLS', true);</code></pre>
            <p style="margin-bottom: 0;">Admins are then asked for their password again before using them. Turn them off again when you're done: on a live site, changing files over SSH or SFTP is safer.</p>
        </div>
    </div>
</div>
<?php $content = ob_get_clean(); ?>
<?php require __DIR__ . '/../layout.php'; ?>
