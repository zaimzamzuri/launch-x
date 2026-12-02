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
    </div>

    <!-- DB Backups Table -->
    <div class="card" style="margin-bottom: 24px; border-radius: 16px; overflow: hidden;">
        <div class="card-header" style="background: var(--accent-soft);">
            <h2 class="card-title" style="margin: 0;">
                <i class="fa-solid fa-database" style="color: var(--accent-ink); margin-right: 8px;" aria-hidden="true"></i>
                Database backups (<?= $totalDb ?>)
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
    <div class="card" style="border-radius: 16px; overflow: hidden; margin-bottom: 32px;">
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
<?php $content = ob_get_clean(); ?>
<?php require __DIR__ . '/../layout.php'; ?>