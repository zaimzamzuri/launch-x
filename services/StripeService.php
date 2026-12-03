<?php

class StripeService
{
    protected $secretKey;
    protected $webhookSecret;
    protected $allowedMethods;

    public function __construct()
    {
        $isSandbox = setting('stripe_sandbox', '1') === '1';
        $this->secretKey = setting($isSandbox ? 'stripe_sk_test' : 'stripe_sk_live', '');
        $this->webhookSecret = setting($isSandbox ? 'stripe_webhook_secret_test' : 'stripe_webhook_secret_live', '');
        $this->allowedMethods = array_filter(array_map('trim', explode(',', setting('stripe_methods', ''))));
    }

    public function initiatePayment($params)
    {
        return $this->createCheckoutSession(
            $params['order_number'],
            $params['amount'],
            $params['plan_name'],
            $params['user_email'],
            $params['currency'] ?? null,
            $params['success_url'] ?? null,
            $params['cancel_url'] ?? null
        );
    }

    public function createCheckoutSession($orderNumber, $amount, $planName, $userEmail, $currency = null, $successUrl = null, $cancelUrl = null)
    {
        if (empty($this->secretKey)) {
            throw new Exception("Stripe secret key not configured.");
        }

        $currency = strtolower((string) ($currency ?: global_currency()['code']));

        $ch = $this->curl(self::api() . '/v1/checkout/sessions');
        curl_setopt($ch, CURLOPT_POST, 1);

        $postFields = [
            'success_url' => $successUrl ?: url('subscription/stripe-success?session_id={CHECKOUT_SESSION_ID}'),
            'cancel_url' => $cancelUrl ?: url('subscription?payment=failed'),
            'mode' => 'payment',
            'client_reference_id' => $orderNumber,
            'customer_email' => $userEmail,
            'line_items[0][price_data][currency]' => $currency,
            'line_items[0][price_data][product_data][name]' => $planName,
            'line_items[0][price_data][unit_amount]' => stripe_major_to_minor($amount, $currency),
            'line_items[0][quantity]' => 1,
        ];

        if (!empty($this->allowedMethods)) {
            $postFields['payment_method_types'] = array_values($this->allowedMethods);
        }

        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($postFields));
        
        $result = curl_exec($ch);
        if (curl_errno($ch)) {
            $error = curl_error($ch);
            curl_close($ch);
            throw new Exception('Stripe cURL Error: ' . $error);
        }
        curl_close($ch);
        
        return json_decode($result, true);
    }

    public function getSession($sessionId)
    {
        // (The id can come from the address bar, on the success page: only a session id is asked for.)
        if (empty($this->secretKey) || !is_string($sessionId) || !preg_match('/^cs_[A-Za-z0-9_]{1,250}$/', $sessionId)) {
            return null;
        }
        $ch = $this->curl(self::api() . '/v1/checkout/sessions/' . urlencode($sessionId));
        $result = curl_exec($ch);
        curl_close($ch);
        
        return json_decode($result, true);
    }

    // Look up a Stripe customer id by email (used by the manual "recheck" fallback).
    public function findCustomerIdByEmail($email)
    {
        if (empty($this->secretKey) || empty($email)) {
            return null;
        }
        $ch = $this->curl(self::api() . '/v1/customers?' . http_build_query(['email' => $email, 'limit' => 1]));
        $result = curl_exec($ch);
        curl_close($ch);
        $data = json_decode($result, true);
        return $data['data'][0]['id'] ?? null;
    }

    // Return the customer's latest active subscription object (with price expanded), or null.
    public function getActiveSubscription($customerId)
    {
        if (empty($this->secretKey) || empty($customerId)) {
            return null;
        }
        $ch = $this->curl(self::api() . '/v1/subscriptions?' . http_build_query([
            'customer' => $customerId,
            'status' => 'active',
            'limit' => 1,
            'expand' => ['data.items.data.price'],
        ]));
        $result = curl_exec($ch);
        curl_close($ch);
        $data = json_decode($result, true);
        return $data['data'][0] ?? null;
    }

    // Return the Stripe Price id of the first line item on a Checkout Session (for plan binding/verification).
    public function getSessionLinePriceId($sessionId)
    {
        if (empty($this->secretKey) || empty($sessionId)) {
            return null;
        }
        $ch = $this->curl(self::api() . '/v1/checkout/sessions/' . urlencode($sessionId) . '?' . http_build_query(['expand' => ['line_items']]));
        $result = curl_exec($ch);
        curl_close($ch);
        $data = json_decode($result, true);
        return $data['line_items']['data'][0]['price']['id'] ?? null;
    }

    // Fetch a single Subscription by id (price expanded). Used to backfill the first invoice id
    // when a subscription-mode Checkout Session reports a null invoice.
    public function getSubscription($subscriptionId)
    {
        if (empty($this->secretKey) || empty($subscriptionId)) {
            return null;
        }
        $ch = $this->curl(self::api() . '/v1/subscriptions/' . urlencode($subscriptionId) . '?' . http_build_query(['expand' => ['items.data.price']]));
        $result = curl_exec($ch);
        curl_close($ch);
        return json_decode($result, true) ?: null;
    }

    // Fetch a Charge object (used to resolve a dispute back to its invoice/customer).
    public function getCharge($chargeId)
    {
        if (empty($this->secretKey) || empty($chargeId)) {
            return null;
        }
        $ch = $this->curl(self::api() . '/v1/charges/' . urlencode($chargeId));
        $result = curl_exec($ch);
        curl_close($ch);
        return json_decode($result, true) ?: null;
    }

    // A Stripe-Signature header is good when one of its v1 signatures is this site's, over the body
    // as it arrived, and it was made in the last 5 minutes (so an old event can't be sent again).
    public function verifyWebhook($payload, $sigHeader, int $tolerance = 300)
    {
        if (!$this->webhookSecret || !is_string($sigHeader) || $sigHeader === '') {
            return false;
        }

        $t = null;
        $signatures = [];
        foreach (explode(',', $sigHeader) as $part) {
            [$k, $v] = array_pad(explode('=', trim($part), 2), 2, '');
            if ($k === 't' && ctype_digit($v)) {
                $t = (int) $v;
            } elseif ($k === 'v1' && $v !== '') {
                $signatures[] = $v;
            }
        }
        if ($t === null || !$signatures || abs(time() - $t) > $tolerance) {
            return false;
        }

        $expected = hash_hmac('sha256', $t . '.' . $payload, $this->webhookSecret);
        foreach ($signatures as $signature) {
            if (hash_equals($expected, $signature)) {
                return true;
            }
        }
        return false;
    }

    // Cancel a subscription now (when its account is deleted). True when Stripe confirms it.
    public function cancelSubscription($subscriptionId): bool
    {
        if (empty($this->secretKey) || empty($subscriptionId)) {
            return false;
        }
        $ch = $this->curl(self::api() . '/v1/subscriptions/' . urlencode($subscriptionId));
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'DELETE');
        $data = json_decode((string) curl_exec($ch), true);
        curl_close($ch);
        return ($data['status'] ?? '') === 'canceled';
    }

    // A Stripe billing portal page for a customer: their card, invoices, and cancelling a
    // subscription. Null when Stripe isn't set up or the portal isn't turned on in Stripe.
    public function billingPortalUrl($customerId, string $returnUrl): ?string
    {
        if (empty($this->secretKey) || empty($customerId)) {
            return null;
        }
        $ch = $this->curl(self::api() . '/v1/billing_portal/sessions');
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query(['customer' => $customerId, 'return_url' => $returnUrl]));
        $data = json_decode((string) curl_exec($ch), true);
        curl_close($ch);
        return $data['url'] ?? null;
    }

    // Move a subscription to another price (a member switching plans). Stripe charges the
    // difference for the rest of the period now, with the unused part of the old price taken off,
    // and keeps the renewal date (unless the new price renews on another cycle). If that payment
    // fails, nothing changes: the subscription comes back with a pending_update, and its
    // latest_invoice (expanded) can be paid to finish the switch. $prorationDate makes the charge the
    // one a preview showed. The subscription, or ['error' => ...], or null.
    public function changeSubscriptionPrice(string $subscriptionId, string $itemId, string $priceId, ?int $prorationDate = null): ?array
    {
        if (empty($this->secretKey) || $subscriptionId === '' || $itemId === '' || $priceId === '') {
            return null;
        }
        $fields = [
            'items' => [['id' => $itemId, 'price' => $priceId]],
            'proration_behavior' => 'always_invoice',
            'payment_behavior' => 'pending_if_incomplete',
            'expand' => ['latest_invoice'],
        ];
        if ($prorationDate) {
            $fields['proration_date'] = $prorationDate;
        }
        $ch = $this->curl(self::api() . '/v1/subscriptions/' . urlencode($subscriptionId));
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($fields));
        $data = json_decode((string) curl_exec($ch), true);
        curl_close($ch);
        return is_array($data) ? $data : null;
    }

    // What changeSubscriptionPrice() would charge, without changing anything: the invoice Stripe
    // would make (amount_due, currency, and its lines with their periods). Null when Stripe can't say.
    public function previewPriceChange(string $customerId, string $subscriptionId, string $itemId, string $priceId, int $prorationDate): ?array
    {
        if (empty($this->secretKey) || $customerId === '' || $subscriptionId === '' || $itemId === '' || $priceId === '') {
            return null;
        }
        $ch = $this->curl(self::api() . '/v1/invoices/create_preview');
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query([
            'customer' => $customerId,
            'subscription' => $subscriptionId,
            'subscription_details' => [
                'items' => [['id' => $itemId, 'price' => $priceId]],
                'proration_behavior' => 'always_invoice',
                'proration_date' => $prorationDate,
            ],
        ]));
        $data = json_decode((string) curl_exec($ch), true);
        curl_close($ch);
        return is_array($data) && isset($data['amount_due']) ? $data : null;
    }

    // Stripe's API, or on a test install (SSO_TEST_BASE in config.php) the tests' stand-in for it
    private static function api(): string
    {
        return defined('SSO_TEST_BASE') && SSO_TEST_BASE !== '' ? rtrim(SSO_TEST_BASE, '/') . '/stripe' : 'https://api.stripe.com';
    }

    // A request to Stripe's API with this site's secret key, which gives up after 30 seconds.
    private function curl(string $url)
    {
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_USERPWD, $this->secretKey . ':');
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);
        return $ch;
    }
}
