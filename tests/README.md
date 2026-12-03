# Tests

End-to-end tests that drive a running copy of LaunchX the way a browser does (cookies, redirects,
forms, CSRF tokens, file uploads) and check the database behind it.

| Group      | What it covers |
|------------|----------------|
| `auth`     | Password sign-in, sign-out, "Remember me", rate limits, the profile page, email verification codes, phone numbers from any country, password reset |
| `sso`      | Social / SSO sign-in with every provider (Google, GitHub, Microsoft, Apple, Facebook and a generic OpenID Connect provider), state and nonce checks, linking accounts |
| `payments` | Money in currencies with 0, 2 and 3 decimals, Bayarcash callbacks and checksums, the address a buyer comes back to, checkout, Stripe webhooks, store orders, and a payment method added in `payments/` (the example gateway, run against a stand-in service) |
| `mail`     | Outgoing email: headers, encoding, the background sender, the "PHP mail()" setting |
| `admin`    | Admin settings, actions that must be forms, image uploads, the traffic country, ads and analytics only with consent, long lists a page at a time, and the File Manager and SQLite Explorer |
| `billing`  | Discount codes made in the admin and used on plans and in the store (free orders, limits, guessing), free trials, Stripe renewals that fail (the grace period, its emails, paying late, cancelling and ending in Stripe), refunds of one-time Stripe payments, and the API's discount fields |
| `invoices` | Invoice and tax settings, tax by country on plans (added, included, reverse charge), tax and business details at store checkout and in `POST /store/quote`, invoices issued once with numbers in order, their pages and PDFs, refunds, the admin list, its CSV and corrections, the API's invoice fields, and revenue kept apart by currency |
| `affiliates` | Commissions in the currency paid (renewals before tax), the affiliate dashboard, earnings and rankings per currency, minimum payouts per currency, the monthly payout run and manual payouts per currency, statistics, the payouts CSV and users list, and the update that fills in older commissions' currency |
| `teams` | Seats on plans, the Team page, invites by email (a hashed link shown once, limits, refusals), joining from a signed-out browser, one team per person, access worked out from the owner's plan (fewer seats, the plan ending, renewals, a member's own longer plan), leaving, removing, resending and cancelling, renaming, the admin's view, the API, webhooks and the data download |
| `i18n`     | Languages: the language files (placeholders kept, every line the code uses translated, via `scripts/lang.php --check`), `t()`/`te()`/`th()`/`tn()`, month names, the browser's language, `?lang=` and the language menu (no leaving the site, no change without the form token), a member's language on the account, the profile and in the API, an admin viewing as a member, emails in each member's language and their copies in Admin > Emails, and the admin's language settings |
| `limits`   | Plan limits: the admin's grid (numbers, on/off, refusals, the activity log), plan cards, the Usage page, counting with try/add/set (402 past the limit, nothing counted), the email and webhook once per period, team members, admins exempt, API requests and support tickets counted by LaunchX, the limit page and its JSON, the dashboard, the admin's view and reset, the data download, deleted plans and limits, and billing off |
| `broadcasts` | Broadcasts: the inbox with push off, who an audience reaches (everyone, paying with team seats, free, plans, languages, countries by billing then sign-up, last seen, unverified left out, billing off), the live count, sending from the admin page (the picked list, the email queue without the unsubscribed, the background sender, subject, body, links, the unsubscribe link and headers, each member's language, progress), inbox visibility, email-only broadcasts, refusals, the test email, the activity log, unsubscribing (asking first, one-click POST, the count, resubscribing, queued emails dropped), the profile switch, last seen, the country at sign-in and sign-up, the sign-up box, the settings, the admin's view, the API (channels, filters, refusals, `/me`), and deleting |
| `passkeys` | Passkeys, with a software passkey (ES256 and RS256): the button only on a name browsers accept, the session stamp kept for older accounts, adding one (the password first, the options, refusals: another origin, a frame, another RP ID, another challenge, a sign-in answer, no user verification, an unsupported key, no challenge asked, bad base64url, the same answer twice, the same passkey twice, someone else's), what's kept, the name, the email, the card, signing in (CSRF, the options, the last use, replay, another key, other data, an unknown passkey, another member's handle, another origin or RP ID, no user verification, the counter going up, staying or going back), two-step sign-in skipped, remember me, unverified email, turned off, the rate limit, renaming and removing (someone else's refused, this device stays, others signed out), the data download, an admin viewing as the member, the admin's Remove passkeys with the activity log, and the setting |
| `plans` | Changing plans with the unused days taken off: the credit (to the second, only money paid: never a trial, days an admin gave or what a code paid, before tax when tax is added), the price and the sum on the plan page, paying the difference by card, a free switch with whole days and the code kept, a code and the credit together, unpaid days kept on top, the plan or end date moving before payment, the invoice, history and API, team seats that would be lost; and for a Stripe subscription (needs the stand-in server's Stripe): the preview, the change Stripe is asked for, a declined card, a plan changed in Stripe's billing page, the `subscription_update` invoice, renewals after a switch, Stripe's 2025 invoice shape |
| `backups` | Backups: "Back up now", sealed copies (the round trip, a wrong passphrase, a changed byte, a copy cut short, chunks reordered, data added), the restore button (asking first, RESTORE and the password, the database put back, the copy saved first, undoing it, an older backup brought up to date, one that fails half-way changing nothing, files that aren't backups, path tricks, members and guests, five tries), uploads (plain and sealed), and offsite copies: S3 against the stand-in (AWS's own signature examples, Save and test, wrong secret, region and bucket, sealed copies, keeping the newest over list pages, the copies there, bringing one back, a failed copy and its webhook, uploads in parts and thrown away on failure, files backups) and, when `LX_SFTP` is set, a real SFTP server (password, key, the pinned host key, a folder with a space, keeping the newest, bringing one back) |
| `api`      | The developer API: keys made on the profile (kept hashed), scopes, the rate limit, errors, a user's own data, admin keys; webhooks signed, retried by the cron job and sent from Admin > Developer (needs the stand-in server, which also receives the webhooks) |

## Run them

Use a **separate test database**: the tests delete users whose email ends in `@example.test`,
rewrite the sign-in and email settings, and upload images into `public/uploads`.

1. Make a test copy of the app with its own `config.php` and database, then run `php migrate.php`
   and `php seed.php`.
2. Add this line to that `config.php`. It points every sign-in provider at the stand-in in
   `tests/fake-idp.php`, and the tests refuse to run without it:

   ```php
   define('SSO_TEST_BASE', 'http://127.0.0.1:8092');
   ```

3. Start the app, the stand-in sign-in provider and the stand-in mail server:

   ```sh
   php -S 127.0.0.1:8091 -t public public/index.php   # the app
   php -S 127.0.0.1:8092 tests/fake-idp.php           # the stand-in sign-in providers (and "Example Pay")
   php tests/fake-smtp.php 2525 /tmp/lx-mail          # the stand-in mail server
   ```

   The mail server takes every message and writes it to a file in `/tmp/lx-mail`. If you use
   another folder, set `LX_MAIL_DIR` to it when you run the tests.

4. Run the tests:

   ```sh
   php tests/run.php http://127.0.0.1:8091                 # everything
   php tests/run.php http://127.0.0.1:8091 sso payments    # some groups
   ```

Each check prints `PASS` or `FAIL`; the run ends with a count and exits non-zero on any failure.
The email-verification check waits 6 seconds, because the sign-up form turns away anything faster.

The File Manager and SQLite Explorer are off unless `config.php` has
`define('ADMIN_FILE_TOOLS', true);`. The `admin` group checks whichever way the test copy is set,
so run it once each way to cover both.

The `backups` group makes and restores real backups of the test database, and its S3 checks use
the stand-in in `tests/fake-idp.php`, which checks every request's signature. Its SFTP checks run
only against a real SFTP server you name: set `LX_SFTP` (`host:port`), `LX_SFTP_USER`,
`LX_SFTP_PASS`, `LX_SFTP_KEY` (a private key file that server accepts for that user) and
`LX_SFTP_FP` (its `SHA256:` host key fingerprint). The tests read that user's home folder to check
what arrived, so run them as a user who can, on the same machine.

Never put `SSO_TEST_BASE` in a real site's `config.php`, and never deploy `tests/`.
