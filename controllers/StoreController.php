<?php

/**
 * Public storefront + guest checkout. No auth required. Reuses the one-time payment gateways
 * (StripeService / BayarcashService) and the multi-currency helpers; never trusts client amounts.
 */
class StoreController
{
    private function base(): string
    {
        return 'store'; // storefront path is fixed; only the custom-page prefix is configurable
    }

    private function ensureEnabled(): void
    {
        if (setting('store_enabled', '1') !== '1') {
            abort(404);
        }
    }

    // ─── Public pages ─────────────────────────────────────────────────────────

    public function catalog()
    {
        $this->ensureEnabled();
        $products = db()->query("SELECT * FROM products WHERE is_active = 1 ORDER BY sort ASC, id DESC")->fetchAll(PDO::FETCH_ASSOC);
        $cur = $this->storeCurrency();
        view('store/catalog', [
            'products' => $products,
            'cur' => $cur,
            'currencies' => $this->switcherCurrencies(),
            'seo' => ['title' => t('Store')],
        ]);
    }

    public function product($slug)
    {
        $this->ensureEnabled();
        $product = $this->activeProduct($slug);
        if (!$product) {
            abort(404);
        }
        $cur = $this->storeCurrency();
        view('store/product', [
            'product' => $product,
            'cur' => $cur,
            'currencies' => $this->switcherCurrencies(),
            'totals' => $this->computeTotals($product, $cur),
            'priced' => explicit_price($product, $cur['code']) !== null,
            'soldOut' => ($product['delivery_type'] ?? '') === 'keys' && $this->keysLeft($product['id']) < 1,
            'gateways' => $this->gatewaysFor($product),
            'fields' => $this->fieldsOf($product),
            'seo' => $this->seoOf($product, $product['name']),
            'pixels' => $this->pixelsOf($product),
        ]);
    }

    public function setCurrency()
    {
        $code = strtoupper(trim((string) ($_POST['currency'] ?? '')));
        foreach ($this->switcherCurrencies() as $c) {
            if ($c['code'] === $code) {
                $_SESSION['store_currency'] = $code;
                break;
            }
        }
        $back = (string) ($_POST['redirect'] ?? $this->base());
        // keep redirect internal
        $back = '/' . ltrim(parse_url($back, PHP_URL_PATH) ?: $this->base(), '/');
        redirect(url(ltrim($back, '/')));
    }

    // ─── Checkout ─────────────────────────────────────────────────────────────

    public function checkout()
    {
        $this->ensureEnabled();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(url($this->base()));
        }

        // Resolve the selling context: a custom page (primary path) or a standalone product page.
        // The page owns gateways + custom fields; the product just defines price + delivery.
        $page = null;
        if (!empty($_POST['page'])) {
            $page = $this->activePage($_POST['page']);
            // Inline items mode takes priority — different cart shape (multiple line items + quantities).
            if ($page && !empty($this->pageItems($page))) {
                return $this->checkoutItems($page);
            }
            $offered = $page ? $this->pageProductIds($page) : [];
            if (!$page || empty($offered)) {
                redirect_with(url($this->base()), 'error', t('Checkout is unavailable.'));
            }
            // The buyer's selection (multi-product page) must be one of the offered products.
            $selSlug = trim((string) ($_POST['co_product'] ?? $_POST['product'] ?? ''));
            $product = null;
            if ($selSlug !== '') {
                $cand = $this->activeProduct($selSlug);
                if ($cand && in_array((int) $cand['id'], $offered, true)) {
                    $product = $cand;
                }
            }
            if (!$product) {
                $product = $this->activeProductById($offered[0]);
            }
            $backUrl = $this->pageUrl($page['slug']);
            $source = $page;
        } else {
            $product = $this->activeProduct($_POST['slug'] ?? '');
            $backUrl = $product ? url($this->base() . '/' . $product['slug']) : url($this->base());
            $source = $product;
        }
        if (!$product) {
            redirect_with(url($this->base()), 'error', t('Product not found.'));
        }

        $cur = $this->storeCurrency();
        if (explicit_price($product, $cur['code']) === null) {
            redirect_with($backUrl, 'error', t('This item is not sold in {currency}. Please choose another currency.', ['currency' => $cur['code']]));
        }
        if (($product['delivery_type'] ?? '') === 'keys' && $this->keysLeft($product['id']) < 1) {
            redirect_with($backUrl, 'error', t('This item is sold out.'));
        }
        $buyerEmail = trim((string) ($_POST['buyer_email'] ?? ''));
        $buyerName = trim((string) ($_POST['buyer_name'] ?? ''));
        if (!filter_var($buyerEmail, FILTER_VALIDATE_EMAIL)) {
            redirect_with($backUrl, 'error', t('A valid email is required.'));
        }

        // Collect + validate custom fields (owned by the page/source) and shipping (owned by the product).
        $custom = [];
        foreach ($this->fieldsOf($source) as $f) {
            $val = trim((string) ($_POST['cf'][$f['key']] ?? ''));
            if ($f['required'] && $val === '') {
                redirect_with($backUrl, 'error', t('Please fill in: {field}', ['field' => $f['label']]));
            }
            if ($val !== '') {
                $custom[$f['key']] = ['label' => $f['label'], 'value' => $val];
            }
        }
        $shipping = null;
        if ((int) $product['requires_shipping'] === 1) {
            $shipping = [];
            foreach (['name', 'address', 'city', 'state', 'postcode', 'country'] as $k) {
                $shipping[$k] = trim((string) ($_POST['ship'][$k] ?? ''));
            }
            if ($shipping['address'] === '' || $shipping['country'] === '') {
                redirect_with($backUrl, 'error', t('Shipping address is required.'));
            }
        }

        $coupon = $this->couponFor((int) $product['id'], $cur['code'], $buyerEmail, $backUrl);
        $taxInfo = $this->taxFromPost();
        $billing = $this->billingFromPost();
        $t = $this->computeTotals($product, $cur, $coupon, $taxInfo);
        $taxed = $t['tax'] > 0 || $t['tax_reverse'];
        $orderNumber = 'ORD-' . str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT) . '-' . date('ymd');
        $token = bin2hex(random_bytes(16));
        $user = auth();
        $free = $coupon && $t['total'] <= 0; // the code took off all of it
        $gateway = (string) ($_POST['gateway'] ?? '');
        if (!$free) {
            $this->checkGateway($gateway, $source, $cur['code'], $backUrl);
        }

        db()->prepare("INSERT INTO orders (order_number, token, product_id, page_id, product_name, buyer_name, buyer_email, buyer_phone, currency_code, subtotal, tax_amount, shipping_amount, fee_amount, total, gateway, status, user_id, shipping, custom_fields, coupon_id, coupon_code, discount_amount, tax_rate, tax_name, tax_country, tax_included, billing) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)")
            ->execute([
                $orderNumber, $token, $product['id'], $page['id'] ?? null, $product['name'], $buyerName, $buyerEmail,
                $this->buyerPhone($backUrl), $cur['code'],
                $t['subtotal'], $t['tax'], $t['shipping'], $t['fee'], $t['total'], $free ? 'coupon' : $gateway,
                $user['id'] ?? null,
                $shipping ? json_encode($shipping) : null,
                $custom ? json_encode($custom) : null,
                $coupon['id'] ?? null, $coupon['code'] ?? null, $coupon ? $t['discount'] : null,
                $taxed ? $taxInfo['rate'] : null, $taxed ? $taxInfo['name'] : null, $taxInfo['country'], $t['tax_included'] ? 1 : 0,
                $billing ? json_encode($billing, JSON_UNESCAPED_UNICODE) : null,
            ]);

        if ($free) {
            $this->finishFreeOrder($orderNumber);
        }
        $this->dispatchGateway($gateway, $orderNumber, $t['total'], $cur['code'], $product['name'], $buyerEmail, $buyerName, $backUrl);
    }

    // Inline-items checkout: multiple line items + quantities, all charged in one order.
    private function checkoutItems($page): void
    {
        $cur = $this->storeCurrency();
        $backUrl = $this->pageUrl($page['slug']);
        $defs = $this->pageItems($page);
        $dp = currency_decimals($cur['code']);

        $buyerEmail = trim((string) ($_POST['buyer_email'] ?? ''));
        $buyerName = trim((string) ($_POST['buyer_name'] ?? ''));
        $buyerPhone = $this->buyerPhone($backUrl);
        if (!filter_var($buyerEmail, FILTER_VALIDATE_EMAIL)) {
            redirect_with($backUrl, 'error', t('A valid email is required.'));
        }

        $custom = [];
        foreach ($this->fieldsOf($page) as $f) {
            $val = trim((string) ($_POST['cf'][$f['key']] ?? ''));
            if ($f['required'] && $val === '') {
                redirect_with($backUrl, 'error', t('Please fill in: {field}', ['field' => $f['label']]));
            }
            if ($val !== '') {
                $custom[$f['key']] = ['label' => $f['label'], 'value' => $val];
            }
        }

        // Build line items server-side from the posted quantities (never trust client amounts).
        $lines = [];
        $subtotal = 0.0;
        foreach ($defs as $i => $def) {
            $v = $this->itemView($def, $cur['code']);
            if (!$v['available']) {
                continue; // out of stock / coming soon
            }
            $qty = (int) ($_POST['item_qty'][$i] ?? ($v['qty_enabled'] ? 0 : 1));
            if (!$v['qty_enabled']) {
                $qty = 1; // fixed-quantity item (still included by the form)
            }
            if ($v['stock'] !== null) {
                $qty = min($qty, $v['stock']);
            }
            $qty = max(0, $qty);
            if ($qty <= 0) {
                continue;
            }
            $lineTotal = round($v['price'] * $qty, $dp);
            $subtotal += $lineTotal;
            $lines[] = [
                'index' => $i,
                'name' => $v['name'],
                'unit' => $v['price'],
                'qty' => $qty,
                'total' => $lineTotal,
                'badge' => $v['badge'],
                'delivery_type' => $v['delivery_type'],
                'delivery_content' => $v['delivery_content'],
            ];
        }
        if (empty($lines)) {
            redirect_with($backUrl, 'error', t('Please choose at least one item.'));
        }

        $subtotal = round($subtotal, $dp);
        $coupon = $this->couponFor(0, $cur['code'], $buyerEmail, $backUrl);
        $discount = $coupon ? Coupons::discount($coupon, $subtotal, $cur['code']) : 0.0;
        $net = round($subtotal - $discount, $dp);
        $taxInfo = $this->taxFromPost();
        $billing = $this->billingFromPost();
        $tax = Tax::split($net, $taxInfo, $cur['code'])['tax'];
        $taxAdded = $taxInfo['included'] ? 0.0 : $tax; // tax in the prices isn't added again
        $taxed = $tax > 0 || $taxInfo['reverse'];
        $fee = 0.0;
        if (setting('store_fee_enabled', '0') === '1' && $net + $taxAdded > 0) {
            $fee = round(($net + $taxAdded) * ((float) setting('store_fee_percent', '0')) / 100 + $this->perCurrencyAmount(setting('store_fee_fixed', ''), $cur['code']), $dp);
        }
        $total = round($net + $taxAdded + $fee, $dp);
        $free = $coupon && $total <= 0;
        $gateway = (string) ($_POST['gateway'] ?? '');
        if (!$free) {
            $this->checkGateway($gateway, $page, $cur['code'], $backUrl);
        }

        $orderNumber = 'ORD-' . str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT) . '-' . date('ymd');
        $token = bin2hex(random_bytes(16));
        $user = auth();
        $productName = $lines[0]['name'] . (count($lines) > 1 ? ' +' . (count($lines) - 1) . ' more' : '');

        db()->prepare("INSERT INTO orders (order_number, token, product_id, page_id, product_name, buyer_name, buyer_email, buyer_phone, currency_code, subtotal, tax_amount, shipping_amount, fee_amount, total, gateway, status, user_id, custom_fields, items, coupon_id, coupon_code, discount_amount, tax_rate, tax_name, tax_country, tax_included, billing) VALUES (?, ?, NULL, ?, ?, ?, ?, ?, ?, ?, ?, 0, ?, ?, ?, 'pending', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)")
            ->execute([
                $orderNumber, $token, $page['id'] ?? null, $productName, $buyerName, $buyerEmail, $buyerPhone, $cur['code'],
                $subtotal, $tax, $fee, $total, $free ? 'coupon' : $gateway,
                $user['id'] ?? null,
                $custom ? json_encode($custom) : null,
                json_encode($lines),
                $coupon['id'] ?? null, $coupon['code'] ?? null, $coupon ? $discount : null,
                $taxed ? $taxInfo['rate'] : null, $taxed ? $taxInfo['name'] : null, $taxInfo['country'], $taxed && $taxInfo['included'] ? 1 : 0,
                $billing ? json_encode($billing, JSON_UNESCAPED_UNICODE) : null,
            ]);

        if ($free) {
            $this->finishFreeOrder($orderNumber);
        }
        $this->dispatchGateway($gateway, $orderNumber, $total, $cur['code'], $productName, $buyerEmail, $buyerName, $backUrl);
    }

    // An order a discount code made free: delivered now, with nothing to pay
    private function finishFreeOrder(string $orderNumber): void
    {
        db()->prepare("UPDATE orders SET tracking_ok = ? WHERE order_number = ?")->execute([tracking_allowed() ? 1 : 0, $orderNumber]);
        $this->finalizeByOrderNumber($orderNumber, null, 'coupon');
        redirect($this->afterPaymentUrl($this->orderByNumber($orderNumber)));
    }

    // The chosen payment method must be one this page takes, turned on, and able to charge $currency.
    private function checkGateway(string $gateway, $row, string $currency, string $backUrl): void
    {
        $all = payment_gateways();
        $want = array_filter(array_map('trim', explode(',', (string) ($row['gateways'] ?? ''))));
        if (!isset($all[$gateway]) || !payment_gateway_enabled($gateway) || ($want && !in_array($gateway, $want, true))) {
            redirect_with($backUrl, 'error', t('Please choose a payment method.'));
        }
        if (!payment_gateway_takes($gateway, $currency)) {
            redirect_with($backUrl, 'error', t("{gateway} can't take payments in {currency}. Please choose another payment method.", ['gateway' => $all[$gateway]['name'], 'currency' => strtoupper($currency)]));
        }
    }

    // Shared: hand an order off to the chosen gateway and redirect the buyer.
    private function dispatchGateway($gateway, $orderNumber, $amount, $curCode, $planName, $buyerEmail, $buyerName, $backUrl): void
    {
        // The buyer's answer about ads and analytics, for this order's purchase events
        db()->prepare("UPDATE orders SET tracking_ok = ? WHERE order_number = ?")->execute([tracking_allowed() ? 1 : 0, $orderNumber]);
        try {
            $entry = payment_gateway($gateway);
            if ($entry && !$entry['builtin']) {
                // A gateway from payments/: it answers at /pay/{id}/return and /pay/{id}/notify
                $res = payment_start($entry, [
                    'order' => $orderNumber,
                    'amount' => $amount,
                    'currency' => $curCode,
                    'description' => $planName,
                    'customer' => ['name' => $buyerName, 'email' => $buyerEmail],
                    'cancel_url' => $backUrl . (str_contains($backUrl, '?') ? '&' : '?') . 'cancelled=1',
                ]);
                $res = ['url' => $res['url'], 'id' => $res['reference']];
            } elseif ($gateway === 'stripe') {
                $res = (new StripeService())->initiatePayment([
                    'order_number' => $orderNumber,
                    'amount' => $amount,
                    'currency' => $curCode,
                    'plan_name' => $planName,
                    'user_email' => $buyerEmail,
                    'payer_name' => $buyerName,
                    'success_url' => url($this->base() . '/return?session_id={CHECKOUT_SESSION_ID}'),
                    'cancel_url' => $backUrl . (str_contains($backUrl, '?') ? '&' : '?') . 'cancelled=1',
                ]);
            } else {
                $res = (new BayarcashService())->initiatePayment([
                    'order_number' => $orderNumber,
                    'amount' => $amount,
                    'payer_name' => $buyerName ?: 'Customer',
                    'user_email' => $buyerEmail,
                    'return_url' => url($this->base() . '/callback'),
                    'callback_url' => url($this->base() . '/webhook'),
                ]);
            }
            if (!empty($res['url'])) {
                if (!empty($res['id'])) {
                    db()->prepare("UPDATE orders SET payment_id = ? WHERE order_number = ?")->execute([$res['id'], $orderNumber]);
                }
                redirect($res['url']);
            }
            redirect_with($backUrl, 'error', t('Could not start payment. Please try again.'));
        } catch (Throwable $e) {
            logSystemError('error', 'Store checkout: ' . $e->getMessage(), __FILE__, __LINE__);
            redirect_with($backUrl, 'error', t('Payment error. Please try again.'));
        }
    }

    // Stripe success return (synchronous confirmation).
    public function stripeReturn()
    {
        $sessionId = $_GET['session_id'] ?? '';
        if ($sessionId) {
            try {
                $session = (new StripeService())->getSession($sessionId);
                if (($session['payment_status'] ?? '') === 'paid' && !empty($session['client_reference_id'])) {
                    $this->finalizeByOrderNumber($session['client_reference_id'], $session['id'] ?? null, 'stripe');
                    SubscriptionController::keepPaymentIntent($session['client_reference_id'], $session['payment_intent'] ?? null);
                }
                $order = $this->orderByNumber($session['client_reference_id'] ?? '');
                if ($order) {
                    redirect(url($this->base() . '/thank-you?o=' . urlencode($order['token'])));
                }
            } catch (Throwable $e) {
                logSystemError('error', 'Store stripe return: ' . $e->getMessage(), __FILE__, __LINE__);
            }
        }
        redirect(url($this->base()));
    }

    // Bayarcash return (buyer redirect) and webhook (server callback).
    public function bayarcashReturn()
    {
        $this->handleBayarcash(array_merge($_GET, $_POST), true);
    }

    public function bayarcashWebhook()
    {
        // ($_POST also holds a JSON body: verify_csrf() decodes it into $_POST.)
        $this->handleBayarcash($_POST, false);
    }

    private function handleBayarcash($data, bool $redirectBack): void
    {
        $orderNumber = is_string($data['order_number'] ?? null) ? $data['order_number'] : '';
        $bc = new BayarcashService();
        $verified = $bc->verifyReturnUrl($data);
        $status = (string) ($data['status'] ?? '');
        $order = $orderNumber !== '' ? $this->orderByNumber($orderNumber) : null;

        if (!$redirectBack && !$verified) {
            // Tell Bayarcash, and the admin reading its delivery log, that this one can't be checked
            http_response_code($bc->canVerify() ? 400 : 503);
            echo $bc->canVerify() ? 'Bad checksum' : 'Not set up';
            exit;
        }

        if ($verified && $order) {
            if ($status === '3' && !BayarcashService::paidAsOrdered($data, $order['total'], $order['currency_code'] ?: 'MYR')) {
                // Signed by Bayarcash, but for another amount: deliver nothing, and keep it for the admin
                logSystemError('warning', 'Store order ' . $orderNumber . ' was paid ' . trim(($data['amount'] ?? '?') . ' ' . ($data['currency'] ?? '')) . ' but asks ' . $order['total'] . ' ' . ($order['currency_code'] ?: 'MYR') . '; nothing was delivered', __FILE__, __LINE__);
                db()->prepare("UPDATE orders SET status = 'failed', status_description = ? WHERE order_number = ? AND status <> 'paid'")
                    ->execute(['Paid amount does not match the order', $orderNumber]);
            } elseif ($status === '3') {
                $this->finalizeByOrderNumber($orderNumber, $data['transaction_id'] ?? null, 'bayarcash');
            } elseif (in_array($status, ['2', '4'], true)) {
                db()->prepare("UPDATE orders SET status = ?, status_description = ? WHERE order_number = ? AND status <> 'paid'")
                    ->execute([$status === '4' ? 'cancelled' : 'failed', 'Bayarcash status ' . $status, $orderNumber]);
            }
        }

        if ($redirectBack) {
            $order = $order ? $this->orderByNumber($orderNumber) : null;
            if ($order && $order['status'] === 'paid') {
                redirect($this->afterPaymentUrl($order));
            }
            redirect_with($this->afterPaymentUrl($order), 'error', t('Payment not completed.'));
        }
        http_response_code(200);
        echo 'OK';
        exit;
    }

    // Where a buyer goes after a payment: the thank-you page when the order is paid, else back to
    // where they checked out (the selling page, else the product, else the catalog).
    public function afterPaymentUrl(?array $order): string
    {
        if ($order && $order['status'] === 'paid') {
            return url($this->base() . '/thank-you?o=' . urlencode((string) $order['token']));
        }
        if ($order && !empty($order['page_id']) && ($pg = $this->pageById($order['page_id']))) {
            return $this->pageUrl($pg['slug']);
        }
        if ($order && !empty($order['product_id']) && ($ps = $this->productSlug($order['product_id']))) {
            return url($this->base() . '/' . $ps);
        }
        return url($this->base());
    }

    public function thankYou()
    {
        $token = (string) ($_GET['o'] ?? '');
        $stmt = db()->prepare("SELECT * FROM orders WHERE token = ? LIMIT 1");
        $stmt->execute([$token]);
        $order = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$order) {
            abort(404);
        }
        $product = $order['product_id'] ? $this->productById($order['product_id']) : null;
        // Pixels are owned by the page that sold the product; fall back to the product (standalone sale).
        $pxSource = !empty($order['page_id']) ? $this->pageById($order['page_id']) : $product;
        view('store/thankyou', [
            'order' => $order,
            'invoice' => $order['status'] === 'paid' || $order['status'] === 'refunded' ? Invoices::find('store', (string) $order['order_number']) : null,
            'product' => $product,
            'seo' => ['title' => t('Thank you')],
            'pixels' => $pxSource ? $this->pixelsOf($pxSource) : ['meta_id' => '', 'tiktok_id' => ''],
        ]);
    }

    // ─── Custom CMS page ──────────────────────────────────────────────────────

    public function page($slug)
    {
        $page = $this->activePage($slug);
        if (!$page) {
            abort(404);
        }
        view('store/page', [
            'page' => $page,
            'checkout' => $this->pageCheckout($page),
            'seo' => $this->seoOf($page, $page['title']),
            'pixels' => $this->pixelsOf($page),
        ]);
    }

    // Public wrapper so the admin "Preview page" action can build the same checkout context
    // from a transient (unsaved) page array.
    public function buildPageCheckout($page): ?array
    {
        return $this->pageCheckout($page);
    }

    // Build the appended checkout-box context for a page, or null when the page sells nothing.
    // Items mode (inline "Set items on form") takes priority; legacy product picker is the fallback.
    private function pageCheckout($page): ?array
    {
        $cur = $this->storeCurrency();

        // ── Items mode: items defined inline on the page ─────────────────────
        $defs = $this->pageItems($page);
        if (!empty($defs)) {
            $views = [];
            foreach ($defs as $i => $def) {
                $views[] = $this->itemView($def, $cur['code']) + ['index' => $i];
            }
            return [
                'mode' => 'items',
                'items' => $views,
                'cur' => $cur,
                'currencies' => $this->switcherCurrencies(),
                'gateways' => $this->gatewaysFor($page),
                'fields' => $this->fieldsOf($page),
                'heading' => trim((string) ($page['checkout_heading'] ?? '')),
                'hidden' => ['page' => $page['slug']],
                'redirect' => $this->pageUrl($page['slug']),
                'show_switcher' => true,
            ];
        }

        // ── Legacy product-picker mode ───────────────────────────────────────
        $items = [];
        foreach ($this->pageProductIds($page) as $pid) {
            $product = $this->activeProductById($pid);
            if ($product) {
                $items[] = ['product' => $product, 'totals' => $this->computeTotals($product, $cur)];
            }
        }
        if (empty($items)) {
            return null;
        }
        return [
            'mode' => 'products',
            'products' => $items,
            'product' => $items[0]['product'],   // primary — drives the ViewContent pixel + page head
            'totals' => $items[0]['totals'],
            'cur' => $cur,
            'currencies' => $this->switcherCurrencies(),
            'gateways' => $this->gatewaysFor($page),
            'fields' => $this->fieldsOf($page),
            'heading' => trim((string) ($page['checkout_heading'] ?? '')),
            'hidden' => ['page' => $page['slug']],
            'redirect' => $this->pageUrl($page['slug']),
            'show_switcher' => true,
        ];
    }

    // Decode the page's inline item definitions.
    private function pageItems($page): array
    {
        $raw = $page['checkout_items'] ?? '';
        $arr = $raw ? json_decode((string) $raw, true) : null;
        return is_array($arr) ? $arr : [];
    }

    // Resolve one item definition into a display/computation view for a currency.
    private function itemView($def, $code): array
    {
        $code = strtoupper((string) $code);
        $dp = currency_decimals($code);
        $prices = is_array($def['prices'] ?? null) ? array_change_key_case($def['prices'], CASE_UPPER) : [];
        $offers = is_array($def['offers'] ?? null) ? array_change_key_case($def['offers'], CASE_UPPER) : [];
        // No price in this currency means it isn't sold in it (never "free")
        $priced = isset($prices[$code]) && $prices[$code] !== '' && $prices[$code] !== null;
        $price = $priced ? round((float) $prices[$code], $dp) : 0.0;
        $offer = isset($offers[$code]) && $offers[$code] !== '' ? round((float) $offers[$code], $dp) : null;
        $onSale = $offer !== null && $offer < $price;
        $effective = $onSale ? $offer : $price;

        $comingSoon = !empty($def['coming_soon']);
        $stockEnabled = !empty($def['stock_enabled']);
        $stockQty = (int) ($def['stock_qty'] ?? 0);
        $available = $priced && !$comingSoon && (!$stockEnabled || $stockQty > 0);

        return [
            'name' => (string) ($def['name'] ?? ''),
            'badge' => (string) ($def['badge'] ?? ''),
            'badge_color' => (string) ($def['badge_color'] ?? '#7c3aed'),
            'subtitle' => (string) ($def['subtitle'] ?? ''),
            'price' => round((float) $effective, $dp),
            'compare' => $onSale ? round((float) $price, $dp) : null,
            'free' => $priced && $effective <= 0,
            'priced' => $priced,
            'coming_soon' => $comingSoon,
            'available' => $available,
            'qty_enabled' => !empty($def['qty_enabled']),
            'stock_enabled' => $stockEnabled,
            'stock' => $stockEnabled ? max(0, $stockQty) : null,
            'delivery_type' => in_array(($dt = $def['delivery_type'] ?? 'none'), ['none', 'download', 'text'], true) ? $dt : 'none',
            'delivery_content' => (string) ($def['delivery_content'] ?? ''),
        ];
    }

    // Offered product ids for a page: the product_ids JSON array, falling back to the legacy product_id.
    private function pageProductIds($page): array
    {
        $raw = $page['product_ids'] ?? '';
        $arr = $raw ? json_decode((string) $raw, true) : null;
        $ids = is_array($arr) ? array_values(array_unique(array_filter(array_map('intval', $arr)))) : [];
        if (empty($ids) && !empty($page['product_id'])) {
            $ids = [(int) $page['product_id']];
        }
        return $ids;
    }

    // ─── Finalize (idempotent) ────────────────────────────────────────────────

    // Called by the synchronous returns AND by the subscription Stripe webhook (ORD- branch).
    public function finalizeByOrderNumber($orderNumber, $paymentId, $gateway = null): void
    {
        $db = db();
        $db->beginTransaction();
        try {
            // Idempotency gate: only one caller flips pending → paid.
            $gate = $db->prepare("UPDATE orders SET status='paid', status_description='Paid', payment_id=COALESCE(?, payment_id), gateway=COALESCE(?, gateway) WHERE order_number=? AND status<>'paid'");
            $gate->execute([$paymentId, $gateway, $orderNumber]);
            if ($gate->rowCount() === 0) {
                $db->commit();
                return; // already finalized
            }
            $order = $this->orderByNumber($orderNumber);
            $product = $order && $order['product_id'] ? $this->productById($order['product_id']) : null;

            // Resolve digital delivery (atomic key consumption).
            $delivered = null;
            $lineItems = $order && !empty($order['items']) ? json_decode((string) $order['items'], true) : null;
            if (is_array($lineItems) && $lineItems) {
                // Inline-items order: collect each line's download/text delivery.
                $parts = [];
                foreach ($lineItems as $li) {
                    $dt = $li['delivery_type'] ?? 'none';
                    if (($dt === 'download' || $dt === 'text') && trim((string) ($li['delivery_content'] ?? '')) !== '') {
                        $parts[] = $li['name'] . ': ' . $li['delivery_content'];
                    }
                }
                $delivered = $parts ? implode("\n", $parts) : null;
                $this->takeFromStock($db, (int) ($order['page_id'] ?? 0), $lineItems);
            } elseif ($product) {
                $type = $product['delivery_type'] ?? 'none';
                if ($type === 'download' || $type === 'text') {
                    $delivered = (string) $product['delivery_content'];
                } elseif ($type === 'keys') {
                    $claim = $db->prepare("UPDATE product_keys SET order_id=? WHERE product_id=? AND order_id IS NULL ORDER BY id LIMIT 1");
                    $claim->execute([$order['id'], $product['id']]);
                    if ($claim->rowCount() > 0) {
                        $k = $db->prepare("SELECT key_value FROM product_keys WHERE order_id=? AND product_id=? LIMIT 1");
                        $k->execute([$order['id'], $product['id']]);
                        $delivered = (string) $k->fetchColumn();
                    } else {
                        $delivered = '⚠ Out of stock — our team will email your key shortly.';
                    }
                }
            }
            if ($delivered !== null) {
                $db->prepare("UPDATE orders SET delivered=? WHERE id=?")->execute([$delivered, $order['id']]);
            }
            $db->commit();
        } catch (Throwable $e) {
            $db->rollBack();
            logSystemError('error', 'Store finalize: ' . $e->getMessage(), __FILE__, __LINE__);
            return;
        }

        // After commit: the code counts as used, then email + server-side Purchase pixels (best-effort).
        $order = $this->orderByNumber($orderNumber);
        if ($order && !empty($order['coupon_id'])) {
            Coupons::redeem($order['coupon_id'], 'store', $orderNumber, $order['user_id'], $order['buyer_email'], (float) $order['discount_amount'], $order['currency_code']);
        }
        Invoices::forOrder((string) $orderNumber);
        // The page that sold the product owns the pixels; fall back to the product for standalone sales.
        $capiSource = $order && !empty($order['page_id'])
            ? $this->pageById($order['page_id'])
            : ($order && $order['product_id'] ? $this->productById($order['product_id']) : null);
        $this->sendConfirmation($order);
        $this->firePurchaseCapi($order, $capiSource);
        if ($order) {
            Webhooks::event('order.paid', ApiController::orderData($order, true));
        }
    }

    private function sendConfirmation($order): void
    {
        if (!$order || empty($order['buyer_email']) || !function_exists('send_template_mail_bg')) {
            return;
        }
        // The fixed text below in the language the template goes out in (the buyer's account's, else
        // this page's), also when a payment service's notice finishes the order
        with_locale(mail_locale($order['buyer_email']), function () use ($order) {
            $deliveryHtml = '';
            if (!empty($order['delivered'])) {
                $deliveryHtml = '<div style="margin:18px 0;padding:14px 16px;background:#f0fdf4;border:1px solid #86efac;border-radius:10px;">'
                    . '<strong>' . te('Your delivery:') . '</strong><br><span style="font-family:monospace;word-break:break-all;">' . htmlspecialchars($order['delivered']) . '</span></div>';
            }
            send_template_mail_bg($order['buyer_email'], 'order_confirmation', [
                'name' => $order['buyer_name'] ?: t('there'),
                'order_number' => $order['order_number'],
                'product_name' => $order['product_name'],
                'total' => format_currency((float) $order['total'], $order['currency_code']),
                'delivery' => $deliveryHtml,
                'order_url' => url($this->base() . '/thank-you?o=' . urlencode($order['token'])),
                'app_name' => setting('app_name', 'LaunchX'),
            ]);
        });
    }

    // $source carries the pixel IDs + CAPI tokens (a page for page sales, else the product).
    private function firePurchaseCapi($order, $source): void
    {
        if (!$order || !$source || (string) ($order['tracking_ok'] ?? '') === '0') {
            return; // nothing for a buyer who declined ads and analytics
        }
        $value = (float) $order['total'];
        $currency = $order['currency_code'];
        $nameParts = explode(' ', trim((string) $order['buyer_name']));
        $userData = ['email' => $order['buyer_email'], 'fn' => $nameParts[0] ?? '', 'ln' => count($nameParts) > 1 ? end($nameParts) : '', 'is_paid' => true];

        if (!empty($source['meta_pixel_id']) && !empty($source['meta_capi_token']) && function_exists('store_capi_meta')) {
            store_capi_meta($source['meta_pixel_id'], $source['meta_capi_token'], 'Purchase', $value, $currency, $order['order_number'], $userData);
        }
        if (!empty($source['tiktok_pixel_id']) && !empty($source['tiktok_capi_token']) && function_exists('store_capi_tiktok')) {
            store_capi_tiktok($source['tiktok_pixel_id'], $source['tiktok_capi_token'], 'CompletePayment', $value, $currency, $order['order_number'], $userData);
        }
    }

    // ─── Helpers ──────────────────────────────────────────────────────────────

    private function activeProduct($slug)
    {
        $stmt = db()->prepare("SELECT * FROM products WHERE slug = ? AND is_active = 1 LIMIT 1");
        $stmt->execute([(string) $slug]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    private function activeProductById($id)
    {
        $stmt = db()->prepare("SELECT * FROM products WHERE id = ? AND is_active = 1 LIMIT 1");
        $stmt->execute([(int) $id]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    private function productById($id)
    {
        $stmt = db()->prepare("SELECT * FROM products WHERE id = ?");
        $stmt->execute([$id]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    private function activePage($slug)
    {
        $stmt = db()->prepare("SELECT * FROM custom_pages WHERE slug = ? AND is_active = 1 LIMIT 1");
        $stmt->execute([(string) $slug]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    private function pageById($id)
    {
        $stmt = db()->prepare("SELECT * FROM custom_pages WHERE id = ?");
        $stmt->execute([(int) $id]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    // Public URL of a custom page, honouring the configurable prefix.
    private function pageUrl($slug): string
    {
        $prefix = trim((string) setting('store_page_prefix', 'p'), '/');
        return url(($prefix !== '' ? $prefix . '/' : '') . $slug);
    }

    private function productSlug($id)
    {
        $p = $this->productById($id);
        return $p['slug'] ?? null;
    }

    private function orderByNumber($orderNumber)
    {
        $stmt = db()->prepare("SELECT * FROM orders WHERE order_number = ? LIMIT 1");
        $stmt->execute([(string) $orderNumber]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    private function switcherCurrencies(): array
    {
        if (setting('store_currency_switcher', '1') !== '1') {
            return [default_currency()];
        }
        $out = [];
        foreach (get_currency_map() as $c) {
            if (!empty($c['enabled'])) {
                $out[] = normalize_currency($c);
            }
        }
        return $out ?: [default_currency()];
    }

    private function storeCurrency(): array
    {
        $sel = $_SESSION['store_currency'] ?? null;
        if ($sel) {
            foreach ($this->switcherCurrencies() as $c) {
                if ($c['code'] === strtoupper($sel)) {
                    return $c;
                }
            }
        }
        return default_currency();
    }

    // The payment methods offered on a page or product ($row's `gateways` CSV; empty = every one),
    // turned on and able to charge the buyer's currency, as ids.
    private function gatewaysFor($row): array
    {
        $want = array_values(array_filter(array_map('trim', explode(',', (string) ($row['gateways'] ?? '')))));
        return array_keys(payment_gateways_for($this->storeCurrency()['code'], $want ?: null));
    }

    // The buyer's phone number in international form (+...), or null when none was given. A number
    // that isn't one sends the buyer back to the form.
    private function buyerPhone(string $backUrl): ?string
    {
        $raw = trim((string) ($_POST['buyer_phone'] ?? ''));
        if ($raw === '') {
            return null;
        }
        $phone = phone_e164((string) ($_POST['buyer_phone_country'] ?? default_country()), $raw);
        if ($phone === null) {
            redirect_with($backUrl, 'error', t('Please enter a valid phone number.'));
        }
        return $phone;
    }

    // Licence keys not yet handed to an order
    private function keysLeft($productId): int
    {
        $stmt = db()->prepare("SELECT COUNT(*) FROM product_keys WHERE product_id = ? AND order_id IS NULL");
        $stmt->execute([(int) $productId]);
        return (int) $stmt->fetchColumn();
    }

    // A paid order's items come off the page's stock counts (in the order's own transaction, with
    // the page row locked, so two orders paid at once both count). Never below zero.
    private function takeFromStock(PDO $db, int $pageId, array $lines): void
    {
        if ($pageId < 1) {
            return;
        }
        $stmt = $db->prepare("SELECT checkout_items FROM custom_pages WHERE id = ? FOR UPDATE");
        $stmt->execute([$pageId]);
        $defs = json_decode((string) $stmt->fetchColumn(), true);
        if (!is_array($defs)) {
            return;
        }
        $changed = false;
        foreach ($lines as $li) {
            $qty = (int) ($li['qty'] ?? 0);
            $i = $li['index'] ?? null;
            // The item it was, by position (checked by name), or by name for older orders
            if ($i === null || !isset($defs[$i]) || (string) ($defs[$i]['name'] ?? '') !== (string) ($li['name'] ?? '')) {
                $i = null;
                foreach ($defs as $k => $d) {
                    if ((string) ($d['name'] ?? '') === (string) ($li['name'] ?? '')) {
                        $i = $k;
                        break;
                    }
                }
            }
            if ($i === null || $qty < 1 || empty($defs[$i]['stock_enabled'])) {
                continue;
            }
            $defs[$i]['stock_qty'] = max(0, (int) ($defs[$i]['stock_qty'] ?? 0) - $qty);
            $changed = true;
        }
        if ($changed) {
            $db->prepare("UPDATE custom_pages SET checkout_items = ? WHERE id = ?")->execute([json_encode($defs), $pageId]);
        }
    }

    private function perCurrencyAmount($json, $code): float
    {
        $arr = $json ? json_decode((string) $json, true) : null;
        if (is_array($arr)) {
            foreach ($arr as $k => $v) {
                if (strtoupper((string) $k) === strtoupper($code) && $v !== '' && $v !== null) {
                    return round((float) $v, currency_decimals($code));
                }
            }
        }
        return 0.0;
    }

    // A product's price, with a discount code (taken off before tax), tax, shipping and the payment fee.
    // $tax: Tax::rate() for the buyer (default: where they seem to be). Tax included in the price is
    // shown but not added again.
    public function computeTotals($product, $cur, ?array $coupon = null, ?array $tax = null): array
    {
        $code = $cur['code'];
        $dp = currency_decimals($code);
        $tax ??= Tax::rate('store', Tax::guessCountry(auth()));
        $subtotal = round((float) plan_price($product, $code), $dp);
        $discount = $coupon ? Coupons::discount($coupon, $subtotal, $code) : 0.0;
        $net = round($subtotal - $discount, $dp);
        $taxable = (int) $product['taxable'] === 1;
        $taxAmt = $taxable ? Tax::split($net, $tax, $code)['tax'] : 0.0;
        $added = $tax['included'] ? 0.0 : $taxAmt;
        $shipping = 0.0;
        if ((int) $product['requires_shipping'] === 1) {
            $shipping = $this->perCurrencyAmount(setting('store_shipping_fee', ''), $code);
        }
        $fee = 0.0;
        if (setting('store_fee_enabled', '0') === '1' && $net + $added + $shipping > 0) {
            $pct = (float) setting('store_fee_percent', '0');
            $fixed = $this->perCurrencyAmount(setting('store_fee_fixed', ''), $code);
            $fee = round(($net + $added + $shipping) * $pct / 100 + $fixed, $dp);
        }
        return [
            'subtotal' => $subtotal,
            'discount' => $discount,
            'tax' => $taxAmt,
            'tax_included' => $tax['included'] && $taxAmt > 0,
            'tax_label' => Tax::label($tax),
            'tax_name' => (string) $tax['name'],
            'tax_reverse' => $taxable && $tax['reverse'],
            'shipping' => $shipping,
            'fee' => $fee,
            'total' => round($net + $added + $shipping + $fee, $dp),
        ];
    }

    // The tax for the buyer at this checkout: the country they picked (else where they seem to be),
    // and their tax ID when they're buying for a business
    private function taxFromPost(): array
    {
        $bill = is_array($_POST['bill'] ?? null) ? $_POST['bill'] : [];
        $country = Tax::country($bill['country'] ?? '') ?: Tax::guessCountry(auth());
        return Tax::rate('store', $country, trim((string) ($bill['tax_id'] ?? '')));
    }

    // The business details typed at checkout, for the invoice (null when none)
    private function billingFromPost(): ?array
    {
        $bill = is_array($_POST['bill'] ?? null) ? $_POST['bill'] : [];
        $taxId = trim(preg_replace('/\s+/', ' ', (string) ($bill['tax_id'] ?? '')));
        $out = array_filter([
            'company' => mb_substr(trim(preg_replace('/\s+/', ' ', (string) ($bill['company'] ?? ''))), 0, 190),
            'tax_id' => preg_match('/^[A-Za-z0-9][A-Za-z0-9 .\/-]{1,62}$/', $taxId) ? strtoupper($taxId) : '',
            'address' => mb_substr(trim(str_replace("\r", '', (string) ($bill['address'] ?? ''))), 0, 500),
            'country' => Tax::country($bill['country'] ?? ''),
        ], fn($v) => $v !== '');
        return $out ?: null;
    }

    // The lines under a checkout: subtotal, the code, tax, shipping, fee and total
    public static function breakdownHtml(array $t, array $cur, ?string $couponCode = null): string
    {
        $line = function ($l, $v, $minus = false) use ($cur) {
            return '<div style="display:flex;justify-content:space-between;padding:3px 0;color:var(--text-2);"><span>' . $l . '</span><span>'
                . ($minus ? '−' : '') . format_currency($v, $cur['code']) . '</span></div>';
        };
        $h = $line(te('Subtotal'), $t['subtotal']);
        if (($t['discount'] ?? 0) > 0) {
            $h .= $line(te('Code {code}', ['code' => (string) $couponCode]), $t['discount'], true);
        }
        if ($t['tax'] > 0 && empty($t['tax_included'])) {
            $h .= $line(htmlspecialchars($t['tax_label'] ?? t('Tax')), $t['tax']);
        } elseif (!empty($t['tax_reverse'])) {
            $h .= $line(te('{tax}, reverse charge', ['tax' => (($t['tax_name'] ?? '') ?: t('Tax')) . ' 0%']), 0);
        }
        if ($t['shipping'] > 0) $h .= $line(te('Shipping'), $t['shipping']);
        if ($t['fee'] > 0) $h .= $line(htmlspecialchars(setting('store_fee_label', 'Processing fee')), $t['fee']);
        $h .= '<div style="display:flex;justify-content:space-between;padding:8px 0 0;font-weight:800;font-size:17px;"><span>' . te('Total') . '</span><span style="color:var(--accent-ink);">' . format_currency($t['total'], $cur['code']) . '</span></div>';
        if ($t['tax'] > 0 && !empty($t['tax_included'])) {
            $h .= '<div style="display:flex;justify-content:space-between;padding:4px 0 0;font-size:12.5px;color:var(--text-2);"><span>' . te('Includes {tax}', ['tax' => $t['tax_label'] ?? t('tax')])
                . '</span><span>' . format_currency($t['tax'], $cur['code']) . '</span></div>';
        }
        return $h;
    }

    // The discount code typed at checkout, when there is one. A code that can't be used sends the
    // buyer back to say why. $productId 0: a page's own items (a code for some products only is not for them).
    private function couponFor(int $productId, string $currency, string $email, string $backUrl): ?array
    {
        $code = Coupons::normalize((string) ($_POST['coupon'] ?? ''));
        if ($code === '') {
            return null;
        }
        $c = Coupons::find($code);
        if (!$c) {
            rate_limit_hit('coupon:' . client_ip(), 10, 600);
        }
        $why = $c ? Coupons::problem($c, 'store', $productId, $currency, auth()['id'] ?? null, $email) : t("There's no code {code}. Check it and try again.", ['code' => $code]);
        if ($why !== null) {
            redirect_with($backUrl, 'error', $why);
        }
        return $c;
    }

    // POST store/coupon: what a discount code takes off this checkout, shown before paying.
    // For a page's own items: the percentage or amount (the page works out the lines). For products:
    // each product's lines with the code.
    public function couponPreview()
    {
        $this->ensureEnabled();
        header('Content-Type: application/json');
        header('Cache-Control: no-store');
        $answer = function (array $a) {
            echo json_encode($a);
            exit;
        };
        $limitKey = 'coupon:' . client_ip();
        if (rate_limited($limitKey, 10)) {
            $answer(['ok' => false, 'message' => t('Too many codes tried. Please wait a few minutes.')]);
        }
        $code = Coupons::normalize((string) ($_POST['coupon'] ?? ''));
        $c = $code !== '' ? Coupons::find($code) : null;
        if (!$c) {
            if ($code !== '') {
                rate_limit_hit($limitKey, 10, 600);
            }
            $answer(['ok' => false, 'message' => $code === '' ? t('Type a discount code.') : t("There's no code {code}. Check it and try again.", ['code' => $code])]);
        }
        $cur = $this->storeCurrency();
        $user = auth();
        $email = trim((string) ($_POST['buyer_email'] ?? ''));
        $email = filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : ($user['email'] ?? null);
        $page = !empty($_POST['page']) ? $this->activePage((string) $_POST['page']) : null;
        $label = t('Code {code}: {discount}.', ['code' => $c['code'], 'discount' => Coupons::label($c, $cur['code'])]);

        if ($page && !empty($this->pageItems($page))) {
            $why = Coupons::problem($c, 'store', 0, $cur['code'], $user['id'] ?? null, $email);
            if ($why !== null) {
                $answer(['ok' => false, 'message' => $why]);
            }
            $answer(['ok' => true, 'code' => $c['code'], 'message' => $label,
                'percent' => $c['kind'] === 'fixed' ? 0 : (float) $c['percent'],
                'amount' => $c['kind'] === 'fixed' ? (float) Coupons::amountIn($c, $cur['code']) : 0]);
        }

        $products = $page
            ? array_values(array_filter(array_map(fn($id) => $this->activeProductById($id), $this->pageProductIds($page))))
            : array_values(array_filter([$this->activeProduct((string) ($_POST['slug'] ?? ''))]));
        if (!$products) {
            $answer(['ok' => false, 'message' => t('Checkout is unavailable.')]);
        }
        $out = [];
        $why = null;
        foreach ($products as $p) {
            $problem = Coupons::problem($c, 'store', (int) $p['id'], $cur['code'], $user['id'] ?? null, $email);
            $why ??= $problem;
            $t = $this->computeTotals($p, $cur, $problem === null ? $c : null, $this->taxFromPost());
            $out[$p['slug']] = [
                'applies' => $problem === null,
                'requiresShipping' => (int) $p['requires_shipping'] === 1,
                'subtotal' => format_currency($t['subtotal'], $cur['code']),
                'total' => format_currency($t['total'], $cur['code']),
                'totalRaw' => $t['total'],
                'breakdown' => self::breakdownHtml($t, $cur, $c['code']),
            ];
        }
        if (!array_filter(array_column($out, 'applies'))) {
            $answer(['ok' => false, 'message' => $why]);
        }
        $answer(['ok' => true, 'code' => $c['code'], 'message' => $label, 'products' => $out]);
    }

    // POST store/quote: each product's lines for the country (and tax ID) the buyer picked, with the
    // discount code typed when it applies. Nothing is checked out.
    public function quote()
    {
        $this->ensureEnabled();
        header('Content-Type: application/json');
        header('Cache-Control: no-store');
        $cur = $this->storeCurrency();
        $page = !empty($_POST['page']) ? $this->activePage((string) $_POST['page']) : null;
        $products = $page
            ? array_values(array_filter(array_map(fn($id) => $this->activeProductById($id), $this->pageProductIds($page))))
            : array_values(array_filter([$this->activeProduct((string) ($_POST['slug'] ?? ''))]));
        $code = Coupons::normalize((string) ($_POST['coupon'] ?? ''));
        $c = $code !== '' && !rate_limited('coupon:' . client_ip(), 10) ? Coupons::find($code) : null;
        $user = auth();
        $email = trim((string) ($_POST['buyer_email'] ?? ''));
        $email = filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : ($user['email'] ?? null);
        $tax = $this->taxFromPost();
        $out = [];
        foreach ($products as $p) {
            $applies = $c && Coupons::problem($c, 'store', (int) $p['id'], $cur['code'], $user['id'] ?? null, $email) === null;
            $t = $this->computeTotals($p, $cur, $applies ? $c : null, $tax);
            $out[$p['slug']] = [
                'applies' => $applies,
                'requiresShipping' => (int) $p['requires_shipping'] === 1,
                'subtotal' => format_currency($t['subtotal'], $cur['code']),
                'total' => format_currency($t['total'], $cur['code']),
                'totalRaw' => $t['total'],
                'breakdown' => self::breakdownHtml($t, $cur, $applies ? $c['code'] : null),
            ];
        }
        echo json_encode(['ok' => (bool) $out, 'products' => $out]);
        exit;
    }

    private function fieldsOf($product): array
    {
        $arr = !empty($product['custom_fields']) ? json_decode((string) $product['custom_fields'], true) : null;
        return is_array($arr) ? $arr : [];
    }

    private function seoOf($row, $fallbackTitle): array
    {
        return [
            'title' => trim((string) ($row['seo_title'] ?? '')) ?: $fallbackTitle,
            'description' => trim((string) ($row['seo_description'] ?? '')),
            'og_image' => trim((string) ($row['og_image'] ?? '')) ?: trim((string) ($row['image_path'] ?? '')),
        ];
    }

    private function pixelsOf($row): array
    {
        return [
            'meta_id' => trim((string) ($row['meta_pixel_id'] ?? '')),
            'tiktok_id' => trim((string) ($row['tiktok_pixel_id'] ?? '')),
        ];
    }
}
