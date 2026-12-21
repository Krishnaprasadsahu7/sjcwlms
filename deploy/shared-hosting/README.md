# Shared hosting layouts

Build the zip on a developer machine with `php artisan lms:package` (it writes `dist/college-lms-<version>.zip`
with `vendor/` and `public/build/` inside, so the server needs neither Composer nor Node). Upload and unzip it,
then pick the first layout your host allows. The full guide is `docs/deploy.md`.

## A. Document root on `public/` (preferred)

Point the domain's document root at `<app>/public`. Nothing else to copy.

## B. Document root fixed to `public_html`, app outside it

1. Unzip the app next to `public_html`, for example `/home/<user>/college-lms`.
2. Copy everything in `<app>/public/` into `public_html`: `index.php`, `.htaccess`, `build/`, `fonts/`,
   `favicon.ico`, `robots.txt`.
3. Replace `public_html/index.php` with `public_html-index.php` from this folder. If the app folder is not
   `../college-lms` from `public_html`, edit the one `$appBase = ...` line.
4. After every new release, copy `public/build/` into `public_html` again (the asset names change).

## C. Whole app inside `public_html` (last resort)

1. Unzip the app into `public_html` (or a subfolder of it).
2. Copy `root.htaccess` from this folder to the app root as `.htaccess`. For a subfolder, uncomment
   `RewriteBase` and set it to the folder, for example `RewriteBase /lms/`.
3. Set `APP_URL` to the public address (with the subfolder, without `/public`).
   The file also redirects `/page/` to `/page` before the rewrite into `public/`, so links and redirects
   never show `/public`.
4. Check that `https://<site>/.env`, `https://<site>/composer.json` and `https://<site>/storage/app/backups/`
   answer 403 or 404. If any of them downloads, stop and fix the host before going live.
5. If every page answers 500 right after step 2, the host forbids `Options` in `.htaccess`: delete the
   `Options -Indexes` line (and ask the host to turn directory listings off).
6. The file refuses the whole site when the host has no `mod_rewrite` (safer than exposing `.env`,
   backups and logs). If the site answers 403 everywhere, ask the host to enable `mod_rewrite`.

## VPS with nginx

See `../nginx/college-lms.conf.example`.
