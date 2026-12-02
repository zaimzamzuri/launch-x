<?php

// An example payment gateway, for a made-up service called "Example Pay". It has the shape most
// hosted checkouts have:
//   - start() creates a checkout through the service's API and sends the buyer to its payment page;
//   - confirm() trusts a notification only when its signature is right, and for a buyer coming
//     back it asks the API about the payment, because a return address proves nothing.
// It isn't loaded from here (only payments/*Gateway.php is). The automated tests copy it to
// payments/ and run it against a stand-in for Example Pay (tests/fake-idp.php).

class ExampleGateway extends PaymentGateway
{
    public function id(): string
    {
        return 'example';
    }

    public function name(): string
    {
        return 'Example Pay';
    }

    public function description(): string
    {
        return 'Card or bank transfer';
    }

    public function icon(): string
    {
        return 'fa-solid fa-credit-card';
    }

    public function currencies(): array
    {
        return ['USD', 'EUR', 'GBP', 'MYR', 'JPY'];
    }

    public function fields(): array
    {
        return [
            ['key' => 'secret_key', 'label' => 'Secret API key', 'type' => 'secret', 'placeholder' => 'sk_test_... or sk_live_...',
                'help' => 'Example Pay dashboard > Developers > API keys. A test key takes test payments only.'],
            ['key' => 'webhook_secret', 'label' => 'Notification signing secret', 'type' => 'secret', 'placeholder' => 'whsec_...',
                'help' => 'Example Pay dashboard > Developers > Notifications, after you add the notification address shown here.'],
            ['key' => 'api_url', 'label' => 'API address', 'type' => 'text', 'default' => 'https://api.example-pay.test/v1',
                'help' => 'Leave it as it is unless Example Pay gives you another one.'],
        ];
    }

    public function start(array $payment): array
    {
        if ($this->setting('secret_key') === '') {
            throw new RuntimeException('the secret API key is not set (Settings > Payment Gateways)');
        }
        $res = $this->http('POST', $this->api('/checkouts'), $this->auth(), [
            'amount' => $payment['amount_minor'],       // Example Pay takes minor units (cents)
            'currency' => $payment['currency'],
            'reference' => $payment['order'],           // comes back in every notification
            'description' => $payment['description'],
            'customer_email' => $payment['customer']['email'],
            'success_url' => $payment['return_url'],
            'cancel_url' => $payment['cancel_url'],
            'notify_url' => $payment['notify_url'],
        ]);
        if ($res['status'] >= 300 || !is_string($res['json']['url'] ?? null)) {
            $why = $res['json']['error']['message'] ?? substr($res['body'], 0, 200);
            throw new RuntimeException('Example Pay refused the checkout (HTTP ' . $res['status'] . '): ' . $why);
        }
        return ['url' => $res['json']['url'], 'reference' => (string) ($res['json']['id'] ?? '')];
    }

    public function confirm(array $request): ?array
    {
        if ($request['kind'] === 'notify') {
            // A notification counts only when Example Pay signed this exact body
            if (!$this->signed($request['body'], (string) ($request['headers']['example-signature'] ?? ''))) {
                return null;
            }
            $event = json_decode($request['body'], true);
            $checkout = is_array($event['data'] ?? null) ? $event['data'] : null;
        } else {
            // A buyer coming back: ask the API about the checkout this order started
            $id = (string) ($request['reference'] ?? '');
            if (!preg_match('/^chk_[A-Za-z0-9]{1,64}$/', $id)) {
                return null;
            }
            $res = $this->http('GET', $this->api('/checkouts/' . $id), $this->auth());
            $checkout = $res['status'] === 200 ? $res['json'] : null;
        }

        if (!is_array($checkout) || !is_string($checkout['reference'] ?? null) || !is_string($checkout['currency'] ?? null)) {
            return null;
        }
        $statuses = ['paid' => 'paid', 'open' => 'pending', 'failed' => 'failed', 'expired' => 'cancelled'];
        $status = $statuses[$checkout['status'] ?? ''] ?? null;
        if ($status === null) {
            return null;
        }
        $currency = strtoupper($checkout['currency']);
        return [
            'order' => $checkout['reference'],
            'status' => $status,
            // What Example Pay says was paid, never the order's own amount: LaunchX compares the two
            'amount' => ((int) ($checkout['amount'] ?? 0)) / (10 ** currency_decimals($currency)),
            'currency' => $currency,
            'reference' => (string) ($checkout['id'] ?? ''),
        ];
    }

    // Example Pay signs a notification with a header "t=<unix time>,v1=<hex HMAC-SHA256 of "t.body">".
    private function signed(string $body, string $header): bool
    {
        $secret = $this->setting('webhook_secret');
        if ($secret === '' || !preg_match('/^t=(\d{1,12}),v1=([a-f0-9]{64})$/', $header, $m)) {
            return false;
        }
        if (abs(time() - (int) $m[1]) > 300) {
            return false; // more than 5 minutes old: a replay of an old notification
        }
        return hash_equals(hash_hmac('sha256', $m[1] . '.' . $body, $secret), $m[2]);
    }

    private function api(string $path): string
    {
        return rtrim($this->setting('api_url'), '/') . $path;
    }

    private function auth(): array
    {
        return ['Authorization: Bearer ' . $this->setting('secret_key')];
    }
}
