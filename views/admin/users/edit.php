<?php ob_start(); ?>
<div class="page" style="max-width: 800px;">
    <div class="page-header" style="display: flex; justify-content: space-between; align-items: center;">
        <div>
            <h1 class="page-title">Edit user</h1>
            <div class="page-desc">Modify profile and account settings for <strong>
                    <?= htmlspecialchars($user['name']) ?>
                </strong></div>
        </div>
        <a href="<?= url('admin/users') ?>" class="btn btn-ghost">
            <i class="fas fa-arrow-left" style="margin-right: 8px;" aria-hidden="true"></i> Back to users
        </a>
    </div>

    <?php if (isset($success)): ?>
        <div class="alert alert-success">
            <?= htmlspecialchars($success) ?>
        </div>
    <?php endif; ?>
    <?php if (isset($error)): ?>
        <div class="alert alert-accent">
            <?= htmlspecialchars($error) ?>
        </div>
    <?php endif; ?>

    <form id="removePlanForm" method="POST" action="<?= url('admin/users/remove-plan/' . $user['id']) ?>" style="display:none;">
        <?php csrf_field(); ?>
    </form>

    <style>@media (max-width: 760px) { .ue-grid { grid-template-columns: 1fr !important; } }</style>
    <form method="POST" action="<?= url('admin/users/edit/' . $user['id']) ?>">
        <?php csrf_field(); ?>

        <div class="card" style="margin-bottom: 24px;">
            <div class="card-header">
                <h3 class="card-title">Account</h3>
            </div>
            <div class="card-body">
                <div class="ue-grid" style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px;">
                    <div class="form-group">
                        <label for="eu-name" class="form-label">Full name</label>
                        <input id="eu-name" type="text" name="name" class="form-input" value="<?= htmlspecialchars($user['name']) ?>"
                            required>
                    </div>
                    <div class="form-group">
                        <label for="eu-email" class="form-label">Email address</label>
                        <input id="eu-email" type="email" name="email" class="form-input"
                            value="<?= htmlspecialchars($user['email']) ?>" required>
                    </div>
                </div>

                <div class="ue-grid" style="display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 20px; margin-top: 20px;">
                    <div class="form-group">
                        <label for="eu-phone" class="form-label">Phone number (optional)</label>
                        <input id="eu-phone" type="tel" name="phone" class="form-input"
                            value="<?= htmlspecialchars($user['phone'] ?? '') ?>" placeholder="+1 555 010 0100">
                    </div>
                    <div class="form-group">
                        <label for="eu-role" class="form-label">Role</label>
                        <select id="eu-role" name="role" class="form-input">
                            <option value="User" <?= $user['role'] === 'User' ? 'selected' : '' ?>>User</option>
                            <option value="Admin" <?= $user['role'] === 'Admin' ? 'selected' : '' ?>>Admin</option>
                        </select>
                    </div>
                    <?php if (setting('extension_enabled', '1') === '1'): ?>
                    <div class="form-group">
                        <label for="eu-extension" class="form-label">Extension (lifetime access)</label>
                        <select id="eu-extension" name="extension" class="form-input">
                            <option value="0" <?= (int)($user['extension'] ?? 0) === 0 ? 'selected' : '' ?>>Off</option>
                            <option value="1" <?= (int)($user['extension'] ?? 0) === 1 ? 'selected' : '' ?>>On</option>
                        </select>
                    </div>
                    <?php else: ?>
                        <!-- Extension feature disabled (extension_enabled = 0): field hidden, current value preserved so saving won't revoke access -->
                        <input type="hidden" name="extension" value="<?= (int)($user['extension'] ?? 0) ?>">
                    <?php endif; ?>
                </div>

                <div style="display: grid; grid-template-columns: 1fr; gap: 20px; margin-top: 20px;">
                    <div class="form-group">
                        <label for="eu-password" class="form-label">New password</label>
                        <input id="eu-password" type="password" name="password" class="form-input"
                            placeholder="Leave empty to keep the current one" autocomplete="new-password">
                        <small style="color: var(--text-3); font-size: 11px;">At least 8 characters.</small>
                    </div>
                </div>

                <?php if (setting('billing_enabled', '1') === '1'): ?>
                <div class="ue-grid" style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-top: 20px; background: var(--surface-2); padding: 16px; border-radius: 12px; border: 1px solid var(--border);">
                    <div class="form-group" style="margin-bottom: 0;">
                        <label for="eu-plan-id" class="form-label">Plan</label>
                        <div style="position: relative;">
                            <?php
                                $currentExpiryMs = 0;
                                if (!empty($user['expires_at']) && strtotime($user['expires_at']) > time()) {
                                    $currentExpiryMs = strtotime($user['expires_at']) * 1000;
                                }
                            ?>
                            <select id="eu-plan-id" name="plan_id" class="form-input" style="appearance: none; padding-right: 36px;" onchange="
                                let selOpt = this.options[this.selectedIndex];
                                let days = selOpt.getAttribute('data-days');
                                if(days) {
                                    document.getElementById('daysInput').value = days;
                                    updateExpiryFromDays();
                                }
                            ">
                                <option value="">No plan</option>
                                <?php if(!empty($plans)): foreach($plans as $plan): ?>
                                    <option value="<?= $plan['id'] ?>" data-days="<?= $plan['duration_days'] ?>" <?= ($user['plan_id'] ?? '') == $plan['id'] ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($plan['name']) ?> (<?= (int) $plan['duration_days'] ?> days)
                                    </option>
                                <?php endforeach; endif; ?>
                            </select>
                            <i class="fas fa-chevron-down" style="position: absolute; right: 14px; top: 12px; color: var(--text-3); pointer-events: none; font-size: 12px;"></i>
                        </div>
                        <small style="color: var(--text-3); font-size: 11px; margin-top: 6px; display: block;">Picking a plan sets the days left to its length.</small>
                    </div>

                    <div class="form-group" style="margin-bottom: 0;">
                        <label for="daysInput" class="form-label">Days left</label>
                        <?php
                            $daysLeft = 0;
                            if (!empty($user['expires_at']) && strtotime($user['expires_at']) > time()) {
                                $daysLeft = ceil((strtotime($user['expires_at']) - time()) / 86400);
                            }
                        ?>
                        <input type="number" id="daysInput" class="form-input" value="<?= $daysLeft ?>" min="0" 
                            oninput="updateExpiryFromDays()">
                        <input type="hidden" name="expires_at" id="expiryInput" value="<?= !empty($user['expires_at']) ? date('Y-m-d H:i:s', strtotime($user['expires_at'])) : '' ?>">
                        <div id="expiryPreview" style="font-size: 11px; color: var(--accent-ink); font-weight: 700; margin-top: 8px; min-height: 16px;"></div>
                        <small style="color: var(--text-3); font-size: 11px; margin-top: 6px; display: block;">Changing this sets the expiry relative to today.</small>
                    </div>
                </div>
                <?php
                // Teams (services/Teams.php): the team this user joined, or runs
                $uTeam = class_exists('Teams', false) ? Teams::access((int) $user['id']) : null;
                $uOwns = class_exists('Teams', false) ? Teams::ofOwner((int) $user['id']) : null;
                ?>
                <?php if ($uTeam || $uOwns): ?>
                    <div style="margin-top: 16px; padding: 12px 14px; border: 1px solid var(--border); border-radius: 10px; background: var(--surface-2); font-size: 13px; color: var(--text);">
                        <i class="fas fa-user-group" aria-hidden="true" style="margin-right: 6px; color: var(--accent-ink);"></i>
                        <?php if ($uTeam): ?>
                            On <a href="<?= url('admin/users/edit/' . $uTeam['owner_id']) ?>" style="color: var(--accent-ink); font-weight: 600;"><?= htmlspecialchars($uTeam['owner']) ?></a>'s team, <?= htmlspecialchars($uTeam['team']) ?>:
                            <?= $uTeam['active'] ? 'has access through it' . ($uTeam['until'] ? ' until ' . local_date($uTeam['until'], 'M j, Y') : '') : ($uTeam['owner_active'] ? 'no seat free' : "the owner's plan has ended") ?>.
                            The days above are this member's own.
                        <?php else: ?>
                            <?php $uCount = Teams::taken((int) $uOwns['id']); $uSeats = Teams::seatsOf($user); ?>
                            Runs <?= htmlspecialchars($uOwns['name']) ?>: <?= $uCount ?> <?= $uCount === 1 ? 'person' : 'people' ?> joined or invited, of <?= max(0, $uSeats - 1) ?> seat<?= $uSeats - 1 === 1 ? '' : 's' ?> on the plan.
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
                <?php if (!empty($user['plan_id']) || (!empty($user['expires_at']) && strtotime($user['expires_at']) > time()) || (int)($user['extension'] ?? 0) === 1): ?>
                <div style="display: flex; justify-content: flex-end; margin-top: 12px;">
                    <button type="button" class="btn btn-ghost" style="color: var(--danger, #e5484d);"
                        onclick="if (confirm('Remove this user\'s plan and all paid access? They become a free user.')) document.getElementById('removePlanForm').submit();">
                        <i class="fas fa-user-minus" style="margin-right: 6px;"></i> Remove plan (set to free)
                    </button>
                </div>
                <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>

        <?php if (setting('billing_enabled', '1') === '1' && setting('affiliate_enabled', '1') === '1'): ?>
        <div class="card" style="margin-bottom: 24px;">
            <div class="card-header">
                <h3 class="card-title">Payout details</h3>
            </div>
            <div class="card-body">
                <div class="form-group">
                    <label for="payoutMethodSelect" class="form-label">Payout method</label>
                    <select name="payout_method" class="form-input" id="payoutMethodSelect" onchange="togglePayoutFields()">
                        <option value="local_bank" <?= ($user['payout_method'] ?? 'local_bank') === 'local_bank' ? 'selected' : '' ?>>Local bank transfer</option>
                        <option value="international_bank" <?= ($user['payout_method'] ?? '') === 'international_bank' ? 'selected' : '' ?>>International bank (SWIFT)</option>
                        <option value="e_wallet" <?= ($user['payout_method'] ?? '') === 'e_wallet' ? 'selected' : '' ?>>E-wallet or crypto</option>
                    </select>
                </div>

                <!-- Consolidated Payout Fields -->
                <div id="bankDetailsGroup">
                    <div class="form-group" id="countryInputWrapper">
                        <label for="eu-bank-country" class="form-label">Bank country</label>
                        <input id="eu-bank-country" type="text" name="bank_country" class="form-input"
                            value="<?= htmlspecialchars($user['bank_country'] ?? '') ?>" placeholder="e.g. USA, UK, Singapore">
                    </div>

                    <div class="ue-grid" style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-top: 20px;">
                        <div class="form-group">
                            <label for="eu-bank-name" class="form-label">Bank name</label>
                            <input id="eu-bank-name" type="text" name="bank_name" class="form-input"
                                value="<?= htmlspecialchars($user['bank_name'] ?? '') ?>" placeholder="e.g. Chase, HSBC, Barclays">
                        </div>
                        <div class="form-group" id="swiftInputWrapper">
                            <label for="eu-bank-swift-code" class="form-label">SWIFT or BIC code</label>
                            <input id="eu-bank-swift-code" type="text" name="bank_swift_code" class="form-input"
                                value="<?= htmlspecialchars($user['bank_swift_code'] ?? '') ?>" placeholder="For international transfers">
                        </div>
                    </div>

                    <div class="ue-grid" style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-top: 20px;">
                        <div class="form-group">
                            <label for="eu-bank-account-number" class="form-label">Account number or IBAN</label>
                            <input id="eu-bank-account-number" type="text" name="bank_account_number" class="form-input"
                                value="<?= htmlspecialchars($user['bank_account_number'] ?? '') ?>">
                        </div>
                        <div class="form-group">
                            <label for="eu-bank-account-holder" class="form-label">Account holder name</label>
                            <input id="eu-bank-account-holder" type="text" name="bank_account_holder" class="form-input"
                                value="<?= htmlspecialchars($user['bank_account_holder'] ?? '') ?>">
                        </div>
                    </div>
                </div>

                <div id="eWalletGroup" style="display: none;">
                    <div class="ue-grid" style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-top: 20px;">
                        <div class="form-group">
                            <label for="eu-paypal-email" class="form-label">PayPal email</label>
                            <input id="eu-paypal-email" type="email" name="paypal_email" class="form-input"
                                value="<?= htmlspecialchars($user['paypal_email'] ?? '') ?>" placeholder="your.email@example.com">
                        </div>
                        <div class="form-group">
                            <label for="eu-wise-email" class="form-label">Wise email</label>
                            <input id="eu-wise-email" type="email" name="wise_email" class="form-input"
                                value="<?= htmlspecialchars($user['wise_email'] ?? '') ?>" placeholder="your.email@example.com">
                        </div>
                    </div>
                    <div class="ue-grid" style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-top: 20px;">
                        <div class="form-group">
                            <label for="eu-crypto-network" class="form-label">Crypto network</label>
                            <input id="eu-crypto-network" type="text" name="crypto_network" class="form-input"
                                value="<?= htmlspecialchars($user['crypto_network'] ?? '') ?>" placeholder="e.g. TRC20, ERC20">
                        </div>
                        <div class="form-group">
                            <label for="eu-crypto-wallet-address" class="form-label">Wallet address</label>
                            <input id="eu-crypto-wallet-address" type="text" name="crypto_wallet_address" class="form-input"
                                value="<?= htmlspecialchars($user['crypto_wallet_address'] ?? '') ?>">
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <script>
            function togglePayoutFields() {
                const payoutSelect = document.getElementById('payoutMethodSelect');
                if (!payoutSelect) return;
                const method = payoutSelect.value;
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

            function updateExpiryFromDays() {
                const daysInput = document.getElementById('daysInput');
                if (!daysInput) return;
                const hiddenInput = document.getElementById('expiryInput');
                const preview = document.getElementById('expiryPreview');
                const days = parseInt(daysInput.value) || 0;
                
                if (days > 0) {
                    const d = new Date();
                    d.setDate(d.getDate() + days);
                    
                    // Format for DB
                    const year = d.getFullYear();
                    const month = String(d.getMonth() + 1).padStart(2, '0');
                    const day = String(d.getDate()).padStart(2, '0');
                    const hours = String(d.getHours()).padStart(2, '0');
                    const mins = String(d.getMinutes()).padStart(2, '0');
                    const secs = String(d.getSeconds()).padStart(2, '0');
                    
                    hiddenInput.value = `${year}-${month}-${day} ${hours}:${mins}:${secs}`;
                    
                    const options = { month: 'short', day: 'numeric', year: 'numeric' };
                    preview.innerHTML = '<i class="fas fa-calendar-alt" style="margin-right: 6px;"></i> Ends on: ' + d.toLocaleDateString('en-US', options);
                    preview.style.color = 'var(--accent-ink)';
                } else {
                    hiddenInput.value = '';
                    preview.innerHTML = '<span style="color: var(--text-2);">No access</span>';
                }
            }
            
            // Initial load
            togglePayoutFields();
            updateExpiryFromDays();
        </script>

        <div style="display: flex; justify-content: flex-end; gap: 12px; margin-bottom: 40px;">
            <a href="<?= url('admin/users') ?>" class="btn btn-ghost">Cancel</a>
            <button type="submit" class="btn btn-primary" style="padding: 12px 30px;">Save changes</button>
        </div>
    </form>

    <div class="card" id="two-step" style="margin-bottom: 40px;">
        <div class="card-header">
            <h3 class="card-title">Two-step sign-in</h3>
        </div>
        <div class="card-body" style="display: flex; justify-content: space-between; align-items: center; gap: 16px; flex-wrap: wrap;">
            <?php if (twofa_enabled($user)): ?>
                <div style="font-size: 13px; color: var(--text-2); flex: 1 1 280px;">
                    <span class="badge badge-green" style="margin-right: 6px;">On</span>
                    Since <?= local_date($user['totp_enabled_at'], 'M j, Y') ?>. If they lost their phone and their
                    recovery codes, turn it off so they can sign in with their password, then they can set it up again.
                </div>
                <form method="POST" action="<?= url('admin/users/two-step-reset/' . (int) $user['id']) ?>" style="margin: 0;"
                    onsubmit="return confirm('Turn off two-step sign-in for this user? Make sure it is really them asking.');">
                    <?php csrf_field(); ?>
                    <button type="submit" class="btn btn-ghost">Turn it off</button>
                </form>
            <?php else: ?>
                <div style="font-size: 13px; color: var(--text-2);">
                    <span class="badge badge-gray" style="margin-right: 6px;">Off</span>
                    Only they can turn it on, from their profile page.
                </div>
            <?php endif; ?>
        </div>
    </div>

    <?php $pks = Passkeys::forUser((int) $user['id']); ?>
    <div class="card" id="passkeys" style="margin-bottom: 40px;">
        <div class="card-header">
            <h3 class="card-title">Passkeys</h3>
        </div>
        <div class="card-body" style="display: flex; justify-content: space-between; align-items: center; gap: 16px; flex-wrap: wrap;">
            <?php if ($pks): ?>
                <?php $pkUsed = array_filter(array_column($pks, 'last_used_at')); ?>
                <div style="font-size: 13px; color: var(--text-2); flex: 1 1 280px;">
                    <span class="badge badge-green" style="margin-right: 6px;"><?= count($pks) ?></span>
                    <?= htmlspecialchars(implode(', ', array_column($pks, 'name'))) ?>.
                    <?= $pkUsed ? 'Last used ' . local_date(max($pkUsed), 'M j, Y') . '.' : 'Not used yet.' ?>
                    If they lost the device, remove them: it signs them out everywhere, and they sign in another way (their
                    password, or a reset link by email) until they add new ones.
                </div>
                <form method="POST" action="<?= url('admin/users/passkeys-reset/' . (int) $user['id']) ?>" style="margin: 0;"
                    onsubmit="return confirm('Remove every passkey of this user and sign them out everywhere? Make sure it is really them asking.');">
                    <?php csrf_field(); ?>
                    <button type="submit" class="btn btn-ghost">Remove passkeys</button>
                </form>
            <?php else: ?>
                <div style="font-size: 13px; color: var(--text-2);">
                    <span class="badge badge-gray" style="margin-right: 6px;">None</span>
                    Only they can add one, from their profile page.
                </div>
            <?php endif; ?>
        </div>
    </div>

    <?php
    $cc = strtoupper((string) ($user['billing_country'] ?? '')) ?: (string) ($user['country'] ?? '');
    $ccName = $cc !== '' ? (countries()[$cc][0] ?? $cc) : null;
    ?>
    <div class="card" id="reach" style="margin-bottom: 40px;">
        <div class="card-header">
            <h3 class="card-title">Broadcasts</h3>
        </div>
        <div class="card-body" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(min(200px, 100%), 1fr)); gap: 16px;">
            <div>
                <div style="font-size: 12px; font-weight: 700; color: var(--text-2);">News by email</div>
                <div style="margin-top: 6px; font-size: 13.5px; color: var(--text);">
                    <?php if ((int) ($user['email_news'] ?? 1) === 1): ?>
                        <span class="badge badge-green">Subscribed</span>
                    <?php else: ?>
                        <span class="badge badge-gray">Unsubscribed</span>
                        <?php if (!empty($user['email_news_at'])): ?><span style="color: var(--text-2);"> since <?= local_date($user['email_news_at'], 'M j, Y') ?></span><?php endif; ?>
                    <?php endif; ?>
                </div>
            </div>
            <div>
                <div style="font-size: 12px; font-weight: 700; color: var(--text-2);">Country</div>
                <div style="margin-top: 6px; font-size: 13.5px; color: var(--text);"><?= $ccName !== null ? htmlspecialchars($ccName) . ' <span style="color: var(--text-2);">(' . (!empty($user['billing_country']) ? 'billing details' : 'signed up from') . ')</span>' : '<span style="color: var(--text-2);">Not known yet</span>' ?></div>
            </div>
            <div>
                <div style="font-size: 12px; font-weight: 700; color: var(--text-2);">Last seen</div>
                <div style="margin-top: 6px; font-size: 13.5px; color: var(--text);"><?= !empty($user['last_seen_at']) ? local_date($user['last_seen_at'], 'M j, Y') : '<span style="color: var(--text-2);">Not yet</span>' ?></div>
            </div>
        </div>
    </div>

    <?php if (class_exists('Limits', false) && Limits::any()): $uItems = Limits::overview($user); ?>
    <div class="card" id="usage" style="margin-bottom: 40px;">
        <div class="card-header" style="display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap;">
            <h3 class="card-title">Usage</h3>
            <span style="font-size: 12.5px; color: var(--text-2);">Limits from: <?= htmlspecialchars(LimitController::planLabel($user) ?: 'Everyone (billing is off)') ?></span>
        </div>
        <div class="card-body" style="padding: 0;">
            <?php foreach ($uItems as $it): ?>
                <div style="display: flex; align-items: center; gap: 14px; flex-wrap: wrap; padding: 14px 20px; border-top: 1px solid var(--border);">
                    <div style="flex: 1 1 200px; min-width: 0;">
                        <div style="font-weight: 700; color: var(--text); overflow-wrap: anywhere;"><?= htmlspecialchars($it['name']) ?> <code style="font-size: 11.5px; color: var(--text-2); font-weight: 500;"><?= htmlspecialchars($it['key']) ?></code></div>
                        <div style="font-size: 13px; color: var(--text-2); font-variant-numeric: tabular-nums;">
                            <?php if ($it['kind'] === 'switch' || !$it['on']): ?>
                                <?= $it['on'] ? 'Included' : 'Not included' ?><?= $it['kind'] !== 'switch' && $it['used'] > 0 ? ' (' . number_format($it['used']) . ' counted)' : '' ?>
                            <?php else: ?>
                                <?= number_format($it['used']) ?><?= $it['limit'] === null ? ' used, no limit' : ' of ' . number_format($it['limit']) . ' used' ?><?= $it['kind'] === 'monthly' ? ' this month' : '' ?>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php if ($it['kind'] !== 'switch' && $it['used'] > 0): ?>
                        <form method="POST" action="<?= url('admin/users/' . (int) $user['id'] . '/usage/reset') ?>" style="margin: 0;"
                            onsubmit="return confirm(<?= htmlspecialchars(json_encode('Start their count of ' . $it['name'] . ' again from 0?', JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT), ENT_QUOTES) ?>);">
                            <?php csrf_field(); ?>
                            <input type="hidden" name="key" value="<?= htmlspecialchars($it['key']) ?>">
                            <button type="submit" class="btn btn-ghost" style="border: 1px solid var(--input-border); padding: 6px 12px; font-size: 12.5px;">Reset to 0</button>
                        </form>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>
</div>

<?php $content = ob_get_clean(); ?>
<?php require __DIR__ . '/../../layout.php'; ?>