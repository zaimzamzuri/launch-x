# Working on LaunchX

Notes for anyone changing this code, people and coding agents alike. The rules in [.agents/rules/](.agents/rules/) are always on: read the one that matches your change before you start.

- [development.md](.agents/rules/development.md): vanilla PHP only. No frameworks, no Composer or npm packages, no scripts or styles from other servers. Keep it light, and clean up scratch files when done.
- [db-changes.md](.agents/rules/db-changes.md): every schema change is a numbered migration in [database/migrations/](database/migrations/), applied with `php migrate.php`. Never change the schema by hand.
- [payment-gateways.md](.agents/rules/payment-gateways.md): to add a payment method, write one file, `payments/{Name}Gateway.php`, with a class that extends `PaymentGateway` ([services/PaymentGateway.php](services/PaymentGateway.php)). LaunchX finds it on its own: no `require`, no routes, no changes to checkout or settings. It must implement `id()`, `name()`, `start()` and `confirm()`. Buyers come back to `/pay/{id}/return`, and the service reports payments to `/pay/{id}/notify`. Site owners get the same guide from the **Add a payment method** button under Admin > Settings > Payment Gateways. Stripe and Bayarcash are built in, in `services/`.

## How the code fits together

### Requests
- [public/index.php](public/index.php) loads, in order: session, `config.php`, `database.php`, `helpers.php`, `middleware.php`, `core.php`, models, controllers, services, `routes.php`, then `dispatch()`. There is no autoloader: **a new controller, service or model must be `require`d there**, or routing fails with "Class not found".
- Routes live in [routes.php](routes.php): `get($uri, [Controller::class, 'method'], $middleware)` and `post(...)`. `{name}` parameters are passed to the method in order. Middleware names are strings (`'authMiddleware'`, `roleMiddleware`), defined in [middleware.php](middleware.php).
- Every POST form carries the CSRF token (`csrf_field()`); `verify_csrf()` runs in `dispatch()` and a bad token shows the 419 page. Machine-to-machine endpoints (gateway webhooks, the API) are listed as exceptions there.

### Views
- Plain PHP templates in [views/](views/), rendered with `view('folder/name', $data)`; `$data` keys become variables.
- A page starts with `ob_start()`, ends with `$content = ob_get_clean();` and `require ROOT_PATH . '/views/layout.php';`. There is no `layout()` function. `$tabTitle` sets the browser tab title.
- Errors: `abort($code)` renders `views/home/{code}.php` (403, 404, 419, 500).
- Sidebar entries go in [views/partials/sidebar.php](views/partials/sidebar.php).
- Charts: [public/assets/lx-chart.js](public/assets/lx-chart.js) (`LxChart(element, {type, labels, values, name, label, format, partial})`), no library.

### Helpers ([helpers.php](helpers.php))
- `auth()`: the signed-in user, or `null`. It's refreshed from the database on every request by `auth_sync()`, which also signs a session out when the account is deleted, or its password or two-step setting changed or a passkey was removed elsewhere. After changing the signed-in user's own password or two-step setting, call `auth_restamp()` so this session stays signed in.
- `hasRole($roles)`, `isPro()`, `hasExtension()`, `user_has_active_access($user)` for access checks.
- `db()`: the shared PDO. Always prepared statements.
- `url($path)`, `redirect($url)`, `redirect_with($url, $type, $message)`, `flash()`, `setting($key, $default)`, `format_currency($amount)`.
- `hash_id($id)` / `decode_id($hash)` for ids in addresses.
- `rate_limit_hit($key, $max, $seconds)`: true while still within the limit.
- `store_uploaded_image(...)`: checks an upload by its contents and saves it under a name you choose, in `public/uploads/`. Never save uploads in `public/assets/`, which holds files that ship with the app.
- `Webhooks::event($type, $data)` sends a webhook; add new event types to `Webhooks::EVENTS`.
- Discount codes: [services/Coupons.php](services/Coupons.php). `Coupons::find($code)`, `Coupons::problem($coupon, 'plan'|'store', $itemId, $currency, $userId, $email)` (why it can't be used, or `null`), `Coupons::discount($coupon, $amount, $currency)`, then `Coupons::redeem(...)` once the order is paid and `Coupons::release($kind, $orderNumber)` on a refund. Take the discount off the amount before it goes to any payment method, and check the code again at checkout, never only when it's typed.
- Tax: [services/Tax.php](services/Tax.php). `Tax::on('plan'|'store')`, `Tax::rate($what, $country, $taxId)` (rate, name, whether it's included or reverse-charged), `Tax::split($amount, $rate, $currency)` (the tax and the total), `Tax::guessCountry($user)`. Save the tax with the payment or order, and never trust a total from the browser.
- Invoices: [services/Invoices.php](services/Invoices.php). `Invoices::forPayment($orderNumber)` and `Invoices::forOrder($orderNumber)` issue one once a payment is paid (safe to call again), `Invoices::refunded($kind, $ref)` marks it, `Invoices::url($inv, $pdf)` links to it. An invoice is a copy: never change its amounts after it's issued.
- Free trials: `trial_days_for($plan)` and `trial_available($user)`. A trial is a `subscriptions` row with status `trial` and amount 0; code that asks "has this member paid?" must look for `paid`, not just any row.
- Plan limits: [services/Limits.php](services/Limits.php). The admin lists them in Admin › Plans › Limits by key (each month, in all, or on/off), with a value per plan. In code: `plan_allows('custom_domain')`, `plan_limit('projects')` (null for no limit), `usage('exports')`, `usage_left()`. Count with `if (!usage_try('exports')) { limit_reached('exports'); }` before the work, `usage_add()` after it, or `usage_set()` for a count your code keeps. `limit_reached()` stops with the 402 page, or JSON for a script. A key that isn't listed has no limit but is still counted. Admins have no limits; a team member gets the owner's plan with a count of their own. Once listed, `api_requests` and `support_tickets` are counted by LaunchX itself.
- Broadcasts: [services/Broadcasts.php](services/Broadcasts.php). `Broadcasts::send($title, $body, $url, ['inbox', 'push', 'email'], Broadcasts::audience([...]), $adminId)` sends one to the members an audience picks (`access` all/paid/free, `plans`, `locales`, `countries`, `seen` within/over with `days`); `Broadcasts::reach()` counts them. Emails are queued in `broadcast_outbox` and sent in the background by `scripts/broadcast.php` at the admin's rate; never loop `send_mail()` over members yourself. Only members with `users.email_news = 1` get them, and each carries the unsubscribe link and headers. `users.country` and `users.last_seen_at` are kept up to date for you.
- Passkeys: [services/Passkeys.php](services/Passkeys.php) (WebAuthn with openssl, no library), used by the profile's Passkeys card and the sign-in page through [public/assets/passkeys.js](public/assets/passkeys.js). `Passkeys::available()` says whether the site can offer them (on in Settings, and https with a domain name, or localhost). A passkey sign-in counts as both steps, so it skips two-step sign-in. `Passkeys::remove()` sets `users.passkeys_reset_at`, which is part of `auth_stamp()`, so other sessions end.
- Changing plans: [services/PlanChange.php](services/PlanChange.php). `PlanChange::credit($userId, $currency)` is what the unused days of the member's plan are worth (only money paid: never trials, days an admin gave or what a code paid), and `PlanChange::quote(...)` what moving to a plan costs with them taken off. Checkout uses it and saves the credit in `subscriptions.credit_amount`; members on a plan that renews with Stripe switch through Stripe instead (`SubscriptionController::stripeChange`). Each payment keeps its own end date in `subscriptions.expires_at`.
- Backups: [services/Backups.php](services/Backups.php) makes the dump (`dumpDatabase()`), seals and opens copies with a passphrase (`seal()`, `open()`), and restores (`restore($file, $safety)`: saves the database first, reads the backup in, runs `migrations_up()`, puts it back as it was on failure). [services/Offsite.php](services/Offsite.php) sends copies to S3-compatible storage or SFTP (`send()`, `list()`, `fetch()`, `test()`), with no SDK: S3 requests are signed with `Offsite::sign()`. Report a backup that failed with `Backups::failed($type, $step, $error, $file)`, which logs it and sends the `backup.failed` webhook.
- Stripe renewals: `users.auto_renew`, `payment_failed_at` and `grace_from` (the paid-through date while in a grace period). Access is still just `expires_at`: the grace period extends it, so no access check needs to know about it.
- `admin_log($action, [$type, $id, $label], $detail)`: every change an admin makes goes in the activity log. For edits, `admin_log_changes($before, $after)` gives the old and new values and leaves out secrets. Add a label for a new action in `admin_log_label()`.
- `csv_download($filename, $header, $rows)` for any CSV: UTF-8 for Excel, and cells that start like a formula kept as text.
- `local_date($value, $format)` for every date or time shown on a page: it uses the member's time zone. `iso_date()` for `<time datetime>` and files.
- Errors: `logSystemError($level, $message, $file, $line, $trace)`, never `error_log` directly.

### Languages
- Every word a member or guest sees goes through the translation helpers, with the English text as the key: `te('Save changes')` in HTML, `t('...')` in PHP (flash messages, JSON for member pages), `th('Read the {terms}', ['terms' => $linkHtml])` when a placeholder holds HTML, `tn('{n} day', '{n} days', $n)` for counts. In JavaScript: `js(t('...'))` inside an HTML attribute (`onclick="..."`), but `json_encode(t('...'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE)` inside a `<script>` block (`js()` escapes for HTML, which breaks a script). Values go in `{placeholders}`; never glue translated pieces into a sentence.
- Never pass `t()` as the default of `setting()`: a missing setting saves its default, which would keep one visitor's language for everyone. Write `setting('key') ?? t('...')`.
- Then add the Malay line to [lang/ms.php](lang/ms.php) (Bahasa Melayu as written in Malaysia) and run `php scripts/lang.php --check`: it lists every line a language is missing. The `i18n` test fails while one is.
- Not translated: the admin panel, API responses, logs, and anything an admin typed (plan names, page text, email templates, which have their own copies per language).
- Emails to someone other than the visitor: `send_template_mail()` picks the recipient's language on its own; format dates and amounts for it inside `with_locale(user_locale($user), fn () => ...)`.

## Writing for the screen
- Sentence case for headings, labels and buttons ("Save changes", not "Save Changes").
- Plain words; say what happens and what to do next.
- Text must be readable in **both** light and dark themes (4.5:1 for body text). Use the theme's colour variables (`--text`, `--text-2`, `--accent-ink`, `--error`...), not fixed colours.
- Every field has a `<label for>`; icons that only decorate get `aria-hidden="true"`; every page has one `<h1>`.
- Pages must not scroll sideways on a 390 px phone.

## Tests
End-to-end tests in [tests/run.php](tests/run.php) drive a running copy of the app like a browser. How to run them: [tests/README.md](tests/README.md). Run the groups your change touches (`auth`, `sso`, `payments`, `mail`, `admin`, `api`, `billing`, `invoices`, `affiliates`, `teams`, `i18n`, `limits`, `broadcasts`, `passkeys`, `plans`, `backups`), and `php -l` every changed file.
