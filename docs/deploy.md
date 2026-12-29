# Deploying College LMS

This guide is for the person who puts the LMS on a server and keeps it running. Work through it
from top to bottom the first time. You do not need to be a developer, but you will copy a few
commands into a terminal (or into the hosting panel).

In the examples:

- `lms.example.edu` stands for your real web address.
- `<user>` stands for your hosting account's user name.
- Text in angle brackets, such as `<a strong password>`, is something you choose or look up.
  Never write real passwords into this guide or into an email.

Contents:

1. What you need
2. Build the release (on the developer PC)
3. Shared hosting (Hostinger-style hPanel)
4. VPS (nginx + PHP-FPM)
5. First run (both)
6. Settings that matter
7. First-login checklist
8. Backups and restoring
9. Updating to a new release
10. Rolling back
11. Troubleshooting

---

## 1. What you need

**PHP 8.3 or newer**, with these extensions switched on:

ctype, curl, dom, fileinfo, filter, gd, hash, iconv, json, libxml, mbstring, openssl, pcre, pdo,
pdo_mysql, session, simplexml, tokenizer, xml, xmlreader, xmlwriter, zip, zlib.
`intl` is recommended (the app warns if it is missing, but works without it).

**`proc_open` must be allowed.** The cron job's scheduler starts each scheduled task (emails,
backup, video re-check) as a separate PHP process, and PHP does that with `proc_open`. Some hosts
switch it off in `disable_functions`; then nothing scheduled ever runs. `php artisan lms:doctor`
checks it and says so. If it is disabled, ask your host to allow `proc_open` for your account.

**PHP settings** (minimums for the web server's PHP):

| Setting | At least | Why |
| --- | --- | --- |
| `memory_limit` | 256M | certificate PDFs and image uploads |
| `upload_max_filesize` | 20M | the largest upload is a 20 MB lesson PDF |
| `post_max_size` | 24M | the upload plus the rest of the form |
| `max_execution_time` | 60 | certificate PDFs and student imports |

**Also:**

- A **MySQL 8** database, with its own user and password. The LMS is tested on MySQL 8.
  MariaDB 10.6 or newer will most likely work too, but the backup-and-restore round trip
  (section 8) has only been tested on MySQL 8, so on MariaDB do one test restore into a spare
  database before you rely on it.
- **HTTPS** for the site's address (most panels give a free Let's Encrypt certificate). The app's `public/.htaccess` sends every plain `http://` request to `https://` (Apache and LiteSpeed), so set up the certificate before the first visit.
- An **SMTP mailbox** the LMS can send from (host, port, user name, password, from-address).
- A **cron job that runs every minute** (one line, given below). This one line sends the emails,
  runs the daily backup and the other scheduled jobs.

**Not needed on the server:** Node, Composer, Redis, a queue worker or supervisor, or SSH. The
release zip already holds everything. SSH makes life easier, but section 3 shows how to manage
without it.

---

## 2. Build the release (on the developer PC)

The server never builds anything. A developer builds one zip file on their own PC and you upload
that zip.

The build PC needs: the project's git checkout, PHP 8.3, `composer` on the PATH (the command
`composer --version` must work), and Node with npm.

1. Commit every change you want in the release. The package is built from the last commit;
   files that are not committed are left out (the command warns and tells you how many).
2. In the project folder run:

   ```
   php artisan lms:package
   ```

   It exports the committed code, installs the production PHP libraries, builds the CSS and
   JavaScript, and writes `dist/college-lms-<version>.zip`. It takes a few minutes. At the end it
   prints the zip's path, its version and its size (about 67 MB, mostly the PDF fonts; about 28 MB with `--slim-fonts`, below).
3. Keep every zip you deploy. The previous one is your way back (section 10).

Useful options: `--output=<folder>` writes the zip somewhere else. Don't use `--skip-build` for a
real release: the zip would have no CSS, JavaScript or PHP libraries.

`--slim-fonts` leaves out the PDF fonts a certificate does not need (the zip drops from about
67 MB to about 28 MB; the command prints how many MB it left out). Use it **only when every
student name is written in Latin or Devanagari script** (English and Hindi, for example): the
kept fonts (DejaVu Sans/Serif and FreeSans) cover those, and a name in another script (Tamil,
Arabic, Chinese and so on) would print as blank boxes. Without the option the zip keeps every
font. If a chosen certificate font is missing from the install, the certificate falls back to the
font mPDF picks for that script instead of failing (for Latin and Devanagari that is a kept font; any other script still prints as blank boxes).

The zip holds the app itself (`artisan`, `app/`, `vendor/`, `public/build/` and so on), a `VERSION`
file, the two settings templates `.env.example` and `.env.production.example`, the `deploy/`
templates and this guide. It never contains a `.env` file, uploaded files or backups.

The command refuses to run on a server with `APP_ENV=production`; it is for the build PC only.

---

## 3. Shared hosting (Hostinger-style hPanel)

The menu names below are Hostinger's hPanel. cPanel and other panels have the same pieces under
similar names. **Menu names and folder paths are as of December 2026: check your host's help
pages**, because panels change. Hostinger's shared hosting runs the LiteSpeed web server, which
reads Apache-style `.htaccess` files, so everything below that mentions `.htaccess` applies there.

### 3.1 Set PHP

1. hPanel → **Advanced → PHP Configuration**: choose **PHP 8.3**.
2. On the **PHP options** tab set `memory_limit` 256M (or more), `upload_max_filesize` 20M,
   `post_max_size` 24M and `max_execution_time` 60 (or more). Save.
3. On the **PHP extensions** tab make sure the extensions from section 1 are ticked (most are on
   already; check `gd`, `zip`, `intl`, `fileinfo`).

### 3.2 Create the database

1. hPanel → **Databases → MySQL Databases**.
2. Create a database and a user with a strong password. hPanel puts a prefix in front of both
   names (for example `u123456789_lms`). Write down the full database name, the full user name
   and the password somewhere safe; you need them in step 3.5.
3. The database host is `127.0.0.1` (or `localhost`), port 3306.

### 3.3 Pick a layout

The web server serves one folder, the **document root**. The LMS must only expose its `public/`
folder. Decide on a layout now (it tells you where to put the app in 3.4); do its copying steps
after the zip is extracted in 3.4. Pick the first layout your host allows:

- **Layout A (best): the document root points at the app's `public/` folder.** Possible when you
  can set the document root yourself. Many panels allow this only for a subdomain
  (`lms.example.edu`) or an addon domain; Hostinger, for example, may let you choose the folder
  for a subdomain but not for the account's main domain. Put the app in its own folder, for
  example `/home/<user>/college-lms`, and set the domain's document root to
  `/home/<user>/college-lms/public`. Nothing else to copy.
- **Layout B: the document root is fixed to `public_html`; the app sits beside it.**
  1. Put the app in a folder called `college-lms` **in the same folder that holds `public_html`**.
     On Hostinger that is often `/home/<user>/domains/lms.example.edu/` (check the path File
     Manager shows you), so the app ends up in
     `/home/<user>/domains/lms.example.edu/college-lms`.
  2. Copy everything inside the app's `public/` folder into `public_html`: `index.php`,
     `.htaccess`, `build/`, `fonts/`, `favicon.ico` and `robots.txt`. (In File Manager, switch on
     "show hidden files" so you can see `.htaccess`.)
  3. Replace `public_html/index.php` with `deploy/shared-hosting/public_html-index.php` from the
     app (copy it and rename it to `index.php`). If your app folder is not called `college-lms`,
     or is not next to `public_html`, edit the one `$appBase = ...` line at the top of that file.
  4. In `.env` set `BACKUP_WEB_ROOT` to the full path of `public_html` (for example
     `/home/<user>/domains/lms.example.edu/public_html`). The backup then refuses any backup
     folder inside it. Whatever you do, keep `BACKUP_PATH` outside `public_html` (the default,
     `storage/app/backups` inside the app folder, already is).
  5. Remember: **after every update, copy `public/build/` into `public_html` again** (the file
     names change with each release).

  **Installing in a subfolder** (the LMS at `https://example.edu/lms` while another site uses
  the domain's root): use layout B, but with the subfolder as the web folder. Create
  `public_html/lms`, copy everything inside the app's `public/` folder into it (steps 2 and 3
  above, into `public_html/lms` instead of `public_html`), and in its `index.php` set the
  `$appBase = ...` line to the app folder, which stays **outside** `public_html` (for example
  `$appBase = '/home/<user>/domains/example.edu/college-lms';`). Set `APP_URL` to
  `https://example.edu/lms` and `BACKUP_WEB_ROOT` to the `public_html` path.
- **Layout C (last resort): the whole app inside `public_html`, at the domain's root only.** Only
  if neither A nor B is possible. **Layout C does not work in a subfolder** (the app cannot work
  out its own address there and every page answers 404); for a subfolder use layout B as just
  described.
  1. Put the app directly into `public_html` (so `artisan` is in `public_html` itself).
  2. Copy `deploy/shared-hosting/root.htaccess` to `public_html` (next to `artisan`) and rename
     it to `.htaccess`.
  3. Set `APP_URL` to the domain's address without `/public`, for example
     `https://lms.example.edu`.
  4. Set `BACKUP_PATH` in `.env` to a folder outside `public_html`, for example
     `/home/<user>/lms-backups`, and `BACKUP_WEB_ROOT` to the `public_html` path (see section 8).
  5. After the first run (section 5), open these addresses in a browser. **Each one must show an
     error (403 Forbidden or 404 Not Found), never download a file or list a folder:**
     `https://lms.example.edu/.env`, `https://lms.example.edu/composer.json`,
     `https://lms.example.edu/storage/` and `https://lms.example.edu/storage/app/backups/`.
     If any of them downloads or lists files, take the site offline and ask your host to enable
     `.htaccess` rules (mod_rewrite) before going live.

`deploy/shared-hosting/README.md` has the same three layouts in short form. Where the two differ,
follow this guide.

### 3.4 Upload and extract

1. hPanel → **Files → File Manager**. Go to the folder the app should live in (from 3.3) and
   create the `college-lms` folder if needed.
2. Upload `college-lms-<version>.zip` into that folder, right-click it and choose **Extract**.
   The zip has no top folder, so `artisan`, `app/`, `vendor/` and the rest land directly in the
   folder you are in.
3. Delete the uploaded zip from the server afterwards (keep your own copy on the PC).
4. The folders `storage/` and `bootstrap/cache/` must be writable. File Manager's default
   permissions (folders 755, owned by your user) are normally enough on hosts where PHP runs as
   your own user (most shared hosts, Hostinger included, work that way; your host's help pages
   say). If `php artisan lms:doctor` later says "not writable", set those folders to 775.

### 3.5 Create the `.env` file

The `.env` file holds the site's settings and passwords. It is never in the zip and never shared.

1. In the app folder, copy `.env.production.example` and name the copy `.env`.
2. Open `.env` in File Manager's editor and fill in at least:
   - `APP_NAME`: the college or portal name, in quotes.
   - `APP_URL`: the public https address, for example `https://lms.example.edu` (see section 6).
   - `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`: from step 3.2.
   - `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS` (and
     `MAIL_SCHEME`): from your mail provider (Hostinger mail: host `smtp.hostinger.com`, port 465
     with `MAIL_SCHEME=smtps`, or port 587 with `MAIL_SCHEME` blank).
   - Layout B or C: `BACKUP_WEB_ROOT` (and for C also `BACKUP_PATH`), as described in 3.3.
   - `APP_KEY`: with SSH, leave it blank: the first run fills it in (section 5). **Without SSH**,
     make the key on the build PC instead: in the project folder there run
     `php artisan key:generate --show`, and paste the line it prints (it starts with `base64:`)
     after `APP_KEY=`. Do this once; never change the key of a running site.
3. Every line in the file has a comment that explains it. Leave the other values as they are
   unless section 6 says otherwise.

### 3.6 Running commands

The app is managed with short commands that start with `php artisan`. There are two ways to run
them on shared hosting.

**With SSH (preferred).** hPanel → **Advanced → SSH Access**: switch it on and note the login
command. Connect, then go to the app folder:

```
cd /home/<user>/domains/lms.example.edu/college-lms
php -v
```

`php -v` must say 8.3 or newer. If it shows an older version, use the full path of PHP 8.3
instead of `php` in every command. On hosts that use CloudLinux (many do) that is usually
`/opt/alt/php83/usr/bin/php`, for example `/opt/alt/php83/usr/bin/php artisan lms:doctor`, but
this is only a common convention: your host's cron or SSH help page gives the exact path.

**Without SSH: a cron job that runs once.** Panels let you schedule a command, and you can use
that to run a single command one time:

1. hPanel → **Advanced → Cron Jobs** → create a **custom** job for **one specific minute and
   hour**, a few minutes from now (for example minute `40`, hour `14`, every day). **Never use
   "every minute" for a one-off command**: it would run again and again.
2. As the command, give the full path of `artisan`, for example:

   ```
   php /home/<user>/domains/lms.example.edu/college-lms/artisan migrate --force
   ```

3. Wait until that time has passed, check that it worked, then **delete the cron job**, so it
   doesn't run again the next day.

Do the same for each command in section 5, one at a time and in order. To see a command's
output, add `>> /home/<user>/lms-command.log 2>&1` to the end of the command and read that file in
File Manager (delete the file afterwards). This works for `migrate --force`, `optimize`,
`lms:create-admin`, `lms:backup`, `down` and `up`. Two exceptions:

- **`key:generate`:** don't run it on the server at all without SSH. Make the key on the build PC
  with `php artisan key:generate --show` and paste it into `.env` (step 3.5).
- **`lms:restore`:** never through a cron job. A restore replaces the whole database; it needs
  SSH, or phpMyAdmin's Import (section 8).

### 3.7 The cron job (every minute, always on)

hPanel → **Advanced → Cron Jobs** → custom job, every minute (`* * * * *`):

```
* * * * * php /home/<user>/domains/lms.example.edu/college-lms/artisan schedule:run >> /dev/null 2>&1
```

Use the full path to your app's `artisan`. If plain `php` is not PHP 8.3 on your host, use the
full PHP path instead, for example `/usr/bin/php` or, on CloudLinux hosts,
`/opt/alt/php83/usr/bin/php` (check your host's cron help page for the right one):

```
* * * * * /opt/alt/php83/usr/bin/php /home/<user>/domains/lms.example.edu/college-lms/artisan schedule:run >> /dev/null 2>&1
```

(hPanel's form usually asks for the command only; the `* * * * *` part is the "every minute"
choice.) This is the only cron job the LMS needs, and it must stay on as long as the site runs.

Now go to section 5.

---

## 4. VPS (nginx + PHP-FPM)

These steps are for a fresh Ubuntu 24.04 server (it ships PHP 8.3). Run them as a user with
`sudo`.

### 4.1 Packages

```
sudo apt update
sudo apt install nginx mysql-server unzip certbot php8.3-fpm php8.3-cli php8.3-mysql php8.3-mbstring php8.3-xml php8.3-curl php8.3-gd php8.3-zip php8.3-intl
```

(The other extensions in section 1 are part of `php8.3-common`, which comes with these.)

### 4.2 Database

```
sudo mysql
```

then, inside MySQL (choose your own password):

```
CREATE DATABASE college_lms CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'college_lms'@'localhost' IDENTIFIED BY '<a strong password>';
GRANT ALL PRIVILEGES ON college_lms.* TO 'college_lms'@'localhost';
EXIT;
```

### 4.3 App folder

1. Copy the zip to the server (for example with `scp`) and extract it:

   ```
   sudo mkdir -p /var/www/college-lms
   sudo unzip college-lms-<version>.zip -d /var/www/college-lms
   ```

2. Create `.env` from `.env.production.example` and fill it in exactly as in step 3.5:

   ```
   sudo cp /var/www/college-lms/.env.production.example /var/www/college-lms/.env
   sudo nano /var/www/college-lms/.env
   ```

3. Give the folder to the web server's user, `www-data`, and keep `.env` private:

   ```
   sudo chown -R www-data:www-data /var/www/college-lms
   sudo chmod 640 /var/www/college-lms/.env
   ```

From now on run every `php artisan` command **as `www-data`, from the app folder**, so the files it
creates stay writable for the web server:

```
cd /var/www/college-lms
sudo -u www-data php artisan lms:doctor
```

### 4.4 PHP settings

Edit `/etc/php/8.3/fpm/php.ini` and set:

```
memory_limit = 256M
upload_max_filesize = 20M
post_max_size = 24M
max_execution_time = 60
opcache.enable = 1
```

(OPcache is usually on already; it makes PHP much faster.) Then restart PHP:

```
sudo systemctl restart php8.3-fpm
```

### 4.5 nginx and HTTPS

The template is `deploy/nginx/college-lms.conf.example`. It sends plain http to https, serves
only the `public/` folder, refuses dotfiles such as `.env`, allows 24 MB uploads and caches the
CSS/JavaScript for a year.

1. Copy it and replace the placeholders (`lms.example.edu`, `/var/www/college-lms`, and the
   PHP-FPM socket `php8.3-fpm.sock` if yours differs):

   ```
   sudo cp /var/www/college-lms/deploy/nginx/college-lms.conf.example /etc/nginx/sites-available/college-lms.conf
   sudo nano /etc/nginx/sites-available/college-lms.conf
   sudo ln -s /etc/nginx/sites-available/college-lms.conf /etc/nginx/sites-enabled/
   ```

2. The https part needs a certificate that doesn't exist yet. For the very first start, put a `#`
   in front of every line of the second `server { ... }` block (the one with `listen 443`), then:

   ```
   sudo nginx -t && sudo systemctl reload nginx
   sudo certbot certonly --webroot -w /var/www/college-lms/public -d lms.example.edu
   ```

   (The domain's DNS must already point at this server.)
3. Remove the `#` marks again, then `sudo nginx -t && sudo systemctl reload nginx`. Certbot renews
   the certificate by itself through the same folder.
4. If the firewall is on: `sudo ufw allow 'Nginx Full'` (and keep `OpenSSH` allowed).

### 4.6 The cron job

Add the one cron line to the **web user's** crontab:

```
sudo crontab -u www-data -e
```

and add this line at the end:

```
* * * * * php /var/www/college-lms/artisan schedule:run >> /dev/null 2>&1
```

A separate queue worker (supervisor running `queue:work`) is **not needed**: the scheduler
already sends waiting emails every minute. You may add one later for faster email, but it is
optional.

Now go to section 5, running each command as `sudo -u www-data php artisan ...` from
`/var/www/college-lms`.

---

## 5. First run (both)

Run these in order, from the app folder (on shared hosting through SSH or cron jobs that run
once, see 3.6; on a VPS as `www-data`, see 4.3). In a run-once cron job write the full path of
`artisan` instead of `php artisan`, for example
`php /home/<user>/domains/lms.example.edu/college-lms/artisan migrate --force`.

1. Create the app's secret key (it is written into `.env`; never share it, and never change it on
   a running site, or everyone is signed out and saved data that is encrypted can't be read):

   ```
   php artisan key:generate --force
   ```

   **Without SSH, skip this step:** you already pasted a key made on the build PC into `.env`
   (step 3.5). Never put `key:generate` in a cron job: if it ran a second time it would replace
   the key of the running site.

2. Create the database tables:

   ```
   php artisan migrate --force
   ```

   (A live site never gets sample data: `db:seed` refuses to run in production, and wiping
   commands such as `migrate:fresh` and `db:wipe` are blocked there.)
3. Create the first super admin. With SSH, run it and answer the questions (the password is asked
   twice and not shown while you type):

   ```
   php artisan lms:create-admin
   ```

   The password needs at least 12 characters, with upper and lower case letters and a digit, and
   must not contain the email's name part.

   Without SSH (one-off cron job), every answer must be on the command line:

   ```
   php artisan lms:create-admin --name="<full name>" --email="<email>" --password="<a temporary password>" --no-interaction
   ```

   The cron job's command (and its log) then holds that password, so delete the cron job and the
   log as soon as it has run, and change the password after the first sign-in (Profile → Update
   password).

   If the email already belongs to a staff account, add `--promote` to make that account the super
   admin instead (`php artisan lms:create-admin --promote`). Student accounts are never promoted;
   use a different email.
4. Cache the settings, routes and pages for speed:

   ```
   php artisan optimize
   ```

5. Check the server:

   ```
   php artisan lms:doctor
   ```

   It lists about 20 checks (PHP, extensions, PHP limits, folders, `.env`, database, email,
   cron, backups, outbound HTTPS) with OK / INFO / WARN / FAIL, and a "Fix:" line under each warning or failure. The last line
   is "All checks passed." or a count such as "1 problem, 2 warnings". Fix every FAIL and run it
   again until it says "0 problems" (or "All checks passed."). Notes:
   - The `scheduler` line ("Scheduler (cron)" on the System health card) fails until the cron job from 3.7 / 4.6 has run at least once.
     Set up the cron job, wait two minutes, then run `php artisan lms:doctor` again.
   - The `backup` line warns until the first backup exists. Run `php artisan lms:backup` once now to
     make sure backups work (section 8).
   - `php artisan lms:doctor --strict` also counts warnings as problems; `--json` prints the
     result for scripts.
6. Open `https://lms.example.edu/login` and sign in with the super admin.

---

## 6. Settings that matter

All of these live in `.env`. **After every change to `.env`, run `php artisan optimize`**, or the
site keeps using the old values.

- **`APP_URL`**: the public https address exactly as people type it, including any subfolder,
  with no trailing slash and never ending in `/public`. Examples: `https://lms.example.edu`,
  `https://example.edu/lms`. Emails, sign-in links, logos in emails and the QR codes on
  certificates are all built from it. Set it correctly **before you issue any certificates**:
  changing it later does not rewrite the QR codes inside PDFs already issued. With an https
  address the app also makes every link https and marks the sign-in cookie as https-only.
- **`TRUSTED_PROXIES`**: leave it **blank** when visitors reach your server directly (normal
  shared hosting, a plain VPS). Set it only when the site sits behind Cloudflare, a load balancer
  or another proxy: give the proxy addresses as a comma list, or `*` if their addresses change
  (Cloudflare). Never use `*` when PHP can be reached directly: anyone could then fake their IP
  address and slip past the sign-in and certificate-check rate limits. If a proxy handles HTTPS
  for you and passes plain http on to the server, you must set `TRUSTED_PROXIES`, otherwise the
  browser security header HSTS is not sent (cookies and links are still https, because they come
  from `APP_URL`).
- **Mail (`MAIL_...`)**: SMTP details from your mail provider. After changing them run
  `php artisan optimize`, then in the LMS go to **Settings → Email → Send test email**.
- **`SESSION_SECURE_COOKIE=true`**: keep it with an https `APP_URL`. It is why the site must be
  opened over https.
- **Timezones**: `SCHEDULE_TIMEZONE` (when the daily backup, the video re-check and the Monday
  summary run) and `CERTIFICATE_TIMEZONE` (the date printed on certificates). Both default to
  `Asia/Kolkata`.
- **`APP_DEBUG=false`** and **`APP_ENV=production`** on the live site, always.
- **Backups**: `BACKUP_PATH` (blank = `storage/app/backups` inside the app), `BACKUP_KEEP`
  (default 7) and, for layouts B and C, `BACKUP_WEB_ROOT` (the full path of `public_html`; the
  backup then refuses any folder inside it). See section 8.
- **`YOUTUBE_API_KEY`** (optional): lets the LMS read video titles and lengths and spot videos
  that became private. Leave it blank to skip.
- **`CSP_MODE`**: the browser Content-Security-Policy. Default (and in `.env.production.example`)
  `enforce`: the browser blocks anything the policy does not allow. If a page misbehaves after an
  update, set `CSP_MODE=report` (the browser then only logs what it would have blocked, in its
  developer console, and nothing breaks), run `php artisan optimize`, use the site for a day, and
  tell the developer which page and which console message. Set it back to `enforce` afterwards.
  `off` removes the header entirely and is only for diagnosing. The policy allows scripts and
  styles from the site itself plus YouTube (lesson videos) and the bunny.net fonts; images from the
  site, inline `data:`/`blob:` images and YouTube thumbnails only, so **a picture linked from another website inside lesson notes
  is not shown** (upload nothing external; notes may contain headings, lists, bold and links).
- **`HSTS_MAX_AGE`**: leave as it is. A blank value also means one year (31536000 seconds), so
  blanking it does not switch HSTS off.

**Security headers (nothing to set).** The app adds browser security headers (`nosniff`,
`X-Frame-Options`, `Referrer-Policy`, `Permissions-Policy`, and HSTS over https) to every page
it answers, including the "Down for maintenance" page and the "file too large" (413) answer.
Two kinds of response don't pass through the app and so don't carry them: files the web server
sends straight from disk (the CSS and JavaScript in `build/`, fonts, `favicon.ico`,
`robots.txt`), and the maintenance page that `php artisan down --render=...` saves in advance.
That is normal and harmless; add the headers in the web server's own settings only if a security
scan insists. The `.htaccess` files' rule that removes a trailing slash (`/login/` to `/login`)
also refuses addresses that start with two slashes or a backslash, so it can't be used to send
visitors to another site.

---

## 7. First-login checklist

Do these once, signed in as the super admin, before anyone else uses the site:

1. **Appearance**: set the college name and logo (and colours if you like), look at the preview,
   then press **Publish**. Nothing changes for users until you publish.
2. **Settings**:
   - Student self sign-up is **off** on a new install. Leave it off until you want students to
     register themselves; first fill in **Allowed email domains** (one per line, for example
     `example.edu`), then switch it on.
   - **Email → Send test email**: check that the email arrives.
   - **System health** (at the bottom, super admins only) shows the same checks as
     `php artisan lms:doctor`, but as seen by the **web server's** PHP. Its limits (memory, upload
     size, time limit) can differ from the command line's, so make sure this card has no failures
     too.
3. Run `php artisan lms:doctor` once more: it must report 0 problems (any warnings are explained
   in its output).
4. Create the departments and staff accounts.
5. Create a small test course with a YouTube lesson and a quiz. In a normal browser (Chrome or
   Edge, and a phone), check that **the video plays and full screen works**. Also open
   **Appearance** again and check that **the preview panels show** the pages. (These two are
   still owed a check in a real browser before go-live; don't skip them.)
6. **Certificate check before go-live:** issue test certificates for a Hindi name (for example
   आशा वर्मा) and for a very long name, download both PDFs and look at them: the name must be
   whole and readable. Then open the QR code link on one of them and check that it goes to
   `https://lms.example.edu/verify/...` (your real address, not `localhost`).
7. Start with a pilot: one department for the first weeks, then the rest.

---

## 8. Backups and restoring

### What runs by itself

Every night at **01:30** (in `SCHEDULE_TIMEZONE`) the cron job runs `php artisan lms:backup`. It
writes two files into the backup folder:

- `lms-backup-<date>-<time>-db.sql.gz`: the whole database (the date and time in the name are UTC).
  Login sessions and cache rows are left out; they aren't needed.
- `lms-backup-<date>-<time>-files.zip`: every uploaded file (certificates, branding, lesson notes,
  certificate template images under `private/`; course covers and department logos under
  `public/`).

Only the newest 7 of each are kept (`BACKUP_KEEP`); older ones are deleted after each run.

The backup folder is `storage/app/backups` inside the app, or the folder in `BACKUP_PATH`. The
backup refuses a folder inside `storage/app/private` or `storage/app/public`, a folder that
contains them (such as `storage/` itself), or a folder inside `public/`, so backups can never be
downloaded from the website or zipped into themselves. When `BACKUP_WEB_ROOT` is set (layouts B
and C), it also refuses any folder inside that web folder. With layout C, set `BACKUP_PATH` to a
folder outside `public_html` (3.3); with any layout, never put backups inside `public_html`.

You can also run it by hand, for example before an update:

```
php artisan lms:backup
php artisan lms:backup --db-only
php artisan lms:backup --files-only
php artisan lms:backup --path=/home/<user>/lms-backups --keep=14
```

`php artisan lms:doctor` and the System health card warn when the newest database backup is more
than 26 hours old.

### Copy backups off the server

**A backup on the same server is lost with the server.** At least once a week, copy the newest
pair of files somewhere else:

- Shared hosting: File Manager → the backup folder → select the newest `...-db.sql.gz` and
  `...-files.zip` → Download. Keep them on a college PC or drive that is itself backed up.
- VPS: from another machine, for example
  `rsync -av <user>@lms.example.edu:/var/www/college-lms/storage/app/backups/ ./lms-backups/`
  (or `scp`). The backup folder belongs to `www-data` and only its owner and group may read it
  (0750), so your own login can't read it as it is. Either add your login to the `www-data` group
  once (`sudo usermod -aG www-data <user>`, then log out and in again), or run rsync on the server
  side with sudo: add `--rsync-path="sudo rsync"` to the command (your login then needs sudo
  without a password for rsync).

Treat backup files like the database itself: they contain every user's details.

### Restoring

Put the site into maintenance mode first, so nobody changes data during the restore:

```
php artisan down --render="errors::503" --retry=60
```

**Database, with a shell:**

```
php artisan lms:restore lms-backup-<date>-<time>-db.sql.gz --force
```

You can give just the file name (it looks in the backup folder) or a full path. It replaces every
table in the backup, so it always needs `--force`, and on the live site it also asks you to
confirm. Tables that are in the database but **not** in the backup are left alone; add
`--drop-others` to delete them too, so the database ends up exactly as in the backup (you need
this when rolling back a release, section 10). Tip: if today's data might still be needed, first
run `php artisan lms:backup --db-only`.

Never run `lms:restore` through a cron job (3.6): without SSH, use phpMyAdmin as below.

**Database, without a shell:** hPanel → **Databases → phpMyAdmin** → open the LMS database →
**Import** → choose the `...-db.sql.gz` file → **Go**. If the file is larger than phpMyAdmin's
upload limit, ask your host to import it. Like `lms:restore` without `--drop-others`, an import
leaves extra tables alone (see section 10 for when that matters). On a VPS you can also use:

```
gunzip -c lms-backup-<date>-<time>-db.sql.gz | mysql -u college_lms -p college_lms
```

(it asks for the database password).

**Uploaded files:** extract `...-files.zip` (File Manager can extract zips). Copy what is inside
its `private/` folder into the app's `storage/app/private/`, and what is inside its `public/`
folder into `storage/app/public/`.

**Afterwards:**

```
php artisan migrate --force
php artisan optimize:clear
php artisan optimize
php artisan up
php artisan lms:doctor
```

(`migrate` matters when the backup came from an older release.)

---

## 9. Updating to a new release

Build the new zip (section 2) and keep the previous zip. Then, on the server, from the app folder:

1. Put the site into maintenance mode (visitors see a branded "Down for maintenance" page):

   ```
   php artisan down --render="errors::503" --retry=60
   ```

2. Take a backup, and download it (section 8):

   ```
   php artisan lms:backup
   ```

3. Put the new code in place. Extracting the zip straight over the old files leaves behind every
   file the new release deleted, and old leftover code can cause odd errors. So:

   **Best: a fresh folder, then swap.** Extract the new zip into a new, empty folder next to the
   app (for example `college-lms-new`). Move the old app's `.env` file and its whole `storage/`
   folder into the new folder (replacing the new, empty `storage/`). Rename the old folder to
   `college-lms-old` and the new one to `college-lms`. Keep `college-lms-old` until the new
   release has run well for a few days, then delete it. On a VPS, for example:

   ```
   sudo unzip college-lms-<version>.zip -d /var/www/college-lms-new
   sudo rm -rf /var/www/college-lms-new/storage
   sudo mv /var/www/college-lms/.env /var/www/college-lms/storage /var/www/college-lms-new/
   sudo mv /var/www/college-lms /var/www/college-lms-old
   sudo mv /var/www/college-lms-new /var/www/college-lms
   sudo chown -R www-data:www-data /var/www/college-lms
   ```

   (If your `BACKUP_PATH` is blank, the backups live in `storage/app/backups` and move with
   `storage/`.)

   **Layout C** can't use this (a new folder inside `public_html` would be open to the web, and
   `public_html` itself can't be renamed): use the next way.

   **At least:** if you must extract over the old folder, first delete everything in the app
   folder **except `.env` and `storage/`**, then extract the zip there (File Manager: Extract;
   VPS: `sudo unzip -o ...` then `sudo chown -R www-data:www-data /var/www/college-lms`). Never
   delete `.env` or `storage/`: they hold the site's settings, uploaded files and backups, and the
   zip contains neither.

   **Layout B:** copy everything inside the new `public/` folder into `public_html` again
   (including `build/` and `.htaccess`), but **do not overwrite `public_html/index.php`**, which
   holds your `$appBase` line. Then delete the old files in `public_html/build/` that the new
   release no longer uses (or empty `public_html/build/` before copying).
4. Update the database tables:

   ```
   php artisan migrate --force
   ```

   The Phase 8 release (lesson quizzes, question upload, new home page) adds two migrations. They
   run with this same command and need no other step. `lms:doctor` also gains an `outbound_https`
   line; if it warns or fails, see section 11.

   **Once, when updating to the Phase 7 release** (the one that introduces the Content-Security-Policy),
   also shrink the department logos uploaded earlier. New uploads are already resized (PNG, at most
   600 px on the long side); this converts the old ones and is safe to repeat:

   ```
   php artisan lms:reencode-logos
   ```

   Add `--dry-run` first to see what it would change. A logo whose file is missing or unreadable is
   reported and left as it was.

5. Refresh the caches:

   ```
   php artisan optimize:clear
   php artisan optimize
   ```

6. Open the site again:

   ```
   php artisan up
   ```

7. Check:

   ```
   php artisan lms:doctor
   ```

   The `release` line shows the new version. The scheduler pauses while the site is in
   maintenance mode (by design: no emails or backups run against a half-updated site), so right
   after `up` the `scheduler` line may say it last ran some minutes ago (and fail if that was
   more than 5 minutes). That is expected: wait two minutes and run it again.

---

## 10. Rolling back

If the new release misbehaves:

1. `php artisan down --render="errors::503" --retry=60`
2. Put the **previous** release back. If you kept `college-lms-old` (step 9.3), move `.env` and
   `storage/` back into it and swap the folder names again. Otherwise put the previous zip in place
   the same way as in step 9.3. For layout B copy its `public/` files into `public_html` again
   (not `index.php`).
3. If the new release changed the database (step 9.4 printed migrations it ran), restore the
   database backup you took in step 9.2 (section 8, "Restoring"), **with `--drop-others`**:

   ```
   php artisan lms:restore lms-backup-<date>-<time>-db.sql.gz --force --drop-others
   ```

   Why: a plain restore puts back every table that is in the backup, but tables the new release
   **created** are not in the backup and would stay. The old release doesn't expect them, and the
   next update would trip over them. `--drop-others` deletes every table that is not in the
   backup.

   **Without SSH:** import the backup in phpMyAdmin (section 8), then delete the new release's
   extra tables by hand. To find them, compare the table list in phpMyAdmin's left column with
   the tables in the backup (open the unzipped `.sql` file in a text editor and search for
   `CREATE TABLE`; or ask the developer which tables the new release's migrations added, the files
   under `database/migrations/` that are in the new zip but not in the old one). Tick each table
   that is not in the backup → **Drop**. If unsure, ask the developer before dropping anything.

   Don't use `migrate:rollback` unless a developer tells you to: it can drop data entered since
   the update.
4. `php artisan optimize:clear`, then `php artisan optimize`
5. `php artisan up`, then `php artisan lms:doctor`

---

## 11. Troubleshooting

First run `php artisan lms:doctor`: its "Fix:" lines solve most problems. Errors are written to
`storage/logs/` (one file per day).

| Problem | What to check |
| --- | --- |
| Changed `.env` but nothing happened | The settings are cached. Run `php artisan optimize`. |
| Emails are not sent | Is the cron job running? `php artisan lms:doctor` → the `scheduler` and `queue` lines. Try **Settings → Email → Send test email** to see the mail server's error. Check the `MAIL_...` values, then `php artisan optimize`. Emails that failed five times: list them with `php artisan queue:failed`, resend with `php artisan queue:retry all` (or the "Retry failed emails" button in Settings → Email). |
| Scheduler "never ran" or "last ran ... ago" | The cron line from 3.7 / 4.6: right path to `artisan`, PHP 8.3 (use the full PHP path), every minute. On a VPS it must be in `www-data`'s crontab. The host must allow `proc_open` (section 1; `lms:doctor` checks it). While the site is in maintenance mode the scheduler pauses; that is expected. If it says "check the server clock", the last run is stamped in the future: ask the host to fix the server time. |
| Every page answers 404 with the app in a subfolder of `public_html` | Layout C doesn't work in a subfolder. Use layout B into the subfolder instead (3.3). |
| "Page expired" (419) right after signing in | The site was opened over http, or a proxy hides https. Open it with `https://`; check that `APP_URL` is https; behind Cloudflare or a load balancer set `TRUSTED_PROXIES` (section 6), then `php artisan optimize`. Clear the browser's cookies for the site and try again. |
| Pages show without styles (plain text, no colours) | `public/build/` is missing: layout B needs `public/build/` copied into `public_html` after every update; a zip built with `--skip-build` has no styles (rebuild without it). Also check `APP_URL` includes the subfolder, if any. |
| Links in emails or QR codes point at `localhost` or the wrong address | Set `APP_URL` (section 6), then `php artisan optimize`. Certificates already issued keep their old QR code. |
| Uploads of large PDFs fail | `upload_max_filesize` 20M and `post_max_size` 24M in the web server's PHP (check Settings → System health); on nginx also `client_max_body_size 24M` (in the template). |
| Certificate download fails or is very slow | `memory_limit` at least 256M and `max_execution_time` at least 60 for the web server's PHP. |
| Course covers or department logos missing after a move or restore | Copy the files back (section 8, "Uploaded files"). They are served by the app; `storage:link` is not needed. |
| "Server error" page | Look at the newest file in `storage/logs/`. Run `php artisan lms:doctor` (folders not writable, database settings, missing `APP_KEY`). Never switch `APP_DEBUG` on for the live site. |
| `.env` or `storage/` can be opened in a browser | Layout C without its `.htaccess`, or the host ignores `.htaccess`. Take the site down and fix it first (3.3, layout C). |
| `lms:backup` refuses the backup folder | Choose a folder outside `storage/app/private`, `storage/app/public`, `public/` and (when `BACKUP_WEB_ROOT` is set) `public_html`, and not one that contains them (section 8). |
| `migrate:fresh`, `db:wipe` or `db:seed` refused | By design: they would wipe the live database or add sample accounts. To try things, use a separate test copy. |
| Adding a YouTube link fails, or the `outbound_https` line warns or fails | If it says PHP cannot check website certificates (cURL error 60), set `curl.cainfo` and `openssl.cafile` in `php.ini` to a CA bundle (`cacert.pem`, from https://curl.se/docs/caextract.html) and restart PHP. Check the web server's PHP too (Settings → System health). Otherwise the server cannot connect to `www.youtube.com`: ask your host to allow outbound HTTPS (port 443) from the server. The System health card keeps this answer for 10 minutes; `php artisan lms:doctor` always checks again. |
| Video in a lesson doesn't play | The video must be Public or Unlisted on YouTube. The nightly re-check marks private or deleted videos "Video unavailable" on the course's edit page and emails the department. |

## 12. Capacity

Measured on a developer PC (Windows, `php artisan serve`, no OPcache, local MariaDB, 200 fixture students). `artisan serve` handles one request at a time, so read these as the **cost of one request**, not as throughput. A real host (PHP-FPM with OPcache and `php artisan optimize`) is considerably faster.

| Request | Alone (1 student) | 10 students at once, p50 / p95 | 40 students at once, p50 / p95 |
|---|---|---|---|
| Heartbeat (`POST` lesson progress) | 0.37 s | 0.39 s / 0.60 s | 0.84 s / 2.6 s |
| Quiz submit with certificate | 0.34 s | 2.2 s / 3.8 s | 14 s / 21 s |
| Quiz start / autosave | 0.20 s each | 2.2 s / 2.3 s | 8.5 s / 9.9 s |

With 10 and 40 at once the later requests wait in the single-process queue, so the large figures are queueing, not slow code. No request failed in any run.

- **Watching:** each student sends one heartbeat every 15 s and a heartbeat takes 11 database queries (the budget test allows 13). At 0.37 s each, one single-process server keeps up with about 40 students watching at once. A normal PHP-FPM host with several workers handles several times that; measure it (below).
- **Certificates:** one passing submit needs about 17 MB of extra memory and 0.4 s once warm. The first PDF a host ever makes takes about 2 s longer (mPDF builds its font cache in `storage/app/mpdf`). Keep `memory_limit` at 128 MB or more.
- **Re-running on your host before the pilot:** on a staging copy of the real host, with its own empty database whose name ends in `_load` (never the live database), set `APP_ENV=staging`, `DB_DATABASE=<name>_load` and `MAIL_MAILER=log` in that copy's `.env` (the fixture refuses in production, in any other database, and with a real mailer, because passing submits would email every fixture student), then run `php artisan lms:load-fixture create --students=200`, then, from any PC, run the load test from a copy of the source code (a git checkout: `tools/` is not in the release zip) after copying `storage/app/loadtest.json` over from the staging copy (the fixture command writes it there); `--base` is the staging URL:
  `php tools/loadtest/run.php --base=https://staging.example.edu --fixture=storage/app/loadtest.json --scenario=heartbeat --concurrency=40 --minutes=2` and the same with `--scenario=submit` (each fixture student can pass once, so use `--offset` for further runs). Finish with `php artisan lms:load-fixture remove`. The command refuses to run in production or in any other database.
