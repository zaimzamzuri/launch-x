<?php ob_start(); ?>
<div class="page" style="max-width: 900px;">
    <div class="page-header" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
        <div>
            <h1 class="page-title">Edit plan</h1>
            <div class="page-desc">Change the settings for <strong><?= htmlspecialchars($plan['name'] ?? 'Plan') ?></strong> (#<?= $plan['id'] ?>)</div>
        </div>
        <a href="<?= url('admin/plans') ?>" class="btn btn-ghost">
            <i class="fas fa-arrow-left" style="margin-right: 8px;" aria-hidden="true"></i> Back to plans
        </a>
    </div>

    <form action="<?= url('admin/plans/edit/' . $plan['id']) ?>" method="POST">
        <?php csrf_field(); ?>
        
        <div class="card" style="margin-bottom: 24px;">
            <div class="card-header">
                <h3 class="card-title">Plan details</h3>
            </div>
            <div class="card-body">
                <div class="form-group">
                    <label for="f_name" class="form-label" style="font-weight: 700;">Plan name</label>
                    <input id="f_name" type="text" name="name" class="form-input" value="<?= htmlspecialchars($plan['name']) ?>" required placeholder="e.g. Pro Monthly">
                    <div style="font-size: 11px; color: var(--text-3); margin-top: 6px;">The name users see when they pick a plan.</div>
                </div>

                <?php
                $__cur = array_values(array_filter(get_currency_map(), function ($c) { return !empty($c['enabled']); }));
                if (empty($__cur)) {
                    $g = global_currency();
                    $__cur = [['code' => $g['code'], 'symbol' => $g['symbol'], 'position' => $g['position']]];
                }
                $__defaultCode = strtoupper(default_currency()['code']);
                $__planPrices = !empty($plan['prices']) ? (json_decode($plan['prices'], true) ?: []) : [];
                $__planPrices = is_array($__planPrices) ? array_change_key_case($__planPrices, CASE_UPPER) : [];
                ?>
                <div style="margin-top: 24px;">
                    <label class="form-label" style="font-weight: 700;">Price in each currency</label>
                    <div style="font-size: 11px; color: var(--text-3); margin: 4px 0 12px;">
                        Set a price for each currency. Currencies come from
                        <b>Settings → Region and currency → Currency by sign-up address</b>. The <b>default</b> currency
                        (<?= htmlspecialchars($__defaultCode) ?>) is also the fallback for any currency left blank.
                    </div>
                    <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(190px, 1fr)); gap: 16px;">
                        <?php foreach ($__cur as $c): $code = strtoupper($c['code']); $sym = $c['symbol'] ?? $code;
                            $__val = $__planPrices[$code] ?? ($code === $__defaultCode ? number_format((float) $plan['amount'], currency_decimals($code), '.', '') : '');
                        ?>
                            <div class="form-group" style="margin-bottom: 0;">
                                <label for="f_prices_<?= htmlspecialchars($code) ?>" class="form-label" style="font-weight: 700; font-size: 12px;">
                                    <?= htmlspecialchars($code) ?>
                                    <span style="color: var(--text-3); font-weight: 400;">(<?= htmlspecialchars($sym) ?>)</span>
                                    <?php if ($code === $__defaultCode): ?><span style="color: var(--accent-ink); font-weight: 700;">• default</span><?php endif; ?>
                                </label>
                                <div style="position: relative;">
                                    <div style="position: absolute; left: 12px; top: 12px; font-weight: 800; color: var(--text-3); font-size: 13px;"><?= htmlspecialchars($sym) ?></div>
                                    <input id="f_prices_<?= htmlspecialchars($code) ?>" type="number" name="prices[<?= htmlspecialchars($code) ?>]" class="form-input" step="<?= currency_step($code) ?>" min="0" placeholder="<?= number_format(0, currency_decimals($code)) ?>" value="<?= htmlspecialchars($__val) ?>" style="padding-left: 45px;"<?= $code === $__defaultCode ? ' required' : '' ?>>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="form-group" style="margin-top: 24px; max-width: 280px;">
                    <label for="f_duration_days" class="form-label" style="font-weight: 700;">Duration (days)</label>
                    <div style="position: relative;">
                        <div style="position: absolute; right: 12px; top: 12px; font-weight: 800; color: var(--text-3); font-size: 12px;">DAYS</div>
                        <input id="f_duration_days" type="number" name="duration_days" class="form-input" min="1" value="<?= htmlspecialchars($plan['duration_days']) ?>" required style="padding-right: 55px;">
                    </div>
                    <div style="font-size: 10px; color: var(--text-3); margin-top: 6px;">How long the plan gives access.</div>
                </div>

                <div class="form-group" style="margin-top: 20px; max-width: 280px;">
                    <label for="f_trial_days" class="form-label" style="font-weight: 700;">Free trial (days)</label>
                    <div style="position: relative;">
                        <div style="position: absolute; right: 12px; top: 12px; font-weight: 800; color: var(--text-3); font-size: 12px;">DAYS</div>
                        <input id="f_trial_days" type="number" name="trial_days" class="form-input" min="0" max="365" value="<?= (int) ($plan['trial_days'] ?? 0) ?>" style="padding-right: 55px;" aria-describedby="f_trial_hint">
                    </div>
                    <div id="f_trial_hint" style="font-size: 11px; color: var(--text-2); margin-top: 6px;">0 for none. New members can try the plan free once, with no card. A few days before it ends they're emailed to choose a plan.</div>
                </div>

                <div class="form-group" style="margin-top: 20px; max-width: 280px;">
                    <label for="f_seats" class="form-label" style="font-weight: 700;">People per plan (seats)</label>
                    <div style="position: relative;">
                        <div style="position: absolute; right: 12px; top: 12px; font-weight: 800; color: var(--text-3); font-size: 12px;">SEATS</div>
                        <input id="f_seats" type="number" name="seats" class="form-input" min="1" max="1000" value="<?= max(1, (int) ($plan['seats'] ?? 1)) ?>" style="padding-right: 62px;" aria-describedby="f_seats_hint">
                    </div>
                    <div id="f_seats_hint" style="font-size: 11px; color: var(--text-2); margin-top: 6px;">1 for one person. More makes it a team plan: the buyer invites people by email from the Team page, and each one gets the same access with their own sign-in.</div>
                </div>

                <div style="margin-top: 24px; padding: 20px; border: 1px solid var(--accent-border); border-radius: 12px; background: var(--accent-soft);">
                    <div style="display: flex; align-items: center; gap: 8px; margin-bottom: 12px;">
                        <i class="fab fa-stripe" style="color: var(--accent-ink);"></i>
                        <h4 style="margin: 0; font-weight: 800; color: var(--text-2); text-transform: uppercase; font-size: 12px;">Recurring (Stripe payment link)</h4>
                    </div>
                    <input type="url" name="payment_link_url" class="form-input" aria-label="Stripe payment link for recurring billing" value="<?= htmlspecialchars($plan['payment_link_url'] ?? '') ?>" placeholder="https://buy.stripe.com/...">
                    <div style="font-size: 11px; color: var(--text-3); margin-top: 10px;">
                        Optional. In Stripe: create a <b>recurring</b> product → <b>Payment Links</b> → paste the URL here. When set, this plan's Subscribe button sends users to Stripe's recurring checkout (Stripe handles billing and renewals). Leave blank for a normal one-time plan.
                    </div>
                    <div style="margin-top: 14px;">
                        <label for="f_stripe_price_id" class="form-label" style="font-weight: 700; font-size: 12px;">Stripe price ID <span style="font-weight:400; color:var(--text-3);">(security — recommended)</span></label>
                        <input id="f_stripe_price_id" type="text" name="stripe_price_id" class="form-input" value="<?= htmlspecialchars($plan['stripe_price_id'] ?? '') ?>" placeholder="price_...">
                        <div style="font-size: 11px; color: var(--text-3); margin-top: 6px;">
                            The ID of the Stripe <b>price</b> behind this payment link (Stripe → Product → Pricing). Ties access to the exact price paid, so nobody can pay for one plan and get another. Filled in on the first payment if left blank.
                        </div>
                    </div>
                    <div style="margin-top: 14px;">
                        <label for="f_stripe_promo_code" class="form-label" style="font-weight: 700; font-size: 12px;">Sale promo code <span style="font-weight:400; color:var(--text-3);">(optional)</span></label>
                        <input id="f_stripe_promo_code" type="text" name="stripe_promo_code" class="form-input" value="<?= htmlspecialchars($plan['stripe_promo_code'] ?? '') ?>" placeholder="e.g. SALE50">
                        <div style="font-size: 11px; color: var(--text-3); margin-top: 6px;">
                            A Stripe promotion code (Coupon → Promotion code). Turn on "Allow promotion codes" on the payment link. It's applied at Stripe checkout while a <b>sales campaign</b> is running.
                        </div>
                    </div>
                    <label style="display: flex; align-items: center; gap: 12px; cursor: pointer; margin-top: 16px;">
                        <div class="switch" style="position: relative; display: inline-block; width: 44px; height: 24px; flex-shrink: 0;">
                            <input type="checkbox" name="recurring_tracking" value="1" <?= !empty($plan['recurring_tracking']) ? 'checked' : '' ?> style="opacity: 0; width: 0; height: 0;">
                            <span style="position: absolute; cursor: pointer; top: 0; left: 0; right: 0; bottom: 0; background-color: var(--input-border); transition: .3s; border-radius: 34px;"></span>
                        </div>
                        <div>
                            <div style="font-weight: 700; font-size: 13px; color: var(--text);">Affiliate commission &amp; conversion tracking</div>
                            <div style="font-size: 11px; color: var(--text-3); font-weight: normal;">Credit affiliate commission and fire Meta/TikTok CAPI on each recurring payment (first &amp; renewals).</div>
                        </div>
                    </label>
                </div>

                <div style="margin-top: 24px; padding: 20px; border: 1px solid var(--border); border-radius: 12px; background: rgba(0,0,0,0.01);">
                    <h4 style="margin: 0; font-weight: 800; color: var(--text-2); text-transform: uppercase; font-size: 12px; margin-bottom: 16px;">Standard discount</h4>
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px;">
                        <div class="form-group" style="margin-bottom: 0;">
                            <label for="f_normal_discount_type" class="form-label" style="font-weight: 700;">Discount type</label>
                            <select id="f_normal_discount_type" name="normal_discount_type" class="form-input">
                                <option value="none" <?= ($plan['normal_discount_type'] ?? 'none') === 'none' ? 'selected' : '' ?>>No discount</option>
                                <option value="percentage" <?= ($plan['normal_discount_type'] ?? 'none') === 'percentage' ? 'selected' : '' ?>>Percentage (%)</option>
                                <option value="amount" <?= ($plan['normal_discount_type'] ?? 'none') === 'amount' ? 'selected' : '' ?>>Fixed amount (<?= htmlspecialchars(global_currency()['symbol']) ?>)</option>
                            </select>
                        </div>
                        <div class="form-group" style="margin-bottom: 0;">
                            <label for="f_normal_discount_value" class="form-label" style="font-weight: 700;">Discount value</label>
                            <input id="f_normal_discount_value" type="number" name="normal_discount_value" class="form-input" step="any" min="0" value="<?= (float) ($plan['normal_discount_value'] ?? 0) ?>">
                        </div>
                    </div>
                    <div style="font-size: 11px; color: var(--text-3); margin-top: 12px;">
                        Shows a crossed-out price when no sale is running (e.g. savings on longer plans).
                    </div>
                </div>

                <div style="margin-top: 24px; padding: 20px; border: 2px dashed #db2777; border-radius: 12px; background: rgba(219, 39, 119, 0.03);">
                    <div style="display: flex; align-items: center; gap: 8px; margin-bottom: 16px;">
                        <i class="fas fa-bullhorn" style="color: var(--pink);"></i>
                        <h4 style="margin: 0; font-weight: 800; color: var(--pink); text-transform: uppercase; font-size: 13px; letter-spacing: 0.5px;">Sales campaign override</h4>
                    </div>
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px;">
                        <div class="form-group" style="margin-bottom: 0;">
                            <label for="f_campaign_discount_type" class="form-label" style="font-weight: 700;">Discount type</label>
                            <select id="f_campaign_discount_type" name="campaign_discount_type" class="form-input">
                                <option value="percentage" <?= ($plan['campaign_discount_type'] ?? 'percentage') === 'percentage' ? 'selected' : '' ?>>Percentage (%)</option>
                                <option value="amount" <?= ($plan['campaign_discount_type'] ?? 'percentage') === 'amount' ? 'selected' : '' ?>>Fixed amount (<?= htmlspecialchars(global_currency()['symbol']) ?>)</option>
                            </select>
                        </div>
                        <div class="form-group" style="margin-bottom: 0;">
                            <label for="f_campaign_discount_value" class="form-label" style="font-weight: 700;">Discount value</label>
                            <input id="f_campaign_discount_value" type="number" name="campaign_discount_value" class="form-input" step="any" min="0" value="<?= (float) ($plan['campaign_discount_value'] ?? 0) ?>">
                        </div>
                    </div>
                    <div style="font-size: 11px; color: var(--text-3); margin-top: 12px;">
                        While a <b>sales campaign</b> is live, this discount overrides both the selling price and the original price. Set it to 0 to leave this plan's prices alone.
                    </div>
                </div>
            </div>
        </div>

        <div class="card" style="margin-bottom: 24px;">
            <div class="card-header">
                <h3 class="card-title">Features</h3>
            </div>
            <div class="card-body">
                <div class="form-group">
                    <label for="f_features" class="form-label" style="font-weight: 700;">Features (one per line)</label>
                    <div style="font-size: 12.5px; color: var(--text-2); margin: -2px 0 8px;">Numbers your code checks, like API calls a month or projects, go under <a href="<?= url('admin/limits') ?>" style="color: var(--accent-ink); font-weight: 600;">Plan limits</a>: the plan cards list them above these lines.</div>
                    <textarea id="f_features" name="features" class="form-input" style="min-height: 160px; font-family: inherit; line-height: 1.6;" placeholder="Access to all premium modules&#10;Priority 24/7 technical support&#10;Ad-free viewing experience" required><?= htmlspecialchars($plan['features']) ?></textarea>
                    <div style="font-size: 11px; color: var(--text-3); margin-top: 10px;">
                        <i class="fas fa-info-circle" style="margin-right: 4px;"></i> 
                        Shown as a list on the subscription page. Keep each one short.
                    </div>
                </div>

                <div class="form-group" style="margin-top: 24px; padding: 16px; background: var(--surface-2); border-radius: 12px; border: 1px solid var(--border);">
                    <label class="form-label" style="display: flex; align-items: center; gap: 16px; cursor: pointer; margin: 0;">
                        <div class="switch" style="position: relative; display: inline-block; width: 44px; height: 24px; flex-shrink: 0;">
                            <input type="checkbox" name="is_active" value="1" <?= $plan['is_active'] ? 'checked' : '' ?> style="opacity: 0; width: 0; height: 0;">
                            <span style="position: absolute; cursor: pointer; top: 0; left: 0; right: 0; bottom: 0; background-color: var(--input-border); transition: .3s; border-radius: 34px;"></span>
                        </div>
                        <div>
                            <div style="font-weight: 700; font-size: 14px; color: var(--text);">Plan is active</div>
                            <div style="font-size: 12px; color: var(--text-3); font-weight: normal; margin-top: 2px;">Inactive plans are hidden from the subscription page but kept for existing users.</div>
                        </div>
                    </label>
                </div>
            </div>
        </div>

        <div style="display: flex; justify-content: flex-end; gap: 12px; margin-bottom: 40px;">
            <a href="<?= url('admin/plans') ?>" class="btn btn-ghost" style="padding: 12px 24px; font-weight: 600;">Cancel</a>
            <button type="submit" class="btn btn-primary" style="padding: 12px 36px; font-weight: 700; box-shadow: 0 10px 20px var(--accent-soft);">
                Save changes
            </button>
        </div>
    </form>
</div>

<style>
    .switch input:checked + span { background-color: var(--accent-fill) !important; }
    .switch input:focus-visible + span { outline: 2px solid var(--accent-ink); outline-offset: 2px; }
    .switch span:before {
        position: absolute; content: ''; height: 18px; width: 18px; left: 3px; bottom: 3px;
        background-color: white; transition: .3s; border-radius: 50%;
    }
    .switch input:checked + span:before { transform: translateX(20px); }
</style>
<?php $content = ob_get_clean(); ?>
<?php require __DIR__ . '/../../layout.php'; ?>
