<?php ob_start(); 
if (!function_exists('format_duration')) {
    function format_duration($seconds) {
        if ($seconds <= 0) return '0m';
        $d = floor($seconds / 86400);
        $h = floor(($seconds % 86400) / 3600);
        $m = ceil(($seconds % 3600) / 60);
        
        if ($m == 60) { $m = 0; $h++; }
        if ($h == 24) { $h = 0; $d++; }

        $parts = [];
        if ($d > 0) $parts[] = $d . 'd';
        if ($h > 0) $parts[] = $h . 'h';
        if ($m > 0 || empty($parts)) $parts[] = $m . 'm';
        return implode(' ', $parts);
    }
}
?>
<style>
    .backups-header {
        display: flex;
        justify-content: space-between;
        align-items: flex-end;
        flex-wrap: wrap;
        gap: 16px;
        margin-bottom: 32px;
    }

    @media (max-width: 768px) {
        .backups-header {
            flex-direction: column;
            align-items: stretch;
        }

        .backups-header .btn {
            width: 100%;
            justify-content: center;
        }

        .settings-grid, .status-grid {
            grid-template-columns: 1fr !important;
        }
        
        .hide-mobile {
            display: none;
        }
    }

    .form-hint {
        font-size: 12px;
        color: var(--text-2);
        line-height: 1.5;
    }

    .bk-table th {
        padding: 12px 20px;
        text-align: left;
        font-size: 11px;
        color: var(--text-3);
        text-transform: uppercase;
        background: var(--surface-2);
    }

    .bk-table td {
        padding: 14px 20px;
        font-size: 13px;
        color: var(--text-2);
        vertical-align: middle;
    }

    .bk-table .bk-name {
        font-weight: 600;
        color: var(--text);
        font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
        overflow-wrap: anywhere;
    }

    .bk-table .bk-when {
        white-space: nowrap;
    }

    .bk-actions {
        display: flex;
        gap: 8px;
        justify-content: flex-end;
    }

    .bk-btn {
        padding: 6px 12px;
        font-size: 12px;
        line-height: 1.2;
        min-height: 32px;
        white-space: nowrap;
        gap: 6px;
    }

    .bk-btn-delete {
        color: var(--error);
        border-color: color-mix(in srgb, var(--error) 35%, var(--border));
    }

    .bk-empty-icon {
        display: block;
        margin: 0 auto 10px;
        font-size: 32px;
        opacity: 0.35;
    }

    /* Phones: one card per backup, with its buttons in view */
    @media (max-width: 640px) {
        .bk-table thead {
            display: none;
        }

        .bk-table, .bk-table tbody, .bk-table tr {
            display: block;
        }

        .bk-table tr {
            padding: 14px 16px;
            border-bottom: 1px solid var(--border);
        }

        .bk-table td {
            display: inline;
            padding: 0;
            border: 0;
        }

        .bk-table td.bk-name {
            display: block;
            margin-bottom: 4px;
        }

        .bk-table td.bk-size::after {
            content: " · ";
        }

        .bk-table td.bk-act {
            display: block;
            margin-top: 10px;
        }

        .bk-table td[colspan] {
            display: block;
            padding: 24px 0;
        }

        .bk-actions {
            justify-content: flex-start;
        }
    }

    .bk-off { display: grid; gap: 20px; }
    .bk-row { max-width: 320px; }
    .bk-set { border: 1px solid var(--border); border-radius: 12px; padding: 16px 18px 18px; margin: 0; min-width: 0; }
    .bk-set legend { padding: 0 6px; font-size: 13px; font-weight: 700; color: var(--text); }
    .bk-set > .form-hint { margin-top: 12px; }
    .bk-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 16px; }
    .bk-grid > div { min-width: 0; }
    .bk-grid .form-hint { margin-top: 4px; }
    .bk-wide { grid-column: 1 / -1; }
    .bk-mono { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size: 12.5px; }
    .bk-saved { display: inline-block; margin-left: 6px; padding: 1px 7px; border-radius: 99px; font-size: 11px; font-weight: 700; color: var(--success-ink, var(--text)); background: color-mix(in srgb, var(--success) 14%, transparent); border: 1px solid color-mix(in srgb, var(--success) 35%, transparent); }
    .bk-forget { display: inline-flex; gap: 6px; align-items: center; margin-top: 6px; font-size: 12.5px; color: var(--text-2); cursor: pointer; }
    .bk-btns { display: flex; gap: 10px; flex-wrap: wrap; justify-content: flex-end; }
    .bk-alert { display: flex; gap: 10px; align-items: flex-start; padding: 12px 14px; border-radius: 10px; font-size: 13px; line-height: 1.5; color: var(--text); margin-bottom: 14px; }
    .bk-alert-bad { border: 1px solid color-mix(in srgb, var(--error) 40%, var(--border)); background: color-mix(in srgb, var(--error) 7%, transparent); }
    .bk-alert-bad i { color: var(--error); margin-top: 2px; }
    .bk-st { display: flex; gap: 8px; align-items: flex-start; margin-top: 8px; font-size: 12.5px; line-height: 1.45; color: var(--text-2); overflow-wrap: anywhere; }
    .bk-st b { color: var(--text); }
    .bk-st.ok i { color: var(--success); }
    .bk-st.bad i { color: var(--error); }
    .bk-st i { margin-top: 2px; color: var(--text-3); }
    .bk-link { display: inline-block; margin-top: 10px; font-size: 12.5px; font-weight: 600; color: var(--accent-ink); }
    .bk-sub { margin: 18px 20px 8px; font-size: 13px; font-weight: 700; color: var(--text); }
    .bk-tag { display: inline-flex; gap: 4px; align-items: center; margin-left: 6px; padding: 1px 7px; border-radius: 99px; font: 600 11px var(--font, inherit); color: var(--text-2); border: 1px solid var(--border); white-space: nowrap; }
    .bk-here { font-size: 12px; color: var(--text-3); white-space: nowrap; }
    .bk-pass { width: 150px; min-height: 32px; padding: 5px 10px; font-size: 12.5px; }
    .bk-sr { position: absolute; left: 0; top: 0; width: 1px; height: 1px; overflow: hidden; clip: rect(0, 0, 0, 0); white-space: nowrap; }
    .bk-up { display: flex; gap: 8px; flex-wrap: wrap; align-items: center; margin-left: auto; }
    .bk-up input[type=file] { max-width: 230px; font-size: 12.5px; color: var(--text-2); }
    .bk-up input[type=file]::file-selector-button { margin-right: 8px; padding: 6px 12px; border: 1px solid var(--border); border-radius: 8px; background: var(--surface); color: var(--text); font: inherit; font-weight: 600; cursor: pointer; }
    .bk-up input[type=file]::file-selector-button:hover { background: var(--surface-2); }
    .bk-up input[type=file]:focus-visible { outline: 2px solid var(--accent-ink); outline-offset: 2px; border-radius: 8px; }
    .bk-up .form-input { width: 170px; min-height: 34px; padding: 6px 10px; font-size: 12.5px; }
    .bk-db-head { display: flex; flex-wrap: wrap; gap: 12px; align-items: center; justify-content: space-between; }
    .bk-btn-restore { color: var(--accent-ink); }
    @media (max-width: 640px) { .bk-up { margin-left: 0; width: 100%; } .bk-up input[type=file], .bk-up .form-input { max-width: none; width: 100%; } .bk-pass { width: 100%; } }
</style>
<div class="page">

    <div class="backups-header">
        <div>
            <h1 class="page-title">Backups</h1>
            <div class="page-desc">Automatic backups of the database and files. Set how often below.</div>
        </div>
        <div style="display: flex; gap: 10px; flex-wrap: wrap;">
            <form method="POST" action="<?= url('admin/backups/run') ?>" style="margin:0" onsubmit="return confirm('Back up the database now?')">
                <?php csrf_field(); ?><input type="hidden" name="type" value="db">
                <button type="submit" class="btn btn-primary" style="display: flex; align-items: center; gap: 8px;">
                    <i class="fa-solid fa-database" aria-hidden="true"></i> Back up database now
                </button>
            </form>
            <form method="POST" action="<?= url('admin/backups/run') ?>" style="margin:0" onsubmit="return confirm('Back up all files now? This can take a moment.')">
                <?php csrf_field(); ?><input type="hidden" name="type" value="files">
                <button type="submit" class="btn btn-ghost" style="display: flex; align-items: center; gap: 8px; border: 1px solid var(--border);">
                    <i class="fa-solid fa-file-zipper" aria-hidden="true"></i> Back up files now
                </button>
            </form>
        </div>
    </div>

    <?php if (isset($execAvailable) && !$execAvailable): ?>
        <div style="background: rgba(245, 158, 11, 0.1); border: 1px solid rgba(245, 158, 11, 0.3); border-radius: 12px; padding: 18px 20px; margin-bottom: 24px; display: flex; gap: 14px; align-items: flex-start;">
            <i class="fa-solid fa-triangle-exclamation" style="color: var(--warning); font-size: 20px; margin-top: 2px;"></i>
            <div style="font-size: 13px; line-height: 1.6; color: var(--text-2);">
                <div style="font-weight: 700; color: var(--text); margin-bottom: 4px;">Backups can’t run on this host</div>
                PHP’s <code>exec()</code> function is disabled here, so <strong>scheduled and manual backups can’t
                    launch</strong>. Existing backups below can still be downloaded and deleted normally.
                <div style="margin-top: 12px; font-weight: 600; color: var(--text);">How to fix — pick one:</div>
                <ul style="margin: 6px 0 0; padding-left: 18px;">
                    <li style="margin-bottom: 8px;"><strong>Enable exec()</strong> — in your host’s PHP settings, remove
                        <code>exec</code> from <em>disable_functions</em>, then restart PHP.
                        <span style="color: var(--text-3);">(aaPanel: App Store → PHP → Settings → Disabled functions →
                            remove <code>exec</code> → restart PHP.)</span></li>
                    <li><strong>Use a cron job</strong> (more secure) — schedule these to run directly:
                        <div
                            style="margin-top: 6px; font-family: var(--mono, monospace); font-size: 12px; background: var(--surface-2); border: 1px solid var(--border); border-radius: 6px; padding: 8px 10px; white-space: pre-wrap; word-break: break-all;">php <?= htmlspecialchars(ROOT_PATH) ?>/scripts/backup_db.php     # hourly
php <?= htmlspecialchars(ROOT_PATH) ?>/scripts/backup_files.php  # daily</div>
                    </li>
                </ul>
            </div>
        </div>
    <?php endif; ?>

    <!-- Settings Card -->
    <div class="card" style="margin-bottom: 32px;">
        <div class="card-header" style="background: rgba(16, 185, 129, 0.08);">
            <h2 class="card-title" style="margin: 0;"><i class="fa-solid fa-gear" style="color: var(--success); margin-right: 8px;" aria-hidden="true"></i> Backup settings</h2>
        </div>
        <div class="card-body">
            <form action="<?= url('admin/backups/settings') ?>" method="POST" class="settings-grid"
                style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 24px;">
                <?php csrf_field(); ?>

                <div>
                    <label class="form-label" for="bk_db_every">Database backup every</label>
                    <div style="display: flex; gap: 8px;">
                        <input type="number" name="backup_db_interval_hours" id="bk_db_every" class="form-input"
                            value="<?= htmlspecialchars(setting('backup_db_interval_hours', '1')) ?>" min="0" step="1"
                            required style="flex: 1;">
                        <select name="backup_db_interval_type" class="form-input" style="width: 100px;" aria-label="Database backup unit">
                            <option value="hours" <?= setting('backup_db_interval_type', 'hours') == 'hours' ? 'selected' : '' ?>>Hours</option>
                            <option value="days" <?= setting('backup_db_interval_type', 'hours') == 'days' ? 'selected' : '' ?>>Days</option>
                        </select>
                    </div>
                    <div class="form-hint" style="margin-top: 4px;">0 turns off automatic database backups.</div>
                </div>
                <div>
                    <label class="form-label" for="bk_db_keep">Database backups to keep</label>
                    <input type="number" name="backup_db_keep" id="bk_db_keep" class="form-input"
                        value="<?= htmlspecialchars(setting('backup_db_keep', '48')) ?>" min="1" required>
                    <div class="form-hint" style="margin-top: 4px;">Older ones are deleted.</div>
                </div>
                <div>
                    <label class="form-label" for="bk_files_every">Files backup every</label>
                    <div style="display: flex; gap: 8px;">
                        <input type="number" name="backup_files_interval_days" id="bk_files_every" class="form-input"
                            value="<?= htmlspecialchars(setting('backup_files_interval_days', '7')) ?>" min="0" step="1"
                            required style="flex: 1;">
                        <select name="backup_files_interval_type" class="form-input" style="width: 100px;" aria-label="Files backup unit">
                            <option value="hours" <?= setting('backup_files_interval_type', 'days') == 'hours' ? 'selected' : '' ?>>Hours</option>
                            <option value="days" <?= setting('backup_files_interval_type', 'days') == 'days' ? 'selected' : '' ?>>Days</option>
                        </select>
                    </div>
                    <div class="form-hint" style="margin-top: 4px;">0 turns off automatic file backups.</div>
                </div>
                <div>
                    <label class="form-label" for="bk_files_keep">File backups to keep</label>
                    <input type="number" name="backup_files_keep" id="bk_files_keep" class="form-input"
                        value="<?= htmlspecialchars(setting('backup_files_keep', '4')) ?>" min="1" required>
                    <div class="form-hint" style="margin-top: 4px;">Older ZIP files are deleted.</div>
                </div>

                <div style="grid-column: 1 / -1;">
                    <label class="form-label" for="bk_exclude">Leave out these files and folders</label>
                    <textarea name="backup_files_exclude" id="bk_exclude" class="form-input" rows="2"
                        placeholder="backups,tmp,node_modules,vendor,.git"><?= htmlspecialchars(setting('backup_files_exclude', 'backups,tmp,node_modules,vendor,.git')) ?></textarea>
                    <div class="form-hint" style="margin-top: 4px;">Separate names with commas.</div>
                </div>

                <div style="grid-column: 1 / -1; display: flex; justify-content: flex-end;">
                    <button type="submit" class="btn btn-primary"><i class="fa-solid fa-save"
                            style="margin-right: 8px;" aria-hidden="true"></i> Save settings</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Offsite copies -->
    <?php
    $ok = $offsite['kind'];
    $saved = fn($k) => (string) setting($k, '') !== '';
    $val = fn($k, $d = '') => htmlspecialchars((string) setting($k, $d));
    ?>
    <div class="card" id="offsite" style="margin-bottom: 32px;">
        <div class="card-header" style="background: var(--accent-soft);">
            <h2 class="card-title" style="margin: 0;"><i class="fa-solid fa-cloud-arrow-up" style="color: var(--accent-ink); margin-right: 8px;" aria-hidden="true"></i> Offsite copies</h2>
        </div>
        <div class="card-body">
            <p class="form-hint" style="font-size: 13px; margin: 0 0 18px;">Backups on this server go if the server goes. Send a copy of each one to storage somewhere else: any S3-compatible storage (Amazon S3, Cloudflare R2, Backblaze B2, Wasabi, DigitalOcean Spaces, MinIO) or an SFTP server. If this server is lost, install LaunchX again, connect the same storage, bring a copy back and restore it.</p>
            <?php if ($ok && $offsite['problem']): ?>
                <div class="bk-alert bk-alert-bad" role="status"><i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i><span>Copies can't be sent yet: <?= htmlspecialchars($offsite['problem']) ?></span></div>
            <?php endif; ?>
            <form action="<?= url('admin/backups/offsite') ?>" method="POST" class="bk-off" autocomplete="off">
                <?php csrf_field(); ?>
                <div class="bk-row">
                    <div>
                        <label class="form-label" for="bk_off">Send copies to</label>
                        <select name="backup_offsite" id="bk_off" class="form-input">
                            <option value="" <?= $ok === '' ? 'selected' : '' ?>>Nowhere (off)</option>
                            <option value="s3" <?= $ok === 's3' ? 'selected' : '' ?>>S3-compatible storage</option>
                            <option value="sftp" <?= $ok === 'sftp' ? 'selected' : '' ?>>An SFTP server</option>
                        </select>
                    </div>
                </div>

                <fieldset class="bk-set" data-for="s3">
                    <legend>S3-compatible storage</legend>
                    <div class="bk-grid">
                        <div class="bk-wide">
                            <label class="form-label" for="bk_s3_ep">Endpoint</label>
                            <input type="url" name="backup_s3_endpoint" id="bk_s3_ep" class="form-input" value="<?= $val('backup_s3_endpoint') ?>" placeholder="https://s3.eu-west-2.amazonaws.com">
                            <div class="form-hint">Your storage's S3 address. Cloudflare R2: https://&lt;account id&gt;.r2.cloudflarestorage.com. Backblaze B2: https://s3.&lt;region&gt;.backblazeb2.com. Empty for Amazon S3 in the region below.</div>
                        </div>
                        <div>
                            <label class="form-label" for="bk_s3_region">Region</label>
                            <input type="text" name="backup_s3_region" id="bk_s3_region" class="form-input" value="<?= $val('backup_s3_region') ?>" placeholder="us-east-1">
                            <div class="form-hint">R2 uses auto.</div>
                        </div>
                        <div>
                            <label class="form-label" for="bk_s3_bucket">Bucket</label>
                            <input type="text" name="backup_s3_bucket" id="bk_s3_bucket" class="form-input" value="<?= $val('backup_s3_bucket') ?>" placeholder="my-app-backups">
                        </div>
                        <div>
                            <label class="form-label" for="bk_s3_folder">Folder in the bucket</label>
                            <input type="text" name="backup_s3_folder" id="bk_s3_folder" class="form-input" value="<?= $val('backup_s3_folder') ?>" placeholder="launchx">
                            <div class="form-hint">Optional.</div>
                        </div>
                        <div>
                            <label class="form-label" for="bk_s3_key">Access key ID</label>
                            <input type="text" name="backup_s3_access_key" id="bk_s3_key" class="form-input" value="<?= $val('backup_s3_access_key') ?>" spellcheck="false">
                        </div>
                        <div>
                            <label class="form-label" for="bk_s3_secret">Secret access key <?php if ($saved('backup_s3_secret')): ?><span class="bk-saved">Saved</span><?php endif; ?></label>
                            <input type="password" name="backup_s3_secret" id="bk_s3_secret" class="form-input" value="" autocomplete="new-password" placeholder="<?= $saved('backup_s3_secret') ? 'Leave empty to keep it' : '' ?>">
                            <?php if ($saved('backup_s3_secret')): ?><label class="bk-forget"><input type="checkbox" name="forget_backup_s3_secret" value="1"> Remove the saved key</label><?php endif; ?>
                        </div>
                    </div>
                    <div class="form-hint">Give the key access to this bucket only, with permission to read, write, list and delete. The storage's own versioning or object lock can keep copies even from someone who gets the key.</div>
                </fieldset>

                <fieldset class="bk-set" data-for="sftp">
                    <legend>SFTP server</legend>
                    <?php if (!$offsite['sftp']): ?>
                        <div class="bk-alert bk-alert-bad"><i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i><span>This server's PHP can't use SFTP: its curl was built without it. Use S3-compatible storage, or ask your host for PHP curl with SFTP.</span></div>
                    <?php endif; ?>
                    <div class="bk-grid">
                        <div>
                            <label class="form-label" for="bk_sftp_host">Server</label>
                            <input type="text" name="backup_sftp_host" id="bk_sftp_host" class="form-input" value="<?= $val('backup_sftp_host') ?>" placeholder="backup.example.com" spellcheck="false">
                        </div>
                        <div>
                            <label class="form-label" for="bk_sftp_port">Port</label>
                            <input type="number" name="backup_sftp_port" id="bk_sftp_port" class="form-input" value="<?= $val('backup_sftp_port', '22') ?>" min="1" max="65535">
                        </div>
                        <div>
                            <label class="form-label" for="bk_sftp_user">User name</label>
                            <input type="text" name="backup_sftp_user" id="bk_sftp_user" class="form-input" value="<?= $val('backup_sftp_user') ?>" spellcheck="false">
                        </div>
                        <div>
                            <label class="form-label" for="bk_sftp_folder">Folder</label>
                            <input type="text" name="backup_sftp_folder" id="bk_sftp_folder" class="form-input" value="<?= $val('backup_sftp_folder', 'launchx-backups') ?>">
                            <div class="form-hint">In the user's home folder, or from / for a full path.</div>
                        </div>
                        <div>
                            <label class="form-label" for="bk_sftp_pass">Password <?php if ($saved('backup_sftp_password')): ?><span class="bk-saved">Saved</span><?php endif; ?></label>
                            <input type="password" name="backup_sftp_password" id="bk_sftp_pass" class="form-input" value="" autocomplete="new-password" placeholder="<?= $saved('backup_sftp_password') ? 'Leave empty to keep it' : 'Or use a key' ?>">
                            <?php if ($saved('backup_sftp_password')): ?><label class="bk-forget"><input type="checkbox" name="forget_backup_sftp_password" value="1"> Remove the saved password</label><?php endif; ?>
                        </div>
                        <div class="bk-wide">
                            <label class="form-label" for="bk_sftp_key">Private key <?php if ($saved('backup_sftp_private_key')): ?><span class="bk-saved">Saved</span><?php endif; ?></label>
                            <textarea name="backup_sftp_private_key" id="bk_sftp_key" class="form-input bk-mono" rows="3" spellcheck="false" placeholder="<?= $saved('backup_sftp_private_key') ? 'Leave empty to keep it' : '-----BEGIN OPENSSH PRIVATE KEY-----' ?>"></textarea>
                            <?php if ($saved('backup_sftp_private_key')): ?><label class="bk-forget"><input type="checkbox" name="forget_backup_sftp_private_key" value="1"> Remove the saved key</label><?php endif; ?>
                            <div class="form-hint">Better than a password: make a key just for this (ssh-keygen -t ed25519, no passphrase) and add its .pub line to the server's authorized_keys.</div>
                        </div>
                        <div class="bk-wide">
                            <label class="form-label" for="bk_sftp_fp">Host key fingerprint</label>
                            <input type="text" name="backup_sftp_fingerprint" id="bk_sftp_fp" class="form-input bk-mono" value="<?= $val('backup_sftp_fingerprint') ?>" placeholder="SHA256:…" spellcheck="false">
                            <div class="form-hint">Recommended: with it, the copies only go to your server and never to one pretending to be it. On the server, ssh-keygen -lf /etc/ssh/ssh_host_ed25519_key.pub shows it.<?= !$offsite['pin'] ? ' This server\'s PHP is too old to check it (it needs PHP 8.2).' : '' ?></div>
                        </div>
                    </div>
                </fieldset>

                <fieldset class="bk-set" data-for="any">
                    <legend>Sealing and keeping</legend>
                    <div class="bk-grid">
                        <div class="bk-wide">
                            <label class="form-label" for="bk_seal">Passphrase to seal the copies <?php if ($offsite['sealed']): ?><span class="bk-saved">Saved</span><?php endif; ?></label>
                            <input type="password" name="backup_encrypt_password" id="bk_seal" class="form-input" value="" autocomplete="new-password" minlength="12" placeholder="<?= $offsite['sealed'] ? 'Leave empty to keep it' : 'At least 12 characters' ?>">
                            <?php if ($offsite['sealed']): ?><label class="bk-forget"><input type="checkbox" name="forget_backup_encrypt_password" value="1"> Stop sealing new copies</label><?php endif; ?>
                            <div class="form-hint">Recommended. Copies are sealed (AES-256) before they leave this server, so the storage company, or anyone who gets into the storage, can't read your members' data. <strong>Write it down somewhere safe:</strong> if this server is lost, the copies can only be opened with it.</div>
                        </div>
                        <div>
                            <label class="form-label" for="bk_off_db">Database copies to keep there</label>
                            <input type="number" name="backup_offsite_db_keep" id="bk_off_db" class="form-input" value="<?= $val('backup_offsite_db_keep', '30') ?>" min="1" max="1000">
                        </div>
                        <div>
                            <label class="form-label" for="bk_off_files">File copies to keep there</label>
                            <input type="number" name="backup_offsite_files_keep" id="bk_off_files" class="form-input" value="<?= $val('backup_offsite_files_keep', '8') ?>" min="1" max="1000">
                        </div>
                    </div>
                    <div class="form-hint">Older copies there are deleted when a new one arrives. Keep more there than here: storage costs little, and a problem may be noticed late.</div>
                </fieldset>

                <div class="bk-btns">
                    <button type="submit" name="then" value="test" class="btn btn-ghost" style="border: 1px solid var(--border);"><i class="fa-solid fa-plug-circle-check" aria-hidden="true" style="margin-right: 6px;"></i> Save and test the connection</button>
                    <button type="submit" name="then" value="save" class="btn btn-primary"><i class="fa-solid fa-save" aria-hidden="true" style="margin-right: 6px;"></i> Save</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Status Cards -->
    <div class="status-grid"
        style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 16px; margin-bottom: 32px;">
        <!-- Last DB Backup -->
        <div class="card" style="padding: 20px; border-left: 4px solid var(--accent);">
            <div
                style="font-size: 11px; font-weight: 700; color: var(--text-3); text-transform: uppercase; letter-spacing: 0.05em; margin-bottom: 6px;">
                <i class="fa-solid fa-database" style="margin-right: 5px;" aria-hidden="true"></i> Last database backup
            </div>
            <?php if ($lastDb): ?>
                <div style="font-size: 15px; font-weight: 700; color: var(--text);">
                    <?= local_date($lastDb, 'M j, Y') ?>
                </div>
                <div style="font-size: 12px; color: var(--text-3); margin-top: 2px;">
                    <?= local_date($lastDb, 'g:i A') ?>
                    ·
                    <?= $totalDb ?> <?= $totalDb == 1 ? 'backup' : 'backups' ?> kept
                </div>
                <?php
                $dbIntervalType = setting('backup_db_interval_type', 'hours');
                $dbIntervalVal = (float) setting('backup_db_interval_hours', 1);
                $dbInterval = $dbIntervalVal * ($dbIntervalType === 'days' ? 86400 : 3600);
                $secAgo = time() - $lastDb;
                $nextIn = max(0, $dbInterval - $secAgo);
                ?>
                <div style="margin-top: 8px; font-size: 12px; color: var(--success); font-weight: 600;">
                    <i class="fa-solid fa-clock" aria-hidden="true"></i>
                    <?php if ($dbInterval <= 0): ?>
                        Automatic backups are off
                    <?php else: ?>
                        <?= $nextIn > 0 ? "Next in ~" . format_duration($nextIn) : 'Due now. It runs on the next page visit.' ?>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <div style="font-size: 14px; color: var(--text-3);">No backup yet</div>
            <?php endif; ?>
        </div>

        <!-- Last Files Backup -->
        <div class="card" style="padding: 20px; border-left: 4px solid var(--purple);">
            <div
                style="font-size: 11px; font-weight: 700; color: var(--text-3); text-transform: uppercase; letter-spacing: 0.05em; margin-bottom: 6px;">
                <i class="fa-solid fa-file-zipper" style="margin-right: 5px;" aria-hidden="true"></i> Last files backup
            </div>
            <?php if ($lastFiles): ?>
                <div style="font-size: 15px; font-weight: 700; color: var(--text);">
                    <?= local_date($lastFiles, 'M j, Y') ?>
                </div>
                <div style="font-size: 12px; color: var(--text-3); margin-top: 2px;">
                    <?= local_date($lastFiles, 'g:i A') ?>
                    ·
                    <?= $totalFiles ?> <?= $totalFiles == 1 ? 'backup' : 'backups' ?> kept
                </div>
                <?php
                $filesIntervalType = setting('backup_files_interval_type', 'days');
                $filesIntervalVal = (float) setting('backup_files_interval_days', 7);
                $filesInterval = $filesIntervalVal * ($filesIntervalType === 'days' ? 86400 : 3600);
                $secsAgoF = time() - $lastFiles;
                $nextInF = max(0, $filesInterval - $secsAgoF);
                ?>
                <div style="margin-top: 8px; font-size: 12px; color: var(--purple); font-weight: 600;">
                    <i class="fa-solid fa-clock" aria-hidden="true"></i>
                    <?php if ($filesInterval <= 0): ?>
                        Automatic backups are off
                    <?php else: ?>
                        <?= $nextInF > 0 ? "Next in ~" . format_duration($nextInF) : 'Due now. It runs on the next page visit.' ?>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <div style="font-size: 14px; color: var(--text-3);">No backup yet</div>
            <?php endif; ?>
        </div>

        <?php if ($offsite['kind']): ?>
        <!-- Last offsite copies -->
        <div class="card" style="padding: 20px; border-left: 4px solid <?= array_filter($offsite['status'], fn($s) => empty($s['ok'])) ? 'var(--error)' : 'var(--success)' ?>;">
            <div style="font-size: 11px; font-weight: 700; color: var(--text-3); text-transform: uppercase; letter-spacing: 0.05em; margin-bottom: 6px;">
                <i class="fa-solid fa-cloud-arrow-up" style="margin-right: 5px;" aria-hidden="true"></i> Offsite copies
            </div>
            <div style="font-size: 14px; font-weight: 700; color: var(--text); overflow-wrap: anywhere;"><?= htmlspecialchars($offsite['where']) ?></div>
            <?php foreach (['db' => 'Database', 'files' => 'Files'] as $k => $label): $st = $offsite['status'][$k] ?? null; ?>
                <div class="bk-st <?= $st ? (!empty($st['ok']) ? 'ok' : 'bad') : '' ?>">
                    <i class="fa-solid <?= $st ? (!empty($st['ok']) ? 'fa-circle-check' : 'fa-circle-xmark') : 'fa-circle-minus' ?>" aria-hidden="true"></i>
                    <span><b><?= $label ?>:</b>
                        <?php if (!$st): ?>no copy sent yet
                        <?php elseif (!empty($st['ok'])): ?>copy sent <?= local_date((int) $st['at'], 'M j, g:i A') ?><?= str_ends_with((string) $st['file'], '.enc') ? ', sealed' : '' ?>
                        <?php else: ?>the last copy failed <?= local_date((int) $st['at'], 'M j, g:i A') ?>: <?= htmlspecialchars((string) $st['error']) ?>
                        <?php endif; ?>
                    </span>
                </div>
            <?php endforeach; ?>
            <?php if (!$offsite['problem']): ?>
                <a href="<?= url('admin/backups?remote=1#remote') ?>" class="bk-link">See the copies there</a>
            <?php endif; ?>
        </div>
        <?php endif; ?>
    </div>

    <?php if ($remote !== null || $remoteError !== null): ?>
    <!-- The copies offsite -->
    <div class="card" id="remote" style="border-radius: 16px; overflow: hidden; margin-bottom: 32px;">
        <div class="card-header" style="background: var(--accent-soft);">
            <h2 class="card-title" style="margin: 0;"><i class="fa-solid fa-cloud" style="color: var(--accent-ink); margin-right: 8px;" aria-hidden="true"></i> Copies on <?= htmlspecialchars($offsite['where']) ?></h2>
        </div>
        <div class="card-body" style="padding: 0;">
            <?php if ($remoteError !== null): ?>
                <div class="bk-alert bk-alert-bad" style="margin: 18px 20px;"><i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i><span>Couldn't list the copies: <?= htmlspecialchars($remoteError) ?></span></div>
            <?php else: ?>
                <p class="form-hint" style="margin: 16px 20px 4px; font-size: 13px;">Bring a copy back to this server to restore it or download it. Sealed copies are opened with the passphrase<?= $offsite['sealed'] ? ' saved above' : ': type it next to the copy' ?>.</p>
                <?php foreach (['db' => 'Database copies', 'files' => 'File copies'] as $k => $title): ?>
                    <h3 class="bk-sub"><?= $title ?> (<?= count($remote[$k]) ?><?= count($remote[$k]) === 50 ? '+' : '' ?>)</h3>
                    <div style="overflow-x: auto;">
                        <table class="bk-table" style="width: 100%; border-collapse: collapse;">
                            <thead><tr><th>File name</th><th>Size</th><th>Made</th><th style="text-align: right;"><span class="bk-sr">Actions</span></th></tr></thead>
                            <tbody>
                            <?php if (!$remote[$k]): ?>
                                <tr><td colspan="4" style="padding: 24px; text-align: center; color: var(--text-2);">None there yet. The next backup sends one.</td></tr>
                            <?php endif; ?>
                            <?php foreach ($remote[$k] as $c): $plain = $c['sealed'] ? substr($c['name'], 0, -4) : $c['name']; ?>
                                <tr style="border-bottom: 1px solid var(--border);">
                                    <td class="bk-name"><?= htmlspecialchars($c['name']) ?><?php if ($c['sealed']): ?> <span class="bk-tag"><i class="fa-solid fa-lock" aria-hidden="true"></i> sealed</span><?php endif; ?></td>
                                    <td class="bk-size"><?= $c['size'] >= 1048576 ? number_format($c['size'] / 1048576, 2) . ' MB' : number_format($c['size'] / 1024, 1) . ' KB' ?></td>
                                    <td class="bk-when"><?= $c['time'] ? local_date((int) $c['time'], 'M j, Y g:i A') : '' ?></td>
                                    <td class="bk-act">
                                        <?php if (isset($here[$plain])): ?>
                                            <span class="bk-here">On this server</span>
                                        <?php else: ?>
                                            <form method="POST" action="<?= url('admin/backups/fetch') ?>" class="bk-actions" style="margin: 0;">
                                                <?php csrf_field(); ?><input type="hidden" name="type" value="<?= $k ?>"><input type="hidden" name="name" value="<?= htmlspecialchars($c['name']) ?>">
                                                <?php if ($c['sealed'] && !$offsite['sealed']): ?>
                                                    <input type="password" name="passphrase" class="form-input bk-pass" placeholder="Passphrase" aria-label="Passphrase for <?= htmlspecialchars($c['name']) ?>" required autocomplete="off">
                                                <?php endif; ?>
                                                <button type="submit" class="btn btn-ghost bk-btn" aria-label="Bring back <?= htmlspecialchars($c['name']) ?>"><i class="fa-solid fa-cloud-arrow-down" aria-hidden="true"></i> Bring back</button>
                                            </form>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
    <?php endif; ?>

    <!-- DB Backups Table -->
    <div class="card" id="db-backups" style="margin-bottom: 24px; border-radius: 16px; overflow: hidden;">
        <div class="card-header bk-db-head" style="background: var(--accent-soft);">
            <h2 class="card-title" style="margin: 0;">
                <i class="fa-solid fa-database" style="color: var(--accent-ink); margin-right: 8px;" aria-hidden="true"></i>
                Database backups (<?= $totalDb ?>)
            </h2>
            <form method="POST" action="<?= url('admin/backups/upload') ?>" enctype="multipart/form-data" class="bk-up">
                <?php csrf_field(); ?>
                <label class="bk-sr" for="bk_upload">A .sql backup from your computer</label>
                <input type="file" name="backup" id="bk_upload" accept=".sql,.enc" required>
                <input type="password" name="passphrase" class="form-input" placeholder="Passphrase, if sealed" aria-label="Passphrase, if the file is sealed" autocomplete="off">
                <button type="submit" class="btn btn-ghost bk-btn" style="border: 1px solid var(--border);"><i class="fa-solid fa-upload" aria-hidden="true"></i> Upload a backup</button>
            </form>
        </div>
        <div class="card-body" style="padding: 0;">
            <div style="overflow-x: auto;">
                <table class="bk-table" style="width: 100%; border-collapse: collapse;">
                    <thead>
                        <tr>
                            <th>File name</th>
                            <th>Size</th>
                            <th>Created</th>
                            <th style="text-align: right;"><span style="position:absolute;left:0;top:0;width:1px;height:1px;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($dbBackups)): ?>
                            <tr>
                                <td colspan="4"
                                    style="padding: 40px; text-align: center; color: var(--text-2);">
                                    <i class="fa-solid fa-database bk-empty-icon" aria-hidden="true"></i>
                                    No database backups yet. Use "Back up database now", or wait for the next automatic one.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($dbBackups as $backup): ?>
                                <tr style="border-bottom: 1px solid var(--border);">
                                    <td class="bk-name"><?= htmlspecialchars($backup['name']) ?></td>
                                    <td class="bk-size"><?= number_format($backup['size'] / 1024, 1) ?> KB</td>
                                    <td class="bk-when"><?= local_date($backup['modified'], 'M j, Y g:i A') ?></td>
                                    <td class="bk-act">
                                        <div class="bk-actions">
                                            <a href="<?= url('admin/backups/restore?file=' . urlencode($backup['name'])) ?>" class="btn btn-ghost bk-btn bk-btn-restore" aria-label="Restore <?= htmlspecialchars($backup['name']) ?>">
                                                <i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i> Restore
                                            </a>
                                            <a href="<?= url('admin/backups/download?type=db&file=' . urlencode($backup['name'])) ?>" class="btn btn-ghost bk-btn" aria-label="Download <?= htmlspecialchars($backup['name']) ?>">
                                                <i class="fa-solid fa-download" aria-hidden="true"></i> Download
                                            </a>
                                            <form method="POST" action="<?= url('admin/backups/delete') ?>" style="margin:0" onsubmit="return confirm('Delete this backup?')">
                                                <?php csrf_field(); ?><input type="hidden" name="type" value="db"><input type="hidden" name="file" value="<?= htmlspecialchars($backup['name']) ?>">
                                                <button type="submit" class="btn btn-ghost bk-btn bk-btn-delete" aria-label="Delete <?= htmlspecialchars($backup['name']) ?>">
                                                    <i class="fa-solid fa-trash" aria-hidden="true"></i> Delete
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php if ($dbTotalPages > 1): ?>
            <div class="card-footer"
                style="padding: 16px 20px; border-top: 1px solid var(--border); display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; background: var(--surface-2);">
                <div style="font-size: 13px; color: var(--text-3);">
                    Showing <span style="font-weight: 600; color: var(--text-2);"><?= count($dbBackups) ?></span> of <span
                        style="font-weight: 600; color: var(--text-2);"><?= $totalDb ?></span> backups
                </div>
                <div style="display: flex; gap: 6px;">
                    <?php if ($dbPage > 1): ?>
                        <a href="<?= url('admin/backups?p_db=' . ($dbPage - 1) . '&p_f=' . $filePage) ?>" class="btn btn-ghost"
                            style="padding: 6px 12px; font-size: 12px; border: 1px solid var(--border);">« Previous</a>
                    <?php endif; ?>

                    <?php for ($i = max(1, $dbPage - 2); $i <= min($dbTotalPages, $dbPage + 2); $i++): ?>
                        <a href="<?= url('admin/backups?p_db=' . $i . '&p_f=' . $filePage) ?>"
                            class="btn <?= $dbPage == $i ? 'btn-primary' : 'btn-ghost' ?>"
                            style="padding: 6px 12px; font-size: 12px; <?= $dbPage != $i ? 'border: 1px solid var(--border);' : '' ?>">
                            <?= $i ?>
                        </a>
                    <?php endfor; ?>

                    <?php if ($dbPage < $dbTotalPages): ?>
                        <a href="<?= url('admin/backups?p_db=' . ($dbPage + 1) . '&p_f=' . $filePage) ?>" class="btn btn-ghost"
                            style="padding: 6px 12px; font-size: 12px; border: 1px solid var(--border);">Next »</a>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <!-- Files Backups Table -->
    <div class="card" id="file-backups" style="border-radius: 16px; overflow: hidden; margin-bottom: 32px;">
        <div class="card-header" style="background: color-mix(in srgb, var(--purple) 8%, transparent);">
            <h2 class="card-title" style="margin: 0;">
                <i class="fa-solid fa-file-zipper" style="color: var(--purple); margin-right: 8px;" aria-hidden="true"></i>
                File backups (<?= $totalFiles ?>)
            </h2>
        </div>
        <div class="card-body" style="padding: 0;">
            <div style="overflow-x: auto;">
                <table class="bk-table" style="width: 100%; border-collapse: collapse;">
                    <thead>
                        <tr>
                            <th>File name</th>
                            <th>Size</th>
                            <th>Created</th>
                            <th style="text-align: right;"><span style="position:absolute;left:0;top:0;width:1px;height:1px;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($filesBackups)): ?>
                            <tr>
                                <td colspan="4"
                                    style="padding: 40px; text-align: center; color: var(--text-2);">
                                    <i class="fa-solid fa-folder-open bk-empty-icon" aria-hidden="true"></i>
                                    No file backups yet. Use "Back up files now", or wait for the next automatic one.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($filesBackups as $backup): ?>
                                <tr style="border-bottom: 1px solid var(--border);">
                                    <td class="bk-name"><?= htmlspecialchars($backup['name']) ?></td>
                                    <td class="bk-size"><?= number_format($backup['size'] / 1024 / 1024, 2) ?> MB</td>
                                    <td class="bk-when"><?= local_date($backup['modified'], 'M j, Y g:i A') ?></td>
                                    <td class="bk-act">
                                        <div class="bk-actions">
                                            <a href="<?= url('admin/backups/download?type=files&file=' . urlencode($backup['name'])) ?>" class="btn btn-ghost bk-btn" aria-label="Download <?= htmlspecialchars($backup['name']) ?>">
                                                <i class="fa-solid fa-download" aria-hidden="true"></i> Download
                                            </a>
                                            <form method="POST" action="<?= url('admin/backups/delete') ?>" style="margin:0" onsubmit="return confirm('Delete this backup?')">
                                                <?php csrf_field(); ?><input type="hidden" name="type" value="files"><input type="hidden" name="file" value="<?= htmlspecialchars($backup['name']) ?>">
                                                <button type="submit" class="btn btn-ghost bk-btn bk-btn-delete" aria-label="Delete <?= htmlspecialchars($backup['name']) ?>">
                                                    <i class="fa-solid fa-trash" aria-hidden="true"></i> Delete
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php if ($fileTotalPages > 1): ?>
            <div class="card-footer"
                style="padding: 16px 20px; border-top: 1px solid var(--border); display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; background: var(--surface-2);">
                <div style="font-size: 13px; color: var(--text-3);">
                    Showing <span style="font-weight: 600; color: var(--text-2);"><?= count($filesBackups) ?></span> of
                    <span style="font-weight: 600; color: var(--text-2);"><?= $totalFiles ?></span> backups
                </div>
                <div style="display: flex; gap: 6px;">
                    <?php if ($filePage > 1): ?>
                        <a href="<?= url('admin/backups?p_db=' . $dbPage . '&p_f=' . ($filePage - 1)) ?>" class="btn btn-ghost"
                            style="padding: 6px 12px; font-size: 12px; border: 1px solid var(--border);">« Previous</a>
                    <?php endif; ?>

                    <?php for ($i = max(1, $filePage - 2); $i <= min($fileTotalPages, $filePage + 2); $i++): ?>
                        <a href="<?= url('admin/backups?p_db=' . $dbPage . '&p_f=' . $i) ?>"
                            class="btn <?= $filePage == $i ? 'btn-primary' : 'btn-ghost' ?>"
                            style="padding: 6px 12px; font-size: 12px; <?= $filePage != $i ? 'border: 1px solid var(--border);' : '' ?>">
                            <?= $i ?>
                        </a>
                    <?php endfor; ?>

                    <?php if ($filePage < $fileTotalPages): ?>
                        <a href="<?= url('admin/backups?p_db=' . $dbPage . '&p_f=' . ($filePage + 1)) ?>" class="btn btn-ghost"
                            style="padding: 6px 12px; font-size: 12px; border: 1px solid var(--border);">Next »</a>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>

</div>
<script>
    // Show the settings of the destination chosen
    (function () {
        var sel = document.getElementById('bk_off');
        if (!sel) return;
        var sets = document.querySelectorAll('.bk-set');
        var show = function () {
            sets.forEach(function (f) {
                var k = f.getAttribute('data-for');
                f.hidden = k === 'any' ? sel.value === '' : k !== sel.value;
            });
        };
        sel.addEventListener('change', show);
        show();
    })();
</script>
<?php $content = ob_get_clean(); ?>
<?php require __DIR__ . '/../layout.php'; ?>