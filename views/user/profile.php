<?php ob_start(); ?>
<style>
    /* Add specific UI for the profile page based on auth logic */
    .profile-container {
        max-width: 1200px;
        margin: 0 auto;
        padding: 40px 20px;
        position: relative;
    }

    /* Ambient background glow */
    .profile-glow {
        position: absolute;
        top: -100px;
        left: 50%;
        transform: translateX(-50%);
        width: min(600px, 100%);
        height: 600px;
        background: radial-gradient(circle, var(--accent-border) 0%, transparent 60%);
        opacity: 0.15;
        z-index: 0;
        pointer-events: none;
    }

    .profile-page-header {
        text-align: center;
        margin-bottom: 48px;
        position: relative;
        z-index: 1;
    }

    .profile-page-header .title {
        font-size: 36px;
        font-weight: 800;
        color: var(--text);
        letter-spacing: -0.03em;
        margin-bottom: 8px;
    }

    .profile-page-header .desc {
        font-size: 16px;
        color: var(--text-2);
    }

    /* Modern Alert */
    .profile-alert {
        border-radius: 14px;
        padding: 16px 20px;
        margin-bottom: 32px;
        font-size: 14px;
        font-weight: 500;
        display: flex;
        align-items: center;
        gap: 12px;
        line-height: 1.5;
        position: relative;
        z-index: 1;
        backdrop-filter: blur(10px);
    }

    .profile-alert-success {
        background: rgba(16, 185, 129, 0.08);
        color: var(--success);
        border: 1px solid rgba(16, 185, 129, 0.2);
    }

    .profile-alert-error {
        background: rgba(239, 68, 68, 0.08);
        color: var(--error);
        border: 1px solid rgba(239, 68, 68, 0.2);
    }

    /* Hero Card */
    .profile-hero {
        background: var(--surface);
        border: 1px solid var(--border);
        border-radius: 24px;
        box-shadow: 0 24px 48px -12px rgba(0, 0, 0, 0.1);
        overflow: hidden;
        margin-bottom: 40px;
        position: relative;
        z-index: 1;
    }

    .hero-banner {
        height: 140px;
        background: linear-gradient(135deg, var(--accent), var(--accent-hover));
        position: relative;
    }

    .hero-banner::after {
        content: '';
        position: absolute;
        inset: 0;
        background-image: radial-gradient(circle at 20% 150%, rgba(255, 255, 255, 0.2) 0%, transparent 50%);
    }

    .hero-avatar-wrapper {
        position: absolute;
        bottom: -50px;
        left: 50%;
        transform: translateX(-50%);
        z-index: 2;
    }

    .hero-avatar {
        width: 100px;
        height: 100px;
        border-radius: 30%;
        /* Squircle */
        background: var(--surface);
        border: 4px solid var(--surface);
        box-shadow: 0 12px 24px rgba(0, 0, 0, 0.15);
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 40px;
        font-weight: 800;
        color: var(--accent-ink);
        position: relative;
    }

    .hero-avatar::before {
        content: '';
        position: absolute;
        inset: -4px;
        border-radius: inherit;
        background: linear-gradient(135deg, var(--accent), transparent);
        z-index: -1;
        opacity: 0.5;
    }

    .hero-info {
        padding: 64px 24px 32px;
        text-align: center;
    }

    .hero-name {
        font-size: 28px;
        font-weight: 800;
        color: var(--text);
        margin-bottom: 4px;
        letter-spacing: -0.02em;
    }

    .hero-email {
        font-size: 15px;
        color: var(--text-2);
        margin-bottom: 20px;
    }

    .badges-row {
        display: flex;
        justify-content: center;
        gap: 12px;
    }

    .profile-badge {
        padding: 6px 14px;
        border-radius: 50px;
        font-size: 12px;
        font-weight: 700;
        display: inline-flex;
        align-items: center;
        gap: 6px;
    }

    .pb-main {
        background: rgba(16, 185, 129, 0.1);
        color: var(--success);
        border: 1px solid rgba(16, 185, 129, 0.2);
    }

    .pb-secondary {
        background: var(--surface-2);
        color: var(--text-2);
        border: 1px solid var(--border);
    }

    /* Main Settings Grid */
    .settings-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(320px, 1fr));
        gap: 32px;
        position: relative;
        z-index: 1;
    }

    .settings-card {
        background: var(--surface);
        border: 1px solid var(--border);
        border-radius: 20px;
        box-shadow: 0 12px 24px -12px rgba(0, 0, 0, 0.05);
        overflow: hidden;
        transition: transform 0.3s, box-shadow 0.3s;
    }

    .settings-card:hover {
        transform: translateY(-4px);
        box-shadow: 0 20px 40px -12px rgba(0, 0, 0, 0.1);
    }

    .sc-header {
        padding: 24px;
        border-bottom: 1px solid var(--border);
        display: flex;
        align-items: center;
        gap: 12px;
        background: rgba(0, 0, 0, 0.01);
    }

    .sc-icon {
        width: 40px;
        height: 40px;
        border-radius: 12px;
        background: var(--accent-soft);
        color: var(--accent-ink);
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 18px;
    }

    .sc-title {
        font-size: 18px;
        font-weight: 700;
        color: var(--text);
    }

    .sc-body {
        padding: 24px;
    }

    /* Pretty Inputs */
    .fancy-input-wrap {
        position: relative;
        margin-bottom: 24px;
    }

    .fancy-input-label {
        display: block;
        font-size: 13px;
        font-weight: 600;
        color: var(--text-2);
        margin-bottom: 8px;
    }

    .fancy-input-wrap i.input-icon {
        position: absolute;
        left: 18px;
        bottom: 19px;
        color: var(--text-3);
        font-size: 15px;
        transition: color 0.3s, transform 0.3s;
        pointer-events: none;
    }

    .fancy-input {
        width: 100%;
        padding: 14px 18px 14px 46px;
        border-radius: 12px;
        border: 2px solid var(--input-border);
        background: var(--surface-2);
        color: var(--text);
        font-size: 14px;
        font-weight: 500;
        transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
    }

    .fancy-input::placeholder {
        color: var(--text-3);
        font-weight: 400;
    }

    .fancy-input:focus {
        border-color: var(--accent-ink);
        background: var(--surface);
        box-shadow: 0 0 0 4px var(--accent-soft);
        outline: none;
    }

    .fancy-input:focus+i.input-icon {
        color: var(--accent-ink);
        transform: scale(1.1);
    }

    .fancy-input:disabled {
        opacity: 0.6;
        cursor: not-allowed;
    }

    .save-btn-container {
        text-align: center;
        margin-top: 48px;
        position: relative;
        z-index: 1;
    }

    .save-btn {
        display: inline-flex;
        align-items: center;
        gap: 10px;
        padding: 16px 48px;
        border-radius: 50px;
        font-size: 16px;
        font-weight: 700;
        background: linear-gradient(135deg, var(--accent), var(--accent-hover));
        color: white;
        border: none;
        cursor: pointer;
        transition: all 0.3s;
        box-shadow: 0 12px 24px var(--accent-soft);
        background: var(--accent-fill);
    }

    .save-btn:hover {
        transform: translateY(-2px);
        box-shadow: 0 16px 32px var(--accent-soft);
    }

    .save-btn:active {
        transform: scale(0.98);
    }
</style>

<div class="profile-container">
    <div class="profile-glow"></div>

    <!-- <div class="profile-page-header">
        <h1 class="title">Your profile</h1>
        <p class="desc">Manage your account settings and preferences.</p>
    </div> -->

    <?php $profileSuccess = flash_take('success'); $profileError = flash_take('error'); ?>
    <?php if (!empty($profileSuccess)): ?>
        <div class="profile-alert profile-alert-success" role="status">
            <i class="fa-solid fa-circle-check" style="font-size: 20px;"></i>
            <div><?= htmlspecialchars($profileSuccess) ?></div>
        </div>
    <?php endif; ?>
    <?php if (!empty($profileError)): ?>
        <div class="profile-alert profile-alert-error" role="alert">
            <i class="fa-solid fa-circle-exclamation" style="font-size: 20px;"></i>
            <div><?= htmlspecialchars($profileError) ?></div>
        </div>
    <?php endif; ?>

    <div class="profile-hero">
        <div class="hero-banner">
            <div class="hero-avatar-wrapper">
                <div class="hero-avatar">
                    <?= htmlspecialchars(mb_strtoupper(mb_substr((string) $user['name'], 0, 1))) ?>
                </div>
            </div>
        </div>
        <div class="hero-info">
            <h1 class="hero-name"><?= htmlspecialchars($user['name']) ?></h1>
            <p class="hero-email"><?= htmlspecialchars($user['email']) ?></p>

            <div class="badges-row">
                <span class="profile-badge pb-secondary"><i class="fa-solid fa-calendar-alt"></i> <?= te('Joined {date}', ['date' => local_date($user['created_at'], 'd M Y')]) ?></span>
                <?php if (!empty($affiliateName)): ?>
                    <span class="profile-badge pb-secondary"><i class="fa-solid fa-users"></i> <?= te('Inviter: {name}', ['name' => $affiliateName]) ?></span>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <?php if ($isOwn || auth()['role'] === 'Admin'): ?>
        <form action="<?= url('user/' . hash_id($user['id'])) ?>" method="POST">
            <?php csrf_field(); ?>
            <div class="settings-grid">

                <!-- Account settings Card -->
                <div class="settings-card">
                    <div class="sc-header">
                        <div class="sc-icon"><i class="fa-solid fa-id-card"></i></div>
                        <h3 class="sc-title"><?= te('Account settings') ?></h3>
                    </div>
                    <div class="sc-body">
                        <div class="fancy-input-wrap">
                            <label for="f-name" class="fancy-input-label"><?= te('Your name') ?></label>
                            <input id="f-name" type="text" name="name" class="fancy-input"
                                value="<?= htmlspecialchars($user['name']) ?>" required>
                            <i class="fa-solid fa-user input-icon"></i>
                        </div>

                        <div class="fancy-input-wrap">
                            <label for="f-field" class="fancy-input-label"><?= te('Email') ?> <span
                                    style="font-weight:normal; color:var(--text-3);"><?= te('(read-only)') ?></span></label>
                            <input id="f-field" type="email" class="fancy-input" value="<?= htmlspecialchars($user['email']) ?>"
                                disabled>
                            <i class="fa-solid fa-envelope input-icon"></i>
                        </div>

                        <div class="fancy-input-wrap">
                            <label for="f-phone" class="fancy-input-label"><?= te('Phone number') ?></label>
                            <input id="f-phone" type="tel" name="phone" class="fancy-input"
                                value="<?= htmlspecialchars($user['phone'] ?? '') ?>" placeholder="+1 415 555 0123" inputmode="tel" autocomplete="tel">
                            <i class="fa-solid fa-phone input-icon"></i>
                        </div>

                        <?php $tzSaved = (string) ($user['timezone'] ?? ''); $tzAuto = $tzSaved === '' || str_starts_with($tzSaved, 'auto:'); ?>
                        <div class="fancy-input-wrap" style="margin-bottom: 8px;">
                            <label for="f-timezone" class="fancy-input-label"><?= te('Time zone') ?></label>
                            <select id="f-timezone" name="timezone" class="fancy-input" aria-describedby="f-timezone-hint">
                                <option value="" <?= $tzAuto ? 'selected' : '' ?>><?= te('Automatic') ?><?= $tzAuto && $tzSaved !== '' ? ' (' . htmlspecialchars(str_replace('_', ' ', substr($tzSaved, 5))) . ')' : '' ?></option>
                                <?php foreach (timezone_options() as $region => $zones): ?>
                                    <optgroup label="<?= htmlspecialchars($region) ?>">
                                        <?php foreach ($zones as $tz => $label): ?>
                                            <option value="<?= htmlspecialchars($tz) ?>" <?= !$tzAuto && $tzSaved === $tz ? 'selected' : '' ?>><?= htmlspecialchars($label) ?></option>
                                        <?php endforeach; ?>
                                    </optgroup>
                                <?php endforeach; ?>
                            </select>
                            <i class="fa-solid fa-clock input-icon" aria-hidden="true"></i>
                        </div>
                        <div id="f-timezone-hint" style="font-size: 12.5px; color: var(--text-2); margin-bottom: 24px;">
                            <?= te('Dates and times are shown in this time zone. It\'s {time} there now.', ['time' => local_date(time(), 'H:i', $user)]) ?>
                            <?= te('Automatic follows the device you use.') ?>
                        </div>

                        <?php $langs = enabled_locales(); if (count($langs) > 1): ?>
                            <?php $langSaved = valid_locale($user['locale'] ?? null) ?? ($isOwn ? current_locale() : default_locale()); ?>
                            <div class="fancy-input-wrap" style="margin-bottom: 8px;">
                                <label for="f-locale" class="fancy-input-label"><?= te('Language') ?></label>
                                <select id="f-locale" name="locale" class="fancy-input" aria-describedby="f-locale-hint">
                                    <?php foreach ($langs as $code => $l): ?>
                                        <option value="<?= htmlspecialchars($code) ?>" lang="<?= htmlspecialchars($code) ?>" <?= $code === $langSaved ? 'selected' : '' ?>><?= htmlspecialchars($l['name']) ?><?= $l['english'] !== $l['name'] ? ' (' . htmlspecialchars($l['english']) . ')' : '' ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <i class="fa-solid fa-language input-icon" aria-hidden="true"></i>
                            </div>
                            <div id="f-locale-hint" style="font-size: 12.5px; color: var(--text-2); margin-bottom: 24px;">
                                <?= te('Your pages and the emails we send you are in this language.') ?>
                            </div>
                        <?php endif; ?>

                        <div style="height: 1px; background: var(--border); margin: 32px 0;"></div>

                        <?php if ($isOwn && $hasPassword): ?>
                            <div class="fancy-input-wrap">
                                <label class="fancy-input-label" for="currentPassword"><?= te('Current password') ?></label>
                                <input type="password" name="current_password" id="currentPassword" class="fancy-input"
                                    autocomplete="current-password" placeholder="<?= te('Needed only to change your password') ?>">
                                <i class="fa-solid fa-key input-icon"></i>
                            </div>
                        <?php endif; ?>
                        <div class="fancy-input-wrap" style="margin-bottom:0;">
                            <label class="fancy-input-label" for="newPassword"><?= $hasPassword ? te('New password') : te('Set a password') ?></label>
                            <input type="password" name="password" id="newPassword" class="fancy-input" autocomplete="new-password"
                                placeholder="<?= $hasPassword ? te('Leave blank to keep current') : te('Optional: sign in with email too') ?>">
                            <i class="fa-solid fa-lock input-icon"></i>
                        </div>
                        <div style="font-size: 12px; color: var(--text-3); margin-top: 8px; margin-left: 4px;">
                            <i class="fa-solid fa-circle-info"></i> <?= te('Must be at least 8 characters long.') ?>
                            <?php if (!$hasPassword): ?><?= te('You sign in with a connected account; a password lets you sign in with your email as well.') ?><?php endif; ?>
                        </div>
                    </div>
                </div>

                <?php if (setting('billing_enabled', '1') === '1' && setting('affiliate_enabled', '1') === '1'): ?>
                <!-- Payout details Card -->
                <div class="settings-card">
                    <div class="sc-header">
                        <div class="sc-icon"><i class="fa-solid fa-building-columns"></i></div>
                        <h3 class="sc-title"><?= te('Payout details') ?></h3>
                    </div>
                    <div class="sc-body">
                        <!-- Payout Method Selection -->
                        <div class="fancy-input-wrap">
                            <label for="payoutMethodSelect" class="fancy-input-label"><?= te('Payout method') ?></label>
                            <select name="payout_method" class="fancy-input" id="payoutMethodSelect" onchange="togglePayoutFields()">
                                <option value="local_bank" <?= ($user['payout_method'] ?? 'local_bank') === 'local_bank' ? 'selected' : '' ?>><?= te('Local bank transfer') ?></option>
                                <option value="international_bank" <?= ($user['payout_method'] ?? '') === 'international_bank' ? 'selected' : '' ?>><?= te('International bank transfer (SWIFT)') ?></option>
                                <option value="e_wallet" <?= ($user['payout_method'] ?? '') === 'e_wallet' ? 'selected' : '' ?>><?= te('E-wallet or crypto') ?></option>
                            </select>
                            <i class="fa-solid fa-money-check-dollar input-icon"></i>
                        </div>

                        <!-- Consolidated Payout Fields -->
                        <div id="bankDetailsGroup">
                            <div class="fancy-input-wrap" id="countryInputWrapper">
                                <label for="f-bank-country" class="fancy-input-label"><?= te('Bank\'s country') ?></label>
                                <input id="f-bank-country" type="text" name="bank_country" class="fancy-input"
                                    value="<?= htmlspecialchars($user['bank_country'] ?? '') ?>" placeholder="<?= te('e.g. USA, UK, Singapore') ?>">
                                <i class="fa-solid fa-globe input-icon"></i>
                            </div>

                            <div class="fancy-input-wrap">
                                <label for="f-bank-name" class="fancy-input-label"><?= te('Bank name') ?></label>
                                <input id="f-bank-name" type="text" name="bank_name" class="fancy-input"
                                    value="<?= htmlspecialchars($user['bank_name'] ?? '') ?>" placeholder="<?= te('e.g. Maybank, Chase') ?>">
                                <i class="fa-solid fa-landmark input-icon"></i>
                            </div>

                            <div class="fancy-input-wrap">
                                <label for="f-bank-account-holder" class="fancy-input-label"><?= te('Account holder\'s name') ?></label>
                                <input id="f-bank-account-holder" type="text" name="bank_account_holder" class="fancy-input"
                                    value="<?= htmlspecialchars($user['bank_account_holder'] ?? '') ?>"
                                    placeholder="<?= te('As your bank has it') ?>">
                                <i class="fa-solid fa-file-signature input-icon"></i>
                            </div>

                            <div class="fancy-input-wrap">
                                <label for="f-bank-account-number" class="fancy-input-label"><?= te('Account number or IBAN') ?></label>
                                <input id="f-bank-account-number" type="text" name="bank_account_number" class="fancy-input"
                                    value="<?= htmlspecialchars($user['bank_account_number'] ?? '') ?>"
                                    placeholder="<?= te('Your account number') ?>">
                                <i class="fa-solid fa-hashtag input-icon"></i>
                            </div>
                            
                            <div class="fancy-input-wrap" id="swiftInputWrapper">
                                <label for="f-bank-swift-code" class="fancy-input-label"><?= te('SWIFT or BIC code') ?></label>
                                <input id="f-bank-swift-code" type="text" name="bank_swift_code" class="fancy-input"
                                    value="<?= htmlspecialchars($user['bank_swift_code'] ?? '') ?>" placeholder="<?= te('For international transfers') ?>">
                                <i class="fa-solid fa-code-branch input-icon"></i>
                            </div>
                        </div>

                        <!-- E-Wallet / Crypto Combined View -->
                        <div id="eWalletGroup" style="display: none;">
                            <div class="fancy-input-wrap">
                                <label for="f-paypal-email" class="fancy-input-label"><?= te('PayPal email') ?></label>
                                <input id="f-paypal-email" type="email" name="paypal_email" class="fancy-input"
                                    value="<?= htmlspecialchars($user['paypal_email'] ?? '') ?>" placeholder="your.email@example.com">
                                <i class="fa-brands fa-paypal input-icon" style="color: #00457C;"></i>
                            </div>
                            <div class="fancy-input-wrap">
                                <label for="f-wise-email" class="fancy-input-label"><?= te('Wise email') ?></label>
                                <input id="f-wise-email" type="email" name="wise_email" class="fancy-input"
                                    value="<?= htmlspecialchars($user['wise_email'] ?? '') ?>" placeholder="your.email@example.com">
                                <i class="fa-solid fa-money-bill-transfer input-icon" style="color: #00b9ff;"></i>
                            </div>
                            <div class="fancy-input-wrap">
                                <label for="f-crypto-network" class="fancy-input-label"><?= te('Crypto network (e.g. TRC20, ERC20)') ?></label>
                                <input id="f-crypto-network" type="text" name="crypto_network" class="fancy-input"
                                    value="<?= htmlspecialchars($user['crypto_network'] ?? '') ?>" placeholder="<?= te('e.g. USDT TRC20') ?>">
                                <i class="fa-brands fa-ethereum input-icon"></i>
                            </div>
                            <div class="fancy-input-wrap">
                                <label for="f-crypto-wallet-address" class="fancy-input-label"><?= te('Wallet address') ?></label>
                                <input id="f-crypto-wallet-address" type="text" name="crypto_wallet_address" class="fancy-input"
                                    value="<?= htmlspecialchars($user['crypto_wallet_address'] ?? '') ?>" placeholder="<?= te('Your crypto wallet address') ?>">
                                <i class="fa-brands fa-bitcoin input-icon" style="color: #f7931a;"></i>
                            </div>
                        </div>

                        <script>
                            function togglePayoutFields() {
                                const method = document.getElementById('payoutMethodSelect').value;
                                const bankGroup = document.getElementById('bankDetailsGroup');
                                const eWalletGroup = document.getElementById('eWalletGroup');
                                const countryInput = document.getElementById('countryInputWrapper');
                                const swiftInput = document.getElementById('swiftInputWrapper');

                                bankGroup.style.display = 'none';
                                eWalletGroup.style.display = 'none';

                                if (method === 'e_wallet') {
                                    eWalletGroup.style.display = 'block';
                                } else if (method === 'international_bank') {
                                    bankGroup.style.display = 'block';
                                    countryInput.style.display = 'block';
                                    swiftInput.style.display = 'block';
                                } else {
                                    // Local bank
                                    bankGroup.style.display = 'block';
                                    countryInput.style.display = 'none';
                                    swiftInput.style.display = 'none';
                                }
                            }
                            
                            // Run on page load
                            document.addEventListener('DOMContentLoaded', togglePayoutFields);
                        </script>
                    </div>
                </div>
                <?php endif; ?>

            </div>

            <div class="save-btn-container">
                <button type="submit" class="save-btn">
                    <?= te('Save changes') ?> <i class="fa-solid fa-arrow-right"></i>
                </button>
            </div>
        </form>
    <?php endif; ?>

    <?php if ($isOwn && setting('consent_mode', 'eu') !== 'off'): ?>
        <!-- Ads and analytics cookies: the answer this user gave (the banner), to change it -->
        <?php $tracking = consent_answer() ?? ((string) ($user['tracking_ok'] ?? '') === '1' ? 'yes' : ((string) ($user['tracking_ok'] ?? '') === '0' ? 'no' : null)); ?>
        <div class="settings-card" id="cookies" style="margin-top: 32px; position: relative; z-index: 1;">
            <div class="sc-header">
                <div class="sc-icon"><i class="fa-solid fa-cookie-bite"></i></div>
                <h3 class="sc-title"><?= te('Ads and analytics cookies') ?></h3>
            </div>
            <div class="sc-body" style="display:flex; align-items:center; justify-content:space-between; gap:12px; flex-wrap:wrap;">
                <p style="font-size: 13px; color: var(--text-2); margin: 0;">
                    <?php if (!consent_required()): ?>
                        <?= te('Used to see what brings people here.') ?>
                    <?php elseif ($tracking === 'yes'): ?>
                        <?= te('You allowed them, to help us see what brings people here.') ?>
                    <?php elseif ($tracking === 'no'): ?>
                        <?= te('You declined them. Nothing tracks you for ads or analytics.') ?>
                    <?php else: ?>
                        <?= te('You haven\'t chosen yet, so they\'re off.') ?>
                    <?php endif; ?>
                </p>
                <?php if (consent_required()): ?>
                    <form method="POST" action="<?= url('consent') ?>" style="margin:0">
                        <?php csrf_field(); ?>
                        <input type="hidden" name="back" value="<?= htmlspecialchars((string) parse_url(url('user/' . hash_id($user['id'])), PHP_URL_PATH)) ?>#cookies">
                        <?php if ($tracking === 'yes'): ?>
                            <button type="submit" name="answer" value="no" class="btn btn-ghost" style="font-size:13px;"><?= te('Turn off') ?></button>
                        <?php else: ?>
                            <button type="submit" name="answer" value="yes" class="btn btn-ghost" style="font-size:13px;"><?= te('Allow') ?></button>
                        <?php endif; ?>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>

    <?php if ($isOwn): $newsOn = (int) ($user['email_news'] ?? 1) === 1; ?>
        <!-- News by email: the broadcasts the site sends (Admin > Broadcast). Account emails always come. -->
        <div class="settings-card" id="emails" style="margin-top: 32px; position: relative; z-index: 1;">
            <div class="sc-header">
                <div class="sc-icon"><i class="fa-solid fa-envelope"></i></div>
                <h3 class="sc-title"><?= te('News by email') ?></h3>
            </div>
            <div class="sc-body" style="display:flex; align-items:center; justify-content:space-between; gap:12px; flex-wrap:wrap;">
                <p style="font-size: 13px; color: var(--text-2); margin: 0; flex: 1 1 260px;">
                    <?= $newsOn ? te('You get our news and offers by email.') : te("You don't get our news by email.") ?>
                    <?= te('Emails about your account, like receipts and password resets, still come.') ?>
                </p>
                <form method="POST" action="<?= url('user/email-news') ?>" style="margin:0">
                    <?php csrf_field(); ?>
                    <input type="hidden" name="email_news" value="<?= $newsOn ? '0' : '1' ?>">
                    <button type="submit" class="btn btn-ghost" style="font-size:13px;"><?= $newsOn ? te('Turn off') : te('Turn on') ?></button>
                </form>
            </div>
        </div>
    <?php endif; ?>

    <?php if ($isOwn && (!empty($socialProviders) || !empty($identities))): ?>
        <!-- Connected accounts: sign in with an outside account (Admin > Settings > Social & SSO sign-in) -->
        <div class="settings-card" id="connected-accounts" style="margin-top: 32px; position: relative; z-index: 1;">
            <div class="sc-header">
                <div class="sc-icon"><i class="fa-solid fa-link"></i></div>
                <h3 class="sc-title"><?= te('Connected accounts') ?></h3>
            </div>
            <div class="sc-body">
                <p style="font-size: 13px; color: var(--text-2); margin: 0 0 8px;"><?= te('Sign in with one of these instead of your password.') ?></p>
                <?php
                $rows = $socialProviders;
                foreach ($identities as $prov => $ident) {
                    if (!isset($rows[$prov])) {
                        $rows[$prov] = SocialAuthService::label($prov);
                    }
                }
                ?>
                <?php foreach ($rows as $prov => $provLabel): $ident = $identities[$prov] ?? null; ?>
                    <div style="display:flex; align-items:center; justify-content:space-between; gap:12px; padding:14px 0; border-top:1px solid var(--border); flex-wrap:wrap;">
                        <div style="min-width:0;">
                            <div style="font-weight:700; color:var(--text);"><?= htmlspecialchars($provLabel) ?></div>
                            <div style="font-size:12px; color:var(--text-2); overflow-wrap:anywhere;">
                                <?php if ($ident): ?>
                                    <?= !empty($ident['email']) ? te('Connected as {email}', ['email' => $ident['email']]) : te('Connected') ?>
                                <?php else: ?>
                                    <?= te('Not connected') ?>
                                <?php endif; ?>
                            </div>
                        </div>
                        <?php if ($ident): ?>
                            <form method="POST" action="<?= url('auth/' . $prov . '/unlink') ?>" style="margin:0"
                                data-confirm="<?= te('Disconnect {provider}?', ['provider' => $provLabel]) ?>" onsubmit="return confirm(this.dataset.confirm);">
                                <?php csrf_field(); ?>
                                <button type="submit" class="btn btn-ghost" style="font-size:13px;"><?= te('Disconnect') ?></button>
                            </form>
                        <?php elseif (isset($socialProviders[$prov])): ?>
                            <form method="POST" action="<?= url('auth/' . $prov . '/link') ?>" style="margin:0">
                                <?php csrf_field(); ?>
                                <button type="submit" class="btn btn-primary" style="font-size:13px;"><?= te('Connect') ?></button>
                            </form>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>

    <?php if ($isOwn && $twofa): ?>
        <!-- Two-step sign-in: a code from an authenticator app after the password (TwoStepController) -->
        <div class="settings-card" id="two-step" style="margin-top: 32px; position: relative; z-index: 1;">
            <div class="sc-header">
                <div class="sc-icon"><i class="fa-solid fa-mobile-screen"></i></div>
                <h3 class="sc-title"><?= te('Two-step sign-in') ?></h3>
                <span class="badge <?= $twofa['enabled'] ? 'badge-green' : 'badge-gray' ?>" style="margin-left: auto;"><?= $twofa['enabled'] ? te('On') : te('Off') ?></span>
            </div>
            <div class="sc-body">
                <?php if (!empty($twofa['message'])): ?>
                    <div class="profile-alert profile-alert-<?= $twofa['message'][0] === 'success' ? 'success' : 'error' ?>" role="<?= $twofa['message'][0] === 'success' ? 'status' : 'alert' ?>" style="margin: 0 0 16px;">
                        <i class="fa-solid <?= $twofa['message'][0] === 'success' ? 'fa-circle-check' : 'fa-circle-exclamation' ?>" style="font-size: 18px;"></i>
                        <div><?= htmlspecialchars($twofa['message'][1]) ?></div>
                    </div>
                <?php endif; ?>

                <?php if (!empty($twofa['codes'])): ?>
                    <div style="border: 1px solid var(--border); background: var(--surface-2); border-radius: 12px; padding: 16px; margin-bottom: 18px;">
                        <div style="font-weight: 700; color: var(--text); margin-bottom: 4px;"><?= te('Your recovery codes') ?></div>
                        <p style="font-size: 13px; color: var(--text-2); margin: 0 0 12px;"><?= te('If you lose your phone, each of these signs you in once. Save them somewhere safe, like a password manager. They won\'t be shown again.') ?></p>
                        <ol id="recovery-codes" style="display: grid; grid-template-columns: repeat(auto-fill, minmax(120px, 1fr)); gap: 6px 16px; margin: 0 0 14px; padding-left: 22px; font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size: 14px; color: var(--text);">
                            <?php foreach ($twofa['codes'] as $c): ?><li><?= htmlspecialchars($c) ?></li><?php endforeach; ?>
                        </ol>
                        <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                            <button type="button" class="btn btn-primary" style="font-size: 13px;" onclick="lxCodes('copy', this)"><i class="fa-solid fa-copy" aria-hidden="true"></i> <?= te('Copy') ?></button>
                            <button type="button" class="btn btn-ghost" style="font-size: 13px;" onclick="lxCodes('download', this)"><i class="fa-solid fa-download" aria-hidden="true"></i> <?= te('Download') ?></button>
                        </div>
                        <script>
                            function lxCodes(how, btn) {
                                var codes = Array.from(document.querySelectorAll('#recovery-codes li')).map(function (li) { return li.textContent; });
                                var text = <?= json_encode(t('{app} recovery codes for {email}', ['app' => (string) setting('app_name', 'LaunchX'), 'email' => $user['email']]), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?> + '\n\n' + codes.join('\n') + '\n';
                                if (how === 'copy') {
                                    navigator.clipboard.writeText(text).then(function () { btn.lastChild.textContent = ' ' + <?= json_encode(t('Copied'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?>; });
                                    return;
                                }
                                var a = document.createElement('a');
                                a.href = URL.createObjectURL(new Blob([text], { type: 'text/plain' }));
                                a.download = 'recovery-codes.txt';
                                a.click();
                                URL.revokeObjectURL(a.href);
                            }
                        </script>
                    </div>
                <?php endif; ?>

                <?php if ($twofa['enabled']): ?>
                    <p style="font-size: 13px; color: var(--text-2); margin: 0 0 14px;">
                        <?= te('On since {date}. After your password, you also enter a code from your authenticator app.', ['date' => local_date($twofa['since'], 'M j, Y')]) ?>
                        <?= strtr(htmlspecialchars(tn('You have {n} recovery code left.', 'You have {n} recovery codes left.', $twofa['left'], ['n' => '{n}'])), ['{n}' => '<strong style="color: var(--text);">' . (int) $twofa['left'] . '</strong>']) ?>
                    </p>
                    <form method="POST" action="<?= url('user/two-step/recovery-codes') ?>" style="display: flex; gap: 10px; align-items: flex-end; flex-wrap: wrap; padding-top: 14px; border-top: 1px solid var(--border);">
                        <?php csrf_field(); ?>
                        <div style="flex: 1 1 180px;">
                            <label class="form-label" for="twofa-manage-code"><?= te('Code from your app') ?></label>
                            <input type="text" id="twofa-manage-code" name="code" class="form-input" autocomplete="one-time-code" maxlength="20" required placeholder="123456">
                        </div>
                        <button type="submit" class="btn btn-ghost" style="font-size: 13px;"><?= te('New recovery codes') ?></button>
                        <?php if (!$twofa['required']): ?>
                            <button type="submit" class="btn btn-ghost" style="font-size: 13px;" formaction="<?= url('user/two-step/disable') ?>"
                                onclick="return confirm(<?= js(t('Turn off two-step sign-in? Your password alone will sign you in.')) ?>);"><?= te('Turn off') ?></button>
                        <?php endif; ?>
                    </form>
                    <?php if ($twofa['required']): ?>
                        <p style="font-size: 12px; color: var(--text-2); margin: 10px 0 0;"><?= te('This site asks admins to keep it on.') ?></p>
                    <?php else: ?>
                        <p style="font-size: 12px; color: var(--text-2); margin: 10px 0 0;"><?= te('To turn it off you can also use a recovery code.') ?></p>
                    <?php endif; ?>

                <?php elseif (!empty($twofa['secret'])): ?>
                    <ol style="margin: 0; padding-left: 20px; font-size: 13px; color: var(--text-2); display: grid; gap: 14px;">
                        <li>
                            <div style="color: var(--text); font-weight: 600; margin-bottom: 8px;"><?= te('Scan this with an authenticator app') ?></div>
                            <div style="display: flex; gap: 18px; flex-wrap: wrap; align-items: center;">
                                <div style="background: #fff; padding: 8px; border-radius: 10px; border: 1px solid var(--border); line-height: 0;"><?= $twofa['qr'] ?></div>
                                <div style="flex: 1 1 200px; min-width: 0;">
                                    <?= te('Any app that makes 6-digit codes works, such as the one in your password manager.') ?>
                                    <div style="margin-top: 10px;"><?= te('Can\'t scan it? Enter this key in the app:') ?></div>
                                    <code style="display: inline-block; margin-top: 6px; font-size: 14px; letter-spacing: 1px; overflow-wrap: anywhere; color: var(--text); background: var(--surface-2); border: 1px solid var(--border); border-radius: 8px; padding: 6px 10px;"><?= htmlspecialchars(trim(chunk_split($twofa['secret'], 4, ' '))) ?></code>
                                </div>
                            </div>
                        </li>
                        <li>
                            <div style="color: var(--text); font-weight: 600; margin-bottom: 8px;"><?= te('Enter the code it shows') ?></div>
                            <form method="POST" action="<?= url('user/two-step/confirm') ?>" style="display: flex; gap: 10px; align-items: flex-end; flex-wrap: wrap;">
                                <?php csrf_field(); ?>
                                <div style="flex: 0 1 180px;">
                                    <label class="form-label" for="twofa-confirm-code"><?= te('6-digit code') ?></label>
                                    <input type="text" id="twofa-confirm-code" name="code" class="form-input" inputmode="numeric" autocomplete="one-time-code" maxlength="7" pattern="[0-9 ]{6,7}" required placeholder="123456">
                                </div>
                                <button type="submit" class="btn btn-primary" style="font-size: 13px;"><?= te('Turn on') ?></button>
                                <button type="submit" class="btn btn-ghost" style="font-size: 13px;" formaction="<?= url('user/two-step/cancel-setup') ?>" formnovalidate><?= te('Cancel') ?></button>
                            </form>
                        </li>
                    </ol>

                <?php else: ?>
                    <p style="font-size: 13px; color: var(--text-2); margin: 0 0 14px;">
                        <?= te('Add a second step to signing in: a code from an app on your phone. Then a stolen password alone can\'t open your account.') ?>
                    </p>
                    <form method="POST" action="<?= url('user/two-step/start') ?>" style="margin: 0;">
                        <?php csrf_field(); ?>
                        <button type="submit" class="btn btn-primary" style="font-size: 13px;"><i class="fa-solid fa-shield-halved" aria-hidden="true"></i> <?= te('Set up two-step sign-in') ?></button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>

    <?php if ($isOwn && $passkeys): $pkList = $passkeys['list']; ?>
        <!-- Passkeys: sign in with a face, fingerprint or the device's PIN instead of the password (PasskeyController, assets/passkeys.js) -->
        <style>
            .pk-row { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 10px 16px; padding: 14px 0; border-top: 1px solid var(--border); }
            .pk-main { flex: 1 1 220px; min-width: 0; }
            .pk-name { font-weight: 700; color: var(--text); overflow-wrap: anywhere; }
            .pk-meta { display: flex; flex-wrap: wrap; gap: 4px 14px; margin-top: 4px; font-size: 12px; color: var(--text-2); }
            .pk-meta i { color: var(--accent-ink); }
            .pk-actions { display: flex; gap: 8px; flex-wrap: wrap; }
            .pk-rename { flex-basis: 100%; display: flex; gap: 10px; flex-wrap: wrap; align-items: center; margin: 0; }
            .pk-rename .form-input { flex: 1 1 200px; min-width: 0; margin: 0; }
            .pk-add { padding-top: 16px; border-top: 1px solid var(--border); }
            .pk-password { max-width: 360px; margin-bottom: 12px; }
            .pk-note { font-size: 12px; color: var(--text-2); margin: 12px 0 0; }
            #passkeys [hidden] { display: none !important; }
        </style>
        <div class="settings-card" id="passkeys" style="margin-top: 32px; position: relative; z-index: 1;">
            <div class="sc-header">
                <div class="sc-icon"><i class="fa-solid fa-fingerprint"></i></div>
                <h3 class="sc-title"><?= te('Passkeys') ?></h3>
                <span class="badge <?= $pkList ? 'badge-green' : 'badge-gray' ?>" style="margin-left: auto;"><?= $pkList ? htmlspecialchars(tn('{n} passkey', '{n} passkeys', count($pkList))) : te('None yet') ?></span>
            </div>
            <div class="sc-body">
                <?php if (!empty($passkeys['message'])): ?>
                    <div class="profile-alert profile-alert-<?= $passkeys['message'][0] === 'success' ? 'success' : 'error' ?>" role="<?= $passkeys['message'][0] === 'success' ? 'status' : 'alert' ?>" style="margin: 0 0 16px;">
                        <i class="fa-solid <?= $passkeys['message'][0] === 'success' ? 'fa-circle-check' : 'fa-circle-exclamation' ?>" style="font-size: 18px;"></i>
                        <div><?= htmlspecialchars($passkeys['message'][1]) ?></div>
                    </div>
                <?php endif; ?>
                <p style="font-size: 13px; color: var(--text-2); margin: 0 0 14px;">
                    <?= te("Sign in with your face, fingerprint or device PIN instead of your password. There's nothing to remember or type, and nothing a fake site can steal.") ?>
                </p>

                <?php foreach ($pkList as $pk): $pkId = (int) $pk['id']; ?>
                    <div class="pk-row">
                        <div class="pk-main">
                            <div class="pk-name"><?= htmlspecialchars($pk['name']) ?></div>
                            <div class="pk-meta">
                                <span><i class="fa-solid <?= $pk['backed_up'] ? 'fa-cloud' : 'fa-mobile-screen' ?>" aria-hidden="true"></i> <?= $pk['backed_up'] ? te('Synced across your devices') : te('Kept on one device') ?></span>
                                <span><?= te('Added {date}', ['date' => local_date($pk['created_at'], 'M j, Y')]) ?></span>
                                <span><?= $pk['last_used_at'] ? te('Last used {date}', ['date' => local_date($pk['last_used_at'], 'M j, Y')]) : te('Not used yet') ?></span>
                            </div>
                        </div>
                        <div class="pk-actions">
                            <button type="button" class="btn btn-ghost" style="font-size: 13px;" data-rename="pk-rename-<?= $pkId ?>" aria-expanded="false" aria-controls="pk-rename-<?= $pkId ?>"><?= te('Rename') ?></button>
                            <form method="POST" action="<?= url('user/passkeys/' . $pkId . '/delete') ?>" style="margin: 0;"
                                data-confirm="<?= te('Remove the passkey "{name}"? It stops working at once, and your other signed-in devices are signed out.', ['name' => $pk['name']]) ?>" onsubmit="return confirm(this.dataset.confirm);">
                                <?php csrf_field(); ?>
                                <button type="submit" class="btn btn-ghost" style="font-size: 13px;"><?= te('Remove') ?></button>
                            </form>
                        </div>
                        <form method="POST" id="pk-rename-<?= $pkId ?>" class="pk-rename" action="<?= url('user/passkeys/' . $pkId . '/rename') ?>" hidden>
                            <?php csrf_field(); ?>
                            <label class="sr-only" for="pk-name-<?= $pkId ?>"><?= te('New name for this passkey') ?></label>
                            <input type="text" id="pk-name-<?= $pkId ?>" name="name" class="form-input" maxlength="100" required value="<?= htmlspecialchars($pk['name']) ?>">
                            <button type="submit" class="btn btn-primary" style="font-size: 13px;"><?= te('Save') ?></button>
                        </form>
                    </div>
                <?php endforeach; ?>

                <?php if ($passkeys['viewingAs']): ?>
                    <p class="pk-note" style="padding-top: 14px; border-top: 1px solid var(--border);"><?= te("You're viewing the site as this member. Only they can add a passkey.") ?></p>
                <?php else: ?>
                    <div class="pk-add" id="pk-add"
                        data-options="<?= htmlspecialchars(url('user/passkeys/options')) ?>"
                        data-add-url="<?= htmlspecialchars(url('user/passkeys')) ?>"
                        data-csrf="<?= htmlspecialchars(csrf()) ?>"
                        data-msgs="<?= js([
                            'failed' => t("The passkey couldn't be added. Please try again."),
                            'cancelled' => t("No passkey was made. Try again when you're ready."),
                            'unsupported' => t("This browser can't make passkeys. Try an up-to-date Chrome, Safari, Edge or Firefox."),
                            'already' => t('This device already has a passkey for your account.'),
                        ]) ?>">
                        <?php if ($passkeys['askPassword']): ?>
                            <div id="pk-password-box" class="pk-password" hidden>
                                <label class="form-label" for="pk-password"><?= te('Your password') ?></label>
                                <input type="password" id="pk-password" class="form-input" autocomplete="current-password" aria-describedby="pk-password-hint">
                                <div id="pk-password-hint" class="pk-note" style="margin-top: 6px;"><?= te("To add a passkey, confirm it's you first.") ?></div>
                            </div>
                        <?php endif; ?>
                        <button type="button" class="btn btn-primary" style="font-size: 13px;" data-add><i class="fa-solid fa-fingerprint" aria-hidden="true"></i> <?= $pkList ? te('Add another passkey') : te('Add a passkey') ?></button>
                    </div>
                    <div id="pk-add-error" class="profile-alert profile-alert-error" data-class="profile-alert profile-alert-error" role="alert" hidden style="margin: 14px 0 0;">
                        <i class="fa-solid fa-circle-exclamation" style="font-size: 18px;" aria-hidden="true"></i>
                        <div data-text></div>
                    </div>
                <?php endif; ?>
                <p class="pk-note">
                    <?= $passkeys['twofa']
                        ? te("A passkey counts as both steps of two-step sign-in, so it doesn't ask for a code.")
                        : te('Your password still works too. Add a passkey on each device you use, or keep one in a password manager that syncs.') ?>
                </p>
            </div>
        </div>
        <script src="<?= htmlspecialchars(url('assets/passkeys.js')) ?>?v=<?= (int) @filemtime(ROOT_PATH . '/public/assets/passkeys.js') ?>" defer></script>
    <?php endif; ?>

    <?php if ($isOwn && setting('api_enabled', '0') === '1'): ?>
        <!-- API keys: for apps of the user's own to use the API (docs/API.md) -->
        <div class="settings-card" id="api-keys" style="margin-top: 32px; position: relative; z-index: 1;">
            <div class="sc-header">
                <div class="sc-icon"><i class="fa-solid fa-key"></i></div>
                <h3 class="sc-title"><?= te('API keys') ?></h3>
            </div>
            <div class="sc-body">
                <p style="font-size: 13px; color: var(--text-2); margin: 0 0 14px;">
                    <?= th('Let your own apps and scripts use your account through the API, at {url}.', ['url' => '<code style="overflow-wrap: anywhere;">' . htmlspecialchars(rtrim(url('api/v1'), '/')) . '</code>']) ?>
                    <?= te('Treat a key like a password.') ?>
                </p>
                <?php if (!empty($newApiKey)): ?>
                    <div role="status" style="border: 1px solid var(--success); background: var(--success-soft); border-radius: 10px; padding: 14px; margin-bottom: 16px;">
                        <div style="font-weight: 700; color: var(--text); margin-bottom: 8px;"><?= te('Your new key. Copy it now: it won\'t be shown again.') ?></div>
                        <div style="display: flex; gap: 8px; align-items: center; flex-wrap: wrap;">
                            <code id="new-api-key" style="flex: 1; min-width: 0; overflow-wrap: anywhere; font-size: 13px; background: var(--surface); border: 1px solid var(--border); border-radius: 8px; padding: 8px 10px; color: var(--text);"><?= htmlspecialchars($newApiKey) ?></code>
                            <button type="button" class="btn btn-primary" style="font-size: 13px;"
                                onclick="navigator.clipboard.writeText(document.getElementById('new-api-key').textContent); this.textContent = <?= js(t('Copied')) ?>;"><?= te('Copy') ?></button>
                        </div>
                    </div>
                <?php endif; ?>
                <?php foreach ($apiKeys as $k): ?>
                    <div style="display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 12px 0; border-top: 1px solid var(--border); flex-wrap: wrap;">
                        <div style="min-width: 0;">
                            <div style="font-weight: 700; color: var(--text);"><?= htmlspecialchars($k['name']) ?>
                                <span class="badge <?= $k['scope'] === 'admin' ? 'badge-accent' : 'badge-gray' ?>" style="margin-left: 6px;"><?= htmlspecialchars($k['scope']) ?></span></div>
                            <div style="font-size: 12px; color: var(--text-2);">
                                <code><?= htmlspecialchars($k['prefix']) ?>…</code> ·
                                <?= $k['last_used_at'] ? te('Last used {date}', ['date' => local_date($k['last_used_at'], 'M j, Y')]) : te('Never used') ?>
                                <?= $k['expires_at'] ? ' · ' . te('Expires {date}', ['date' => local_date($k['expires_at'], 'M j, Y')]) : '' ?>
                            </div>
                        </div>
                        <form method="POST" action="<?= url('user/api-keys/' . (int) $k['id'] . '/revoke') ?>" style="margin: 0;"
                            onsubmit="return confirm(<?= js(t('Revoke this key? Apps using it stop working.')) ?>);">
                            <?php csrf_field(); ?>
                            <button type="submit" class="btn btn-ghost" style="font-size: 13px;"><?= te('Revoke') ?></button>
                        </form>
                    </div>
                <?php endforeach; ?>
                <form method="POST" action="<?= url('user/api-keys') ?>" style="display: flex; gap: 10px; align-items: flex-end; flex-wrap: wrap; padding-top: 14px; border-top: 1px solid var(--border);">
                    <?php csrf_field(); ?>
                    <div style="flex: 2 1 180px;">
                        <label class="form-label" for="key-name"><?= te('Name') ?></label>
                        <input type="text" id="key-name" name="name" class="form-input" maxlength="80" required placeholder="<?= te('e.g. My reporting script') ?>">
                    </div>
                    <div style="flex: 1 1 150px;">
                        <label class="form-label" for="key-scope"><?= te('It may') ?></label>
                        <select id="key-scope" name="scope" class="form-input">
                            <option value="read"><?= te('Read my data') ?></option>
                            <option value="write"><?= te('Read and change my data') ?></option>
                            <?php if (($user['role'] ?? '') === 'Admin'): ?><option value="admin"><?= te('Manage everything (admin)') ?></option><?php endif; ?>
                        </select>
                    </div>
                    <div style="flex: 1 1 120px;">
                        <label class="form-label" for="key-expires"><?= te('Expires') ?></label>
                        <select id="key-expires" name="expires" class="form-input">
                            <option value="90"><?= te('In {n} days', ['n' => 90]) ?></option>
                            <option value="30"><?= te('In {n} days', ['n' => 30]) ?></option>
                            <option value="365"><?= te('In a year') ?></option>
                            <option value="never"><?= te('Never') ?></option>
                        </select>
                    </div>
                    <button type="submit" class="btn btn-primary" style="font-size: 13px;"><i class="fa-solid fa-plus" aria-hidden="true"></i> <?= te('New key') ?></button>
                </form>
            </div>
        </div>
    <?php endif; ?>

    <?php if ($isOwn && $dataCard): ?>
        <!-- Your data: download all of it, or delete the account (AccountController) -->
        <div class="settings-card" id="your-data" style="margin-top: 32px; position: relative; z-index: 1;">
            <div class="sc-header">
                <div class="sc-icon"><i class="fa-solid fa-database"></i></div>
                <h3 class="sc-title"><?= te('Your data') ?></h3>
            </div>
            <div class="sc-body">
                <?php $dm = $dataCard['message']; ?>
                <?php if ($dm): ?>
                    <div class="profile-alert profile-alert-<?= $dm[0] === 'success' ? 'success' : 'error' ?>" role="<?= $dm[0] === 'success' ? 'status' : 'alert' ?>" style="margin: 0 0 16px;">
                        <i class="fa-solid <?= $dm[0] === 'success' ? 'fa-circle-check' : 'fa-circle-exclamation' ?>" style="font-size: 18px;"></i>
                        <div><?= htmlspecialchars($dm[1]) ?></div>
                    </div>
                <?php endif; ?>
                <p style="font-size: 13px; color: var(--text-2); margin: 0 0 14px;">
                    <?= te('Get a copy of everything this site keeps about you: your account, payments, orders, support tickets and more, in one JSON file.') ?>
                </p>
                <form method="POST" action="<?= url('user/data/download') ?>" style="margin: 0;">
                    <?php csrf_field(); ?>
                    <button type="submit" class="btn btn-ghost" style="font-size: 13px; border: 1px solid var(--input-border);"><i class="fa-solid fa-download" aria-hidden="true"></i> <?= te('Download your data') ?></button>
                </form>

                <details style="margin-top: 20px; padding-top: 16px; border-top: 1px solid var(--border);"<?= $dm && $dm[0] === 'error' ? ' open' : '' ?>>
                    <summary style="cursor: pointer; font-weight: 700; color: var(--error); min-height: 32px; display: list-item;"><?= te('Delete your account') ?></summary>
                    <?php if ($dataCard['viewingAs']): ?>
                        <p style="font-size: 13px; color: var(--text-2); margin: 10px 0 0;"><?= te('You\'re viewing the site as this member, so this isn\'t available here. Admins delete members from Admin › Users.') ?></p>
                    <?php elseif ($dataCard['onlyAdmin']): ?>
                        <p style="font-size: 13px; color: var(--text-2); margin: 10px 0 0;"><?= te('You\'re the only admin. Make someone else an admin first, so the site still has one.') ?></p>
                    <?php else: ?>
                        <p style="font-size: 13px; color: var(--text-2); margin: 10px 0 14px;">
                            <?= te('This deletes your account, your profile, support tickets, connected sign-ins and API keys, and signs you out everywhere. It can\'t be undone.') ?>
                            <?php if (!empty($user['expires_at']) && strtotime($user['expires_at']) > time()): ?>
                                <?= te('Your plan ends with it, and its time left isn\'t refunded.') ?>
                            <?php endif; ?>
                            <?= te('Store orders you paid for are kept, without your account, as the shop\'s records.') ?>
                        </p>
                        <form method="POST" action="<?= url('user/delete') ?>" style="display: grid; gap: 12px; max-width: 420px;"
                            onsubmit="return confirm(<?= js(t('Delete your account for good?')) ?>);">
                            <?php csrf_field(); ?>
                            <div>
                                <label class="form-label" for="del-email"><?= te('Type your email address to confirm') ?></label>
                                <div id="del-email-is" style="font-size: 13px; color: var(--text); margin: -2px 0 6px; overflow-wrap: anywhere;"><?= htmlspecialchars($user['email']) ?></div>
                                <input type="email" id="del-email" aria-describedby="del-email-is" name="confirm_email" class="form-input" autocomplete="off" required>
                            </div>
                            <?php if ($hasPassword): ?>
                                <div>
                                    <label class="form-label" for="del-password"><?= te('Your password') ?></label>
                                    <input type="password" id="del-password" name="password" class="form-input" autocomplete="current-password" required>
                                </div>
                            <?php endif; ?>
                            <?php if (!empty($twofa['enabled'])): ?>
                                <div>
                                    <label class="form-label" for="del-code"><?= te('Code from your app, or a recovery code') ?></label>
                                    <input type="text" id="del-code" name="code" class="form-input" autocomplete="one-time-code" maxlength="20" required>
                                </div>
                            <?php endif; ?>
                            <div>
                                <button type="submit" class="btn btn-danger" style="font-size: 13px;"><i class="fa-solid fa-trash-can" aria-hidden="true"></i> <?= te('Delete my account') ?></button>
                            </div>
                        </form>
                    <?php endif; ?>
                </details>
            </div>
        </div>
    <?php endif; ?>
</div>

<?php $content = ob_get_clean(); ?>
<?php require __DIR__ . '/../layout.php'; ?>