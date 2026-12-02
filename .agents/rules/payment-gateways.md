---
trigger: always_on
---

# Payment methods

There are two kinds of payment method:

- **Built in:** Stripe and Bayarcash, in `services/StripeService.php` and `services/BayarcashService.php`. They have their own routes (`subscription/callback`, `subscription/webhook`, `subscription/stripe-webhook`, `store/callback`, `store/webhook`) and settings cards. Change them only to fix them.
- **Added:** every other method is one file in `payments/`. This is the only way to add one.

## Add a payment method

1. Write one file, `payments/{Name}Gateway.php`, holding one class, `{Name}Gateway`, that extends `PaymentGateway` (`services/PaymentGateway.php`). The file name and the class name must match, and `{Name}` starts with a capital letter (`PaypalGateway`).
2. That's all. LaunchX finds the file on its own (`payment_gateway_files()` looks for `payments/*Gateway.php`). Don't `require` it in `public/index.php`, don't add routes, and don't change `SubscriptionController`, `StoreController`, the settings page or the plans page.
3. The file then gets its own card under Admin > Settings > Payment Gateways, with the fields from `fields()`, an on/off switch and its two addresses. Every method starts off. Checkout offers it only when it's on and takes the order's currency.

Start from `payments/examples/ExampleGateway.php`, a complete example. Files in `payments/examples/` are never loaded.

Site owners don't need to write code: the **Add a payment method** button under Admin > Settings > Payment Gateways gives them a blueprint to paste into an AI assistant. The blueprint is `docs/PAYMENT_GATEWAY_BLUEPRINT.md` with the base class, the example and the site's currencies filled in (`payment_blueprint()`). If you change what a gateway must do, update the base class, the blueprint and the example together.

## What a gateway must implement

- `id(): string`: lowercase letters, digits and `_`, starting with a letter, at most 32 characters. It can't be `stripe`, `bayarcash` or another gateway's id. Never change it once the gateway is in use: it names the settings (`pay_{id}_{key}`), the on/off switch (`gateway_{id}_enabled`) and the addresses.
- `name(): string`: the name buyers and the admin see.
- `start(array $payment): array`: create the payment at the service. `$payment` holds `order`, `amount` (text with the currency's decimals), `amount_minor` (integer), `currency`, `description`, `customer` (`name`, `email`), `return_url`, `cancel_url` and `notify_url`. Send the order number to the service as its reference. Return `['url' => the service's payment page, 'reference' => the service's id for the payment, or null]`. Throw an exception when it can't start: the buyer is told the payment couldn't start, and the message goes to Admin > Errors.
- `confirm(array $request): ?array`: read a buyer coming back (`kind` `'return'`) or a notification (`kind` `'notify'`). `$request` holds `kind`, `query`, `post`, `body` (raw), `headers` (lower-case names), and for a return `order` and `reference`. Return `null` when the request proves nothing. Otherwise return `['order' => ..., 'status' => 'paid' | 'pending' | 'failed' | 'cancelled', 'amount' => ..., 'currency' => ..., 'reference' => ...]`.

## What a gateway may implement

- `description(): string`: one line under the name at checkout (default: none).
- `icon(): string`: a Font Awesome 6 class (default `fa-solid fa-credit-card`).
- `currencies(): array`: ISO 4217 codes it can charge in; `[]` (the default) means any.
- `fields(): array`: what the admin fills in. Each field has `key`, `label`, `type` (`text`, `secret`, `textarea`, `toggle`, or `select` with `options`), and optionally `help`, `default` and `placeholder`.
- `acknowledge(?array $result): string`: the body of the answer to a notification (default `'OK'`). Override it only when the service wants a particular answer.

Tools the base class gives a gateway:

- `$this->setting($key)`: a value the admin saved for one of its `fields()`, or the field's default.
- `$this->http($method, $url, $headers, $body)`: an HTTPS request with time limits and certificates checked. An array body is sent as JSON (or as a form when the headers set a form `Content-Type`). Returns `status`, `body`, `json` and `headers`; throws a `RuntimeException` when no answer came.
- `$this->log($message, $level)`: a note in Admin > Errors. Never log keys, secrets or card details.

## The two addresses

For a gateway with id `{id}` (routes in `routes.php`, handled by `controllers/PaymentController.php`):

- `/pay/{id}/return?order=…` (GET): where the service sends the buyer back. A return only counts for the order in its own address. A subscription buyer goes to `/subscription`; a store buyer goes to the thank-you page when paid, or back to where they checked out.
- `/pay/{id}/notify` (GET or POST, no CSRF token needed): where the service reports payments. LaunchX answers 200 with `acknowledge()`'s text when it recorded the result, 400 "Not verified" when `confirm()` returned null, and 500 "Try again" when recording failed, so the service sends it again.

Both answer only for a gateway in `payments/` that loaded and is turned on.

## What LaunchX does for every gateway

For each result from `confirm()`, `PaymentController` checks that the order exists and was started with this gateway, and, for `'paid'`, that the amount and currency are exactly the order's. A paid result with the wrong amount marks the order failed and logs a warning. A good one grants the plan (`SubscriptionController::updateSubscription()`) or delivers the store order (`StoreController::finalizeByOrderNumber()`) once, whichever of the return and the notification arrives first. `'failed'` and `'cancelled'` mark an order that isn't paid; a paid order stays paid. A gateway never touches the database itself.

## Rules for the file

- Say `'paid'` only after checking with the service: a signature checked with `hash_equals()` over the raw `body`, or the service's API asked directly with the secret key. Never trust the fields of a return address on their own.
- The amount and currency in the result come from the service, never from the order.
- Plain PHP 8.1 or later. No Composer packages and no SDKs: call the API with `$this->http()`.
- Only the one class in the file: no functions outside it, no other classes. Private methods are fine.
- Every method's signature exactly as in `PaymentGateway`, or PHP refuses to load the file.
- No `echo`, `header()`, `exit`, `die`, `session_*` or `$_SESSION`, and no file writes. Return values; LaunchX answers the request.
- Keys and secrets come only from `$this->setting()`, never in the code, logs, exception messages or addresses.

A file that can't be used (a syntax error, a wrong class name, a class that doesn't extend `PaymentGateway`, a bad or taken id, or a fatal error while loading) is switched off on its own. The reason shows on the settings page and in Admin > Errors.

## Test it

Run the `payments` test group (`tests/run.php`); it installs `ExampleGateway` and pays through it. With a real service, make a paid, a failed and a cancelled payment in its test mode before turning the method on.
