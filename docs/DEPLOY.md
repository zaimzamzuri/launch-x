# Running and deploying LaunchX

LaunchX needs PHP 8.1 or newer and MySQL 8 or MariaDB 10.4 or newer. It has no Composer or npm step.

- [On your computer, with OWN DevKit](#on-your-computer-with-own-devkit)
- [On your server, with Project OWN (Open Web Node)](#on-your-server-with-project-own-open-web-node)
- [On any other server](#on-any-other-server)
- [Updating](#updating)

## On your computer, with OWN DevKit

[OWN DevKit](https://zaimzamzuri.github.io/own-devkit/) is a free, portable local web development environment for Windows.

1. Install it (PowerShell):

   ```powershell
   irm https://github.com/zaimzamzuri/own-devkit/releases/latest/download/install.ps1 | iex
   ```

   Or with Scoop: `scoop bucket add own https://github.com/zaimzamzuri/scoop-bucket` then `scoop install own/own-devkit`.

2. Add the LaunchX folder in **Projects**. OWN DevKit sees a PHP project, installs PHP and MariaDB, and serves the `public` folder at `http://FOLDER.localhost`.
3. Make a database for it, then copy `config.example.php` to `config.php` and fill in `DB_NAME`, `DB_USER` and `DB_PASS`.
4. In a terminal in the project folder:

   ```sh
   php migrate.php
   php seed.php
   php create-admin.php
   ```

   `seed.php` fills in the default settings, plans and email templates. `create-admin.php` asks for your name, email and a password and makes your admin account: no account ever ships with a known password.

5. Open `http://FOLDER.localhost` and sign in.

When the project is ready, **Publish** in OWN DevKit sends it to your Project OWN server and can make the site and its database there for you.

## On your server, with Project OWN (Open Web Node)

[Project OWN (Open Web Node)](https://zaimzamzuri.github.io/project-own/) is a free server panel you install on your own Linux server. It makes the site, the database and the HTTPS certificate, and deploys from Git.

1. Install the panel:

   ```sh
   curl -fsSL https://zaimzamzuri.github.io/project-own/install | sudo bash
   ```

2. In the panel, add a **PHP** site for your domain (PHP 8.1 or newer) with the web root set to `public`, and add a **MariaDB** database for it. HTTPS comes on by itself once the domain points at the server.
3. Turn on **Deploy from Git** for the site and point it at your repository.
4. Keep these in the site's shared folder, so every deploy keeps them:

   | Path | What it holds |
   | --- | --- |
   | `config.php` | Database details, keys, `APP_URL`, `CRON_SECRET` |
   | `public/uploads/` | Pictures uploaded from the admin: logo, favicon, app icons, products, Explore cards |
   | `backups/` | Database backups made from the admin |
   | `tmp/` | Short-lived files |
   | `config/` | The Firebase key for push notifications, if you use them |
   | `database/system_errors.sqlite` | The error log shown in the admin |

5. Copy `config.example.php` to `config.php` in the shared folder and fill in:
   - the database name, user and password from step 2;
   - `APP_URL`: your address, such as `https://app.example.com`;
   - `CRON_SECRET`: a long random string (`openssl rand -hex 32` makes one).
6. Deploy once, then in the site's folder:

   ```sh
   php migrate.php
   php seed.php
   php create-admin.php
   ```

7. Add a scheduled task in the panel that runs every hour:

   ```sh
   curl -s "https://app.example.com/run-cron?key=YOUR_CRON_SECRET"
   ```

   It ends subscriptions that ran out and emails members before theirs do, works out affiliate payouts, makes the scheduled backups, and sends webhooks again that failed.

## On any other server

- Point the site's web root at the `public` folder, never the project folder: `config.php` sits one level above `public` so nobody can download it.
- Send every request that isn't a real file to `public/index.php`. Apache reads the `.htaccess` that ships in `public`. On Nginx:

  ```nginx
  location / {
      try_files $uri $uri/ /index.php?$query_string;
  }
  ```

- Then follow steps 5 to 7 above. The in-app docs (`/docs` on your site) have full Nginx and aaPanel examples.

## Updating

1. Deploy the new version (or `git pull`).
2. Run `php migrate.php`. It only runs the migrations your database hasn't had yet.

Pictures uploaded from the admin live in `public/uploads`, never over the files that ship in `public/assets`, so an update never overwrites them and `git pull` never meets a changed file.
