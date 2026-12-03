# LaunchX API

A JSON API for your own apps, scripts and integrations, and webhooks that tell them when something happens. It needs nothing extra: it's part of LaunchX, in plain PHP like the rest.

- [Turning it on](#turning-it-on)
- [Keys and what they may do](#keys-and-what-they-may-do)
- [Requests and answers](#requests-and-answers)
- [Endpoints](#endpoints): [public](#public) · [your own data](#your-own-data) · [admin](#admin)
- [Webhooks](#webhooks)
- [Examples](#examples)

## Turning it on

**Admin › Developer**: turn the API on and set how many requests a key may make a minute (120 by default). Off, every API address answers `404` and keys can't be made.

Then each user makes keys on their **profile page**, under **API keys**. A key is shown once, when it's made: copy it then. LaunchX keeps only its SHA-256 hash, so a copy of the database can't be used to sign in. Admin › Developer lists every key there is, with when and from where it was last used, and can revoke any of them.

The base address is your site's address plus `/api/v1`:

```
https://your-app.example/api/v1
```

## Keys and what they may do

Send the key in the `Authorization` header (or `X-Api-Key`):

```
Authorization: Bearer lx_3f9a0c...
```

Each key has a scope, chosen when it's made:

| Scope | May |
|---|---|
| `read` | Read the owner's own data: profile, plan, payments, orders, notifications, tickets |
| `write` | The above, and change it: profile, mark notifications read, open and answer tickets |
| `admin` | Everything, including every user, payment and order. Only admins can make these, and a key stops managing the moment its owner is no longer an admin (or, when the site requires two-step sign-in for admins, while its owner has it off) |

A key can expire in 30, 90 or 365 days, or never. Never put a key in a web page or an app you hand out: anyone who has it can do what it may.

## Requests and answers

- Send bodies as JSON (`Content-Type: application/json`). Form-encoded bodies work too.
- Every answer is JSON. A success is `{"data": ...}`; a list adds `"meta"`.
- Times are ISO 8601 in UTC, such as `2026-12-03T09:30:00+00:00`.
- Money is `{"amount": 19.0, "currency": "USD", "formatted": "$19.00"}`, with as many decimals as the currency has (none for JPY, three for KWD).
- IDs are numbers. Store orders are known by their order number.

### Errors

```json
{"error": {"code": "invalid", "message": "Some fields need fixing.", "fields": {"phone": "Not a phone number..."}}}
```

| Status | `code` | Means |
|---|---|---|
| 400 | `bad_json` | The body isn't valid JSON |
| 401 | `no_key`, `bad_key`, `key_expired` | No key, a key that doesn't exist (or was revoked), or an expired one |
| 403 | `scope` | The key's scope doesn't allow this |
| 404 | `not_found`, `api_off` | No such address or record, or the API is turned off |
| 405 | `method_not_allowed` | The address exists but takes another method (see the `Allow` header) |
| 402 | `limit_reached` | The member's plan doesn't have room for this (see [Plan limits](#plan-limits-and-usage)): `usage` says how much is used |
| 409 | `own_account` | An admin key can't delete its own owner |
| 422 | `invalid` | Fields need fixing: `fields` says which and why |
| 429 | `rate_limited` | Too many requests this minute: wait `Retry-After` seconds |
| 500 | `server_error` | Something broke on the server; it's in Admin › System Errors |
| 503 | `maintenance` | The site is in maintenance mode (admin keys still work) |

### Lists

Lists take `page` (from 1) and `per_page` (1 to 100, 25 by default), and answer:

```json
{"data": [ ... ], "meta": {"page": 1, "per_page": 25, "total": 112, "pages": 5}}
```

Most admin lists also take `since` (a date or time: only records from then on).

### Rate limit

Each key may make the number of requests set in Admin › Developer per minute (120 by default). Every answer says where it stands:

```
X-RateLimit-Limit: 120
X-RateLimit-Remaining: 117
X-RateLimit-Reset: 1764754260      (Unix time the minute ends)
```

### From a browser

The API sends CORS headers that let any site call it, because it trusts the key, never a cookie. It sets no session cookie.

## Endpoints

### Public

These need no key.

#### `GET /api/v1`

What this API is, and who the key belongs to when one is sent.

```json
{"data": {"name": "LaunchX", "api": "v1", "docs": "https://github.com/zaimzamzuri/launch-x/blob/main/docs/API.md",
          "signed_in": {"id": 42, "scope": "read"}, "time": "2026-12-03T09:30:00+00:00"}}
```

#### `GET /api/v1/plans`

The plans on sale, with their price now (after a discount or a running campaign). `?currency=EUR` for another enabled currency; by default the key owner's, or the site's.

```json
{"data": [{"id": 2, "name": "Pro", "days": 30, "seats": 1,
           "price": {"amount": 15.0, "currency": "USD", "formatted": "$15.00"},
           "was": {"amount": 19.0, "currency": "USD", "formatted": "$19.00"},
           "sale": "20%", "features": ["Unlimited projects", "Priority support"],
           "limits": [{"key": "exports", "name": "Exports", "kind": "monthly", "limit": 300, "included": true},
                      {"key": "custom_domain", "name": "Custom domain", "kind": "switch", "limit": null, "included": true}]}]}
```

`seats` is how many people the plan covers, the buyer included. More than 1 makes it a team plan. `limits` is what the plan includes, from Admin › Plans › Limits: `limit` is `null` for no limit, and `included` is `false` for a feature the plan doesn't have (or a limit of 0).

### Your own data

The key owner's. `read` scope unless marked `write`.

#### `GET /api/v1/me`

```json
{"data": {"id": 42, "name": "Ana Silva", "email": "ana@example.com", "phone": "+351912345678", "role": "User",
          "email_verified": true, "plan_id": 2, "access_until": "2027-01-02T09:30:00+00:00", "active": true,
          "renews": true, "payment_failed": false, "trial_used": false, "currency": "EUR", "timezone": "Europe/Lisbon", "locale": "en", "country": "PT", "email_news": true, "created_at": "2026-11-20T14:02:11+00:00",
          "subscription": {"active": true, "plan": {"id": 2, "name": "Pro"},
                           "access_until": "2027-01-02T09:30:00+00:00", "days_left": 30, "team": null}}}
```

`active` and `access_until` count a team seat: a member on someone's team plan has the owner's end date, or their own when it's later. `subscription.team` is `null`, or the team they joined: `{"id", "name", "owner", "has_seat", "active"}`. `has_seat` is false when the owner's plan has fewer seats than people (those who joined first get the seats); `active` is false then, or when the owner's plan has ended.

#### `PATCH /api/v1/me` (write)

Change `name`, `phone`, `timezone` and `locale`. A phone in international form (`+14155550123`) always works; a national one is read for the site's country. `"phone": null` removes it. `timezone` is a name from the IANA list (`"Asia/Kuala_Lumpur"`), or `null` for automatic (the member's browser sets it). `locale` is one of the languages the site offers (`"ms"`), or `null` for the site's default; any other answers `422`. `email_news` is `true` or `false`: news and offers by email (the site's broadcasts); emails about the account always come. Answers with the profile, as `GET /me`.

`renews` is true while their Stripe subscription renews by itself; `payment_failed` while a renewal has failed and they're in the grace period; `trial_used` once they've started a free trial.

`timezone` in a user object is the zone their dates are shown in: theirs, or the site's when they have none yet. `locale` is the language their pages and emails are in: theirs, or the site's default. `country` is the one on their billing details, else where they signed up from (`null` until known). `email_news` is false once they've unsubscribed from broadcast emails. Times in the API are always ISO 8601 with their offset.

#### `GET /api/v1/me/subscription`

`{"active", "plan", "access_until", "days_left", "team"}`, as inside `/me`.

#### `GET /api/v1/me/payments`

The owner's plan payments, newest first (a list).

```json
{"id": 311, "order_number": "SUB-...", "user_id": 42, "plan": {"id": 2, "name": "Pro"},
 "price": {"amount": 15.0, "currency": "USD", "formatted": "$15.00"}, "days": 30,
 "status": "paid", "gateway": "stripe", "discount": {"code": "LAUNCH20", "amount": {"amount": 3.75, "currency": "USD", "formatted": "$3.75"}},
 "tax": {"name": "VAT", "rate": 21.0, "included": false, "amount": {"amount": 2.36, "currency": "USD", "formatted": "$2.36"}},
 "credit": null,
 "invoice": {"number": "INV-2026-00042", "status": "paid", "url": "https://yourapp.com/invoice/9f3c…", "pdf_url": "https://yourapp.com/invoice/9f3c…/pdf"},
 "access_until": "2027-01-02T09:30:00+00:00", "created_at": "..."}
```

`status` is `pending`, `paid`, `failed`, `cancelled`, `refunded`, `disputed`, or `trial` (a free trial: amount 0, gateway `trial`). `discount` is the code used and what it took off, or `null`; `gateway` is `coupon` when a code took off the whole price, and `credit` when the unused days of the member's old plan paid for all of it. `credit` is what those unused days took off when the member moved from another plan (`amount`, and `from_plan`: its name), or `null`. `tax` is the tax charged (`included` when the price had it in it), or `null`. `invoice` is the payment's invoice, or `null` when it has none (not paid yet, or invoices are off).

#### `GET /api/v1/me/orders`

The owner's store orders (a list): `order_number`, `status`, `items` (`name`, `quantity`), `total`, `discount` (as in payments), `invoice` (as in payments), `gateway`, `created_at`.

#### `GET /api/v1/me/invoices`

The owner's invoices, newest first (a list).

```json
{"number": "INV-2026-00042", "kind": "payment", "order_number": "TX-604311-261203", "status": "paid",
 "issued_at": "2026-12-03T09:30:00+00:00", "currency": "EUR",
 "subtotal": {"amount": 15.0, "currency": "EUR", "formatted": "€15.00"}, "discount": {"amount": 0.0, "currency": "EUR", "formatted": "€0.00"},
 "tax": {"amount": 3.15, "currency": "EUR", "formatted": "€3.15"}, "tax_rate": 21.0, "tax_name": "VAT", "credit": null,
 "total": {"amount": 18.15, "currency": "EUR", "formatted": "€18.15"},
 "buyer": {"name": "Silva Studio", "email": "ana@example.com", "country": "PT", "tax_id": null},
 "url": "https://yourapp.com/invoice/9f3c…", "pdf_url": "https://yourapp.com/invoice/9f3c…/pdf"}
```

`kind` is `payment` (a plan) or `order` (the store). `status` is `paid`, `refunded` or `disputed`. `credit` is the unused days of an old plan taken off the subtotal (`amount`, `from_plan`), or `null`. The amounts and the buyer are as the invoice was issued; `url` and `pdf_url` are its private links.

#### `GET /api/v1/me/notifications`

The notifications the owner sees in the app (a list): `id`, `title`, `body`, `url`, `read`, `created_at`. Reading them here doesn't mark them read.

#### `POST /api/v1/me/notifications/read` (write)

Marks them read: all of them, or only `{"ids": [12, 15]}`. Answers `{"marked": 2}`.

#### `GET /api/v1/me/tickets`, `GET /api/v1/me/tickets/{id}`

Support tickets. The list gives `id`, `subject`, `status` (`open`, `processing`, `closed`), the number of `replies` and `created_at`. One ticket adds its `message` and the `replies` (`from`: `user` or `support`, `message`, `created_at`).

#### `POST /api/v1/me/tickets` (write)

Opens a ticket: `{"subject": "...", "message": "..."}`. Answers `201` with the ticket, or `402 limit_reached` when the admin limits support tickets and the member's plan has no room left this month.

#### `POST /api/v1/me/tickets/{id}/replies` (write)

Adds a reply: `{"message": "..."}`. A closed ticket opens again. Answers `201` with the ticket.

#### `GET /api/v1/me/usage`

What the key owner's plan includes and how much of it they've used, one entry per limit:

```json
{"data": [{"key": "exports", "name": "Exports", "kind": "monthly", "included": true,
           "limit": 300, "used": 17, "left": 283, "resets_at": "2027-01-01T00:00:00+00:00"},
          {"key": "custom_domain", "name": "Custom domain", "kind": "switch", "included": false,
           "limit": null, "used": null, "left": null, "resets_at": null}]}
```

`kind` is `monthly` (starts again on the 1st), `total` (never starts again) or `switch` (on or off, nothing to count). `limit` and `left` are `null` when there's no limit.

### Admin

An `admin` key, whose owner is an admin.

#### `GET /api/v1/admin/stats`

```json
{"data": {"users": {"total": 1204, "new_last_30_days": 87, "with_access": 311},
          "this_month": {"since": "2026-12-01T00:00:00+00:00",
                         "plan_payments": [{"amount": 4650.0, "currency": "USD", "formatted": "$4,650.00"}],
                         "store_orders": [{"amount": 120000.0, "currency": "JPY", "formatted": "¥120,000"}]},
          "open_tickets": 4}}
```

Sums are per currency: amounts in different currencies are never added together.

#### `GET /api/v1/admin/users`

A list of users, as in `/me`. Filters: `search` (name, email or phone), `role` (`User`, `Admin`), `active` (`true`: with access now; `false`: without), `since`.

#### `GET /api/v1/admin/users/{id}`

One user, with `subscription`.

#### `POST /api/v1/admin/users`

Adds a user, already verified. `name` and `email` are required; `phone`, `role`, `plan_id`, `access_until`, `add_days` and `password` (8+ characters) are optional. Without a password, they set one with **Forgot password**. Answers `201`, and sends the `user.created` webhook.

#### `PATCH /api/v1/admin/users/{id}`

Changes any of: `name`, `email`, `phone`, `role`, `plan_id`, `access_until` (a time, or `null` to end access now) and `add_days` (adds days to the access left, or from now when there's none; negative takes days away).

```bash
curl -X PATCH https://your-app.example/api/v1/admin/users/42 \
  -H "Authorization: Bearer $LAUNCHX_KEY" -H "Content-Type: application/json" \
  -d '{"add_days": 30, "plan_id": 2}'
```

#### `DELETE /api/v1/admin/users/{id}`

Deletes a user, as Admin › Users does: their payments, affiliate records, keys and tickets go too; store orders stay without the link to the account; a Stripe subscription still running is cancelled. A key can't delete its own owner (`409`). Sends the `user.deleted` webhook.

#### `GET /api/v1/admin/users/{id}/usage`

A member's limits and usage, as in `/me/usage`.

#### `POST /api/v1/admin/users/{id}/usage`

Counts a member's use from your own server, for something your app does outside LaunchX:

```bash
curl -X POST https://your-app.example/api/v1/admin/users/42/usage \
  -H "Authorization: Bearer $LAUNCHX_KEY" -H "Content-Type: application/json" \
  -d '{"key": "exports", "amount": 1}'
```

- `key`: the limit's key. A key that isn't listed in Admin › Plans › Limits has no limit, but it's still counted (by the month) and shown to the admin, ready to be given limits.
- `amount`: a whole number, 1 by default.
- `mode`: `try` (the default) counts only if it fits, and answers `402 limit_reached` with nothing counted when it won't. `add` counts whatever the limit, and a negative amount gives some back. `set` says what the count is now (the projects a member has, say).

Answers with the member's entry for that key, as in `/me/usage`. Reaching a limit sends the member the "Usage limit reached" email and the `usage.limit_reached` webhook, once per period.

#### `GET /api/v1/admin/payments`

All plan payments (a list, as in `/me/payments`). Filters: `status`, `user_id`, `since`.

#### `GET /api/v1/admin/invoices`, `GET /api/v1/admin/invoices/{number}`

Every invoice (a list, as in `/me/invoices`), or one by its number. Filters: `status`, `user_id`, `since` (when it was issued).

#### `GET /api/v1/admin/orders`, `GET /api/v1/admin/orders/{order_number}`

Store orders, with the buyer (`name`, `email`, `phone`), `user_id`, `subtotal`, `tax`, `shipping`, `fee`, `total`, `shipping_address`, `custom_fields`, `delivered`, `payment_id`. Filters: `status`, `email`, `since`.

#### `GET /api/v1/admin/tickets`

Every support ticket, with its messages. Filters: `status`, `since`.

#### `POST /api/v1/admin/notifications`

Sends a broadcast, as Admin › Broadcast does: `title` (at most 255 characters; it's the email subject) and `body` are required, `url` optional (`https://…` or a path on the site, `/subscription`).

- `audience`: `all` (default), `pro` (members with access, team seats included), `free` (without), or `user` with a `user_id`.
- `channels`: a list of `inbox`, `push` and `email`. Default `["inbox"]`. `push` and `email` answer `422` while they aren't set up.
- Narrowing it down, all optional: `plan_ids` (members on those plans, or with a seat on a team whose owner is), `locales` (`["ms"]`; the default language includes members who never picked one), `countries` (`["MY", "GB"]`: the billing country, else where they signed up from), and `seen` with `days`: `within` (seen in the last `days` days) or `over` (not seen for `days` days or more, or never).
- Only verified accounts get it, and email only those who haven't unsubscribed. Emails go out in the background, at the rate set on the Broadcast page.

```json
{"title": "We miss you", "body": "Here's what's new since your last visit.", "url": "/dashboard",
 "channels": ["inbox", "email"], "audience": "free", "countries": ["MY"], "seen": "over", "days": 30}
```

Answers `201` with `id`, `channels`, `members` (how many it reaches), `emails_queued` and `pushed` (devices, or `null` without push). A plan, language or country the site doesn't have answers `422` naming the field.

## Plan limits and usage

The admin lists what each plan includes in **Admin › Plans › Limits**: a number a month, a number in all, or a feature that's on or off. Two are counted by LaunchX on its own once listed: `api_requests` (every call with a member's key; admin keys don't count) and `support_tickets`. Count the rest from your own server with `POST /admin/users/{id}/usage`, or in PHP with `usage_try()` (see AGENTS.md).

When a member's call goes over, the answer is `402`:

```json
{"error": {"code": "limit_reached", "message": "This account has used all the API requests its plan includes for now.",
           "usage": {"key": "api_requests", "name": "API requests", "kind": "monthly", "included": true,
                     "limit": 10000, "used": 10000, "left": 0, "resets_at": "2027-01-01T00:00:00+00:00"}}}
```

Admins have no limits.

## Webhooks

LaunchX POSTs an event to your address when something happens. Set it up in **Admin › Developer**: turn webhooks on, give the address, and pick the events.

| Event | When | `data` |
|---|---|---|
| `user.created` | Someone signs up (`source`: `signup`, or the sign-in provider such as `google`), an admin adds a user (`admin`), or the API does (`api`) | The user |
| `user.deleted` | A member deletes their own account (`source`: `self`), an admin deletes it (`admin`), or the API does (`api`) | The user, as it was |
| `payment.succeeded` | A plan is paid for: a first payment or a renewal (`recurring`) | The payment, with `user` |
| `payment.refunded` | A plan payment is refunded or disputed and its access taken back (`reason`: `refund` or `dispute`) | The payment, with `user` |
| `plan.changed` | A member moves to another plan: paid at checkout with the unused days of the old one taken off (`via`: `checkout`), or through Stripe for a plan that renews there (`stripe`) | `user`, `from` and `to` (`id`, `name`), `credit` and `paid` (amounts), `access_until`, `via` |
| `payment.failed` | Stripe couldn't charge a renewal, on each try. The member is in the grace period | `user`, `plan`, `amount`, `attempt`, `next_attempt`, `invoice`, `pay_url` |
| `trial.started` | A member starts a free trial | `user`, `plan` (`null` for pay as you go), `days` |
| `subscription.expired` | A user's access runs out (checked by the cron job) | The user, with `plan_name` |
| `order.paid` | A store order is paid | The order, as in `/admin/orders` |
| `order.refunded` | A store order paid once with Stripe is refunded in full or disputed (`reason`: `refund` or `dispute`) | The order, as in `/admin/orders` |
| `invoice.issued` | An invoice is issued for a paid plan payment or store order | The invoice, as in `/admin/invoices` |
| `ticket.created` | A support ticket is opened | The ticket, with `email` and `name` |
| `team.member_joined` | Someone joins a team with an invite, and now shares the owner's plan | `team` (`id`, `name`), `owner` and `member` (users) |
| `team.member_left` | Someone leaves a team (`by`: `member`), or its owner removes them (`owner`) | `team`, `owner`, `member`, `by` |
| `backup.failed` | A database or files backup couldn't be made (`step`: `Backup`), or its copy couldn't be sent offsite (`Offsite copy`; the backup itself is kept) | `kind` (`db` or `files`), `step`, `file` (`null` when no file was made), `error` |
| `usage.limit_reached` | A member reaches one of their plan's limits, once per period (again if it went back under) | `user`, `limit` (`key`, `name`, `kind`, `value`), `used`, `period`, `resets_at` (`null` for a limit in all) |

**Send a test event** on the Developer page sends a `ping`.

### What's sent

```
POST /your/address
Content-Type: application/json
User-Agent: LaunchX-Webhooks/1
X-LaunchX-Event: order.paid
X-LaunchX-Delivery: evt_6f1d2c0b9a8e7f6d5c4b3a29
X-LaunchX-Signature: t=1764754200,v1=5257a869e7ecebeda32affa62cdca3fa51cad7e77a0e56ff536d0ce8e108d8bd

{"id": "evt_6f1d2c0b9a8e7f6d5c4b3a29", "type": "order.paid", "created": "2026-12-03T09:30:00+00:00", "data": {...}}
```

Answer with any `2xx` status within 10 seconds. Anything else, or no answer, is tried again by the cron job, no sooner than 1 minute, 5 minutes, 30 minutes, 2 hours and 12 hours later, then given up. So retries come as often as the cron job runs: hourly in the setup guide, or every few minutes if you schedule it that way. The Developer page shows the last 25 deliveries with the answers they got, and can send one again. An event can arrive more than once (after a timeout, say): use `id` to handle each only once.

### Checking the signature

The signature is an HMAC-SHA256, with the signing secret from the Developer page, of the time, a dot and the body exactly as received. Check it, and refuse an old time, so nobody else can post to your address:

PHP:

```php
$body = file_get_contents('php://input');
parse_str(str_replace(',', '&', $_SERVER['HTTP_X_LAUNCHX_SIGNATURE'] ?? ''), $sig);
$ok = isset($sig['t'], $sig['v1'])
    && abs(time() - (int) $sig['t']) < 300
    && hash_equals(hash_hmac('sha256', $sig['t'] . '.' . $body, getenv('LAUNCHX_WEBHOOK_SECRET')), $sig['v1']);
if (!$ok) { http_response_code(400); exit; }
$event = json_decode($body, true);
```

Node.js (Express, with the raw body):

```js
const crypto = require('crypto');
app.post('/hooks/launchx', express.raw({ type: 'application/json' }), (req, res) => {
  const sig = Object.fromEntries((req.get('X-LaunchX-Signature') || '').split(',').map(p => p.split('=')));
  const mac = crypto.createHmac('sha256', process.env.LAUNCHX_WEBHOOK_SECRET).update(`${sig.t}.${req.body}`).digest('hex');
  const ok = sig.v1 && Math.abs(Date.now() / 1000 - Number(sig.t)) < 300
    && crypto.timingSafeEqual(Buffer.from(mac), Buffer.from(sig.v1));
  if (!ok) return res.sendStatus(400);
  const event = JSON.parse(req.body);
  res.sendStatus(200);
});
```

Python:

```python
import hmac, hashlib, time, os

def verify(body: bytes, header: str) -> bool:
    sig = dict(p.split("=", 1) for p in header.split(",") if "=" in p)
    mac = hmac.new(os.environ["LAUNCHX_WEBHOOK_SECRET"].encode(), f"{sig.get('t')}.".encode() + body, hashlib.sha256).hexdigest()
    return abs(time.time() - int(sig.get("t", 0))) < 300 and hmac.compare_digest(mac, sig.get("v1", ""))
```

## Examples

Who am I?

```bash
curl https://your-app.example/api/v1/me -H "Authorization: Bearer $LAUNCHX_KEY"
```

Give a customer a year after a sale made elsewhere:

```bash
curl -X PATCH https://your-app.example/api/v1/admin/users/42 \
  -H "Authorization: Bearer $LAUNCHX_ADMIN_KEY" -H "Content-Type: application/json" \
  -d '{"add_days": 365}'
```

Every paid order since the start of the month, page by page:

```bash
curl "https://your-app.example/api/v1/admin/orders?status=paid&since=2026-12-01&per_page=100&page=1" \
  -H "Authorization: Bearer $LAUNCHX_ADMIN_KEY"
```

Open a ticket from your own app:

```bash
curl -X POST https://your-app.example/api/v1/me/tickets \
  -H "Authorization: Bearer $LAUNCHX_KEY" -H "Content-Type: application/json" \
  -d '{"subject": "Export failed", "message": "The CSV export stops at 10,000 rows."}'
```

### Behind Apache

Some Apache setups (PHP as CGI or FastCGI) drop the `Authorization` header before PHP sees it. `public/.htaccess` passes it on already. If every request still answers `no_key` (a server that ignores `.htaccess`, say), send the key as `X-Api-Key: lx_...` instead.
