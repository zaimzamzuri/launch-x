<div align="center">

<p>
<a href="https://zaimzamzuri.my/launch-x/"><picture><source media="(prefers-color-scheme: dark)" srcset=".github/readme/hero-dark.svg"><img src=".github/readme/hero-light.svg" width="830" alt="LaunchX. Build the core. We handle the rest. A complete SaaS starter in plain PHP: no framework, no packages, no build step. MIT licence, PHP 8.1+, zero dependencies. Beside it, a launch panel counts down T−03, T−02, T−01, liftoff, and a rocket climbs an altimeter past sign-up, billing, teams, invoices, the store, affiliates, admin and the API, each switching from standby to go, up to the last line: your product. All systems go."></picture></a>
</p>

**LaunchX is a complete SaaS starter in plain PHP. No framework, nothing to install, free.**<br>Sign-in, payments, invoices, a store, an admin panel and an API are done, so your time goes into your product.

[![Release](https://raw.githubusercontent.com/zaimzamzuri/zaimzamzuri/badges/launch-x.svg)](https://github.com/zaimzamzuri/launch-x/releases) [![License: MIT](https://img.shields.io/badge/license-MIT-2563eb)](LICENSE) ![PHP 8.1+](https://img.shields.io/badge/PHP-8.1%2B-4f5b93) ![Dependencies: 0](https://img.shields.io/badge/dependencies-0-16a34a)

**[Website](https://zaimzamzuri.my/launch-x/)** · [Quick start](#quick-start) · [What's inside](#whats-already-built) · [API](docs/API.md) · [Deploy](docs/DEPLOY.md) · [Changelog](CHANGELOG.md)

</div>

<!-- why: made by readme-art/usp/readme.py -->
<p align="center"><a href="https://zaimzamzuri.my/launch-x/#speed"><picture><source media="(prefers-color-scheme: dark)" srcset=".github/readme/why-1-dark.svg"><img src=".github/readme/why-1-light.svg" width="268" alt="No framework. Nothing to install. Plain PHP without packages or a build step. About 1 MB of code you can read."></picture></a> <a href="https://zaimzamzuri.my/launch-x/#earn"><picture><source media="(prefers-color-scheme: dark)" srcset=".github/readme/why-2-dark.svg"><img src=".github/readme/why-2-light.svg" width="268" alt="One payment starts everything. Access, invoice, commission and webhook, however the buyer paid."></picture></a> <a href="https://zaimzamzuri.my/launch-x/#agents"><picture><source media="(prefers-color-scheme: dark)" srcset=".github/readme/why-3-dark.svg"><img src=".github/readme/why-3-light.svg" width="268" alt="Your coding agent gets it. AGENTS.md shows it around, and the tests check what it changed."></picture></a></p>
<!-- /why -->

```sh
git clone https://github.com/zaimzamzuri/launch-x.git && cd launch-x
```

<sub>Then four commands make the tables, the defaults and your admin account: see the <a href="#quick-start">Quick start</a>.</sub>

<br>

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="https://zaimzamzuri.my/launch-x/img/admin-dark.webp">
  <img src="https://zaimzamzuri.my/launch-x/img/admin-light.webp" alt="The LaunchX admin statistics page: sign-ins, paying users, revenue today, this month and all time, new users, affiliate payouts and a revenue-by-month chart.">
</picture>

<p align="center"><sub>The admin's view of the business: sign-ins, paying users, revenue and payouts, with a chart drawn without a chart library.</sub></p>

<br>

<picture>
  <source media="(prefers-color-scheme: dark)" srcset=".github/readme/stage-01-dark.svg">
  <img src=".github/readme/stage-01-light.svg" width="830" alt="Stage 01 of 8: Complete">
</picture>

## The launch checklist

Every SaaS needs the same list before it can take its first payment. LaunchX ticks all of it: written, wired together and tested end to end. You start at the last line, and that part's yours.

<p>
<picture>
  <source media="(prefers-color-scheme: dark)" srcset=".github/readme/checklist-dark.svg">
  <img src=".github/readme/checklist-light.svg" width="830" alt="Pre-flight checklist, all systems go. T−12 Sign-in, passkeys, SSO, two-step. T−11 Bot protection, rate limits, CSRF. T−10 Plans, limits, team seats, free trials. T−09 Stripe, Bayarcash, any provider in one file. T−08 Invoices and tax by country. T−07 Many currencies, each member's language. T−06 A store with guest checkout. T−05 Affiliates, discount codes, sales campaigns. T−04 Install as an app, free push, email broadcasts. T−03 SEO, pixels, server-side events, traffic. T−02 Admin, tickets, backups, activity log. T−01 REST API and signed webhooks. Each one switches from standby to go. T−00 Your product: yours.">
</picture>
</p>

- **Wired together.** A payment grants access, issues the invoice, credits the affiliate and fires the webhook, whichever payment method took the money.
- **Made for the whole world.** Many currencies, tax by country, each member's own language and time zone, and every screen readable in light and dark.
- **Happy on cheap hosting.** PHP 8.1 and MySQL or MariaDB are all it needs.

<br>

<picture>
  <source media="(prefers-color-scheme: dark)" srcset=".github/readme/stage-02-dark.svg">
  <img src=".github/readme/stage-02-light.svg" width="830" alt="Stage 02 of 8: Lightweight and fast">
</picture>

## Light by design

No framework, no Composer or npm packages, no build step. A request runs the code it needs and stops.

<p>
<picture>
  <source media="(prefers-color-scheme: dark)" srcset=".github/readme/telemetry-dark.svg">
  <img src=".github/readme/telemetry-light.svg" width="830" alt="Telemetry: 6.8 ms to build the home page on the server (median). 2 MB of memory for a typical page. 0 packages to update, audit or lose. 959 end-to-end tests before every release.">
</picture>
</p>

The home page takes **6.8 ms** to build on the server (median), in **2 MB** of memory for a typical page. There are **0** third-party packages to update, audit or lose, and **0** scripts, fonts or trackers from other servers, out of the box. It's **~1 MB** to download, all of it code you can read, and **959** end-to-end tests run before every release.

<details>
<summary>Every page we measured</summary>

<br>

| Page | Server time (median) | HTML |
|:---|---:|---:|
| Store page | 5.2 ms | 71 KB |
| Admin: users | 6.5 ms | 119 KB |
| Home | 6.8 ms | 57 KB |
| Sign in | 7.5 ms | 49 KB |
| Plans | 7.9 ms | 69 KB |
| Sign up | 8.4 ms | 73 KB |
| Member dashboard | 8.6 ms | 43 KB |
| Profile | 9.6 ms | 66 KB |
| Admin: settings (every setting on one page) | 37.8 ms | 401 KB |

PHP 8.4 with OPcache on a desktop processor, database on the same machine, median of repeated requests. Peak memory is 2 MB per page and 4 MB for admin settings. Services you choose to turn on (Stripe, Cloudflare Turnstile, Firebase push, ad pixels) load their own code only when they're on.

</details>

<br>

<picture>
  <source media="(prefers-color-scheme: dark)" srcset=".github/readme/stage-03-dark.svg">
  <img src=".github/readme/stage-03-light.svg" width="830" alt="Stage 03 of 8: Every feature">
</picture>

## What's already built

<table>
<tr>
<td width="50%" valign="top">

**Accounts**
- Sign-up with an email check by code or link
- Password reset, remember me, roles
- Bot protection: honeypot, time trap, optional Cloudflare Turnstile
- "Your data": members download everything, or delete their account

</td>
<td width="50%" valign="top">

**Sign-in and security**
- Google, GitHub, Microsoft, Apple and Facebook: only the ones you turn on show
- Your customers' own SSO through any OpenID Connect provider
- Passkeys: sign in with a face, fingerprint or device PIN, with nothing to type or phish
- Two-step sign-in with recovery codes; require it for admins if you like
- Other sessions end when a password or two-step setting changes, or a passkey is removed

</td>
</tr>
<tr>
<td valign="top">

**Billing**
- Fixed plans, or pay by the day, with discounts and timed sales
- Discount codes that work with every payment method
- Move to another plan any time: the unused days come off the new price, Stripe subscriptions too
- Free trials with no card, once per member
- Team plans: the buyer invites people by email, and each gets the same access with their own sign-in
- Limits per plan (300 exports a month, 5 projects, a custom domain), with a usage page for members and a page that offers the plans at the limit
- Numbered invoices, as a page and a PDF, with the buyer's company and tax ID
- Tax by country, added or included, with reverse charge for businesses abroad
- A failed renewal keeps access for a grace period; members update their card in Stripe's billing portal
- Stripe (one-time or recurring) and Bayarcash (FPX, Malaysia) built in
- Any other provider is one file in [`payments/`](payments/README.md)
- Many currencies, set by where each customer signs up

</td>
<td valign="top">

**Store**
- Sales pages with a checkout built in; buyers need no account
- Licence keys, downloads or a message, delivered after payment
- Offers, badges, quantities, discount codes, tax by country, shipping and payment fees
- SEO settings and ad pixels for each page

**Growth**
- Affiliate program: links, recurring commissions, monthly payouts in each currency earned
- Broadcasts to the members you pick (plan, language, country, last visit): inbox, push and email, with one-click unsubscribe
- Announcement bar, promo pop-up, sales campaigns with a start and end
- Meta and TikTok pixels with server-side events
- Cookie consent, strict for visitors in the EU

**Developers**
- A JSON API with read, write and admin keys, and rate limits ([API.md](docs/API.md))
- Webhooks signed with HMAC, retried when they fail
- Email through your own SMTP server, with templates you edit
- Numbered database migrations: `php migrate.php` updates any copy

</td>
</tr>
<tr>
<td valign="top">

**Admin panel**
- Users, sign in as a user, transactions, affiliate payouts
- An activity log of who changed what, and CSV downloads
- Statistics and traffic charts, drawn without a chart library
- Database and file backups, with a copy sent to S3 or another server (sealed with a passphrase if you like) and a restore button
- A file manager with a trash, an error log
- Branding, email templates, legal pages, maintenance mode

</td>
<td valign="top">

**Members**
- A dashboard with their plan, payments and notices, in their own time zone
- Pages and emails in their own language: English and Bahasa Melayu built in, any other in one file
- Support tickets, answered from the admin panel
- An inbox, web push, and an installable app (PWA)
- A browser extension that signs in with the same account

</td>
</tr>
</table>

Every module can be turned off from the admin panel. The full list, with every setting: [docs/FEATURES.md](docs/FEATURES.md).

<br>

<picture>
  <source media="(prefers-color-scheme: dark)" srcset=".github/readme/stage-04-dark.svg">
  <img src=".github/readme/stage-04-light.svg" width="830" alt="Stage 04 of 8: See it">
</picture>

## See it

<table>
<tr>
<td width="50%" valign="top">
<picture>
  <source media="(prefers-color-scheme: dark)" srcset="https://zaimzamzuri.my/launch-x/img/member-dark.webp">
  <img src="https://zaimzamzuri.my/launch-x/img/member-light.webp" alt="A member's dashboard with their plan, notifications, support and two-step sign-in, recent payments and the latest notices.">
</picture>
<p align="center"><b>The member dashboard</b></p>
</td>
<td width="50%" valign="top">
<picture>
  <source media="(prefers-color-scheme: dark)" srcset="https://zaimzamzuri.my/launch-x/img/login-dark.webp">
  <img src="https://zaimzamzuri.my/launch-x/img/login-light.webp" alt="The sign-in page with Google, GitHub, Microsoft and Company SSO buttons above the email and password form.">
</picture>
<p align="center"><b>Sign-in with the providers you pick</b></p>
</td>
</tr>
<tr>
<td valign="top">
<img src="https://zaimzamzuri.my/launch-x/img/store-light.webp" alt="A sales page with a checkout: three items, Stripe as the payment method and a total.">
<p align="center"><b>A sales page with its checkout</b></p>
</td>
<td valign="top">
<img src="https://zaimzamzuri.my/launch-x/img/invoice.webp" alt="Invoice INV-2026-00304 from Northwind Labs Ltd in Dublin to Farouk Studio in Kuala Lumpur: Lite, 30 days, $29.00, SST 8% $2.32, total $31.32, paid with Stripe.">
<p align="center"><b>A numbered invoice for every payment</b></p>
</td>
</tr>
<tr>
<td colspan="2" align="center">
<img src="https://zaimzamzuri.my/launch-x/img/mobile-dark.webp" width="260" alt="The member dashboard on a phone, in dark mode.">
<p align="center"><b>On a phone, in dark mode</b></p>
</td>
</tr>
</table>

Every screen follows the visitor's light or dark setting, works at 390 pixels wide, and keeps text at 4.5:1 contrast or better in both themes.

<br>

<picture>
  <source media="(prefers-color-scheme: dark)" srcset=".github/readme/stage-05-dark.svg">
  <img src=".github/readme/stage-05-light.svg" width="830" alt="Stage 05 of 8: Ignition">
</picture>

## Quick start

You need **PHP 8.1 or newer** and **MySQL 8 or MariaDB 10.4 or newer**. Nothing to install with a package manager.

**T−3 · Get the code.** Clone it, or download the [latest release](https://github.com/zaimzamzuri/launch-x/releases/latest) as a zip.

```sh
git clone https://github.com/zaimzamzuri/launch-x.git
cd launch-x
```

**T−2 · Set it up.** Add your database details to `config.php`, then make the tables, the defaults and your admin account.

```sh
cp config.example.php config.php   # then fill in the database name, user and password
php migrate.php                    # makes the tables
php seed.php                       # default settings, plans and email templates
php create-admin.php               # asks for your name, email and a password
```

**T−1 · Put it online.** Point your web server at the `public` folder and sign in. No account ever ships with a known password.

> [!TIP]
> **The easy way on Windows:** [OWN DevKit](https://zaimzamzuri.my/own-devkit/) is a free, portable local web development environment. Add the LaunchX folder under **Projects** and it sets up PHP and MariaDB and serves it at `http://launch-x.localhost`.

**On your own server:** [Project OWN (Open Web Node)](https://zaimzamzuri.my/project-own/) is a free control panel for your own Linux server. It makes the site, the database and HTTPS, and deploys LaunchX from Git. The [deploy guide](docs/DEPLOY.md) covers it step by step, plus Nginx, Apache and the hourly task.

**Updating:** `git pull`, then `php migrate.php`. Pictures uploaded from the admin live in `public/uploads`, so an update never touches them.

<br>

<picture>
  <source media="(prefers-color-scheme: dark)" srcset=".github/readme/stage-06-dark.svg">
  <img src=".github/readme/stage-06-light.svg" width="830" alt="Stage 06 of 8: Under the hood">
</picture>

## Made to be changed

```
public/index.php        every request starts here
routes.php              get('/pricing', [HomeController::class, 'pricing'])
controllers/            one class per area: auth, billing, store, admin…
views/                  plain PHP templates
services/               payments, tax, invoices, webhooks…
payments/               add a payment provider: one file
database/migrations/    numbered, applied by php migrate.php
helpers.php             auth(), setting(), url(), format_currency()…
tests/run.php           959 end-to-end tests
AGENTS.md               the house rules, for people and coding agents
```

- **Read it in an afternoon.** A small router, controllers and PHP templates. No container, no magic, no generated code.
- **Your payment provider in one file.** Copy [`payments/examples/ExampleGateway.php`](payments/examples/ExampleGateway.php), write how a payment starts and how it's confirmed (`start()` and `confirm()`), and it shows up in checkout and in the admin panel with its own settings. The admin panel even gives you a blueprint to hand to an AI assistant.
- **Friendly to coding agents.** [AGENTS.md](AGENTS.md) explains how a request flows, where the helpers are, and the rules for text and design, so an AI agent changes the code the way a careful person would.
- **Tested like a browser would.** [tests/run.php](tests/run.php) signs up, pays, signs in through a test identity provider, uses the API and clicks through the admin panel against a running copy. See [tests/README.md](tests/README.md).

Ask the API who's signed in:

```sh
curl https://yourapp.com/api/v1/me -H "Authorization: Bearer lx_your_key"
```

```json
{"data": {"id": 42, "name": "Ana Silva", "currency": "EUR",
          "subscription": {"active": true, "plan": {"id": 2, "name": "Pro"}, "days_left": 30}}}
```

<br>

<picture>
  <source media="(prefers-color-scheme: dark)" srcset=".github/readme/stage-07-dark.svg">
  <img src=".github/readme/stage-07-light.svg" width="830" alt="Stage 07 of 8: The free stack">
</picture>

## Part of a free stack

LaunchX is one of three free, open-source projects that fit together, from your laptop to your own server, without paying anyone.

<p>
<picture>
  <source media="(prefers-color-scheme: dark)" srcset=".github/readme/stack-dark.svg">
  <img src=".github/readme/stack-light.svg" width="830" alt="The free stack. 1, build: OWN DevKit, on your computer, a portable local web development environment for Windows and Mac. 2, start: LaunchX, a finished foundation with accounts, billing, a store, an admin panel and an API. 3, run: Project OWN (Open Web Node), on a server you own, with sites, databases, HTTPS, backups and Git deploys.">
</picture>
</p>

1. **[OWN DevKit](https://zaimzamzuri.my/own-devkit/)**: build on your own computer, with a portable local web development environment for Windows and Mac.
2. **LaunchX**: start from a finished foundation: accounts, billing, a store, an admin panel and an API.
3. **[Project OWN (Open Web Node)](https://zaimzamzuri.my/project-own/)**: run it on a server you own, with sites, databases, HTTPS, backups and Git deploys.

<br>

<picture>
  <source media="(prefers-color-scheme: dark)" srcset=".github/readme/stage-faq-dark.svg">
  <img src=".github/readme/stage-faq-light.svg" width="830" alt="Last stage: Questions">
</picture>

## Questions

<details>
<summary><b>Is it really free, for a paid product too?</b></summary>

Yes. LaunchX is under the [MIT licence](LICENSE): use it for a commercial product, change it, and keep your changes private. Keep the licence notice in the code, and that's it.
</details>

<details>
<summary><b>Do I need Composer, npm or a build step?</b></summary>

No. It's plain PHP, HTML, CSS and JavaScript. Copy the files to a server, run three commands, and it works.
</details>

<details>
<summary><b>Does it run on cheap or shared hosting?</b></summary>

Yes. It needs PHP 8.1 or newer and MySQL 8 or MariaDB 10.4 or newer, and it keeps working on hosts that turn off `exec` and `popen` or have no `mysqldump`.
</details>

<details>
<summary><b>Which payment providers does it support?</b></summary>

Stripe (cards, wallets and local methods, one-time or recurring) and Bayarcash for FPX in Malaysia are built in. Any other provider is one PHP file in [`payments/`](payments/README.md).
</details>

<details>
<summary><b>Can my users sign in with Google, GitHub or their company account?</b></summary>

Yes. Turn on the ones you want: Google, GitHub, Microsoft, Apple, Facebook, or any OpenID Connect single sign-on such as Okta, Auth0 or Keycloak. Only those show on the sign-in page.
</details>

<details>
<summary><b>Can people install my product like an app, and get push notifications?</b></summary>

Yes. Turn on **Install as app**, and people add it to their phone or computer from the browser, with your name, icon and colours, and no app store. Turn on push, and you send notifications from the admin panel to the members you pick, through Firebase Cloud Messaging, which doesn't charge for messages. On iPhone and iPad, push works once the app is on the home screen (iOS 16.4 or newer).
</details>

<details>
<summary><b>Can members sign in without a password?</b></summary>

Yes. Members add a passkey on their profile, then sign in with their face, fingerprint or device PIN: nothing to type, and nothing a fake sign-in page can catch. It counts as both steps of two-step sign-in. Passwords, Google and the other providers keep working alongside. Browsers offer passkeys on https sites with a domain name.
</details>

<details>
<summary><b>Can I send newsletters and win-back emails?</b></summary>

Yes. **Admin › Broadcast** sends one message to members' inbox, as a push notification and by email: to everyone, paying or free members, narrowed by plan, language, country or how long since their last visit. Emails go out from your own mail server in the background, in each member's language, at a pace you set, and every one has an unsubscribe link and the one-click unsubscribe button Gmail and Yahoo ask for. Members can turn news off on their profile; receipts and password resets still reach them.
</details>

<details>
<summary><b>Can each plan include different amounts, like 300 exports a month?</b></summary>

Yes. List what each plan includes under **Admin › Plans › Limits**: a number each month, a number in all, or a feature that's on or off. Plan cards show it, members get a Usage page with a meter for each, and at the limit they see a page that offers your plans. In your code it's one line: `usage_try('exports')`.
</details>

<details>
<summary><b>Can my app be in my customers' language?</b></summary>

Yes. Member pages, the store, checkout and emails come in each member's language, picked from a menu or their profile and kept on their account. English and Bahasa Melayu are built in, guests get their browser's language or a `?lang=` link, and you add another language by translating one file.
</details>

<details>
<summary><b>What happens when a member changes plans?</b></summary>

The days they paid for and haven't used come off the new plan's price, counted to the second. They pay the difference and the new plan starts that day, or, when the unused days are worth more, the switch is free and they get the extra days. Plans that renew with Stripe switch through Stripe, which shows the charge first. Trial days, gifted days and what a code paid for count for nothing, so a credit is never more than was paid.
</details>

<details>
<summary><b>What if my server is lost or hacked?</b></summary>

Turn on offsite copies under **Admin › System › Backups**, and every backup also goes to S3-compatible storage (Amazon S3, Cloudflare R2, Backblaze B2 and others) or another server over SFTP, sealed with a passphrase if you like. On a new server, install LaunchX, connect the same storage, bring back the newest copy and press **Restore**: every member, payment and setting comes back as of that backup.
</details>

<details>
<summary><b>Do I need Google Analytics or another analytics service?</b></summary>

Not to see who visits your home page. The Traffic page shows visitors, countries, languages, devices, browsers, referrers and the busiest hours, counted on your own server. To use an analytics or ad service as well, add its script, or Google Tag Manager, for each audience in the settings.
</details>

<details>
<summary><b>Can an AI coding agent work on it?</b></summary>

Yes. [AGENTS.md](AGENTS.md) explains how a request flows, where the helpers are and the house rules, and the end-to-end tests check the result. It's plain PHP, so there are no framework conventions to guess.
</details>

<details>
<summary><b>Does it send data anywhere?</b></summary>

No. Out of the box no page loads anything from another server and nothing is reported back. Services you choose to turn on, such as Stripe, Cloudflare Turnstile, Firebase push or ad pixels, load their own code only then.
</details>

<details>
<summary><b>Is it ready for real customers?</b></summary>

It runs end to end, and 959 automated tests drive it like a browser before every release. It hasn't had an outside security review yet: read the code that handles money, try your payment setup in sandbox mode first, and report anything you find privately (see [SECURITY.md](SECURITY.md)).
</details>

## Docs

- [docs/FEATURES.md](docs/FEATURES.md): every feature and setting, in detail
- [docs/API.md](docs/API.md): the REST API and webhooks
- [docs/DEPLOY.md](docs/DEPLOY.md): running it on your computer and on a server
- [payments/README.md](payments/README.md): adding a payment provider
- `/docs` on your own copy: the guide for admins, inside the app

## Contributing and security

Bug reports and pull requests are welcome: [CONTRIBUTING.md](CONTRIBUTING.md) explains how to run the tests and the house rules. Found a security problem? Please report it privately, as [SECURITY.md](SECURITY.md) describes, not in a public issue.

## Licence

[MIT](LICENSE). Free to use, change and sell, with no warranty.

<div align="center">
<br>

<a href="https://zaimzamzuri.my/launch-x/"><img src="https://zaimzamzuri.my/launch-x/img/logo.png" width="80" height="80" alt="LaunchX"></a>

**Your product is the part that's left.**<br>Everything else is ready: free, fast, and yours to change.

**[Get LaunchX](https://github.com/zaimzamzuri/launch-x/releases/latest)** · [Website](https://zaimzamzuri.my/launch-x/) · [Quick start](#quick-start)

<br>
<sub>More free tools by zaimzamzuri: <a href="https://zaimzamzuri.my/project-own/">Project OWN (Open Web Node)</a> · <a href="https://zaimzamzuri.my/own-devkit/">OWN DevKit</a> · <a href="https://zaimzamzuri.my/venturi/">Venturi</a> · <a href="https://zaimzamzuri.my/riftline/">Riftline</a> · <a href="https://zaimzamzuri.my/oled-saver/">OLED Saver</a> · <a href="https://zaimzamzuri.my/dns-picker/">DNS Picker</a> · <a href="https://zaimzamzuri.my/">All projects</a></sub>
</div>
