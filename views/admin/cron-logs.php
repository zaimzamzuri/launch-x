<?php ob_start(); ?>
<style>
    .cron-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 15px;
        margin-bottom: 25px;
    }

    .cron-tutorial {
        background: var(--surface-2);
        border: 1px solid var(--border);
        margin-bottom: 25px;
    }

    .tutorial-content {
        display: flex;
        gap: 20px;
        align-items: center;
        justify-content: space-between;
        padding: 20px;
        flex-wrap: wrap;
    }

    .tutorial-url-box {
        background: var(--surface);
        padding: 8px 12px;
        border-radius: 8px;
        display: flex;
        align-items: center;
        gap: 10px;
        border: 1px solid var(--border);
        flex-shrink: 0;
    }

    .cron-grid {
        display: grid;
        grid-template-columns: repeat(4, 1fr);
        gap: 20px;
        margin-bottom: 30px;
    }

    @media (max-width: 1200px) {
        .cron-grid {
            grid-template-columns: repeat(2, 1fr);
        }
    }

    @media (max-width: 768px) {
        .cron-header {
            flex-direction: column;
            align-items: flex-start;
        }

        .cron-header div:last-child {
            width: 100%;
            justify-content: space-between;
        }

        .tutorial-content {
            flex-direction: column;
            text-align: center;
        }

        .tutorial-url-box {
            width: 100%;
            justify-content: space-between;
            flex-direction: row !important;
            padding: 10px 14px;
        }

        .cron-grid {
            grid-template-columns: repeat(2, 1fr);
            gap: 12px;
        }
    }

    @media (max-width: 420px) {
        .cron-grid {
            grid-template-columns: 1fr;
        }
    }

    .cron-tile-title {
        font-size: 13px;
        font-weight: 700;
        display: flex;
        align-items: center;
        flex-wrap: wrap;
        gap: 4px 6px;
    }

    .cron-tile-sub {
        font-size: 12px;
        color: var(--text-2);
    }

    .cron-tile-via {
        font-size: 11px;
        color: var(--accent-ink);
        margin-top: 4px;
        font-weight: 600;
        overflow-wrap: anywhere;
    }

    .cron-tile.off .cron-tile-via {
        color: var(--text-2);
    }

    .cron-off {
        font-size: 11px;
        background: var(--surface-2);
        color: var(--text-2);
        border: 1px solid var(--border);
        padding: 0 6px;
        border-radius: 4px;
        font-weight: 700;
        white-space: nowrap;
    }

    .badge-danger {
        background: var(--error-soft);
        color: var(--error);
    }

    .cron-copy {
        width: 32px;
        height: 32px;
        padding: 0;
        color: var(--text-2);
        font-size: 14px;
        flex-shrink: 0;
    }
</style>

<div class="page">
    <div class="cron-header">
        <div>
            <h1 class="page-title">Cron job logs</h1>
            <p class="page-desc">When the scheduled jobs ran, and what they did.</p>
        </div>
        <div style="display: flex; gap: 10px; align-items: center;">
            <select onchange="window.location.href='<?= url('admin/cron-logs') ?>?limit=' + this.value"
                class="form-input" style="width: auto; padding: 6px 12px;" aria-label="Rows per page">
                <?php foreach ([10, 25, 50, 100, 250] as $l): ?>
                    <option value="<?= $l ?>" <?= $limit == $l ? 'selected' : '' ?>><?= $l ?> / page</option>
                <?php endforeach; ?>
            </select>
            <form action="<?= url('admin/cron-logs/clear') ?>" method="POST"
                onsubmit="return confirm('Clear all cron logs?')">
                <?php csrf_field(); ?>
                <button type="submit" class="btn btn-danger" style="padding: 8px 12px;" aria-label="Clear the logs">
                    <i class="fas fa-trash-alt" aria-hidden="true"></i> <span>Clear</span>
                </button>
            </form>
        </div>
    </div>

    <!-- Active Jobs Summary -->
    <?php
    $billingEnabled = setting('billing_enabled', '1') === '1';
    $affiliateEnabled = setting('affiliate_enabled', '1') === '1';
    $payoutsActive = $billingEnabled && $affiliateEnabled;
    // "Every 2 hours", "Every hour", or "Off"
    $every = function ($n, $unit) {
        $n = (int) $n;
        $unit = rtrim(strtolower((string) $unit), 's') === 'day' ? 'day' : 'hour';
        if ($n <= 0) return 'Off';
        return $n === 1 ? 'Every ' . $unit : 'Every ' . $n . ' ' . $unit . 's';
    };
    ?>
    <div class="cron-grid">
        <div class="card">
            <div class="card-body" style="display: flex; align-items: center; gap: 15px; padding: 15px;">
                <div
                    style="width: 40px; height: 40px; border-radius: 8px; background: var(--success-soft); color: var(--success); display: flex; align-items: center; justify-content: center; font-size: 18px; flex-shrink: 0;">
                    <i class="fas fa-database" aria-hidden="true"></i>
                </div>
                <div style="min-width: 0;">
                    <div class="cron-tile-title">Database backup</div>
                    <div class="cron-tile-sub"><?= htmlspecialchars($every(setting('backup_db_interval_hours', '1'), setting('backup_db_interval_type', 'hours'))) ?></div>
                    <div class="cron-tile-via">
                        <i class="fas fa-bolt" aria-hidden="true"></i> /run-cron, /dashboard
                    </div>
                </div>
            </div>
        </div>
        <div class="card">
            <div class="card-body" style="display: flex; align-items: center; gap: 15px; padding: 15px;">
                <div
                    style="width: 40px; height: 40px; border-radius: 8px; background: var(--warning-soft); color: var(--warning); display: flex; align-items: center; justify-content: center; font-size: 18px; flex-shrink: 0;">
                    <i class="fas fa-file-archive" aria-hidden="true"></i>
                </div>
                <div style="min-width: 0;">
                    <div class="cron-tile-title">Files backup</div>
                    <div class="cron-tile-sub"><?= htmlspecialchars($every(setting('backup_files_interval_days', '7'), setting('backup_files_interval_type', 'days'))) ?></div>
                    <div class="cron-tile-via">
                        <i class="fas fa-bolt" aria-hidden="true"></i> /run-cron, /dashboard
                    </div>
                </div>
            </div>
        </div>
        <div class="card cron-tile<?= $payoutsActive ? '' : ' off' ?>">
            <div class="card-body" style="display: flex; align-items: center; gap: 15px; padding: 15px;">
                <div
                    style="width: 40px; height: 40px; border-radius: 8px; background: <?= $payoutsActive ? 'var(--info-soft)' : 'var(--surface-3)' ?>; color: <?= $payoutsActive ? 'var(--info)' : 'var(--text-2)' ?>; display: flex; align-items: center; justify-content: center; font-size: 18px; flex-shrink: 0;">
                    <i class="fas fa-hand-holding-usd" aria-hidden="true"></i>
                </div>
                <div style="min-width: 0;">
                    <div class="cron-tile-title">
                        Payouts
                        <?php if (!$payoutsActive): ?>
                            <span class="cron-off">Off</span>
                        <?php endif; ?>
                    </div>
                    <div class="cron-tile-sub">
                        <?= $payoutsActive ? 'Day ' . (int) setting('affiliate_payout_day', '15') . ' of each month' : ($billingEnabled ? 'The affiliate program is off' : 'Billing is off') ?>
                    </div>
                    <div class="cron-tile-via">
                        <?php if ($payoutsActive): ?>
                            <i class="fas fa-bolt" aria-hidden="true"></i> /run-cron, /dashboard, /affiliate
                        <?php else: ?>
                            <i class="fas fa-ban" aria-hidden="true"></i> Not running
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
        <div class="card cron-tile<?= $billingEnabled ? '' : ' off' ?>">
            <div class="card-body" style="display: flex; align-items: center; gap: 15px; padding: 15px;">
                <div
                    style="width: 40px; height: 40px; border-radius: 8px; background: <?= $billingEnabled ? 'var(--error-soft)' : 'var(--surface-3)' ?>; color: <?= $billingEnabled ? 'var(--error)' : 'var(--text-2)' ?>; display: flex; align-items: center; justify-content: center; font-size: 18px; flex-shrink: 0;">
                    <i class="fas fa-envelope" aria-hidden="true"></i>
                </div>
                <div style="min-width: 0;">
                    <div class="cron-tile-title">
                        Expiry notices
                        <?php if (!$billingEnabled): ?>
                            <span class="cron-off">Off</span>
                        <?php endif; ?>
                    </div>
                    <div class="cron-tile-sub">
                        <?= $billingEnabled ? '3 days before, and after expiry' : 'Billing is off' ?>
                    </div>
                    <div class="cron-tile-via">
                        <?php if ($billingEnabled): ?>
                            <i class="fas fa-bolt" aria-hidden="true"></i> /run-cron, /dashboard
                        <?php else: ?>
                            <i class="fas fa-ban" aria-hidden="true"></i> Not running
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Tutorial Banner -->
    <div class="card cron-tutorial" style="border-radius: 12px; overflow: hidden;">
        <div class="tutorial-content">
            <div style="display: flex; align-items: center; gap: 15px; flex: 1;">
                <div
                    style="width: 42px; height: 42px; border-radius: 10px; background: var(--accent-soft); color: var(--accent-ink); display: flex; align-items: center; justify-content: center; font-size: 18px; flex-shrink: 0;">
                    <i class="fas fa-clock" aria-hidden="true"></i>
                </div>
                <div>
                    <h2 style="margin: 0; font-size: 15px; font-weight: 700; color: var(--text);">Run the jobs on a schedule</h2>
                    <p style="margin: 2px 0 0 0; font-size: 12px; color: var(--text-2);">For the most reliable results, have a
                        cron service on your server open this address every hour.</p>
                    <?php if (!defined('CRON_SECRET') || CRON_SECRET === ''): ?>
                        <p style="margin: 6px 0 0 0; font-size: 12px; color: var(--text);"><i class="fas fa-triangle-exclamation" style="color: var(--error);"></i>
                            Anyone who finds this address can run the jobs. Set <code>CRON_SECRET</code> in <code>config.php</code> and the address gets a key only your scheduler knows.</p>
                    <?php endif; ?>
                </div>
            </div>
            <div class="tutorial-url-box">
                <code style="font-family: monospace; font-size: 12px; color: var(--text); word-break: break-all;"><?= htmlspecialchars(cron_url()) ?></code>
                <button type="button" onclick="copyCronUrl(this)" class="btn btn-ghost cron-copy" aria-label="Copy the cron address">
                    <i class="fas fa-copy" aria-hidden="true"></i>
                </button>
            </div>
        </div>
        <div
            style="padding: 12px 20px; background: rgba(0,0,0,0.02); border-top: 1px solid var(--border); display: flex; align-items: center; gap: 10px;">
            <i class="fas fa-lightbulb" style="color: var(--warning); font-size: 13px;" aria-hidden="true"></i>
            <p style="margin: 0; font-size: 12px; color: var(--text-2);">
                <span style="font-weight: 700;">For developers:</span> to add a scheduled task, call it from the
                <code>runCron()</code> method in <code>HomeController.php</code>.
            </p>
        </div>
    </div>

    <?php if ($flashOk = flash_take('success')): ?>
        <div class="alert alert-success"><?= htmlspecialchars($flashOk) ?></div>
    <?php endif; ?>

    <div class="card">
        <div class="card-header"
            style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
            <h2 class="card-title" style="margin: 0; font-size: 15px; font-weight: 700;">
                <i class="fas fa-history" style="margin-right: 8px; color: var(--accent-ink);" aria-hidden="true"></i> Run history
            </h2>
            <a href="<?= url('admin/emails') ?>" class="btn btn-ghost"
                style="padding: 6px 12px; font-size: 12px; font-weight: 600; color: var(--accent-ink); white-space: nowrap;">
                <i class="fas fa-envelope" style="margin-right: 5px;" aria-hidden="true"></i> View email logs
            </a>
        </div>
        <div class="card-body" style="padding: 0;">
            <div style="overflow-x: auto;">
                <table style="min-width: 800px;">
                    <thead>
                        <tr>
                            <th>Time</th>
                            <th>Job</th>
                            <th>Location</th>
                            <th>Status</th>
                            <th>Took</th>
                            <th>Started by</th>
                            <th>Response</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($logs)): ?>
                            <tr>
                                <td colspan="7" style="text-align: center; padding: 40px; color: var(--text-3);">
                                    <i class="fas fa-history"
                                        style="font-size: 40px; margin: 0 auto 12px; display: block;" aria-hidden="true"></i>
                                    No cron runs logged yet.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($logs as $l): ?>
                                <tr>
                                    <td style="white-space: nowrap;">
                                        <?= date('M j, Y, g:i:s A', strtotime($l['created_at'])) ?>
                                    </td>
                                    <td>
                                        <div style="font-weight: 600; font-size: 13px;">
                                            <?= htmlspecialchars($l['job_name'] ?? 'N/A') ?></div>
                                    </td>
                                    <td>
                                        <code
                                            style="font-size: 11px; background: var(--surface-2); padding: 2px 6px; border-radius: 4px;"><?= htmlspecialchars($l['location'] ?? 'system') ?></code>
                                    </td>
                                    <td>
                                        <span class="badge <?= $l['status'] === 'success' ? 'badge-green' : 'badge-danger' ?>">
                                            <?= htmlspecialchars(ucfirst((string) $l['status'])) ?>
                                        </span>
                                    </td>
                                    <td style="font-family: monospace; font-size: 12px;">
                                        <?= htmlspecialchars($l['execution_time']) ?></td>
                                    <td>
                                        <div style="font-size: 11px; font-weight: 600;">
                                            <?= htmlspecialchars($l['ip_address']) ?></div>
                                        <div style="font-size: 11px; color: var(--text-2); max-width: 150px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;"
                                            title="<?= htmlspecialchars($l['user_agent']) ?>">
                                            <?= htmlspecialchars($l['user_agent']) ?>
                                        </div>
                                    </td>
                                    <td>
                                        <button type="button" class="btn btn-ghost" style="padding: 4px 8px; font-size: 12px; min-height: 28px;"
                                            onclick="showLogDetails(<?= $l['id'] ?>, this)">
                                            Details
                                        </button>
                                        <div id="details-<?= $l['id'] ?>" style="display: none;">
                                            <div class="log-json"><?= htmlspecialchars($l['message']) ?></div>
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
        <div
            style="margin-top: 30px; display: flex; justify-content: center; align-items: center; gap: 4px; flex-wrap: wrap;">
            <?php if ($page > 1): ?>
                <a href="<?= url('admin/cron-logs?limit=' . $limit . '&page=' . ($page - 1)) ?>" class="btn btn-ghost"
                    style="padding: 8px 12px;" aria-label="Previous page"><i class="fas fa-chevron-left" aria-hidden="true"></i></a>
            <?php endif; ?>

            <?php
            $start = max(1, $page - 1);
            $end = min($totalPages, $page + 1);

            if ($start > 1): ?>
                <a href="<?= url('admin/cron-logs?limit=' . $limit . '&page=1') ?>" class="btn btn-ghost"
                    style="min-width: 40px;">1</a>
                <span style="color: var(--text-3); padding: 0 4px;">...</span>
            <?php endif; ?>

            <?php for ($i = $start; $i <= $end; $i++): ?>
                <a href="<?= url('admin/cron-logs?limit=' . $limit . '&page=' . $i) ?>"
                    class="btn <?= $page == $i ? 'btn-primary' : 'btn-ghost' ?>"
                    style="min-width: 40px; justify-content: center;">
                    <?= $i ?>
                </a>
            <?php endfor; ?>

            <?php if ($end < $totalPages): ?>
                <span style="color: var(--text-3); padding: 0 4px;">...</span>
                <a href="<?= url('admin/cron-logs?limit=' . $limit . '&page=' . $totalPages) ?>" class="btn btn-ghost"
                    style="min-width: 40px;"><?= $totalPages ?></a>
            <?php endif; ?>

            <?php if ($page < $totalPages): ?>
                <a href="<?= url('admin/cron-logs?limit=' . $limit . '&page=' . ($page + 1)) ?>" class="btn btn-ghost"
                    style="padding: 8px 12px;" aria-label="Next page"><i class="fas fa-chevron-right" aria-hidden="true"></i></a>
            <?php endif; ?>
        </div>
        <div style="text-align: center; margin-top: 12px; font-size: 12px; color: var(--text-3);">
            Page <?= $page ?> / <?= $totalPages ?> (<?= $total ?> total)
        </div>
    <?php endif; ?>
</div>

<!-- Modal for Log Details -->
<div id="logModal" role="dialog" aria-modal="true" aria-labelledby="logModalTitle"
    style="display:none; position:fixed; inset:0; background:rgba(0,0,0,0.5); backdrop-filter:blur(4px); z-index:1000; align-items:center; justify-content:center; padding:15px;">
    <div class="card" style="width:100%; max-width:600px; max-height:90vh; display:flex; flex-direction:column;">
        <div class="card-header">
            <h2 class="card-title" id="logModalTitle" style="margin: 0;">Response details</h2>
            <button type="button" onclick="closeLogModal()" aria-label="Close"
                style="background:none; border:none; cursor:pointer; color:var(--text-2); width:32px; height:32px; display:inline-flex; align-items:center; justify-content:center; border-radius:6px;"><i
                    class="fas fa-times" aria-hidden="true"></i></button>
        </div>
        <div class="card-body" style="overflow-y:auto; padding:15px;">
            <pre id="modalJsonContent"
                style="background:var(--surface-2); padding:12px; border-radius:8px; font-size:12px; overflow-x:auto; white-space:pre-wrap; line-height:1.4; border:1px solid var(--border); color:var(--text-2);"></pre>
        </div>
    </div>
</div>

<script>
    function copyCronUrl(btn) {
        const url = <?= json_encode(cron_url()) ?>;
        const originalContent = btn.innerHTML;

        navigator.clipboard.writeText(url).then(() => {
            btn.innerHTML = '<i class="fas fa-check" aria-hidden="true"></i>';
            btn.setAttribute('aria-label', 'Copied');
            btn.classList.add('text-success');
            setTimeout(() => {
                btn.innerHTML = originalContent;
                btn.setAttribute('aria-label', 'Copy the cron address');
                btn.classList.remove('text-success');
            }, 2000);
        });
    }

    let logModalOpener = null;
    function showLogDetails(id, opener) {
        logModalOpener = opener || null;
        const rawData = document.querySelector(`#details-${id} .log-json`).textContent;
        try {
            const data = JSON.parse(rawData);
            document.getElementById('modalJsonContent').textContent = JSON.stringify(data, null, 4);
        } catch (e) {
            document.getElementById('modalJsonContent').textContent = rawData;
        }
        document.getElementById('logModal').style.display = 'flex';
        document.querySelector('#logModal button[aria-label="Close"]').focus();
    }

    function closeLogModal() {
        document.getElementById('logModal').style.display = 'none';
        if (logModalOpener) logModalOpener.focus();
        logModalOpener = null;
    }

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && document.getElementById('logModal').style.display === 'flex') closeLogModal();
    });

    document.getElementById('logModal').onclick = function (e) {
        if (e.target === this) closeLogModal();
    };
</script>

<?php $content = ob_get_clean(); ?>
<?php require __DIR__ . '/../layout.php'; ?>