<?php ob_start(); ?>
<style>
    .error-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 15px;
        margin-bottom: 25px;
    }

    @media (max-width: 768px) {
        .error-header {
            flex-direction: column;
            align-items: flex-start;
        }
        
        .error-header div:last-child {
            width: 100%;
            justify-content: space-between;
            flex-wrap: wrap;
        }

        .modal-grid {
            grid-template-columns: 1fr !important;
            gap: 10px !important;
        }
        
        .hide-mobile {
            display: none;
        }
    }

    .badge-danger {
        background: var(--error-soft);
        color: var(--error);
    }

    .err-close {
        background: none;
        border: none;
        cursor: pointer;
        color: var(--text-2);
        width: 36px;
        height: 36px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        border-radius: 8px;
        font-size: 16px;
        flex-shrink: 0;
    }

    .err-close:hover {
        background: var(--surface-2);
        color: var(--text);
    }
</style>

<div class="page">
    <div class="error-header">
        <div>
            <h1 class="page-title">System error logs</h1>
            <p class="page-desc">Errors and exceptions the app has recorded, newest first.</p>
        </div>
        <div style="display: flex; gap: 8px; align-items: center;">
            <select onchange="window.location.href='<?= url('admin/errors') ?>?limit=' + this.value" class="form-input" style="width: auto; padding: 6px 12px;" aria-label="Rows per page">
                <?php foreach([10, 25, 50, 100, 250] as $l): ?>
                    <option value="<?= $l ?>" <?= $limit == $l ? 'selected' : '' ?>><?= $l ?> / page</option>
                <?php endforeach; ?>
            </select>
            <form action="<?= url('admin/errors/toggle-debug') ?>" method="POST">
                <?php csrf_field(); ?>
                <?php $debugOn = file_exists(ROOT_PATH . '/database/debug_mode.on'); ?>
                <button type="submit" class="btn <?= $debugOn ? 'btn-primary' : 'btn-ghost' ?>" style="padding: 8px 12px; white-space: nowrap;">
                    <i class="fas fa-bug" aria-hidden="true"></i> Debug mode: <?= $debugOn ? 'on' : 'off' ?>
                </button>
            </form>
            <form action="<?= url('admin/errors/clear') ?>" method="POST" onsubmit="return confirm('Clear all error logs?')">
                <?php csrf_field(); ?>
                <button type="submit" class="btn btn-danger" style="padding: 8px 12px;">
                    <i class="fas fa-trash-alt" aria-hidden="true"></i> Clear
                </button>
            </form>
        </div>
    </div>

    <?php if ($flashOk = flash_take('success')): ?>
        <div class="alert alert-success"><?= htmlspecialchars($flashOk) ?></div>
    <?php endif; ?>

    <div class="card">
        <div class="card-body" style="padding: 0;">
            <div style="overflow-x: auto;">
                <table style="min-width: 800px;">
                    <thead>
                        <tr>
                            <th>Time</th>
                            <th>Level</th>
                            <th>Message</th>
                            <th>Details</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($errors)): ?>
                            <tr>
                                <td colspan="4" style="text-align: center; padding: 40px; color: var(--text-3);">
                                    <i class="fas fa-check-circle" style="font-size: 40px; margin: 0 auto 12px; display: block;" aria-hidden="true"></i>
                                    No errors recorded.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($errors as $e): ?>
                                <tr>
                                    <td style="white-space: nowrap;">
                                        <?php
                                        // Stored in UTC (SQLite's CURRENT_TIMESTAMP); shown in the app's timezone,
                                        // the same way here and in the details window.
                                        try {
                                            $dt = new DateTime($e['created_at'], new DateTimeZone('UTC'));
                                            $dt->setTimezone(new DateTimeZone(date_default_timezone_get()));
                                            $e['time_display'] = $dt->format('M j, Y, g:i:s A');
                                        } catch (Exception $ex) {
                                            $e['time_display'] = (string) $e['created_at'];
                                        }
                                        echo htmlspecialchars($e['time_display']);
                                        ?>
                                    </td>

                                    <td>
                                        <span class="badge <?= $e['level'] === 'Critical' ? 'badge-danger' : ($e['level'] === 'Exception' ? 'badge-accent' : ($e['level'] === 'Fatal' ? 'badge-danger' : 'badge-gray')) ?>" 
                                              style="<?= in_array($e['level'], ['Critical', 'Fatal']) ? 'background: var(--error-soft); color: var(--error);' : '' ?>">
                                            <?= htmlspecialchars($e['level']) ?>
                                        </span>
                                    </td>
                                    <td style="max-width: 500px; word-break: break-word;">
                                        <div style="font-weight: 600; font-size: 13px;"><?= htmlspecialchars($e['message']) ?></div>
                                        <div style="font-size: 11px; color: var(--text-3); margin-top: 4px;">
                                            <?= htmlspecialchars($e['file']) ?>:<?= $e['line'] ?>
                                        </div>
                                    </td>
                                    <td>
                                        <button type="button" class="btn btn-ghost" style="padding: 4px 8px; font-size: 12px; min-height: 28px;" onclick="showErrorDetails(<?= (int) $e['id'] ?>, this)">
                                            Details
                                        </button>
                                        <div id="details-<?= (int) $e['id'] ?>" style="display: none;">
                                            <div class="error-json"><?= htmlspecialchars(json_encode($e)) ?></div>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Pagination -->
    <?php if ($totalPages > 1): ?>
        <div style="margin-top: 30px; display: flex; justify-content: center; align-items: center; gap: 4px; flex-wrap: wrap;">
            <?php if ($page > 1): ?>
                <a href="<?= url('admin/errors?limit=' . $limit . '&page=' . ($page - 1)) ?>" class="btn btn-ghost" style="padding: 8px 12px;" aria-label="Previous page"><i class="fas fa-chevron-left" aria-hidden="true"></i></a>
            <?php endif; ?>

            <?php 
            $start = max(1, $page - 1);
            $end = min($totalPages, $page + 1);
            
            if ($start > 1): ?>
                <a href="<?= url('admin/errors?limit=' . $limit . '&page=1') ?>" class="btn btn-ghost" style="min-width: 40px;">1</a>
                <span style="color: var(--text-3); padding: 0 4px;">...</span>
            <?php endif; ?>

            <?php for ($i = $start; $i <= $end; $i++): ?>
                <a href="<?= url('admin/errors?limit=' . $limit . '&page=' . $i) ?>" 
                   class="btn <?= $page == $i ? 'btn-primary' : 'btn-ghost' ?>" 
                   style="min-width: 40px; justify-content: center;">
                    <?= $i ?>
                </a>
            <?php endfor; ?>

            <?php if ($end < $totalPages): ?>
                <span style="color: var(--text-3); padding: 0 4px;">...</span>
                <a href="<?= url('admin/errors?limit=' . $limit . '&page=' . $totalPages) ?>" class="btn btn-ghost" style="min-width: 40px;"><?= $totalPages ?></a>
            <?php endif; ?>

            <?php if ($page < $totalPages): ?>
                <a href="<?= url('admin/errors?limit=' . $limit . '&page=' . ($page + 1)) ?>" class="btn btn-ghost" style="padding: 8px 12px;" aria-label="Next page"><i class="fas fa-chevron-right" aria-hidden="true"></i></a>
            <?php endif; ?>
        </div>
        <div style="text-align: center; margin-top: 12px; font-size: 12px; color: var(--text-3);">
            Page <?= $page ?> / <?= $totalPages ?> (<?= $total ?> total)
        </div>
    <?php endif; ?>
</div>

<!-- Modal for Error Details -->
<div id="errorModal" role="dialog" aria-modal="true" aria-labelledby="modalTitle" style="display:none; position:fixed; inset:0; background:rgba(0,0,0,0.5); backdrop-filter:blur(4px); z-index:1000; align-items:center; justify-content:center; padding:15px;">
    <div class="card" style="width:100%; max-width:800px; max-height:90vh; display:flex; flex-direction:column;">
        <div class="card-header">
            <h2 class="card-title" id="modalTitle" style="margin: 0;">Error details</h2>
            <button type="button" class="err-close" onclick="closeModal()" aria-label="Close"><i class="fas fa-times" aria-hidden="true"></i></button>
        </div>
        <div class="card-body" style="overflow-y:auto; padding:20px;">
            <div id="modalContent"></div>
        </div>
    </div>
</div>

<script>
// The logged text is shown as text, never as HTML
function errEsc(v) {
    return String(v == null ? '' : v).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
}

let errorModalOpener = null;

function showErrorDetails(id, opener) {
    const rawData = document.querySelector(`#details-${id} .error-json`).textContent;
    const data = JSON.parse(rawData);
    errorModalOpener = opener || null;

    const label = 'font-size:11px; font-weight:700; text-transform:uppercase; color:var(--text-2); margin-bottom:4px;';
    let html = `
        <div style="margin-bottom:20px;">
            <div style="${label}">Message</div>
            <div style="font-weight:600; color:var(--error); font-size:15px; overflow-wrap:anywhere;">${errEsc(data.message)}</div>
        </div>

        <div class="modal-grid" style="display:grid; grid-template-columns:1fr 1fr; gap:20px; margin-bottom:20px;">
            <div>
                <div style="${label}">File and line</div>
                <div style="font-size:13px; word-break:break-all;">${errEsc(data.file)}:${errEsc(data.line)}</div>
            </div>
            <div>
                <div style="${label}">Time</div>
                <div style="font-size:13px;">${errEsc(data.time_display || data.created_at)}</div>
            </div>
        </div>

        <div style="margin-bottom:20px;">
            <div style="${label}">URL</div>
            <div style="font-size:13px; color:var(--accent-ink); word-break:break-all;">${errEsc(data.url)}</div>
        </div>

        <div>
            <div style="${label}">Stack trace</div>
            <pre style="background:var(--surface-2); padding:12px; border-radius:8px; font-size:12px; overflow-x:auto; white-space:pre-wrap; line-height:1.4; border:1px solid var(--border); color:var(--text-2);">${errEsc(data.trace || 'No stack trace.')}</pre>
        </div>
    `;

    document.getElementById('modalContent').innerHTML = html;
    document.getElementById('modalTitle').textContent = `${data.level || 'Error'} details`;
    document.getElementById('errorModal').style.display = 'flex';
    document.querySelector('#errorModal .err-close').focus();
}

function closeModal() {
    document.getElementById('errorModal').style.display = 'none';
    if (errorModalOpener) errorModalOpener.focus();
    errorModalOpener = null;
}

document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape' && document.getElementById('errorModal').style.display === 'flex') closeModal();
});

document.getElementById('errorModal').onclick = function(e) {
    if (e.target === this) closeModal();
};
</script>

<?php $content = ob_get_clean(); ?>
<?php require __DIR__ . '/../layout.php'; ?>
