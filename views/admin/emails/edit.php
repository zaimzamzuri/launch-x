<?php ob_start(); ?>

<div class="page">
    <div style="margin-bottom: 25px;">
        <a href="<?= url('admin/emails') ?>" style="display: inline-flex; align-items: center; gap: 8px; font-size: 14px; font-weight: 600; color: var(--text-3); margin-bottom: 12px; text-decoration: none;">
            <i class="fas fa-arrow-left" aria-hidden="true"></i> Back to email templates
        </a>
        <h1 class="page-title">Edit template: <?= htmlspecialchars(ucfirst(str_replace('_', ' ', $template['slug']))) ?></h1>
        <p class="page-desc">Change the subject and HTML of this email.</p>
        <?php if ($copyLangs): ?>
            <?php $langNow = $in !== '' ? $copyLangs[$in] : null; ?>
            <nav class="tpl-langs" aria-label="Language of this email">
                <a href="<?= url('admin/emails/edit/' . $template['id']) ?>" <?= $in === '' ? 'aria-current="page"' : '' ?>>
                    <b>Main</b><small>English, and every language without a copy</small>
                </a>
                <?php foreach ($copyLangs as $code => $l): ?>
                    <a href="<?= url('admin/emails/edit/' . $template['id'] . '?in=' . urlencode($code)) ?>" <?= $in === $code ? 'aria-current="page"' : '' ?>>
                        <b lang="<?= htmlspecialchars($code) ?>"><?= htmlspecialchars($l['name']) ?></b>
                        <small><?= in_array($code, $haveCopies, true) ? 'Has its own copy' : 'No copy yet' ?></small>
                    </a>
                <?php endforeach; ?>
            </nav>
            <style>
                .tpl-langs { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 16px; }
                .tpl-langs a { display: flex; flex-direction: column; gap: 2px; padding: 9px 14px; border-radius: 10px; border: 1px solid var(--border); background: var(--surface); color: var(--text); text-decoration: none; min-width: 0; }
                .tpl-langs a:hover { border-color: var(--accent-ink); }
                .tpl-langs a[aria-current] { border-color: var(--accent-ink); box-shadow: inset 0 0 0 1px var(--accent-ink); background: var(--accent-soft); }
                .tpl-langs b { font-size: 13px; }
                .tpl-langs small { font-size: 11.5px; color: var(--text-2); }
            </style>
            <?php if ($langNow): ?>
                <div style="margin-top: 14px; padding: 12px 16px; border-radius: 10px; border: 1px solid var(--border); background: var(--surface-2); font-size: 13px; color: var(--text-2); line-height: 1.55;">
                    <?php if ($copy): ?>
                        Members who use <?= htmlspecialchars($langNow['english']) ?> get this copy (last saved <?= htmlspecialchars(local_date($copy['updated_at'], 'j M Y, H:i')) ?>). The placeholders work the same.
                    <?php else: ?>
                        There's no <?= htmlspecialchars($langNow['english']) ?> copy yet, so members who use <?= htmlspecialchars($langNow['english']) ?> get the main email.
                        The fields below start from the main email: translate them and save to add the copy.
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>

    <?php if (isset($_SESSION['flash_success'])): ?>
        <div class="alert alert-success" style="margin-bottom: 20px;">
            <i class="fas fa-check-circle" style="margin-right: 8px;"></i>
            <?= htmlspecialchars((string) $_SESSION['flash_success']); unset($_SESSION['flash_success']); ?>
        </div>
    <?php endif; ?>

    <?php if (isset($_SESSION['flash_error'])): ?>
        <div class="alert alert-error" style="margin-bottom: 20px;">
            <i class="fas fa-exclamation-circle" style="margin-right: 8px;"></i>
            <?= htmlspecialchars((string) $_SESSION['flash_error']); unset($_SESSION['flash_error']); ?>
        </div>
    <?php endif; ?>

    <?php
    $isBillingTemplate = in_array($template['slug'], ['plan_expiry_warning', 'plan_expired']);
    $isBillingDisabled = setting('billing_enabled', '1') !== '1';
    $isVerifyTemplate = $template['slug'] === 'email_verification';
    $isVerifyDisabled = setting('disable_email_verify', '0') === '1';

    $disabledReason = null;
    if ($isBillingTemplate && $isBillingDisabled) {
        $disabledReason = 'This email is about billing, and billing is turned off in Settings, so it is not sent. You can still edit it.';
    } elseif ($isVerifyTemplate && $isVerifyDisabled) {
        $disabledReason = 'Email verification is turned off in Settings, so new users can sign in at once and this email is not sent. You can still edit it.';
    }

    if ($disabledReason):
    ?>
        <div style="background: var(--error-soft); border: 1px solid color-mix(in srgb, var(--error) 30%, var(--border)); padding: 16px 20px; border-radius: 12px; margin-bottom: 24px; display: flex; align-items: flex-start; gap: 12px;">
            <i class="fas fa-exclamation-triangle" style="color: var(--error); margin-top: 2px;" aria-hidden="true"></i>
            <div>
                <div style="font-weight: 700; color: var(--error); font-size: 14px; margin-bottom: 4px;">This email is not being sent</div>
                <div style="font-size: 13px; color: var(--text-2);"><?= htmlspecialchars($disabledReason) ?></div>
            </div>
        </div>
    <?php endif; ?>

    <style>
        .tpl-grid { display: grid; grid-template-columns: minmax(0, 3fr) minmax(0, 1fr); gap: 24px; }
        @media (max-width: 900px) { .tpl-grid { grid-template-columns: minmax(0, 1fr); } }
        #template-body:focus-visible { outline: 2px solid var(--accent-ink); outline-offset: -2px; box-shadow: none; }
        .tag-copy { background: none; border: none; color: var(--text-2); cursor: pointer; font-size: 13px; width: 28px; height: 28px; display: inline-flex; align-items: center; justify-content: center; border-radius: 6px; flex-shrink: 0; }
        .tag-copy:hover { background: var(--surface); color: var(--text); }
    </style>
    <div class="tpl-grid">
        <div>
            <?php
            $editSubject = $in !== '' ? ($copy['subject'] ?? $template['subject']) : $template['subject'];
            $editBody = $in !== '' ? ($copy['body'] ?? $template['body']) : $template['body'];
            ?>
            <form action="<?= url('admin/emails/update/' . $template['id']) ?>" method="POST">
                <?php csrf_field(); ?>
                <?php if ($in !== ''): ?><input type="hidden" name="locale" value="<?= htmlspecialchars($in) ?>"><?php endif; ?>
                <div class="card" style="margin-bottom: 24px;">
                    <div class="card-body">
                        <div class="form-group">
                            <label class="form-label" for="tpl_subject">Subject</label>
                            <input type="text" name="subject" id="tpl_subject" class="form-input" value="<?= htmlspecialchars($editSubject) ?>" required>
                        </div>
                    </div>
                </div>

                <div class="card" style="margin-bottom: 24px;">
                    <div class="card-header" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; padding: 10px 20px;">
                        <label class="card-title" for="template-body" style="font-size: 14px;">Email body (HTML)</label>
                        <div style="display: flex; background: var(--surface-2); padding: 3px; border-radius: 8px; border: 1px solid var(--border);">
                            <button type="button" onclick="setView('edit')" id="btn-edit" class="btn-tab active" aria-pressed="true" style="padding: 6px 12px; font-size: 12px; border-radius: 6px; cursor: pointer; border: none; font-weight: 600;">
                                <i class="fas fa-code" style="margin-right: 5px;" aria-hidden="true"></i> Edit HTML
                            </button>
                            <button type="button" onclick="setView('preview')" id="btn-preview" class="btn-tab" aria-pressed="false" style="padding: 6px 12px; font-size: 12px; border-radius: 6px; cursor: pointer; border: none; font-weight: 600;">
                                <i class="fas fa-eye" style="margin-right: 5px;" aria-hidden="true"></i> Preview
                            </button>
                        </div>
                    </div>
                    <div class="card-body" style="padding: 0;">
                        <div id="editor-container">
                            <textarea name="body" id="template-body" class="form-input" style="height: 500px; font-family: monospace; font-size: 13px; line-height: 1.5; padding: 15px; border: none; border-radius: 0; width: 100%; display: block;" required><?= htmlspecialchars($editBody) ?></textarea>
                        </div>
                        <div id="preview-container" style="display: none; height: 500px; background: #f3f4f6;">
                            <iframe id="preview-iframe" title="Email preview" style="width: 100%; height: 100%; border: none; background: white;"></iframe>
                        </div>
                    </div>
                    <div class="card-footer" style="padding: 20px; border-top: 1px solid var(--border); display: flex; flex-wrap: wrap; gap: 10px; align-items: center;">
                        <button type="submit" class="btn btn-primary" style="padding: 10px 24px; font-weight: 700;">
                            <i class="fas fa-save" style="margin-right: 8px;" aria-hidden="true"></i> <?= $in !== '' && !$copy ? 'Save the ' . htmlspecialchars($copyLangs[$in]['english']) . ' copy' : 'Save changes' ?>
                        </button>
                        <?php if ($in !== '' && $copy): ?>
                            <button type="submit" form="tplRemoveCopy" class="btn btn-ghost" style="font-weight: 600;">Remove this copy</button>
                        <?php endif; ?>
                    </div>
                </div>

                <?php if ($in !== '' && $copy): ?>
                </form>
                <form id="tplRemoveCopy" action="<?= url('admin/emails/update/' . $template['id']) ?>" method="POST"
                    onsubmit="return confirm(<?= js('Remove the ' . $copyLangs[$in]['english'] . ' copy? Members who use ' . $copyLangs[$in]['english'] . ' will get the main email.') ?>)">
                    <?php csrf_field(); ?>
                    <input type="hidden" name="locale" value="<?= htmlspecialchars($in) ?>">
                    <input type="hidden" name="remove" value="1">
                <?php endif; ?>
                <style>
                    .btn-tab { background: transparent; color: var(--text-2); transition: all 0.15s; }
                    .btn-tab.active { background: var(--surface); color: var(--accent-ink); box-shadow: 0 2px 4px rgba(0,0,0,0.05); }
                </style>
            </form>

            <div class="card" style="margin-top: 24px;">
                <div class="card-header">
                    <h2 class="card-title" style="font-size: 15px; margin: 0;">
                        <i class="fas fa-paper-plane" style="margin-right: 8px; color: var(--accent-ink);" aria-hidden="true"></i> Send a test email
                    </h2>
                </div>
                <div class="card-body">
                    <p style="font-size: 12px; color: var(--text-2); margin-bottom: 15px;">Sends this email<?= $in !== '' ? ' in ' . htmlspecialchars($copyLangs[$in]['english']) : '' ?> with sample data in the placeholders<?= $in !== '' ? ' (save first: it sends the saved copy)' : '' ?>.</p>
                    <form action="<?= url('admin/emails/test/' . $template['id']) ?>" method="POST" style="display: flex; gap: 10px; margin-bottom: 8px; flex-wrap: wrap;">
                        <?php csrf_field(); ?>
                        <?php if ($in !== ''): ?><input type="hidden" name="locale" value="<?= htmlspecialchars($in) ?>"><?php endif; ?>
                        <input type="email" name="test_email" class="form-input" style="flex: 1; min-width: 200px;" placeholder="recipient@example.com" aria-label="Send the test to" required>
                        <button type="submit" class="btn btn-ghost" style="white-space: nowrap; font-weight: 600;">
                            Send test
                        </button>
                    </form>
                    <?php if (empty(setting('mail_host')) || empty(setting('mail_username'))): ?>
                        <div style="font-size: 11px; color: var(--warning); display: flex; align-items: center; gap: 5px; margin-top: 5px;">
                            <i class="fas fa-exclamation-triangle" aria-hidden="true"></i>
                            <span>Email sending isn't set up yet. <a href="<?= url('admin/settings?section=email') ?>" style="color: var(--warning); text-decoration: underline; font-weight: 600;">Set up SMTP first</a></span>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div>
            <div class="card" style="position: sticky; top: 20px;">
                <div class="card-header">
                    <h2 class="card-title" style="font-size: 14px; margin: 0;">Placeholders</h2>
                </div>
                <div class="card-body">
                    <p style="font-size: 12px; color: var(--text-2); margin-bottom: 15px;">Use these in the subject or body. Each is replaced with real data when the email is sent.</p>
                    <div style="display: flex; flex-direction: column; gap: 8px;">
                        <?php 
                        $tags = explode(',', $template['placeholders']);
                        foreach ($tags as $tag): 
                            $tag = trim($tag);
                        ?>
                            <div style="display: flex; align-items: center; justify-content: space-between; background: var(--surface-2); padding: 8px 12px; border-radius: 8px; border: 1px solid var(--border);">
                                <code style="font-weight: 700; color: var(--accent-ink); font-size: 12px; overflow-wrap: anywhere;">{{<?= htmlspecialchars($tag) ?>}}</code>
                                <button type="button" class="tag-copy" data-tag="{{<?= htmlspecialchars($tag) ?>}}" onclick="copyTag(this)" aria-label="Copy {{<?= htmlspecialchars($tag) ?>}}"><i class="fas fa-copy" aria-hidden="true"></i></button>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
function setView(mode) {
    const editBtn = document.getElementById('btn-edit');
    const previewBtn = document.getElementById('btn-preview');
    const editContainer = document.getElementById('editor-container');
    const previewContainer = document.getElementById('preview-container');
    const iframe = document.getElementById('preview-iframe');
    const textarea = document.getElementById('template-body');

    editBtn.setAttribute('aria-pressed', mode === 'preview' ? 'false' : 'true');
    previewBtn.setAttribute('aria-pressed', mode === 'preview' ? 'true' : 'false');
    if (mode === 'preview') {
        editBtn.classList.remove('active');
        previewBtn.classList.add('active');
        editContainer.style.display = 'none';
        previewContainer.style.display = 'block';

        // Update iframe content
        let content = textarea.value;
        
        // Simple placeholder replacements for preview
        const appName = <?= json_encode(htmlspecialchars(setting('app_name', 'LaunchX'))) ?>;
        content = content.replace(/{{app_name}}/g, appName);
        content = content.replace(/{{name}}/g, "John Doe");
        content = content.replace(/{{verify_url}}/g, "#");
        content = content.replace(/{{reset_url}}/g, "#");
        content = content.replace(/{{plan_name}}/g, "Pro Plan");
        content = content.replace(/{{billing_url}}/g, "#");
        content = content.replace(/{{date}}/g, new Date().getFullYear());

        const doc = iframe.contentWindow.document;
        doc.open();
        doc.write(content);
        doc.close();
    } else {
        editBtn.classList.add('active');
        previewBtn.classList.remove('active');
        editContainer.style.display = 'block';
        previewContainer.style.display = 'none';
    }
}

function copyTag(btn) {
    const tag = btn.dataset.tag;
    navigator.clipboard.writeText(tag).then(() => {
        const icon = btn.querySelector('i');
        const label = btn.getAttribute('aria-label');
        icon.className = 'fas fa-check';
        icon.style.color = 'var(--success)';
        btn.setAttribute('aria-label', 'Copied');
        setTimeout(() => {
            icon.className = 'fas fa-copy';
            icon.style.color = '';
            btn.setAttribute('aria-label', label);
        }, 1500);
    });
}
</script>

<?php $content = ob_get_clean(); ?>
<?php require __DIR__ . '/../../layout.php'; ?>
