<?php
$tabTitle = 'Activity log';
$filters = array_filter([
    'q' => trim((string) ($_GET['q'] ?? '')),
    'group' => (string) ($_GET['group'] ?? ''),
    'actor' => (string) ($_GET['actor'] ?? ''),
], fn($v) => $v !== '' && $v !== '0');
$qs = fn(array $over = []) => ($p = array_merge($filters, $over)) ? '?' . http_build_query($p) : '';
$keepDays = (int) setting('admin_log_days', '365');
$sectionName = fn($s) => ucfirst(str_replace(['_', '-'], ' ', (string) $s));
ob_start();
?>
<style>
    .act-head { display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 12px; margin-bottom: 20px; }
    .act-filters { display: flex; flex-wrap: wrap; gap: 10px 12px; align-items: flex-end; margin-bottom: 16px; }
    .act-filters .form-group { margin: 0; min-width: 0; }
    .act-filters .form-input { min-width: 0; }
    .act-list { list-style: none; margin: 0; padding: 0; }
    .act-item { display: grid; grid-template-columns: 150px minmax(0, 1fr); gap: 4px 18px; padding: 14px 20px; border-top: 1px solid var(--border); }
    .act-item:first-child { border-top: 0; }
    .act-when { font-size: 12.5px; color: var(--text-2); font-variant-numeric: tabular-nums; padding-top: 2px; }
    .act-what { font-size: 14px; color: var(--text); overflow-wrap: anywhere; line-height: 1.5; }
    .act-who { font-weight: 600; }
    .act-meta { font-size: 12.5px; color: var(--text-2); margin-top: 4px; display: flex; flex-wrap: wrap; gap: 2px 14px; overflow-wrap: anywhere; }
    .act-changes { margin: 6px 0 0; padding: 0; list-style: none; font-size: 13px; color: var(--text); }
    .act-changes li { padding: 2px 0; overflow-wrap: anywhere; }
    .act-changes code, .act-what code { font-size: 12px; background: var(--surface-2); color: var(--text); padding: 1px 5px; border-radius: 4px; }
    .act-old { color: var(--text-2); }
    .act-tag { font-size: 11px; font-weight: 700; padding: 1px 7px; border-radius: 4px; border: 1px solid var(--border); color: var(--text-2); background: var(--surface-2); }
    .act-pages { margin-top: 20px; display: flex; justify-content: center; align-items: center; gap: 6px; flex-wrap: wrap; }
    .act-keep { display: flex; flex-wrap: wrap; gap: 10px 12px; align-items: flex-end; }
    @media (max-width: 640px) {
        .act-item { grid-template-columns: minmax(0, 1fr); padding: 12px 16px; }
        .act-filters .form-group { flex: 1 1 100%; }
        .act-filters .form-input { width: 100% !important; max-width: none !important; }
    }
</style>

<div class="page">
    <div class="act-head">
        <div>
            <h1 class="page-title">Activity log</h1>
            <p class="page-desc">Who changed what in the admin pages and through the API, newest first. Times are in <?= htmlspecialchars(str_replace('_', ' ', user_timezone())) ?>.</p>
        </div>
        <a class="btn btn-ghost" href="<?= url('admin/activity/export') . $qs() ?>">
            <i class="fas fa-download" aria-hidden="true"></i> Download CSV
        </a>
    </div>

    <form method="GET" action="<?= url('admin/activity') ?>" class="act-filters" role="search" aria-label="Filter the activity log">
        <div class="form-group">
            <label for="act-q" class="form-label">Search</label>
            <input id="act-q" name="q" type="search" class="form-input" value="<?= htmlspecialchars($filters['q'] ?? '') ?>" placeholder="An email, a file, a plan" style="width: 240px;">
        </div>
        <div class="form-group">
            <label for="act-group" class="form-label">Kind</label>
            <select id="act-group" name="group" class="form-input" style="width: auto;">
                <option value="">Everything</option>
                <?php foreach ($groups as $key => [$label]): ?>
                    <option value="<?= $key ?>" <?= ($filters['group'] ?? '') === $key ? 'selected' : '' ?>><?= htmlspecialchars($label) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group">
            <label for="act-actor" class="form-label">Who</label>
            <select id="act-actor" name="actor" class="form-input" style="width: auto; max-width: 100%;">
                <option value="">Everyone</option>
                <?php foreach ($actors as $id => $email): ?>
                    <option value="<?= (int) $id ?>" <?= (int) ($filters['actor'] ?? 0) === (int) $id ? 'selected' : '' ?>><?= htmlspecialchars($email) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <button type="submit" class="btn btn-primary">Show</button>
        <?php if ($filters): ?>
            <a href="<?= url('admin/activity') ?>" class="btn btn-ghost">Clear</a>
        <?php endif; ?>
    </form>

    <div class="card">
        <div class="card-body" style="padding: 0;">
            <?php if (!$entries): ?>
                <p style="padding: 40px 20px; margin: 0; text-align: center; color: var(--text-2);">
                    <?= $filters ? 'Nothing matches these filters.' : 'Nothing yet. Changes made in the admin pages will be listed here.' ?>
                </p>
            <?php else: ?>
                <ul class="act-list">
                    <?php foreach ($entries as $e):
                        $d = json_decode((string) $e['detail'], true) ?: [];
                        $changes = is_array($d['changes'] ?? null) ? $d['changes'] : [];
                        $notes = $d['notes'] ?? [];
                        unset($d['changes'], $d['notes'], $d['by']);
                        $who = admin_log_actor($e);
                        $name = $e['actor_name'] ?? '';
                        $target = (string) ($e['target_label'] ?? '');
                        if ($e['action'] === 'settings.saved') {
                            $target = $sectionName($e['target_id']);
                        }
                    ?>
                        <li class="act-item">
                            <div class="act-when"><time datetime="<?= iso_date($e['created_at']) ?>"><?= local_date($e['created_at'], 'j M Y, H:i') ?></time></div>
                            <div>
                                <div class="act-what">
                                    <span class="act-who"<?= $name !== '' ? ' title="' . htmlspecialchars($name) . '"' : '' ?>><?= htmlspecialchars($who) ?></span>
                                    <?= htmlspecialchars(admin_log_label($e['action'])) ?>
                                    <?php if ($target !== ''): ?><strong><?= htmlspecialchars($target) ?></strong><?php endif; ?>
                                </div>
                                <?php if ($changes || $notes): ?>
                                    <ul class="act-changes">
                                        <?php foreach ($changes as $field => $pair): ?>
                                            <li><code><?= htmlspecialchars((string) $field) ?></code>
                                                <?php if (is_array($pair)): ?>
                                                    <span class="act-old"><span class="sr-only">from </span><?= htmlspecialchars(admin_log_value($pair[0] ?? null)) ?></span>
                                                    <span aria-hidden="true">→</span><span class="sr-only">to</span> <?= htmlspecialchars(admin_log_value($pair[1] ?? null)) ?>
                                                <?php else: ?>
                                                    changed
                                                <?php endif; ?>
                                            </li>
                                        <?php endforeach; ?>
                                        <?php foreach ((array) $notes as $n): ?>
                                            <li><?= htmlspecialchars((string) $n) ?></li>
                                        <?php endforeach; ?>
                                    </ul>
                                <?php endif; ?>
                                <div class="act-meta">
                                    <?php if ($e['via'] === 'api'): ?><span class="act-tag">API</span><?php endif; ?>
                                    <?php if ($e['via'] === 'system'): ?><span class="act-tag">Automatic</span><?php endif; ?>
                                    <?php foreach ($d as $k => $v): ?>
                                        <span><?= htmlspecialchars(ucfirst(str_replace('_', ' ', (string) $k))) ?>: <?= htmlspecialchars(admin_log_value($v)) ?></span>
                                    <?php endforeach; ?>
                                    <?php if (!empty($e['ip'])): ?><span>IP <?= htmlspecialchars($e['ip']) ?></span><?php endif; ?>
                                </div>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($pages > 1): ?>
        <nav class="act-pages" aria-label="Pages">
            <?php if ($page > 1): ?>
                <a class="btn btn-ghost" href="<?= url('admin/activity') . $qs(['page' => $page - 1]) ?>">Newer</a>
            <?php endif; ?>
            <span style="font-size: 13px; color: var(--text-2);">Page <?= $page ?> of <?= $pages ?> (<?= number_format($total) ?> entries)</span>
            <?php if ($page < $pages): ?>
                <a class="btn btn-ghost" href="<?= url('admin/activity') . $qs(['page' => $page + 1]) ?>">Older</a>
            <?php endif; ?>
        </nav>
    <?php endif; ?>

    <div class="card" style="margin-top: 24px;">
        <div class="card-body">
            <h2 style="font-size: 15px; font-weight: 700; margin: 0 0 4px;">How long entries are kept</h2>
            <p style="font-size: 13px; color: var(--text-2); margin: 0 0 12px;">Older entries are deleted by the cron job. Secrets (keys, passwords) are never written here: only that they changed.</p>
            <form method="POST" action="<?= url('admin/activity/retention') ?>" class="act-keep">
                <?php csrf_field(); ?>
                <div class="form-group" style="margin: 0;">
                    <label for="act-keep" class="form-label">Keep entries for</label>
                    <select id="act-keep" name="admin_log_days" class="form-input" style="width: auto;">
                        <?php foreach ([90 => '3 months', 180 => '6 months', 365 => '1 year', 730 => '2 years', 1825 => '5 years'] as $days => $label): ?>
                            <option value="<?= $days ?>" <?= $keepDays === $days ? 'selected' : '' ?>><?= $label ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <button type="submit" class="btn btn-ghost">Save</button>
            </form>
        </div>
    </div>
</div>
<?php
$content = ob_get_clean();
require ROOT_PATH . '/views/layout.php';
