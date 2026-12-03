<?php ob_start(); ?>
<style>
    .payouts-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 15px;
        margin-bottom: 25px;
    }

    @media (max-width: 768px) {
        .payouts-header {
            flex-direction: column;
            align-items: flex-start;
        }
        
        .payout-table th, .payout-table td, .card-body th, .card-body td {
            padding: 12px 10px !important;
        }

        .quick-note-btn {
            font-size: 10px !important;
            padding: 4px 6px !important;
        }

        .card-title {
            font-size: 14px !important;
        }
    }
</style>

<div class="page">
    <div class="payouts-header">
        <div>
            <h1 class="page-title">Payouts</h1>
            <div class="page-desc">Overview of affiliate balances and payout requests.</div>
        </div>
        <a class="btn btn-ghost" href="<?= url('admin/payouts/export') ?>"><i class="fas fa-download" aria-hidden="true"></i> Download CSV</a>
    </div>

    <!-- 1. All Affiliates with Unpaid Commission Table -->
    <div class="card" style="margin-bottom: 32px;">
        <div class="card-header" style="background: var(--surface-2);">
            <div>
                <h3 class="card-title">Affiliates with unpaid balances</h3>
                <div class="card-sub">Every unpaid commission, one row per affiliate and currency: each currency is paid on its own.</div>
            </div>
        </div>
        <div class="card-body" style="padding: 0;">
            <div style="overflow-x: auto;">
                <table style="width: 100%; border-collapse: collapse;">
                    <thead>
                        <tr style="border-bottom: 1px solid var(--border); background: var(--surface-2);">
                            <th style="padding: 16px; text-align: left;">Affiliate</th>
                            <th style="padding: 16px; text-align: left;">Unpaid commission</th>
                            <th style="padding: 16px; text-align: left;">Bank details</th>
                            <th style="padding: 16px; text-align: center;">Transactions</th>
                            <th style="padding: 16px; text-align: right;">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($affiliates)): ?>
                            <tr>
                                <td colspan="5" style="padding: 40px; text-align: center; color: var(--text-3);">No
                                    affiliates with unpaid balances found.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($affiliates as $aff):
                                $affCode = row_currency($aff);
                                $minPayout = affiliate_min_payout($affCode); ?>
                                <tr style="border-bottom: 1px solid var(--border);">
                                    <td style="padding: 16px;">
                                        <div style="font-weight: 600; color: var(--text);"><?= htmlspecialchars($aff['name']) ?>
                                        </div>
                                        <div style="font-size: 11px; color: var(--text-2);">
                                            <?= htmlspecialchars($aff['email']) ?>
                                        </div>
                                    </td>
                                    <td style="padding: 16px;">
                                        <div
                                            style="font-size: 18px; font-weight: 800; color: <?= $aff['unpaid_balance'] >= $minPayout ? 'var(--success)' : 'var(--text)' ?>;">
                                            <?= htmlspecialchars(format_currency($aff['unpaid_balance'], $affCode)) ?>
                                        </div>
                                        <?php if ($minPayout > 0): ?>
                                            <div style="font-size: 11px; color: var(--text-3); margin-top: 2px;">Minimum <?= htmlspecialchars(format_currency($minPayout, $affCode)) ?></div>
                                        <?php endif; ?>
                                        <?php if ($aff['unpaid_balance'] >= $minPayout): ?>
                                            <span class="badge badge-green" style="font-size: 9px; margin-top: 4px;">ELIGIBLE FOR
                                                PAYOUT</span>
                                        <?php endif; ?>
                                    </td>
                                    <td style="padding: 16px;">
                                        <?php if (($aff['payout_method'] ?? 'local_bank') === 'e_wallet'): ?>
                                            <?php if (!empty($aff['paypal_email'])): ?>
                                                <div style="font-size: 11px; color: var(--text);">
                                                    <strong>PayPal:</strong> <?= htmlspecialchars($aff['paypal_email']) ?>
                                                </div>
                                            <?php endif; ?>
                                            <?php if (!empty($aff['wise_email'])): ?>
                                                <div style="font-size: 11px; color: var(--text);">
                                                    <strong>Wise:</strong> <?= htmlspecialchars($aff['wise_email']) ?>
                                                </div>
                                            <?php endif; ?>
                                            <?php if (!empty($aff['crypto_wallet_address'])): ?>
                                                <div style="font-size: 11px; color: var(--text);">
                                                    <strong>Crypto:</strong> <?= htmlspecialchars($aff['crypto_wallet_address']) ?> (<?= htmlspecialchars($aff['crypto_network'] ?? '') ?>)
                                                </div>
                                            <?php endif; ?>
                                        <?php elseif (($aff['payout_method'] ?? 'local_bank') === 'international_bank'): ?>
                                            <div style="font-size: 11px; color: var(--text);">
                                                <strong><?= htmlspecialchars($aff['bank_name']) ?> (<?= htmlspecialchars($aff['bank_country']) ?>)</strong>
                                            </div>
                                            <div style="font-size: 11px; color: var(--text-2);">
                                                Acc/IBAN: <?= htmlspecialchars($aff['bank_account_number']) ?>
                                            </div>
                                            <div style="font-size: 11px; color: var(--text-3);">
                                                <?= htmlspecialchars($aff['bank_account_holder']) ?> • SWIFT: <?= htmlspecialchars($aff['bank_swift_code']) ?>
                                            </div>
                                        <?php elseif (!empty($aff['bank_name'])): ?>
                                            <div style="font-size: 11px; color: var(--text);">
                                                <strong><?= htmlspecialchars($aff['bank_name']) ?></strong>
                                            </div>
                                            <div style="font-size: 11px; color: var(--text-2);">
                                                <?= htmlspecialchars($aff['bank_account_number']) ?>
                                            </div>
                                            <div style="font-size: 11px; color: var(--text-3);">
                                                <?= htmlspecialchars($aff['bank_account_holder']) ?>
                                            </div>
                                        <?php else: ?>
                                            <div style="font-size: 11px; color: var(--error); font-style: italic;">No payment details
                                                provided</div>
                                        <?php endif; ?>
                                    </td>
                                    <td style="padding: 16px; text-align: center;">
                                        <div style="font-size: 13px; color: var(--text-2);"><?= $aff['earnings_count'] ?></div>
                                    </td>
                                    <td style="padding: 16px; text-align: right;">
                                        <form method="POST" action="<?= url('admin/payouts/manual/' . $aff['id']) ?>"
                                            onsubmit="return confirm(<?= js('Pay ' . format_currency($aff['unpaid_balance'], $affCode) . ' to ' . $aff['name'] . ' now?') ?>)">
                                            <?php csrf_field(); ?>
                                            <input type="hidden" name="currency" value="<?= htmlspecialchars($affCode) ?>">
                                            <button type="submit" class="btn btn-primary"
                                                style="padding: 6px 12px; font-size: 11px;">
                                                Process payout
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- 2. Recorded Payout Requests Table -->
    <div class="card">
        <div class="card-header">
            <div>
                <h3 class="card-title">Processing and past payouts</h3>
                <div class="card-sub">History of payout requests generated by the system.</div>
            </div>
        </div>
        <div class="card-body" style="padding: 0;">
            <div style="overflow-x: auto;">
                <table style="width: 100%; border-collapse: collapse;">
                    <thead>
                        <tr style="border-bottom: 1px solid var(--border); background: var(--surface-2);">
                            <th style="padding: 16px; text-align: left;">Date</th>
                            <th style="padding: 16px; text-align: left;">Affiliate</th>
                            <th style="padding: 16px; text-align: left;">Amount</th>
                            <th style="padding: 16px; text-align: left;">Bank details</th>
                            <th style="padding: 16px; text-align: left;">Status</th>
                            <th style="padding: 16px; text-align: right;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($payouts)): ?>
                            <tr>
                                <td colspan="6" style="padding: 40px; text-align: center; color: var(--text-3);">No
                                    generated payout requests found.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($payouts as $payout): ?>
                                <tr style="border-bottom: 1px solid var(--border);">
                                    <td style="padding: 16px;">
                                        <div style="font-size: 13px; color: var(--text);">
                                            <?= local_date($payout['created_at'], 'M j, Y') ?>
                                        </div>
                                        <div style="font-size: 11px; color: var(--text-3);">
                                            <?= local_date($payout['created_at'], 'H:i') ?>
                                        </div>
                                    </td>
                                    <td style="padding: 16px;">
                                        <div style="font-weight: 600; color: var(--text);">
                                            <?= htmlspecialchars($payout['user_name']) ?>
                                        </div>
                                        <div style="font-size: 11px; color: var(--text-2);">
                                            <?= htmlspecialchars($payout['user_email']) ?>
                                        </div>
                                    </td>
                                    <td style="padding: 16px;">
                                        <div style="font-weight: 700; color: var(--text);">
                                            <?= htmlspecialchars(format_currency($payout['amount'], row_currency($payout))) ?>
                                        </div>
                                    </td>
                                    <td style="padding: 16px;">
                                        <?php if (($payout['payout_method'] ?? 'local_bank') === 'e_wallet'): ?>
                                            <?php if (!empty($payout['paypal_email'])): ?>
                                                <div style="font-size: 11px; color: var(--text);">
                                                    <strong>PayPal:</strong> <?= htmlspecialchars($payout['paypal_email']) ?>
                                                </div>
                                            <?php endif; ?>
                                            <?php if (!empty($payout['wise_email'])): ?>
                                                <div style="font-size: 11px; color: var(--text);">
                                                    <strong>Wise:</strong> <?= htmlspecialchars($payout['wise_email']) ?>
                                                </div>
                                            <?php endif; ?>
                                            <?php if (!empty($payout['crypto_wallet_address'])): ?>
                                                <div style="font-size: 11px; color: var(--text);">
                                                    <strong>Crypto:</strong> <?= htmlspecialchars($payout['crypto_wallet_address']) ?> (<?= htmlspecialchars($payout['crypto_network'] ?? '') ?>)
                                                </div>
                                            <?php endif; ?>
                                        <?php elseif (($payout['payout_method'] ?? 'local_bank') === 'international_bank'): ?>
                                            <div style="font-size: 11px; color: var(--text);">
                                                <strong><?= htmlspecialchars($payout['bank_name']) ?> (<?= htmlspecialchars($payout['bank_country']) ?>)</strong>
                                            </div>
                                            <div style="font-size: 11px; color: var(--text-2);">
                                                Acc/IBAN: <?= htmlspecialchars($payout['bank_account_number']) ?>
                                            </div>
                                            <div style="font-size: 11px; color: var(--text-3);">
                                                <?= htmlspecialchars($payout['bank_account_holder']) ?> • SWIFT: <?= htmlspecialchars($payout['bank_swift_code']) ?>
                                            </div>
                                        <?php else: ?>
                                            <div style="font-size: 11px; color: var(--text);">
                                                <strong><?= htmlspecialchars($payout['bank_name']) ?></strong>
                                            </div>
                                            <div style="font-size: 11px; color: var(--text-2);">
                                                <?= htmlspecialchars($payout['bank_account_number']) ?>
                                            </div>
                                            <div style="font-size: 11px; color: var(--text-3);">
                                                <?= htmlspecialchars($payout['bank_account_holder']) ?>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td style="padding: 16px;">
                                        <?php
                                        $statusClass = 'badge-gray';
                                        if ($payout['status'] === 'completed')
                                            $statusClass = 'badge-green';
                                        if ($payout['status'] === 'failed')
                                            $statusClass = 'badge-accent';
                                        if ($payout['status'] === 'processing')
                                            $statusClass = 'badge-accent';
                                        ?>
                                        <span class="badge <?= $statusClass ?>"><?= strtoupper($payout['status']) ?></span>
                                        <?php if (!empty($payout['notes'])): ?>
                                            <div
                                                style="font-size: 11px; color: <?= $payout['status'] === 'failed' ? 'var(--error)' : 'var(--text-3)' ?>; margin-top: 6px; padding: 4px 8px; background: rgba(0,0,0,0.03); border-radius: 4px; line-height: 1.4;">
                                                <i class="fas fa-comment-alt" style="margin-right: 4px; font-size: 9px;"></i>
                                                <?= htmlspecialchars($payout['notes']) ?>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td style="padding: 16px; text-align: right;">
                                        <button
                                            onclick="openStatusModal(<?= (int) $payout['id'] ?>, <?= js((string) $payout['status']) ?>, <?= js((string) ($payout['notes'] ?? '')) ?>)"
                                            class="btn btn-ghost" style="padding: 6px 12px; font-size: 11px;">
                                            Update
                                        </button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
                </div>
                <?php
                $pagerPage = $page ?? 1;
                $pagerPages = $totalPages ?? 1;
                $pagerTotal = $totalPayouts ?? null;
                $pagerUrl = fn($p) => url('admin/payouts?page=' . $p);
                require __DIR__ . '/../partials/pager.php';
                ?>
            </div>
        </div>
    </div>

<!-- Modal for Status update -->
<div id="statusModal"
    style="display:none; position:fixed; inset:0; background:rgba(0,0,0,0.5); z-index:1000; align-items:center; justify-content:center; padding:20px;">
    <div class="card" style="max-width:400px; width:100%;">
        <div class="card-header">
            <h3 class="card-title">Update payout status</h3>
        </div>
        <div class="card-body">
            <form id="statusForm" method="POST" action="">
                <?php csrf_field(); ?>
                <div class="form-group">
                    <label class="form-label">Status</label>
                    <select name="status" class="form-input" id="modalStatus">
                        <option value="processing">Processing</option>
                        <option value="completed">Completed</option>
                        <option value="failed">Failed</option>
                    </select>
                </div>
                <div class="form-group" id="notesGroup">
                    <label class="form-label">Reason or notes</label>
                    <textarea name="notes" id="modalNotes" class="form-input" style="height:80px;"
                        placeholder="Optional notes..."></textarea>
                    <div style="margin-top: 8px; display: flex; flex-wrap: wrap; gap: 6px;">
                        <button type="button" class="btn btn-ghost"
                            style="font-size: 10px; padding: 4px 8px; border: 1px solid var(--border);"
                            onclick="setQuickNote('Bank details incomplete. Please update your profile.')">Missing bank
                            details</button>
                        <button type="button" class="btn btn-ghost"
                            style="font-size: 10px; padding: 4px 8px; border: 1px solid var(--border);"
                            onclick="setQuickNote('Incorrect account number. Please verify and update.')">Wrong account
                            number</button>
                        <button type="button" class="btn btn-ghost"
                            style="font-size: 10px; padding: 4px 8px; border: 1px solid var(--border);"
                            onclick="setQuickNote('Payment processed successfully.')">Payment done</button>
                    </div>
                </div>
                <div style="display:flex; justify-content:flex-end; gap:10px;">
                    <button type="button" onclick="closeStatusModal()" class="btn btn-ghost">Cancel</button>
                    <button type="submit" class="btn btn-primary">Save changes</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
    function setQuickNote(text) {
        document.getElementById('modalNotes').value = text;
        document.getElementById('modalStatus').value = 'failed';
    }

    function openStatusModal(id, status, notes) {
        const modal = document.getElementById('statusModal');
        const form = document.getElementById('statusForm');
        form.action = '<?= url('admin/payouts') ?>/' + id;
        document.getElementById('modalStatus').value = status;
        document.getElementById('modalNotes').value = notes;
        modal.style.display = 'flex';
    }

    function closeStatusModal() {
        document.getElementById('statusModal').style.display = 'none';
    }

    window.onclick = function (event) {
        const modal = document.getElementById('statusModal');
        if (event.target == modal) {
            closeStatusModal();
        }
    }
</script>
<?php $content = ob_get_clean(); ?>
<?php require __DIR__ . '/../layout.php'; ?>
