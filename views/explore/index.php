<?php ob_start(); ?>
<?php
$flashSuccess = flash_take('success');
$flashError   = flash_take('error');
// Render an icon field as a FontAwesome glyph (if it looks like a FA class) or as text/emoji.
$renderIcon = function ($icon) {
    $icon = trim((string) $icon);
    if ($icon === '') return '<i class="fas fa-rocket"></i>';
    if (strpos($icon, 'fa-') !== false) return '<i class="' . htmlspecialchars($icon) . '"></i>';
    return '<span>' . htmlspecialchars($icon) . '</span>';
};
// Prefer the uploaded icon image; fall back to the legacy text/emoji icon.
$iconSlot = function ($it) use ($renderIcon) {
    if (!empty($it['icon_image'])) return '<img src="' . url($it['icon_image']) . '" alt="" class="explore-icon-img">';
    return $renderIcon($it['icon'] ?? '');
};
?>
<div class="page" style="max-width: 1100px;">
    <div class="page-header" style="display:flex; justify-content:space-between; align-items:center; gap:16px; flex-wrap:wrap;">
        <div>
            <h1 class="page-title"><?= te('Explore more') ?></h1>
            <div class="page-desc"><?= te('Discover our other products & tools.') ?></div>
        </div>
        <?php if (!empty($isAdmin)): ?>
            <button type="button" class="btn btn-primary" onclick="exploreOpenAdd()" style="font-weight:700;">
                <i class="fas fa-plus" style="margin-right:8px;"></i> Add SaaS
            </button>
        <?php endif; ?>
    </div>

    <?php if ($flashSuccess): ?>
        <div class="card" style="border-color: var(--accent-border); background: var(--accent-soft); padding:14px 18px; margin-bottom:20px; color: var(--text); font-weight:600;">
            <i class="fas fa-check-circle" style="color: var(--accent-ink); margin-right:8px;"></i><?= htmlspecialchars($flashSuccess) ?>
        </div>
    <?php endif; ?>
    <?php if ($flashError): ?>
        <div class="card" style="border-color:#f8717155; background:rgba(248,113,113,.08); padding:14px 18px; margin-bottom:20px; color:var(--error); font-weight:600;">
            <i class="fas fa-exclamation-triangle" style="margin-right:8px;"></i><?= htmlspecialchars($flashError) ?>
        </div>
    <?php endif; ?>

    <?php if (empty($items)): ?>
        <div class="card" style="text-align:center; padding:56px 20px; color: var(--text-3);">
            <i class="fas fa-compass" aria-hidden="true" style="font-size:40px; opacity:.5; margin:0 auto 14px; display:block;"></i>
            <div style="font-size:15px; font-weight:600; color: var(--text-2);"><?= te('Nothing here yet.') ?></div>
            <?php if (!empty($isAdmin)): ?>
                <p style="margin-top:6px; font-size:13px;">Click <strong>Add SaaS</strong> to feature your first product.</p>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <div class="explore-grid">
            <?php foreach ($items as $it): ?>
                <?php $inactive = !$it['is_active']; ?>
                <div class="explore-card<?= $inactive ? ' is-inactive' : '' ?>">
                    <a href="<?= htmlspecialchars($it['url']) ?>" target="_blank" rel="noopener" class="explore-og">
                        <?php if (!empty($it['og_image'])): ?>
                            <img src="<?= htmlspecialchars(url($it['og_image'])) ?>" alt="<?= htmlspecialchars($it['name']) ?>" loading="lazy">
                        <?php else: ?>
                            <div class="explore-og-ph">
                                <?php if (!empty($it['icon_image'])): ?>
                                    <img src="<?= htmlspecialchars(url($it['icon_image'])) ?>" alt="" class="explore-og-ph-img">
                                <?php else: ?><?= $renderIcon($it['icon']) ?><?php endif; ?>
                            </div>
                        <?php endif; ?>
                        <?php if ($inactive): ?><span class="explore-badge">Hidden</span><?php endif; ?>
                    </a>
                    <div class="explore-body">
                        <div class="explore-head">
                            <span class="explore-icon"><?= $iconSlot($it) ?></span>
                            <h3 class="explore-name"><?= htmlspecialchars($it['name']) ?></h3>
                        </div>
                        <?php if (!empty($it['description'])): ?>
                            <p class="explore-desc"><?= nl2br(htmlspecialchars($it['description'])) ?></p>
                        <?php endif; ?>
                        <div class="explore-actions">
                            <a href="<?= htmlspecialchars($it['url']) ?>" target="_blank" rel="noopener" class="btn btn-primary" style="flex:1; justify-content:center;">
                                <?= te('Open') ?> <i class="fas fa-arrow-up-right-from-square" style="margin-left:6px; font-size:11px;"></i>
                            </a>
                            <?php if (!empty($isAdmin)): ?>
                                <button type="button" class="btn btn-ghost explore-mini" title="Edit"
                                    onclick='exploreOpenEdit(<?= htmlspecialchars(json_encode($it, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP), ENT_QUOTES) ?>)'>
                                    <i class="fas fa-pen"></i>
                                </button>
                                <form method="post" action="<?= url('explore/delete/' . $it['id']) ?>" onsubmit="return confirm('Remove &quot;<?= htmlspecialchars($it['name'], ENT_QUOTES) ?>&quot;?');" style="margin:0;">
                                    <?php csrf_field(); ?>
                                    <button type="submit" class="btn btn-ghost explore-mini" title="Delete" style="color:var(--error);"><i class="fas fa-trash"></i></button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<?php if (!empty($isAdmin)): ?>
<!-- Add / Edit modal (admin) -->
<div id="explore-modal" class="explore-modal-overlay" style="display:none;">
    <div class="card explore-modal" role="dialog" aria-modal="true" aria-labelledby="explore-modal-title">
        <div class="card-header" style="display:flex; justify-content:space-between; align-items:center;">
            <h3 class="card-title" id="explore-modal-title">Add SaaS</h3>
            <button type="button" class="btn btn-ghost" onclick="exploreCloseModal()" aria-label="Close" style="padding:6px 10px; min-width:32px; min-height:32px;"><i class="fas fa-times" aria-hidden="true"></i></button>
        </div>
        <form action="<?= url('explore/save') ?>" method="post" enctype="multipart/form-data" class="card-body">
            <?php csrf_field(); ?>
            <input type="hidden" name="id" id="ex-id" value="">

            <div class="form-group">
                <label for="ex-name" class="form-label" style="font-weight:700;">Product name</label>
                <input type="text" name="name" id="ex-name" class="form-input" required placeholder="e.g. HookAffiliate">
            </div>

            <div class="form-group" style="margin-top:16px;">
                <label for="ex-url" class="form-label" style="font-weight:700;">Link (opens in a new tab)</label>
                <input type="text" name="url" id="ex-url" class="form-input" required placeholder="https://yoursaas.com">
            </div>

            <div class="form-group" style="margin-top:16px;">
                <label for="ex-icon" class="form-label" style="font-weight:700;">Icon or logo <span style="font-weight:400; color:var(--text-3);">(square, 128 × 128 px or larger)</span></label>
                <input type="file" name="icon_image" id="ex-icon" class="form-input" accept="image/png,image/jpeg,image/webp,image/gif" style="padding:8px;">
                <div id="ex-icon-current" style="display:none; margin-top:10px; display:none; align-items:center; gap:10px;">
                    <img id="ex-icon-preview" src="" alt="" style="width:56px; height:56px; object-fit:contain; border-radius:12px; border:1px solid var(--border); background:var(--surface-2);">
                    <span style="font-size:11px; color:var(--text-3);">Current icon — leave the file empty to keep it.</span>
                </div>
            </div>

            <div class="form-group" style="margin-top:16px;">
                <label for="ex-description" class="form-label" style="font-weight:700;">Description</label>
                <textarea name="description" id="ex-description" class="form-input" style="min-height:90px; font-family:inherit; line-height:1.6;" placeholder="One or two lines about what it does."></textarea>
            </div>

            <div class="form-group" style="margin-top:16px;">
                <label for="ex-og" class="form-label" style="font-weight:700;">OG image <span style="font-weight:400; color:var(--text-3);">(recommended 1200 × 630 px)</span></label>
                <input type="file" name="og_image" id="ex-og" class="form-input" accept="image/png,image/jpeg,image/webp,image/gif" style="padding:8px;">
                <div id="ex-og-current" style="display:none; margin-top:10px;">
                    <div style="font-size:11px; color:var(--text-3); margin-bottom:6px;">Current image (leave the file empty to keep it):</div>
                    <img id="ex-og-preview" src="" alt="" style="width:100%; max-width:320px; aspect-ratio:1200/630; object-fit:cover; border-radius:10px; border:1px solid var(--border);">
                </div>
            </div>

            <div style="display:flex; gap:16px; margin-top:16px; align-items:flex-end;">
                <div class="form-group" style="margin:0; width:120px;">
                    <label for="ex-sort" class="form-label" style="font-weight:700;">Sort</label>
                    <input type="number" name="sort" id="ex-sort" class="form-input" value="0">
                </div>
                <label style="display:flex; align-items:center; gap:10px; cursor:pointer; padding-bottom:10px;">
                    <input type="checkbox" name="is_active" id="ex-active" value="1" checked>
                    <span style="font-weight:600; font-size:13px;">Visible to users</span>
                </label>
            </div>

            <div style="display:flex; justify-content:flex-end; gap:12px; margin-top:24px;">
                <button type="button" class="btn btn-ghost" onclick="exploreCloseModal()">Cancel</button>
                <button type="submit" class="btn btn-primary" style="font-weight:700;">Save</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<style>
    .explore-grid { display:grid; grid-template-columns:repeat(auto-fill, minmax(300px, 1fr)); gap:22px; }
    .explore-card { background: var(--surface); border:1px solid var(--border); border-radius:16px; overflow:hidden; display:flex; flex-direction:column; transition:border-color .18s, transform .18s, box-shadow .18s; }
    .explore-card:hover { border-color: var(--accent); transform:translateY(-3px); box-shadow:0 12px 28px rgba(0,0,0,.12); }
    .explore-card.is-inactive { opacity:.6; }
    .explore-og { position:relative; display:block; aspect-ratio:1200/630; background: var(--surface-2); overflow:hidden; }
    .explore-og img { width:100%; height:100%; object-fit:cover; display:block; }
    .explore-og-ph { width:100%; height:100%; display:flex; align-items:center; justify-content:center; font-size:52px; color: var(--accent-ink); opacity:.5; background:linear-gradient(135deg, var(--accent-soft), var(--surface-2)); }
    .explore-badge { position:absolute; top:10px; left:10px; background:rgba(0,0,0,.65); color:#fff; font-size:10px; font-weight:700; text-transform:uppercase; letter-spacing:.04em; padding:3px 9px; border-radius:999px; }
    .explore-body { padding:16px 18px 18px; display:flex; flex-direction:column; flex:1; }
    .explore-head { display:flex; align-items:center; gap:12px; }
    .explore-icon { width:52px; height:52px; border-radius:13px; background: var(--accent-soft); color: var(--accent-ink); display:flex; align-items:center; justify-content:center; font-size:22px; flex-shrink:0; overflow:hidden; }
    .explore-icon-img { width:100%; height:100%; object-fit:cover; display:block; }
    .explore-og-ph-img { width:100px; height:100px; object-fit:contain; border-radius:20px; }
    .explore-name { margin:0; font-size:16px; font-weight:800; color: var(--text); }
    .explore-desc { color: var(--text-2); font-size:13px; line-height:1.55; margin:10px 0 0; flex:1; }
    .explore-actions { display:flex; align-items:center; gap:8px; margin-top:16px; }
    .explore-mini { padding:9px 12px; }

    .explore-modal-overlay { position:fixed; inset:0; background:rgba(0,0,0,.6); backdrop-filter:blur(6px); z-index:10000; display:flex; align-items:flex-start; justify-content:center; padding:40px 20px; overflow-y:auto; }
    .explore-modal { width:100%; max-width:560px; margin:auto; }
</style>

<?php if (!empty($isAdmin)): ?>
<script>
    function exploreOpenAdd() {
        document.getElementById('explore-modal-title').textContent = 'Add SaaS';
        document.getElementById('ex-id').value = '';
        document.getElementById('ex-name').value = '';
        document.getElementById('ex-url').value = '';
        document.getElementById('ex-icon').value = '';
        document.getElementById('ex-description').value = '';
        document.getElementById('ex-sort').value = '0';
        document.getElementById('ex-active').checked = true;
        document.getElementById('ex-og').value = '';
        document.getElementById('ex-og-current').style.display = 'none';
        document.getElementById('ex-icon-current').style.display = 'none';
        exploreShow();
    }
    var EX_BASE = <?= json_encode(rtrim(url(''), '/') . '/') ?>;
    function exploreOpenEdit(it) {
        document.getElementById('explore-modal-title').textContent = 'Edit SaaS';
        document.getElementById('ex-id').value = it.id || '';
        document.getElementById('ex-name').value = it.name || '';
        document.getElementById('ex-url').value = it.url || '';
        document.getElementById('ex-icon').value = '';
        document.getElementById('ex-description').value = it.description || '';
        document.getElementById('ex-sort').value = (it.sort != null ? it.sort : 0);
        document.getElementById('ex-active').checked = String(it.is_active) === '1';
        document.getElementById('ex-og').value = '';
        var ogCur = document.getElementById('ex-og-current');
        if (it.og_image) { document.getElementById('ex-og-preview').src = EX_BASE + it.og_image; ogCur.style.display = 'block'; }
        else { ogCur.style.display = 'none'; }
        var icCur = document.getElementById('ex-icon-current');
        if (it.icon_image) { document.getElementById('ex-icon-preview').src = EX_BASE + it.icon_image; icCur.style.display = 'flex'; }
        else { icCur.style.display = 'none'; }
        exploreShow();
    }
    var exOpener = null;
    function exploreShow() {
        exOpener = document.activeElement;
        document.getElementById('explore-modal').style.display = 'flex';
        document.body.style.overflow = 'hidden';
        setTimeout(function () { document.getElementById('ex-name').focus(); }, 30);
    }
    function exploreCloseModal() {
        document.getElementById('explore-modal').style.display = 'none';
        document.body.style.overflow = '';
        if (exOpener && exOpener.focus) exOpener.focus();
    }
    document.addEventListener('keydown', function (e) {
        var m = document.getElementById('explore-modal');
        if (m.style.display === 'none') return;
        if (e.key === 'Escape') { exploreCloseModal(); return; }
        if (e.key === 'Tab') {
            // Keep keyboard focus inside the dialog while it's open
            var f = m.querySelectorAll('button, input, textarea, select, a[href]');
            f = Array.prototype.filter.call(f, function (el) { return !el.disabled && el.offsetParent !== null; });
            if (!f.length) return;
            if (e.shiftKey && document.activeElement === f[0]) { e.preventDefault(); f[f.length - 1].focus(); }
            else if (!e.shiftKey && document.activeElement === f[f.length - 1]) { e.preventDefault(); f[0].focus(); }
        }
    });
    document.getElementById('explore-modal').addEventListener('click', function (e) {
        if (e.target === this) exploreCloseModal();
    });
</script>
<?php endif; ?>

<?php $content = ob_get_clean(); ?>
<?php require __DIR__ . '/../layout.php'; ?>
