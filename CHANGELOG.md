# Changelog

Every release of LaunchX, newest first. After updating, always run `php migrate.php`.

## 1.10.0 (2026-12-03)

No database changes in this release: the new settings make themselves.

### New

- **A copy of every backup, somewhere else.** Under Admin › System › Backups › Offsite copies, choose where each new backup also goes, and LaunchX sends a copy as soon as it's made, scheduled or by hand. If this server is lost, the backups aren't.
  - **S3-compatible storage**: Amazon S3, Cloudflare R2, Backblaze B2, Wasabi, DigitalOcean Spaces, MinIO and others. No SDK: the requests are signed in plain PHP, checked against AWS's own examples. Big backups go up in parts.
  - **Another server over SFTP**: a second VPS, a storage box or a NAS, with a password or a private key. Paste the server's fingerprint and copies only ever go to that server. Each copy is renamed into place once complete, so a copy cut short never looks like a good one.
  - **Sealed with a passphrase**: copies are encrypted on your server before they leave (AES-256-GCM), so the storage company only holds files it can't read. A sealed copy that was changed, cut short or reordered won't open.
  - **Save and test** sends a small file, reads it back and deletes it, and says plainly what's wrong: the secret, the region, the bucket, the password, the fingerprint.
  - The newest 30 database and 8 file copies are kept there (both can be changed), and the page shows where the last copy of each went, or why it failed.
- **A restore button.** Each database backup can be put back from the Backups page. LaunchX asks first, needs your password and RESTORE typed, and saves the database as it is before it starts, so a restore can be undone. A backup made with an older version gets the database changes made since. If a backup can't be read in, the database is put back as it was.
- **Bring back a copy.** See the copies in the bucket or on the other server, and bring one back to this server, opened with the passphrase, ready to restore. Moving to a new server is: install LaunchX, connect the same storage, bring back the newest copy, restore.
- **Upload a backup** from your computer, plain or sealed.
- The `backup.failed` webhook, sent when a backup can't be made or its copy can't be sent offsite, so your own monitoring hears about it.

### Changed

- A failed backup is now written to `backups/db/error.log` or `backups/files/error.log` and to the error log, whatever step failed.
- File backups never include the `backups` folder (even if it's taken out of the list of folders to leave out), and skip links that lead outside the project.
- Backup and download names that start with a dot are refused.
- 959 end-to-end tests, with a new `backups` group (68). Its S3 checks run against a stand-in that checks every request's signature; its SFTP checks run against a real SFTP server when one is named.

## 1.9.0 (2026-12-03)

Run `php migrate.php` after updating: it adds the credit for unused days to payments.

### New

- **Change plans without losing paid days.** A member can move to another plan at any time, up or down, and the days they paid for and haven't used come off the new plan's price.
  - Each other plan on the plan page shows what moving to it costs today, with the unused days taken off. **How it's worked out** opens the sum: the new plan, a discount code, the unused days and the tax.
  - The member pays the difference with any payment method, and the new plan starts that day for its full length. The invoice shows the unused days as a line taken off.
  - When the unused days are worth as much as the new plan or more, the switch is free: one confirmation, and as many whole days of the new plan as they buy. A discount code isn't used up then.
  - Only money paid counts: days from a free trial, days an admin gave and the part a discount code paid for are worth nothing, so nobody gets back more than they paid. Days left that weren't paid for are kept on top of the new plan.
  - Time is counted to the second, the way Stripe does it, and the credit is rounded down to the cent.
- **Plans that renew with Stripe switch through Stripe.** A window shows what Stripe will charge now, asked from Stripe. Stripe charges the difference for the rest of the period, less the part of the old plan not used, and renews at the new price. A declined card changes nothing, and the member gets a link to pay on Stripe. The new plan needs its Stripe price ID. A plan changed in Stripe's billing portal is followed too, and renewals after a switch keep the right plan.
- **Team plans say who would lose a seat.** When a cheaper plan has fewer seats than the people on the team, its card says how many would lose their seat.
- The `plan.changed` webhook, and "changed the plan of" in the activity log, for every switch.
- In the API: `credit` on payments and invoices (`amount`, `from_plan`), and gateway `credit` for a switch the unused days paid for.

### Changed

- Switching plans no longer asks members to give up their days left and tick a no-refund box: the days count toward the new plan instead.
- A plan bought during a free trial now starts when the trial ends, instead of cutting the trial short.
- Each payment keeps the date its days end, so later switches know exactly what's unused.
- 891 end-to-end tests, with a new `plans` group (38).

## 1.8.0 (2026-12-03)

Run `php migrate.php` after updating: it adds passkeys and the "Passkey added" email (with a Malay copy).

### New

- **Passkeys: sign in with a face, fingerprint or device PIN.** No password to type, leak or guess, and nothing a fake copy of the sign-in page can catch: a passkey only works on the site it was made for.
  - Members add one on their profile page (the **Passkeys** card) after typing their password, then sign in with **Sign in with a passkey**. Browsers that can also offer them in the email field's autofill.
  - Passkeys in iCloud Keychain, Google Password Manager or a password manager follow the member to their other devices. The card says which are synced and which stay on one device, and when each was added and last used. Members can rename and remove them.
  - A passkey counts as both steps of two-step sign-in, so it doesn't ask for a code.
  - Each new passkey sends the member an email, in case it wasn't them. Removing one signs out their other devices.
  - For a member who lost their device, Admin › Users › Edit has **Remove passkeys**: it signs them out everywhere and goes in the activity log.
  - Admin › Settings › **Two-step sign-in and passkeys** can turn them off. They're on by default, and show where browsers allow them: on https with a domain name (set `APP_URL` in `config.php`), or on localhost.
  - WebAuthn in plain PHP with openssl, no library. Every answer is checked: a one-time challenge, the site's address and name, that the device checked it's the member, the signature (ES256 or RS256), and the counter of keys that keep one.
- The data download lists the member's passkeys (names and dates, never keys).

### Changed

- Removing a passkey also ends sessions on other devices. Sessions open before the update stay signed in.
- The email field on the sign-in page tells the browser it can offer passkeys there (`autocomplete="username webauthn"`).
- 853 end-to-end tests, with a new `passkeys` group (71).

## 1.7.0 (2026-12-03)

Run `php migrate.php` after updating: it adds broadcasts by email, the unsubscribe choice, each member's country and last visit, and the "Broadcast" email (with a Malay copy).

### New

- **Broadcasts by email, to the members you pick.** Admin › Notifications › **Broadcast** sends one message to members' inbox, as a push notification and by email.
  - Send it to everyone, paying members or free members, and narrow it down by plan, language, country, or last visit (seen in the last 30 days, or away for 30 days or more: any number of days). A team seat counts as the owner's plan.
  - The page counts as you pick: how many members it reaches, how many by email and how many have push on. **Email me a test** sends it to you first.
  - Emails go out in the background, in each member's language, at the rate you set (60 a minute unless you change it), with up to three tries each. The list of sent broadcasts shows how many went, failed and unsubscribed. Where the host can't run background jobs, the cron job sends them.
  - Every email has an unsubscribe link and the headers Gmail, Yahoo and Apple Mail show as an unsubscribe button (one click). Receipts and password resets still reach everyone.
- **News by email, the member's choice.** A switch on their profile, a page to unsubscribe or subscribe again, and an "Email me news and offers" box on the sign-up form: ticked, not ticked (what the EU and UK ask for) or left out. Admin › Users shows each member's choice, country and last visit.
- **Each member's country and last visit.** The country comes from their billing details, else their phone number or where they signed up from (Cloudflare, or ipinfo when set up); older accounts get theirs at their next sign-in. The last visit is kept once a day.
- In the API: `channels` (`inbox`, `push`, `email`), `plan_ids`, `locales`, `countries`, `seen` and `days` on `POST /admin/notifications`, with `members`, `emails_queued` and `pushed` in the answer; `country` and `email_news` on users, and `email_news` in `PATCH /me`.

### Changed

- The inbox works without push notifications. It used to need them turned on, and the Broadcast page did too.
- 782 end-to-end tests, with a new `broadcasts` group (64).

## 1.6.0 (2026-12-03)

Run `php migrate.php` after updating: it adds plan limits, usage counts and the "Usage limit reached" email (with a Malay copy).

### New

- **Limits per plan, and a usage page for members.**
  - Say what each plan includes under Admin › Plans › **Limits**: a number each month (starts again on the 1st), a number in all (never starts again), or a feature that's on or off. One grid, a column for Free and for each plan. An empty box is no limit, 0 is not included.
  - Plan cards on the plan page and the home page list them ("Exports: 300 a month", "Projects: unlimited"), before your own lines. Untick **On cards** to keep one off.
  - Members get a **Usage** page in the menu, with a meter for each limit and the date monthly counts start again. The dashboard shows the one closest to full.
  - At the limit, the member sees a page that says so and offers the plans (status 402). Reaching it sends the "Usage limit reached" email, in the member's language, and the `usage.limit_reached` webhook, once per period.
  - Someone on a team gets the owner's plan, with a count of their own. Admins have no limits.
  - Admin › Users shows each member's usage, with **Reset to 0**. "Your data" includes it.
- **Count anything in one line.** `if (!usage_try('exports')) { limit_reached('exports'); }` before the work; `plan_allows('custom_domain')` for a feature; `usage_left()`, `usage_add()` and `usage_set()` for the rest. Counting is atomic, so two requests can't both take the last one. A key you count before listing it shows up on the Limits page, ready to get a limit.
- **Two counted for you.** List **API requests** and every call with a member's key counts (admin keys don't). List **Support tickets** and new tickets count.
- In the API: `GET /me/usage`, `GET` and `POST /admin/users/{id}/usage` to read and count a member's use from your own server (`try`, `add`, `set`), `limits` on each plan, and the `402 limit_reached` error.

### Changed

- Five dashboard tiles fit on one row on a laptop.
- 718 end-to-end tests, with a new `limits` group (42).

## 1.5.1 (2026-12-03)

### Fixed

- The admin panel is all in English again for an admin who reads their own pages in another language. Page numbers, discount labels and the menu used to follow the admin's language there. Their member pages still use their language; the language menu is left out of admin pages, since it changes those.
- Malay: a discount read with a capital letter in the middle of a sentence ("Kod SAVE10 kini digunakan. Diskaun 10%.").
- 676 end-to-end tests.

## 1.5.0 (2026-12-03)

Run `php migrate.php` after updating: it adds a language to each account and copies of emails in other languages, with Malay copies of the shipped emails (a template you had rewritten gets none, so your text is never replaced).

### New

- **Languages: every member page in the member's own language.**
  - English and Bahasa Melayu (Malaysia) come with it: the member area, sign-in and sign-up, plans, teams and invoices, the store and checkout, affiliates, support, notices, error pages, and the messages members see. The admin panel stays in English.
  - Members pick theirs from the globe menu in the top bar or under **Language** on their profile. It's kept on their account, so it follows them to every device.
  - Guests use the same menu (kept in a cookie), and a first visit gets the language the browser asks for when you offer it. `?lang=ms` on any address opens the site in Malay, for an ad or a post aimed at Malay readers. Someone who signs up keeps the language they were using.
  - Settings › Identity and theme › Region: the language guests and new members get first, the languages members can pick, and whether to follow the browser. With one language, the menu doesn't show.
  - Month and day names follow the language (`3 Dis 2026`).
- **Emails in each member's language.** Each template under Admin › Emails has a tab per language, with its own test send. Members get the copy in their language, or the main email when there's none. A store buyer or an invited person gets the language of the page they used. Dates in the email follow it too, renewal and trial emails included.
- **Add a language in one file.** Copy `lang/ms.php` to `lang/<code>.php`, translate each line, and it shows up in Settings. `php scripts/lang.php <code>` lists what's still missing, ready to paste, and `--check` fails while a language misses a line. A missing line shows in English, so nothing breaks while you translate.
- For developers: `t()`, `te()`, `th()`, `tn()` and `with_locale()` in helpers.php, with the English text as the key. `<html lang>`, `dir` and `og:locale` follow the page. The API's `/me` has `locale`, and `PATCH /me` changes it; webhooks' user data has it too.

### Changed

- The top bar fits a 390 px phone in any language: its buttons stay on one line and a long app name shortens instead. The sign-in page's bar offers only signing up, and the sign-up page's only signing in.
- 675 end-to-end tests, with a new `i18n` group (53).

## 1.4.0 (2026-12-03)

Run `php migrate.php` after updating: it adds teams, the "Team invite" email, and a currency on every affiliate commission and payout. Commissions and payouts made before get the currency of the payment they came from, or your main currency.

### New

- **Teams: several people on one plan.**
  - Give a plan more than one seat (Admin › Plans › **People per plan**). The seats count the buyer, so a 5-seat plan covers the buyer and 4 more people. Plan cards say "For up to 5 people".
  - The buyer opens **Team** in the menu and invites people by email. Each invite comes with a link, also shown once on the page to send in a chat. Only the person with that email address can use it, and it works for 14 days.
  - Someone who opens the link signed out signs in, or makes a free account, and comes straight back to join.
  - Members get the owner's access until the owner's end date. It's worked out from the owner's account each time, so a renewal, a refund or a plan change reaches the whole team at once. A member who pays for a plan of their own keeps whichever lasts longer.
  - Invites waiting to be used hold a seat. With fewer seats than people (after a move to a smaller plan), those who joined first keep access and the others see "No seat" until one frees up. Nobody is removed.
  - The owner renames the team, sends invites again, cancels them and removes people. Members can leave. One team per person.
  - The admin sees a member's team, or the team an owner runs, on their page under Admin › Users. "Your data" includes it.
  - New webhooks `team.member_joined` and `team.member_left`. In the API, `/me` has `subscription.team`, `active` and `access_until` count a team seat, and plans have `seats`.
- **Affiliate balances and payouts in each currency.**
  - A commission is in the currency its payment was made in. Renewal commissions are worked out on the price before tax, as first payments already were.
  - The affiliate page shows earnings and balances per currency, with a bar toward the minimum payout for each one. Rankings show one currency at a time.
  - Set a minimum payout for each currency (Settings › Affiliate program › **Minimum payout in other currencies**). A currency with none is paid whatever its balance.
  - The monthly payout run makes one payout per currency that reached its minimum. Admin › Payouts has a row per affiliate and currency, and **Process payout** pays that currency only.
  - Statistics, the payouts CSV, the users list and "Your data" give each amount its currency. Amounts in different currencies are never added together.

### Changed

- Push notices sent to paid members reach team members with a seat too.
- 622 end-to-end tests, with new `affiliates` (23) and `teams` (54) groups.

## 1.3.0 (2026-12-03)

Run `php migrate.php` after updating: it adds invoices, billing details and tax by country. If your store charged tax, its rate becomes the rate for everywhere else, for the store only. Check it under Admin › Insights › Invoices › **Invoice and tax settings**, and fill in your business details there.

### New

- **Invoices** (Admin › Insights › Invoices).
  - Every paid plan payment and store order gets a numbered invoice, whichever payment method took the money.
  - Numbers follow your format (`INV-{YYYY}-00001` by default). They never repeat and leave no gaps, even when two payments land at once.
  - Each invoice has a private page with **Print** and **Download PDF**. The PDF is made by LaunchX itself, with no library.
  - Your business name, address, tax ID and a note at the bottom, set once in the invoice settings.
  - Members find theirs in their billing history, and store buyers on the thank-you page.
  - An invoice is a copy made when it's issued: later changes to your settings or the buyer's details don't change it. To fix a typo in the buyer's details, use **Edit buyer**. The amounts and the number stay, and the change goes in the activity log.
  - A refund or dispute marks the invoice Refunded or Disputed.
  - The admin list searches, filters by status and dates, adds up each currency, and downloads as CSV.
  - Issuing one sends the new `invoice.issued` webhook.
- **Billing details.** Members add a name or company, an address, a country and a tax ID on their plan page. Store buyers add them at checkout under "Buying for a business?". They go on every invoice after that.
- **Tax by country**, for plans, the store, or both.
  - A name and a rate for each country (VAT 19% in Germany, GST 10% in Australia, SST 8% in Malaysia…), and one for everywhere else.
  - Added at checkout, or already in your prices.
  - The country comes from the buyer's billing details, else from where they're browsing. Store checkout asks for it.
  - Reverse charge: a business that gives its tax ID, in another country than yours, pays no tax, and its invoice says why.
  - The plan page says which tax applies and shows each price with it. The store's checkout updates the tax as the buyer picks a country or types a tax ID, and the server works it out again before charging.
  - Each payment and order keeps the tax it was charged, so reports don't change when rates do. Affiliates earn on the price without tax.

### Changed

- **Revenue in different currencies is no longer added up as one number.** Statistics has a "Revenue in" switch when payments came in more than one currency, and Admin › Transactions, the store's orders and the invoice list show a total for each currency.
- An amount in a currency that isn't in your currency list shows its own symbol (€30.00), not your main currency's.
- In the API, payments and orders have `invoice` (its number, status and links), and payments have `tax`. New endpoints: `GET /me/invoices`, `GET /admin/invoices` and `GET /admin/invoices/{number}`.
- Store checkout fills in a signed-in buyer's name and email.
- The store's tax settings moved to the invoice and tax settings, which cover plans too.
- The page numbers under long lists had the top bar's background and border. They don't any more.
- 545 end-to-end tests, with a new `invoices` group of 59.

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
