<?php
ob_start();
// The payment methods this buyer can use (turned on, and able to charge their currency)
$gateways = $gateways ?? [];

// Pre-initialize variables used in footer scripts/modals
$appName = setting('app_name', 'LaunchX');
$campaign = getCampaignDiscounts();
$activeCampaign = $campaign !== null;
$enabled = $activeCampaign || setting('discount_enabled', '0') === '1';

if ($activeCampaign) {
    $d30 = $campaign['d30'];
    $d90 = $campaign['d90'];
    $d180 = $campaign['d180'];
    $d365 = $campaign['d365'];
} else {
    $d30 = (int) setting('discount_30_89', 10);
    $d90 = (int) setting('discount_90_179', 15);
    $d180 = (int) setting('discount_180_364', 25);
    $d365 = (int) setting('discount_365', 35);
}
// A payment's status, as the billing history shows it
$txStatus = ['paid' => t('Paid'), 'pending' => t('Pending'), 'failed' => t('Failed'), 'cancelled' => t('Cancelled'),
    'refunded' => t('Refunded'), 'disputed' => t('Disputed'), 'trial' => t('Free trial')];
?>
<div class="page">
    <div class="page-header" style="display:flex; justify-content:space-between; align-items:center; gap:16px;">
        <div>
            <h1 class="page-title"><?= te('Subscription') ?></h1>
            <div class="page-desc">
                <?php if (setting('pricing_model', 'flexible') === 'fixed'): ?>
                    <?= te('Select a premium package to stay active and scale your business.') ?>
                <?php else: ?>
                    <?= te('Stay active and scale your business with flexible daily pricing.') ?>
                <?php endif; ?>
            </div>
        </div>
        <?php if (auth()['role'] === 'Admin' && setting('pricing_model', 'flexible') === 'fixed'): ?>
            <a href="<?= url('admin/plans') ?>" class="btn btn-ghost"
                style="border: 1px dashed var(--border); display:flex; align-items:center; gap:8px;">
                <i class="fas fa-cog"></i> Manage plans
            </a>
        <?php endif; ?>
    </div>



    <?php if (setting('gateway_stripe_enabled', '0') === '1' || billing_portal_available(auth())): ?>
        <div style="margin-bottom: 24px; display: flex; justify-content: flex-end; gap: 10px; flex-wrap: wrap;">
            <?php if (setting('gateway_stripe_enabled', '0') === '1'): ?>
                <form method="POST" action="<?= url('subscription/recheck') ?>" style="margin: 0;">
                    <?php csrf_field(); ?>
                    <button type="submit" class="btn btn-ghost" style="border: 1px solid var(--input-border); font-weight: 700;"
                        title="<?= te("Paid with Stripe, but your access hasn't changed? This asks Stripe again.") ?>">
                        <i class="fas fa-rotate" aria-hidden="true" style="margin-right: 6px;"></i> <?= te('Check my payment') ?>
                    </button>
                </form>
            <?php endif; ?>
            <?php if (billing_portal_available(auth())): ?>
                <form method="POST" action="<?= url('subscription/billing') ?>" style="margin: 0;">
                    <?php csrf_field(); ?>
                    <button type="submit" class="btn btn-ghost" style="border: 1px solid var(--input-border); font-weight: 700;"
                        title="<?= te('Your card, invoices and renewals, on Stripe') ?>">
                        <i class="fas fa-gear" aria-hidden="true" style="margin-right: 6px;"></i> <?= te('Manage billing') ?>
                    </button>
                </form>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <?php if (isset($error)): ?>
        <div class="alert alert-error">
            <?= htmlspecialchars($error) ?>
        </div>
    <?php endif; ?>

    <?php if (!empty($notice)): ?>
        <div class="alert alert-success" role="status"><?= htmlspecialchars($notice) ?></div>
    <?php endif; ?>

    <?php if (!empty($switchPay)): ?>
        <div class="alert alert-error" role="alert" style="display: flex; align-items: center; gap: 12px; flex-wrap: wrap;">
            <div style="flex: 1 1 260px; min-width: 0;">
                <strong><?= te("The payment didn't go through, so your plan hasn't changed.") ?></strong>
                <?= $switchPay['url'] !== '' ? te('Pay the difference on Stripe to move to {plan}, or update your card in Manage billing and try again.', ['plan' => $switchPay['plan']]) : te('Update your card in Manage billing, then try again.') ?>
            </div>
            <?php if ($switchPay['url'] !== ''): ?>
                <a href="<?= htmlspecialchars($switchPay['url']) ?>" target="_blank" rel="noopener" class="btn btn-primary" style="white-space: nowrap;"><?= te('Pay on Stripe') ?></a>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <?php if (isset($_GET['payment']) && $_GET['payment'] === 'success'): ?>
        <div class="alert alert-success"><?= te('Thank you! Your access has been successfully updated.') ?></div>
    <?php elseif (isset($_GET['payment']) && $_GET['payment'] === 'failed'): ?>
        <div class="alert alert-error"><?= te('Payment failed or was cancelled. Please try again.') ?></div>
    <?php endif; ?>

    <?php if (!empty($paymentFailed)): ?>
        <div class="alert alert-error" role="alert" style="display: flex; align-items: center; gap: 12px; flex-wrap: wrap;">
            <div style="flex: 1 1 260px; min-width: 0;">
                <strong><?= te("Your last payment didn't go through.") ?></strong>
                <?= te("Your access continues until {date} while it's tried again. Update your card to keep it after that.", ['date' => local_date($expiresAt, 'M d, Y')]) ?>
            </div>
            <?php if (billing_portal_available(auth())): ?>
                <form method="POST" action="<?= url('subscription/billing') ?>" style="margin: 0;">
                    <?php csrf_field(); ?>
                    <button type="submit" class="btn btn-primary" style="white-space: nowrap;"><?= te('Update payment') ?></button>
                </form>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <?php if (setting('payment_debug', '0') === '1' && isset($debugLogs)): ?>
        <div class="card" style="margin-bottom: 24px; border-left: 4px solid var(--accent);">
            <div class="card-header" style="cursor: pointer;"
                onclick="document.getElementById('debug-details').style.display = document.getElementById('debug-details').style.display === 'none' ? 'block' : 'none'">
                <h3 class="card-title" style="display: flex; align-items: center; gap: 8px;">
                    <svg width="14" height="14" fill="currentColor" viewBox="0 0 20 20">
                        <path
                            d="M11 3a1 1 0 10-2 0v1a1 1 0 102 0V3zM15.657 5.757a1 1 0 00-1.414-1.414l-.707.707a1 1 0 001.414 1.414l.707-.707zM18 10a1 1 0 01-1 1h-1a1 1 0 110-2h1a1 1 0 011 1zM5.05 6.464A1 1 0 106.464 5.05l-.707-.707a1 1 0 10-1.414 1.414l.707.707zM5 10a1 1 0 01-1 1H3a1 1 0 110-2h1a1 1 0 011 1zM8 16a1 1 0 11-2 0 1 1 0 012 0zM13 16a1 1 0 11-2 0 1 1 0 012 0zM16 16a1 1 0 11-2 0 1 1 0 012 0z" />
                    </svg>
                    Payment debug info (click to show or hide)
                </h3>
            </div>
            <div id="debug-details" class="card-body"
                style="display: none; font-family: monospace; font-size: 11px; background: var(--surface-2); border-top: 1px solid var(--border);">
                <p><strong>Received at:</strong> <?= htmlspecialchars($debugLogs['received_at']) ?></p>
                <p><strong>Method:</strong> <?= htmlspecialchars($debugLogs['method']) ?></p>
                <?php if (isset($debugLogs['verification']['payload_string'])): ?>
                    <p style="margin-top:10px; border-top:1px dashed var(--border); padding-top:10px;"><strong>Checksum
                            check:</strong></p>
                    <p><strong>Payload string:</strong> <span
                            style="word-break: break-all;"><?= htmlspecialchars($debugLogs['verification']['payload_string'] ?? '') ?></span>
                    </p>
                    <?php $ckOk = !empty($debugLogs['verification']['checksum_ok']); ?>
                    <p><strong>Checksum:</strong> <span style="font-weight:700; color:<?= $ckOk ? 'var(--text)' : 'var(--error)' ?>;"><?= $ckOk ? '&#10003; matches' : '&#10007; does not match' ?></span>
                        <?php if (empty($debugLogs['verification']['secret_set'])): ?> (no API secret is set for this mode, so nothing can be checked)<?php endif; ?>
                    </p>
                <?php endif; ?>
                <pre
                    style="margin-top: 10px; border-top:1px dashed var(--border); padding-top:10px;"><?= htmlspecialchars(print_r($debugLogs['data'], true)) ?></pre>
            </div>
        </div>
    <?php endif; ?>

    <?php if (!empty($coupon) || !empty($couponsOffered)): ?>
        <!-- A discount code, for every plan on this page -->
        <div class="card" style="margin-bottom: 24px;">
            <div class="card-body" style="padding: 14px 20px; display: flex; align-items: center; gap: 12px; flex-wrap: wrap;">
                <?php if (!empty($coupon)): ?>
                    <i class="fas fa-tags" aria-hidden="true" style="color: var(--success);"></i>
                    <div style="flex: 1 1 220px; min-width: 0; color: var(--text-2); font-size: 14px;">
                        <?= th('{code}: {discount}. The prices below include it.', [
                            'code' => '<strong style="color: var(--text);">' . te('Code {code}', ['code' => $coupon['code']]) . '</strong>',
                            'discount' => htmlspecialchars(Coupons::label($coupon, current_currency_code())),
                        ]) ?>
                    </div>
                    <form method="POST" action="<?= url('subscription/coupon') ?>" style="margin: 0;">
                        <?php csrf_field(); ?>
                        <input type="hidden" name="remove" value="1">
                        <button type="submit" class="btn btn-ghost" style="border: 1px solid var(--input-border);"><?= te('Remove') ?></button>
                    </form>
                <?php else: ?>
                    <form method="POST" action="<?= url('subscription/coupon') ?>" style="margin: 0; display: flex; align-items: center; gap: 10px; flex-wrap: wrap; flex: 1;">
                        <?php csrf_field(); ?>
                        <label for="f-coupon" style="font-weight: 700; font-size: 14px; color: var(--text);"><?= te('Have a discount code?') ?></label>
                        <div style="display: flex; gap: 10px; flex: 1 1 240px; max-width: 360px; min-width: 0;">
                            <input id="f-coupon" type="text" name="code" class="form-input" maxlength="40" required autocomplete="off"
                                spellcheck="false" autocapitalize="characters" style="flex: 1; min-width: 0; text-transform: uppercase;">
                            <button type="submit" class="btn btn-ghost" style="border: 1px solid var(--input-border); flex: none;"><?= te('Apply') ?></button>
                        </div>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>

    <?php if (!empty($tax) && ($tax['rate'] > 0 || $tax['reverse'])): ?>
        <p class="tax-note" style="margin: -8px 0 20px; font-size: 13.5px; color: var(--text-2);">
            <i class="fas fa-receipt" aria-hidden="true" style="margin-right: 6px;"></i>
            <?php if ($tax['reverse']): ?>
                <?= te('No {tax}: as a business outside {country}, you account for it (reverse charge).', ['tax' => $tax['name'], 'country' => country_name(Tax::sellerCountry())]) ?>
            <?php elseif ($tax['included']): ?>
                <?= te('Prices include {tax} for {country}.', ['tax' => Tax::label($tax), 'country' => country_name($taxCountry)]) ?>
            <?php else: ?>
                <?= te('{tax} for {country} is added at checkout.', ['tax' => Tax::label($tax), 'country' => country_name($taxCountry)]) ?>
            <?php endif; ?>
            <?php if (!empty($showBilling)): ?><a href="#billing-details" style="color: var(--accent-ink); font-weight: 600; margin-left: 4px;"><?= te('Change your country') ?></a><?php endif; ?>
        </p>
    <?php endif; ?>

    <?php if (!empty($trialOpen) && setting('pricing_model', 'flexible') !== 'fixed' && $trialDays > 0): ?>
        <div class="card" style="margin-bottom: 24px; border: 1px solid var(--accent-border); background: var(--accent-soft);">
            <div class="card-body" style="padding: 20px 24px; display: flex; align-items: center; gap: 16px; flex-wrap: wrap;">
                <div style="flex: 1 1 240px; min-width: 0;">
                    <div style="font-weight: 800; font-size: 16px; color: var(--text);"><?= htmlspecialchars(tn('Try it free for {n} day', 'Try it free for {n} days', (int) $trialDays)) ?></div>
                    <div style="font-size: 13px; color: var(--text-2); margin-top: 2px;"><?= te('Full access, and no card needed. Pay only if you stay.') ?></div>
                </div>
                <form method="POST" action="<?= url('subscription/trial') ?>" style="margin: 0;">
                    <?php csrf_field(); ?>
                    <button type="submit" class="btn btn-primary"><?= te('Start my free trial') ?></button>
                </form>
            </div>
        </div>
    <?php endif; ?>

    <?php if (!empty($team)): ?>
        <!-- Access through a team (services/Teams.php): shown above the member's own plan -->
        <div class="card" style="margin-bottom: 24px; border: 1px solid <?= $team['active'] ? 'var(--accent-border)' : 'var(--border)' ?>; background: <?= $team['active'] ? 'var(--accent-soft)' : 'var(--surface)' ?>;">
            <div class="card-body" style="padding: 18px 24px; display: flex; align-items: center; gap: 16px; flex-wrap: wrap;">
                <i class="fas fa-user-group" aria-hidden="true" style="font-size: 20px; color: var(--accent-ink);"></i>
                <div style="flex: 1 1 240px; min-width: 0;">
                    <div style="font-weight: 800; font-size: 15px; color: var(--text);">
                        <?php if ($team['active']): ?>
                            <?= $team['until'] ? te('You have access through {team} until {date}', ['team' => $team['team'], 'date' => local_date($team['until'], 'M d, Y')]) : te('You have access through {team}', ['team' => $team['team']]) ?>
                        <?php else: ?>
                            <?= te('{team} gives you no access right now', ['team' => $team['team']]) ?>
                        <?php endif; ?>
                    </div>
                    <div style="font-size: 13px; color: var(--text-2); margin-top: 2px;">
                        <?= $team['active'] ? te("{owner}'s plan covers you, so there's nothing to pay. A plan of your own still adds to it: you keep whichever lasts longer.", ['owner' => $team['owner']])
                            : ($team['owner_active'] ? te('Every seat is taken by people who joined first. You can get access of your own below.') : te("{owner}'s plan has ended. You can get access of your own below.", ['owner' => $team['owner']])) ?>
                    </div>
                </div>
                <a href="<?= url('team') ?>" class="btn btn-ghost" style="border: 1px solid var(--border);"><?= te('Team page') ?></a>
            </div>
        </div>
    <?php elseif (!empty($ownsTeam)): ?>
        <div style="margin: -8px 0 20px; font-size: 13px; color: var(--text-2);">
            <i class="fas fa-user-group" aria-hidden="true" style="margin-right: 6px; color: var(--accent-ink);"></i>
            <?= th('Your plan covers a team. {link} to share it.', ['link' => '<a href="' . url('team') . '" style="color: var(--accent-ink); font-weight: 600;">' . te('Invite people') . '</a>']) ?>
        </div>
    <?php endif; ?>

    <!-- Premium Subscription Status Card (also hosts the flexible pricing form for new/expired users) -->
    <?php if (($expiresAt && strtotime($expiresAt) > time()) || setting('pricing_model', 'flexible') !== 'fixed'): ?>
        <div class="card"
            style="margin-bottom: 32px; border: 2px solid var(--accent); background: linear-gradient(135deg, var(--surface), var(--surface-2));">
            <?php if ($expiresAt && strtotime($expiresAt) > time()): ?>
            <div class="card-header"
                style="background: var(--accent-soft); padding: 32px; <?= setting('pricing_model', 'flexible') === 'fixed' ? 'border-bottom: none;' : '' ?>">
                <div style="flex: 1;">
                    <?php
                    $timeLeft = strtotime($expiresAt) - time();
                    $daysLeft = ceil($timeLeft / 86400);
                    $planDisplayName = ($currentPlanName && setting('pricing_model', 'flexible') === 'fixed') ? $currentPlanName : t('Pro membership');
                    ?>
                    <div style="display: flex; align-items: center; gap: 8px; margin-bottom: 8px;">
                        <div class="badge badge-accent"><?= !empty($inTrial) ? te('Free trial') : te('Active subscription') ?></div>
                        <div style="font-size: 13px; font-weight: 700; color: var(--success);">
                            <i class="fas fa-clock" style="margin-right: 4px;"></i> <?= htmlspecialchars(tn('{n} day left', '{n} days left', (int) $daysLeft)) ?>
                        </div>
                    </div>
                    <h2 class="card-title" style="font-size: 28px; margin: 0; color: var(--accent-ink);">
                        <?= htmlspecialchars($planDisplayName) ?>
                    </h2>
                    <?php $untilDate = ['date' => '<strong style="color: var(--text);">' . htmlspecialchars(local_date($expiresAt, 'M d, Y')) . '</strong>']; ?>
                    <p style="color: var(--text-2); margin-top: 8px;">
                        <?php if (!empty($inTrial)): ?><?= th('Your free trial ends on {date}.', $untilDate) ?>
                        <?php elseif (!empty($paymentFailed)): ?><?= th('While the payment is tried again, your access continues until {date}.', $untilDate) ?>
                        <?php elseif (!empty($renews)): ?><?= th('Your plan renews by itself on {date}.', $untilDate) ?>
                        <?php else: ?><?= th('Your premium access is valid until {date}.', $untilDate) ?><?php endif; ?></p>
                </div>
            </div>
            <?php endif; ?>

            <?php if (setting('pricing_model', 'flexible') !== 'fixed'): ?>
                <div class="card-body" style="padding: 32px; background: var(--surface);">
                    <!-- Flexible Daily Pricing Slider -->
                    <form action="<?= url('subscription/checkout') ?>" method="POST" id="sub-form">
                        <?php csrf_field(); ?>

                        <div style="margin-bottom: 32px;">
                            <div
                                style="display:flex; justify-content: space-between; align-items: baseline; margin-bottom: 16px;">
                                <label
                                    style="font-weight: 700; color: var(--text); font-size: 14px; text-transform: uppercase; letter-spacing: 1px;"><?= te('Selected duration') ?></label>
                                <div style="text-align: right;">
                                    <div id="days-click-area"
                                        style="display: flex; align-items: baseline; justify-content: flex-end; cursor: pointer;"
                                        onclick="enableEditDays()" role="button" tabindex="0" aria-label="<?= te('Type a number of days') ?>"
                                        onkeydown="if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); enableEditDays(); }">
                                        <span id="days-display"
                                            style="font-size: 40px; font-weight: 800; color: var(--accent-ink); transition: transform 0.2s;">30</span>
                                        <input type="number" id="days-edit-input" min="3" max="365" value="30" aria-label="<?= te('Number of days') ?>"
                                            style="display: none; font-size: 40px; font-weight: 800; color: var(--accent-ink); background: transparent; border: none; width: 100px; text-align: right; border-bottom: 2px solid var(--accent); padding: 0; margin: 0; font-family: inherit;">
                                        <span
                                            style="font-size: 18px; color: var(--text-3); font-weight: 600; margin-left: 8px;"><?= te('days') ?></span>
                                    </div>
                                    <div
                                        style="font-size: 12px; color: var(--text-3); margin-top: -4px; text-wrap: balance;">
                                        <?= te('Tap the number to type your own') ?></div>
                                </div>
                            </div>

                            <div style="position: relative; padding: 20px 0 10px 0;">
                                <input type="range" name="days" id="days-slider" min="3" max="365" value="30" step="1" aria-label="<?= te('Number of days') ?>"
                                    style="width: 100%; height: 8px; border-radius: 4px; background: var(--input-border); appearance: none; cursor: pointer; margin: 0; --thumb-color: var(--accent);">

                                <div
                                    style="position: relative; height: 35px; margin: 12px 12px 0 12px; font-size: 12px; font-weight: 700; color: var(--text-3);">
                                    <?php
                                    // 3 days (the least) sits too close to 30 to label both on a phone
                                    $marks = [30 => tn('{n} day', '{n} days', 30), 90 => tn('{n} day', '{n} days', 90), 180 => tn('{n} day', '{n} days', 180), 365 => t('1 year')];
                                    // Variables already initialized at the top
                            
                                    foreach ($marks as $val => $label):
                                        $percent = (($val - 3) / (365 - 3)) * 100;
                                        $discount = 0;
                                        if ($enabled) {
                                            if ($val >= 30 && $val <= 89)
                                                $discount = $d30;
                                            if ($val >= 90 && $val <= 179)
                                                $discount = $d90;
                                            if ($val >= 180 && $val <= 364)
                                                $discount = $d180;
                                            if ($val === 365)
                                                $discount = $d365;
                                        }
                                        ?>
                                        <?php
                                        // The last mark lines up with the end of the slider instead of hanging past it
                                        $pos = $val === 365
                                            ? 'right: -12px; align-items: flex-end;'
                                            : 'left: ' . $percent . '%; transform: translateX(-50%); align-items: center;';
                                        ?>
                                        <div class="slider-mark<?= $val === 90 ? ' slider-mark-mid' : '' ?>"
                                            style="position: absolute; <?= $pos ?> display: flex; flex-direction: column; gap: 4px;">
                                            <button type="button" onclick="setSlider(<?= $val ?>)"
                                                style="cursor: pointer; white-space: nowrap; background: none; border: 0; padding: 2px; font: inherit; color: inherit;"><?= htmlspecialchars($label) ?></button>
                                            <?php if ($discount > 0 && in_array($val, [30, 90, 180, 365])): ?>
                                                <div class="discount-bubble">-<?= $discount ?>%</div>
                                            <?php endif; ?>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </div>

                        <div
                            style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 32px; align-items: center; border-top: 1px solid var(--border); padding-top: 32px;">
                            <div>
                                <div
                                    style="font-size: 12px; color: var(--text-3); text-transform: uppercase; letter-spacing: 1px; margin-bottom: 4px;">
                                    <?= te('Total') ?></div>
                                <div style="font-size: 32px; font-weight: 800; color: var(--text);">
                                    <span id="original-price-display"
                                        style="display:none; font-size: 18px; color: var(--text-3); text-decoration: line-through; margin-right: 8px;"><?= format_currency(30 * (float) setting('daily_price', '1.00')) ?></span>
                                    <span id="currency-symbol-placeholder"><?php
                                    $symbol = global_currency()['symbol'];
                                    $pos = setting('currency_position', 'prefix');
                                    if ($pos === 'prefix')
                                        echo htmlspecialchars($symbol) . (preg_match('/\p{L}$/u', $symbol) ? ' ' : '');
                                    ?></span><span
                                        id="price-display"><?= number_format(30 * (float) setting('daily_price', '1.00'), currency_decimals(global_currency()['code'])) ?></span><span
                                        id="currency-symbol-placeholder-post"><?php
                                        if ($pos === 'postfix')
                                            echo ' ' . htmlspecialchars($symbol);
                                        ?></span>
                                    <span id="discount-badge"
                                        style="display:none; font-size: 12px; background: var(--success-soft); color: var(--success); padding: 2px 8px; border-radius: 20px; vertical-align: middle; margin-left: 8px;">
                                        <i class="fas fa-tags" style="font-size: 10px; margin-right: 4px;"></i>
                                        <?= th('{pct}% off', ['pct' => '<span id="discount-pct">0</span>']) ?>
                                    </span>
                                </div>
                                <?php if (!empty($coupon) && Coupons::problem($coupon, 'plan', 0, global_currency()['code']) === null): ?>
                                    <div id="coupon-line" style="font-size: 13px; color: var(--text-2); margin-top: 4px;">
                                        <?= th('With the code {code}: {amount} off', ['code' => '<strong style="color: var(--text);">' . htmlspecialchars($coupon['code']) . '</strong>', 'amount' => '<span id="coupon-off"></span>']) ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                            <div>
                                <?php require __DIR__ . '/_gateways.php'; ?>
                                <button type="submit" class="btn btn-primary" <?= empty($gateways) ? 'disabled aria-disabled="true"' : '' ?>
                                    style="width: 100%; padding: 18px; font-size: 16px; box-shadow: 0 10px 20px var(--accent-soft);<?= empty($gateways) ? ' opacity: .55; cursor: not-allowed;' : '' ?>">
                                    <?= ($expiresAt && strtotime($expiresAt) > time()) ? te('Extend my access') : te('Get access') ?>
                                </button>
                                <?php if (!empty($gateways)): ?>
                                    <p style="font-size: 12px; color: var(--text-2); text-align: center; margin-top: 8px;"><?= te('Your access starts as soon as you pay.') ?></p>
                                <?php endif; ?>
                            </div>
                        </div>
                    </form>
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <?php if (redeem_available()): ?>
    <!-- Lifetime access bought through a Bayarcash payment link -->
    <div class="card" style="margin-bottom: 32px;">
        <div class="card-body" style="padding: 24px;">
            <h3 style="margin: 0 0 4px; font-size: 16px; font-weight: 700; color: var(--text);"><?= te('Already paid through a payment link?') ?></h3>
            <p style="color: var(--text-2); font-size: 14px; line-height: 1.6; margin: 0 0 16px;">
                <?= th("Enter the order number from your receipt to add lifetime access to this account. You must have paid with this account's email, {email}.", ['email' => '<strong>' . htmlspecialchars(auth()['email']) . '</strong>']) ?>
            </p>
            <form action="<?= url('subscription/redeem') ?>" method="POST">
                <?= csrf_field() ?>
                <div style="display: flex; gap: 12px; flex-wrap: wrap;">
                    <input type="text" name="order_number" class="form-input" placeholder="<?= te('e.g. LINK-XXXXXX') ?>" required maxlength="100"
                        aria-label="<?= te('Order number') ?>" autocomplete="off" spellcheck="false"
                        style="flex: 1 1 220px; min-width: 0; font-family: ui-monospace, monospace;">
                    <button type="submit" class="btn btn-primary"><?= te('Redeem') ?></button>
                </div>
            </form>
        </div>
    </div>
    <?php endif; ?>

    <?php if (setting('pricing_model', 'flexible') === 'fixed'): ?>
        <!-- Fixed Subscription Plans -->
        <div style="margin-bottom: 32px;">
            <?php if (false && empty($fixedPlans)): ?>
                <div class="card">
                    <div style="text-align: center; padding: 40px; color: var(--text-3);">
                        <i class="fas fa-box-open fa-3x" style="margin-bottom: 16px; opacity: 0.5;"></i>
                        <p><?= te('No subscription plans are currently available. Please contact support.') ?></p>
                    </div>
                </div>
            <?php elseif (!empty($fixedPlans)): ?>
                <div
                    style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 24px; margin-top: 10px;">
                    <?php foreach ($fixedPlans as $plan): ?>
                        <?php
                        $isUserActive = ($expiresAt && strtotime($expiresAt) > time());

                        // Determine if this is the current plan. 
                        // Match by ID first, fallback to Name for legacy records.
                        $isCurrentPlan = ($isUserActive && (
                            ($currentPlanId && $currentPlanId == $plan['id']) ||
                            (!$currentPlanId && $currentPlanName && $currentPlanName == $plan['name'])
                        ));

                        // Lock other plans ONLY if we know what their current plan is.
                        // If they are active but we don't have a plan record (e.g. manual promo), let them pick any plan.
                        // We allow switching now, but we'll show a modal if they do.
                        $isLocked = false;
                        // Moving here from another plan: its price with the unused days taken off (PlanChange),
                        // or through Stripe when Stripe renews the current plan by itself
                        $q = $quotes[(int) $plan['id']] ?? null;
                        $lost = (int) ($seatsLost[(int) $plan['id']] ?? 0);
                        $viaStripe = !empty($stripeSwitch) && !$isCurrentPlan;
                        $stripeCan = $viaStripe && !empty($plan['stripe_price_id']) && !empty($stripeEnabled);
                        $keepsDays = $isUserActive && !$isCurrentPlan && !$q && empty($stripeSwitch) && empty($inTrial);
                        // With a free trial on offer, the trial is the first choice and paying the second
                        $trialHere = !empty($trialOpen) && (int) ($plan['trial_days'] ?? 0) > 0;
                        $payClass = $trialHere ? 'btn btn-ghost' : 'btn btn-primary';
                        $payLook = $trialHere ? 'border: 1px solid var(--input-border);' : 'box-shadow: 0 4px 12px var(--accent-soft);';
                        ?>
                        <div class="card"
                            style="padding: 24px; display: flex; flex-direction: column; transition: transform 0.2s, box-shadow 0.2s; border: 1px solid var(--border); box-shadow: 0 4px 6px rgba(0,0,0,0.02); <?= $isLocked ? 'opacity: 0.7;' : '' ?>"
                            onmouseover="this.style.transform='translateY(-4px)'; this.style.boxShadow='0 10px 25px rgba(0,0,0,0.1)';"
                            onmouseout="this.style.transform='none'; this.style.boxShadow='0 4px 6px rgba(0,0,0,0.02)';">
                            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 4px;">
                                <h3 style="margin: 0; font-size: 20px; font-weight: 800; color: var(--text);">
                                    <?= htmlspecialchars($plan['name']) ?>
                                </h3>
                                <?php if ($isCurrentPlan): ?>
                                    <span class="badge badge-accent" style="font-size: 9px; padding: 2px 8px;"><?= te('CURRENT') ?></span>
                                <?php endif; ?>
                            </div>
                            <div style="margin-top: 16px; margin-bottom: 24px;">
                                <?php if (!empty($plan['payment_link_url'])): ?>
                                    <?php $campaignPromo = isCampaignActive() && !empty($plan['stripe_promo_code']); ?>
                                    <span
                                        style="font-size: 32px; font-weight: 900; color: var(--accent-ink);"><?= format_currency((float) $plan['amount'], default_currency()['code']) ?></span>
                                    <span style="font-size: 14px; font-weight: 600; color: var(--text-3);"> /
                                        <?= htmlspecialchars(tn('{n} day', '{n} days', (int) $plan['duration_days'])) ?></span>
                                    <?php if ($campaignPromo): ?>
                                        <div
                                            style="display:inline-block; margin-left: 8px; font-size: 11px; background: var(--error-soft); color: var(--error); padding: 3px 8px; border-radius: 4px; vertical-align: middle; font-weight:800; border: 1px solid #fca5a5;">
                                            <?= te('PROMO AT CHECKOUT') ?>
                                        </div>
                                    <?php endif; ?>
                                    <div style="font-size: 11px; color: var(--text-3); margin-top: 6px;">
                                        <i class="fab fa-stripe"></i> <?= te('Auto-renewing · billed via Stripe') ?><?= $campaignPromo ? ' · ' . te('campaign discount applied at checkout') : '' ?>
                                    </div>
                                <?php else: ?>
                                <?php $offer = plan_offer($plan); // in the visitor's currency, as checkout charges it
                                // ...and the discount code applied on this page, when it's for this plan
                                $codeOff = !empty($coupon) && Coupons::problem($coupon, 'plan', (int) $plan['id'], current_currency_code()) === null
                                    ? Coupons::discount($coupon, (float) $offer['price'], current_currency_code()) : 0.0;
                                if ($codeOff > 0) {
                                    $offer['was'] = $offer['was'] ?? $offer['price'];
                                    $offer['price'] = round($offer['price'] - $codeOff, currency_decimals(current_currency_code()));
                                } ?>
                                <?php if ($offer['was'] !== null): ?>
                                    <div
                                        style="font-size: 14px; color: var(--text-3); text-decoration: line-through; margin-bottom: 2px;">
                                        <?= format_currency($offer['was'], current_currency_code()) ?>
                                    </div>
                                <?php endif; ?>
                                <span
                                    style="font-size: 32px; font-weight: 900; color: var(--accent-ink);"><?= format_currency($offer['price'], current_currency_code()) ?></span>
                                <span style="font-size: 14px; font-weight: 600; color: var(--text-3);"> /
                                    <?= htmlspecialchars(tn('{n} day', '{n} days', (int) $plan['duration_days'])) ?></span>
                                <?php if ($offer['sale'] !== null): ?>
                                    <div
                                        style="display:inline-block; margin-left: 8px; font-size: 11px; background: var(--error-soft); color: var(--error); padding: 3px 8px; border-radius: 4px; vertical-align: middle; font-weight:800; border: 1px solid #fca5a5;">
                                        <?= te('SALE {pct} OFF', ['pct' => $offer['sale']]) ?>
                                    </div>
                                <?php endif; ?>
                                <?php if ($codeOff > 0): ?>
                                    <div style="font-size: 12px; color: var(--success); font-weight: 700; margin-top: 4px;">
                                        <i class="fas fa-tags" aria-hidden="true" style="margin-right: 4px;"></i> <?= te('With the code {code}', ['code' => $coupon['code']]) ?>
                                    </div>
                                <?php endif; ?>
                                <?php if (!empty($tax) && $tax['rate'] > 0 && !$tax['included'] && $offer['price'] > 0): ?>
                                    <div style="font-size: 12px; color: var(--text-2); margin-top: 4px;">
                                        <?= te('{amount} with {tax}', ['amount' => format_currency(Tax::split((float) $offer['price'], $tax, current_currency_code())['total'], current_currency_code()), 'tax' => Tax::label($tax)]) ?>
                                    </div>
                                <?php endif; ?>
                                <?php endif; ?>
                                <?php if (!empty($trialOpen) && (int) ($plan['trial_days'] ?? 0) > 0): ?>
                                    <div style="font-size: 12px; color: var(--accent-ink); font-weight: 700; margin-top: 6px;">
                                        <i class="fas fa-gift" aria-hidden="true" style="margin-right: 4px;"></i> <?= htmlspecialchars(tn('Free for the first day', 'Free for the first {n} days', (int) $plan['trial_days'])) ?>
                                    </div>
                                <?php endif; ?>
                                <?php if ((int) ($plan['seats'] ?? 1) > 1): ?>
                                    <div style="font-size: 12px; color: var(--text-2); font-weight: 700; margin-top: 6px;">
                                        <i class="fas fa-user-group" aria-hidden="true" style="margin-right: 4px; color: var(--accent-ink);"></i> <?= te('For up to {n} people, each with their own sign-in', ['n' => (int) $plan['seats']]) ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                            <div style="flex: 1;">
                                <?php
                                // What the plan includes (Admin > Plans > Limits), then the admin's own lines
                                foreach (Limits::cardLines(Limits::planTier((int) $plan['id'])) as $line): ?>
                                    <div style="display: flex; align-items: flex-start; gap: 8px; margin-bottom: 12px; font-size: 13px; color: var(--text); font-weight: 600;">
                                        <i class="fas fa-check" aria-hidden="true" style="color: var(--accent-ink); font-size: 12px; margin-top: 3px;"></i><span><?= htmlspecialchars($line) ?></span>
                                    </div>
                                <?php endforeach;
                                $featuresList = array_filter(array_map('trim', explode("\n", (string) $plan['features'])));
                                foreach ($featuresList as $feature):
                                    ?>
                                    <div
                                        style="display: flex; align-items: flex-start; gap: 8px; margin-bottom: 12px; font-size: 13px; color: var(--text-2);">
                                        <span><?= htmlspecialchars($feature) ?></span>
                                    </div>
                                <?php endforeach; ?>
                            </div>

                            <?php if (!empty($trialOpen) && (int) ($plan['trial_days'] ?? 0) > 0): ?>
                                <form action="<?= url('subscription/trial') ?>" method="POST" style="margin-top: 24px;">
                                    <?php csrf_field(); ?>
                                    <input type="hidden" name="plan_id" value="<?= (int) $plan['id'] ?>">
                                    <button type="submit" class="btn btn-primary"
                                        style="width: 100%; justify-content: center; padding: 12px; font-weight: 700;">
                                        <?= te('Start a {n}-day free trial', ['n' => (int) $plan['trial_days']]) ?>
                                    </button>
                                    <div style="font-size: 12px; color: var(--text-2); text-align: center; margin-top: 6px;"><?= te('No card needed. Or pay now:') ?></div>
                                </form>
                            <?php endif; ?>
                            <?php if ($viaStripe): ?>
                                <div style="margin-top: 24px;">
                                <?php if ($lost > 0): ?>
                                    <div class="switch-warn" role="note">
                                        <i class="fas fa-user-group" aria-hidden="true" style="margin-right: 4px;"></i>
                                        <?= htmlspecialchars(tn('{n} person on your team would lose their seat.', '{n} people on your team would lose their seat.', $lost)) ?>
                                        <?= (int) ($plan['seats'] ?? 1) > 1 ? te('This plan is for {n} people, you included.', ['n' => (int) $plan['seats']]) . ' ' . te('The ones who joined last lose access until a seat is free.') : te('This plan is for you alone.') ?>
                                    </div>
                                <?php endif; ?>
                                <?php if ($stripeCan): ?>
                                    <form action="<?= url('subscription/change') ?>" method="POST" data-stripe-switch="<?= (int) $plan['id'] ?>" data-title="<?= te('Switch to {plan}?', ['plan' => $plan['name']]) ?>">
                                        <?php csrf_field(); ?>
                                        <input type="hidden" name="plan_id" value="<?= (int) $plan['id'] ?>">
                                        <button type="submit" class="btn btn-primary" style="width: 100%; justify-content: center; padding: 12px; font-weight: 700; box-shadow: 0 4px 12px var(--accent-soft);">
                                            <?= te('Switch to this plan') ?>
                                        </button>
                                        <div style="font-size: 12px; color: var(--text-2); text-align: center; margin-top: 8px;"><?= te("Stripe takes off the part of your plan you haven't used.") ?></div>
                                    </form>
                                <?php else: ?>
                                    <div class="switch-note"><i class="fas fa-circle-info" aria-hidden="true" style="margin-right: 4px;"></i> <?= te('Your plan renews by itself with Stripe. To move to this plan, turn off renewal in Manage billing first: your unused days then count toward it.') ?></div>
                                <?php endif; ?>
                                </div>
                            <?php elseif (!empty($plan['payment_link_url'])): ?>
                                <?php
                                $__pl = $plan['payment_link_url'];
                                $__sep = (strpos($__pl, '?') !== false) ? '&' : '?';
                                $__payUrl = $__pl . $__sep . 'prefilled_email=' . urlencode(auth()['email'] ?? '')
                                    . '&client_reference_id=' . urlencode((auth()['id'] ?? '') . ':' . $plan['id']);
                                // A discount code also made in Stripe goes into Stripe's checkout; else the campaign's
                                $__linkCode = !empty($coupon) && (int) $coupon['on_stripe_links'] === 1 && Coupons::problem($coupon, 'plan', (int) $plan['id']) === null
                                    ? $coupon['code'] : null;
                                if ($__linkCode !== null) {
                                    $__payUrl .= '&prefilled_promo_code=' . urlencode($__linkCode);
                                } elseif (isCampaignActive() && !empty($plan['stripe_promo_code'])) {
                                    $__payUrl .= '&prefilled_promo_code=' . urlencode($plan['stripe_promo_code']);
                                }
                                ?>
                                <?php if ($__linkCode !== null): ?>
                                    <div style="font-size: 12px; color: var(--success); font-weight: 700; margin-top: 16px;">
                                        <i class="fas fa-tags" aria-hidden="true" style="margin-right: 4px;"></i> <?= te("The code {code} is filled in at Stripe's checkout", ['code' => $__linkCode]) ?>
                                    </div>
                                <?php endif; ?>
                                <a href="<?= htmlspecialchars($__payUrl) ?>" target="_blank" rel="noopener"
                                    class="<?= $payClass ?>"
                                    style="margin-top: <?= $trialHere ? '12px' : '24px' ?>; width: 100%; justify-content: center; padding: 12px; font-weight: 700; <?= $payLook ?>">
                                    <i class="fab fa-stripe" style="margin-right: 6px;"></i> <?= $isCurrentPlan && empty($inTrial) ? te('Manage or renew') : te('Subscribe') ?>
                                </a>
                                <?php if ($keepsDays): ?>
                                    <div style="font-size: 12px; color: var(--text-2); text-align: center; margin-top: 8px;"><?= te('The days you have left are kept, on top of it.') ?></div>
                                <?php endif; ?>
                            <?php else: ?>
                            <form action="<?= url('subscription/checkout') ?>" method="POST" style="margin-top: 24px;"<?php if ($q && $q['free']): ?>
                                data-title="<?= te('Switch to {plan}?', ['plan' => $plan['name']]) ?>"
                                data-switch-confirm="<?= htmlspecialchars(tn('You get {n} day of {plan}, until {date}: the unused days of {current} pay for it.', 'You get {n} days of {plan}, until {date}: the unused days of {current} pay for it.', $q['days'], ['plan' => $plan['name'], 'date' => local_date($q['until'], 'j M Y'), 'current' => $q['credit']['plan']])) ?>"<?php endif; ?>>
                                <?php csrf_field(); ?>
                                <input type="hidden" name="plan_id" value="<?= $plan['id'] ?>">
                                <?php if ($isLocked): ?>
                                    <div
                                        style="background: var(--surface-2); border: 1px dashed var(--border); padding: 12px; border-radius: 8px; text-align: center;">
                                        <i class="fas fa-lock" style="color: var(--text-3); margin-bottom: 8px;"></i>
                                        <div style="font-size: 11px; color: var(--text-3); line-height: 1.4;">
                                            <?= te('Current subscription is still active.') ?><br>
                                            <?= th('{link} to change plans.', ['link' => '<a href="' . url('support') . '" style="color: var(--accent-ink); font-weight: 700; text-decoration: none;">' . te('Contact support') . '</a>']) ?>
                                        </div>
                                    </div>
                                <?php else: ?>
                                    <?php if ($q): $qc = $payCurrency ?? current_currency_code(); ?>
                                        <div class="switch-box">
                                            <div class="switch-head">
                                                <i class="fas fa-right-left" aria-hidden="true"></i>
                                                <span><?= $q['free'] ? te('Free with your unused days') : th('With your unused days: {amount} today', ['amount' => '<strong>' . htmlspecialchars(format_currency($q['total'], $qc)) . '</strong>']) ?></span>
                                            </div>
                                            <details class="switch-sum">
                                                <summary><?= te("How it's worked out") ?></summary>
                                                <table>
                                                    <tr><th scope="row"><?= htmlspecialchars(tn('{plan} for {n} day', '{plan} for {n} days', (int) $plan['duration_days'], ['plan' => $plan['name']])) ?></th><td><?= htmlspecialchars(format_currency($q['price'], $qc)) ?></td></tr>
                                                    <?php if ($q['discount'] > 0 && $q['coupon']): ?>
                                                        <tr><th scope="row"><?= te('Code {code}', ['code' => $q['coupon']['code']]) ?></th><td>−<?= htmlspecialchars(format_currency($q['discount'], $qc)) ?></td></tr>
                                                    <?php endif; ?>
                                                    <tr><th scope="row"><?= te('Unused days of {plan}', ['plan' => $q['credit']['plan']]) ?><span class="switch-days"><?= htmlspecialchars(tn('{n} day left', '{n} days left', $q['credit']['days'])) ?></span></th><td>−<?= htmlspecialchars(format_currency($q['credit']['credit'], $qc)) ?></td></tr>
                                                    <?php if (!$q['free'] && $q['tax'] > 0 && !empty($tax) && !$tax['included']): ?>
                                                        <tr><th scope="row"><?= htmlspecialchars(Tax::label($tax)) ?></th><td><?= htmlspecialchars(format_currency($q['tax'], $qc)) ?></td></tr>
                                                    <?php endif; ?>
                                                    <tr class="total"><th scope="row"><?= te('Today') ?></th><td><?= $q['free'] ? te('Free') : htmlspecialchars(format_currency($q['total'], $qc)) ?></td></tr>
                                                </table>
                                                <p><?= $q['free']
                                                    ? htmlspecialchars(tn('You get {n} day of {plan}, until {date}: the unused days of {current} pay for it.', 'You get {n} days of {plan}, until {date}: the unused days of {current} pay for it.', $q['days'], ['plan' => $plan['name'], 'date' => local_date($q['until'], 'j M Y'), 'current' => $q['credit']['plan']]))
                                                    : te('{plan} starts today and runs until {date}.', ['plan' => $plan['name'], 'date' => local_date($q['until'], 'j M Y')]) ?>
                                                    <?php if ($q['credit']['kept'] > 0): ?><?= htmlspecialchars(tn('Your other day left is kept, on top of it.', 'Your other {n} days left are kept, on top of it.', $q['credit']['kept'])) ?><?php endif; ?></p>
                                            </details>
                                        </div>
                                    <?php endif; ?>
                                    <?php if ($lost > 0): ?>
                                    <div class="switch-warn" role="note">
                                        <i class="fas fa-user-group" aria-hidden="true" style="margin-right: 4px;"></i>
                                        <?= htmlspecialchars(tn('{n} person on your team would lose their seat.', '{n} people on your team would lose their seat.', $lost)) ?>
                                        <?= (int) ($plan['seats'] ?? 1) > 1 ? te('This plan is for {n} people, you included.', ['n' => (int) $plan['seats']]) . ' ' . te('The ones who joined last lose access until a seat is free.') : te('This plan is for you alone.') ?>
                                    </div>
                                <?php endif; ?>
                                    <?php if (!$q || !$q['free']) { require __DIR__ . '/_gateways.php'; } ?>

                                    <button type="submit" class="<?= $payClass ?>"
                                        style="width: 100%; justify-content: center; padding: 12px; font-weight: 700; <?= $payLook ?>">
                                        <?= $q ? ($q['free'] ? te('Switch for free') : te('Switch and pay {amount}', ['amount' => format_currency($q['total'], $qc)]))
                                            : ($isCurrentPlan ? (!empty($inTrial) ? te('Keep it after the trial') : te('Extend plan')) : ($isUserActive ? te('Switch to this plan') : te('Choose this plan'))) ?>
                                    </button>
                                    <?php if (!empty($inTrial)): ?>
                                        <div style="font-size: 12px; color: var(--text-2); text-align: center; margin-top: 8px;">
                                            <?= te('Your paid time starts when the trial ends.') ?>
                                        </div>
                                    <?php elseif ($keepsDays): ?>
                                        <div style="font-size: 12px; color: var(--text-2); text-align: center; margin-top: 8px;"><?= te('The days you have left are kept, on top of it.') ?></div>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </form>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <!-- Transaction History -->
    <div class="card">
        <div class="card-header" style="justify-content: space-between;">
            <h3 class="card-title"><?= te('Billing history') ?></h3>
        </div>
        <div class="card-body" style="padding: 0;">
            <?php if (empty($transactions)): ?>
                <p style="text-align: center; color: var(--text-2); padding: 40px 20px; margin: 0;"><?= te('Your payments will show here.') ?></p>
            <?php else: ?>
            <div style="overflow-x: auto; -webkit-overflow-scrolling: touch;">
                <table style="min-width: 700px;">
                    <thead>
                        <tr>
                            <th><?= te('Date') ?></th>
                            <th><?= te('Order ID') ?></th>
                            <th><?= te('Plan') ?></th>
                            <th><?= te('Price') ?></th>
                            <th><?= te('Status / Reason') ?></th>
                            <th style="text-align: right;"><?= te('Action') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($transactions)): ?>
                            <tr>
                                <td colspan="6" style="text-align: center; color: var(--text-3); padding: 60px;">
                                    <svg width="48" height="48" fill="none" stroke="currentColor" viewBox="0 0 24 24"
                                        style="margin-bottom: 12px; opacity: 0.3;">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                                            d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                                    </svg>
                                    <p><?= te('Your payment history will appear here.') ?></p>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($transactions as $tx): ?>
                                <tr>
                                    <td><?= local_date($tx['created_at'], 'M d, Y') ?></td>
                                    <td style="font-family: monospace; font-size: 12px;">
                                        <?= htmlspecialchars($tx['order_number']) ?>
                                    </td>
                                    <td><span style="font-weight: 600;"><?= htmlspecialchars($tx['plan_name']) ?></span></td>
                                    <td><?= format_currency($tx['amount'], ($tx['currency_code'] ?? '') ?: global_currency()['code']) ?>
                                        <?php if (!empty($tx['coupon_code'])): ?>
                                            <div style="font-size: 11px; color: var(--text-2);"><?= te('Code {code}', ['code' => $tx['coupon_code']]) ?></div>
                                        <?php endif; ?>
                                        <?php if ((float) ($tx['credit_amount'] ?? 0) > 0): ?>
                                            <div style="font-size: 11px; color: var(--text-2);"><?= te('{amount} of unused days taken off', ['amount' => format_currency((float) $tx['credit_amount'], ($tx['currency_code'] ?? '') ?: global_currency()['code'])]) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div style="display:flex; flex-direction:column; align-items:flex-start; gap:2px;">
                                            <span
                                                class="badge <?= $tx['status'] === 'paid' ? 'badge-accent' : (in_array($tx['status'], ['pending', 'trial'], true) ? 'badge-gray' : 'badge-danger') ?>">
                                                <?= htmlspecialchars($txStatus[$tx['status']] ?? ucfirst($tx['status'])) ?>
                                            </span>
                                            <?php if (!empty($tx['status_description']) && !($tx['status'] === 'trial' && $tx['status_description'] === 'Free trial')): ?>
                                                <span
                                                    style="font-size: 10px; color: var(--text-3);"><?= htmlspecialchars($tx['status_description']) ?></span>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    <td style="text-align: right;">
                                        <?php if (isset($invoices[$tx['order_number']])): $txInv = $invoices[$tx['order_number']]; ?>
                                            <a href="<?= htmlspecialchars(Invoices::url($txInv)) ?>" target="_blank" rel="noopener" class="btn btn-ghost" style="padding: 4px 12px; font-size: 11px;" aria-label="<?= te('Invoice {number} (opens in a new tab)', ['number' => $txInv['number']]) ?>"><?= te('Invoice') ?></a>
                                        <?php elseif ($tx['status'] === 'paid'): ?>
                                            <button class="btn btn-ghost" style="padding: 4px 12px; font-size: 11px;" onclick="viewReceipt(<?= htmlspecialchars(json_encode([
                                                'order' => $tx['order_number'],
                                                'date' => local_date($tx['created_at'], 'M d, Y'),
                                                'plan' => $tx['plan_name'],
                                                'amount' => format_currency($tx['amount'], ($tx['currency_code'] ?? '') ?: global_currency()['code']),
                                                'name' => auth()['name'],
                                                'email' => auth()['email'],
                                                'app' => setting('app_name', 'LaunchX')
                                            ])) ?>)"><?= te('Receipt') ?></button>
                                        <?php elseif ($tx['status'] === 'pending' || $tx['status'] === 'failed'): ?>
                                            <a href="<?= url('subscription/sync/' . $tx['id']) ?>" class="btn btn-ghost sync-btn"
                                                style="padding: 4px 12px; font-size: 11px; display: inline-flex; align-items: center; gap: 5px;">
                                                <i class="fas fa-sync-alt"></i> <?= te('Requery') ?>
                                            </a>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>
        </div>
        <?php if ($totalPages > 1): ?>
            <div class="card-footer" style="padding: 15px 24px; display: flex; justify-content: center; gap: 8px;">
                <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                    <a href="<?= url('subscription?p=' . $i) ?>"
                        class="btn <?= $currentPage == $i ? 'btn-primary' : 'btn-ghost' ?>"
                        style="padding: 6px 12px; font-size: 13px;"><?= $i ?></a>
                <?php endfor; ?>
            </div>
        <?php endif; ?>
    </div>

<?php if (!empty($showBilling)): $b = $billing ?? []; ?>
    <div class="card" id="billing-details" style="margin-top: 24px; scroll-margin-top: 80px;">
        <div class="card-header">
            <div>
                <h3 class="card-title"><?= te('Billing details') ?></h3>
                <p class="card-sub" style="margin: 2px 0 0;"><?= Tax::on('plan') ? te('Shown on your invoices, and your country sets the tax you pay.') : te('Shown on your invoices.') ?> <?= te('Invoices already issued keep the details they had.') ?></p>
            </div>
        </div>
        <div class="card-body">
            <form method="POST" action="<?= url('subscription/billing-details') ?>" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 280px), 1fr)); gap: 0 16px; max-width: 760px;">
                <?php csrf_field(); ?>
                <div class="form-group"><label for="bd-name" class="form-label"><?= te('Name or company') ?></label>
                    <input id="bd-name" type="text" name="billing_name" class="form-input" maxlength="190" value="<?= htmlspecialchars((string) ($b['billing_name'] ?? '')) ?>" placeholder="<?= htmlspecialchars((string) (auth()['name'] ?? '')) ?>"></div>
                <div class="form-group"><label for="bd-country" class="form-label"><?= te('Country') ?></label>
                    <select id="bd-country" name="billing_country" class="form-input">
                        <option value=""><?= !empty($taxCountry) ? te('Not given (we use {country})', ['country' => country_name($taxCountry)]) : te('Not given') ?></option>
                        <?php foreach (countries() as $cc => $c): ?><option value="<?= $cc ?>" <?= strtoupper((string) ($b['billing_country'] ?? '')) === $cc ? 'selected' : '' ?>><?= htmlspecialchars($c[0]) ?></option><?php endforeach; ?>
                    </select></div>
                <div class="form-group" style="grid-column: 1 / -1;"><label for="bd-address" class="form-label"><?= te('Address') ?></label>
                    <textarea id="bd-address" name="billing_address" class="form-input" rows="3" maxlength="500"><?= htmlspecialchars((string) ($b['billing_address'] ?? '')) ?></textarea></div>
                <div class="form-group"><label for="bd-taxid" class="form-label"><?= htmlspecialchars(Tax::idLabel()) ?> <span style="font-weight: 400; color: var(--text-2);"><?= te('(for businesses)') ?></span></label>
                    <input id="bd-taxid" type="text" name="tax_id" class="form-input" maxlength="64" value="<?= htmlspecialchars((string) ($b['tax_id'] ?? '')) ?>" autocapitalize="characters" spellcheck="false"></div>
                <div style="grid-column: 1 / -1;"><button type="submit" class="btn btn-primary"><?= te('Save billing details') ?></button></div>
            </form>
        </div>
    </div>
<?php endif; ?>
</div>

<!-- Modal Logic -->
<?php if (isset($paymentModal)): ?>
    <div id="payment-result-modal" class="modal-overlay"
        style="display: flex; position: fixed; inset: 0; background: rgba(0,0,0,0.6); backdrop-filter: blur(4px); align-items: center; justify-content: center; z-index: 9999; padding: 20px;">
        <div class="card"
            style="width: 100%; max-width: 400px; background: var(--surface); box-shadow: 0 20px 50px rgba(0,0,0,0.3); text-align: center; padding: 40px;">
            <div style="margin-bottom: 24px;">
                <?php if ($paymentModal['status'] == '3'): ?>
                    <div
                        style="width: 64px; height: 64px; background: var(--success-soft); color: var(--success); border-radius: 50%; display: flex; align-items: center; justify-content: center; margin: 0 auto 16px;">
                        <svg width="32" height="32" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 13l4 4L19 7"></path>
                        </svg>
                    </div>
                    <h3 style="font-size: 20px; font-weight: 700; color: var(--text);"><?= te('Access updated') ?></h3>
                    <p style="color: var(--text-2); font-size: 14px; margin-top: 8px;"><?= te('Your membership date has been successfully updated. Thank you for your payment.') ?></p>
                <?php elseif ($paymentModal['status'] < 2): ?>
                    <div
                        style="width: 64px; height: 64px; background: #fff7ed; color: #f97316; border-radius: 50%; display: flex; align-items: center; justify-content: center; margin: 0 auto 16px;">
                        <svg width="32" height="32" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <circle cx="12" cy="12" r="10" stroke-width="2.5"></circle>
                            <path d="M12 6v6l4 2" stroke-width="2.5" stroke-linecap="round"></path>
                        </svg>
                    </div>
                    <h3 style="font-size: 20px; font-weight: 700; color: var(--text);"><?= te('Sync completed') ?></h3>
                    <p style="color: var(--text-2); font-size: 14px; margin-top: 8px;"><?= th('The transaction is still {pending} at the provider. If you have already paid, please wait a few moments and try again.', ['pending' => '<b>' . te('pending') . '</b>']) ?></p>
                <?php else: ?>
                    <div
                        style="width: 64px; height: 64px; background: var(--error-soft); color: var(--error); border-radius: 50%; display: flex; align-items: center; justify-content: center; margin: 0 auto 16px;">
                        <svg width="32" height="32" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M6 18L18 6M6 6l12 12">
                            </path>
                        </svg>
                    </div>
                    <h3 style="font-size: 20px; font-weight: 700; color: var(--text);"><?= te('Transaction review') ?></h3>
                    <p style="color: var(--text-2); font-size: 14px; margin-top: 8px;">
                        <?= !empty($paymentModal['description']) ? htmlspecialchars($paymentModal['description']) : ($paymentModal['status'] == '4' ? te('The transaction was marked as cancelled.') : te('The transaction was marked as failed.')) ?>
                    </p>
                <?php endif; ?>
            </div>
            <button onclick="document.getElementById('payment-result-modal').style.display='none'" class="btn btn-primary"
                style="width: 100%; padding: 12px;"><?= te('Got it') ?></button>
        </div>
    </div>
    <?php if (!empty($paidTransaction)): ?>
    <script>
        // Google Analytics 4 purchase, when GA is installed (Settings, custom scripts)
        if (typeof gtag === 'function') {
            gtag('event', 'purchase', <?= json_encode([
                'transaction_id' => $paidTransaction['order_number'],
                'value' => (float) $paidTransaction['amount'],
                'currency' => $paidTransaction['currency_code'] ?: setting('currency_code', 'USD'),
                'items' => [['item_name' => $paidTransaction['plan_name'], 'price' => (float) $paidTransaction['amount'], 'quantity' => 1]],
            ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>);
        }
    </script>
    <?php endif; ?>
<?php endif; ?>

<!-- Receipt Modal (Same as before but optimized) -->
<div id="receipt-modal" class="modal-overlay"
    style="display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.6); backdrop-filter: blur(4px); align-items: center; justify-content: center; z-index: 9999; padding: 20px;">
    <div class="card"
        style="width: 100%; max-width: 600px; max-height: 95vh; overflow-y: auto; background: var(--surface); box-shadow: 0 20px 50px rgba(0,0,0,0.3);">
        <div class="card-header"
            style="justify-content: space-between; position: sticky; top: 0; background: var(--surface); z-index: 10;">
            <h3 class="card-title"><?= te('Statement') ?></h3>
            <div style="display: flex; gap: 8px;">
                <button onclick="printReceipt()" class="btn btn-primary"
                    style="padding: 6px 12px; font-size: 12px;"><?= te('Print') ?></button>
                <button onclick="closeReceipt()" class="btn btn-ghost"
                    style="padding: 6px 12px; font-size: 12px;"><?= te('Close') ?></button>
            </div>
        </div>
        <div class="card-body" style="background: var(--surface-2); padding: 12px; overflow-x: auto;">
            <div id="receipt-print-area" style="min-width: 500px;">
                <div id="receipt-content"
                    style="background: white; color: black; padding: 40px; border-radius: 4px; box-shadow: 0 2px 10px rgba(0,0,0,0.05); font-family: system-ui, -apple-system, 'Segoe UI', Roboto, Arial, sans-serif;">
                    <div
                        style="display: flex; justify-content: space-between; margin-bottom: 40px; border-bottom: 2px solid #000; padding-bottom: 20px;">
                        <div>
                            <h1 id="r-app-name" style="font-size: 24px; font-weight: 800; margin: 0; color: #000;">
                                <?= strtoupper(htmlspecialchars($appName)) ?>
                            </h1>
                            <p style="color: #666; margin: 5px 0 0 0; font-size: 12px; text-transform: uppercase;">
                                <?= te('Official receipt') ?></p>
                        </div>
                        <div style="text-align: right;">
                            <h2 style="font-size: 18px; margin: 0; color: #000;"><?= htmlspecialchars(mb_strtoupper(t('Invoice'))) ?></h2>
                            <p id="r-order-no"
                                style="font-family: monospace; margin: 5px 0 0 0; font-size: 14px; font-weight: 600;">
                            </p>
                        </div>
                    </div>
                    <div style="display: flex; justify-content: space-between; margin-bottom: 40px;">
                        <div>
                            <p
                                style="text-transform: uppercase; font-size: 10px; font-weight: 700; color: #999; margin-bottom: 5px;">
                                <?= te('Billed to') ?></p>
                            <p id="r-payer-name" style="margin: 0; font-weight: 600; font-size: 15px;"></p>
                            <p id="r-payer-email" style="margin: 0; color: #666; font-size: 13px;"></p>
                        </div>
                        <div style="text-align: right;">
                            <p
                                style="text-transform: uppercase; font-size: 10px; font-weight: 700; color: #999; margin-bottom: 5px;">
                                <?= te('Date') ?></p>
                            <p id="r-date" style="margin: 0; font-weight: 600; font-size: 15px;"></p>
                        </div>
                    </div>
                    <table style="width: 100%; border-collapse: collapse; margin-bottom: 40px;">
                        <thead>
                            <tr style="border-bottom: 1px solid #eee;">
                                <th style="padding: 12px 0; text-align: left; font-size: 11px; color: #999;"><?= te('Description') ?>
                                </th>
                                <th style="padding: 12px 0; text-align: right; font-size: 11px; color: #999;"><?= te('Amount') ?>
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr style="border-bottom: 1px solid #eee;">
                                <td style="padding: 20px 0;">
                                    <p id="r-plan-name" style="margin: 0; font-weight: 600; font-size: 14px;"></p>
                                    <p style="margin: 5px 0 0 0; font-size: 12px; color: #666;"><?= te('Pro membership extension') ?></p>
                                </td>
                                <td id="r-amount"
                                    style="padding: 20px 0; text-align: right; font-weight: 700; font-size: 14px;"></td>
                            </tr>
                        </tbody>
                    </table>
                    <div style="display: flex; justify-content: flex-end;">
                        <div style="width: 220px;">
                            <div
                                style="display: flex; justify-content: space-between; align-items: center; padding: 15px 12px; background: #f8f9fa; border-radius: 6px;">
                                <span style="font-weight: 700; font-size: 13px; text-transform: uppercase;"><?= te('Total paid') ?></span>
                                <span id="r-total" style="font-weight: 800; font-size: 18px;"></span>
                            </div>
                        </div>
                    </div>
                    <div style="margin-top: 60px; text-align: center; border-top: 1px dashed #eee; padding-top: 20px;">
                        <p style="font-size: 11px; color: #999;"><?= te('This is a computer-generated receipt.') ?></p>
                        <p style="font-size: 11px; color: #999; margin-top: 5px;"><?= th('Thank you for using {app}!', ['app' => '<span id="r-footer-app">' . htmlspecialchars($appName) . '</span>']) ?></p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Asks before a switch: what a free one gives, or what Stripe charges for one -->
<div id="switch-modal" class="modal-overlay"
    style="display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.7); backdrop-filter: blur(8px); align-items: center; justify-content: center; z-index: 10000; padding: 20px;">
    <div class="card" role="dialog" aria-modal="true" aria-labelledby="switch-title" aria-describedby="switch-text"
        style="width: 100%; max-width: 460px; background: var(--surface); box-shadow: 0 25px 50px -12px rgba(0,0,0,0.5);">
        <div style="padding: 28px;">
            <div aria-hidden="true" style="width: 52px; height: 52px; background: var(--accent-soft); color: var(--accent-ink); border-radius: 50%; display: flex; align-items: center; justify-content: center; margin-bottom: 16px; font-size: 22px;">
                <i class="fas fa-right-left"></i>
            </div>
            <h2 id="switch-title" style="font-size: 20px; font-weight: 800; color: var(--text); margin: 0 0 10px;"></h2>
            <p id="switch-text" aria-live="polite" style="color: var(--text-2); font-size: 14px; line-height: 1.6; margin: 0 0 22px;"></p>
            <div style="display: flex; gap: 12px; flex-wrap: wrap;">
                <button type="button" id="switch-cancel" class="btn btn-ghost" style="flex: 1 1 120px; justify-content: center;"><?= te('Cancel') ?></button>
                <button type="button" id="switch-go" class="btn btn-primary" style="flex: 1 1 120px; justify-content: center;"><?= te('Switch now') ?></button>
            </div>
        </div>
    </div>
</div>

<style>
    @media (max-width: 480px) { .slider-mark-mid { display: none !important; } }
    /* Switching plans: the price with the unused days taken off, and how it's worked out */
    .switch-box { margin: 0 0 14px; padding: 12px 14px; border-radius: 10px; background: var(--surface-2); border: 1px solid var(--border); }
    .switch-head { display: flex; gap: 8px; align-items: baseline; font-size: 13px; font-weight: 600; color: var(--text); line-height: 1.4; }
    .switch-head i { color: var(--accent-ink); }
    .switch-head strong { color: var(--accent-ink); font-size: 15px; font-weight: 800; white-space: nowrap; }
    .switch-sum { margin-top: 8px; font-size: 12px; color: var(--text-2); }
    .switch-sum summary { cursor: pointer; color: var(--accent-ink); font-weight: 700; width: fit-content; }
    .switch-sum table { width: 100%; margin-top: 8px; }
    .switch-sum th, .switch-sum td { padding: 3px 0; border: 0; font-size: 12px; background: none !important; vertical-align: top; }
    .switch-sum th { font-weight: 500; color: var(--text-2); padding-right: 10px; }
    .switch-sum td { text-align: right; white-space: nowrap; color: var(--text); font-variant-numeric: tabular-nums; }
    .switch-sum tr.total th, .switch-sum tr.total td { border-top: 1px solid var(--border); font-weight: 800; color: var(--text); padding-top: 6px; }
    .switch-days { display: block; font-size: 11px; color: var(--text-2); }
    .switch-sum p { margin: 8px 0 0; line-height: 1.5; }
    .switch-warn { margin: 0 0 12px; padding: 10px 12px; border-radius: 10px; background: var(--warning-soft); color: var(--warning); font-size: 12px; font-weight: 600; line-height: 1.5; }
    .switch-note { padding: 12px 14px; border-radius: 10px; background: var(--surface-2); border: 1px solid var(--border); color: var(--text-2); font-size: 12px; line-height: 1.5; }
    /* Gateway Selector Styling */
    .gateway-selector {
        display: flex;
        flex-wrap: wrap;
        gap: 12px;
        margin-bottom: 20px;
    }

    .gateway-option {
        flex: 1 1 130px;
        position: relative;
    }

    .gateway-option input:focus-visible+.gateway-card {
        outline: 2px solid var(--accent-ink);
        outline-offset: 2px;
    }

    .gateway-option input {
        position: absolute;
        opacity: 0;
        width: 0;
        height: 0;
    }

    .gateway-card {
        display: flex;
        flex-direction: row;
        align-items: center;
        justify-content: center;
        gap: 10px;
        padding: 10px 12px;
        border: 2px solid var(--border);
        border-radius: 10px;
        cursor: pointer;
        transition: all 0.25s cubic-bezier(0.4, 0, 0.2, 1);
        background: var(--surface);
        height: 100%;
        position: relative;
        overflow: hidden;
    }

    .gateway-card:hover {
        border-color: var(--accent-border);
        background: var(--accent-soft);
        transform: translateY(-1px);
    }

    .gateway-option input:checked+.gateway-card {
        border-color: var(--accent);
        background: var(--accent-soft);
        box-shadow: 0 4px 10px var(--accent-soft);
    }

    .gateway-icon {
        font-size: 18px;
        color: var(--text-2);
        transition: all 0.25s ease;
    }

    .gateway-option input:checked+.gateway-card .gateway-icon {
        color: var(--accent-ink);
        transform: scale(1.05);
    }

    .gateway-name {
        font-size: 12px;
        font-weight: 700;
        color: var(--text);
        transition: all 0.25s ease;
    }

    .gateway-option input:checked+.gateway-card .gateway-name {
        color: var(--accent-ink);
    }

    .gateway-check {
        position: absolute;
        top: 8px;
        right: 8px;
        width: 18px;
        height: 18px;
        background: var(--accent-fill);
        color: white;
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 9px;
        opacity: 0;
        transform: scale(0.5);
        transition: all 0.25s cubic-bezier(0.175, 0.885, 0.32, 1.275);
        z-index: 2;
    }

    .gateway-option input:checked+.gateway-card .gateway-check {
        opacity: 1;
        transform: scale(1);
    }

    .gateway-card::after {
        content: '';
        position: absolute;
        bottom: -50%;
        right: -50%;
        width: 100px;
        height: 100px;
        background: var(--accent-fill);
        opacity: 0.03;
        border-radius: 50%;
        transition: all 0.5s ease;
    }

    .gateway-option input:checked+.gateway-card::after {
        opacity: 0.1;
        transform: scale(2);
    }

    /* Slider Styling */
    input[type=range]::-webkit-slider-thumb {
        appearance: none;
        width: 24px;
        height: 24px;
        background: var(--accent-fill);
        cursor: pointer;
        border-radius: 50%;
        border: 4px solid var(--surface);
        box-shadow: 0 4px 10px rgba(0, 0, 0, 0.2);
        margin-top: -8px;
        transition: transform 0.2s;
    }

    input[type=range]:active::-webkit-slider-thumb {
        transform: scale(1.15);
    }

    input[type=range]::-webkit-slider-runnable-track {
        width: 100%;
        height: 8px;
        background: var(--border);
        border-radius: 4px;
    }

    .discount-bubble {
        background: var(--accent-fill);
        color: white;
        font-size: 9px;
        padding: 2px 5px;
        border-radius: 10px;
        font-weight: 800;
        box-shadow: 0 2px 4px var(--accent-soft);
        animation: pulse 2s infinite;
    }

    @keyframes pulse {
        0% {
            transform: scale(1);
        }

        50% {
            transform: scale(1.1);
        }

        100% {
            transform: scale(1);
        }
    }

    .sync-btn:hover i {
        animation: rotate 1s linear infinite;
    }

    @keyframes rotate {
        from {
            transform: rotate(0deg);
        }

        to {
            transform: rotate(360deg);
        }
    }

    @media print {
        body>*:not(#receipt-modal) {
            display: none !important;
        }

        #receipt-modal {
            position: fixed !important;
            display: flex !important;
            background: white !important;
            inset: 0 !important;
        }

        #receipt-modal .card-header,
        #receipt-modal .btn {
            display: none !important;
        }

        #receipt-content {
            border: none !important;
            box-shadow: none !important;
        }
    }
</style>

<script>
    // The page's text for this script, in the member's language
    const subText = <?= json_encode(['receiptTitle' => t('Receipt - {app}')], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;
    const slider = document.getElementById('days-slider');
    const dayDisp = document.getElementById('days-display');
    const priceDisp = document.getElementById('price-display');

    function setSlider(val) {
        if (!slider) return;
        slider.value = val;
        updatePrice();

        // Add a little bounce effect on the number display
        if (dayDisp) {
            dayDisp.style.transform = 'scale(1.2)';
            setTimeout(() => dayDisp.style.transform = 'scale(1)', 200);
        }
    }
    <?php $flexCode = !empty($coupon) && Coupons::problem($coupon, 'plan', 0, global_currency()['code']) === null ? $coupon : null; ?>
    const couponConfig = <?= json_encode($flexCode ? [
        'percent' => $flexCode['kind'] === 'fixed' ? 0 : (float) $flexCode['percent'],
        'amount' => $flexCode['kind'] === 'fixed' ? (float) Coupons::amountIn($flexCode, global_currency()['code']) : 0,
    ] : null) ?>;
    const discountConfig = {
        enabled: <?= $enabled ? 'true' : 'false' ?>,
        dailyPrice: <?= (float) setting('daily_price', '1.00') ?>,
        d30: <?= $d30 ?>,
        d90: <?= $d90 ?>,
        d180: <?= $d180 ?>,
        d365: <?= $d365 ?>
    };

    function updatePrice() {
        const val = parseInt(slider.value);
        dayDisp.innerText = val;
        document.getElementById('days-edit-input').value = val;

        // Calculate discounted price
        const originalAmount = parseFloat(val) * discountConfig.dailyPrice;
        let amount = originalAmount;
        let appliedDiscount = 0;

        if (discountConfig.enabled) {
            if (val >= 30 && val <= 89) {
                appliedDiscount = discountConfig.d30;
            } else if (val >= 90 && val <= 179) {
                appliedDiscount = discountConfig.d90;
            } else if (val >= 180 && val <= 364) {
                appliedDiscount = discountConfig.d180;
            } else if (val >= 365) {
                appliedDiscount = discountConfig.d365;
            }
        }

        const symbol = <?= json_encode(global_currency()['symbol'], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?>;
        const decimals = <?= currency_decimals(global_currency()['code']) ?>;
        const money = v => v.toLocaleString('en-US', { minimumFractionDigits: decimals, maximumFractionDigits: decimals });
        const position = <?= json_encode((string) setting('currency_position', 'prefix'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;

        if (appliedDiscount > 0) {
            amount = originalAmount * (1 - (appliedDiscount / 100));
        }
        // The discount code, after the discount for the length (as checkout takes it off)
        const unit = Math.pow(10, decimals);
        amount = Math.round(amount * unit) / unit;
        let codeOff = 0;
        if (couponConfig) {
            codeOff = couponConfig.percent > 0 ? Math.round(amount * couponConfig.percent / 100 * unit) / unit : Math.min(couponConfig.amount, amount);
            amount = Math.max(0, Math.round((amount - codeOff) * unit) / unit);
            const off = document.getElementById('coupon-off');
            if (off) off.innerText = position === 'postfix' ? money(codeOff) + ' ' + symbol : symbol + (/\p{L}$/u.test(symbol) ? ' ' : '') + money(codeOff);
        }

        if (appliedDiscount > 0 || codeOff > 0) {

            const formattedOrig = position === 'postfix' ? money(originalAmount) + ' ' + symbol : symbol + (/\p{L}$/u.test(symbol) ? ' ' : '') + money(originalAmount);
            document.getElementById('original-price-display').innerText = formattedOrig;
            document.getElementById('original-price-display').style.display = 'inline-block';

            document.getElementById('discount-badge').style.display = appliedDiscount > 0 ? 'inline-block' : 'none';
            document.getElementById('discount-pct').innerText = appliedDiscount;
        } else {
            document.getElementById('original-price-display').style.display = 'none';
            document.getElementById('discount-badge').style.display = 'none';
        }

        priceDisp.innerText = money(amount);
    }

    function enableEditDays() {
        const display = document.getElementById('days-display');
        const input = document.getElementById('days-edit-input');
        display.style.display = 'none';
        input.style.display = 'block';
        input.focus();
        input.select();
    }

    function disableEditDays() {
        const display = document.getElementById('days-display');
        const input = document.getElementById('days-edit-input');

        let val = parseInt(input.value);
        if (isNaN(val) || val < 3) val = 3;
        if (val > 365) val = 365;

        slider.value = val;
        updatePrice();

        display.style.display = 'block';
        input.style.display = 'none';
    }

    if (slider) {
        document.getElementById('days-edit-input').addEventListener('blur', disableEditDays);
        document.getElementById('days-edit-input').addEventListener('keypress', (e) => {
            if (e.key === 'Enter') {
                e.preventDefault();
                disableEditDays();
            }
        });

        document.getElementById('days-edit-input').addEventListener('input', (e) => {
            let val = parseInt(e.target.value);
            if (!isNaN(val) && val >= 3 && val <= 365) {
                slider.value = val;
                updatePrice();
            }
        });

        slider.addEventListener('input', updatePrice);

        // Initial call
        updatePrice();
    }

    function viewReceipt(data) {
        document.getElementById('r-app-name').innerText = data.app.toUpperCase();
        document.getElementById('r-footer-app').innerText = data.app;
        document.getElementById('r-order-no').innerText = data.order;
        document.getElementById('r-payer-name').innerText = data.name;
        document.getElementById('r-payer-email').innerText = data.email;
        document.getElementById('r-date').innerText = data.date;
        document.getElementById('r-plan-name').innerText = data.plan;
        const formattedAmount = data.amount;

        document.getElementById('r-amount').innerText = formattedAmount;
        document.getElementById('r-total').innerText = formattedAmount;
        document.getElementById('receipt-modal').style.display = 'flex';
        document.body.style.overflow = 'hidden';
    }

    function closeReceipt() {
        document.getElementById('receipt-modal').style.display = 'none';
        document.body.style.overflow = '';
    }

    function printReceipt() {
        const content = document.getElementById('receipt-print-area').innerHTML;
        const appName = document.getElementById('r-app-name').innerText;
        const printWindow = window.open('', '_blank', 'width=800,height=900');
        printWindow.document.write(`<html><head><title>${subText.receiptTitle.replace('{app}', () => appName)}</title><style>body { font-family: system-ui, -apple-system, 'Segoe UI', Roboto, Arial, sans-serif; padding: 40px; } * { box-sizing: border-box; }</style></head><body>${content}</body></html>`);
        printWindow.document.close();
        setTimeout(() => { printWindow.print(); printWindow.close(); }, 500);
    }

    // Switching plans: a free switch asks first; a switch through Stripe shows Stripe's price first
    (function () {
        const modal = document.getElementById('switch-modal');
        if (!modal) return;
        const title = document.getElementById('switch-title'), text = document.getElementById('switch-text'), go = document.getElementById('switch-go');
        const say = <?= json_encode(['asking' => t('Asking Stripe for the price…'), 'failed' => t("Stripe didn't answer. Nothing was changed: please try again in a moment.")], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;
        const previewUrl = <?= json_encode(url('subscription/change/preview'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES) ?>;
        let form = null, back = null;
        function open(f, heading, body) {
            form = f;
            back = document.activeElement;
            title.textContent = heading;
            text.textContent = body;
            go.hidden = false;
            go.disabled = false;
            modal.style.display = 'flex';
            document.body.style.overflow = 'hidden';
            go.focus();
        }
        function close() {
            modal.style.display = 'none';
            document.body.style.overflow = '';
            form = null;
            if (back) back.focus();
        }
        document.getElementById('switch-cancel').addEventListener('click', close);
        modal.addEventListener('click', e => { if (e.target === modal) close(); });
        document.addEventListener('keydown', e => { if (e.key === 'Escape' && modal.style.display === 'flex') close(); });
        go.addEventListener('click', () => { if (form) { go.disabled = true; form.submit(); } });
        document.querySelectorAll('form[data-switch-confirm]').forEach(f => f.addEventListener('submit', e => {
            e.preventDefault();
            open(f, f.dataset.title, f.dataset.switchConfirm);
        }));
        document.querySelectorAll('form[data-stripe-switch]').forEach(f => f.addEventListener('submit', e => {
            e.preventDefault();
            open(f, f.dataset.title, say.asking);
            go.disabled = true;
            fetch(previewUrl + '?plan_id=' + encodeURIComponent(f.dataset.stripeSwitch), { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
                .then(r => r.json())
                .then(d => {
                    if (form !== f) return;
                    if (d.error) { text.textContent = d.error; go.hidden = true; document.getElementById('switch-cancel').focus(); return; }
                    text.textContent = d.text;
                    go.disabled = false;
                    go.focus();
                })
                .catch(() => { if (form === f) { text.textContent = say.failed; go.hidden = true; } });
        }));
    })();
</script>

<?php $content = ob_get_clean(); ?>
<?php require __DIR__ . '/../layout.php'; ?>