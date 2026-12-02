<?php
ob_start();
$human = function ($b) {
    $b = (float) $b;
    if ($b < 1024) return number_format($b) . ' B';
    if ($b < 1048576) return number_format($b / 1024, 1) . ' KB';
    if ($b < 1073741824) return number_format($b / 1048576, 1) . ' MB';
    return number_format($b / 1073741824, 2) . ' GB';
};
?>
<div class="page" style="max-width: 1320px;">

    <?php if (empty($dbFile)): ?>
        <!-- ───────── Picker mode ───────── -->
        <div class="page-header" style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px;">
            <div>
                <h1 class="page-title"><i class="fa-solid fa-database" aria-hidden="true" style="margin-right:10px; color:var(--accent-ink);"></i> SQLite explorer</h1>
                <div class="page-desc">Browse and edit SQLite databases inside the project.</div>
            </div>
            <a href="<?= url('admin/file-manager') ?>" class="btn btn-ghost"><i class="fa-solid fa-arrow-left" style="margin-right:8px;"></i> File Manager</a>
        </div>

        <?php if (!empty($error)): ?>
            <div class="sq-alert"><i class="fa-solid fa-triangle-exclamation"></i> <?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <div class="card">
            <div class="card-header"><div class="card-title">Open a database</div></div>
            <div class="card-body">
                <form method="GET" action="<?= url('admin/sqlite-explorer') ?>" style="display:flex; gap:10px; margin-bottom:22px; flex-wrap:wrap;">
                    <input type="text" name="file" class="form-input" style="flex:1; min-width:240px;" placeholder="relative/path/to/database.sqlite">
                    <button type="submit" class="btn btn-primary"><i class="fa-solid fa-folder-open" style="margin-right:8px;"></i>Open</button>
                </form>
                <?php if (empty($databases)): ?>
                    <div class="sq-empty"><i class="fa-regular fa-folder-open"></i><div>No <code>.sqlite</code> / <code>.db</code> files found in the project.</div></div>
                <?php else: ?>
                    <div class="sq-eyebrow">Found in project · <?= count($databases) ?></div>
                    <div style="display:grid; grid-template-columns:repeat(auto-fill, minmax(320px,1fr)); gap:10px;">
                        <?php foreach ($databases as $db): ?>
                            <a class="sq-db-card" href="<?= url('admin/sqlite-explorer?file=' . urlencode($db['path'])) ?>">
                                <div class="sq-db-icon"><i class="fa-solid fa-database"></i></div>
                                <div style="min-width:0;">
                                    <div class="sq-db-name"><?= htmlspecialchars(basename($db['path'])) ?></div>
                                    <div class="sq-db-path"><?= htmlspecialchars($db['path']) ?></div>
                                </div>
                                <div class="sq-db-size"><?= $human($db['size']) ?></div>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    <?php else: ?>
        <!-- ───────── Explorer mode ───────── -->
        <div class="sq-topbar">
            <div class="sq-topbar-id">
                <div class="sq-db-icon lg"><i class="fa-solid fa-database"></i></div>
                <div style="min-width:0;">
                    <div class="sq-topbar-name"><?= htmlspecialchars(basename($dbFile)) ?></div>
                    <div class="sq-topbar-meta">
                        <span title="<?= htmlspecialchars($dbFile) ?>"><i class="fa-regular fa-folder"></i> <?= htmlspecialchars($dbFile) ?></span>
                        <span><i class="fa-regular fa-hard-drive"></i> <?= $human($size) ?></span>
                        <span><i class="fa-solid fa-table"></i> <?= count($tables) ?> object<?= count($tables) === 1 ? '' : 's' ?></span>
                        <?php if (!empty($large)): ?>
                            <span style="color:var(--accent-ink);" title="Row counts are computed on demand and browsing uses fast cursor paging."><i class="fa-solid fa-bolt"></i> large DB — counts on demand</span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <a href="<?= url('admin/file-manager') ?>" class="btn btn-ghost"><i class="fa-solid fa-arrow-left" style="margin-right:8px;"></i> File Manager</a>
        </div>

        <?php if (!empty($error)): ?>
            <div class="sq-alert"><i class="fa-solid fa-triangle-exclamation"></i> <?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <div class="sq-shell">
            <aside class="sq-sidebar">
                <div class="sq-side-search">
                    <i class="fa-solid fa-magnifying-glass"></i>
                    <input type="text" id="sqFilter" placeholder="Filter tables…" autocomplete="off">
                </div>
                <div class="sq-side-list" id="sqTableList">
                    <?php if (empty($tables)): ?>
                        <div class="sq-empty sm"><i class="fa-solid fa-table"></i><div>No tables yet. Create one in the SQL tab.</div></div>
                    <?php else: ?>
                        <?php foreach ($tables as $t): ?>
                            <button type="button" class="sq-table-item" data-table="<?= htmlspecialchars($t['name']) ?>" data-name="<?= htmlspecialchars(strtolower($t['name'])) ?>">
                                <i class="fa-solid <?= $t['type'] === 'view' ? 'fa-eye' : 'fa-table' ?> sq-ti-icon"></i>
                                <span class="sq-ti-name"><?= htmlspecialchars($t['name']) ?></span>
                                <span class="sq-count"><?= $t['rows'] === null ? '–' : number_format($t['rows']) ?></span>
                            </button>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </aside>

            <section class="sq-main">
                <div class="sq-tabs">
                    <button type="button" class="sq-tab active" data-tab="browse"><i class="fa-solid fa-table-list"></i> Browse</button>
                    <button type="button" class="sq-tab" data-tab="structure"><i class="fa-solid fa-sitemap"></i> Structure</button>
                    <button type="button" class="sq-tab" data-tab="sql"><i class="fa-solid fa-terminal"></i> SQL</button>
                </div>

                <!-- Browse -->
                <div id="sqBrowse" class="sq-pane">
                    <div class="sq-toolbar">
                        <div class="sq-toolbar-title" id="sqTableTitle"><i class="fa-solid fa-table" style="color:var(--text-3); margin-right:8px;"></i>Select a table</div>
                        <div style="display:flex; gap:8px; align-items:center;">
                            <button type="button" id="sqReload" class="btn btn-ghost btn-sm" title="Reload"><i class="fa-solid fa-rotate-right"></i></button>
                            <button type="button" id="sqAddRow" class="btn btn-primary btn-sm" style="display:none;"><i class="fa-solid fa-plus" style="margin-right:6px;"></i>Add row</button>
                        </div>
                    </div>
                    <div id="sqRowsWrap" class="sq-gridwrap">
                        <div class="sq-empty"><i class="fa-solid fa-arrow-left"></i><div>Pick a table on the left to view its rows.</div></div>
                    </div>
                    <div id="sqPager" class="sq-pager"></div>
                </div>

                <!-- Structure -->
                <div id="sqStructure" class="sq-pane" style="display:none;"></div>

                <!-- SQL -->
                <div id="sqSql" class="sq-pane" style="display:none;">
                    <div class="sq-sqlbar">
                        <span class="sq-hint"><kbd>Ctrl</kbd>+<kbd>Enter</kbd> to run · one statement · SELECT/PRAGMA → grid, writes/DDL → affected rows</span>
                        <div style="display:flex; gap:8px;">
                            <button type="button" id="sqlClear" class="btn btn-ghost btn-sm">Clear</button>
                            <button type="button" id="sqlRun" class="btn btn-primary btn-sm"><i class="fa-solid fa-play" style="margin-right:6px;"></i>Run</button>
                        </div>
                    </div>
                    <textarea id="sqlInput" class="sq-sql-input" spellcheck="false" placeholder="SELECT name, type FROM sqlite_master;"></textarea>
                    <div id="sqlResult" style="margin-top:14px;"></div>
                </div>
            </section>
        </div>
    <?php endif; ?>
</div>

<!-- Row editor modal -->
<div id="sqRowModal" class="sq-modal-backdrop">
    <div class="sq-modal-card">
        <div class="sq-modal-head">
            <h3 id="sqRowModalTitle">Edit row</h3>
            <button type="button" class="sq-x" onclick="sqCloseModal('sqRowModal')"><i class="fa-solid fa-xmark"></i></button>
        </div>
        <div class="sq-modal-body" id="sqRowFields"></div>
        <div class="sq-modal-foot">
            <button type="button" class="btn btn-ghost" onclick="sqCloseModal('sqRowModal')">Cancel</button>
            <button type="button" class="btn btn-primary" id="sqRowSave"><i class="fa-solid fa-floppy-disk" style="margin-right:6px;"></i>Save</button>
        </div>
    </div>
</div>

<!-- Cell value viewer -->
<div id="sqCellModal" class="sq-modal-backdrop">
    <div class="sq-modal-card">
        <div class="sq-modal-head">
            <h3 id="sqCellTitle">Value</h3>
            <button type="button" class="sq-x" onclick="sqCloseModal('sqCellModal')"><i class="fa-solid fa-xmark"></i></button>
        </div>
        <div class="sq-modal-body"><pre id="sqCellValue" class="sq-cellpre"></pre></div>
        <div class="sq-modal-foot">
            <span id="sqCellMeta" style="margin-right:auto; font-size:12px; color:var(--text-3);"></span>
            <button type="button" class="btn btn-ghost" id="sqCellCopy"><i class="fa-regular fa-copy" style="margin-right:6px;"></i>Copy</button>
            <button type="button" class="btn btn-primary" onclick="sqCloseModal('sqCellModal')">Close</button>
        </div>
    </div>
</div>

<!-- Structure / DDL modal -->
<div id="sqDdlModal" class="sq-modal-backdrop">
    <div class="sq-modal-card" style="max-width:480px;">
        <div class="sq-modal-head">
            <h3 id="sqDdlTitle">Structure</h3>
            <button type="button" class="sq-x" onclick="sqCloseModal('sqDdlModal')"><i class="fa-solid fa-xmark"></i></button>
        </div>
        <div class="sq-modal-body" id="sqDdlBody"></div>
        <div class="sq-modal-foot">
            <button type="button" class="btn btn-ghost" onclick="sqCloseModal('sqDdlModal')">Cancel</button>
            <button type="button" class="btn btn-primary" id="sqDdlSave"><i class="fa-solid fa-check" style="margin-right:6px;"></i>Apply</button>
        </div>
    </div>
</div>

<div id="sqToast" class="sq-toast"></div>

<style>
    .sq-eyebrow { font-size:11px; color:var(--text-3); margin-bottom:12px; text-transform:uppercase; letter-spacing:.06em; font-weight:700; }
    .sq-alert { display:flex; align-items:center; gap:10px; background:color-mix(in srgb, var(--error) 8%, transparent); color:var(--error); border:1px solid color-mix(in srgb, var(--error) 30%, transparent); border-radius:10px; padding:12px 16px; margin-bottom:18px; font-size:13px; }
    .sq-empty { display:flex; flex-direction:column; align-items:center; gap:12px; padding:48px 24px; color:var(--text-3); text-align:center; }
    .sq-empty i { font-size:30px; opacity:.5; }
    .sq-empty.sm { padding:28px 16px; font-size:13px; }
    .sq-empty.sm i { font-size:22px; }

    /* Picker cards */
    .sq-db-card { display:flex; align-items:center; gap:14px; padding:14px 16px; border:1px solid var(--border); border-radius:12px; text-decoration:none; color:var(--text); background:var(--surface); transition:all .15s; }
    .sq-db-card:hover { border-color:var(--accent); transform:translateY(-2px); box-shadow:0 8px 20px color-mix(in srgb, var(--accent) 12%, transparent); }
    .sq-db-icon { width:42px; height:42px; flex-shrink:0; border-radius:10px; display:flex; align-items:center; justify-content:center; background:var(--accent-soft); color:var(--accent-ink); font-size:18px; }
    .sq-db-icon.lg { width:50px; height:50px; font-size:22px; border-radius:12px; }
    .sq-db-name { font-weight:700; font-size:14px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
    .sq-db-path { font-size:11px; color:var(--text-3); white-space:nowrap; overflow:hidden; text-overflow:ellipsis; font-family:'Fira Code',monospace; }
    .sq-db-size { margin-left:auto; font-size:12px; color:var(--text-3); white-space:nowrap; }

    /* Topbar */
    .sq-topbar { display:flex; justify-content:space-between; align-items:center; gap:16px; flex-wrap:wrap; background:var(--surface); border:1px solid var(--border); border-radius:14px; padding:16px 20px; margin-bottom:18px; }
    .sq-topbar-id { display:flex; align-items:center; gap:14px; min-width:0; }
    .sq-topbar-name { font-size:18px; font-weight:800; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
    .sq-topbar-meta { display:flex; gap:16px; flex-wrap:wrap; font-size:12px; color:var(--text-3); margin-top:3px; }
    .sq-topbar-meta span { display:inline-flex; align-items:center; gap:5px; max-width:520px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
    .sq-topbar-meta i { opacity:.7; }

    /* Shell */
    .sq-shell { display:flex; gap:18px; align-items:flex-start; }
    .sq-sidebar { width:270px; flex-shrink:0; background:var(--surface); border:1px solid var(--border); border-radius:14px; overflow:hidden; display:flex; flex-direction:column; max-height:78vh; }
    .sq-side-search { display:flex; align-items:center; gap:8px; padding:12px 14px; border-bottom:1px solid var(--border); color:var(--text-3); }
    .sq-side-search input { flex:1; border:none; background:none; outline:none; color:var(--text); font-size:13px; font-family:inherit; }
    .sq-side-list { overflow-y:auto; }
    .sq-table-item { width:100%; display:flex; align-items:center; gap:10px; padding:11px 14px; background:none; border:none; border-left:3px solid transparent; cursor:pointer; color:var(--text); font-size:13px; text-align:left; font-family:inherit; transition:background .12s; }
    .sq-table-item:hover { background:var(--surface-2); }
    .sq-table-item.active { background:var(--accent-soft); border-left-color:var(--accent); color:var(--accent-ink); font-weight:600; }
    .sq-ti-icon { color:var(--text-3); font-size:12px; width:14px; text-align:center; flex-shrink:0; }
    .sq-table-item.active .sq-ti-icon { color:var(--accent-ink); }
    .sq-ti-name { flex:1; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
    .sq-count { font-size:11px; color:var(--text-3); background:var(--surface-2); padding:1px 9px; border-radius:10px; font-variant-numeric:tabular-nums; }
    .sq-table-item.active .sq-count { color:var(--accent-ink); background:color-mix(in srgb, var(--accent) 14%, transparent); }

    /* Main */
    .sq-main { flex:1; min-width:0; background:var(--surface); border:1px solid var(--border); border-radius:14px; padding:6px 18px 18px; }
    .sq-tabs { display:flex; gap:4px; margin-bottom:16px; border-bottom:1px solid var(--border); }
    .sq-tab { display:inline-flex; align-items:center; gap:7px; background:none; border:none; border-bottom:2px solid transparent; padding:13px 14px; cursor:pointer; color:var(--text-2); font-weight:600; font-size:14px; font-family:inherit; }
    .sq-tab:hover { color:var(--text); }
    .sq-tab.active { color:var(--accent-ink); border-bottom-color:var(--accent); }
    .sq-toolbar { display:flex; justify-content:space-between; align-items:center; gap:10px; margin-bottom:12px; flex-wrap:wrap; }
    .sq-toolbar-title { font-weight:700; font-size:16px; display:flex; align-items:center; }
    .btn-sm { padding:7px 12px !important; font-size:13px !important; }

    /* Grid */
    .sq-gridwrap { overflow:auto; border:1px solid var(--border); border-radius:10px; max-height:62vh; }
    table.sq-grid { width:100%; border-collapse:separate; border-spacing:0; font-size:13px; white-space:nowrap; }
    table.sq-grid th, table.sq-grid td { padding:9px 13px; border-bottom:1px solid var(--border); text-align:left; }
    table.sq-grid td { max-width:360px; overflow:hidden; text-overflow:ellipsis; color:var(--text); }
    table.sq-grid th { background:var(--surface-2); position:sticky; top:0; z-index:2; font-weight:700; color:var(--text-2); white-space:nowrap; }
    table.sq-grid th.sortable { cursor:pointer; user-select:none; }
    table.sq-grid th.sortable:hover { color:var(--accent-ink); }
    .sq-th-type { font-weight:400; font-size:10px; color:var(--text-3); margin-top:1px; }
    .sq-sort-ar { margin-left:5px; color:var(--accent-ink); font-size:10px; }
    table.sq-grid tbody tr:nth-child(even) td { background:color-mix(in srgb, var(--surface-2) 45%, transparent); }
    table.sq-grid tbody tr:hover td { background:var(--surface-2); }
    table.sq-grid td.cell { cursor:pointer; }
    table.sq-grid td.cell:hover { color:var(--accent-ink); }
    .sq-null { color:var(--text-3); font-style:italic; opacity:.8; }
    .sq-pk { color:var(--accent-ink); font-size:9px; font-weight:800; margin-left:5px; vertical-align:middle; letter-spacing:.04em; }
    .sq-actions { text-align:right; white-space:nowrap; position:sticky; right:0; background:var(--surface); box-shadow:-6px 0 8px -6px rgba(0,0,0,.15); }
    table.sq-grid tbody tr:hover .sq-actions { background:var(--surface-2); }
    .sq-act { width:30px; height:30px; border-radius:8px; border:1px solid var(--border); background:var(--surface); color:var(--text-2); cursor:pointer; display:inline-flex; align-items:center; justify-content:center; font-size:12px; transition:all .12s; margin-left:5px; }
    .sq-act:hover { background:var(--accent-soft); border-color:var(--accent); color:var(--accent-ink); }
    .sq-act.danger:hover { background:color-mix(in srgb, var(--error) 12%, transparent); border-color:var(--error); color:var(--error); }
    .sq-special { color:var(--text-3); font-style:italic; font-size:12px; }
    table.sq-grid td.cell .sq-special { color:var(--accent-ink); }
    .sq-locked { padding:10px 12px; border:1px dashed var(--border); border-radius:9px; background:var(--surface-2); color:var(--text-3); font-size:12px; font-style:italic; }
    #sqCount { font-style:normal; }

    .sq-pager { display:flex; justify-content:space-between; align-items:center; margin-top:12px; font-size:13px; color:var(--text-3); gap:10px; flex-wrap:wrap; }
    .sq-pager-btns { display:flex; align-items:center; gap:4px; }
    .sq-pager-btns input { width:50px; text-align:center; padding:6px; border:1px solid var(--border); border-radius:7px; background:var(--surface); color:var(--text); font-family:inherit; }

    /* Structure */
    .sq-struct-meta { display:flex; gap:18px; flex-wrap:wrap; font-size:12px; color:var(--text-3); margin-bottom:14px; }
    .sq-badge { display:inline-flex; align-items:center; gap:5px; padding:3px 10px; border-radius:20px; font-size:11px; font-weight:600; background:var(--surface-2); color:var(--text-2); }
    .sq-badge.ok { background:color-mix(in srgb, var(--accent) 12%, transparent); color:var(--accent-ink); }
    .sq-code { background:var(--surface-2); border:1px solid var(--border); border-radius:10px; padding:14px 16px; font-family:'Fira Code',monospace; font-size:12px; white-space:pre-wrap; word-break:break-word; color:var(--text); margin-top:14px; line-height:1.6; }

    /* SQL */
    .sq-sqlbar { display:flex; justify-content:space-between; align-items:center; gap:10px; margin-bottom:10px; flex-wrap:wrap; }
    .sq-hint { font-size:11px; color:var(--text-3); }
    .sq-hint kbd { background:var(--surface-2); border:1px solid var(--border); border-radius:5px; padding:1px 6px; font-size:10px; font-family:inherit; }
    .sq-sql-input { width:100%; min-height:150px; padding:14px; border:1px solid var(--border); border-radius:10px; background:var(--surface-2); color:var(--text); font-family:'Fira Code','Courier New',monospace; font-size:13px; resize:vertical; outline:none; line-height:1.6; }
    .sq-sql-input:focus { border-color:var(--accent); box-shadow:0 0 0 3px var(--accent-soft); }
    .sq-result-ok { display:flex; align-items:center; gap:8px; padding:14px 16px; border-radius:10px; background:color-mix(in srgb, var(--accent) 8%, transparent); color:var(--accent-ink); font-weight:600; border:1px solid color-mix(in srgb, var(--accent) 24%, transparent); }
    .sq-result-err { display:flex; align-items:flex-start; gap:8px; padding:14px 16px; border-radius:10px; background:color-mix(in srgb, var(--error) 8%, transparent); color:var(--error); border:1px solid color-mix(in srgb, var(--error) 24%, transparent); font-size:13px; }

    /* Spinner / loading */
    .sq-loading { display:flex; align-items:center; justify-content:center; gap:10px; padding:44px; color:var(--text-3); font-size:13px; }
    .sq-spin { width:16px; height:16px; border:2px solid var(--border); border-top-color:var(--accent); border-radius:50%; animation:sqspin .7s linear infinite; }
    @keyframes sqspin { to { transform:rotate(360deg); } }

    /* Modals */
    .sq-modal-backdrop { display:none; position:fixed; inset:0; background:rgba(0,0,0,.55); backdrop-filter:blur(3px); z-index:1000; align-items:center; justify-content:center; padding:20px; }
    .sq-modal-card { background:var(--surface); border:1px solid var(--border); border-radius:16px; width:100%; max-width:600px; max-height:88vh; display:flex; flex-direction:column; box-shadow:0 24px 60px rgba(0,0,0,.35); }
    .sq-modal-head { padding:18px 22px; border-bottom:1px solid var(--border); display:flex; align-items:center; justify-content:space-between; }
    .sq-modal-head h3 { font-size:16px; font-weight:700; margin:0; }
    .sq-x { background:none; border:none; color:var(--text-3); cursor:pointer; font-size:18px; width:30px; height:30px; border-radius:8px; }
    .sq-x:hover { background:var(--surface-2); color:var(--text); }
    .sq-modal-body { padding:20px 22px; overflow-y:auto; }
    .sq-modal-foot { padding:14px 22px; background:var(--surface-2); border-top:1px solid var(--border); display:flex; justify-content:flex-end; align-items:center; gap:10px; border-radius:0 0 16px 16px; }
    .sq-field { margin-bottom:16px; }
    .sq-field > label { display:block; font-size:12px; font-weight:700; color:var(--text-2); margin-bottom:7px; }
    .sq-fieldhead { display:flex; justify-content:space-between; align-items:center; gap:8px; margin-bottom:7px; }
    .sq-fieldname { font-size:12.5px; font-weight:700; color:var(--text); display:flex; align-items:center; gap:7px; min-width:0; overflow:hidden; }
    .sq-fieldname > span.t { white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
    .sq-fieldtype { font-weight:600; font-size:10px; color:var(--text-3); background:var(--surface-2); padding:2px 7px; border-radius:5px; text-transform:uppercase; letter-spacing:.03em; flex-shrink:0; }
    .sq-nullbtn { font-size:10px; font-weight:800; letter-spacing:.05em; color:var(--text-3); background:var(--surface-2); border:1px solid var(--border); border-radius:6px; padding:3px 11px; cursor:pointer; transition:all .12s; flex-shrink:0; }
    .sq-nullbtn:hover { color:var(--text); border-color:var(--text-3); }
    .sq-field.is-null .sq-nullbtn { background:var(--accent-soft); border-color:var(--accent); color:var(--accent-ink); }
    .sq-val { width:100%; padding:10px 12px; border:1px solid var(--border); border-radius:9px; background:var(--surface-2); color:var(--text); font-family:'Fira Code','Courier New',monospace; font-size:13px; line-height:1.5; outline:none; transition:border-color .12s, box-shadow .12s; }
    textarea.sq-val { resize:vertical; min-height:46px; overflow:hidden; display:block; }
    .sq-val:focus { border-color:var(--accent); box-shadow:0 0 0 3px var(--accent-soft); }
    .sq-val:disabled { cursor:not-allowed; }
    .sq-field.is-null .sq-val { opacity:.4; }
    .sq-field.is-null .sq-val::placeholder { color:var(--accent-ink); opacity:.9; }
    .sq-cellpre { margin:0; white-space:pre-wrap; word-break:break-word; font-family:'Fira Code',monospace; font-size:13px; color:var(--text); max-height:60vh; overflow:auto; line-height:1.6; }

    .sq-toast { position:fixed; bottom:24px; right:24px; display:flex; align-items:center; gap:9px; background:var(--text); color:var(--surface); padding:13px 18px; border-radius:10px; font-size:13px; font-weight:500; z-index:1100; opacity:0; transform:translateY(12px); transition:all .25s; pointer-events:none; max-width:420px; box-shadow:0 10px 30px rgba(0,0,0,.25); }
    .sq-toast.show { opacity:1; transform:translateY(0); }
    .sq-toast.error { background:var(--error); color:#fff; }

    @media (max-width: 900px) {
        .sq-shell { flex-direction:column; }
        .sq-sidebar { width:100%; max-height:300px; }
    }
</style>

<?php if (!empty($dbFile)): ?>
<script>
(function () {
    const SQ = {
        file: <?= json_encode($dbFile) ?>,
        csrf: <?= json_encode(csrf()) ?>,
        url: {
            rows: <?= json_encode(url('admin/sqlite-explorer/rows')) ?>,
            row: <?= json_encode(url('admin/sqlite-explorer/row')) ?>,
            exec: <?= json_encode(url('admin/sqlite-explorer/exec')) ?>,
            tables: <?= json_encode(url('admin/sqlite-explorer/tables')) ?>,
            count: <?= json_encode(url('admin/sqlite-explorer/count')) ?>,
        }
    };
    let STATE = {
        table: null, columns: [], keyMode: 'none', keyCols: [], editable: false, sort: '', dir: 'asc', createSql: '', isView: false,
        mode: 'page', page: 1, total: null, perPage: 50,
        firstCursor: null, lastCursor: null, hasNext: false, hasPrev: false, pageNum: 1,
    };

    const $ = (id) => document.getElementById(id);
    const esc = (s) => { const d = document.createElement('div'); d.textContent = (s === null ? '' : String(s)); return d.innerHTML; };
    const fmt = (n) => Number(n).toLocaleString();
    const spinner = (label) => '<div class="sq-loading"><div class="sq-spin"></div>' + (label || 'Loading…') + '</div>';
    function humanBytes(n) {
        n = Number(n) || 0;
        if (n < 1024) return n + ' B';
        if (n < 1048576) return (n / 1024).toFixed(1) + ' KB';
        if (n < 1073741824) return (n / 1048576).toFixed(1) + ' MB';
        return (n / 1073741824).toFixed(2) + ' GB';
    }
    // A cell value may be a scalar, null, or a marker object the server sends for oversized/binary
    // values: {__t:'blob'|'big', n:bytes, v?:preview}.
    function cellInfo(v) {
        if (v === null || v === undefined) return { kind: 'null' };
        if (typeof v === 'object') {
            if (v.__t === 'blob') return { kind: 'blob', label: '[BLOB ' + humanBytes(v.n) + ']' };
            return { kind: 'big', label: '[' + humanBytes(v.n) + ' — truncated]', preview: String(v.v || ''), bytes: v.n };
        }
        return { kind: 'val', text: String(v) };
    }
    // Render one cell value into a <td>. Click opens the viewer (full value, or a preview for big cells).
    function renderCell(td, colName, v) {
        const info = cellInfo(v);
        if (info.kind === 'null') { td.innerHTML = '<span class="sq-null">NULL</span>'; return; }
        if (info.kind === 'blob') { td.innerHTML = '<span class="sq-special">' + esc(info.label) + '</span>'; return; }
        if (info.kind === 'big') {
            td.className = 'cell'; td.innerHTML = '<span class="sq-special">' + esc(info.label) + '</span>'; td.title = 'Click to preview (truncated)';
            td.addEventListener('click', () => viewCell(colName, info.preview, 'Preview — full value is ' + humanBytes(info.bytes) + ' (truncated). Use SQL substr() to read more.'));
            return;
        }
        td.className = 'cell'; td.textContent = info.text; td.title = 'Click to view';
        td.addEventListener('click', () => viewCell(colName, info.text));
    }
    const errorEmpty = (msg) => '<div class="sq-empty"><i class="fa-solid fa-triangle-exclamation"></i><div>' + esc(msg) + '</div></div>';

    function toast(msg, isErr) {
        const t = $('sqToast');
        t.innerHTML = '<i class="fa-solid ' + (isErr ? 'fa-circle-exclamation' : 'fa-circle-check') + '"></i>' + esc(msg);
        t.className = 'sq-toast show' + (isErr ? ' error' : '');
        clearTimeout(t._t); t._t = setTimeout(() => { t.className = 'sq-toast'; }, isErr ? 4500 : 2400);
    }

    async function api(url, opts) {
        const res = await fetch(url, opts);
        let data; try { data = await res.json(); } catch (e) { throw new Error('Bad server response'); }
        if (!res.ok || data.error) throw new Error(data.error || ('HTTP ' + res.status));
        return data;
    }
    function postForm(url, fields) {
        const fd = new FormData();
        fd.append('_csrf', SQ.csrf); fd.append('file', SQ.file);
        for (const k in fields) fd.append(k, fields[k]);
        return api(url, { method: 'POST', body: fd });
    }

    // ── Tabs ──
    document.querySelectorAll('.sq-tab').forEach(tab => {
        tab.addEventListener('click', () => {
            document.querySelectorAll('.sq-tab').forEach(t => t.classList.remove('active'));
            tab.classList.add('active');
            ['browse', 'structure', 'sql'].forEach(p => {
                $('sq' + p.charAt(0).toUpperCase() + p.slice(1)).style.display = tab.dataset.tab === p ? 'block' : 'none';
            });
            if (tab.dataset.tab === 'structure') renderStructure();
        });
    });

    // ── Sidebar ──
    $('sqFilter').addEventListener('input', (e) => {
        const q = e.target.value.toLowerCase();
        document.querySelectorAll('.sq-table-item').forEach(b => {
            b.style.display = b.dataset.name.includes(q) ? 'flex' : 'none';
        });
    });
    function wireTableList() {
        document.querySelectorAll('.sq-table-item').forEach(btn => btn.addEventListener('click', () => selectTable(btn.dataset.table)));
    }
    async function refreshTableList() {
        try {
            const data = await api(SQ.url.tables + '?file=' + encodeURIComponent(SQ.file));
            const list = $('sqTableList'); list.innerHTML = '';
            if (!data.tables.length) { list.innerHTML = '<div class="sq-empty sm"><i class="fa-solid fa-table"></i><div>No tables.</div></div>'; return; }
            data.tables.forEach(t => {
                const b = document.createElement('button');
                b.type = 'button'; b.className = 'sq-table-item' + (t.name === STATE.table ? ' active' : '');
                b.dataset.table = t.name; b.dataset.name = t.name.toLowerCase();
                b.innerHTML = '<i class="fa-solid ' + (t.type === 'view' ? 'fa-eye' : 'fa-table') + ' sq-ti-icon"></i><span class="sq-ti-name">' + esc(t.name) + '</span><span class="sq-count">' + (t.rows === null ? '–' : fmt(t.rows)) + '</span>';
                b.addEventListener('click', () => selectTable(t.name));
                list.appendChild(b);
            });
        } catch (e) { toast(e.message, true); }
    }

    function selectTable(name) {
        STATE.table = name; STATE.sort = ''; STATE.dir = 'asc';
        STATE.page = 1; STATE.pageNum = 1; STATE.firstCursor = null; STATE.lastCursor = null; STATE.mode = 'page'; STATE.total = null;
        document.querySelectorAll('.sq-table-item').forEach(b => b.classList.toggle('active', b.dataset.table === name));
        document.querySelector('.sq-tab[data-tab="browse"]').click(); // ensure Browse tab is visible
        loadRows('reset');
    }

    // nav: 'reset' | 'next' | 'prev' | <page number>
    async function loadRows(nav) {
        nav = nav || 'reset';
        const wrap = $('sqRowsWrap');
        wrap.innerHTML = spinner();
        $('sqTableTitle').innerHTML = '<i class="fa-solid fa-table" style="color:var(--accent-ink); margin-right:8px;"></i>' + esc(STATE.table);

        let q = SQ.url.rows + '?file=' + encodeURIComponent(SQ.file) + '&table=' + encodeURIComponent(STATE.table) +
            (STATE.sort ? '&sort=' + encodeURIComponent(STATE.sort) + '&dir=' + STATE.dir : '');
        if (nav === 'reset') {
            q += '&page=1';
        } else if (STATE.mode === 'cursor') {
            if (nav === 'next') q += '&cdir=next&cursor=' + encodeURIComponent(STATE.lastCursor);
            else if (nav === 'prev') q += '&cdir=prev&cursor=' + encodeURIComponent(STATE.firstCursor);
            else if (nav === 'stay') q += '&cdir=next&cursor=' + encodeURIComponent(STATE.firstCursor !== null ? (Number(STATE.firstCursor) - 1) : '');
            else q += '&page=1';
        } else {
            const target = (nav === 'stay') ? STATE.page : (nav === 'next') ? STATE.page + 1 : (nav === 'prev') ? STATE.page - 1 : (typeof nav === 'number' ? nav : 1);
            q += '&page=' + Math.max(1, target);
        }

        try {
            const data = await api(q);
            STATE.columns = data.columns; STATE.keyMode = data.keyMode; STATE.keyCols = data.keyCols;
            STATE.editable = data.editable; STATE.createSql = data.createSql || '';
            STATE.isView = /^\s*CREATE\s+VIEW/i.test(STATE.createSql);
            STATE.mode = data.mode; STATE.perPage = data.perPage; STATE.total = (data.total === undefined ? null : data.total);
            STATE.hasNext = !!data.hasNext; STATE.hasPrev = !!data.hasPrev;
            if (data.mode === 'cursor') {
                STATE.firstCursor = data.firstCursor; STATE.lastCursor = data.lastCursor;
                STATE.pageNum = (nav === 'reset') ? 1 : (nav === 'next') ? STATE.pageNum + 1 : (nav === 'prev') ? Math.max(1, STATE.pageNum - 1) : STATE.pageNum;
            } else {
                STATE.page = data.page;
            }
            $('sqAddRow').style.display = data.editable ? 'inline-flex' : 'none';
            renderGrid(data);
        } catch (e) { wrap.innerHTML = errorEmpty(e.message); }
    }

    function renderGrid(data) {
        const wrap = $('sqRowsWrap');
        if (!data.rows.length) { wrap.innerHTML = '<div class="sq-empty"><i class="fa-regular fa-rectangle-list"></i><div>No rows in this table.</div></div>'; $('sqPager').innerHTML = '<span>0 rows</span>'; return; }
        const tbl = document.createElement('table'); tbl.className = 'sq-grid';
        const thead = document.createElement('thead'); const htr = document.createElement('tr');
        data.columns.forEach(c => {
            const th = document.createElement('th'); th.className = 'sortable';
            const arrow = data.sort === c.name ? ' <span class="sq-sort-ar">' + (data.dir === 'desc' ? '▼' : '▲') + '</span>' : '';
            th.innerHTML = esc(c.name) + (c.pk ? '<span class="sq-pk">PK</span>' : '') + arrow + '<div class="sq-th-type">' + esc(c.type || '') + '</div>';
            th.addEventListener('click', () => {
                STATE.dir = (STATE.sort === c.name && STATE.dir === 'asc') ? 'desc' : 'asc';
                STATE.sort = c.name; STATE.page = 1; STATE.pageNum = 1; loadRows('reset');
            });
            htr.appendChild(th);
        });
        if (data.editable) { const th = document.createElement('th'); th.className = 'sq-actions'; htr.appendChild(th); }
        thead.appendChild(htr); tbl.appendChild(thead);

        const tbody = document.createElement('tbody');
        data.rows.forEach(row => {
            const tr = document.createElement('tr');
            data.columns.forEach(c => {
                const td = document.createElement('td');
                renderCell(td, c.name, row[c.name]);
                tr.appendChild(td);
            });
            if (data.editable) {
                const td = document.createElement('td'); td.className = 'sq-actions';
                const edit = document.createElement('button'); edit.className = 'sq-act'; edit.title = 'Edit row'; edit.innerHTML = '<i class="fa-solid fa-pen"></i>';
                edit.addEventListener('click', () => openRowModal('update', row));
                const del = document.createElement('button'); del.className = 'sq-act danger'; del.title = 'Delete row'; del.innerHTML = '<i class="fa-solid fa-trash-can"></i>';
                del.addEventListener('click', () => deleteRow(row));
                td.appendChild(edit); td.appendChild(del); tr.appendChild(td);
            }
            tbody.appendChild(tr);
        });
        tbl.appendChild(tbody);
        wrap.innerHTML = ''; wrap.appendChild(tbl);
        renderPager(data);
    }

    function renderPager(data) {
        const p = $('sqPager');
        const totalKnown = data.total !== null && data.total !== undefined;

        // Numbered pager — small DBs (offset mode with a known total): jump + Last.
        if (data.mode === 'page' && totalKnown) {
            const pages = Math.max(1, Math.ceil(data.total / data.perPage));
            const from = data.total ? (data.page - 1) * data.perPage + 1 : 0;
            const to = Math.min(data.page * data.perPage, data.total);
            p.innerHTML =
                '<span><b>' + fmt(from) + '–' + fmt(to) + '</b> of <b>' + fmt(data.total) + '</b> rows</span>' +
                '<span class="sq-pager-btns">' +
                '<button class="btn btn-ghost btn-sm" id="sqFirst" ' + (data.page <= 1 ? 'disabled' : '') + '><i class="fa-solid fa-angles-left"></i></button>' +
                '<button class="btn btn-ghost btn-sm" id="sqPrev" ' + (data.page <= 1 ? 'disabled' : '') + '><i class="fa-solid fa-angle-left"></i></button>' +
                '<input id="sqJump" type="number" min="1" max="' + pages + '" value="' + data.page + '"> <span style="color:var(--text-3);">/ ' + fmt(pages) + '</span>' +
                '<button class="btn btn-ghost btn-sm" id="sqNext" ' + (data.page >= pages ? 'disabled' : '') + '><i class="fa-solid fa-angle-right"></i></button>' +
                '<button class="btn btn-ghost btn-sm" id="sqLast" ' + (data.page >= pages ? 'disabled' : '') + '><i class="fa-solid fa-angles-right"></i></button>' +
                '</span>';
            const go = (n) => loadRows(Math.min(Math.max(1, n), pages));
            $('sqFirst').onclick = () => go(1);
            $('sqPrev').onclick = () => go(data.page - 1);
            $('sqNext').onclick = () => go(data.page + 1);
            $('sqLast').onclick = () => go(pages);
            $('sqJump').onchange = (e) => go(parseInt(e.target.value, 10) || 1);
            return;
        }

        // Cursor pager (large default order) OR offset without a total — Prev/Next + page counter + on-demand Count.
        const pageLabel = (data.mode === 'cursor') ? STATE.pageNum : data.page;
        const countBtn = totalKnown ? '' : ' &nbsp;<button class="btn btn-ghost btn-sm" id="sqCount"><i class="fa-solid fa-calculator" style="margin-right:5px;"></i>Count rows</button>';
        p.innerHTML =
            '<span>Page <b>' + fmt(pageLabel) + '</b>' + (totalKnown ? ' · <b>' + fmt(data.total) + '</b> rows' : '') + countBtn + '</span>' +
            '<span class="sq-pager-btns">' +
            '<button class="btn btn-ghost btn-sm" id="sqFirst" ' + (data.hasPrev ? '' : 'disabled') + ' title="First page"><i class="fa-solid fa-angles-left"></i></button>' +
            '<button class="btn btn-ghost btn-sm" id="sqPrev" ' + (data.hasPrev ? '' : 'disabled') + '><i class="fa-solid fa-angle-left"></i> Prev</button>' +
            '<button class="btn btn-ghost btn-sm" id="sqNext" ' + (data.hasNext ? '' : 'disabled') + '>Next <i class="fa-solid fa-angle-right"></i></button>' +
            '</span>';
        $('sqFirst').onclick = () => loadRows('reset');
        $('sqPrev').onclick = () => loadRows('prev');
        $('sqNext').onclick = () => loadRows('next');
        if ($('sqCount')) $('sqCount').onclick = async (e) => {
            const btn = e.currentTarget; btn.disabled = true; btn.innerHTML = 'Counting…';
            try {
                const r = await api(SQ.url.count + '?file=' + encodeURIComponent(SQ.file) + '&table=' + encodeURIComponent(STATE.table));
                STATE.total = r.total;
                renderPager(Object.assign({}, data, { total: r.total }));
            } catch (err) { toast(err.message, true); btn.disabled = false; btn.innerHTML = 'Count rows'; }
        };
    }

    // ── Structure (with DDL editing) ──
    function renderStructure() {
        const el = $('sqStructure');
        if (!STATE.table) { el.innerHTML = '<div class="sq-empty"><i class="fa-solid fa-sitemap"></i><div>Select a table to see its structure.</div></div>'; return; }
        const isView = STATE.isView;
        const keyLabel = STATE.keyMode === 'rowid' ? '<span class="sq-badge ok"><i class="fa-solid fa-pen"></i> Editable (rowid)</span>'
            : STATE.keyMode === 'pk' ? '<span class="sq-badge ok"><i class="fa-solid fa-pen"></i> Editable (' + esc(STATE.keyCols.join(', ')) + ')</span>'
            : '<span class="sq-badge"><i class="fa-solid fa-lock"></i> ' + (isView ? 'View' : 'Read-only') + '</span>';

        let html = '<div class="sq-toolbar"><div class="sq-struct-meta" style="margin:0;"><span class="sq-badge"><i class="fa-solid fa-table-columns"></i> ' + STATE.columns.length + ' columns</span>' + keyLabel + '</div><div style="display:flex; gap:8px; flex-wrap:wrap;">';
        if (!isView) {
            html += '<button class="btn btn-primary btn-sm" id="ddlAddCol"><i class="fa-solid fa-plus" style="margin-right:6px;"></i>Add column</button>';
            html += '<button class="btn btn-ghost btn-sm" id="ddlRenameTbl"><i class="fa-solid fa-i-cursor" style="margin-right:6px;"></i>Rename</button>';
        }
        html += '<button class="btn btn-ghost btn-sm" id="ddlDropTbl" style="color:var(--error);"><i class="fa-solid fa-trash-can" style="margin-right:6px;"></i>Drop ' + (isView ? 'view' : 'table') + '</button>';
        html += '</div></div>';

        html += '<div class="sq-gridwrap" style="max-height:none;"><table class="sq-grid"><thead><tr><th>Column</th><th>Type</th><th>Not null</th><th>Default</th><th>Key</th>' + (isView ? '' : '<th class="sq-actions"></th>') + '</tr></thead><tbody>';
        STATE.columns.forEach(c => {
            html += '<tr><td><b>' + esc(c.name) + '</b></td><td style="color:var(--text-3);">' + esc(c.type || '') + '</td>' +
                '<td>' + (c.notnull ? '<i class="fa-solid fa-check" style="color:var(--accent-ink);"></i>' : '<span class="sq-null">—</span>') + '</td>' +
                '<td>' + (c.dflt === null || c.dflt === undefined ? '<span class="sq-null">—</span>' : esc(c.dflt)) + '</td>' +
                '<td>' + (c.pk ? '<span class="sq-pk" style="margin:0;">PK</span>' : '') + '</td>' +
                (isView ? '' : '<td class="sq-actions"><button class="sq-act" data-rename="' + esc(c.name) + '" title="Rename column"><i class="fa-solid fa-pen"></i></button><button class="sq-act danger" data-drop="' + esc(c.name) + '" title="Drop column"><i class="fa-solid fa-trash-can"></i></button></td>') +
                '</tr>';
        });
        html += '</tbody></table></div>';
        if (!isView) html += '<div class="sq-hint" style="margin-top:10px;">SQLite can add, rename and drop columns, but not change a column\'s type — for that, edit via the SQL tab (rebuild the table).</div>';
        if (STATE.createSql) html += '<div class="sq-eyebrow" style="margin:18px 0 0;">CREATE statement</div><div class="sq-code">' + esc(STATE.createSql) + '</div>';
        el.innerHTML = html;

        if ($('ddlAddCol')) $('ddlAddCol').onclick = addColumn;
        if ($('ddlRenameTbl')) $('ddlRenameTbl').onclick = renameTable;
        if ($('ddlDropTbl')) $('ddlDropTbl').onclick = dropTableOrView;
        el.querySelectorAll('[data-rename]').forEach(b => b.onclick = () => renameColumn(b.dataset.rename));
        el.querySelectorAll('[data-drop]').forEach(b => b.onclick = () => dropColumn(b.dataset.drop));
    }

    // DDL is built client-side (identifiers quoted) and run through the exec endpoint.
    const qid = (n) => '"' + String(n).replace(/"/g, '""') + '"';
    function sqlLiteral(v) {
        if (/^-?\d+(\.\d+)?$/.test(v)) return v;
        if (/^(null|current_timestamp|current_date|current_time|true|false)$/i.test(v)) return v;
        if (/^\(.*\)$/.test(v)) return v;
        return "'" + v.replace(/'/g, "''") + "'";
    }
    let ddlOnSave = null;
    function ddlModal(title, bodyHtml, onSave) {
        $('sqDdlTitle').textContent = title; $('sqDdlBody').innerHTML = bodyHtml; ddlOnSave = onSave;
        $('sqDdlModal').style.display = 'flex';
        const fi = $('sqDdlBody').querySelector('input'); if (fi) { fi.focus(); if (fi.select) fi.select(); }
    }
    async function runDdl(sql, okMsg) {
        try { await postForm(SQ.url.exec, { sql }); toast(okMsg || 'Done'); return true; }
        catch (e) { toast(e.message, true); return false; }
    }
    async function afterDdl() { await loadRows(); renderStructure(); refreshTableList(); }

    function addColumn() {
        ddlModal('Add column · ' + STATE.table,
            '<div class="sq-field"><label>Column name</label><input class="sq-val" id="ddlName" placeholder="e.g. created_at"></div>' +
            '<div class="sq-field"><label>Type</label><input class="sq-val" id="ddlType" list="ddlTypes" value="TEXT"></div>' +
            '<div class="sq-field"><label>Default <span style="font-weight:400;color:var(--text-3);">optional</span></label><input class="sq-val" id="ddlDefault" placeholder="0 · some text · CURRENT_TIMESTAMP"></div>' +
            '<label style="display:flex;gap:8px;align-items:center;font-size:13px;color:var(--text-2);"><input type="checkbox" id="ddlNotNull"> NOT NULL <span style="color:var(--text-3);font-size:11px;">(needs a default on a non-empty table)</span></label>' +
            '<datalist id="ddlTypes"><option>INTEGER</option><option>TEXT</option><option>REAL</option><option>BLOB</option><option>NUMERIC</option></datalist>',
            async () => {
                const name = $('ddlName').value.trim(); if (!name) { toast('Column name required', true); return; }
                let sql = 'ALTER TABLE ' + qid(STATE.table) + ' ADD COLUMN ' + qid(name) + ' ' + ($('ddlType').value.trim() || 'TEXT');
                if ($('ddlNotNull').checked) sql += ' NOT NULL';
                const def = $('ddlDefault').value.trim(); if (def !== '') sql += ' DEFAULT ' + sqlLiteral(def);
                if (await runDdl(sql, 'Column added')) { sqCloseModal('sqDdlModal'); afterDdl(); }
            });
    }
    function renameColumn(col) {
        ddlModal('Rename column', '<div class="sq-field"><label>New name for "' + esc(col) + '"</label><input class="sq-val" id="ddlName" value="' + esc(col) + '"></div>',
            async () => {
                const n = $('ddlName').value.trim(); if (!n || n === col) { sqCloseModal('sqDdlModal'); return; }
                if (await runDdl('ALTER TABLE ' + qid(STATE.table) + ' RENAME COLUMN ' + qid(col) + ' TO ' + qid(n), 'Column renamed')) { sqCloseModal('sqDdlModal'); afterDdl(); }
            });
    }
    async function dropColumn(col) {
        if (!confirm('Drop column "' + col + '"? Its data will be lost.')) return;
        if (await runDdl('ALTER TABLE ' + qid(STATE.table) + ' DROP COLUMN ' + qid(col), 'Column dropped')) afterDdl();
    }
    function renameTable() {
        ddlModal('Rename table', '<div class="sq-field"><label>New name for "' + esc(STATE.table) + '"</label><input class="sq-val" id="ddlName" value="' + esc(STATE.table) + '"></div>',
            async () => {
                const n = $('ddlName').value.trim(); if (!n || n === STATE.table) { sqCloseModal('sqDdlModal'); return; }
                if (await runDdl('ALTER TABLE ' + qid(STATE.table) + ' RENAME TO ' + qid(n), 'Table renamed')) { sqCloseModal('sqDdlModal'); STATE.table = n; afterDdl(); }
            });
    }
    async function dropTableOrView() {
        const kind = STATE.isView ? 'view' : 'table';
        if (!confirm('Drop ' + kind + ' "' + STATE.table + '"? This permanently deletes it' + (STATE.isView ? '.' : ' and all its data.'))) return;
        if (await runDdl('DROP ' + (STATE.isView ? 'VIEW' : 'TABLE') + ' ' + qid(STATE.table), kind.charAt(0).toUpperCase() + kind.slice(1) + ' dropped')) {
            STATE.table = null; STATE.columns = [];
            await refreshTableList();
            const f = document.querySelector('.sq-table-item');
            if (f) { selectTable(f.dataset.table); }
            else {
                renderStructure();
                $('sqRowsWrap').innerHTML = '<div class="sq-empty"><i class="fa-regular fa-folder-open"></i><div>No tables left.</div></div>';
                $('sqPager').innerHTML = ''; $('sqAddRow').style.display = 'none'; $('sqTableTitle').textContent = 'Select a table';
            }
        }
    }

    // ── Cell viewer ──
    function viewCell(col, val, note) {
        const s = String(val);
        $('sqCellTitle').textContent = col;
        $('sqCellValue').textContent = s;
        $('sqCellMeta').textContent = note || (s.length.toLocaleString() + ' chars');
        $('sqCellModal').style.display = 'flex';
        $('sqCellCopy').onclick = () => { navigator.clipboard.writeText(s).then(() => toast('Copied')); };
    }

    // ── Row modal ──
    let MODAL = { action: 'insert', key: null };
    function rowKeyOf(row) {
        if (STATE.keyMode === 'rowid') return { __rowid: row.__rowid };
        const k = {}; STATE.keyCols.forEach(c => k[c] = row[c]); return k;
    }
    function openRowModal(action, row) {
        MODAL.action = action; MODAL.key = action === 'update' ? rowKeyOf(row) : null;
        $('sqRowModalTitle').textContent = (action === 'update' ? 'Edit row' : 'Add row') + ' · ' + STATE.table;
        const box = $('sqRowFields'); box.innerHTML = '';
        STATE.columns.forEach(c => {
            const raw = row ? row[c.name] : null;
            const nameSpan = '<span class="sq-fieldname"><span class="t">' + esc(c.name) + '</span>' +
                (c.pk ? '<span class="sq-pk" style="margin:0;">PK</span>' : '') +
                (c.type ? '<span class="sq-fieldtype">' + esc(c.type) + '</span>' : '') + '</span>';

            // Oversized / binary value → locked: can't be edited inline, and omitted from the UPDATE
            // so its real value is never overwritten by a truncated preview.
            if (raw !== null && typeof raw === 'object') {
                const info = cellInfo(raw);
                const lf = document.createElement('div');
                lf.className = 'sq-field is-locked'; lf.dataset.col = c.name;
                lf.innerHTML = '<div class="sq-fieldhead">' + nameSpan + '</div>' +
                    '<div class="sq-locked">' + esc(info.label) + ' — too large to edit here. Use the SQL tab.</div>';
                box.appendChild(lf);
                return;
            }

            const isNull = row ? (raw === null) : false;
            const v = (isNull || raw == null) ? '' : String(raw);
            const multiline = v.includes('\n') || v.length > 60 || /TEXT|BLOB|CLOB|JSON|CHAR/i.test(c.type || '');
            const ph = (action === 'insert' && c.pk > 0) ? 'auto' : '';

            const field = document.createElement('div');
            field.className = 'sq-field' + (isNull ? ' is-null' : '');
            field.dataset.col = c.name;
            field.innerHTML =
                '<div class="sq-fieldhead">' + nameSpan +
                    '<button type="button" class="sq-nullbtn" title="Toggle NULL">NULL</button>' +
                '</div>' +
                (multiline
                    ? '<textarea class="sq-val" rows="2" placeholder="' + esc(ph) + '"></textarea>'
                    : '<input type="text" class="sq-val" placeholder="' + esc(ph) + '">');

            const input = field.querySelector('.sq-val');
            input.value = v;
            input.disabled = isNull;

            field.querySelector('.sq-nullbtn').addEventListener('click', () => {
                const nowNull = !field.classList.contains('is-null');
                field.classList.toggle('is-null', nowNull);
                input.disabled = nowNull;
                if (nowNull) { input.value = ''; } else { input.focus(); }
            });

            if (multiline) {
                const grow = () => { input.style.height = 'auto'; input.style.height = Math.min(input.scrollHeight + 2, 280) + 'px'; };
                input.addEventListener('input', grow);
                requestAnimationFrame(grow);
            }
            box.appendChild(field);
        });
        $('sqRowModal').style.display = 'flex';
        const first = box.querySelector('.sq-val:not(:disabled)'); if (first) first.focus();
    }
    window.sqCloseModal = (id) => { $(id).style.display = 'none'; };

    $('sqRowSave').addEventListener('click', async () => {
        const fields = {};
        document.querySelectorAll('#sqRowFields .sq-field').forEach(f => {
            if (f.classList.contains('is-locked')) return; // oversized cell — never include in the UPDATE
            const col = f.dataset.col; const input = f.querySelector('.sq-val');
            if (f.classList.contains('is-null')) fields[col] = '__null__';
            else if (MODAL.action === 'insert' && input.value === '') { /* omit blank → use column default */ }
            else fields[col] = input.value;
        });
        const payload = { action: MODAL.action, table: STATE.table };
        Object.keys(fields).forEach(k => payload['values[' + k + ']'] = fields[k]);
        if (MODAL.action === 'update') Object.keys(MODAL.key).forEach(k => payload['key[' + k + ']'] = MODAL.key[k] === null ? '' : MODAL.key[k]);
        try {
            const r = await postForm(SQ.url.row, payload);
            sqCloseModal('sqRowModal');
            toast(MODAL.action === 'insert' ? 'Row added' : 'Row updated (' + r.affected + ')');
            loadRows(MODAL.action === 'insert' ? 'reset' : 'stay'); refreshTableList();
        } catch (e) { toast(e.message, true); }
    });

    async function deleteRow(row) {
        if (!confirm('Delete this row? This cannot be undone.')) return;
        const key = rowKeyOf(row);
        const payload = { action: 'delete', table: STATE.table };
        Object.keys(key).forEach(k => payload['key[' + k + ']'] = key[k] === null ? '' : key[k]);
        try { const r = await postForm(SQ.url.row, payload); toast('Deleted (' + r.affected + ')'); loadRows('stay'); refreshTableList(); }
        catch (e) { toast(e.message, true); }
    }

    $('sqAddRow').addEventListener('click', () => { if (STATE.columns.length) openRowModal('insert', null); });
    $('sqReload').addEventListener('click', () => { if (STATE.table) loadRows('stay'); });

    // ── SQL console ──
    async function runSql() {
        const sql = $('sqlInput').value.trim();
        if (!sql) return;
        const out = $('sqlResult'); out.innerHTML = spinner('Running…');
        try {
            const r = await postForm(SQ.url.exec, { sql });
            if (r.type === 'select') {
                if (!r.rows.length) { out.innerHTML = '<div class="sq-result-ok"><i class="fa-solid fa-circle-check"></i> Query OK · 0 rows</div>'; return; }
                const tbl = document.createElement('table'); tbl.className = 'sq-grid';
                const thead = document.createElement('thead'); const htr = document.createElement('tr');
                r.columns.forEach(c => { const th = document.createElement('th'); th.textContent = c; htr.appendChild(th); });
                thead.appendChild(htr); tbl.appendChild(thead);
                const tb = document.createElement('tbody');
                r.rows.forEach(row => {
                    const tr = document.createElement('tr');
                    row.forEach((v, i) => {
                        const td = document.createElement('td');
                        renderCell(td, r.columns[i], v);
                        tr.appendChild(td);
                    });
                    tb.appendChild(tr);
                });
                tbl.appendChild(tb);
                const note = r.truncated ? ' · <span style="color:var(--accent-ink);">showing first ' + fmt(r.cap) + ' — add a LIMIT to see more</span>' : '';
                out.innerHTML = '<div class="sq-eyebrow" style="margin-bottom:8px;">' + fmt(r.count) + ' row(s)' + note + '</div>';
                const w = document.createElement('div'); w.className = 'sq-gridwrap'; w.appendChild(tbl); out.appendChild(w);
            } else {
                out.innerHTML = '<div class="sq-result-ok"><i class="fa-solid fa-circle-check"></i> Query OK · ' + fmt(r.affected) + ' row(s) affected</div>';
                refreshTableList();
            }
        } catch (e) { out.innerHTML = '<div class="sq-result-err"><i class="fa-solid fa-triangle-exclamation" style="margin-top:2px;"></i><div>' + esc(e.message) + '</div></div>'; }
    }
    $('sqlRun').addEventListener('click', runSql);
    $('sqlClear').addEventListener('click', () => { $('sqlInput').value = ''; $('sqlResult').innerHTML = ''; $('sqlInput').focus(); });
    $('sqlInput').addEventListener('keydown', (e) => { if ((e.ctrlKey || e.metaKey) && e.key === 'Enter') { e.preventDefault(); runSql(); } });

    $('sqDdlSave').addEventListener('click', () => { if (ddlOnSave) ddlOnSave(); });

    // Close modals on backdrop click / Esc
    document.querySelectorAll('.sq-modal-backdrop').forEach(m => m.addEventListener('mousedown', (e) => { if (e.target === m) m.style.display = 'none'; }));
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape') document.querySelectorAll('.sq-modal-backdrop').forEach(m => m.style.display = 'none'); });

    // Init
    wireTableList();
    const first = document.querySelector('.sq-table-item');
    if (first) selectTable(first.dataset.table);
})();
</script>
<?php endif; ?>

<?php $content = ob_get_clean(); ?>
<?php require __DIR__ . '/../layout.php'; ?>
