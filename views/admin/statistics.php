<?php ob_start(); ?>
<div class="page">
    <div class="page-header" style="margin-bottom: 32px; display: flex; flex-wrap: wrap; gap: 16px; align-items: flex-end; justify-content: space-between;">
        <div>
            <h1 class="page-title">Statistics</h1>
            <div class="page-desc">Sign-ups, sign-ins and revenue at a glance.</div>
        </div>
        <?php if (count($revCurrencies) > 1): ?>
            <nav class="st-cur" aria-label="Revenue currency">
                <span class="st-filter-label">Revenue in</span>
                <?php foreach ($revCurrencies as $code): ?>
                    <a href="<?= htmlspecialchars(url('admin/statistics?' . http_build_query(array_filter(['cur' => $code, 'from' => $_GET['from'] ?? null, 'to' => $_GET['to'] ?? null])))) ?>"
                        class="btn <?= $code === $cur ? 'btn-primary' : 'btn-ghost' ?> btn-sm"<?= $code === $cur ? ' aria-current="page"' : '' ?>><?= htmlspecialchars($code) ?></a>
                <?php endforeach; ?>
            </nav>
        <?php endif; ?>
    </div>

    <style>
        .stat-grid-3x2 {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 20px;
            margin-bottom: 24px;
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

        .stat-card > div:last-child {
            min-width: 0;
        }

        .stat-card-label {
            font-size: 12px;
            font-weight: 600;
            color: var(--text-2);
            line-height: 1.3;
        }

        .st-hint {
            font-size: 12px;
            color: var(--text-2);
            white-space: nowrap;
        }

        .st-cur {
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
            align-items: center;
        }

        .st-filter-label {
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
        }

        .secondary-stats {
            display: grid; 
            grid-template-columns: repeat(auto-fit, minmax(320px, 1fr)); 
            gap: 24px;
        }

        .stats-filter-form {
            display: flex; 
            gap: 10px; 
            align-items: center;
        }

        @media (max-width: 1024px) {
            .stat-grid-3x2 {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        @media (max-width: 768px) {
            .stat-grid-3x2 {
                grid-template-columns: repeat(2, 1fr);
                gap: 10px;
            }
            .stat-card {
                padding: 10px 12px;
                gap: 10px;
                flex-direction: row;
                align-items: center;
                min-height: 60px;
            }
            .stat-card-icon {
                width: 32px;
                height: 32px;
                font-size: 14px;
                border-radius: 6px;
            }
            .stat-card-value {
                font-size: 15px;
                margin-top: 0;
            }
            .stat-card-label {
                font-size: 11px;
                margin-bottom: 2px;
            }
            .stat-card-value {
                overflow-wrap: anywhere;
            }
            .st-hint {
                display: none;
            }
            .secondary-stats {
                grid-template-columns: 1fr;
            }
            .stats-filter-form {
                display: grid;
                grid-template-columns: 1fr 1fr;
                gap: 8px;
                width: 100%;
            }
            .stats-filter-form > div {
                min-width: 0;
            }
            .stats-filter-form > div {
                flex-direction: column;
                align-items: stretch !important;
                gap: 4px !important;
            }
            .stats-filter-form input {
                width: 100% !important;
                min-width: 0;
            }
            .stats-filter-form .btn {
                height: 36px;
            }
            .chart-container {
                height: 250px !important;
            }
        }
    </style>

    <!-- Top Level Dashboard -->
    <div class="stat-grid-3x2">
        <!-- Logins Today -->
        <div class="card stat-card">
            <div class="stat-card-icon" style="background: color-mix(in srgb, var(--purple) 12%, transparent); color: var(--purple);">
                <i class="fas fa-user-check" aria-hidden="true"></i>
            </div>
            <div>
                <div class="stat-card-label">Sign-ins today</div>
                <div class="stat-card-value"><?= number_format($loginsToday) ?></div>
            </div>
        </div>

        <!-- Active PRO Users -->
        <?php if (setting('billing_enabled', '1') === '1'): ?>
        <div class="card stat-card">
            <div class="stat-card-icon" style="background: var(--success-soft); color: var(--success);">
                <i class="fas fa-crown" aria-hidden="true"></i>
            </div>
            <div>
                <div class="stat-card-label">Paying users</div>
                <div class="stat-card-value"><?= number_format($activeProUsers) ?></div>
            </div>
        </div>
        <?php endif; ?>

        <!-- Total Users -->
        <div class="card stat-card">
            <div class="stat-card-icon" style="background: var(--info-soft); color: var(--info);">
                <i class="fas fa-users" aria-hidden="true"></i>
            </div>
            <div>
                <div class="stat-card-label">All users</div>
                <div class="stat-card-value"><?= number_format($totalUsers) ?></div>
            </div>
        </div>

        <?php if (setting('billing_enabled', '1') === '1'): ?>
        <!-- Today Revenue -->
        <div class="card stat-card">
            <div class="stat-card-icon" style="background: var(--success-soft); color: var(--success);">
                <i class="fas fa-chart-line" aria-hidden="true"></i>
            </div>
            <div>
                <div class="stat-card-label">Revenue today</div>
                <div class="stat-card-value"><?= format_currency($revenueToday, $cur) ?></div>
            </div>
        </div>

        <!-- Month Revenue -->
        <div class="card stat-card">
            <div class="stat-card-icon" style="background: var(--info-soft); color: var(--info);">
                <i class="fas fa-calendar-check" aria-hidden="true"></i>
            </div>
            <div>
                <div class="stat-card-label">Revenue this month</div>
                <div class="stat-card-value"><?= format_currency($revenueMonth, $cur) ?></div>
            </div>
        </div>

        <!-- Lifetime Revenue -->
        <div class="card stat-card">
            <div class="stat-card-icon" style="background: var(--warning-soft); color: var(--warning);">
                <i class="fas fa-money-bill-trend-up" aria-hidden="true"></i>
            </div>
            <div>
                <div class="stat-card-label">Revenue, all time</div>
                <div class="stat-card-value"><?= format_currency($revenue, $cur) ?></div>
            </div>
        </div>
        <?php endif; ?>
    </div>

    <!-- Secondary Stats -->
    <div class="secondary-stats">

        <!-- User Growth -->
        <div class="card">
            <div class="card-header">
                <h2 class="card-title">New users</h2>
                <span class="st-hint"><i class="fas fa-chart-line" aria-hidden="true"></i> Recent sign-ups</span>
            </div>
            <div class="card-body">
                <div style="display: flex; flex-direction: column; gap: 16px;">
                    <div
                        style="display: flex; justify-content: space-between; align-items: center; padding-bottom: 16px; border-bottom: 1px solid var(--border);">
                        <div style="display: flex; align-items: center; gap: 12px;">
                            <div
                                style="width: 36px; height: 36px; border-radius: 8px; background: var(--surface-2); display: flex; align-items: center; justify-content: center; color: var(--text-2);">
                                <i class="fas fa-user-plus" aria-hidden="true"></i>
                            </div>
                            <div>
                                <div style="font-size: 14px; font-weight: 600; color: var(--text);">Joined today</div>
                                <div style="font-size: 12px; color: var(--text-2);">Accounts created today</div>
                            </div>
                        </div>
                        <div style="font-size: 20px; font-weight: 700; color: var(--accent-ink);">
                            <?= number_format($joinedToday) ?>
                        </div>
                    </div>

                    <div style="display: flex; justify-content: space-between; align-items: center;">
                        <div style="display: flex; align-items: center; gap: 12px;">
                            <div
                                style="width: 36px; height: 36px; border-radius: 8px; background: var(--surface-2); display: flex; align-items: center; justify-content: center; color: var(--text-2);">
                                <i class="fas fa-calendar-alt" aria-hidden="true"></i>
                            </div>
                            <div>
                                <div style="font-size: 14px; font-weight: 600; color: var(--text);">Joined this month</div>
                                <div style="font-size: 12px; color: var(--text-2);">Accounts created this month</div>
                            </div>
                        </div>
                        <div style="font-size: 20px; font-weight: 700; color: var(--text);">
                            <?= number_format($joinedThisMonth) ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Affiliate Payouts -->
        <?php if (setting('billing_enabled', '1') === '1' && setting('affiliate_enabled', '1') === '1'): ?>
        <div class="card">
            <div class="card-header">
                <h2 class="card-title">Affiliate payouts</h2>
                <span class="st-hint"><i class="fas fa-hand-holding-usd" aria-hidden="true"></i> Commissions</span>
            </div>
            <div class="card-body">
                <div style="display: flex; flex-direction: column; gap: 16px;">
                    <div
                        style="display: flex; justify-content: space-between; align-items: center; padding-bottom: 16px; border-bottom: 1px solid var(--border);">
                        <div style="display: flex; align-items: center; gap: 12px;">
                            <div
                                style="width: 36px; height: 36px; border-radius: 8px; background: var(--warning-soft); display: flex; align-items: center; justify-content: center; color: var(--warning);">
                                <i class="fas fa-hourglass-half" aria-hidden="true"></i>
                            </div>
                            <div>
                                <div style="font-size: 14px; font-weight: 600; color: var(--text);">Processing</div>
                                <div style="font-size: 12px; color: var(--text-2);">Payouts not sent yet</div>
                            </div>
                        </div>
                        <div
                            style="font-size: 18px; font-weight: 700; color: <?= $payoutsProcessing > 0 ? 'var(--warning)' : 'var(--text-2)' ?>;">
                            <?= format_currency($payoutsProcessing, $cur) ?>
                        </div>
                    </div>

                    <div style="display: flex; justify-content: space-between; align-items: center;">
                        <div style="display: flex; align-items: center; gap: 12px;">
                            <div
                                style="width: 36px; height: 36px; border-radius: 8px; background: var(--success-soft); display: flex; align-items: center; justify-content: center; color: var(--success);">
                                <i class="fas fa-check-circle" aria-hidden="true"></i>
                            </div>
                            <div>
                                <div style="font-size: 14px; font-weight: 600; color: var(--text);">Paid</div>
                                <div style="font-size: 12px; color: var(--text-2);">Payouts sent</div>
                            </div>
                        </div>
                        <div style="font-size: 18px; font-weight: 700; color: var(--success);">
                            <?= format_currency($payoutsCompleted, $cur) ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>

    </div>

    <?php if (setting('billing_enabled', '1') === '1'): ?>
    <!-- Revenue Chart -->
    <div class="card" style="margin-top: 24px;">
        <div class="card-header">
            <h2 class="card-title">Revenue by month</h2>
            <span class="st-hint"><i class="fas fa-chart-line" aria-hidden="true"></i> Last 12 months</span>
        </div>
        <div class="card-body">
            <div class="chart-container" id="revenueChart" style="width: 100%; height: 350px;"></div>
        </div>
    </div>
    <?php endif; ?>

    <?php if (setting('billing_enabled', '1') === '1'): ?>
    <!-- Daily Transaction List with Filter -->
    <div class="card" style="margin-top: 24px;">
        <div class="card-header" style="flex-wrap: wrap; gap: 16px;">
            <div>
                <h2 class="card-title">Payments by day</h2>
                <p class="card-sub">Paid transactions, grouped by day.</p>
            </div>
            <form method="GET" action="<?= url('admin/statistics') ?>" class="stats-filter-form">
                <div style="display: flex; gap: 6px; align-items: center;">
                    <label class="st-filter-label" for="st-from">From</label>
                    <input type="date" name="from" id="st-from" value="<?= htmlspecialchars($from) ?>" class="form-input"
                        style="padding: 5px 10px; font-size: 13px; width: auto;">
                </div>
                <div style="display: flex; gap: 6px; align-items: center;">
                    <label class="st-filter-label" for="st-to">To</label>
                    <input type="date" name="to" id="st-to" value="<?= htmlspecialchars($to) ?>" class="form-input"
                        style="padding: 5px 10px; font-size: 13px; width: auto;">
                </div>
                <?php if (count($revCurrencies) > 1): ?><input type="hidden" name="cur" value="<?= htmlspecialchars($cur) ?>"><?php endif; ?>
                <button type="submit" class="btn btn-primary"
                    style="padding: 6px 12px; font-size: 13px; white-space: nowrap;">Apply</button>
                <?php if (isset($_GET['from']) || isset($_GET['to'])): ?>
                    <a href="<?= htmlspecialchars(url('admin/statistics' . (count($revCurrencies) > 1 ? '?cur=' . urlencode($cur) : ''))) ?>" class="btn btn-ghost"
                        style="padding: 6px 12px; font-size: 13px; white-space: nowrap;">Clear</a>
                <?php endif; ?>
            </form>
        </div>
        <div class="card-body" style="padding: 0;">
            <div style="overflow-x: auto;">
                <table>
                    <thead>
                        <tr>
                            <th style="padding: 16px; width: 40%;">Date</th>
                            <th style="padding: 16px; text-align: center;">Paid transactions</th>
                            <th style="padding: 16px; text-align: right;">Revenue</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($dailyTransactions)): ?>
                            <tr>
                                <td colspan="3"
                                    style="padding: 40px; text-align: center; color: var(--text-2);">
                                    No paid transactions in these dates.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($dailyTransactions as $row): ?>
                                <tr>
                                    <td style="padding: 16px; font-weight: 600;">
                                        <?= date('M j, Y', strtotime($row['date'])) ?>
                                        <span
                                            style="font-size: 12px; font-weight: normal; color: var(--text-2); margin-left: 8px;">
                                            <?= date('D', strtotime($row['date'])) ?>
                                        </span>
                                    </td>
                                    <td style="padding: 16px; text-align: center;">
                                        <div style="font-weight: 700; color: var(--text-2);"><?= $row['tx_count'] ?></div>
                                    </td>
                                    <td style="padding: 16px; text-align: right; color: var(--accent-ink); font-weight: 700;">
                                        <?= format_currency($row['total_amount'], $cur) ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                    <?php if (!empty($dailyTransactions)):
                        $grandTotal = array_sum(array_column($dailyTransactions, 'total_amount'));
                        $totalTxs = array_sum(array_column($dailyTransactions, 'tx_count'));
                        ?>
                        <tfoot style="background: var(--surface-2); font-weight: 700;">
                            <tr>
                                <td style="padding: 16px;">Total for these dates</td>
                                <td style="padding: 16px; text-align: center;"><?= $totalTxs ?></td>
                                <td style="padding: 16px; text-align: right; color: var(--accent-ink);"><?= format_currency($grandTotal, $cur) ?>
                                </td>
                            </tr>
                        </tfoot>
                    <?php endif; ?>
                </table>
            </div>
        </div>
    </div>
    <?php endif; ?>
</div>

<script src="<?= htmlspecialchars(url('assets/lx-chart.js')) ?>?v=<?= (int) @filemtime(ROOT_PATH . '/public/assets/lx-chart.js') ?>"></script>
<script>
    // Drawn by LaunchX's own chart script: colours follow the theme by themselves
    document.addEventListener('DOMContentLoaded', function () {
        const host = document.getElementById('revenueChart');
        if (!host || !window.LxChart) return;
        const cur = <?= json_encode([
            'symbol' => currency_meta($cur)['symbol'],
            'position' => currency_meta($cur)['position'],
            'decimals' => currency_decimals($cur),
        ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?>;
        const money = function (v) {
            const n = v.toLocaleString(undefined, { minimumFractionDigits: cur.decimals, maximumFractionDigits: cur.decimals });
            if (cur.position === 'postfix') return n + ' ' + cur.symbol;
            return cur.symbol + (/\p{L}$/u.test(cur.symbol) ? ' ' : '') + n; // as currency_join() in helpers.php
        };
        LxChart(host, {
            type: 'line',
            labels: <?= json_encode($chartLabels, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?>,
            values: <?= json_encode($chartData) ?>,
            name: 'Revenue',
            labelsName: 'Month',
            label: 'Line chart of revenue for each of the last 12 months',
            format: money,
            partial: true, // this month isn't over yet
            empty: 'No revenue in the last 12 months yet.',
        });
    });
</script>

<?php $content = ob_get_clean(); ?>
<?php require __DIR__ . '/../layout.php'; ?>
