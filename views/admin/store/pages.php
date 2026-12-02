<?php ob_start(); ?>
<?php $prefix = trim((string) setting('store_page_prefix', 'p'), '/'); ?>
<div class="page">
    <div class="page-header" style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;">
        <div>
            <h1 class="page-title">Pages</h1>
            <div class="page-desc">Each page lives at <code><?= $prefix !== '' ? '/' . htmlspecialchars($prefix) . '/{slug}' : '/{slug}' ?></code>. You can change the prefix in <a href="<?= url('admin/store/settings') ?>">Store settings</a>.</div>
        </div>
        <a href="<?= url('admin/store/pages/create') ?>" class="btn btn-primary" style="white-space:nowrap;"><i class="fa-solid fa-plus" style="margin-right:6px;" aria-hidden="true"></i>New page</a>
    </div>
    <div class="card"><div class="card-body" style="padding:0;overflow-x:auto;">
        <?php if (empty($pages)): ?>
            <div style="padding:40px;text-align:center;color:var(--text-3);">No pages yet.</div>
        <?php else: ?>
            <table style="width:100%;border-collapse:collapse;font-size:14px;">
                <thead><tr style="background:var(--surface-2);text-align:left;"><th style="padding:12px 16px;">Title</th><th style="padding:12px 16px;">Address</th><th style="padding:12px 16px;">Status</th><th style="padding:12px 16px;text-align:right;"><span style="position:absolute;left:0;top:0;width:1px;height:1px;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;">Actions</span></th></tr></thead>
                <tbody>
                    <?php foreach ($pages as $pg): $u = ($prefix !== '' ? $prefix . '/' : '') . $pg['slug']; ?>
                        <tr style="border-top:1px solid var(--border);">
                            <td style="padding:12px 16px;font-weight:600;"><?= htmlspecialchars($pg['title']) ?></td>
                            <td style="padding:12px 16px;"><a href="<?= htmlspecialchars(url($u)) ?>" target="_blank" rel="noopener" style="font-family:monospace;font-size:12px;overflow-wrap:anywhere;">/<?= htmlspecialchars($u) ?></a></td>
                            <td style="padding:12px 16px;"><span class="badge <?= $pg['is_active'] ? 'badge-green' : 'badge-gray' ?>"><?= $pg['is_active'] ? 'Published' : 'Hidden' ?></span></td>
                            <td style="padding:12px 16px;text-align:right;white-space:nowrap;">
                                <a href="<?= url('admin/store/pages/edit/' . $pg['id']) ?>" class="btn btn-ghost btn-sm" aria-label="Edit <?= htmlspecialchars($pg['title']) ?>">Edit</a>
                                <form method="POST" action="<?= url('admin/store/pages/delete/' . $pg['id']) ?>" style="display:inline;" onsubmit="return confirm('Delete this page?')"><?php csrf_field(); ?><button type="submit" class="btn btn-ghost btn-sm" style="color:var(--error);" aria-label="Delete <?= htmlspecialchars($pg['title']) ?>">Delete</button></form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div></div>
</div>
<?php $content = ob_get_clean(); ?>
<?php require __DIR__ . '/../../layout.php'; ?>
