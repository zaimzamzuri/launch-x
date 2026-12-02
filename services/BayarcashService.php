<?php

class BayarcashService
{
    protected $token;
    protected $secret;
    protected $isSandbox;

    public function __construct()
    {
        $this->isSandbox = setting('bayarcash_sandbox', '1') === '1';
        $prefix = $this->isSandbox ? 'sandbox' : 'live';

        $this->token = setting("bayarcash_api_token_{$prefix}", '');
        $this->secret = setting("bayarcash_api_secret_{$prefix}", '');
    }

    protected function getBaseUri()
    {
        // Defaults match the settings page, so an install whose settings aren't seeded yet still
        // calls Bayarcash's real API rather than "/"
        $uri = $this->isSandbox
            ? setting('bayarcash_base_uri_sandbox', 'https://api.console.bayarcash-sandbox.com/v3/')
            : setting('bayarcash_base_uri_live', 'https://api.console.bayar.cash/v3/');
        return rtrim($uri, '/') . '/';
    }

    protected function bearerToken()
    {
        return 'Bearer ' . $this->token;
    }

    public function initiatePayment($params)
    {
        $isSandbox = setting('bayarcash_sandbox', '1') === '1';
        $portalKey = setting($isSandbox ? 'bayarcash_portal_key_sandbox' : 'bayarcash_portal_key_live', '');

        // Collect enabled payment methods
        $enabledChannels = [];
        $allChannels = ['1', '12', '16', '18', '21', '6', '17'];
        foreach ($allChannels as $id) {
            if (setting("bayarcash_channel_$id", '1') === '1') {
                $enabledChannels[] = $id;
            }
        }

        $requestData = [
            'portal_key' => $portalKey,
            'order_number' => $params['order_number'],
            'amount' => $params['amount'],
            'payer_name' => $params['payer_name'] ?? 'User',
            'payer_email' => $params['user_email'],
            'return_url' => $params['return_url'] ?? url('subscription/callback'),
            'callback_url' => $params['callback_url'] ?? url('subscription/webhook'),
        ];

        if (!empty($enabledChannels)) {
            $requestData['payment_channel'] = $enabledChannels;
        }

        $res = $this->createPaymentIntent($requestData);
        return [
            'url' => $res['url'] ?? null,
            'id' => $res['id'] ?? null
        ];
    }

    public function createPaymentIntent($data)
    {
        $checksum = $this->generateChecksum($data);
        $data['checksum'] = $checksum;

        return $this->request('POST', 'payment-intents', $data);
    }

    protected function generateChecksum($data)
    {
        $paymentChannel = $data['payment_channel'] ?? [];
        $paymentChannel = is_array($paymentChannel) ? $paymentChannel : [$paymentChannel];
        $paymentChannel = implode(',', $paymentChannel);

        $payload = [
            'payment_channel' => $paymentChannel,
            'order_number' => $data['order_number'],
            'amount' => $data['amount'],
            'payer_name' => $data['payer_name'],
            'payer_email' => $data['payer_email'],
        ];

        ksort($payload);
        $payloadString = implode('|', $payload);

        return hash_hmac('sha256', $payloadString, $this->secret);
    }

    // Whether callbacks can be checked at all. With no secret, the "checksum" is one anyone can work
    // out, so every callback is refused until the admin sets one.
    public function canVerify(): bool
    {
        return $this->secret !== '';
    }

    // The fields Bayarcash signs, in its order, as they arrived (only non-empty text values).
    private function signedPayload($data): string
    {
        $fields = [
            'record_type',
            'transaction_id',
            'exchange_reference_number',
            'exchange_transaction_id',
            'order_number',
            'currency',
            'amount',
            'payer_name',
            'payer_email',
            'payer_bank_name',
            'status',
            'status_description'
        ];

        $payload = [];
        foreach ($fields as $field) {
            if (isset($data[$field]) && is_scalar($data[$field]) && (string) $data[$field] !== '') {
                $payload[$field] = (string) $data[$field];
            }
        }

        ksort($payload);
        return implode('|', $payload);
    }

    public function verifyReturnUrl($data)
    {
        if (!is_array($data) || !$this->canVerify()) {
            return false;
        }
        $checksum = $data['checksum'] ?? '';
        if (!is_string($checksum) || $checksum === '') {
            return false;
        }
        $expected = hash_hmac('sha256', $this->signedPayload($data), $this->secret);

        return hash_equals($expected, strtolower($checksum));
    }

    // For the payment debug panel. Never includes the checksum this server expects: shown to the
    // buyer, that would let anyone sign a made-up "paid" callback.
    public function getDebugInfo($data)
    {
        return [
            'payload_string' => is_array($data) ? $this->signedPayload($data) : '',
            'checksum_ok' => $this->verifyReturnUrl($data),
            'secret_set' => $this->canVerify(),
        ];
    }

    // Whether a signed "paid" record is for what the order asked: the same amount, in its currency.
    public static function paidAsOrdered($data, $amount, $currency = 'MYR'): bool
    {
        if (!is_array($data) || !isset($data['amount']) || !is_numeric($data['amount'])) {
            return false;
        }
        if (abs((float) $data['amount'] - (float) $amount) > 0.005) {
            return false;
        }
        $paidIn = strtoupper(trim((string) ($data['currency'] ?? '')));
        return $paidIn === '' || $paidIn === strtoupper((string) ($currency ?: 'MYR'));
    }

    public function verifyWebhook($data)
    {
        return $this->verifyReturnUrl($data);
    }

    protected function request($method, $endpoint, $data = [])
    {
        $url = $this->getBaseUri() . $endpoint;
        $ch = curl_init($url);

        $headers = [
            'Authorization: ' . $this->bearerToken(),
            'Accept: application/json',
            'Content-Type: application/json',
        ];

        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);

        if ($method === 'POST') {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
        }

        $response = curl_exec($ch);
        if ($response === false) {
            $error = curl_error($ch);
            curl_close($ch);
            throw new Exception("CURL Error: $error");
        }

        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $decoded = json_decode($response, true);

        if ($httpCode >= 200 && $httpCode < 300) {
            return $decoded;
        }

        $msg = $decoded['message'] ?? "";
        if ($msg === "") {
            $msg = "Status Code: $httpCode | Body: " . substr($response, 0, 200);
        }
        throw new Exception("BAYARCASH API ERROR: " . $msg);
    }

    public function getTransactionByOrderNo($orderNumber)
    {
        // Bayarcash v2 search endpoint
        return $this->request('GET', "transactions?order_number=" . urlencode($orderNumber));
    }
}
