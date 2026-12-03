<?php

// The two addresses every gateway in payments/ uses:
//   /pay/{id}/return  where the gateway sends the buyer back after paying (or not)
//   /pay/{id}/notify  where the gateway's server reports payments (its webhook)
// The gateway reads and verifies each one (PaymentGateway::confirm). Here its answer is checked
// against the order (the order exists, was started with this gateway, and the amount and currency
// paid are exactly the order's), then the order is fulfilled once, whichever arrives first.
class PaymentController
{
    public function back($id)
    {
        $entry = $this->gateway((string) $id);
        if ($entry === null) {
            abort(404);
        }
        $orderNumber = is_string($_GET['order'] ?? null) ? $_GET['order'] : '';
        $order = $this->order($orderNumber);
        if ($order === null || $order['gateway'] !== $entry['id']) {
            redirect_with(url(auth() ? 'subscription' : ''), 'error', t("We couldn't find that order."));
        }

        $result = $this->confirm($entry, 'return', $orderNumber, $order['payment_id']);
        if ($result !== null) {
            $order = $this->apply($entry, $result) ?? $order;
        }

        if ($order['kind'] === 'store') {
            $this->backToStore($order);
        }
        // A subscription: the buyer's plan page, with the same window every gateway's buyers get
        $codes = ['paid' => '3', 'failed' => '2', 'cancelled' => '4'];
        if (isset($codes[$order['status']])) {
            $_SESSION['payment_modal'] = [
                'status' => $codes[$order['status']],
                'description' => $order['status'] === 'paid' ? t('Success') : ($order['status'] === 'cancelled' ? t('Cancelled') : t('Payment failed')),
                'order_number' => $order['number'],
            ];
            redirect(url('subscription' . ($order['status'] === 'paid' ? '?payment=success' : '')));
        }
        redirect_with(url('subscription'), 'success', t('{gateway} is still confirming your payment. Your access updates here as soon as it does, usually within a minute.', ['gateway' => $entry['name']]));
    }

    public function notify($id)
    {
        $entry = $this->gateway((string) $id);
        if ($entry === null) {
            http_response_code(404);
            echo 'Unknown payment method';
            exit;
        }
        $result = $this->confirm($entry, 'notify', '', null);
        if ($result === null) {
            // Not proven: tell the gateway (and the admin reading its delivery log)
            http_response_code(400);
            echo 'Not verified';
            exit;
        }
        try {
            $this->apply($entry, $result);
        } catch (Throwable $e) {
            logSystemError('error', $entry['name'] . ' notification for ' . ($result['order'] ?? '?') . ': ' . $e->getMessage(), __FILE__, __LINE__);
            http_response_code(500); // the gateway delivers it again later
            echo 'Try again';
            exit;
        }
        http_response_code(200);
        try {
            echo $entry['gateway']->acknowledge($result);
        } catch (Throwable $e) {
            echo 'OK';
        }
        exit;
    }

    // A gateway from payments/ that the admin turned on.
    private function gateway(string $id): ?array
    {
        $entry = preg_match('/^[a-z][a-z0-9_]{0,31}$/', $id) ? payment_gateway($id) : null;
        return ($entry && !$entry['builtin'] && payment_gateway_enabled($id)) ? $entry : null;
    }

    // Ask the gateway what this request proves: null, or a result with a valid status.
    private function confirm(array $entry, string $kind, string $orderNumber, $reference): ?array
    {
        $headers = [];
        foreach ($_SERVER as $k => $v) {
            if (str_starts_with($k, 'HTTP_')) {
                $headers[strtolower(str_replace('_', '-', substr($k, 5)))] = (string) $v;
            } elseif (in_array($k, ['CONTENT_TYPE', 'CONTENT_LENGTH'], true)) {
                $headers[strtolower(str_replace('_', '-', $k))] = (string) $v;
            }
        }
        try {
            $result = $entry['gateway']->confirm([
                'kind' => $kind,
                'query' => $_GET,
                'post' => $_POST,
                'body' => (string) file_get_contents('php://input'),
                'headers' => $headers,
                'order' => $orderNumber,
                'reference' => $reference,
            ]);
        } catch (Throwable $e) {
            logSystemError('error', $entry['name'] . " couldn't read a " . ($kind === 'return' ? "buyer's return" : 'notification') . ': ' . $e->getMessage(), __FILE__, __LINE__);
            return null;
        }
        if (!is_array($result) || !is_string($result['order'] ?? null)
            || !in_array($result['status'] ?? null, ['paid', 'pending', 'failed', 'cancelled'], true)) {
            return null;
        }
        // A return is about the order in its own address, nothing else
        if ($kind === 'return' && $result['order'] !== $orderNumber) {
            return null;
        }
        return $result;
    }

    // Record what the gateway confirmed. Returns the order as it is afterwards (null: no such order).
    private function apply(array $entry, array $result): ?array
    {
        $order = $this->order($result['order']);
        if ($order === null || $order['gateway'] !== $entry['id']) {
            logSystemError('warning', $entry['name'] . ' confirmed order ' . substr($result['order'], 0, 60) . ', which was not started with it here; nothing was changed', __FILE__, __LINE__);
            return null;
        }
        $ref = isset($result['reference']) && is_scalar($result['reference']) && (string) $result['reference'] !== ''
            ? substr((string) $result['reference'], 0, 100) : null;
        $status = $result['status'];

        if ($status === 'paid' && !money_matches($result['amount'] ?? null, $result['currency'] ?? null, $order['amount'], $order['currency'])) {
            $got = trim((is_scalar($result['amount'] ?? null) ? (string) $result['amount'] : '?') . ' ' . (is_string($result['currency'] ?? null) ? $result['currency'] : ''));
            logSystemError('warning', 'Order ' . $order['number'] . ' was paid ' . substr($got, 0, 40) . ' with ' . $entry['name'] . ' but asks '
                . $order['amount'] . ' ' . $order['currency'] . '; nothing was granted', __FILE__, __LINE__);
            $this->mark($order, 'failed', 'Paid amount does not match the order; contact support', $ref);
            return $this->order($order['number']);
        }

        if ($status === 'paid') {
            if ($order['kind'] === 'subscription') {
                (new SubscriptionController())->updateSubscription($order['number'], 'paid', $ref, 'Paid with ' . $entry['name'], $result);
            } else {
                (new StoreController())->finalizeByOrderNumber($order['number'], $ref, $entry['id']);
            }
        } elseif ($status === 'failed' || $status === 'cancelled') {
            $this->mark($order, $status, $status === 'failed' ? 'Payment failed' : 'Payment cancelled', $ref);
        }
        return $this->order($order['number']);
    }

    // Mark an order that isn't paid as failed or cancelled (a paid order stays paid).
    private function mark(array $order, string $status, string $description, ?string $ref): void
    {
        $table = $order['kind'] === 'store' ? 'orders' : 'subscriptions';
        db()->prepare("UPDATE $table SET status = ?, status_description = ?, payment_id = COALESCE(?, payment_id) WHERE order_number = ? AND status <> 'paid'")
            ->execute([$status, $description, $ref, $order['number']]);
    }

    // An order by number, from the plans (subscriptions) or the store (orders).
    private function order(string $number): ?array
    {
        if ($number === '' || strlen($number) > 100) {
            return null;
        }
        $st = db()->prepare("SELECT order_number, amount, currency_code, status, gateway, payment_id FROM subscriptions WHERE order_number = ?");
        $st->execute([$number]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        $kind = 'subscription';
        if (!$row) {
            $st = db()->prepare("SELECT order_number, total AS amount, currency_code, status, gateway, payment_id FROM orders WHERE order_number = ?");
            $st->execute([$number]);
            $row = $st->fetch(PDO::FETCH_ASSOC);
            $kind = 'store';
        }
        if (!$row) {
            return null;
        }
        return [
            'kind' => $kind,
            'number' => $row['order_number'],
            'amount' => $row['amount'],
            'currency' => strtoupper((string) ($row['currency_code'] ?: global_currency()['code'])),
            'status' => (string) $row['status'],
            'gateway' => (string) ($row['gateway'] ?? ''),
            'payment_id' => $row['payment_id'] ?? null,
        ];
    }

    // A store buyer goes to the thank-you page when paid, else back to where they checked out.
    private function backToStore(array $order): void
    {
        $st = db()->prepare("SELECT * FROM orders WHERE order_number = ?");
        $st->execute([$order['number']]);
        $row = $st->fetch(PDO::FETCH_ASSOC) ?: null;
        $to = (new StoreController())->afterPaymentUrl($row);
        if ($order['status'] === 'paid') {
            redirect($to);
        }
        $pending = $order['status'] === 'pending';
        redirect_with($to, $pending ? 'success' : 'error', $pending
            ? t('Your payment is still being confirmed. We email you as soon as it is.')
            : t('Payment not completed.'));
    }
}
