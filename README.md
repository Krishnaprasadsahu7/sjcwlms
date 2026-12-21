# College LMS

A web platform where college departments publish short certificate courses. Students watch
YouTube lessons, read notes and take a quiz; when they pass they receive a certificate designed by
their department, which anyone can check through its QR code at `/verify`. A super admin manages
departments, staff, settings and the portal's appearance.

Built with Laravel 12 (PHP 8.3), Blade with Alpine and Livewire, Tailwind, MySQL 8, mPDF for the
certificates, and Pest for tests. The design is in `docs/2026-11-20-college-lms-design.md`; the
decisions made during the build are in `docs/superpowers/phase1-followups.md`.

## Local development

You need PHP 8.3, Composer, Node with npm, and MySQL 8.

1. Copy `.env.example` to `.env` and set the `DB_*` values for your local database (the example
   expects MySQL on port 3307 with a `college_lms` database).
2. Install and set up:

   ```
   composer setup
   ```

   (`composer install`, the `.env` copy if missing, `php artisan key:generate`,
   `php artisan migrate --force`, `npm install`, `npm run build`.)
3. Optional sample data for development (refused on a production database):

   ```
   php artisan db:seed
   ```

4. Run everything (web server, queue listener, log viewer and Vite) with:

   ```
   composer dev
   ```

   Queued emails are only sent while `composer dev` (its queue listener) is running. With the
   default `MAIL_MAILER=log` they are written to `storage/logs` instead of being sent.

## Tests

The tests use their own database, `college_lms_test` (see `phpunit.xml`); create it once next to
your development database. They never reach the network and never send mail.

```
php artisan test
php artisan test --parallel
php artisan test --filter=DeployDoc
```

## Deploying

See `docs/deploy.md`: building the release zip with `php artisan lms:package`, shared hosting and
VPS setup, the first run, backups, updates and troubleshooting.
