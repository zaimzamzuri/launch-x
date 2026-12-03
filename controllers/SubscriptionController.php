<?php

class SubscriptionController
{
    public function index()
    {
        if (setting('billing_enabled', '1') !== '1') {
            redirect(url('dashboard'));
        }
        $userId = auth()['id'];
        if (isset($_GET['code'])) {
            $this->takeCoupon((string) $_GET['code']);
            redirect(url('subscription'));
        }

        // Pagination for transaction history
        $page = isset($_GET['p']) ? (int) $_GET['p'] : 1;
        $perPage = 10;
        $offset = ($page - 1) * $perPage;

        // Get total count for pagination
        $stmt = db()->prepare("SELECT COUNT(*) FROM subscriptions WHERE user_id = ?");
        $stmt->execute([$userId]);
        $totalRows = $stmt->fetchColumn();
        $totalPages = ceil($totalRows / $perPage);

        // Get paginated transactions
        $stmt = db()->prepare("SELECT * FROM subscriptions WHERE user_id = ? ORDER BY created_at DESC LIMIT $perPage OFFSET $offset");
        $stmt->execute([$userId]);
        $transactions = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $invoices = Invoices::forRefs('plan', array_column($transactions, 'order_number'));

        // The tax this member pays, for the note under the prices
        $billing = db()->prepare("SELECT billing_name, billing_address, billing_country, tax_id FROM users WHERE id = ?");
        $billing->execute([$userId]);
        $billing = $billing->fetch(PDO::FETCH_ASSOC) ?: [];
        $taxCountry = Tax::country($billing['billing_country'] ?? '') ?: Tax::guessCountry();
        $tax = Tax::on('plan') ? Tax::rate('plan', $taxCountry, $billing['tax_id'] ?? '') : null;

        // Sync results logic: Webhooks handle regular updates, 
        // but we'll manually check the outcome on index load for recently triggered payments
        // if user just returned from payment portal.


        // Get user expiry from users table, with how it renews
        $stmt = db()->prepare("SELECT expires_at, auto_renew, payment_failed_at, grace_from, trial_used_at FROM users WHERE id = ?");
        $stmt->execute([$userId]);
        $access = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
        $expiresAt = $access['expires_at'] ?? null;
        $active = $expiresAt && strtotime($expiresAt) > time();
        // On a free trial: the trial is their latest access, with nothing paid since it began
        $inTrial = false;
        if ($active && !empty($access['trial_used_at'])) {
            $t = db()->prepare("SELECT 1 FROM subscriptions WHERE user_id = ? AND status = 'paid' AND created_at >= ? LIMIT 1");
            $t->execute([$userId, $access['trial_used_at']]);
            $inTrial = !$t->fetchColumn();
        }

        $debugLogs = $_SESSION['payment_debug'] ?? null;
        unset($_SESSION['payment_debug']);

        // Check for modal trigger from callback
        $paymentModal = $_SESSION['payment_modal'] ?? null;
        unset($_SESSION['payment_modal']);

        // The paid order behind a success window, for analytics (this user's own order only)
        $paidTransaction = null;
        if ($paymentModal && (string) ($paymentModal['status'] ?? '') === '3' && !empty($paymentModal['order_number'])) {
            $pt = db()->prepare("SELECT order_number, plan_name, amount, currency_code FROM subscriptions WHERE order_number = ? AND user_id = ? AND status = 'paid'");
            $pt->execute([$paymentModal['order_number'], $userId]);
            $paidTransaction = $pt->fetch(PDO::FETCH_ASSOC) ?: null;
        }

        // Fetch fixed plans if model is set
        $fixedPlans = [];
        $currentPlanName = null;
        $currentPlanId = null;

        $bayarEnabled = payment_gateway_enabled('bayarcash');
        $stripeEnabled = payment_gateway_enabled('stripe');
        // The payment methods offered: turned on, and able to charge this buyer's currency
        $payCurrency = setting('pricing_model', 'flexible') === 'fixed' && !empty(auth()['currency_code'])
            ? strtoupper((string) auth()['currency_code']) : global_currency()['code'];
        $gateways = array_values(array_map(fn($g) => ['id' => $g['id'], 'name' => $g['name'], 'description' => $g['description'], 'icon' => $g['icon']],
            payment_gateways_for($payCurrency)));

        if (setting('pricing_model', 'flexible') === 'fixed') {
            $stmt = db()->query("SELECT * FROM subscription_plans WHERE is_active = 1 ORDER BY amount ASC");
            // Only the plans with a price in this member's currency: the others can't be bought in it
            $fixedPlans = array_values(array_filter($stmt->fetchAll(PDO::FETCH_ASSOC), fn($p) => explicit_price($p, $payCurrency) !== null));

            // Fetch current plan details. 
            // 1. Check users table first (Source of Truth for active plan)
            $stmtUser = db()->prepare("SELECT plan_id FROM users WHERE id = ?");
            $stmtUser->execute([$userId]);
            $currentPlanId = $stmtUser->fetchColumn();

            // 2. If plan_id is found in users table, get the name from plans table
            if ($currentPlanId) {
                $stmtPlan = db()->prepare("SELECT name FROM subscription_plans WHERE id = ?");
                $stmtPlan->execute([$currentPlanId]);
                $currentPlanName = $stmtPlan->fetchColumn();
            } else {
                // 3. Fallback: check last paid subscription if users table has no plan_id
                $stmtSub = db()->prepare("SELECT plan_id, plan_name FROM subscriptions WHERE user_id = ? AND status = 'paid' ORDER BY created_at DESC LIMIT 1");
                $stmtSub->execute([$userId]);
                $row = $stmtSub->fetch(PDO::FETCH_ASSOC);
                $currentPlanId = $row['plan_id'] ?? null;
                $currentPlanName = $row['plan_name'] ?? null;
            }
        }

        // Moving to another plan: what each costs with the unused days of this one taken off, or, when
        // Stripe renews this plan by itself, that it goes through Stripe. And who on the team would
        // lose their seat on a plan with fewer.
        $quotes = [];
        $seatsLost = [];
        $stripeSwitch = false;
        if ($fixedPlans && $active && $currentPlanId) {
            $stripeSwitch = PlanChange::stripeSubscription((int) $userId) !== null;
            $me = User::find((int) $userId) ?: [];
            $planCoupon = Coupons::forPlans();
            foreach ($fixedPlans as $p) {
                if ((int) $p['id'] === (int) $currentPlanId) {
                    continue;
                }
                $seatsLost[(int) $p['id']] = $me ? PlanChange::seatsLost($me, $p) : 0;
                if ($stripeSwitch || !empty($p['payment_link_url'])) {
                    continue;
                }
                $c = $planCoupon && Coupons::problem($planCoupon, 'plan', (int) $p['id'], $payCurrency, (int) $userId, auth()['email']) === null ? $planCoupon : null;
                if ($q = PlanChange::quote((int) $userId, $p, $payCurrency, $c)) {
                    $split = !$q['free'] && $tax ? Tax::split($q['net'], $tax, $payCurrency) : ['tax' => 0.0, 'total' => $q['net']];
                    $q['tax'] = $split['tax'];
                    $q['total'] = $split['total'];
                    $quotes[(int) $p['id']] = $q;
                }
            }
        }
        // A Stripe switch whose payment didn't go through: the invoice to pay to finish it
        $switchPay = $_SESSION['switch_pay'] ?? null;
        unset($_SESSION['switch_pay']);

        view('subscription/index', [
            'expiresAt' => $expiresAt,
            'team' => team_access_for(['id' => $userId]),
            'ownsTeam' => class_exists('Teams', false) && Teams::canOwn(User::find($userId) ?: []),
            'transactions' => $transactions,
            'currentPage' => $page,
            'totalPages' => $totalPages,
            'debugLogs' => $debugLogs,
            'paymentModal' => $paymentModal,
            'paidTransaction' => $paidTransaction,
            'fixedPlans' => $fixedPlans,
            'currentPlanName' => $currentPlanName,
            'currentPlanId' => $currentPlanId ?? null,
            'bayarEnabled' => $bayarEnabled,
            'stripeEnabled' => $stripeEnabled,
            'gateways' => $gateways,
            'error' => flash_take('error'),
            'notice' => flash_take('success'),
            'quotes' => $quotes,
            'seatsLost' => $seatsLost,
            'stripeSwitch' => $stripeSwitch,
            'switchPay' => $switchPay,
            'payCurrency' => $payCurrency,
            'coupon' => Coupons::forPlans(),
            'couponsOffered' => Coupons::offered('plan'),
            'trialOpen' => trial_available(auth()),
            'trialDays' => trial_days_for(null),
            'inTrial' => $inTrial,
            'renews' => $active && (int) ($access['auto_renew'] ?? 0) === 1 && empty($access['payment_failed_at']),
            'paymentFailed' => $active && !empty($access['payment_failed_at']),
            'invoices' => $invoices,
            'billing' => $billing,
            'tax' => $tax,
            'taxCountry' => $taxCountry,
            'showBilling' => Invoices::enabled() || Tax::on('plan'),
        ]);
    }

    // POST subscription/trial: start this member's free trial of a plan (or of pay as you go). Once
    // per member, with no card: access for the trial's days, then they pay as anyone else.
    public function startTrial()
    {
        if (setting('billing_enabled', '1') !== '1') {
            redirect(url('dashboard'));
        }
        $user = auth();
        $plan = null;
        if (setting('pricing_model', 'flexible') === 'fixed') {
            $s = db()->prepare("SELECT * FROM subscription_plans WHERE id = ? AND is_active = 1");
            $s->execute([(int) ($_POST['plan_id'] ?? 0)]);
            $plan = $s->fetch(PDO::FETCH_ASSOC) ?: null;
            if (!$plan) {
                redirect_with(url('subscription'), 'error', t('Please choose a plan.'));
            }
        }
        $days = trial_days_for($plan);
        if ($days < 1) {
            redirect_with(url('subscription'), 'error', t('This plan has no free trial.'));
        }
        if (!trial_available($user)) {
            redirect_with(url('subscription'), 'error', t("A free trial is for new members, once. You can choose a plan below."));
        }

        $db = db();
        $db->beginTransaction();
        try {
            // Once: only the request that sets trial_used_at goes on
            $take = $db->prepare("UPDATE users SET trial_used_at = NOW(), expires_at = DATE_ADD(NOW(), INTERVAL ? DAY), plan_id = ?,
                expiry_notice_sent_at = NULL, grace_from = NULL, payment_failed_at = NULL WHERE id = ? AND trial_used_at IS NULL");
            $take->execute([$days, $plan['id'] ?? null, $user['id']]);
            if ($take->rowCount() === 0) {
                $db->rollBack();
                redirect_with(url('subscription'), 'error', t("A free trial is for new members, once. You can choose a plan below."));
            }
            $order = 'TRIAL-' . str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT) . '-' . date('ymd');
            $currency = !empty($user['currency_code']) && $plan ? strtoupper((string) $user['currency_code']) : global_currency()['code'];
            $db->prepare("INSERT INTO subscriptions (user_id, plan_id, plan_name, amount, currency_code, duration_days, status, status_description, order_number, gateway, expires_at)
                SELECT ?, ?, ?, 0, ?, ?, 'trial', 'Free trial', ?, 'trial', expires_at FROM users WHERE id = ?")
                ->execute([$user['id'], $plan['id'] ?? null, $plan['name'] ?? 'Free trial', $currency, $days, $order, $user['id']]);
            $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            logSystemError('error', 'Starting a free trial: ' . $e->getMessage(), __FILE__, __LINE__);
            redirect_with(url('subscription'), 'error', t("The free trial didn't start. Please try again."));
        }

        $me = User::find((int) $user['id']);
        Webhooks::event('trial.started', ['user' => Webhooks::userData($me), 'plan' => $plan ? ['id' => (int) $plan['id'], 'name' => $plan['name']] : null, 'days' => $days]);
        redirect_with(url('subscription'), 'success', t('Your {n}-day free trial has started. It ends on {date}.', ['n' => $days, 'date' => local_date($me['expires_at'], 'M j, Y')]));
    }

    // POST subscription/coupon: apply a discount code to this member's plan page, or take it off.
    // It's kept in their session; checkout checks it again for the plan and currency they pay in.
    public function applyCoupon()
    {
        if (setting('billing_enabled', '1') !== '1') {
            redirect(url('dashboard'));
        }
        if (!empty($_POST['remove'])) {
            unset($_SESSION['plan_coupon']);
            redirect_with(url('subscription'), 'success', t('The discount code was taken off.'));
        }
        $this->takeCoupon((string) ($_POST['code'] ?? ''));
        redirect(url('subscription'));
    }

    // A code typed on the plan page, or in a link to it (/subscription?code=...)
    private function takeCoupon(string $typed): void
    {
        $user = auth();
        $limitKey = 'coupon:' . client_ip();
        if (rate_limited($limitKey, 10)) {
            flash('error', t('Too many codes tried. Please wait a few minutes.'));
            return;
        }
        $code = Coupons::normalize($typed);
        $c = $code !== '' ? Coupons::find($code) : null;
        if (!$c) {
            rate_limit_hit($limitKey, 10, 600);
            flash('error', $code === '' ? t('Type a discount code.') : t("There's no code {code}. Check it and try again.", ['code' => $code]));
            return;
        }
        $why = Coupons::problem($c, 'plan', null, null, (int) $user['id'], $user['email']);
        if ($why !== null) {
            flash('error', $why);
            return;
        }
        $_SESSION['plan_coupon'] = $c['code'];
        $currency = setting('pricing_model', 'flexible') === 'fixed' && !empty($user['currency_code']) ? strtoupper((string) $user['currency_code']) : global_currency()['code'];
        flash('success', t('The code {code} is on: {discount}.', ['code' => $c['code'], 'discount' => Coupons::label($c, $currency)]));
    }

    public function sync($id)
    {
        if (setting('billing_enabled', '1') !== '1') {
            redirect(url('dashboard'));
        }
        $userId = auth()['id'];

        $stmt = db()->prepare("SELECT * FROM subscriptions WHERE id = ? AND user_id = ?");
        $stmt->execute([$id, $userId]);
        $tx = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$tx) {
            redirect_with(url('subscription?sync=failed'), 'error', t('Transaction not found.'));
        }

        if (!empty($tx['payment_id']) && strpos($tx['payment_id'], 'cs_') === 0) {
            $stripe = new StripeService();
            try {
                $session = $stripe->getSession($tx['payment_id']);
                if (isset($session['payment_status']) && $session['payment_status'] === 'paid') {
                    $this->updateSubscription($tx['order_number'], 'paid', $session['payment_intent'] ?? null, 'Success', $session);
                    $_SESSION['payment_modal'] = [
                        'status' => '3',
                        'description' => t('Success'),
                        'order_number' => $tx['order_number']
                    ];
                } else {
                    $_SESSION['payment_modal'] = [
                        'status' => '0',
                        'description' => t('Stripe payment is still pending or not completed.'),
                        'order_number' => $tx['order_number']
                    ];
                }
                redirect(url('subscription'));
            } catch (Exception $e) {
                $_SESSION['payment_modal'] = [
                    'status' => '2',
                    'description' => t('Stripe sync error: {error}', ['error' => $e->getMessage()]),
                    'order_number' => $tx['order_number']
                ];
                redirect(url('subscription'));
            }
            return;
        }

        $bayarcash = new BayarcashService();
        try {
            $res = $bayarcash->getTransactionByOrderNo($tx['order_number']);



            $remoteTxs = $res['data'] ?? [];
            $foundMatch = false;
            $currentRemoteStatus = null;

            $remoteDescription = null;

            foreach ($remoteTxs as $remoteTx) {
                if ($remoteTx['order_number'] === $tx['order_number']) {
                    $remoteStatus = (string) ($remoteTx['status'] ?? '');
                    $currentRemoteStatus = $remoteStatus;
                    $remoteDescription = $remoteTx['status_description'] ?? ($remoteStatus == '3' ? 'Success' : 'Still pending');
                    // The same, in the member's language, for the modal (the stored description stays as is)
                    $modalDescription = $remoteTx['status_description'] ?? ($remoteStatus == '3' ? t('Success') : t('Still pending'));
                    $statusMap = [
                        '0' => 'pending',
                        '1' => 'pending',
                        '2' => 'failed',
                        '3' => 'paid',
                        '4' => 'cancelled'
                    ];

                    if (isset($statusMap[$remoteStatus])) {
                        $this->updateSubscription(
                            $tx['order_number'],
                            $statusMap[$remoteStatus],
                            $remoteTx['transaction_id'] ?? null,
                            $remoteDescription,
                            $remoteTx,
                            $remoteTx
                        );
                        $foundMatch = true;
                    }
                }
            }

            if ($foundMatch) {
                $_SESSION['payment_modal'] = [
                    'status' => $currentRemoteStatus,
                    'description' => $modalDescription,
                    'order_number' => $tx['order_number']
                ];
                redirect(url('subscription'));
            } else {
                $_SESSION['payment_modal'] = [
                    'status' => '2', // Failed
                    'description' => t('No matching record found on payment gateway for order {order}', ['order' => $tx['order_number']]),
                    'order_number' => $tx['order_number']
                ];
                redirect(url('subscription'));
            }

        } catch (Exception $e) {
            $_SESSION['payment_modal'] = [
                'status' => '2',
                'description' => t('Sync error: {error}', ['error' => $e->getMessage()]),
                'order_number' => $tx['order_number'] ?? 'N/A'
            ];
            redirect(url('subscription'));
        }
    }

    public function redeem()
    {
        if (setting('billing_enabled', '1') !== '1') {
            redirect(url('dashboard'));
        }
        $user = auth();
        $orderNumber = trim((string) ($_POST['order_number'] ?? ''));

        if ($orderNumber === '' || strlen($orderNumber) > 100) {
            redirect_with(url('subscription'), 'error', t('Order number cannot be empty.'));
        }
        if (!redeem_available()) {
            redirect_with(url('subscription'), 'error', t('Redeeming is not available right now.'));
        }
        // Each try asks Bayarcash; a handful an hour is plenty for a person
        if (!rate_limit_hit('redeem:' . $user['id'], 10, 3600)) {
            redirect_with(url('subscription'), 'error', t('Too many tries. Please wait an hour and try again.'));
        }

        // 1. Prevent duplicate redemption - check local database
        $stmt = db()->prepare("SELECT id FROM subscriptions WHERE order_number = ?");
        $stmt->execute([$orderNumber]);
        if ($stmt->fetch()) {
            redirect_with(url('subscription'), 'error', t('This order number has already been redeemed.'));
        }
        // An order from this site's own store is never a payment link purchase
        $stmt = db()->prepare("SELECT id FROM orders WHERE order_number = ?");
        $stmt->execute([$orderNumber]);
        if ($stmt->fetch()) {
            redirect_with(url('subscription'), 'error', t('That order was not paid through a payment link that can be redeemed here.'));
        }

        // 2. Fetch from Bayarcash Gateway
        $bayarcash = new BayarcashService();
        try {
            $res = $bayarcash->getTransactionByOrderNo($orderNumber);
            $remoteTxs = $res['data'] ?? [];
            $foundMatch = false;
            $remoteTxToRedeem = null;

            foreach ($remoteTxs as $remoteTx) {
                if ($remoteTx['order_number'] === $orderNumber) {
                    $foundMatch = true;
                    $remoteTxToRedeem = $remoteTx;
                    break;
                }
            }

            if (!$foundMatch) {
                redirect_with(url('subscription'), 'error', t('No matching transaction found on the payment gateway.'));
            }

            // 3. Verify Payment Status on Gateway (Status 3 = Paid / Approved)
            $remoteStatus = (string) ($remoteTxToRedeem['status'] ?? '');
            if ($remoteStatus !== '3') {
                redirect_with(url('subscription'), 'error', t('This transaction has not been paid successfully.'));
            }

            // 4. Verify Payer Email matches currently logged in User Email
            $payerEmail = strtolower(trim($remoteTxToRedeem['payer_email'] ?? ''));
            $currentUserEmail = strtolower(trim($user['email']));

            if ($payerEmail !== $currentUserEmail) {
                redirect_with(url('subscription'), 'error', t('Payment email does not match your account email.'));
            }

            // 4.5. Only purchases from the payment links the admin listed (redeem_available() needs one)
            $portalName = strtolower(trim((string) ($remoteTxToRedeem['portal'] ?? '')));
            if ($portalName === '' || !in_array($portalName, redeem_portals(), true)) {
                redirect_with(url('subscription'), 'error', t('That order was not paid through a payment link that can be redeemed here.'));
            }

            // 5. Record it in the subscriptions table first (no affiliate, no pixel): order_number is
            // unique, so of two tries at once only one gets past here. Then grant the access and add
            // the amount to the customer's value, in the same transaction.
            // Redemptions are Bayarcash (MYR-only), so the charged currency is always MYR.
            $amount = (float) ($remoteTxToRedeem['amount'] ?? 0);
            $db = db();
            $db->beginTransaction();
            try {
                $stmt = $db->prepare("INSERT INTO subscriptions (user_id, plan_name, amount, currency_code, duration_days, status, order_number, payment_id, status_description, meta) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $stmt->execute([
                    $user['id'],
                    'Extension Lifetime (Redeemed)',
                    $amount,
                    'MYR',
                    0,
                    'paid',
                    $orderNumber,
                    $remoteTxToRedeem['transaction_id'] ?? $remoteTxToRedeem['id'] ?? null,
                    'Redeemed',
                    json_encode($remoteTxToRedeem)
                ]);
                $stmt = $db->prepare("UPDATE users SET extension = 1, customer_value = customer_value + ? WHERE id = ?");
                $stmt->execute([$amount, $user['id']]);
                $db->commit();
            } catch (PDOException $e) {
                $db->rollBack();
                if ($e->getCode() === '23000') {
                    redirect_with(url('subscription'), 'error', t('This order number has already been redeemed.'));
                }
                throw $e;
            }

            // Set success modal info
            $_SESSION['payment_modal'] = [
                'status' => '3',
                'description' => t('Lifetime access redeemed. Thank you!'),
                'order_number' => $orderNumber
            ];

            redirect(url('subscription'));

        } catch (Exception $e) {
            logSystemError('error', 'Redeem ' . $orderNumber . ': ' . $e->getMessage(), __FILE__, __LINE__);
            redirect_with(url('subscription'), 'error', t('Could not check that order with the payment gateway. Please try again later.'));
        }
    }

    public function checkout()
    {
        if (setting('billing_enabled', '1') !== '1') {
            redirect(url('dashboard'));
        }
        $user = auth();

        // A session created before migration 007 won't carry currency columns. Backfill from the DB
        // so the charge currency reflects the user's tied currency, not the global fallback.
        if ($user && empty($user['currency_code'])) {
            $cs = db()->prepare("SELECT currency_code, currency_symbol, currency_position FROM users WHERE id = ?");
            $cs->execute([$user['id']]);
            if ($row = $cs->fetch(PDO::FETCH_ASSOC)) {
                $user['currency_code'] = $row['currency_code'];
                $user['currency_symbol'] = $row['currency_symbol'];
                $user['currency_position'] = $row['currency_position'];
                $_SESSION['user'] = $user;
            }
        }

        $pricingModel = setting('pricing_model', 'flexible');

        // Charge currency: fixed plans use the user's tied currency (per-currency plan price);
        // flexible/extension stay in the global currency for now.
        $chargeCurrency = global_currency()['code'];

        if ($pricingModel === 'fixed') {
            $planId = (int)($_POST['plan_id'] ?? 0);
            $stmt = db()->prepare("SELECT * FROM subscription_plans WHERE id = ? AND is_active = 1");
            $stmt->execute([$planId]);
            $plan = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if (!$plan) {
                redirect_with(url('subscription'), 'error', t('Invalid plan selected.'));
            }

            // A plan that renews by itself with Stripe moves to another through Stripe (stripeChange):
            // a one-time plan bought next to it would leave the old one renewing
            if (PlanChange::stripeSubscription((int) $user['id']) !== null) {
                $on = db()->prepare("SELECT plan_id FROM users WHERE id = ?");
                $on->execute([$user['id']]);
                if ((int) $on->fetchColumn() !== $planId) {
                    redirect_with(url('subscription'), 'error', t('Your plan renews by itself with Stripe. To move to {plan}, turn off renewal in Manage billing first: your unused days then count toward it.', ['plan' => $plan['name']]));
                }
            }
            
            $days = (int) $plan['duration_days'];
            // Multi-currency: charge in the user's tied currency using the plan's explicit price for it.
            $chargeCurrency = !empty($user['currency_code']) ? $user['currency_code'] : $chargeCurrency;
            if (explicit_price($plan, $chargeCurrency) === null) {
                redirect_with(url('subscription'), 'error', t('This plan has no price in {currency} yet. Please choose another plan, or contact us.', ['currency' => strtoupper($chargeCurrency)]));
            }
            // The plan's price in that currency, after its discount or the campaign's (plan_offer)
            $amount = plan_offer($plan, $chargeCurrency)['price'];

            $planName = $plan['name'];
        } else {
            $days = isset($_POST['days']) ? (int) $_POST['days'] : 30;
            if ($days < 3 || $days > 365) {
                $days = 30;
            }

            $dailyPrice = (float) setting('daily_price', '1.00');
            $amount = (float) $days * $dailyPrice; // Base price from settings

            // Apply dynamic ranged discounts from settings (Campaign overrides standard)
            $campaign = getCampaignDiscounts();
            $isCampaign = $campaign !== null;

            if ($isCampaign || setting('discount_enabled', '0') === '1') {
                $d30 = $isCampaign ? $campaign['d30'] : (float) setting('discount_30_89', '10');
                $d90 = $isCampaign ? $campaign['d90'] : (float) setting('discount_90_179', '15');
                $d180 = $isCampaign ? $campaign['d180'] : (float) setting('discount_180_364', '25');
                $d365 = $isCampaign ? $campaign['d365'] : (float) setting('discount_365', '35');

                if ($days >= 30 && $days <= 89) {
                    $amount = $amount * (1 - ($d30 / 100));
                } elseif ($days >= 90 && $days <= 179) {
                    $amount = $amount * (1 - ($d90 / 100));
                } elseif ($days >= 180 && $days <= 364) {
                    $amount = $amount * (1 - ($d180 / 100));
                } elseif ($days >= 365) {
                    $amount = $amount * (1 - ($d365 / 100));
                }
            }

            $planName = "{$days} Days Access";
        }
        $amount = round($amount, currency_decimals($chargeCurrency));
        if ($amount <= 0) {
            redirect_with(url('subscription'), 'error', t('That plan has no price to pay.'));
        }

        // The discount code applied on the plan page, checked again for this plan, currency and member
        $coupon = null;
        $discount = 0.0;
        if (($code = (string) ($_SESSION['plan_coupon'] ?? '')) !== '') {
            $coupon = Coupons::find($code);
            $why = $coupon
                ? Coupons::problem($coupon, 'plan', $pricingModel === 'fixed' ? (int) $planId : 0, $chargeCurrency, (int) $user['id'], $user['email'])
                : t('The code {code} no longer exists.', ['code' => $code]);
            if ($why !== null) {
                unset($_SESSION['plan_coupon']);
                redirect_with(url('subscription'), 'error', t('{problem} It has been taken off: check the price, then try again.', ['problem' => $why]));
            }
            $discount = Coupons::discount($coupon, $amount, $chargeCurrency);
            $amount = round($amount - $discount, currency_decimals($chargeCurrency));
        }

        // Moving from another plan with paid days left: what those days are worth comes off the price,
        // and the new plan starts today (PlanChange). Worked out again here, never taken from the page.
        $switch = null;
        if ($pricingModel === 'fixed' && ($switch = PlanChange::quote((int) $user['id'], $plan, $chargeCurrency, $coupon))) {
            if ($switch['coupon'] === null) {
                $coupon = null; // the credit pays without it: the code stays for a later payment
                $discount = 0.0;
            } else {
                $discount = $switch['discount'];
            }
            $amount = $switch['net'];
            $days = $switch['days'];
        }
        $free = $amount <= 0; // the code (or the unused days) took off all of it: nothing to pay

        // Tax for the member's country (their billing details, else where they're browsing from)
        $place = Tax::memberPlace((int) $user['id']);
        $taxInfo = Tax::rate('plan', $place['country'] ?: Tax::guessCountry(), $place['tax_id']);
        $taxAmount = 0.0;
        if (!$free) {
            $split = Tax::split($amount, $taxInfo, $chargeCurrency);
            $taxAmount = $split['tax'];
            $amount = $split['total'];
        }
        $taxed = $taxAmount > 0 || $taxInfo['reverse'];

        $gatewayName = $free ? ($switch ? 'credit' : 'coupon') : (string) ($_POST['gateway'] ?? '');
        if (!$free) {
            $gateway = payment_gateway($gatewayName);
            if ($gateway === null || !payment_gateway_enabled($gatewayName)) {
                redirect_with(url('subscription'), 'error', t('Please choose a payment method.'));
            }
            if (!payment_gateway_takes($gatewayName, $chargeCurrency)) {
                redirect_with(url('subscription'), 'error', t("{gateway} can't take payments in {currency}. Please choose another payment method.", ['gateway' => $gateway['name'], 'currency' => strtoupper($chargeCurrency)]));
            }
        }

        $randomDigits = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $dateSuffix = date('ymd');
        $orderNumber = "TX-{$randomDigits}-{$dateSuffix}";

        // Store pending subscription
        $insertPlanId = $pricingModel === 'fixed' ? ($planId ?? null) : null;
        $stmt = db()->prepare("INSERT INTO subscriptions (user_id, plan_id, plan_name, amount, currency_code, duration_days, status, order_number, gateway, meta, coupon_id, coupon_code, discount_amount, tax_amount, tax_rate, tax_name, tax_country, tax_included, credit_amount, credit_note) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([
            $user['id'],
            $insertPlanId,
            $planName,
            $amount,
            $chargeCurrency,
            $days,
            'pending',
            $orderNumber,
            $gatewayName,
            // What the switch was worked out from: when it's paid, the member's time must still be as it was
            $switch ? json_encode(['switch' => [
                'from_plan_id' => $switch['credit']['plan_id'],
                'from_plan' => $switch['credit']['plan'],
                'unused_days' => $switch['credit']['days'],
                'kept_days' => $switch['credit']['kept'],
                'credit' => $switch['credit']['credit'],
                'expires_at' => $switch['credit']['expires_at'],
            ]], JSON_UNESCAPED_UNICODE) : null,
            $coupon['id'] ?? null,
            $coupon['code'] ?? null,
            $coupon ? $discount : null,
            $taxed ? $taxAmount : null,
            $taxed ? $taxInfo['rate'] : null,
            $taxed ? $taxInfo['name'] : null,
            $taxInfo['country'],
            $taxed && $taxInfo['included'] ? 1 : 0,
            $switch ? $switch['credit']['credit'] : null,
            $switch ? mb_substr($switch['credit']['plan'], 0, 190) : null,
        ]);

        if ($free) {
            $this->updateSubscription($orderNumber, 'paid', null, $switch
                ? 'Switched with the unused days of ' . $switch['credit']['plan']
                : 'Paid in full with the code ' . $coupon['code']);
            $_SESSION['payment_modal'] = ['status' => '3', 'description' => t('Success'), 'order_number' => $orderNumber];
            redirect(url('subscription?payment=success'));
        }

        try {
            if ($gateway['builtin']) {
                $service = $gatewayName === 'stripe' ? new StripeService() : new BayarcashService();
                $res = $service->initiatePayment([
                    'order_number' => $orderNumber,
                    'amount' => $amount,
                    'currency' => $chargeCurrency,
                    'plan_name' => $planName,
                    'user_email' => $user['email'],
                    'payer_name' => $user['name']
                ]);
            } else {
                // A gateway from payments/: it answers at /pay/{id}/return and /pay/{id}/notify
                $started = payment_start($gateway, [
                    'order' => $orderNumber,
                    'amount' => $amount,
                    'currency' => $chargeCurrency,
                    'description' => $planName,
                    'customer' => ['name' => $user['name'], 'email' => $user['email']],
                    'cancel_url' => url('subscription?payment=cancelled'),
                ]);
                $res = ['url' => $started['url'], 'id' => $started['reference']];
            }

            if (isset($res['url'])) {
                if (isset($res['id'])) {
                    $stmt = db()->prepare("UPDATE subscriptions SET payment_id = ? WHERE order_number = ?");
                    $stmt->execute([$res['id'], $orderNumber]);
                }
                redirect($res['url']);
            }
            logSystemError('error', 'Starting a ' . $gatewayName . ' payment for ' . $orderNumber . ' gave no payment page: ' . substr((string) json_encode($res), 0, 500), __FILE__, __LINE__);
        } catch (Exception $e) {
            logSystemError('error', 'Starting a ' . $gatewayName . ' payment for ' . $orderNumber . ': ' . $e->getMessage(), __FILE__, __LINE__);
        }
        db()->prepare("UPDATE subscriptions SET status = 'failed', status_description = ? WHERE order_number = ? AND status = 'pending'")
            ->execute(['Could not start the payment', $orderNumber]);
        redirect_with(url('subscription'), 'error', t('Could not start the payment. Please try again, or choose another payment method.'));
    }

    public function callback()
    {
        $data = $_REQUEST;
        $bayarcash = new BayarcashService();

        // Temporary debug log
        if (setting('payment_debug', '0') === '1') {
            $_SESSION['payment_debug'] = [
                'received_at' => date('Y-m-d H:i:s'),
                'data' => $data,
                'method' => $_SERVER['REQUEST_METHOD'],
                'verification' => $bayarcash->getDebugInfo($data)
            ];
        }

        if ($bayarcash->verifyReturnUrl($data)) {
            $orderNumber = (string) ($data['order_number'] ?? '');
            $status = (string) ($data['status'] ?? '');
            $desc = (string) ($data['status_description'] ?? '');
            // (No signing in here: this address, with its checksum, stays in the buyer's browser
            // history. A buyer whose session ended signs in again and sees the same result.)

            $statusMap = [
                '3' => 'paid',
                '2' => 'failed',
                '4' => 'cancelled'
            ];

            if (isset($statusMap[$status])) {
                $this->updateSubscription($orderNumber, $statusMap[$status], $data['transaction_id'] ?? null, $desc, $data, $data);
            }

            // Set modal info
            $_SESSION['payment_modal'] = [
                'status' => $status,
                'description' => $desc,
                'order_number' => $orderNumber
            ];

            redirect(url('subscription'));
        }

        redirect(url('subscription?payment=failed'));
    }

    public function webhook()
    {
        $payload = json_decode(file_get_contents('php://input'), true);
        if (!is_array($payload)) {
            $payload = $_POST;
        }
        $bayarcash = new BayarcashService();

        if (!$bayarcash->verifyWebhook($payload)) {
            http_response_code($bayarcash->canVerify() ? 400 : 503);
            echo $bayarcash->canVerify() ? 'Bad checksum' : 'Not set up';
            return;
        }

        $orderNumber = (string) ($payload['order_number'] ?? '');
        $status = (string) ($payload['status'] ?? '');
        $desc = (string) ($payload['status_description'] ?? '');

        $statusMap = [
            '3' => 'paid',
            '2' => 'failed',
            '4' => 'cancelled'
        ];

        if (isset($statusMap[$status])) {
            $this->updateSubscription($orderNumber, $statusMap[$status], $payload['transaction_id'] ?? null, $desc, $payload, $payload);
        }

        http_response_code(200);
        echo "OK";
    }

    // $paidRecord: for Bayarcash, the signed record that says it was paid. Its amount and currency
    // must be the order's, or nothing is granted. (Stripe's amounts are checked by Stripe's session.)
    public function updateSubscription($orderNumber, $status, $paymentId, $description = null, $meta = null, $paidRecord = null)
    {
        $stmt = db()->prepare("SELECT id, user_id, plan_id, plan_name, amount, currency_code, duration_days, status, meta, coupon_id, discount_amount, tax_amount, credit_amount FROM subscriptions WHERE order_number = ?");
        $stmt->execute([$orderNumber]);
        $sub = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$sub) {
            return;
        }

        // Prevent double processing (the atomic claim below is what really guarantees it)
        if ($sub['status'] === 'paid') {
            return;
        }

        if ($status === 'paid' && $paidRecord !== null && !BayarcashService::paidAsOrdered($paidRecord, $sub['amount'], $sub['currency_code'] ?: 'MYR')) {
            $got = is_array($paidRecord) ? trim(($paidRecord['amount'] ?? '?') . ' ' . ($paidRecord['currency'] ?? '')) : '?';
            logSystemError('warning', 'Order ' . $orderNumber . ' was paid ' . $got . ' but asks ' . $sub['amount'] . ' ' . ($sub['currency_code'] ?: 'MYR') . '; nothing was granted', __FILE__, __LINE__);
            $status = 'failed';
            $description = 'Paid amount does not match the order; contact support';
        }

        if ($status !== 'paid') {
            $stmt = db()->prepare("UPDATE subscriptions SET status = ?, payment_id = ?, status_description = ?, meta = ? WHERE order_number = ? AND status <> 'paid'");
            $stmt->execute([$status, $paymentId, $description, $meta ? json_encode($meta) : null, $orderNumber]);
            return;
        }

        // Logic for paid status: calculate days to add and update user's master expiry
        $userId = $sub['user_id'];
        $days = (int) ($sub['duration_days'] ?? 0);

        if ($days <= 0) {
            // Fallback for older records with no duration: one day per unit paid
            $days = (int) $sub['amount'];
        }

        // A switch from another plan (PlanChange) starts the new plan today: the unused days of the
        // old one were taken off its price. (Orders from before 1.9.0 could ask to start over too.)
        $subMeta = $sub['meta'] ? (json_decode($sub['meta'], true) ?: []) : [];
        $switch = is_array($subMeta['switch'] ?? null) ? $subMeta['switch'] : null;
        $shouldOverwrite = !empty($subMeta['agree_to_overwrite']) || $switch !== null;
        $newExpiresAt = null;
        $moved = false;
        $currency = $sub['currency_code'] ?: global_currency()['code'];

        // One transaction: a gateway's callback and its webhook (or a Stripe return and its webhook)
        // can arrive together. Flipping the order to 'paid' with "WHERE status <> 'paid'" lets exactly
        // one of them through; the other changes no row and stops before any days or commission are
        // granted. A failure half-way rolls everything back and the gateway retries cleanly.
        $db = db();
        $db->beginTransaction();
        try {
            $claim = $db->prepare("UPDATE subscriptions SET status = 'paid', payment_id = ?, status_description = ?, meta = ? WHERE order_number = ? AND status <> 'paid'");
            $claim->execute([$paymentId, $description, $meta ? json_encode($meta) : null, $orderNumber]);
            if ($claim->rowCount() === 0) {
                $db->commit();
                return; // another delivery already processed this order
            }

            if ($sub['plan_name'] === 'Extension Lifetime') {
                // Lifetime Extension Logic
                $stmt = $db->prepare("UPDATE users SET extension = 1, customer_value = customer_value + ? WHERE id = ?");
                $stmt->execute([(float)$sub['amount'], $userId]);
            } else {
                // Standard Membership Logic: stack on the time left, unless the buyer agreed to start over
                $stmt = $db->prepare("SELECT expires_at, plan_id FROM users WHERE id = ? FOR UPDATE");
                $stmt->execute([$userId]);
                $was = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
                $currentExpiry = $was['expires_at'] ?? null;
                if ($switch && ((string) $currentExpiry !== (string) ($switch['expires_at'] ?? '') || (int) ($was['plan_id'] ?? 0) !== (int) ($switch['from_plan_id'] ?? 0))) {
                    // The member's time or plan changed after the price was worked out (days bought
                    // or given, or another switch paid first): these days go on top, so none are lost
                    $shouldOverwrite = false;
                    $moved = true;
                }
                $baseDate = ($currentExpiry && strtotime($currentExpiry) > time() && !$shouldOverwrite) ? $currentExpiry : date('Y-m-d H:i:s');
                if ($shouldOverwrite && $switch) {
                    // Days left that weren't paid for (given, or a trial's) aren't in the credit: kept as days
                    $baseDate = date('Y-m-d H:i:s', strtotime('+' . max(0, (int) ($switch['kept_days'] ?? 0)) . ' days'));
                }
                $newExpiresAt = date('Y-m-d H:i:s', strtotime($baseDate . " + {$days} days"));

                // Update users table: expires_at, plan_id and customer_value (LTV)
                $stmt = $db->prepare("UPDATE users SET expires_at = ?, plan_id = ?, customer_value = customer_value + ? WHERE id = ?");
                $stmt->execute([$newExpiresAt, $sub['plan_id'], (float)$sub['amount'], $userId]);
                // Where this payment's days end, so a later switch knows which of them are unused
                $db->prepare("UPDATE subscriptions SET expires_at = ? WHERE id = ?")->execute([$newExpiresAt, $sub['id']]);
            }
            $db->commit();
        } catch (Throwable $e) {
            $db->rollBack();
            logSystemError('error', 'Granting paid order ' . $orderNumber . ' failed: ' . $e->getMessage(), __FILE__, __LINE__, $e->getTraceAsString());
            throw $e; // the gateway retries; nothing half-granted was kept
        }

        if (!empty($sub['coupon_id'])) {
            $who = User::find((int) $userId);
            Coupons::redeem($sub['coupon_id'], 'plan', $orderNumber, $userId, $who['email'] ?? null, (float) $sub['discount_amount'], $currency);
        }
        Invoices::forPayment($orderNumber);

        $paid = db()->prepare("SELECT * FROM subscriptions WHERE order_number = ?");
        $paid->execute([$orderNumber]);
        if ($paidRow = $paid->fetch(PDO::FETCH_ASSOC)) {
            Webhooks::event('payment.succeeded', ApiController::paymentData($paidRow) + ['user' => Webhooks::userById($userId), 'recurring' => false]);
        }
        if ($switch) {
            $this->planChanged((int) $userId, $this->getPlanById((int) ($switch['from_plan_id'] ?? 0)) ?: ['id' => (int) ($switch['from_plan_id'] ?? 0), 'name' => (string) ($switch['from_plan'] ?? '')],
                $this->getPlanById((int) $sub['plan_id']) ?: ['id' => (int) $sub['plan_id'], 'name' => $sub['plan_name']],
                (float) ($sub['credit_amount'] ?? 0), (float) $sub['amount'], $currency, $newExpiresAt, 'The member', 'checkout');
            if ($moved) {
                logSystemError('warning', 'Order ' . $orderNumber . " switched plans, but the member's time changed before it was paid, so its days were added on top", __FILE__, __LINE__);
            }
        }

        // In the order's own currency, for the browser pixel on the buyer's next page (when the
        // buyer's own request processed the payment, as on a return URL) and the server-side events
        $purchaseData = [
            'value' => (float)$sub['amount'],
            'currency' => $currency,
            'order_id' => $orderNumber
        ];
        $_SESSION['meta_purchase_data'] = $purchaseData;

        // CAPI Tracking (Server-Side)
        $stmt = db()->prepare("SELECT name, email, tracking_ok FROM users WHERE id = ?");
        $stmt->execute([$userId]);
        $uData = $stmt->fetch(PDO::FETCH_ASSOC);

        // Not for a user who declined ads and analytics (or didn't answer where they were asked)
        if ($uData && (string) $uData['tracking_ok'] !== '0') {
            $nameParts = explode(' ', trim($uData['name']));
            $userData = [
                'email' => $uData['email'],
                'fn' => $nameParts[0],
                'ln' => count($nameParts) > 1 ? $nameParts[count($nameParts) - 1] : '',
                'is_paid' => true
            ];

            send_meta_capi_event('Purchase', $purchaseData, $userData);
            send_tiktok_capi_event('PlaceAnOrder', $purchaseData, $userData);
        }

        // Affiliate Commission Processing
        if (setting('affiliate_enabled', '1') === '1') {
            $stmt = db()->prepare("SELECT affiliate_id FROM users WHERE id = ?");
            $stmt->execute([$userId]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($user && !empty($user['affiliate_id']) && (int) $user['affiliate_id'] !== (int) $userId) {
            $affiliateId = $user['affiliate_id'];

            // Check if referring affiliate is currently subscribed
            $stmt = db()->prepare("SELECT expires_at FROM users WHERE id = ?");
            $stmt->execute([$affiliateId]);
            $affiliateExpiry = $stmt->fetchColumn();
            $isAffiliatePro = ($affiliateExpiry && strtotime($affiliateExpiry) > time());

            $rateSetting = $isAffiliatePro ? 'affiliate_rate_pro' : 'affiliate_rate_free';
            $defaultRate = $isAffiliatePro ? '30' : '10';
            $commissionRate = (float) setting($rateSetting, $defaultRate);

            $commissionBase = (float) $sub['amount'] - (float) ($sub['tax_amount'] ?? 0); // tax isn't the seller's to share
            if ($commissionRate > 0 && $commissionBase > 0) {
                $commissionAmount = ($commissionBase * $commissionRate) / 100;

                // In the payment's own currency, so it is paid out in that currency
                $stmt = db()->prepare("INSERT INTO affiliate_earnings (affiliate_id, referred_user_id, transaction_amount, commission_rate, commission_amount, currency_code, source_invoice_id) VALUES (?, ?, ?, ?, ?, ?, ?)");
                $stmt->execute([
                    $affiliateId,
                    $userId,
                    $sub['amount'],
                    $commissionRate,
                    $commissionAmount,
                    row_currency($sub),
                    $orderNumber
                ]);
                }
            }
        }
    }

    public function stripeSuccess()
    {
        if (setting('billing_enabled', '1') !== '1') {
            redirect(url('dashboard'));
        }
        // Stripe success URL doesn't guarantee payment is confirmed, but we can verify session
        // or just wait for webhook. Since it's synchronous checkout, it's usually paid.
        // We will just redirect to subscription page and let webhook handle the DB updates,
        // or we can verify the session right here if we want immediate feedback.
        $sessionId = $_GET['session_id'] ?? '';
        if (!$sessionId) {
            redirect(url('subscription?payment=failed'));
        }
        
        $stripe = new StripeService();
        $session = $stripe->getSession($sessionId);
        
        if (setting('payment_debug', '0') === '1') {
            $_SESSION['payment_debug'] = [
                'received_at' => date('Y-m-d H:i:s'),
                'data' => $session,
                'method' => 'GET (Stripe Return)',
                'verification' => [
                    'status' => 'Verified via Stripe API',
                    'session_id' => $sessionId,
                    'payment_status' => $session['payment_status'] ?? 'unknown'
                ]
            ];
        }
        
        if (isset($session['payment_status']) && $session['payment_status'] === 'paid') {
            $orderNumber = $session['client_reference_id'];
            $this->updateSubscription($orderNumber, 'paid', $session['id'], 'Stripe payment succeeded', $session);
            self::keepPaymentIntent($orderNumber, $session['payment_intent'] ?? null);
            // The same "access updated" window Bayarcash payers get
            $_SESSION['payment_modal'] = [
                'status' => '3',
                'description' => t('Success'),
                'order_number' => $orderNumber
            ];
            redirect(url('subscription?payment=success'));
        }
        
        redirect_with(url('subscription?sync=failed'), 'error', t('Payment verification pending or failed.'));
    }

    // "Manage billing": Stripe's billing page for this member's own Stripe customer, made fresh each
    // time (it works for a few minutes, for them only). Falls back to the link in Settings.
    public function billingPortal()
    {
        $me = User::find(auth()['id']);
        if (!billing_portal_available($me)) {
            redirect_with(url('subscription'), 'error', t("There's no billing page to open yet."));
        }
        $to = null;
        if (setting('gateway_stripe_enabled', '0') === '1' && !empty($me['stripe_customer_id'])) {
            try {
                $to = (new StripeService())->billingPortalUrl($me['stripe_customer_id'], url('subscription'));
            } catch (Throwable $e) {
                logSystemError('Warning', 'Stripe billing page: ' . $e->getMessage(), __FILE__, __LINE__);
            }
        }
        $to = $to ?: trim((string) setting('stripe_portal_url', ''));
        if ($to === '' || !preg_match('#^https://#i', $to)) {
            redirect_with(url('subscription'), 'error', t("The billing page didn't open. Please try again in a minute, or contact support."));
        }
        header('Cache-Control: no-store');
        header('Location: ' . $to, true, 303);
        exit;
    }

    // Manual fallback: re-check the user's subscription status directly from Stripe
    // (in case a webhook was missed) and sync access to Stripe's current period end.
    public function stripeRecheck()
    {
        if (setting('billing_enabled', '1') !== '1') {
            redirect(url('dashboard'));
        }
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(url('subscription'));
        }
        $user = auth();

        // L2: per-user cooldown to avoid hammering the Stripe API.
        if (!empty($_SESSION['last_stripe_recheck']) && (time() - (int) $_SESSION['last_stripe_recheck']) < 30) {
            $_SESSION['flash_error'] = t('Please wait a moment before rechecking again.');
            redirect(url('subscription'));
        }
        $_SESSION['last_stripe_recheck'] = time();

        $stripe = new StripeService();

        // H4: prefer the stored customer id; only fall back to email lookup for a verified account email.
        $customerId = !empty($user['stripe_customer_id']) ? $user['stripe_customer_id'] : null;
        if (!$customerId && !empty($user['email_verified_at'])) {
            $customerId = $stripe->findCustomerIdByEmail($user['email']);
        }
        if (!$customerId) {
            $_SESSION['flash_error'] = t('No Stripe customer was found for your account. If you just paid, wait a moment and try again.');
            redirect(url('subscription'));
        }

        $sub = $stripe->getActiveSubscription($customerId);
        if (!$sub) {
            $_SESSION['flash_error'] = t('No active subscription was found on Stripe for your account.');
            redirect(url('subscription'));
        }

        $stripeSubId = $sub['id'] ?? null;
        $priceId = $sub['items']['data'][0]['price']['id'] ?? null;
        $unitAmount = $sub['items']['data'][0]['price']['unit_amount'] ?? null;
        $currency = $sub['items']['data'][0]['price']['currency'] ?? ($sub['currency'] ?? global_currency()['code']);
        $latestInvoice = is_string($sub['latest_invoice'] ?? null) ? $sub['latest_invoice'] : null;

        // H4: the subscription must map to a plan on THIS site (by price), or already belong to this user.
        $plan = $this->resolvePlanByStripePrice($priceId);
        if (!$plan && $stripeSubId) {
            $stmt = db()->prepare("SELECT plan_id FROM subscriptions WHERE stripe_subscription_id = ? AND user_id = ? AND plan_id IS NOT NULL ORDER BY id ASC LIMIT 1");
            $stmt->execute([$stripeSubId, $user['id']]);
            $pid = $stmt->fetchColumn();
            if ($pid) {
                $plan = $this->getPlanById((int) $pid);
            }
        }
        if (!$plan) {
            $_SESSION['flash_error'] = t('Your Stripe subscription could not be matched to a plan on this site. Please contact support.');
            redirect(url('subscription'));
        }

        // Bind the observed price to this plan if it isn't bound yet, so future rechecks/webhooks
        // resolve authoritatively by price (and stop landing on the 'contact support' branch).
        if ($priceId && empty($plan['stripe_price_id'])) {
            db()->prepare("UPDATE subscription_plans SET stripe_price_id = ? WHERE id = ?")->execute([$priceId, $plan['id']]);
        }

        // An active subscription always has an invoice; a null one means the cycle hasn't been
        // invoiced yet. Grant only against a real invoice id so the idempotency key matches the
        // webhook's (no double-grant) and there is an actual payment to credit.
        if (!$latestInvoice) {
            $_SESSION['flash_error'] = t('Your subscription is still being set up on Stripe. Please try again in a minute.');
            redirect(url('subscription'));
        }

        // Persist the customer id now that we have a recognised subscription.
        db()->prepare("UPDATE users SET stripe_customer_id = ? WHERE id = ?")->execute([$customerId, $user['id']]);

        // M2: go through the SAME idempotent grant path so affiliate/CAPI/LTV are credited exactly
        // once (by whichever of {recheck, webhook} runs first for this invoice).
        $amount = ($unitAmount !== null) ? stripe_minor_to_major($unitAmount, $currency) : (float) $plan['amount'];
        $granted = $this->grantStripeRecurringAccess((int) $user['id'], $plan, $latestInvoice, $stripeSubId, $latestInvoice, $amount, $currency, 'Stripe recheck (manual)');

        $_SESSION['flash_success'] = $granted
            ? t('Subscription verified with Stripe — your access has been updated.')
            : t('Your subscription is already up to date.');
        redirect(url('subscription'));
    }

    public function stripeWebhook()
    {
        $payload = file_get_contents('php://input');
        $sigHeader = $_SERVER['HTTP_STRIPE_SIGNATURE'] ?? '';

        $stripe = new StripeService();

        if (!$stripe->verifyWebhook($payload, $sigHeader)) {
            http_response_code(400);
            exit();
        }

        $event = json_decode($payload, true);
        $type = $event['type'] ?? '';
        $obj = $event['data']['object'] ?? [];

        try {
            if ($type === 'checkout.session.completed') {
                if (($obj['mode'] ?? '') === 'subscription') {
                    // Recurring plan paid via a Stripe Payment Link.
                    $this->handlePaymentLinkSubscription($obj);
                } elseif (($obj['payment_status'] ?? '') === 'paid') {
                    $orderNumber = $obj['client_reference_id'] ?? '';
                    if (str_starts_with((string) $orderNumber, 'ORD-')) {
                        // Store order — finalize via the Store module (reliability backstop).
                        (new StoreController())->finalizeByOrderNumber($orderNumber, $obj['id'] ?? null, 'stripe');
                    } else {
                        // Existing one-time subscription checkout flow.
                        $this->updateSubscription($orderNumber, 'paid', $obj['id'], 'Confirmed by Stripe webhook', $obj);
                    }
                    self::keepPaymentIntent($orderNumber, $obj['payment_intent'] ?? null);
                }
            } elseif ($type === 'invoice.paid') {
                // Recurring renewal (the first invoice is skipped — granted on checkout above).
                $this->handleStripeInvoicePaid($obj);
            } elseif ($type === 'invoice.payment_failed') {
                // A renewal Stripe couldn't charge: the grace period, and an email to the member
                $this->handleStripePaymentFailed($obj);
            } elseif ($type === 'customer.subscription.updated' || $type === 'customer.subscription.deleted') {
                // Cancelled in Stripe's billing page, resumed, or ended after the last retry
                $this->handleStripeSubscriptionChange($obj, $type === 'customer.subscription.deleted');
            } elseif ($type === 'charge.refunded' || $type === 'charge.dispute.created') {
                // Revoke access + claw back commission on refund/chargeback.
                $this->handleStripeRefundOrDispute($obj, $type);
            }
        } catch (Throwable $e) {
            logSystemError('error', 'Stripe webhook (' . $type . '): ' . $e->getMessage(), __FILE__, __LINE__, $e->getTraceAsString());
            http_response_code(500); // Let Stripe retry genuine transient failures.
            exit();
        }

        http_response_code(200);
        exit();
    }

    // The payment intent of a one-time Stripe payment, so a refund of it (which names only the
    // payment intent) finds the order
    public static function keepPaymentIntent($orderNumber, $paymentIntent): void
    {
        if (!is_string($paymentIntent) || $paymentIntent === '' || !$orderNumber) {
            return;
        }
        $table = str_starts_with((string) $orderNumber, 'ORD-') ? 'orders' : 'subscriptions';
        db()->prepare("UPDATE $table SET stripe_payment_intent = ? WHERE order_number = ? AND stripe_payment_intent IS NULL")->execute([$paymentIntent, $orderNumber]);
    }

    // The member and plan a Stripe invoice is for: the member from the ids kept at the first payment,
    // the plan from the price the invoice charges (so it's the new one after a switch), else the plan
    // of the subscription's latest payment
    private function stripeInvoiceOwner(array $invoice): ?array
    {
        $subId = self::invoiceSubscription($invoice);
        $customerId = $invoice['customer'] ?? null;
        $row = null;
        if ($subId) {
            $stmt = db()->prepare("SELECT user_id, plan_id FROM subscriptions WHERE stripe_subscription_id = ? AND plan_id IS NOT NULL ORDER BY id DESC LIMIT 1");
            $stmt->execute([$subId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        }
        if (!$row && $customerId) {
            $stmt = db()->prepare("SELECT id AS user_id, plan_id FROM users WHERE stripe_customer_id = ? LIMIT 1");
            $stmt->execute([$customerId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        }
        if (!$row) {
            return null;
        }
        $line = self::invoicePlanLine($invoice);
        $paid = $line ? $this->resolvePlanByStripePrice(self::linePriceId($line)) : null;
        if ($paid) {
            $row['plan_id'] = $paid['id'];
        }
        return !empty($row['plan_id']) ? $row : null;
    }

    // The subscription a Stripe invoice is for (Stripe's API versions from 2025 keep it elsewhere)
    private static function invoiceSubscription(array $invoice): ?string
    {
        $s = $invoice['subscription'] ?? ($invoice['parent']['subscription_details']['subscription'] ?? null);
        if (is_array($s)) {
            $s = $s['id'] ?? null;
        }
        return is_string($s) && $s !== '' ? $s : null;
    }

    // The price of a Stripe invoice line or subscription item, wherever its API version keeps it
    private static function linePriceId(array $line): ?string
    {
        foreach ([$line['price'] ?? null, $line['plan'] ?? null, $line['pricing']['price_details']['price'] ?? null] as $p) {
            if (is_array($p)) {
                $p = $p['id'] ?? null;
            }
            if (is_string($p) && $p !== '') {
                return $p;
            }
        }
        return null;
    }

    // The line of a Stripe invoice for what's paid for from now on: the one that charges (an invoice
    // for a switch also has a line taking off the unused time of the old price), else the last
    private static function invoicePlanLine(array $invoice): ?array
    {
        $lines = $invoice['lines']['data'] ?? [];
        foreach ($lines as $l) {
            if ((int) ($l['amount'] ?? 0) > 0) {
                return $l;
            }
        }
        return $lines ? $lines[count($lines) - 1] : null;
    }

    // What the unused time of the old plan was worth on a Stripe invoice for a switch, and that plan
    private function invoiceCredit(array $invoice, string $currency): array
    {
        $minor = 0;
        $from = null;
        foreach ($invoice['lines']['data'] ?? [] as $l) {
            if ((int) ($l['amount'] ?? 0) < 0) {
                $minor -= (int) $l['amount'];
                $from = $from ?? $this->resolvePlanByStripePrice(self::linePriceId($l));
            }
        }
        return [$minor > 0 ? stripe_minor_to_major($minor, $currency) : 0.0, $from];
    }

    // A member moved to another plan: the activity log ($by: "The member" or "Stripe") and the
    // plan.changed webhook ($via: checkout, or stripe)
    private function planChanged(int $userId, ?array $from, ?array $to, float $credit, float $paid, string $currency, ?string $until, string $by, string $via): void
    {
        $u = User::find($userId);
        admin_log('plan.changed', ['user', $userId, $u['email'] ?? ('#' . $userId)], array_filter([
            'from' => $from['name'] ?? null,
            'to' => $to['name'] ?? null,
            'credit' => $credit > 0 ? $credit : null,
            'paid' => $paid,
            'currency' => strtoupper($currency),
            'access_until' => $until,
            'via' => $via === 'stripe' ? 'Stripe' : null,
            'by' => $by,
        ], fn($v) => $v !== null), 'system');
        Webhooks::event('plan.changed', [
            'user' => $u ? Webhooks::userData($u) : null,
            'from' => $from ? ['id' => (int) $from['id'], 'name' => $from['name']] : null,
            'to' => $to ? ['id' => (int) $to['id'], 'name' => $to['name']] : null,
            'credit' => ApiController::money($credit, $currency),
            'paid' => ApiController::money($paid, $currency),
            'access_until' => $until ? iso_date($until) : null,
            'via' => $via,
        ]);
    }

    // The member's Stripe subscription and the plan they want to move to, or ['error' => why not]
    private function stripeSwitchFor(int $planId): array
    {
        $uid = (int) auth()['id'];
        if (setting('billing_enabled', '1') !== '1' || setting('pricing_model', 'flexible') !== 'fixed') {
            return ['error' => t("Plans can't be changed here right now.")];
        }
        $p = db()->prepare("SELECT * FROM subscription_plans WHERE id = ? AND is_active = 1");
        $p->execute([$planId]);
        $plan = $p->fetch(PDO::FETCH_ASSOC);
        if (!$plan) {
            return ['error' => t('Invalid plan selected.')];
        }
        $subId = PlanChange::stripeSubscription($uid);
        if ($subId === null) {
            return ['error' => t("Your plan doesn't renew by itself with Stripe, so there's nothing to change there.")];
        }
        if (empty($plan['stripe_price_id']) || !payment_gateway_enabled('stripe')) {
            return ['error' => t('Your plan renews by itself with Stripe. To move to {plan}, turn off renewal in Manage billing first: your unused days then count toward it.', ['plan' => $plan['name']])];
        }
        $sub = (new StripeService())->getSubscription($subId);
        $item = $sub['items']['data'][0] ?? null;
        if (!$sub || !is_array($item) || empty($item['id'])) {
            return ['error' => t("Stripe didn't answer. Nothing was changed: please try again in a moment.")];
        }
        if (!in_array((string) ($sub['status'] ?? ''), ['active', 'trialing'], true)) {
            return ['error' => t("Your last payment didn't go through. Update your card in Manage billing, then try again.")];
        }
        if (self::linePriceId($item) === $plan['stripe_price_id']) {
            return ['error' => t("You're already on {plan}.", ['plan' => $plan['name']])];
        }
        $u = User::find($uid) ?: [];
        $cur = !empty($u['plan_id']) ? $this->getPlanById((int) $u['plan_id']) : null;
        return ['plan' => $plan, 'current' => $cur, 'sub' => $subId, 'item' => (string) $item['id'],
            'customer' => (string) (is_array($sub['customer'] ?? null) ? ($sub['customer']['id'] ?? '') : ($sub['customer'] ?? ($u['stripe_customer_id'] ?? ''))),
            'expires_at' => $u['expires_at'] ?? null];
    }

    // GET subscription/change/preview?plan_id=: what moving to that plan through Stripe charges now,
    // from Stripe itself, for the window that asks before the switch
    public function stripeChangePreview()
    {
        header('Content-Type: application/json; charset=utf-8');
        $out = function (array $data) {
            echo json_encode($data, JSON_UNESCAPED_UNICODE);
            exit;
        };
        if (!rate_limit_hit('stripe-preview:' . (int) auth()['id'], 30, 600)) {
            http_response_code(429);
            $out(['error' => t('Too many tries. Please wait a few minutes.')]);
        }
        $ctx = $this->stripeSwitchFor((int) ($_GET['plan_id'] ?? 0));
        if (isset($ctx['error'])) {
            $out(['error' => $ctx['error']]);
        }
        $when = time();
        $inv = (new StripeService())->previewPriceChange($ctx['customer'], $ctx['sub'], $ctx['item'], (string) $ctx['plan']['stripe_price_id'], $when);
        // The switch charges what this showed, if it's made within 10 minutes
        $_SESSION['stripe_change'] = ['plan_id' => (int) $ctx['plan']['id'], 'at' => $when];
        $name = $ctx['current']['name'] ?? t('your plan');
        if (!$inv) {
            $out(['text' => t("Stripe charges the difference for the rest of this period now, less the part of {current} you haven't used, and renews at the new price.", ['current' => $name])]);
        }
        $cur = strtoupper((string) ($inv['currency'] ?? default_currency()['code']));
        $due = stripe_minor_to_major((int) $inv['amount_due'], $cur);
        $renews = null;
        foreach ($inv['lines']['data'] ?? [] as $l) {
            if (self::linePriceId($l) === $ctx['plan']['stripe_price_id'] && !empty($l['period']['end'])) {
                $renews = max($renews ?? 0, (int) $l['period']['end']);
            }
        }
        $text = $due > 0
            ? t("You pay {amount} now: {plan} for the rest of this period, less the part of {current} you haven't used.", ['amount' => format_currency($due, $cur), 'plan' => $ctx['plan']['name'], 'current' => $name])
            : t("Nothing to pay now: the part of {current} you haven't used covers it, and Stripe keeps what's left toward your next payments.", ['current' => $name]);
        if ($renews) {
            $text .= ' ' . t('Then it renews at {price} on {date}.', ['price' => format_currency((float) $ctx['plan']['amount'], default_currency()['code']), 'date' => local_date(date('Y-m-d H:i:s', $renews), 'j M Y')]);
        }
        $out(['text' => $text, 'due' => format_currency($due, $cur), 'free' => $due <= 0]);
    }

    // POST subscription/change: a member whose plan renews by itself with Stripe moves to another plan
    // sold through Stripe. Stripe charges the difference for the rest of the period now, with the
    // unused part of the current plan taken off, and renews at the new price. If that payment fails
    // nothing changes, and paying Stripe's invoice finishes the switch.
    public function stripeChange()
    {
        $uid = (int) auth()['id'];
        $ctx = $this->stripeSwitchFor((int) ($_POST['plan_id'] ?? 0));
        if (isset($ctx['error'])) {
            redirect_with(url('subscription'), 'error', $ctx['error']);
        }
        if (!rate_limit_hit('stripe-change:' . $uid, 10, 3600)) {
            redirect_with(url('subscription'), 'error', t('Too many tries. Please wait a few minutes.'));
        }
        $seen = $_SESSION['stripe_change'] ?? null;
        unset($_SESSION['stripe_change']);
        $when = is_array($seen) && (int) $seen['plan_id'] === (int) $ctx['plan']['id'] && time() - (int) $seen['at'] < 600 ? (int) $seen['at'] : null;
        $res = (new StripeService())->changeSubscriptionPrice($ctx['sub'], $ctx['item'], (string) $ctx['plan']['stripe_price_id'], $when);
        if (!$res || isset($res['error']) || empty($res['id'])) {
            logSystemError('warning', 'Stripe plan change for user ' . $uid . ': ' . substr((string) json_encode($res['error'] ?? $res), 0, 500), __FILE__, __LINE__);
            redirect_with(url('subscription'), 'error', t("Stripe couldn't change your plan just now. Nothing was charged: please try again in a moment."));
        }
        $inv = is_array($res['latest_invoice'] ?? null) ? $res['latest_invoice'] : [];
        if (!empty($res['pending_update'])) {
            // The payment didn't go through, so Stripe kept the plan as it was
            $url = (string) ($inv['hosted_invoice_url'] ?? '');
            $_SESSION['switch_pay'] = ['plan' => $ctx['plan']['name'], 'url' => str_starts_with($url, 'https://') ? $url : ''];
            redirect(url('subscription'));
        }
        db()->prepare("UPDATE users SET plan_id = ? WHERE id = ?")->execute([$ctx['plan']['id'], $uid]);
        $cur = strtoupper((string) ($inv['currency'] ?? default_currency()['code']));
        [$credit] = $this->invoiceCredit($inv, $cur);
        $this->planChanged($uid, $ctx['current'], $ctx['plan'], (float) $credit, isset($inv['amount_paid']) ? stripe_minor_to_major((int) $inv['amount_paid'], $cur) : 0.0,
            $cur, $ctx['expires_at'], 'The member', 'stripe');
        redirect_with(url('subscription'), 'success', t("You're now on {plan}. Stripe charged the difference for the rest of this period, and renews it at the new price.", ['plan' => $ctx['plan']['name']]));
    }

    // A renewal Stripe couldn't charge. Stripe tries again over the next days (its own retry
    // settings). On the first failure of a period the member keeps access for the grace period
    // (Settings > Pricing; grace_from keeps the date their paid access really ended) and is
    // emailed how to pay. Each failed try is in the activity log and sends payment.failed.
    private function handleStripePaymentFailed($invoice)
    {
        if (($invoice['billing_reason'] ?? '') === 'subscription_create') {
            return; // a first payment that fails gives no access to keep
        }
        $owner = $this->stripeInvoiceOwner($invoice);
        if (!$owner) {
            return;
        }
        $userId = (int) $owner['user_id'];
        $graceDays = max(0, min(60, (int) setting('billing_grace_days', '7')));

        $db = db();
        $db->beginTransaction();
        try {
            $s = $db->prepare("SELECT expires_at, grace_from, payment_failed_at FROM users WHERE id = ? FOR UPDATE");
            $s->execute([$userId]);
            $before = $s->fetch(PDO::FETCH_ASSOC);
            if (!$before) {
                $db->commit();
                return;
            }
            $first = empty($before['payment_failed_at']);
            if ($first && $graceDays > 0 && !empty($before['expires_at']) && empty($before['grace_from'])) {
                // expires_at first: MySQL sets columns left to right, with the new values
                $db->prepare("UPDATE users SET expires_at = DATE_ADD(GREATEST(expires_at, NOW()), INTERVAL ? DAY), grace_from = ? WHERE id = ?")
                    ->execute([$graceDays, $before['expires_at'], $userId]);
            }
            $db->prepare("UPDATE users SET payment_failed_at = NOW() WHERE id = ?")->execute([$userId]);
            $db->commit();
        } catch (Throwable $e) {
            $db->rollBack();
            throw $e;
        }

        $u = User::find($userId);
        $plan = $this->getPlanById((int) $owner['plan_id']);
        $currency = strtoupper((string) ($invoice['currency'] ?? global_currency()['code']));
        $amount = isset($invoice['amount_due']) ? stripe_minor_to_major($invoice['amount_due'], $currency) : (float) ($plan['amount'] ?? 0);
        $payUrl = !empty($invoice['hosted_invoice_url']) && str_starts_with((string) $invoice['hosted_invoice_url'], 'https://')
            ? $invoice['hosted_invoice_url'] : url('subscription');
        $attempt = (int) ($invoice['attempt_count'] ?? 1);
        if ($first && $u) {
            // The values in the email (the date) in the member's own language, as its template is
            with_locale(user_locale($u), function () use ($u, $plan, $amount, $currency, $payUrl) {
                send_template_mail_bg($u['email'], 'payment_failed', [
                    'name' => $u['name'],
                    'plan_name' => $plan['name'] ?? 'Pro',
                    'amount' => format_currency($amount, $currency),
                    'access_until' => local_date($u['expires_at'], 'j M Y', $u),
                    'pay_url' => $payUrl,
                ]);
            });
        }
        admin_log('payment.failed', ['user', $userId, $u['email'] ?? ('#' . $userId)],
            ['amount' => $amount, 'currency' => $currency, 'attempt' => $attempt, 'access_until' => $u['expires_at'] ?? null, 'by' => 'Stripe'], 'system');
        Webhooks::event('payment.failed', [
            'user' => $u ? Webhooks::userData($u) : null,
            'plan' => $plan ? ['id' => (int) $plan['id'], 'name' => $plan['name']] : null,
            'amount' => ['amount' => $amount, 'currency' => $currency],
            'attempt' => $attempt,
            'next_attempt' => !empty($invoice['next_payment_attempt']) ? gmdate('c', (int) $invoice['next_payment_attempt']) : null,
            'invoice' => $invoice['id'] ?? null,
            'pay_url' => $payUrl,
        ]);
    }

    // A Stripe subscription cancelled in Stripe's billing page (it stops at the end of the period),
    // resumed, or ended (cancelled now, or after the last failed retry). Only the member's current
    // subscription counts: an old one ending changes nothing.
    private function handleStripeSubscriptionChange($sub, bool $deleted)
    {
        $subId = (string) ($sub['id'] ?? '');
        if ($subId === '') {
            return;
        }
        $s = db()->prepare("SELECT user_id FROM subscriptions WHERE stripe_subscription_id = ? ORDER BY id DESC LIMIT 1");
        $s->execute([$subId]);
        $userId = (int) $s->fetchColumn();
        if (!$userId) {
            return;
        }
        $s = db()->prepare("SELECT stripe_subscription_id FROM subscriptions WHERE user_id = ? AND stripe_subscription_id IS NOT NULL ORDER BY id DESC LIMIT 1");
        $s->execute([$userId]);
        if ((string) $s->fetchColumn() !== $subId) {
            return;
        }
        $u = User::find($userId);
        if (!$u) {
            return;
        }
        $status = (string) ($sub['status'] ?? '');
        if ($deleted) {
            // The grace period ends with it: access goes back to what was paid for (or now)
            db()->prepare("UPDATE users SET expires_at = IF(grace_from IS NOT NULL, LEAST(expires_at, GREATEST(grace_from, NOW())), expires_at),
                grace_from = NULL, payment_failed_at = NULL, auto_renew = 0 WHERE id = ?")->execute([$userId]);
            admin_log('subscription.ended', ['user', $userId, $u['email']], ['by' => 'Stripe', 'stripe_status' => $status], 'system');
            return;
        }
        $renews = empty($sub['cancel_at_period_end']) && in_array($status, ['active', 'trialing', 'past_due'], true);
        if ($renews !== ((int) $u['auto_renew'] === 1)) {
            db()->prepare("UPDATE users SET auto_renew = ? WHERE id = ?")->execute([$renews ? 1 : 0, $userId]);
            admin_log($renews ? 'subscription.resumed' : 'subscription.cancelled', ['user', $userId, $u['email']], ['by' => 'Stripe'], 'system');
        }
        // Moved to another plan in Stripe's billing page: the plan follows the price it renews at
        $priceId = $renews && is_array($sub['items']['data'][0] ?? null) ? self::linePriceId($sub['items']['data'][0]) : null;
        $plan = $priceId ? $this->resolvePlanByStripePrice($priceId) : null;
        if ($plan && (int) $plan['id'] !== (int) $u['plan_id']) {
            $from = !empty($u['plan_id']) ? $this->getPlanById((int) $u['plan_id']) : null;
            db()->prepare("UPDATE users SET plan_id = ? WHERE id = ?")->execute([$plan['id'], $userId]);
            $this->planChanged($userId, $from, $plan, 0.0, 0.0, strtoupper((string) ($sub['currency'] ?? default_currency()['code'])), $u['expires_at'], 'Stripe', 'stripe');
        }
    }

    private function getPlanById($id)
    {
        $stmt = db()->prepare("SELECT * FROM subscription_plans WHERE id = ?");
        $stmt->execute([$id]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    // Resolve an active plan from the Stripe Price id actually paid (authoritative; immune to a
    // forged client_reference_id and to coupon discounts).
    private function resolvePlanByStripePrice($priceId)
    {
        if (empty($priceId)) {
            return null;
        }
        $stmt = db()->prepare("SELECT * FROM subscription_plans WHERE stripe_price_id = ? AND is_active = 1 LIMIT 1");
        $stmt->execute([$priceId]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    // First payment of a recurring Payment Link subscription.
    // The Subscribe link passed client_reference_id as "{userId}:{planId}".
    private function handlePaymentLinkSubscription($session)
    {
        if (($session['payment_status'] ?? '') !== 'paid') {
            return;
        }
        $ref = $session['client_reference_id'] ?? '';
        if (strpos($ref, ':') === false) {
            return; // Not our Payment Link format.
        }
        [$uid, $claimedPlanId] = array_pad(explode(':', $ref, 2), 2, 0);
        $uid = (int) $uid;
        $user = $uid ? User::find($uid) : null;
        if (!$user) {
            return;
        }

        // H2: the Stripe-verified paying email must match the claimed account, or we do not grant.
        $paidEmail = strtolower(trim($session['customer_details']['email'] ?? ($session['customer_email'] ?? '')));
        if ($paidEmail === '' || $paidEmail !== strtolower(trim($user['email']))) {
            logSystemError('warning', "Stripe Payment Link email mismatch for uid {$uid} (paid: {$paidEmail})", __FILE__, __LINE__);
            return;
        }

        // L1: amount in the actual charge currency (zero-decimal aware).
        $currency = $session['currency'] ?? global_currency()['code'];
        $amount = isset($session['amount_total']) ? stripe_minor_to_major($session['amount_total'], $currency) : null;

        // H1: resolve the plan from the price ACTUALLY paid, not the claimed planId.
        $stripe = new StripeService();
        $priceId = $stripe->getSessionLinePriceId($session['id']);
        $plan = $this->resolvePlanByStripePrice($priceId);

        if (!$plan) {
            // No price binding yet: fall back to the claimed plan, but only if it is a currently
            // sold recurring plan AND the amount paid is plausible for it (anti gross-escalation).
            $claimed = $this->getPlanById((int) $claimedPlanId);
            if (!$claimed || (int) $claimed['is_active'] !== 1 || empty($claimed['payment_link_url'])) {
                logSystemError('warning', "Stripe Payment Link: unresolved/invalid plan (price {$priceId}, claimed {$claimedPlanId})", __FILE__, __LINE__);
                return;
            }
            // Anti gross-escalation floor — but skip it when Stripe reports a real discount on this
            // session (a legitimate >90%-off promo would otherwise fall below the floor and the
            // genuine customer would be silently denied). The discount is read from the
            // signature-verified session, so it cannot be forged.
            $hasDiscount = !empty($session['total_details']['amount_discount']);
            if (!$hasDiscount && $amount !== null && ($amount + 0.01) < ((float) $claimed['amount'] * 0.10)) {
                logSystemError('warning', "Stripe Payment Link amount {$amount} too low for claimed plan {$claimedPlanId}", __FILE__, __LINE__);
                return;
            }
            $plan = $claimed;
            // Bind the paid price to this plan so future payments resolve authoritatively.
            if ($priceId && empty($plan['stripe_price_id'])) {
                db()->prepare("UPDATE subscription_plans SET stripe_price_id = ? WHERE id = ?")->execute([$priceId, $plan['id']]);
            }
        }

        if ($amount === null) {
            $amount = (float) $plan['amount'];
        }

        // Pin the customer id only now that the payer identity is verified.
        $customerId = $session['customer'] ?? null;
        if ($customerId) {
            db()->prepare("UPDATE users SET stripe_customer_id = ? WHERE id = ?")->execute([$customerId, $uid]);
        }

        $invoiceId = $session['invoice'] ?? null;
        $subId = $session['subscription'] ?? null;

        // A subscription-mode Checkout Session can report a null invoice on the session object.
        // Backfill the first invoice id from the subscription so a later refund/dispute (which
        // carries charge.invoice) can map back to this row and claw access/commission back.
        if (!$invoiceId && $subId) {
            $subObj = $stripe->getSubscription($subId);
            $backfilled = $subObj['latest_invoice'] ?? null;
            if (is_string($backfilled) && $backfilled !== '') {
                $invoiceId = $backfilled;
            }
        }

        $this->grantStripeRecurringAccess($uid, $plan, $session['id'], $subId, $invoiceId, $amount, $currency, 'Stripe recurring (first payment)');
    }

    // Renewal invoices. Mapped back to the user/plan via the IDs captured on first payment.
    private function handleStripeInvoicePaid($invoice)
    {
        // The very first invoice is already granted via checkout.session.completed.
        if (($invoice['billing_reason'] ?? '') === 'subscription_create') {
            return;
        }
        $invoiceId = $invoice['id'] ?? null;
        if (!$invoiceId) {
            return;
        }
        $subId = self::invoiceSubscription($invoice);

        // The member, and the plan of the price this invoice charges
        $row = $this->stripeInvoiceOwner($invoice);
        if (!$row) {
            return;
        }
        $plan = $this->getPlanById((int) $row['plan_id']);
        if (!$plan) {
            return;
        }

        $currency = $invoice['currency'] ?? global_currency()['code'];
        $amount = isset($invoice['amount_paid']) ? stripe_minor_to_major($invoice['amount_paid'], $currency) : (float) $plan['amount'];
        $line = self::invoicePlanLine($invoice);
        $periodEnd = $line['period']['end'] ?? null;
        $periodEnd = is_numeric($periodEnd) ? (int) $periodEnd : null;

        if (($invoice['billing_reason'] ?? '') === 'subscription_update') {
            // A switch to another plan (here or in Stripe's billing page): the difference for the rest
            // of the period, so no days are added, and the member is on the plan now paid for
            if ($amount <= 0) {
                // A cheaper plan: nothing was charged (Stripe keeps the rest as credit), nothing to record
                db()->prepare("UPDATE users SET plan_id = ? WHERE id = ?")->execute([$plan['id'], (int) $row['user_id']]);
                return;
            }
            [$credit, $from] = $this->invoiceCredit($invoice, (string) $currency);
            $this->grantStripeRecurringAccess((int) $row['user_id'], $plan, $invoiceId, $subId, $invoiceId, $amount, $currency, 'Stripe plan change', $periodEnd,
                0, $credit > 0 ? $credit : null, $from['name'] ?? null);
            return;
        }
        $this->grantStripeRecurringAccess((int) $row['user_id'], $plan, $invoiceId, $subId, $invoiceId, $amount, $currency, 'Stripe recurring renewal', $periodEnd);
    }

    // Extends the user's access by the plan's duration (or $days: 0 for a switch, which pays for the
    // rest of the period) and records an audit row, with the credit a switch took off.
    // Idempotent: skips if this invoice / session was already processed.
    private function grantStripeRecurringAccess($userId, $plan, $paymentId, $stripeSubId, $stripeInvoiceId, $amount, $currency, $description, ?int $periodEnd = null, ?int $days = null, ?float $credit = null, ?string $creditNote = null)
    {
        if ($days === null) {
            $days = (int) ($plan['duration_days'] ?? 0);
            if ($days <= 0) {
                // A recurring plan misconfigured with no duration would otherwise create a 'paid' row that
                // grants zero access. Default to 30 days (typical cycle) so a paying customer is never left
                // empty-handed, and flag it so the admin fixes the plan.
                $days = 30;
                logSystemError('warning', "Recurring plan {$plan['id']} has no duration_days; defaulted grant to 30 days", __FILE__, __LINE__);
            }
        }
        $orderNumber = ($stripeInvoiceId ?: $paymentId);

        $db = db();
        $subscriptionId = 0;

        // Atomic grant: the idempotency INSERT (dedup marker + audit row) and the entitlement UPDATE
        // commit together. A crash between them can no longer leave a 'paid' row with no access —
        // either both land or both roll back and Stripe's retry re-runs cleanly. The INSERT trips a
        // UNIQUE key (stripe_invoice_id / order_number) on a duplicate delivery and we treat it as
        // already-processed.
        $db->beginTransaction();
        try {
            $insert = $db->prepare("INSERT INTO subscriptions (user_id, plan_id, plan_name, amount, currency_code, duration_days, status, status_description, order_number, payment_id, stripe_subscription_id, stripe_invoice_id, credit_amount, credit_note) VALUES (?, ?, ?, ?, ?, ?, 'paid', ?, ?, ?, ?, ?, ?, ?)");
            $insert->execute([$userId, $plan['id'], $plan['name'], $amount, strtoupper((string) $currency), $days, $description, $orderNumber, $paymentId, $stripeSubId, $stripeInvoiceId,
                $credit, $creditNote !== null ? mb_substr($creditNote, 0, 190) : null]);
            $subscriptionId = (int) $db->lastInsertId();

            // Atomic, race-free extension from max(current expiry, now). After a failed try, from the
            // date paid access ended (grace_from), not from the end of the grace period. Never short
            // of the end of the period Stripe charged for. expires_at first: MySQL sets columns left
            // to right, with the new values.
            $db->prepare("UPDATE users SET expires_at = GREATEST(DATE_ADD(COALESCE(grace_from, GREATEST(COALESCE(expires_at, NOW()), NOW())), INTERVAL ? DAY),
                    COALESCE(FROM_UNIXTIME(?), NOW()), NOW()),
                    grace_from = NULL, payment_failed_at = NULL, auto_renew = 1, plan_id = ?, customer_value = customer_value + ? WHERE id = ?")
                ->execute([$days, $periodEnd, $plan['id'], (float) $amount, $userId]);

            // Stamp the audit row's expiry from the user's now-updated value, inside the same
            // transaction so concurrent grants (serialized by the users row lock) each record their
            // own resulting expiry rather than a later grant's value.
            $db->prepare("UPDATE subscriptions s JOIN users u ON u.id = ? SET s.expires_at = u.expires_at WHERE s.id = ?")
                ->execute([$userId, $subscriptionId]);

            $db->commit();
        } catch (PDOException $e) {
            $db->rollBack();
            if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
                return false; // Already processed (duplicate invoice/session).
            }
            throw $e;
        }

        if (Tax::on('plan')) {
            $place = Tax::memberPlace((int) $userId);
            if ($place['country'] === '') {
                $was = db()->prepare("SELECT tax_country FROM subscriptions WHERE user_id = ? AND tax_country IS NOT NULL AND id <> ? ORDER BY id DESC LIMIT 1");
                $was->execute([$userId, $subscriptionId]);
                $place['country'] = (string) $was->fetchColumn();
            }
            $t = Tax::rate('plan', $place['country'] ?: null, $place['tax_id']);
            $t['included'] = true;
            $part = Tax::split((float) $amount, $t, (string) $currency)['tax'];
            if ($part > 0 || $t['reverse']) {
                db()->prepare("UPDATE subscriptions SET tax_amount = ?, tax_rate = ?, tax_name = ?, tax_country = ?, tax_included = 1 WHERE id = ?")
                    ->execute([$part, $t['rate'], $t['name'], $t['country'], $subscriptionId]);
            }
        }
        Invoices::forPayment($orderNumber);

        $paid = db()->prepare("SELECT * FROM subscriptions WHERE id = ?");
        $paid->execute([$subscriptionId]);
        if ($paidRow = $paid->fetch(PDO::FETCH_ASSOC)) {
            Webhooks::event('payment.succeeded', ApiController::paymentData($paidRow) + ['user' => Webhooks::userById((int) $userId), 'recurring' => true]);
        }

        // Per-plan opt-in: credit affiliate commission + server-side conversion tracking each cycle.
        // Run after commit — it makes external CAPI HTTP calls and must not hold a DB lock.
        if (!empty($plan['recurring_tracking'])) {
            $this->recordRecurringTracking($userId, $subscriptionId, (float) $amount, $orderNumber);
        }

        return true;
    }

    // Reverse a refunded or disputed recurring charge: revoke the access it granted and claw back
    // the (unpaid) affiliate commission, mapped via the invoice stored at grant time.
    private function handleStripeRefundOrDispute($obj, $type)
    {
        $charge = $obj;
        if ($type === 'charge.dispute.created') {
            $stripe = new StripeService();
            $charge = !empty($obj['charge']) ? $stripe->getCharge($obj['charge']) : null;
        } elseif (empty($obj['refunded'])) {
            return; // Partial refund — leave access in place.
        }
        if (!$charge) {
            return;
        }

        $invoiceId = $charge['invoice'] ?? null;
        $intent = is_string($charge['payment_intent'] ?? null) ? $charge['payment_intent'] : null;
        $row = null;
        if ($invoiceId) {
            $stmt = db()->prepare("SELECT id, user_id, duration_days, amount, order_number FROM subscriptions WHERE stripe_invoice_id = ? AND status = 'paid' LIMIT 1");
            $stmt->execute([$invoiceId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        } elseif ($intent) {
            // A one-time payment: a plan, or else a store order
            $stmt = db()->prepare("SELECT id, user_id, duration_days, amount, order_number FROM subscriptions WHERE stripe_payment_intent = ? AND status = 'paid' LIMIT 1");
            $stmt->execute([$intent]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
            if (!$row) {
                $this->refundStoreOrder($intent, $type);
                return;
            }
        }
        if (!$row) {
            return;
        }
        $invoiceId = $invoiceId ?: $row['order_number']; // one-time commissions carry the order number

        $userId = (int) $row['user_id'];
        $days = (int) $row['duration_days'];

        if ($days > 0) {
            db()->prepare("UPDATE users SET expires_at = DATE_SUB(expires_at, INTERVAL ? DAY) WHERE id = ? AND expires_at IS NOT NULL")
                ->execute([$days, $userId]);
        }
        db()->prepare("UPDATE users SET customer_value = GREATEST(0, customer_value - ?) WHERE id = ?")
            ->execute([(float) $row['amount'], $userId]);
        db()->prepare("UPDATE subscriptions SET status = ?, status_description = ? WHERE id = ?")
            ->execute([($type === 'charge.dispute.created' ? 'disputed' : 'refunded'), 'Reversed via ' . $type, $row['id']]);
        // Claw back unpaid affiliate commission tied to this charge.
        db()->prepare("DELETE FROM affiliate_earnings WHERE source_invoice_id = ? AND payout_id IS NULL")
            ->execute([$invoiceId]);
        Coupons::release('plan', $row['order_number']);
        Invoices::refunded('plan', (string) $row['order_number'], $type === 'charge.dispute.created' ? 'disputed' : 'refunded');
        $gone = db()->prepare("SELECT * FROM subscriptions WHERE id = ?");
        $gone->execute([$row['id']]);
        $who = User::find($userId);
        admin_log($type === 'charge.dispute.created' ? 'payment.disputed' : 'payment.refunded',
            ['payment', $row['id'], $who['email'] ?? ('#' . $userId)], ['amount' => (float) $row['amount'], 'days_taken_back' => $days, 'by' => 'Stripe'], 'system');
        if ($goneRow = $gone->fetch(PDO::FETCH_ASSOC)) {
            Webhooks::event('payment.refunded', ApiController::paymentData($goneRow) + ['user' => Webhooks::userById($userId),
                'reason' => $type === 'charge.dispute.created' ? 'dispute' : 'refund']);
        }
    }

    // A store order paid once with Stripe, refunded in full or disputed: marked so, its code given back
    private function refundStoreOrder(string $intent, string $type): void
    {
        $s = db()->prepare("SELECT * FROM orders WHERE stripe_payment_intent = ? AND status = 'paid' LIMIT 1");
        $s->execute([$intent]);
        $order = $s->fetch(PDO::FETCH_ASSOC);
        if (!$order) {
            return;
        }
        $status = $type === 'charge.dispute.created' ? 'disputed' : 'refunded';
        db()->prepare("UPDATE orders SET status = ?, status_description = ? WHERE id = ? AND status = 'paid'")->execute([$status, 'Reversed via ' . $type, $order['id']]);
        Coupons::release('store', $order['order_number']);
        Invoices::refunded('store', (string) $order['order_number'], $status);
        admin_log($status === 'disputed' ? 'payment.disputed' : 'payment.refunded', ['order', $order['id'], $order['order_number']],
            ['amount' => (float) $order['total'], 'currency' => $order['currency_code'], 'by' => 'Stripe'], 'system');
        $order['status'] = $status;
        Webhooks::event('order.refunded', ApiController::orderData($order, true) + ['reason' => $status === 'disputed' ? 'dispute' : 'refund']);
    }

    // Server-side conversion tracking + affiliate commission for a recurring payment.
    // No client-side ($_SESSION) pixel here — a webhook has no browser session; CAPI covers it.
    private function recordRecurringTracking($userId, $subscriptionId, $amount, $orderNumber)
    {
        $stmt = db()->prepare("SELECT name, email, affiliate_id, tracking_ok FROM users WHERE id = ?");
        $stmt->execute([$userId]);
        $u = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$u) {
            return;
        }
        $trackingOk = (string) $u['tracking_ok'] !== '0';
        $paidRow = db()->prepare("SELECT currency_code, tax_amount FROM subscriptions WHERE id = ?");
        $paidRow->execute([$subscriptionId]);
        $paidRow = $paidRow->fetch(PDO::FETCH_ASSOC) ?: [];
        $currency = row_currency($paidRow);

        $purchaseData = [
            'value' => (float) $amount,
            'currency' => $currency,
            'order_id' => $orderNumber,
        ];
        $nameParts = explode(' ', trim($u['name']));
        $userData = [
            'email' => $u['email'],
            'fn' => $nameParts[0] ?? '',
            'ln' => count($nameParts) > 1 ? $nameParts[count($nameParts) - 1] : '',
            'is_paid' => true,
        ];
        if ($trackingOk && function_exists('send_meta_capi_event')) {
            send_meta_capi_event('Purchase', $purchaseData, $userData);
        }
        if ($trackingOk && function_exists('send_tiktok_capi_event')) {
            send_tiktok_capi_event('PlaceAnOrder', $purchaseData, $userData);
        }

        // Affiliate commission — skip self-referral.
        if (setting('affiliate_enabled', '1') === '1' && !empty($u['affiliate_id']) && (int) $u['affiliate_id'] !== (int) $userId) {
            $affiliateId = $u['affiliate_id'];
            $stmt = db()->prepare("SELECT expires_at FROM users WHERE id = ?");
            $stmt->execute([$affiliateId]);
            $affiliateExpiry = $stmt->fetchColumn();
            $isAffiliatePro = ($affiliateExpiry && strtotime($affiliateExpiry) > time());

            $commissionRate = (float) setting($isAffiliatePro ? 'affiliate_rate_pro' : 'affiliate_rate_free', $isAffiliatePro ? '30' : '10');
            $commissionBase = (float) $amount - (float) ($paidRow['tax_amount'] ?? 0); // tax isn't the seller's to share
            if ($commissionRate > 0 && $commissionBase > 0) {
                $commissionAmount = ($commissionBase * $commissionRate) / 100;
                db()->prepare("INSERT INTO affiliate_earnings (affiliate_id, referred_user_id, transaction_amount, commission_rate, commission_amount, currency_code, source_invoice_id) VALUES (?, ?, ?, ?, ?, ?, ?)")
                    ->execute([$affiliateId, $userId, $amount, $commissionRate, $commissionAmount, $currency, $orderNumber]);
            }
        }
    }

    public static function checkExpirations()
    {
        if (setting('billing_enabled', '1') !== '1') {
            return;
        }
        $db = db();
        $appName = setting('app_name', 'LaunchX');
        $billingUrl = url('subscription');

        // 1. Warning: 3 days before expiry
        // We look for users where expires_at is between 2.5 and 3.5 days from now, and haven't been notified in the last 7 days.
        // Not to a member whose Stripe subscription renews by itself, unless its payment failed (a
        // day after the failure email at the soonest). On a free trial, the trial's own email.
        $stmt = $db->prepare("
            SELECT u.*, p.name as plan_name,
                (u.trial_used_at IS NOT NULL AND NOT EXISTS (SELECT 1 FROM subscriptions s WHERE s.user_id = u.id AND s.status = 'paid' AND s.created_at >= u.trial_used_at)) AS in_trial
            FROM users u
            LEFT JOIN subscription_plans p ON u.plan_id = p.id
            WHERE u.expires_at IS NOT NULL
            AND u.expires_at BETWEEN DATE_ADD(NOW(), INTERVAL 2 DAY) AND DATE_ADD(NOW(), INTERVAL 4 DAY)
            AND (u.expiry_notice_sent_at IS NULL OR u.expiry_notice_sent_at < DATE_SUB(u.expires_at, INTERVAL 5 DAY))
            AND (u.auto_renew = 0 OR u.payment_failed_at IS NOT NULL)
            AND (u.payment_failed_at IS NULL OR u.payment_failed_at < DATE_SUB(NOW(), INTERVAL 1 DAY))
        ");
        $stmt->execute();
        $warningUsers = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($warningUsers as $user) {
            // The values in each email (its dates) in the member's own language, as its template is
            with_locale(user_locale($user), function () use ($user, $appName, $billingUrl) {
                $until = local_date($user['expires_at'], 'j M Y', $user);
                if (!empty($user['payment_failed_at'])) {
                    send_template_mail_bg($user['email'], 'payment_retry_reminder', [
                        'name' => $user['name'],
                        'plan_name' => $user['plan_name'] ?? 'Pro',
                        'access_until' => $until,
                        'pay_url' => $billingUrl,
                    ]);
                } elseif ((int) $user['in_trial'] === 1) {
                    send_template_mail_bg($user['email'], 'trial_ending', [
                        'name' => $user['name'],
                        'plan_name' => $user['plan_name'] ?? $appName,
                        'days_left' => (string) max(1, (int) ceil((strtotime($user['expires_at']) - time()) / 86400)),
                        'access_until' => $until,
                        'billing_url' => $billingUrl,
                    ]);
                } else {
                    send_template_mail_bg($user['email'], 'plan_expiry_warning', [
                        'name' => $user['name'],
                        'plan_name' => $user['plan_name'] ?? 'Pro',
                        'billing_url' => $billingUrl
                    ]);
                }
            });
            $db->prepare("UPDATE users SET expiry_notice_sent_at = NOW() WHERE id = ?")->execute([$user['id']]);
        }

        // 2. Notification: Just expired
        // We look for users where expires_at < now, haven't been notified of expiration yet for this cycle.
        $stmt = $db->prepare("
            SELECT u.*, p.name as plan_name 
            FROM users u 
            LEFT JOIN subscription_plans p ON u.plan_id = p.id
            WHERE u.expires_at IS NOT NULL
            AND u.expires_at < NOW()
            AND (u.expired_notice_sent_at IS NULL OR u.expired_notice_sent_at < u.expires_at)
            AND NOT (u.auto_renew = 1 AND u.payment_failed_at IS NULL AND u.expires_at > DATE_SUB(NOW(), INTERVAL 1 DAY))
        ");
        $stmt->execute();
        $expiredUsers = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($expiredUsers as $user) {
            with_locale(user_locale($user), function () use ($user, $billingUrl) {
                send_template_mail_bg($user['email'], 'plan_expired', [
                    'name' => $user['name'],
                    'plan_name' => $user['plan_name'] ?? 'Pro',
                    'billing_url' => $billingUrl
                ]);
            });
            $db->prepare("UPDATE users SET expired_notice_sent_at = NOW(), grace_from = NULL, payment_failed_at = NULL WHERE id = ?")->execute([$user['id']]);
            Webhooks::event('subscription.expired', Webhooks::userData($user) + ['plan_name' => $user['plan_name']]);
        }

        return count($warningUsers) + count($expiredUsers);
    }
}
