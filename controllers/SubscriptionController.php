<?php

class SubscriptionController
{
    public function index()
    {
        if (setting('billing_enabled', '1') !== '1') {
            redirect(url('dashboard'));
        }
        $userId = auth()['id'];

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

        // Sync results logic: Webhooks handle regular updates, 
        // but we'll manually check the outcome on index load for recently triggered payments
        // if user just returned from payment portal.


        // Get user expiry from users table
        $stmt = db()->prepare("SELECT expires_at FROM users WHERE id = ?");
        $stmt->execute([$userId]);
        $expiresAt = $stmt->fetchColumn();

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

        view('subscription/index', [
            'expiresAt' => $expiresAt,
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
            'error' => flash_take('error')
        ]);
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
            redirect_with(url('subscription?sync=failed'), 'error', 'Transaction not found.');
        }

        if (!empty($tx['payment_id']) && strpos($tx['payment_id'], 'cs_') === 0) {
            $stripe = new StripeService();
            try {
                $session = $stripe->getSession($tx['payment_id']);
                if (isset($session['payment_status']) && $session['payment_status'] === 'paid') {
                    $this->updateSubscription($tx['order_number'], 'paid', $session['payment_intent'] ?? null, 'Success', $session);
                    $_SESSION['payment_modal'] = [
                        'status' => '3',
                        'description' => 'Success',
                        'order_number' => $tx['order_number']
                    ];
                } else {
                    $_SESSION['payment_modal'] = [
                        'status' => '0',
                        'description' => 'Stripe payment is still pending or not completed.',
                        'order_number' => $tx['order_number']
                    ];
                }
                redirect(url('subscription'));
            } catch (Exception $e) {
                $_SESSION['payment_modal'] = [
                    'status' => '2',
                    'description' => 'Stripe sync error: ' . $e->getMessage(),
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
                    'description' => $remoteDescription,
                    'order_number' => $tx['order_number']
                ];
                redirect(url('subscription'));
            } else {
                $_SESSION['payment_modal'] = [
                    'status' => '2', // Failed
                    'description' => 'No matching record found on payment gateway for order ' . $tx['order_number'],
                    'order_number' => $tx['order_number']
                ];
                redirect(url('subscription'));
            }

        } catch (Exception $e) {
            $_SESSION['payment_modal'] = [
                'status' => '2',
                'description' => 'Sync error: ' . $e->getMessage(),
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
            redirect_with(url('subscription'), 'error', 'Order number cannot be empty.');
        }
        if (!redeem_available()) {
            redirect_with(url('subscription'), 'error', 'Redeeming is not available right now.');
        }
        // Each try asks Bayarcash; a handful an hour is plenty for a person
        if (!rate_limit_hit('redeem:' . $user['id'], 10, 3600)) {
            redirect_with(url('subscription'), 'error', 'Too many tries. Please wait an hour and try again.');
        }

        // 1. Prevent duplicate redemption - check local database
        $stmt = db()->prepare("SELECT id FROM subscriptions WHERE order_number = ?");
        $stmt->execute([$orderNumber]);
        if ($stmt->fetch()) {
            redirect_with(url('subscription'), 'error', 'This order number has already been redeemed.');
        }
        // An order from this site's own store is never a payment link purchase
        $stmt = db()->prepare("SELECT id FROM orders WHERE order_number = ?");
        $stmt->execute([$orderNumber]);
        if ($stmt->fetch()) {
            redirect_with(url('subscription'), 'error', 'That order was not paid through a payment link that can be redeemed here.');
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
                redirect_with(url('subscription'), 'error', 'No matching transaction found on the payment gateway.');
            }

            // 3. Verify Payment Status on Gateway (Status 3 = Paid / Approved)
            $remoteStatus = (string) ($remoteTxToRedeem['status'] ?? '');
            if ($remoteStatus !== '3') {
                redirect_with(url('subscription'), 'error', 'This transaction has not been paid successfully.');
            }

            // 4. Verify Payer Email matches currently logged in User Email
            $payerEmail = strtolower(trim($remoteTxToRedeem['payer_email'] ?? ''));
            $currentUserEmail = strtolower(trim($user['email']));

            if ($payerEmail !== $currentUserEmail) {
                redirect_with(url('subscription'), 'error', 'Payment email does not match your account email.');
            }

            // 4.5. Only purchases from the payment links the admin listed (redeem_available() needs one)
            $portalName = strtolower(trim((string) ($remoteTxToRedeem['portal'] ?? '')));
            if ($portalName === '' || !in_array($portalName, redeem_portals(), true)) {
                redirect_with(url('subscription'), 'error', 'That order was not paid through a payment link that can be redeemed here.');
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
                    redirect_with(url('subscription'), 'error', 'This order number has already been redeemed.');
                }
                throw $e;
            }

            // Set success modal info
            $_SESSION['payment_modal'] = [
                'status' => '3',
                'description' => 'Lifetime access redeemed. Thank you!',
                'order_number' => $orderNumber
            ];

            redirect(url('subscription'));

        } catch (Exception $e) {
            logSystemError('error', 'Redeem ' . $orderNumber . ': ' . $e->getMessage(), __FILE__, __LINE__);
            redirect_with(url('subscription'), 'error', 'Could not check that order with the payment gateway. Please try again later.');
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
                redirect_with(url('subscription'), 'error', 'Invalid plan selected.');
            }

            // Server-side tier lock: if user has active sub, only allow same plan
            $stmtExpiry = db()->prepare("SELECT expires_at FROM users WHERE id = ?");
            $stmtExpiry->execute([$user['id']]);
            $currentExpiry = $stmtExpiry->fetchColumn();

            if ($currentExpiry && strtotime($currentExpiry) > time()) {
                // Check users table first for active plan ID
                $stmtUserPlan = db()->prepare("SELECT plan_id FROM users WHERE id = ?");
                $stmtUserPlan->execute([$user['id']]);
                $currentPlanIdRow = $stmtUserPlan->fetchColumn();

                if (!$currentPlanIdRow) {
                    // Fallback to subscriptions table
                    $stmtCurrent = db()->prepare("SELECT plan_id FROM subscriptions WHERE user_id = ? AND status = 'paid' ORDER BY created_at DESC LIMIT 1");
                    $stmtCurrent->execute([$user['id']]);
                    $currentPlanIdRow = $stmtCurrent->fetchColumn();
                }

                if ($currentPlanIdRow && (int)$currentPlanIdRow !== $planId) {
                    if (!isset($_POST['agree_to_overwrite'])) {
                        redirect_with(url('subscription'), 'error', 'Cannot change plans while subscription is active. Contact support.');
                    }
                }
            }
            
            $days = (int) $plan['duration_days'];
            // Multi-currency: charge in the user's tied currency using the plan's explicit price for it.
            $chargeCurrency = !empty($user['currency_code']) ? $user['currency_code'] : $chargeCurrency;
            if (explicit_price($plan, $chargeCurrency) === null) {
                redirect_with(url('subscription'), 'error', 'This plan has no price in ' . strtoupper($chargeCurrency) . ' yet. Please choose another plan, or contact us.');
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
            redirect_with(url('subscription'), 'error', 'That plan has no price to pay.');
        }

        $gatewayName = (string) ($_POST['gateway'] ?? '');
        $gateway = payment_gateway($gatewayName);
        if ($gateway === null || !payment_gateway_enabled($gatewayName)) {
            redirect_with(url('subscription'), 'error', 'Please choose a payment method.');
        }
        if (!payment_gateway_takes($gatewayName, $chargeCurrency)) {
            redirect_with(url('subscription'), 'error', $gateway['name'] . ' can\'t take payments in ' . strtoupper($chargeCurrency) . '. Please choose another payment method.');
        }

        $randomDigits = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $dateSuffix = date('ymd');
        $orderNumber = "TX-{$randomDigits}-{$dateSuffix}";

        // Store pending subscription
        $insertPlanId = $pricingModel === 'fixed' ? ($planId ?? null) : null;
        $stmt = db()->prepare("INSERT INTO subscriptions (user_id, plan_id, plan_name, amount, currency_code, duration_days, status, order_number, gateway, meta) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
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
            isset($_POST['agree_to_overwrite']) ? json_encode(['agree_to_overwrite' => true]) : null
        ]);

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
        redirect_with(url('subscription'), 'error', 'Could not start the payment. Please try again, or choose another payment method.');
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
        $stmt = db()->prepare("SELECT id, user_id, plan_id, plan_name, amount, currency_code, duration_days, status, meta FROM subscriptions WHERE order_number = ?");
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

        // Refresh expiry if switching plans or explicitly agreed to overwrite
        $subMeta = $sub['meta'] ? json_decode($sub['meta'], true) : [];
        $shouldOverwrite = ($subMeta['agree_to_overwrite'] ?? false);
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
                $stmt = $db->prepare("SELECT expires_at FROM users WHERE id = ? FOR UPDATE");
                $stmt->execute([$userId]);
                $currentExpiry = $stmt->fetchColumn();
                $baseDate = ($currentExpiry && strtotime($currentExpiry) > time() && !$shouldOverwrite) ? $currentExpiry : date('Y-m-d H:i:s');
                $newExpiresAt = date('Y-m-d H:i:s', strtotime($baseDate . " + {$days} days"));

                // Update users table: expires_at, plan_id and customer_value (LTV)
                $stmt = $db->prepare("UPDATE users SET expires_at = ?, plan_id = ?, customer_value = customer_value + ? WHERE id = ?");
                $stmt->execute([$newExpiresAt, $sub['plan_id'], (float)$sub['amount'], $userId]);
            }
            $db->commit();
        } catch (Throwable $e) {
            $db->rollBack();
            logSystemError('error', 'Granting paid order ' . $orderNumber . ' failed: ' . $e->getMessage(), __FILE__, __LINE__, $e->getTraceAsString());
            throw $e; // the gateway retries; nothing half-granted was kept
        }

        $paid = db()->prepare("SELECT * FROM subscriptions WHERE order_number = ?");
        $paid->execute([$orderNumber]);
        if ($paidRow = $paid->fetch(PDO::FETCH_ASSOC)) {
            Webhooks::event('payment.succeeded', ApiController::paymentData($paidRow) + ['user' => Webhooks::userById($userId), 'recurring' => false]);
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

            if ($commissionRate > 0) {
                $commissionAmount = ($sub['amount'] * $commissionRate) / 100;

                $stmt = db()->prepare("INSERT INTO affiliate_earnings (affiliate_id, referred_user_id, transaction_amount, commission_rate, commission_amount, source_invoice_id) VALUES (?, ?, ?, ?, ?, ?)");
                $stmt->execute([
                    $affiliateId,
                    $userId,
                    $sub['amount'],
                    $commissionRate,
                    $commissionAmount,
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
            // The same "access updated" window Bayarcash payers get
            $_SESSION['payment_modal'] = [
                'status' => '3',
                'description' => 'Success',
                'order_number' => $orderNumber
            ];
            redirect(url('subscription?payment=success'));
        }
        
        redirect_with(url('subscription?sync=failed'), 'error', 'Payment verification pending or failed.');
    }

    // "Manage billing": Stripe's billing page for this member's own Stripe customer, made fresh each
    // time (it works for a few minutes, for them only). Falls back to the link in Settings.
    public function billingPortal()
    {
        $me = User::find(auth()['id']);
        if (!billing_portal_available($me)) {
            redirect_with(url('subscription'), 'error', "There's no billing page to open yet.");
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
            redirect_with(url('subscription'), 'error', "The billing page didn't open. Please try again in a minute, or contact support.");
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
            $_SESSION['flash_error'] = 'Please wait a moment before rechecking again.';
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
            $_SESSION['flash_error'] = 'No Stripe customer was found for your account. If you just paid, wait a moment and try again.';
            redirect(url('subscription'));
        }

        $sub = $stripe->getActiveSubscription($customerId);
        if (!$sub) {
            $_SESSION['flash_error'] = 'No active subscription was found on Stripe for your account.';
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
            $_SESSION['flash_error'] = 'Your Stripe subscription could not be matched to a plan on this site. Please contact support.';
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
            $_SESSION['flash_error'] = 'Your subscription is still being set up on Stripe. Please try again in a minute.';
            redirect(url('subscription'));
        }

        // Persist the customer id now that we have a recognised subscription.
        db()->prepare("UPDATE users SET stripe_customer_id = ? WHERE id = ?")->execute([$customerId, $user['id']]);

        // M2: go through the SAME idempotent grant path so affiliate/CAPI/LTV are credited exactly
        // once (by whichever of {recheck, webhook} runs first for this invoice).
        $amount = ($unitAmount !== null) ? stripe_minor_to_major($unitAmount, $currency) : (float) $plan['amount'];
        $granted = $this->grantStripeRecurringAccess((int) $user['id'], $plan, $latestInvoice, $stripeSubId, $latestInvoice, $amount, $currency, 'Stripe recheck (manual)');

        $_SESSION['flash_success'] = $granted
            ? 'Subscription verified with Stripe — your access has been updated.'
            : 'Your subscription is already up to date.';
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
                }
            } elseif ($type === 'invoice.paid') {
                // Recurring renewal (the first invoice is skipped — granted on checkout above).
                $this->handleStripeInvoicePaid($obj);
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
        $subId = $invoice['subscription'] ?? null;
        $customerId = $invoice['customer'] ?? null;

        // Find the original subscription record (carries plan_id + user_id).
        $row = null;
        if ($subId) {
            $stmt = db()->prepare("SELECT user_id, plan_id FROM subscriptions WHERE stripe_subscription_id = ? AND plan_id IS NOT NULL ORDER BY id ASC LIMIT 1");
            $stmt->execute([$subId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        }
        if (!$row && $customerId) {
            $stmt = db()->prepare("SELECT id AS user_id, plan_id FROM users WHERE stripe_customer_id = ? LIMIT 1");
            $stmt->execute([$customerId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        }
        if (!$row || empty($row['plan_id'])) {
            return;
        }

        $plan = $this->getPlanById((int) $row['plan_id']);
        if (!$plan) {
            return;
        }

        $currency = $invoice['currency'] ?? global_currency()['code'];
        $amount = isset($invoice['amount_paid']) ? stripe_minor_to_major($invoice['amount_paid'], $currency) : (float) $plan['amount'];
        $this->grantStripeRecurringAccess((int) $row['user_id'], $plan, $invoiceId, $subId, $invoiceId, $amount, $currency, 'Stripe recurring renewal');
    }

    // Extends the user's access by the plan's duration and records an audit row.
    // Idempotent: skips if this invoice / session was already processed.
    private function grantStripeRecurringAccess($userId, $plan, $paymentId, $stripeSubId, $stripeInvoiceId, $amount, $currency, $description)
    {
        $days = (int) ($plan['duration_days'] ?? 0);
        if ($days <= 0) {
            // A recurring plan misconfigured with no duration would otherwise create a 'paid' row that
            // grants zero access. Default to 30 days (typical cycle) so a paying customer is never left
            // empty-handed, and flag it so the admin fixes the plan.
            $days = 30;
            logSystemError('warning', "Recurring plan {$plan['id']} has no duration_days; defaulted grant to 30 days", __FILE__, __LINE__);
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
            $insert = $db->prepare("INSERT INTO subscriptions (user_id, plan_id, plan_name, amount, currency_code, duration_days, status, status_description, order_number, payment_id, stripe_subscription_id, stripe_invoice_id) VALUES (?, ?, ?, ?, ?, ?, 'paid', ?, ?, ?, ?, ?)");
            $insert->execute([$userId, $plan['id'], $plan['name'], $amount, strtoupper((string) $currency), $days, $description, $orderNumber, $paymentId, $stripeSubId, $stripeInvoiceId]);
            $subscriptionId = (int) $db->lastInsertId();

            // Atomic, race-free extension from max(current expiry, now).
            $db->prepare("UPDATE users SET expires_at = DATE_ADD(GREATEST(COALESCE(expires_at, NOW()), NOW()), INTERVAL ? DAY), plan_id = ?, customer_value = customer_value + ? WHERE id = ?")
                ->execute([$days, $plan['id'], (float) $amount, $userId]);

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
        if (!$invoiceId) {
            return; // Not a recurring (invoice-backed) charge we can map.
        }

        $stmt = db()->prepare("SELECT id, user_id, duration_days, amount FROM subscriptions WHERE stripe_invoice_id = ? AND status = 'paid' LIMIT 1");
        $stmt->execute([$invoiceId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return;
        }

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

        $purchaseData = [
            'value' => (float) $amount,
            'currency' => global_currency()['code'],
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
            if ($commissionRate > 0) {
                $commissionAmount = ($amount * $commissionRate) / 100;
                db()->prepare("INSERT INTO affiliate_earnings (affiliate_id, referred_user_id, transaction_amount, commission_rate, commission_amount, source_invoice_id) VALUES (?, ?, ?, ?, ?, ?)")
                    ->execute([$affiliateId, $userId, $amount, $commissionRate, $commissionAmount, $orderNumber]);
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
        $stmt = $db->prepare("
            SELECT u.*, p.name as plan_name 
            FROM users u 
            LEFT JOIN subscription_plans p ON u.plan_id = p.id
            WHERE u.expires_at IS NOT NULL 
            AND u.expires_at BETWEEN DATE_ADD(NOW(), INTERVAL 2 DAY) AND DATE_ADD(NOW(), INTERVAL 4 DAY)
            AND (u.expiry_notice_sent_at IS NULL OR u.expiry_notice_sent_at < DATE_SUB(u.expires_at, INTERVAL 5 DAY))
        ");
        $stmt->execute();
        $warningUsers = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($warningUsers as $user) {
            send_template_mail_bg($user['email'], 'plan_expiry_warning', [
                'name' => $user['name'],
                'plan_name' => $user['plan_name'] ?? 'Pro',
                'billing_url' => $billingUrl
            ]);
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
        ");
        $stmt->execute();
        $expiredUsers = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($expiredUsers as $user) {
            send_template_mail_bg($user['email'], 'plan_expired', [
                'name' => $user['name'],
                'plan_name' => $user['plan_name'] ?? 'Pro',
                'billing_url' => $billingUrl
            ]);
            $db->prepare("UPDATE users SET expired_notice_sent_at = NOW() WHERE id = ?")->execute([$user['id']]);
            Webhooks::event('subscription.expired', Webhooks::userData($user) + ['plan_name' => $user['plan_name']]);
        }

        return count($warningUsers) + count($expiredUsers);
    }
}
