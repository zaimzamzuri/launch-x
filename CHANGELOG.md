# Changelog

Every release of LaunchX, newest first. After updating, always run `php migrate.php`.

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
