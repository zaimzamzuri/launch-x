<?php
$title = "Transactions";
ob_start();
$txQuery = function (int $p) use ($search, $status, $from, $to) {
    return '?' . http_build_query(array_filter([
        'search' => $search ?? '',
        'status' => $status ?? '',
        'from' => $from ?? '',
        'to' => $to ?? '',
        'page' => $p,
    ], fn($v) => $v !== '' && $v !== null));
};
$txStatusLabel = [
    'paid' => 'Paid',
    'pending' => 'Pending',
    'failed' => 'Failed',
    'cancelled' => 'Cancelled',
    'trial' => 'Free trial',
    'refunded' => 'Refunded',
    'disputed' => 'Disputed',
];
?>
<style>
    .stat-grid {
        display: grid;
        grid-template-columns: repeat(4, 1fr);
        gap: 20px;
        margin-bottom: 24px;
        margin-top: 24px;
    }

    .stat-card {
        padding: 24px;
        display: flex;
        align-items: center;
        gap: 20px;
    }

    .stat-card-icon {
        width: 48px;
        height: 48px;
        border-radius: 12px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 20px;
        flex-shrink: 0;
    }

    .stat-card-label {
        font-size: 12px;
        font-weight: 600;
        color: var(--text-2);
    }

    .stat-card-value {
        font-size: 24px;
        font-weight: 700;
        color: var(--text);
        line-height: 1.2;
        margin-top: 4px;
        overflow-wrap: anywhere;
    }

    .tx-filter-label {
        font-size: 12px;
        font-weight: 600;
        color: var(--text-2);
        margin-bottom: 8px;
        display: block;
    }

    @media (max-width: 1024px) {
        .stat-grid {
            grid-template-columns: repeat(2, 1fr);
        }
    }

    @media (max-width: 768px) {
        .stat-grid {
            gap: 10px;
        }
        .stat-card {
            padding: 15px;
            gap: 12px;
        }
        .stat-card-icon {
            width: 36px;
            height: 36px;
            font-size: 16px;
        }
        .stat-card-value {
            font-size: 18px;
        }
        .filter-actions {
            width: 100%;
        }
        .filter-actions > * {
            flex: 1 1 0;
        }
    }

    .tx-table {
        width: 100%;
        border-collapse: separate;
        border-spacing: 0;
    }

    .tx-table th {
        background: var(--surface-2);
        padding: 12px 16px;
        text-align: left;
        font-size: 12px;
        font-weight: 600;
        color: var(--text-2);
        border-bottom: 1px solid var(--border);
        white-space: nowrap;
    }

    .tx-table td {
        padding: 16px;
        font-size: 13px;
        border-bottom: 1px solid var(--border);
        vertical-align: middle;
    }

    .tx-sub {
        font-size: 12px;
        color: var(--text-2);
    }

    .tx-row:hover {
        background: var(--surface-2);
    }

    .status-badge {
        display: inline-block;
        padding: 4px 8px;
        border-radius: 6px;
        font-size: 12px;
        font-weight: 600;
        white-space: nowrap;
    }

    .status-paid { background: var(--success-soft); color: var(--success); }
    .status-pending { background: var(--warning-soft); color: var(--warning); }
    .status-failed { background: var(--error-soft); color: var(--error); }
    .status-cancelled { background: var(--surface-3); color: var(--text-2); }
    .status-trial { background: var(--accent-soft); color: var(--accent-ink); }
    .status-refunded, .status-disputed { background: var(--error-soft); color: var(--error); }

    .tx-more {
        width: 36px;
        height: 36px;
        padding: 0;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        border-radius: 8px;
        border: 1px solid var(--border);
    }

    .tx-modal {
        display: none;
        position: fixed;
        z-index: 1000;
        inset: 0;
        padding: 16px;
        overflow-y: auto;
        background-color: rgba(0,0,0,0.4);
        backdrop-filter: blur(4px);
    }

    .tx-modal.open {
        display: block;
    }

    .tx-modal-content {
        background-color: var(--surface);
        margin: 5vh auto;
        padding: 24px;
        border: 1px solid var(--border);
        width: 100%;
        max-width: 600px;
        border-radius: 12px;
        box-shadow: 0 20px 25px -5px rgba(0,0,0,0.1);
    }

    .tx-modal-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 12px;
        margin-bottom: 20px;
    }

    .tx-modal-title {
        font-size: 18px;
        font-weight: 700;
        margin: 0;
    }

    .tx-close {
        width: 36px;
        height: 36px;
        padding: 0;
        flex-shrink: 0;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        border: none;
        border-radius: 8px;
        background: transparent;
        color: var(--text-2);
        font-size: 22px;
        line-height: 1;
        cursor: pointer;
    }

    .tx-close:hover { color: var(--text); background: var(--surface-2); }

    .tx-meta-grid {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 16px;
        margin: 0 0 24px;
        font-size: 13px;
    }

    .tx-meta-grid dt,
    .tx-meta-title {
        font-size: 12px;
        font-weight: 600;
        color: var(--text-2);
    }

    .tx-meta-grid dd {
        font-weight: 600;
        margin: 4px 0 0;
        overflow-wrap: anywhere;
    }

    @media (max-width: 480px) {
        .tx-meta-grid {
            grid-template-columns: 1fr;
        }
    }

    .tx-modal pre {
        background: var(--surface-2);
        padding: 16px;
        border-radius: 8px;
        font-size: 12px;
        overflow: auto;
        max-height: 400px;
        border: 1px solid var(--border);
        white-space: pre-wrap;
        word-wrap: break-word;
    }
</style>

<div class="page">
    <div class="page-header">
        <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 20px;">
            <div>
                <h1 class="page-title">Transactions</h1>
                <div class="page-desc">Every subscription payment on the platform.</div>
            </div>
            <a class="btn btn-ghost" href="<?= url('admin/transactions/export') . (($q = http_build_query(array_filter(['search' => $search, 'from' => $from, 'to' => $to, 'status' => $status]))) ? '?' . $q : '') ?>">
                <i class="fas fa-download" aria-hidden="true"></i> Download CSV
            </a>
        </div>
    </div>

    <!-- Stats Grid at top -->
    <div class="stat-grid">
        <div class="stat-card card">
            <div class="stat-card-icon" style="background: var(--success-soft); color: var(--success);">
                <i class="fas fa-coins" aria-hidden="true"></i>
            </div>
            <div>
                <div class="stat-card-label">Total revenue</div>
                <?php if (!$revenueByCurrency): ?>
                    <div class="stat-card-value"><?= htmlspecialchars(format_currency(0, default_currency()['code'])) ?></div>
                <?php else: foreach ($revenueByCurrency as $rc => $rt): ?>
                    <div class="stat-card-value" style="<?= count($revenueByCurrency) > 1 ? 'font-size: 17px; line-height: 1.35;' : '' ?>"><?= htmlspecialchars(format_currency((float) $rt, $rc)) ?></div>
                <?php endforeach; endif; ?>
            </div>
        </div>
        <div class="stat-card card">
            <div class="stat-card-icon" style="background: var(--accent-soft); color: var(--accent-ink);">
                <i class="fas fa-check-double" aria-hidden="true"></i>
            </div>
            <div>
                <div class="stat-card-label">Paid</div>
                <div class="stat-card-value"><?= number_format($stats['paid_count'] ?? 0) ?></div>
            </div>
        </div>
        <div class="stat-card card">
            <div class="stat-card-icon" style="background: var(--warning-soft); color: var(--warning);">
                <i class="fas fa-hourglass-half" aria-hidden="true"></i>
            </div>
            <div>
                <div class="stat-card-label">Pending</div>
                <div class="stat-card-value"><?= number_format($stats['pending_count'] ?? 0) ?></div>
            </div>
        </div>
        <div class="stat-card card">
            <div class="stat-card-icon" style="background: var(--error-soft); color: var(--error);">
                <i class="fas fa-times-circle" aria-hidden="true"></i>
            </div>
            <div>
                <div class="stat-card-label">Failed or cancelled</div>
                <div class="stat-card-value"><?= number_format($stats['failed_count'] ?? 0) ?></div>
            </div>
        </div>
    </div>

    <!-- Cohesive Card for Filters + Table -->
    <div class="card" style="border-radius: 12px; overflow: hidden;">
        <!-- Filter Header -->
        <div style="padding: 24px; border-bottom: 1px solid var(--border);">
            <form method="GET" style="display: flex; gap: 16px; align-items: flex-end; flex-wrap: wrap;" aria-label="Filter transactions">
                <div style="flex: 2; min-width: 200px;">
                    <label class="tx-filter-label" for="tx-search-input">Search</label>
                    <input type="search" name="search" id="tx-search-input" class="form-input" placeholder="Order, email or name" value="<?= htmlspecialchars($search ?? '') ?>" style="height: 40px;">
                </div>

                <div style="flex: 1; min-width: 130px;">
                    <label class="tx-filter-label" for="tx-status">Status</label>
                    <select name="status" id="tx-status" class="form-input" style="height: 40px;">
                        <option value="">All statuses</option>
                        <?php foreach ($txStatusLabel as $value => $label): ?>
                            <option value="<?= $value ?>" <?= ($status ?? '') === $value ? 'selected' : '' ?>><?= $label ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div style="flex: 1; min-width: 140px;">
                    <label class="tx-filter-label" for="tx-from">From</label>
                    <input type="date" name="from" id="tx-from" class="form-input" value="<?= htmlspecialchars($from ?? '') ?>" style="height: 40px;">
                </div>

                <div style="flex: 1; min-width: 140px;">
                    <label class="tx-filter-label" for="tx-to">To</label>
                    <input type="date" name="to" id="tx-to" class="form-input" value="<?= htmlspecialchars($to ?? '') ?>" style="height: 40px;">
                </div>

                <div class="filter-actions" style="display: flex; gap: 8px;">
                    <button type="submit" class="btn btn-primary" style="height: 40px; padding: 0 20px; white-space: nowrap;">
                        <i class="fas fa-filter" style="margin-right: 8px;" aria-hidden="true"></i> Apply filters
                    </button>
                    <a href="<?= url('admin/transactions') ?>" class="btn btn-ghost" style="height: 40px; display: flex; align-items: center; border: 1px solid var(--border); padding: 0 16px; white-space: nowrap;">
                        Clear filters
                    </a>
                </div>
            </form>
        </div>

        <!-- Table Body -->
        <div style="overflow-x: auto;">
            <table class="tx-table">
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>User</th>
                        <th>Plan</th>
                        <th>Amount</th>
                        <th>Order</th>
                        <th>Payment ID</th>
                        <th>Status</th>
                        <th style="text-align: right;"><span style="position:absolute;left:0;top:0;width:1px;height:1px;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;">Details</span></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($transactions)): ?>
                        <tr>
                            <td colspan="8" style="text-align: center; padding: 80px 40px; color: var(--text-2);">
                                <i class="fas fa-search-dollar" style="font-size: 48px; margin: 0 auto 16px; display: block; opacity: 0.35;" aria-hidden="true"></i>
                                <div style="font-weight: 600; font-size: 15px;">No transactions match these filters</div>
                                <div style="font-size: 13px; margin-top: 4px;">Try other filters, or clear the search.</div>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($transactions as $tx):
                            $txTime = strtotime((string) $tx['created_at']);
                            $tx['created_display'] = $txTime ? local_date($txTime, 'M j, Y, g:i A') : (string) $tx['created_at'];
                            $txStatus = (string) $tx['status'];
                            $txDays = (int) ($tx['duration_days'] ?? 0);
                        ?>
                            <tr class="tx-row">
                                <td style="white-space: nowrap;">
                                    <div style="font-weight: 600; color: var(--text);"><?= $txTime ? local_date($txTime, 'M j, Y') : '' ?></div>
                                    <div class="tx-sub"><?= $txTime ? local_date($txTime, 'g:i A') : '' ?></div>
                                </td>
                                <td>
                                    <?php if ($tx['user_name']): ?>
                                        <div style="font-weight: 700; color: var(--text);"><?= htmlspecialchars($tx['user_name']) ?></div>
                                        <div class="tx-sub"><?= htmlspecialchars((string) $tx['user_email']) ?></div>
                                    <?php else: ?>
                                        <span style="color: var(--text-2);">Deleted user</span>
                                        <div class="tx-sub">ID <?= (int) $tx['user_id'] ?></div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div style="font-weight: 600; color: var(--text);"><?= htmlspecialchars((string) $tx['plan_name']) ?></div>
                                    <div class="tx-sub" style="white-space: nowrap;"><?= $txDays ?> <?= $txDays === 1 ? 'day' : 'days' ?></div>
                                </td>
                                <td style="font-weight: 800; color: var(--text); font-size: 14px; white-space: nowrap;">
                                    <?= htmlspecialchars(format_currency((float) $tx['amount'], ($tx['currency_code'] ?? '') ?: global_currency()['code'])) ?>
                                    <?php if (!empty($tx['coupon_code'])): ?>
                                        <div class="tx-sub" style="font-weight: 600;">Code <?= htmlspecialchars((string) $tx['coupon_code']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <code style="font-size: 12px; background: var(--surface-2); padding: 4px 8px; border-radius: 6px; border: 1px solid var(--border);"><?= htmlspecialchars((string) $tx['order_number']) ?></code>
                                </td>
                                <td>
                                    <div style="max-width: 140px; overflow: hidden; text-overflow: ellipsis; font-size: 12px; font-family: monospace; color: var(--text-2);" title="<?= htmlspecialchars((string) $tx['payment_id']) ?>">
                                        <?= htmlspecialchars((string) ($tx['payment_id'] ?: 'None')) ?>
                                    </div>
                                </td>
                                <td>
                                    <span class="status-badge status-<?= htmlspecialchars($txStatus) ?>">
                                        <?= htmlspecialchars($txStatusLabel[$txStatus] ?? ucfirst($txStatus)) ?>
                                    </span>
                                </td>
                                <td style="text-align: right; white-space: nowrap;">
                                    <?php if (isset($invoices[$tx['order_number']])): $txInv = $invoices[$tx['order_number']]; ?>
                                        <a href="<?= htmlspecialchars(Invoices::url($txInv)) ?>" target="_blank" rel="noopener" class="btn btn-ghost tx-more" aria-label="Invoice <?= htmlspecialchars($txInv['number']) ?> (opens in a new tab)" title="Invoice <?= htmlspecialchars($txInv['number']) ?>"><i class="fas fa-file-invoice" aria-hidden="true"></i></a>
                                    <?php endif; ?>
                                    <button type="button" class="btn btn-ghost tx-more" aria-label="Details for order <?= htmlspecialchars((string) $tx['order_number']) ?>" onclick="showMeta(<?= htmlspecialchars(json_encode($tx)) ?>, this)">
                                        <i class="fas fa-ellipsis-h" aria-hidden="true"></i>
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <?php if ($totalPages > 1): ?>
        <nav aria-label="Pages" style="margin-top: 24px; display: flex; justify-content: center; align-items: center; flex-wrap: wrap; gap: 8px;">
            <?php if ($page > 1): ?>
                <a href="<?= htmlspecialchars($txQuery($page - 1)) ?>" class="btn btn-ghost">Previous</a>
            <?php endif; ?>

            <div style="display: flex; align-items: center; padding: 0 16px; font-size: 13px; font-weight: 600; color: var(--text-2);">
                Page <?= (int) $page ?> of <?= (int) $totalPages ?>
            </div>

            <?php if ($page < $totalPages): ?>
                <a href="<?= htmlspecialchars($txQuery($page + 1)) ?>" class="btn btn-ghost">Next</a>
            <?php endif; ?>
        </nav>
    <?php endif; ?>
</div>

<div id="metaModal" class="tx-modal" role="dialog" aria-modal="true" aria-labelledby="txModalTitle" hidden>
    <div class="tx-modal-content">
        <div class="tx-modal-header">
            <h2 class="tx-modal-title" id="txModalTitle">Transaction details</h2>
            <button type="button" class="tx-close" aria-label="Close" onclick="closeModal()">&times;</button>
        </div>
        <dl class="tx-meta-grid">
            <div>
                <dt>Order number</dt>
                <dd id="modalOrder"></dd>
            </div>
            <div>
                <dt>Payment ID</dt>
                <dd id="modalPayment"></dd>
            </div>
            <div>
                <dt>Status message</dt>
                <dd id="modalDesc"></dd>
            </div>
            <div>
                <dt>Created</dt>
                <dd id="modalDate"></dd>
            </div>
        </dl>
        <div>
            <div class="tx-meta-title" style="margin-bottom: 8px;">Raw data from the payment provider</div>
            <pre id="modalMeta" tabindex="0" aria-label="Raw data from the payment provider"></pre>
        </div>
    </div>
</div>

<script>
    let txLastTrigger = null;

    function showMeta(tx, trigger) {
        txLastTrigger = trigger || document.activeElement;
        document.getElementById('modalOrder').textContent = tx.order_number || 'None';
        document.getElementById('modalPayment').textContent = tx.payment_id || 'None';
        document.getElementById('modalDesc').textContent = tx.status_description || 'None';
        document.getElementById('modalDate').textContent = tx.created_display || tx.created_at;

        let meta = tx.meta;
        try {
            if (typeof meta === 'string') {
                meta = JSON.parse(meta);
            }
            document.getElementById('modalMeta').textContent = meta ? JSON.stringify(meta, null, 4) : 'No data saved.';
        } catch (e) {
            document.getElementById('modalMeta').textContent = meta || 'No data saved.';
        }

        const modal = document.getElementById('metaModal');
        modal.hidden = false;
        modal.classList.add('open');
        modal.querySelector('.tx-close').focus();
    }

    function closeModal() {
        const modal = document.getElementById('metaModal');
        if (modal.hidden) return;
        modal.classList.remove('open');
        modal.hidden = true;
        if (txLastTrigger && document.contains(txLastTrigger)) txLastTrigger.focus();
    }

    document.getElementById('metaModal').addEventListener('click', function (event) {
        if (event.target === this) closeModal();
    });

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') closeModal();
    });
</script>

<?php
$content = ob_get_clean();
view('layout', compact('title', 'content'));
