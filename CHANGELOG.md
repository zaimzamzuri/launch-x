# Changelog

Every release of LaunchX, newest first. After updating, always run `php migrate.php`.

## 1.2.0 (2026-12-03)

Run `php migrate.php` after updating: it adds discount codes, free trials, and what failed renewals need. If you sell Stripe subscriptions, add three events to your Stripe webhook: `invoice.payment_failed`, `customer.subscription.updated` and `customer.subscription.deleted`.

### New

- **Discount codes** (Admin › Insights › Discount codes). They work with every payment method: Stripe, Bayarcash, and any added in `payments/`.
  - A percentage, or an amount in each currency. A code works only in the currencies it has an amount for.
  - For plans, for the store, or both, and only some plans or products if you like.
  - A start and an end (in your time zone), a limit on uses in all and per person, and "first purchase only".
  - Members type a code on their plan page, and every plan shows its price with it. Store buyers type one at checkout and see the new total before they pay. A link with `?code=SAVE20` puts it in for them.
  - A code that takes off the whole price completes the order at once, with no payment page.
  - A use counts when the order is paid, and is given back when Stripe refunds it. Each code's page lists the orders that used it.
  - Payments, store orders, Admin › Transactions and the API show the code and what it took off.
  - After ten wrong codes in ten minutes, one address can't try more for a while.
  - Plans sold through a Stripe payment link are charged by Stripe, so the code must exist there too: make it in Stripe as a promotion code, tick "Also on Stripe subscription links", and LaunchX fills it in at Stripe's checkout.
- **Free trials.** Set a number of trial days on each plan, or one for pay as you go (Settings › Pricing).
  - New members start one from the plan page, with no card.
  - Once per member, only after their email is verified, and not for anyone who has paid before.
  - The plan page says it's a trial and when it ends. The member is emailed three days before it ends (the new `trial_ending` template).
  - Paying for the same plan during the trial adds its days after the trial's. Choosing another plan ends the trial and starts that one.
  - Starting one sends the `trial.started` webhook.
- **Failed renewals** of Stripe subscriptions.
  - When Stripe can't charge a renewal, the member keeps access for a grace period while Stripe tries again: 7 days by default (Settings › Pricing).
  - They're emailed once how to pay, with Stripe's link to the invoice (`payment_failed`). Their plan page says so, with an **Update payment** button.
  - A few days before the grace period ends, the cron job reminds them (`payment_retry_reminder`).
  - Paid on a later try: the new period counts from the day paid access ended, not from the end of the grace period.
  - If Stripe gives up and the subscription ends, the grace period ends with it.
  - Each failed try is in the activity log and sends the `payment.failed` webhook.
- **Stripe's billing page is followed.** When a member cancels or resumes their subscription there, their plan page says whether it renews by itself. Members whose plan renews by itself no longer get "your plan ends soon" emails.

### Changed

- Refunds and disputes of one-time Stripe payments are handled too. A plan paid once loses its days. A store order is marked refunded or disputed, and sends the new `order.refunded` webhook. Before, only recurring plans were.
- Admin › Transactions shows each payment in its own currency, with that currency's decimals. Before, every amount had the main currency's symbol.
- The plan page's button says "Choose this plan" to someone without a plan, and "Switch to this plan" only to someone who has one. During a free trial, switching skips the "no refunds" warning, since nothing was paid.
- In the API, user objects have `renews`, `payment_failed` and `trial_used`, and payments and orders have `discount`. A free trial is a payment with status `trial` and an amount of 0.
- The store's checkout sends the "started checkout" pixel event once, when the buyer goes to pay. Before, it was sent on every change in the box.
- The built-in docs page (`/docs`) shows the release it documents, from `LAUNCHX_VERSION` in `helpers.php`. It said 1.0.0.
- 486 end-to-end tests, with a new `billing` group of 73.

## 1.1.0 (2026-12-03)

Run `php migrate.php` after updating: it adds the activity log and each member's time zone.

### New

- **Activity log** (Admin › System › Activity log): who changed what, and when.
  - Settings, with the old and the new value. Keys, passwords and other secrets are only marked "changed": their values are never written down.
  - Accounts: created, edited, deleted, verified, access given or taken away, two-step sign-in turned off, and signing in as a member and back.
  - Admins signing in, and how (password, two-step, single sign-on, a remembered device).
  - Plans, payouts, notifications, store products and pages, email templates, Explore cards, files and backups, SQLite changes and API keys.
  - Changes made through the API, under the key's owner, and refunds and disputes that Stripe reports.
  - Filter by kind, by who did it or by a word, download it as CSV, and choose how long entries are kept (a year by default; the cron job deletes older ones).
- **CSV downloads** for payments (Admin › Transactions), store orders and affiliate payouts, each with the filters set on its page. Each download is in the activity log.
- **Each member's own time zone.** Dates and times are shown in it, on member and admin pages.
  - The browser reports it, and it follows the member when they travel.
  - Or they choose one on their profile.
  - In the API, user objects carry `timezone`, and `PATCH /me` sets it.

### Fixed

- Every CSV, the users list included, opens in Excel with its accents intact. A cell that starts like a formula (`=`, `+`, `-`, `@`) is kept as text, so a name typed by a visitor can't run as a formula in a spreadsheet.
- The File Manager keeps everything inside the app's folder. Before, a new name, a zip's name or the folder to unzip into could point outside it.
- Deleting a push notification was a link, which another site could make an admin's browser open. It's a button with the form token now.

## 1.0.0 (2026-12-03)

The first public release. LaunchX is now free and open source under the MIT licence.

### What's in it

- **Accounts:** sign-up with an email check by code or link, password reset, remember me, roles, bot protection (honeypot, time trap, optional Cloudflare Turnstile), and "Your data" for members to download everything or delete their account.
- **Sign-in:** Google, GitHub, Microsoft, Apple, Facebook and any OpenID Connect single sign-on, showing only the ones the admin turns on. Accounts can link by verified email.
- **Two-step sign-in** with an authenticator app and recovery codes, which the admin can require for admins.
- **Billing:** fixed plans or pay by the day, discounts and timed sales, Stripe and Bayarcash (FPX) built in, other providers as one file in `payments/`, many currencies, and Stripe's billing portal for members.
- **Store:** sales pages with a checkout built in, guest checkout, delivery of licence keys, downloads or a message, tax, shipping and payment fees, and SEO and pixels for each page.
- **Admin panel:** users (and signing in as one), statistics and traffic charts, transactions, affiliate payouts, backups, a file manager with a trash, an error log, email templates, branding, legal pages and maintenance mode.
- **Growth:** an affiliate program with recurring commissions and monthly payouts, announcement bar, promo pop-up, Meta and TikTok pixels with server-side events, and cookie consent.
- **Members:** a dashboard with their plan, recent payments and latest notices, support tickets, an inbox, web push, an installable app (PWA) and a browser extension that signs in with the same account.
- **Developers:** a JSON API (`/api/v1`) with read, write and admin keys and rate limits, HMAC-signed webhooks with retries, and [docs/API.md](docs/API.md).

### Made for this release

- Sessions follow the account: deleting an account, or changing its password or two-step setting, signs it out everywhere else.
- Charts are drawn by LaunchX itself (`public/assets/lx-chart.js`), with a table of the numbers for screen readers, and mark the current month or day as "so far" so an unfinished period doesn't look like a drop.
- Pictures uploaded from the admin are saved in `public/uploads/`, so updates never overwrite them.
- The privacy policy and terms pages show the day their text last changed, instead of today's date.
- The browser's Purchase event now fires on the plans page buyers come back to after paying. It carries the order number, as the server's event now does too, so Meta and TikTok count the two once. Store orders do the same.
- A plan, product or store item with no price in a currency is not sold in it. Before, an item showed as free, and a plan or product charged its default-currency number in the other currency.
- Store: products with licence keys have their admin page again (Store > Products), sold-out products say so, a page's stock counts go down when an order is paid, and the checkout box shows the tax and payment fee that checkout adds.
- Maintenance mode no longer turns away the cron job and the payment services' notifications.
- Every page reviewed for plain, sentence-case text, labels on every field, 4.5:1 text contrast in light and dark, and no sideways scrolling on a 390 px phone.
- No account ships with a known password: `php create-admin.php` makes the first admin.
- Redeeming a Bayarcash payment link purchase for lifetime access is off until the admin lists the payment link portals it may come from, and an order from the site's own store can never be redeemed.
- Firebase's scripts load only for signed-in members when push notifications are really set up; out of the box, no page loads anything from another server.
- 371 end-to-end tests ([tests/README.md](tests/README.md)).
