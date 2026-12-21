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

**PHP settings** (minimums for the web server's PHP):

| Setting | At least | Why |
| --- | --- | --- |
| `memory_limit` | 256M | certificate PDFs and image uploads |
| `upload_max_filesize` | 20M | the largest upload is a 20 MB lesson PDF |
| `post_max_size` | 24M | the upload plus the rest of the form |
| `max_execution_time` | 60 | certificate PDFs and student imports |

**Also:**

- A **MySQL 8** database (or MariaDB 10.6 or newer), with its own user and password.
- **HTTPS** for the site's address (most panels give a free Let's Encrypt certificate).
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
   prints the zip's path, its version and its size (around 60 MB, mostly the PDF fonts).
3. Keep every zip you deploy. The previous one is your way back (section 10).

Useful options: `--output=<folder>` writes the zip somewhere else. Don't use `--skip-build` for a
real release: the zip would have no CSS, JavaScript or PHP libraries.

The zip holds the app itself (`artisan`, `app/`, `vendor/`, `public/build/` and so on), a `VERSION`
file, the two settings templates `.env.example` and `.env.production.example`, the `deploy/`
templates and this guide. It never contains a `.env` file, uploaded files or backups.

The command refuses to run on a server with `APP_ENV=production`; it is for the build PC only.

---

## 3. Shared hosting (Hostinger-style hPanel)

The menu names below are Hostinger's hPanel. cPanel and other panels have the same pieces under
similar names.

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
  can set the document root yourself, for example for a subdomain (`lms.example.edu`) or an
  addon domain. Put the app in its own folder, for example `/home/<user>/college-lms`, and set the
  domain's document root to `/home/<user>/college-lms/public`. Nothing else to copy.
- **Layout B: the document root is fixed to `public_html`; the app sits beside it.**
  1. Put the app in a folder called `college-lms` **in the same folder that holds `public_html`**.
     On Hostinger that is often `/home/<user>/domains/lms.example.edu/`, so the app ends up in
     `/home/<user>/domains/lms.example.edu/college-lms`.
  2. Copy everything inside the app's `public/` folder into `public_html`: `index.php`,
     `.htaccess`, `build/`, `fonts/`, `favicon.ico` and `robots.txt`. (In File Manager, switch on
     "show hidden files" so you can see `.htaccess`.)
  3. Replace `public_html/index.php` with `deploy/shared-hosting/public_html-index.php` from the
     app (copy it and rename it to `index.php`). If your app folder is not called `college-lms`,
     or is not next to `public_html`, edit the one `$appBase = ...` line at the top of that file.
  4. Remember: **after every update, copy `public/build/` into `public_html` again** (the file
     names change with each release).
- **Layout C (last resort): the whole app inside `public_html`.** Only if neither A nor B is
  possible.
  1. Put the app into `public_html` (or a subfolder of it, such as `public_html/lms`).
  2. Copy `deploy/shared-hosting/root.htaccess` to the app folder (next to `artisan`) and rename
     it to `.htaccess`. If the app is in a subfolder, open it and change the commented
     `# RewriteBase /lms/` line to `RewriteBase /lms/` (with your folder name).
  3. Set `APP_URL` to the public address with the subfolder and without `/public`, for example
     `https://example.edu/lms`.
  4. Set `BACKUP_PATH` in `.env` to a folder outside `public_html`, for example
     `/home/<user>/lms-backups` (see section 8).
  5. After the first run (section 5), open these addresses in a browser. **Each one must show an
     error (403 Forbidden or 404 Not Found), never download a file or list a folder:**
     `https://lms.example.edu/.env`, `https://lms.example.edu/composer.json`,
     `https://lms.example.edu/storage/` and `https://lms.example.edu/storage/app/backups/`.
     If any of them downloads or lists files, take the site offline and ask your host to enable
     `.htaccess` rules (mod_rewrite) before going live.

`deploy/shared-hosting/README.md` has the same three layouts in short form.

### 3.4 Upload and extract

1. hPanel → **Files → File Manager**. Go to the folder the app should live in (from 3.3) and
   create the `college-lms` folder if needed.
2. Upload `college-lms-<version>.zip` into that folder, right-click it and choose **Extract**.
   The zip has no top folder, so `artisan`, `app/`, `vendor/` and the rest land directly in the
   folder you are in.
3. Delete the uploaded zip from the server afterwards (keep your own copy on the PC).
4. The folders `storage/` and `bootstrap/cache/` must be writable. File Manager's default
   permissions (folders 755, owned by your user) are normally enough because PHP runs as your user.
   If `php artisan lms:doctor` later says "not writable", set those folders to 775.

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
   - Leave `APP_KEY` blank: the first run fills it in.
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
instead of `php` in every command, for example `/opt/alt/php83/usr/bin/php artisan lms:doctor`
(your host's help pages list the exact path).

**Without SSH: a one-off cron job.** hPanel → **Advanced → Cron Jobs** → create a **custom** job
that runs every minute with a command such as:

```
php /home/<user>/domains/lms.example.edu/college-lms/artisan key:generate --force
```

Wait one or two minutes, check that it worked (for example, `APP_KEY` is now filled in `.env`),
then **delete that cron job**. Do the same for each command in section 5, one at a time and in
order. To see a command's output, add `>> /home/<user>/lms-command.log 2>&1` to the end of the
command and read that file in File Manager (delete the file afterwards).

### 3.7 The cron job (every minute, always on)

hPanel → **Advanced → Cron Jobs** → custom job, every minute (`* * * * *`):

```
* * * * * php /home/<user>/domains/lms.example.edu/college-lms/artisan schedule:run >> /dev/null 2>&1
```

Use the full path to your app's `artisan`. If plain `php` is not PHP 8.3 on your host, use the
full PHP path instead, for example `/usr/bin/php` or `/opt/alt/php83/usr/bin/php`:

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

Run these in order, from the app folder (on shared hosting through SSH or one-off cron jobs, see
3.6; on a VPS as `www-data`, see 4.3). In a one-off cron job write the full path of `artisan`
instead of `php artisan`, for example
`php /home/<user>/domains/lms.example.edu/college-lms/artisan migrate --force`.

1. Create the app's secret key (it is written into `.env`; never share it, and never change it on
   a running site, or everyone is signed out and saved data that is encrypted can't be read):

   ```
   php artisan key:generate --force
   ```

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
   cron, backups) with OK / INFO / WARN / FAIL, and a "Fix:" line under each warning or failure. The last line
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
- **Backups**: `BACKUP_PATH` (blank = `storage/app/backups` inside the app) and `BACKUP_KEEP`
  (default 7). See section 8.
- **`YOUTUBE_API_KEY`** (optional): lets the LMS read video titles and lengths and spot videos
  that became private. Leave it blank to skip.
- **`HSTS_MAX_AGE`**: leave as it is.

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
   **Appearance** again and check that **the preview panels show** the pages.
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
downloaded from the website or zipped into themselves. With layout C, set `BACKUP_PATH` to a
folder outside `public_html` (3.3).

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
  (or `scp`).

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
confirm. Tip: if today's data might still be needed, first run `php artisan lms:backup --db-only`.

**Database, without a shell:** hPanel → **Databases → phpMyAdmin** → open the LMS database →
**Import** → choose the `...-db.sql.gz` file → **Go**. If the file is larger than phpMyAdmin's
upload limit, ask your host to import it. On a VPS you can also use:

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

3. Upload the new zip into the app folder and extract it **over** the existing files (File Manager:
   Extract, allow overwriting; VPS: `sudo unzip -o college-lms-<version>.zip -d /var/www/college-lms`
   then `sudo chown -R www-data:www-data /var/www/college-lms`). Your `.env` and the uploaded files
   in `storage/` stay: the zip contains neither. Do not delete `.env` or `storage/`.
   **Layout B:** copy the new `public/build/` folder into `public_html` again (do not overwrite
   `public_html/index.php`).
4. Update the database tables:

   ```
   php artisan migrate --force
   ```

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
   maintenance mode, so right after `up` the `scheduler` line may say it last ran some
   minutes ago (and fail if that was more than 5 minutes). That is expected: wait two minutes and
   run it again.

---

## 10. Rolling back

If the new release misbehaves:

1. `php artisan down --render="errors::503" --retry=60`
2. Extract the **previous** release zip over the app folder (as in step 9.3; for layout B copy its
   `public/build/` into `public_html` again).
3. If the new release changed the database (step 9.4 printed migrations it ran), restore the
   database backup you took in step 9.2 (section 8, "Restoring"). Don't use
   `migrate:rollback` unless a developer tells you to: it can drop data entered since the update.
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
| Scheduler "never ran" or "last ran ... ago" | The cron line from 3.7 / 4.6: right path to `artisan`, PHP 8.3 (use the full PHP path), every minute. On a VPS it must be in `www-data`'s crontab. While the site is in maintenance mode the scheduler pauses; that is expected. |
| "Page expired" (419) right after signing in | The site was opened over http, or a proxy hides https. Open it with `https://`; check that `APP_URL` is https; behind Cloudflare or a load balancer set `TRUSTED_PROXIES` (section 6), then `php artisan optimize`. Clear the browser's cookies for the site and try again. |
| Pages show without styles (plain text, no colours) | `public/build/` is missing: layout B needs `public/build/` copied into `public_html` after every update; a zip built with `--skip-build` has no styles (rebuild without it). Also check `APP_URL` includes the subfolder, if any. |
| Links in emails or QR codes point at `localhost` or the wrong address | Set `APP_URL` (section 6), then `php artisan optimize`. Certificates already issued keep their old QR code. |
| Uploads of large PDFs fail | `upload_max_filesize` 20M and `post_max_size` 24M in the web server's PHP (check Settings → System health); on nginx also `client_max_body_size 24M` (in the template). |
| Certificate download fails or is very slow | `memory_limit` at least 256M and `max_execution_time` at least 60 for the web server's PHP. |
| Course covers or department logos missing after a move or restore | Copy the files back (section 8, "Uploaded files"). They are served by the app; `storage:link` is not needed. |
| "Server error" page | Look at the newest file in `storage/logs/`. Run `php artisan lms:doctor` (folders not writable, database settings, missing `APP_KEY`). Never switch `APP_DEBUG` on for the live site. |
| `.env` or `storage/` can be opened in a browser | Layout C without its `.htaccess`, or the host ignores `.htaccess`. Take the site down and fix it first (3.3, layout C). |
| `lms:backup` refuses the backup folder | Choose a folder outside `storage/app/private`, `storage/app/public` and `public/`, and not one that contains them (section 8). |
| `migrate:fresh`, `db:wipe` or `db:seed` refused | By design: they would wipe the live database or add sample accounts. To try things, use a separate test copy. |
| Video in a lesson doesn't play | The video must be Public or Unlisted on YouTube. The nightly re-check marks private or deleted videos "Video unavailable" on the course's edit page and emails the department. |
