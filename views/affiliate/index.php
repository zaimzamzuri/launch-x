<?php
/** @var array $user */
/** @var string|null $error */
/** @var string|null $success */
/** @var array $monthlyEarnings currency code => amount */
/** @var array $totalEarnings currency code => amount */
/** @var int $activeReferralsCount */
/** @var int $totalReferralsCount */
/** @var array $cycleEarnings currency code => unpaid amount */
/** @var array $referredUsers */
/** @var bool $isPro */
/** @var array $earnings */
/** @var array $payoutRequests */

$error = $error ?? null;
$success = $success ?? null;
$user = $user ?? auth();
$monthlyEarnings = $monthlyEarnings ?? [];
$totalEarnings = $totalEarnings ?? [];
$activeReferralsCount = $activeReferralsCount ?? 0;
$totalReferralsCount = $totalReferralsCount ?? 0;
$cycleEarnings = $cycleEarnings ?? [];
// Amounts in more than one currency sit on their own lines, a little smaller
$amountsStyle = fn(array $a) => count($a) > 1 ? 'font-size: 17px; line-height: 1.35;' : '';
$referredUsers = $referredUsers ?? [];
$isPro = $isPro ?? false;
$earnings = $earnings ?? [];
$payoutRequests = $payoutRequests ?? [];

ob_start(); ?>
<div class="page">
    <div class="page-header" style="display: flex; justify-content: space-between; align-items: flex-start; gap: 20px;">
        <div>
            <h1 class="page-title">Affiliate program</h1>
            <div class="page-desc">Share <?= htmlspecialchars(setting('app_name', 'LaunchX')) ?> with your audience and
                earn lifetime commissions on every transaction.
            </div>
        </div>
        <a href="<?= url('affiliate/rankings') ?>" class="btn btn-ghost"
            style="padding: 8px 16px; border: 1px solid var(--border); white-space: nowrap;">
            <i class="fas fa-trophy" style="margin-right: 8px; color: var(--warning);"></i> Rankings
        </a>
    </div>

    <?php if ($error): ?>
        <div class="alert alert-error" style="margin-bottom: 24px; display: flex; align-items: center; gap: 12px;">
            <i class="fas fa-exclamation-circle" style="font-size: 18px;"></i>
            <span style="font-weight: 500;"><?= htmlspecialchars($error) ?></span>
        </div>
    <?php endif; ?>

    <?php if ($success): ?>
        <div class="alert alert-success" style="margin-bottom: 24px;">
            <?= htmlspecialchars($success) ?>
        </div>
    <?php endif; ?>

    <style>
        .stat-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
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

        .stat-card-label {
            font-size: 11px;
            font-weight: 700;
            color: var(--text-3);
            text-transform: uppercase;
            letter-spacing: 0.05em;
        }

        .stat-card-value {
            font-size: 24px;
            font-weight: 700;
            color: var(--text);
            line-height: 1.2;
            margin-top: 4px;
        }

        @media (max-width: 768px) {
            .stat-grid {
                grid-template-columns: repeat(2, 1fr);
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

            .withdrawal-header {
                text-align: center;
                flex-direction: column !important;
                align-items: center !important;
            }

            .withdrawal-info {
                text-align: center !important;
                width: 100%;
                min-width: 100% !important;
                margin-top: 8px;
            }
        }
    </style>

    <!-- Professional Stats Grid -->
    <div class="stat-grid">
        <!-- Month Earnings -->
        <div class="card stat-card">
            <div class="stat-card-icon" style="background: rgba(16, 185, 129, 0.1); color: var(--success);">
                <i class="fas fa-calendar-alt"></i>
            </div>
            <div>
                <div class="stat-card-label">This month's earnings</div>
                <div class="stat-card-value" style="<?= $amountsStyle($monthlyEarnings) ?>"><?= format_amounts_html($monthlyEarnings) ?></div>
            </div>
        </div>

        <!-- Lifetime Earnings -->
        <div class="card stat-card">
            <div class="stat-card-icon" style="background: rgba(var(--accent-rgb), 0.1); color: var(--accent-ink);">
                <i class="fas fa-wallet"></i>
            </div>
            <div>
                <div class="stat-card-label">Lifetime earnings</div>
                <div class="stat-card-value" style="<?= $amountsStyle($totalEarnings) ?>"><?= format_amounts_html($totalEarnings) ?></div>
            </div>
        </div>

        <!-- Earning Rate -->
        <div class="card stat-card">
            <div class="stat-card-icon" style="background: rgba(59, 130, 246, 0.1); color: var(--info);">
                <i class="fas fa-percentage"></i>
            </div>
            <div>
                <div class="stat-card-label">Commission rate</div>
                <div class="stat-card-value">
                    <?= (float) ($isPro ? setting('affiliate_rate_pro', '30') : setting('affiliate_rate_free', '10')) ?>%
                </div>
                <?php if (!$isPro): ?>
                    <a href="<?= url('subscription') ?>"
                        style="font-size: 10px; color: var(--accent-ink); text-decoration: none; font-weight: 700; display: block; margin-top: 2px;">
                        <span style="text-decoration: underline;">Upgrade</span> for
                        <?= (float) setting('affiliate_rate_pro', '30') ?>% rate
                    </a>
                <?php endif; ?>
            </div>
        </div>

        <!-- Total Referrals -->
        <div class="card stat-card">
            <div class="stat-card-icon" style="background: rgba(245, 158, 11, 0.1); color: var(--warning);">
                <i class="fas fa-users"></i>
            </div>
            <div>
                <div class="stat-card-label">Referrals</div>
                <div class="stat-card-value"><?= number_format($totalReferralsCount) ?></div>
            </div>
        </div>
    </div>

    <div class="card" style="margin-bottom: 24px;">
        <div class="card-body">
            <div class="withdrawal-header"
                style="display: flex; justify-content: space-between; align-items: flex-end; flex-wrap: wrap; gap: 16px; margin-bottom: 16px;">
                <div style="flex: 1; min-width: 200px;">
                    <h3 style="margin: 0 0 4px 0; font-size: 16px; font-weight: 700; color: var(--text);">Withdrawal
                        progress</h3>
                    <?php $balances = $cycleEarnings ?: [strtoupper(current_currency_code()) => 0.0]; ?>
                    <div style="font-size: 13px; color: var(--text-2); line-height: 1.4;">
                        <?php if (count($balances) > 1): ?>
                            You earn in more than one currency. Each one is paid on its own, once it reaches its minimum.
                        <?php elseif (($onlyMin = affiliate_min_payout(array_key_first($balances))) > 0): ?>
                            You need to reach <strong style="color: var(--text);"><?= htmlspecialchars(format_currency($onlyMin, array_key_first($balances))) ?></strong>
                            to qualify for the next payout cycle.
                        <?php else: ?>
                            Any unpaid balance is paid on the next payout day.
                        <?php endif; ?>
                    </div>
                </div>
                <div class="withdrawal-info" style="text-align: right; min-width: 150px; flex-shrink: 0;">
                    <a href="<?= url('user/' . hash_id(auth()['id'])) ?>"
                        style="font-size: 11px; color: var(--accent-ink); text-decoration: none; font-weight: 600; display: inline-block; margin-top: 4px;">
                        <i class="fas fa-university"></i> Update bank details
                    </a>
                </div>
            </div>

            <?php foreach ($balances as $balCode => $balance):
                $minPayout = affiliate_min_payout($balCode);
                $progress = $minPayout > 0 ? min(100, ($balance / $minPayout) * 100) : ($balance > 0 ? 100 : 0); ?>
                <div style="display: flex; justify-content: space-between; align-items: baseline; gap: 12px; margin-bottom: 6px;">
                    <span style="font-size: 12px; font-weight: 700; color: var(--text-2);"><?= count($balances) > 1 ? htmlspecialchars($balCode) : 'Unpaid balance' ?></span>
                    <span style="font-size: 16px; font-weight: 800; color: var(--accent-ink);">
                        <?= htmlspecialchars(format_currency($balance, $balCode)) ?><?php if ($minPayout > 0): ?> / <?= htmlspecialchars(format_currency($minPayout, $balCode)) ?><?php endif; ?>
                    </span>
                </div>
                <div role="progressbar" aria-label="<?= htmlspecialchars($balCode) ?> balance toward the minimum payout" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= (int) round($progress) ?>"
                    style="height: 8px; background: var(--surface-2); border: 1px solid var(--border); border-radius: 8px; overflow: hidden; margin-bottom: 16px;">
                    <div
                        style="width: <?= $progress ?>%; height: 100%; background: linear-gradient(90deg, var(--accent), #10b981); transition: width 0.5s ease;">
                    </div>
                </div>
            <?php endforeach; ?>

            <div
                style="display: flex; align-items: flex-start; gap: 12px; padding: 12px; background: var(--accent-soft); border-radius: 8px;">
                <i class="fas fa-info-circle" style="color: var(--accent-ink); margin-top: 2px;"></i>
                <div style="font-size: 12px; color: var(--text-2); line-height: 1.5;">
                    <?php $pDay = setting('affiliate_payout_day', '15'); ?>
                    <strong style="color: var(--text);">Automatic payouts:</strong> Your commission will be
                    automatically processed on the
                    <strong><?= $pDay ?><?= in_array($pDay, [1, 21, 31]) ? 'st' : (in_array($pDay, [2, 22]) ? 'nd' : (in_array($pDay, [3, 23]) ? 'rd' : 'th')) ?>
                        day of every month</strong> once your balance reaches the minimum.

                    <span id="payout-note-toggle"
                        style="color: var(--accent-ink); cursor: pointer; font-weight: 700; margin-left: 4px;"
                        onclick="togglePayoutNote()">Read more &gt;</span>

                    <div id="payout-note"
                        style="display: none; margin-top: 8px; font-size: 11px; opacity: 0.8; border-top: 1px dashed var(--border); padding-top: 8px;">
                        Note: If your unpaid balance does not meet the minimum threshold by the
                        <strong><?= $pDay ?><?= in_array($pDay, [1, 21, 31]) ? 'st' : (in_array($pDay, [2, 22]) ? 'nd' : (in_array($pDay, [3, 23]) ? 'rd' : 'th')) ?></strong>,
                        it will automatically carry forward to the next cycle.
                    </div>
                </div>
            </div>
        </div>
    </div>



    <div class="card" style="margin-bottom: 24px;">
        <div class="card-header" style="display: flex; justify-content: space-between; align-items: center;">
            <h2 class="card-title">Your affiliate link</h2>
            <button type="submit" form="affiliate-link-form" class="btn btn-primary"
                style="padding: 6px 16px; font-size: 13px;">Save link</button>
        </div>
        <div class="card-body">
            <?php if ($error && strpos($error, 'affiliate link') !== false): ?>
                <div
                    style="margin-bottom: 20px; padding: 12px; background: rgba(239, 68, 68, 0.1); border: 1px solid rgba(239, 68, 68, 0.2); border-radius: 8px; color: var(--error); font-size: 13px; display: flex; align-items: center; gap: 10px;">
                    <i class="fas fa-exclamation-triangle"></i>
                    <strong>Error:</strong> <?= htmlspecialchars($error) ?>
                </div>
            <?php endif; ?>

            <form method="POST" id="affiliate-link-form"
                style="display: flex; gap: 12px; align-items: flex-end; flex-wrap: wrap;">
                <?php csrf_field(); ?>
                <div class="form-group" style="flex: 1; min-width: 250px; margin-bottom: 0;">
                    <label class="form-label" style="font-size: 13px;">Custom ID</label>
                    <div
                        style="display: flex; align-items: center; background: var(--surface-2); border: 1px solid var(--border); border-radius: 8px; overflow: hidden;">
                        <span
                            style="padding: 10px 14px; background: var(--surface-2); color: var(--text-3); font-size: 14px; border-right: 1px solid var(--border); white-space: nowrap; flex-shrink: 0;">
                            <?= parse_url(url(''), PHP_URL_SCHEME) . '://' . parse_url(url(''), PHP_URL_HOST) ?>?i=
                        </span>
                        <input type="text" name="affiliate_tag" class="form-input" aria-label="The end of your link"
                            style="border: none; border-radius: 0; box-shadow: none; flex: 1; min-width: 100px;"
                            value="<?= htmlspecialchars($user['affiliate_tag'] ?? '') ?>" placeholder="custom-name"
                            required>
                    </div>
                </div>
            </form>

            <?php if (!empty($user['affiliate_tag'])): ?>
                <div
                    style="margin-top: 24px; padding: 16px; background: rgba(16, 185, 129, 0.1); border: 1px dashed #10b981; border-radius: 8px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 16px;">
                    <div style="flex: 1; min-width: 200px;">
                        <div
                            style="font-size: 12px; font-weight: 700; color: var(--success); text-transform: uppercase; margin-bottom: 4px;">
                            Share this link</div>
                        <?php $affLink = url('?i=' . urlencode($user['affiliate_tag'])); ?>
                        <div style="font-size: 16px; font-weight: 600; color: var(--text); word-break: break-all;"
                            id="affiliate-link-text">
                            <?= htmlspecialchars($affLink) ?>
                        </div>
                    </div>
                    <button type="button" class="btn btn-ghost"
                        style="color: var(--success); border: 1px solid rgba(16,185,129,0.3); padding: 8px 16px;"
                        data-link="<?= htmlspecialchars($affLink) ?>" onclick="copyAffiliateLink(this)">
                        <i class="fas fa-copy" style="margin-right: 6px;"></i> Copy
                    </button>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Referrals Table -->
    <div class="card">
        <div class="card-header" style="justify-content: space-between;">
            <h3 class="card-title">Users invited</h3>
            <?php if (!$isPro): ?>
                <a href="<?= url('subscription') ?>" class="btn btn-primary" style="padding: 6px 12px; font-size: 11px;">
                    Upgrade to see user details
                </a>
            <?php endif; ?>
        </div>
        <div class="card-body" style="padding: 0;">
            <div style="overflow-x: auto;">
                <table style="width: 100%; border-collapse: collapse;">
                    <thead>
                        <tr style="border-bottom: 1px solid var(--border); background: var(--surface-2);">
                            <th style="padding: 16px; text-align: left; font-size: 13px; color: var(--text-3);">
                                User
                            </th>
                            <th style="padding: 16px; text-align: left; font-size: 13px; color: var(--text-3);">
                                Email
                            </th>
                            <th style="padding: 16px; text-align: right; font-size: 13px; color: var(--text-3);">
                                Joined</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($referredUsers)): ?>
                            <tr>
                                <td colspan="3" style="padding: 40px 16px; text-align: center; color: var(--text-3);">
                                    <div style="margin-bottom: 12px; opacity: 0.5;">
                                        <svg width="48" height="48" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                                                d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z">
                                            </path>
                                        </svg>
                                    </div>
                                    <p>You haven't referred anyone yet. Share your link to get started!</p>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($referredUsers as $rUser): ?>
                                <tr style="border-bottom: 1px solid var(--border);">
                                    <td style="padding: 16px;">
                                        <div style="font-weight: 600; color: var(--text);">
                                            <?php if ($isPro): ?>
                                                <?= htmlspecialchars($rUser['name']) ?>
                                            <?php else: ?>
                                                <?= substr(htmlspecialchars($rUser['name']), 0, 1) . str_repeat('*', 4) . substr(htmlspecialchars($rUser['name']), -1) ?>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    <td style="padding: 16px;">
                                        <div style="color: var(--text-2); font-size: 13px;">
                                            <?php if ($isPro): ?>
                                                <?= htmlspecialchars($rUser['email']) ?>
                                            <?php else: ?>
                                                <?php
                                                $parts = explode('@', $rUser['email']);
                                                $name = $parts[0];
                                                $domain = $parts[1] ?? 'gmail.com';
                                                echo htmlspecialchars(mb_substr($name, 0, 1) . str_repeat('*', 4) . mb_substr($name, -1) . '@' . $domain);
                                                ?>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    <td style="padding: 16px; text-align: right; color: var(--text-2); font-size: 13px;">
                                        <?= local_date($rUser['created_at'], 'M d, Y') ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <div class="card-footer" style="padding: 12px 16px; text-align: center; border-top: 1px solid var(--border);">
            <a href="<?= url('affiliate/referrals') ?>" class="btn btn-ghost" style="font-size: 13px;">View all
                referrals</a>
        </div>
    </div>

    <!-- Earnings history -->
    <div class="card" style="margin-top: 24px;">
        <div class="card-header">
            <h3 class="card-title">Earnings history</h3>
        </div>
        <div class="card-body" style="padding: 0;">
            <div style="overflow-x: auto;">
                <table style="width: 100%; border-collapse: collapse;">
                    <thead>
                        <tr style="border-bottom: 1px solid var(--border); background: var(--surface-2);">
                            <th style="padding: 16px; text-align: left; font-size: 13px; color: var(--text-3);">
                                Date
                            </th>
                            <th style="padding: 16px; text-align: left; font-size: 13px; color: var(--text-3);">
                                Transaction</th>
                            <th style="padding: 16px; text-align: center; font-size: 13px; color: var(--text-3);">
                                Rate
                            </th>
                            <th style="padding: 16px; text-align: right; font-size: 13px; color: var(--text-3);">
                                Commission earned</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($earnings)): ?>
                            <tr>
                                <td colspan="4" style="padding: 40px 16px; text-align: center; color: var(--text-3);">
                                    <div style="margin-bottom: 12px; opacity: 0.5;">
                                        <svg width="48" height="48" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                                                d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z">
                                            </path>
                                        </svg>
                                    </div>
                                    <p>No earnings yet. When your referrals make a transaction, it will appear here.
                                    </p>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($earnings as $earning): ?>
                                <tr style="border-bottom: 1px solid var(--border);">
                                    <td style="padding: 16px; color: var(--text-2); font-size: 13px;">
                                        <?= local_date($earning['created_at'], 'M d, Y h:i A') ?>
                                    </td>
                                    <td style="padding: 16px;">
                                        <div style="font-weight: 600; color: var(--text);">
                                            <?= htmlspecialchars(format_currency($earning['transaction_amount'], row_currency($earning))) ?>
                                        </div>
                                    </td>
                                    <td style="padding: 16px; text-align: center;">
                                        <span class="badge badge-gray">
                                            <?= (float) $earning['commission_rate'] ?>%
                                        </span>
                                    </td>
                                    <td style="padding: 16px; text-align: right; font-weight: 700; color: var(--success);">
                                        +<?= htmlspecialchars(format_currency($earning['commission_amount'], row_currency($earning))) ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <div class="card-footer" style="padding: 12px 16px; text-align: center; border-top: 1px solid var(--border);">
            <a href="<?= url('affiliate/earnings') ?>" class="btn btn-ghost" style="font-size: 13px;">View all
                earnings</a>
        </div>
    </div>

    <!-- Withdrawal history -->
    <div class="card" style="margin-top: 24px; margin-bottom: 24px;">
        <div class="card-header">
            <h3 class="card-title">Withdrawal history</h3>
        </div>
        <div class="card-body" style="padding: 0;">
            <div style="overflow-x: auto;">
                <table style="width: 100%; border-collapse: collapse;">
                    <thead>
                        <tr style="border-bottom: 1px solid var(--border); background: var(--surface-2);">
                            <th
                                style="padding: 12px 16px; text-align: left; font-size: 11px; color: var(--text-3); text-transform: uppercase;">
                                Date</th>
                            <th
                                style="padding: 12px 16px; text-align: left; font-size: 11px; color: var(--text-3); text-transform: uppercase;">
                                Amount</th>
                            <th
                                style="padding: 12px 16px; text-align: left; font-size: 11px; color: var(--text-3); text-transform: uppercase;">
                                Status</th>
                            <th
                                style="padding: 12px 16px; text-align: left; font-size: 11px; color: var(--text-3); text-transform: uppercase;">
                                Notes</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($payoutRequests)): ?>
                            <tr>
                                <td colspan="4" style="padding: 40px 16px; text-align: center; color: var(--text-3);">
                                    <div style="margin-bottom: 12px; opacity: 0.5;">
                                        <i class="fa-solid fa-clock-rotate-left" style="font-size: 48px;"></i>
                                    </div>
                                    <p>No withdrawals yet.</p>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($payoutRequests as $pr): ?>
                                <tr style="border-bottom: 1px solid var(--border);">
                                    <td style="padding: 12px 16px; font-size: 13px; color: var(--text);">
                                        <?= local_date($pr['created_at'], 'M j, Y') ?>
                                    </td>
                                    <td style="padding: 12px 16px; font-size: 13px; font-weight: 700;">
                                        <?= htmlspecialchars(format_currency($pr['amount'], row_currency($pr))) ?>
                                    </td>
                                    <td style="padding: 12px 16px;">
                                        <?php
                                        $sClass = 'badge-gray';
                                        if ($pr['status'] === 'completed')
                                            $sClass = 'badge-green';
                                        if ($pr['status'] === 'failed')
                                            $sClass = 'badge-accent';
                                        if ($pr['status'] === 'processing')
                                            $sClass = 'badge-accent';
                                        ?>
                                        <span class="badge <?= $sClass ?>"
                                            style="font-size: 10px;"><?= strtoupper($pr['status']) ?></span>
                                    </td>
                                    <td style="padding: 12px 16px; font-size: 12px; color: var(--text-2);">
                                        <?php if ($pr['status'] === 'failed' && !empty($pr['notes'])): ?>
                                            <span style="color: var(--error); font-weight: 600;">Action needed:</span>
                                            <?= htmlspecialchars($pr['notes']) ?>
                                        <?php elseif (($pr['status'] === 'completed' || $pr['status'] === 'processing') && !empty($pr['bank_name'])): ?>
                                            <div style="font-size: 11px; line-height: 1.2;">
                                                <span style="color: var(--text-3); font-size: 10px;">Sent to:</span><br>
                                                <strong><?= htmlspecialchars($pr['bank_name']) ?></strong>
                                                (<?= htmlspecialchars($pr['bank_account_number']) ?>)
                                            </div>
                                        <?php else: ?>
                                            <?= htmlspecialchars($pr['notes'] ?? '-') ?>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <div class="card-footer" style="padding: 12px 16px; text-align: center; border-top: 1px solid var(--border);">
            <a href="<?= url('affiliate/payouts') ?>" class="btn btn-ghost" style="font-size: 13px;">View all
                withdrawals</a>
        </div>
    </div>
</div>

<script>
    // Copies the link, and says so on the button. The Clipboard API needs HTTPS (or localhost):
    // elsewhere it falls back to a hidden textarea.
    function copyAffiliateLink(btn) {
        const text = btn.getAttribute('data-link');
        const done = () => {
            const orig = btn.innerHTML;
            btn.innerHTML = '<i class="fas fa-check" style="margin-right: 6px;"></i> Copied!';
            setTimeout(() => { btn.innerHTML = orig; }, 1500);
        };
        const fallback = () => {
            const ta = document.createElement('textarea');
            ta.value = text;
            ta.setAttribute('readonly', '');
            ta.style.position = 'fixed';
            ta.style.opacity = '0';
            document.body.appendChild(ta);
            ta.select();
            try { document.execCommand('copy'); } catch (e) {}
            document.body.removeChild(ta);
            done();
        };
        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(text).then(done).catch(fallback);
        } else {
            fallback();
        }
    }

    function togglePayoutNote() {
        const note = document.getElementById('payout-note');
        const toggle = document.getElementById('payout-note-toggle');
        if (note.style.display === 'none') {
            note.style.display = 'block';
            toggle.innerText = 'Show less';
        } else {
            note.style.display = 'none';
            toggle.innerText = 'Read more >';
        }
    }
</script>

<?php $content = ob_get_clean(); ?>
<?php require __DIR__ . '/../layout.php'; ?>