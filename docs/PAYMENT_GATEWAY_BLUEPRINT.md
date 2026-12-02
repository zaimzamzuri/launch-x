<!-- TEMPLATE
This file is the template of the payment method blueprint. On a running site, get the filled-in
copy from Admin > Settings > Payment Gateways > "Add a payment method": it has the code of
services/PaymentGateway.php and payments/examples/ExampleGateway.php in place of the {{…}} marks,
and this site's currencies.
TEMPLATE -->
# Blueprint: add a payment method to a LaunchX site

> **For the site owner:** fill in the last section ("The payment method to add"), then paste this whole text into the AI assistant you use. You get one file back. Upload it to the `payments/` folder of your site, then follow the setup steps that come with it.

You are adding a payment method (a "gateway") to a website built on LaunchX, a PHP application that sells subscriptions and products. LaunchX already handles orders, prices, currencies, access, receipts and duplicate notifications. Your job is only the part that talks to the payment service: one PHP class in one file.

## What to deliver

1. **One file**, `payments/{Name}Gateway.php`, holding one class `{Name}Gateway` that extends `PaymentGateway`. `{Name}` is the service's name in letters and digits, starting with a capital (`PaypalGateway`, `MollieGateway`). The file name and the class name must match exactly.
2. **Setup steps for the site owner**, after the file:
   - where in the service's dashboard to find each value that `fields()` asks for;
   - which address to register for notifications (`https://<their site>/pay/<id>/notify`) and which events to turn on;
   - how to make a test payment in the service's test mode;
   - anything the account needs turned on first (a currency, a payment method).

Don't change any other file, and don't ask the owner to. Don't use Composer packages or the service's SDK: call its HTTP API with `$this->http()`.

## How LaunchX runs a gateway

1. **Upload.** The owner uploads the file. Settings › Payment Gateways shows a card for it with the fields from `fields()`, an on/off switch, and its two addresses. Buyers see nothing until the owner turns it on.
2. **Checkout.** A buyer picks the method. LaunchX offers it only when it's on and `currencies()` includes the order's currency. LaunchX saves the order as pending and calls `start($payment)`.
3. **Payment page.** `start()` creates the payment at the service and returns the address of its payment page. LaunchX keeps the returned `reference` with the order and sends the buyer there.
4. **Notification.** The service reports the payment to `/pay/{id}/notify`. LaunchX calls `confirm()` with `kind` `'notify'`, then answers:
   - HTTP 200 with `acknowledge()`'s text when it recorded the result;
   - 400 when `confirm()` returned null;
   - 500 when recording failed, so the service tries again.
5. **Return.** The buyer comes back to `/pay/{id}/return?order=…`. LaunchX calls `confirm()` with `kind` `'return'`, passing the order number and the stored reference. Then it shows the buyer the result: their plan page, or the store's thank-you page.
6. **Checks and fulfilment.** For every result, LaunchX checks three things:
   - the order exists;
   - it was started with this gateway;
   - for `'paid'`, the amount and currency are exactly the order's.

   Then it grants the plan or delivers the product **once**, whichever confirmation arrives first. A paid order never goes back to failed.

## The base class

This class is already on the site, in `services/PaymentGateway.php`. Don't copy it into your file and don't change it. Declare each method you write with exactly the signature shown here, the same parameter and return types, or PHP refuses to load the file.

```php
{{BASE_CLASS}}
```

Other LaunchX functions you can call:

| Function | Returns |
|---|---|
| `currency_decimals($code)` | how many decimals the currency has: 0 for JPY, 3 for KWD, 2 for most |
| `money_to_minor($amount, $code)` | the amount in minor units, as an integer (49.90 USD → 4990) |
| `url($path)` | an absolute address on the site |

## Rules

### Security

A mistake here lets people take plans or products without paying.

- **Verify every `'paid'` with the service itself.** Return `'paid'` only in one of these two cases:
  - the request carries a signature made with a secret that only the service and this site know, and you checked it with `hash_equals()`;
  - you asked the service's API about the payment, using the secret key.

  Never trust the fields of a return address, form fields, or an unsigned body on their own: anyone can send them.
- **Check signatures before decoding.** When the service signs notifications, check the signature over `$request['body']` exactly as received, before you decode anything. If the signature includes a timestamp, refuse ones more than 5 minutes old.
- **Unsigned notifications are only a hint.** Read the payment's id from the notification, then ask the API for that payment's status, amount and currency, and return what the API says.
- **Report what the service says was paid.** The amount and currency in your result must come from the service, never from the order or from `$payment`. LaunchX does the comparison.
- **Keep secrets in settings.** Get keys and secrets only from `$this->setting()`. Never write them into the code, a log message, an exception message or an address.
- **Treat all input as untrusted.** Check the type of every field of `$request` (`is_string`, `is_array`) before you use it.
- **Only return values.** Don't call `echo`, `header()`, `exit`, `die`, `session_*` or `$_SESSION`, and don't write files. LaunchX answers the request.

### Behaviour

- **`id()`**: short and lowercase (`'paypal'`, not `'PayPal'`), and never changed later. It can't be `stripe` or `bayarcash`, which are built in{{EXISTING_IDS}}.
- **`currencies()`**: only the currencies the service can charge in for this kind of account. Return `[]` only if it takes any currency.
- **`fields()`**: everything the owner must fill in, each with a `help` line saying exactly where to find it. If the service has separate test and live keys or addresses, add a `select` field for the mode, and fields for the keys of both modes.
- **`start()`**:
  - Send the order number (`$payment['order']`) as the service's merchant reference, order id or metadata, so it comes back in notifications.
  - Pass `return_url`, `cancel_url` and `notify_url` if the API accepts them with each payment. Otherwise, tell the owner in the setup steps to set them in the dashboard.
  - Send `amount_minor` if the API wants minor units (cents), or `amount` (a string) if it wants decimals.
  - When the service refuses, throw a `RuntimeException` with its error message and HTTP status. Never include a secret.
- **`confirm()`**: handle both kinds. Return:
  - `'pending'` for a payment that isn't final yet;
  - `'failed'` or `'cancelled'` for one that won't complete;
  - `null` when the request proves nothing.

  For a return, LaunchX passes `order` and `reference`, so the usual way is to ask the API about that payment.
- **`acknowledge()`**: override it only when the service wants a particular answer body to its notifications, such as `'SUCCESS'` or a JSON text.
- **Duplicates**: report the truth every time. LaunchX makes sure an order is granted once.
- **Code**:
  - Plain PHP 8.1 or later; this site runs {{PHP_VERSION}}.
  - No functions outside the class and no other classes in the file. Private methods are fine.
  - Every HTTP call goes through `$this->http()`, which uses HTTPS with time limits.

## A complete example

`ExampleGateway` connects a made-up service, "Example Pay": an API that creates checkouts, notifications signed with HMAC-SHA256, and an API lookup for buyers coming back.

Follow its structure, but use the real API of the service you're adding, as its documentation describes: endpoints, field names, signature scheme and status names. Don't guess an endpoint. If the documentation you were given doesn't cover something, say so in the setup steps.

```php
{{EXAMPLE}}
```

## Check before you answer

- [ ] One file, `payments/{Name}Gateway.php`, starting with `<?php`, with only the class `{Name}Gateway extends PaymentGateway` in it.
- [ ] Every method's signature exactly as in the base class.
- [ ] `'paid'` only after a verified signature or an API lookup. Signatures checked with `hash_equals()` over the raw body.
- [ ] Amount and currency in the result come from the service.
- [ ] The order number goes to the service in `start()` and comes back as `'order'` from `confirm()`.
- [ ] No secret in the code, logs, exceptions or addresses. No `echo`, `exit` or `header()`.
- [ ] Setup steps for the owner: each field, the notification address and its events, a test payment.

## About this site

- Main currency: {{SITE_CURRENCY}}. Currencies its buyers pay in: {{CURRENCIES}}.
- Addresses for a gateway with id `{id}`:
  - return: `https://<site>/pay/{id}/return?order=…`
  - notification: `https://<site>/pay/{id}/notify`

## The payment method to add

The site owner fills this in.

- Service:
- Link to its API documentation:
- Country of the account, and currencies to take:
- Anything else (for example: cards only, test mode first):
