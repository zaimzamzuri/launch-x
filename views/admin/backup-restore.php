<?php ob_start();
$tabTitle = 'Restore a backup';
?>
<style>
    .rs-wrap { max-width: 640px; }
    .rs-file { display: grid; gap: 4px; padding: 16px 18px; border: 1px solid var(--border); border-radius: 12px; background: var(--surface-2); margin-bottom: 20px; }
    .rs-file b { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size: 14px; color: var(--text); overflow-wrap: anywhere; }
    .rs-file span { font-size: 13px; color: var(--text-2); }
    .rs-list { margin: 0 0 20px; padding-left: 20px; color: var(--text-2); font-size: 14px; line-height: 1.6; }
    .rs-list li { margin-bottom: 6px; }
    .rs-list strong { color: var(--text); }
    .rs-warn { display: flex; gap: 12px; align-items: flex-start; padding: 14px 16px; border-radius: 12px; border: 1px solid color-mix(in srgb, var(--error) 40%, var(--border)); background: color-mix(in srgb, var(--error) 7%, transparent); color: var(--text); font-size: 14px; line-height: 1.55; margin-bottom: 22px; }
    .rs-warn i { color: var(--error); margin-top: 3px; }
    .rs-form { display: grid; gap: 16px; }
    .rs-form .btns { display: flex; gap: 10px; flex-wrap: wrap; justify-content: flex-end; }
</style>
<div class="page rs-wrap">
    <a href="<?= url('admin/backups') ?>" class="btn btn-ghost" style="margin-bottom: 16px; padding-left: 0;"><i class="fa-solid fa-arrow-left" aria-hidden="true" style="margin-right: 6px;"></i> Backups</a>
    <h1 class="page-title">Restore this backup?</h1>
    <div class="rs-file">
        <b><?= htmlspecialchars($backup) ?></b>
        <span>Made <?= local_date((int) $made, 'M j, Y \a\t g:i A') ?> · <?= $size >= 1048576 ? number_format($size / 1048576, 2) . ' MB' : number_format($size / 1024, 1) . ' KB' ?></span>
    </div>
    <?php if (!$ours): ?>
        <div class="rs-warn" role="alert"><i class="fa-solid fa-circle-xmark" aria-hidden="true"></i><span>This file doesn't look like a database backup of a LaunchX site (it has no users and settings tables), so it can't be restored.</span></div>
    <?php else: ?>
        <ul class="rs-list">
            <li><strong>Everything in the database goes back to that moment:</strong> members, payments, plans, settings and pages. What changed since is replaced, including sign-ups and payments made after it.</li>
            <li><strong>First, a copy of the database as it is now</strong> is saved with the other backups, named <code>…_before-restore_…</code>, so you can undo this by restoring that copy.</li>
            <li>Files and uploaded pictures aren't touched, and newer database changes from updates are applied on top when the backup is older than this version.</li>
            <li>If your own account changed since then, you may be asked to sign in again.</li>
        </ul>
        <div class="rs-warn"><i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i><span>Members using the site during the restore may see errors for a moment. Choose a quiet time.</span></div>
        <form method="POST" action="<?= url('admin/backups/restore') ?>" class="rs-form">
            <?php csrf_field(); ?>
            <input type="hidden" name="file" value="<?= htmlspecialchars($backup) ?>">
            <?php if ($hasPassword): ?>
                <div>
                    <label class="form-label" for="rs_pass">Your password</label>
                    <input type="password" name="password" id="rs_pass" class="form-input" required autocomplete="current-password">
                </div>
            <?php endif; ?>
            <div>
                <label class="form-label" for="rs_confirm">Type RESTORE to confirm</label>
                <input type="text" name="confirm" id="rs_confirm" class="form-input" required autocomplete="off" spellcheck="false" pattern="[Rr][Ee][Ss][Tt][Oo][Rr][Ee]">
            </div>
            <div class="btns">
                <a href="<?= url('admin/backups') ?>" class="btn btn-ghost" style="border: 1px solid var(--border);">Cancel</a>
                <button type="submit" class="btn btn-danger"><i class="fa-solid fa-clock-rotate-left" aria-hidden="true" style="margin-right: 6px;"></i> Restore this backup</button>
            </div>
        </form>
    <?php endif; ?>
</div>
<?php $content = ob_get_clean(); ?>
<?php require __DIR__ . '/../layout.php'; ?>
