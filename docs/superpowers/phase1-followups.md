# Phase 1 follow-ups

Phase 1 (Foundation) shipped on `feat/phase1-foundation` with 91 tests passing.
Below are the decisions made during the build and the minor findings that were
deliberately deferred. Review these before or during Phase 2.

## Decisions made during the build

- **Settings defaults:** `Settings` keeps a defaults list: college_name "College LMS", signup off, bulk upload on, no email domains.
- **Settings cache:** the settings cache is per request, held in a container singleton.
- **Excel package:** maatwebsite/excel **4.x** is installed. The student importer reads files with PhpSpreadsheet directly, and both .xlsx and .csv are tested.
- **Student list for department staff:** department admins and faculty see only students whose home department is theirs. Course-level results in later phases come through enrolments.
- **Seed data:** the seeder is for development and tests only; since Phase 6 it refuses to run in production (see Phase 6 decisions).
- **Account deletion:** Breeze's "delete my account" was removed. Only admins can disable accounts.
- **Email failures:** if a set-password email fails, the account is still created, and the screen says the email wasn't sent.
- **Student status:** the student edit form can only switch between active and disabled. Pending sign-ups go through Approvals.

## Deferred minor findings (fine to defer, per final review)

**Settings and audit**
- An explicit `null` default is treated as "no default".
- Empty audit details are stored as null.
- `settings.updated` is logged even when nothing changed.

**Access**
- The test for a user disabled mid-session doesn't check the message text.
- The unused `dashboard.blade.php` view is still in the project.
- The Login event fires before a pending or disabled user is rejected.

**Departments**
- The logo is stored before the record is saved, and isn't re-encoded. Spec §15 requires re-encoding, so do this before certificates use logos.
- Activating or deactivating a department that is already in that state still writes an audit entry.
- The department list isn't paginated.
- Missing tests: logo upload, percentage limits, and that a new department defaults to active.
- `active: null` deactivates a department (super admin only).

**Staff**
- The last-super-admin guard isn't locked against two admins acting at the same moment.
- Creating staff isn't wrapped in a database transaction.
- Staff can be assigned to an inactive department.
- No test sends staff actions at a student account.
- Staff creation by a department admin who has no department isn't guarded in the controller.

**Students and import**
- The importer detects file type from content, and a missing header column isn't reported clearly.
- Roll number is required on the student edit form.
- The Bulk import link shows even when bulk upload is switched off. The server still returns 403.
- The importer doesn't check roll number and phone length, and it accepts codes of inactive departments.
- A student update saves twice: the field changes and the status change are separate audit entries, outside one transaction.

**Sign-up**
- Unique email depends on MySQL's case-insensitive collation.
- Clicking Approve twice quickly could send two approval emails.
- Changing the email on the profile page has no domain check and no audit entry.

**Seed data**
- All 10 seeded students are in the PHAR department.

## Phase 2 decisions

- Lesson notes are Markdown (`notes_text`); an optional PDF can also be attached.
- Lessons are reordered with up/down buttons rather than drag and drop.
- The scheduled job that re-checks that YouTube videos are still available is deferred to Phase 5.
- Changing a lesson's video resets unfinished watch progress for that lesson; completed progress is kept.
- Text-only lessons are completed with a "Mark as read" button.
- The YouTube IFrame player must be reachable from the editor's browser to save video lessons, unless `YOUTUBE_API_KEY` is set (the server then reads the length). Students need it reachable to watch.
- The watch heartbeat interval is configurable through `WATCH_HEARTBEAT_SECONDS`.
- Sample courses are seeded by `DatabaseSeeder` (idempotent, no network calls). Re-save a seeded video lesson in the editor to refresh its title, thumbnail and length.
- Course completion repairs itself: opening the course page or a lesson re-checks it, so deleting a lesson or lowering the watch % can't strand a student.
- Faculty only reach courses in their own department; moving a faculty member to another department or role removes their course assignments.
- Students can take any department's courses. The **Learners** pages (overview and per course) show the course department's staff every enrolled student, with their home department, progress and status, plus an Excel download. The Students page still lists only students whose home department is the department's own.
- Learner Excel downloads write every cell as text (so a name can't run as a formula) and are recorded in the audit log as `learners.exported`.
- The YouTube player's own controls are off. Students get a custom bar with play/pause, time, a display-only position bar, mute, speed (up to 2×) and fullscreen. The player gets no mouse events, so YouTube's hover overlay never appears. While the video isn't playing, our own cover with the lesson thumbnail replaces it, so YouTube's related-video screens never show. Blocking mouse events is a grey area under YouTube's API rules.

## Phase 2 deferred minor findings (fine to defer, per final review)

**Player and tracking**
- If a send is already running when the page is hidden, the final batch of watched seconds is skipped (an undercount of a few seconds).
- The player retries responses that can never succeed (404, 409, 419) every heartbeat.
- The player ignores `course_completed`; students aren't told the course is complete until they reload.
- Lessons added after a student finished aren't labelled "new"; they show as "Not started".
- Stored watched intervals aren't re-clamped when a video's duration shrinks (`percent_watched` is still capped at 100).
- Spec note: the `2 × elapsed + 5` rule lets a forger who waits out half a video claim the rest in one heartbeat. The quiz is the real gate.
- Missing tests: the rate limiter (HTTP 429), the 409 branch and true concurrency.

**Courses and lessons**
- Cover images have no pixel-size cap before decoding (a huge image could exhaust memory for that one request).
- Cover file and database writes aren't ordered or wrapped in one transaction with the audit entry.
- Disabled or pending faculty can be assigned to a course (they can't log in, so this grants nothing).
- `course.updated` is logged even when nothing changed.
- Concurrent "add lesson" requests can get the same position (reordering repairs it).
- Clearing a lesson's video leaves `video_status` as it was.
- A YouTube player that never loads can keep the editor's Save button disabled.
- The lesson edit page shows a blank preview for an existing video (it could show the stored thumbnail).
- The oEmbed lookup runs even when other form fields already failed validation.
- The YouTube lookup swallows Data API errors silently and accepts an empty oEmbed title.
- `StaffController::update` saves the user and removes course assignments outside one transaction (access is still blocked by the department check).

**Student pages**
- The course card's Continue button opens the course page rather than the next lesson.
- Dashboard queries live in Blade `@php` blocks, matching the existing admin dashboard style.
- Missing tests: catalogue search with `%` or `_`, invalid filters, `isOpenForEnrolment`, `notesHtml` with `javascript:` links, a corrupt cover on update, and PDF cleanup when creating a lesson fails.

## Phase 3 decisions

- Grade bands and certificate issuing are Phase 4; the dashboard's "Certificates earned" stays at 0 until then.
- Explanations follow the course's show-answers rule: a student sees them only when answers are visible.
- There is no partial credit: a question is fully right or scores 0.
- Submissions get a 30 second grace period after the time limit to cover network delay.
- Expired attempts are finalised lazily, not by a scheduler. This happens when the student opens the course or quiz, or when staff open the quiz results or the Learners pages.
- Questions with no attempts are hard-deleted; questions already used in an attempt are soft-deleted so past attempts and results stay intact.
- True/False options are never shuffled.
- An accepted answer added in the question editor doesn't re-mark past attempts by itself. It appears in Results → Typed answers as "Accepted, not yet re-marked", with a **Re-mark** button.
- Accepting an answer again re-checks past attempts, so an interrupted re-grade can be completed.
- Re-grading skips attempts made on an older version of the question (different text) and counts them as skipped.
- A student who has passed always sees "Passed", even if the question bank is later emptied.
- Student results say "Passed / Not passed"; staff results say "Passed / Failed". Pass rate counts students, not attempts.
- Hindi "।" is not yet treated as a full stop when comparing typed answers (pending a product decision).
- With "Show correct answers: Never", the result still marks each question ✓ / ✗ (pending a product decision).

## Phase 3 deferred minor findings (fine to defer, per final review)

**For Phase 4 to decide**
- **Score of record:** if a re-grade makes an earlier attempt pass after a later one already passed, `passed_at` keeps the later date while `firstPassingAttempt()` returns the earlier attempt. Phase 4 must pick one as the score printed on the certificate.
- **Reset enrolment:** this will need attempt generations or a cutoff, because `max_attempts` and `firstPassingAttempt()` look at every attempt over an enrolment's lifetime.

**Quiz builder and grading**
- `toSnapshot()` collapses gaps in blank indexes. This is safe while every blank must have at least one answer.
- The "Blanks changed" notice never clears, and the editor's JavaScript has no automated tests (no JS test runner).
- Alpine error messages aren't cleared after a field is fixed. Total marks are recomputed in the view.
- Option ids like "1abc" are coerced to integers, and duplicate ids are accepted for single choice. Answers are already sanitised against the snapshot first.
- A malformed fill-in draft value wipes an earlier draft (only reachable with a crafted request).
- Re-grade locks every submitted attempt in the course (no pre-filter). Accepting an existing answer re-reads all of them.
- For a blank with a numeric tolerance, an answer accepted only through tolerance shows as "not yet re-marked". Re-mark adds a redundant exact entry.
- The "older attempts not changed" message can overcount.
- Hard-deleting a question at the same moment it is drawn into an attempt is not locked (the snapshot still grades correctly).

**Student screens**
- The confirm dialog has no focus trap and doesn't return focus. Submit isn't disabled after the first click (the server is idempotent).
- Screen-reader time warnings fire only at an exact second, and the save status is announced on every save.
- The timer pill is unstyled before Alpine loads. "Offline, will retry" can squeeze the phone bar.
- The quiz card runs its queries in Blade.

**Reports and seed data**
- The "Passed quiz" card uses `passed_at`, while rows use attempts (they only differ after an interrupted re-grade).
- The seeder resets the sample course's pass mark and show-answers setting on every run.

## Phase 4 decisions
- **Designer:** the certificate designer is a plain HTML canvas (Alpine), not Fabric.js. Template versions are immutable; every save makes a new version.
- **Fonts:** the PDF Devanagari font is mPDF's bundled FreeSans with OTL, because mPDF 8.3 cannot parse the GSUB table of Noto Sans Devanagari 2.x. The browser canvas uses Noto Sans Devanagari (OFL, `public/fonts`). Great Vibes (OFL) is the script font in `resources/fonts`. Both OFL licences ship next to the fonts.
- **Public thumbnail:** the thumbnail on the public `/verify` page is an HTML render of the layout, not an image of the PDF, so it can differ slightly from the PDF.
- **Dates:** certificate dates print in `config('certificates.timezone')` (default `Asia/Kolkata`).
- **Score of record:** the score and grade are frozen at issue time. Later re-grades, grade-band edits and renames do not change an issued certificate; a reissue makes a new one with a new number.
- **Self-heal issuing:** a passed enrolment without a certificate (no template at the time, a render failure, an older pass) is issued at the next of these visits: the student's course page; the student's My certificates page (at most five per visit, skipping courses with no template, stopping at the first failure); the staff learners page of the course and the staff certificates list (at most five per visit each, stopping at the first failure). A failed render never breaks the quiz result.
- **Revoke and reset:** revoke is final. Reset is allowed when the enrolment has no active (non-revoked) certificate, and starts a new pass cycle; nothing is issued again for a revoked enrolment until it is reset.
- **Email on issue** is Phase 5.
- **Memory and image sizes:** set PHP `memory_limit` to at least 256M. Uploaded images may be at most 6000 px a side and 16 megapixels (the decode then fits in 256M). Backgrounds are stored downscaled to at most 3508 px on the longest side (A4 at 300 dpi) and flattened onto white as RGB PNG; logos, signatures and other images are stored at most 1500 px on the longest side and keep their alpha channel only when they have a see-through pixel. mPDF reads RGBA PNGs pixel by pixel, which is why. Assets uploaded before this change are not rewritten.
- **Certificate numbers:** the sequence is per department and year, but the number carries the department code; when a code once used by another department already has a number, issuing skips forward to the next free one.
- **Deploy:** configure `TrustProxies` so the public `/verify` limiter (30 per minute per IP) keys on the real client IP.
- **Go-live check:** before go-live, download a certificate for a Hindi name (for example आशा वर्मा) and one with a very long name, and look at both PDFs by eye.
- **Seed data:** the seeder adds a "Classic" template (default layout) to Pharmacology and Anatomy as the department default, and A/B/C grade bands (90, 75, 50) for Pharmacology. Re-seeding adds no second template or version.

## Phase 5A decisions
- **Queue and cron:** every system email is a queued notification on the database queue. The scheduler runs `queue:work --stop-when-empty --max-time=50 --tries=5 --backoff=60,300,900` every minute, so shared hosting needs one cron line: `* * * * * php /path/to/artisan schedule:run`. The worker's overlap lock lasts 10 minutes (not the 24-hour default), so a killed scheduler cannot silently stop email for a day. Schedule times use `config('lms.schedule_timezone')` (env `SCHEDULE_TIMEZONE`, default `Asia/Kolkata`).
- **SMTP:** set in `.env` (`MAIL_*`) only, never in the database or on screen. The settings page shows the mailer and from-address read-only, and has a "Send test email" button that sends synchronously.
- **Certificate email:** sent after the issue commits; a mail failure never undoes an issue (it is logged instead). Nothing is sent for a failed render or a rolled-back issue.
- **Video re-check (daily 02:00):** all YouTube lookups run first; the flags and the department emails are then applied together in one transaction, so a killed run changes nothing. It stops after 5 consecutive "couldn't reach YouTube" results. Only a definite HTTP 401, 403 or 404 flags a video; timeouts, 429 and 5xx leave the status alone. Only an ok to unavailable change emails, once per department per run. Flags warn; they never block a lesson.
- **Pass rate:** the share of submitted, current-cycle (after any reset) quiz attempts that passed. The dashboard card reads "Quiz pass rate, of submitted attempts"; the weekly email says "N% of submitted attempts" or "no attempts". Both use `DashboardStats::passRate()`.
- **Dashboard:** it does not finalise expired timed attempts when viewed; those still count as open until finalised elsewhere.
- **Weekly summary:** off by default (`weekly_summary_enabled`, super admin only, audited). Mondays 08:00, the 7 days ending at run time, one email per active department admin; a department with no activity and no flagged videos is skipped.
- **Retries:** a failed email is retried up to 5 times, waiting 1, 5, 15 and 15 minutes between its five tries. Delayed jobs are not "available", so the worker exits and a later minute picks them up. After that, failed emails: `php artisan queue:failed`, then `php artisan queue:retry all`. Super admins can also see the failed count in Settings → Email and press "Retry failed emails" (audited as `mail.retried`).
- **APP_URL (deploy):** the worker renders the emails, so every link comes from `APP_URL`, not from the browser. Set it to the public https URL including any subfolder. The super admin Settings page shows it ("Links in emails use") and warns when it is `http://localhost`, or `http://` outside local.
- **Local development:** mail is only processed while `composer dev` / `php artisan queue:listen` or `php artisan schedule:work` is running.
- **Deleted records:** queued emails set `deleteWhenMissingModels`, so one for a deleted user, department or certificate is dropped instead of failing. A certificate revoked before its email is sent links to My certificates instead of the download. The video re-check lock is 2 hours.
- **Email branding** beyond the college name sign-off is Phase 5B.

## Phase 5B decisions
- **Draft, publish, versions:** Appearance edits save to a draft (setting `appearance_draft`); nobody else sees them until **Publish**, which inserts an immutable `appearance_versions` row that becomes live (the latest row). **Restore** publishes a copy of an older version as a new row, and it discards any unsaved draft edits (the draft becomes the restored data). All rows are kept. **Reset to default** resets the draft only, but keeps the live college name in it.
- **College name:** it lives in the version data (`identity.college_name`). The layouts (via `Appearance::collegeName()`) and the email header and footer (via `Appearance::live()`, so a queued email never pairs a new logo with an old name) read it from there. Publish and restore also copy it to the existing `college_name` setting, which is still read by the email salutations ("Regards, …"), the certificate verify result partial and the landing page text. Certificates themselves don't print the college name. Appearance is its only editor; the field left the Settings page.
- **Short name and tagline:** the short name shows in the signed-in header below `sm` (where the full name is hidden), falling back to the college name; the tagline shows under the landing page hero heading. Nothing shows when they are empty.
- **Header and link colours:** both headers use `bg-header-bg/90` and `text-header-fg`; with custom header colours their icons, hovers, borders and breadcrumbs follow `header_fg` (with the defaults they keep today's greys), and `logo_dark` is picked when `header_bg` is dark. `.link-action` and the auth pages' text links use `text-link`. The defaults equal today's values, so nothing changes until they are published.
- **Draft images are reachable before publish:** an image uploaded to the draft is served at `/branding/{uuid}.png` straight away (the editor preview needs it). The name is a random UUID, so it can't be guessed; this is by design.
- **`/theme.css` caching:** the layouts link `/theme.css?v={version id}&h={content hash}`. Only a request whose `v` and `h` both match the live version and its compiled CSS gets `Cache-Control: public, max-age=31536000, immutable`; anything else (old, missing or wrong values) gets `max-age=60`. A publish changes the URL, so no browser keeps a stale theme. It is loaded after the Vite bundle and overrides the `--c-*` tokens Tailwind already reads, so colour changes need no rebuild.
- **Safe fallback:** when the appearance lookup fails with a `QueryException` (for example the table is missing before `migrate` on deploy), the portal uses the built-in defaults instead of erroring.
- **Branding images** (logos, favicon, login background, banners) are re-encoded PNGs on the private `local` disk under `branding/{uuid}.png` and are served by the public `GET /branding/{file}` route with a year-long immutable cache. No `storage:link` is needed on shared hosting. A new upload is always a new file; no SVG.
- **Fonts:** heading and body fonts come from a fixed list (DM Sans, Outfit, Inter, Poppins, Lato, Merriweather, Noto Sans) and load from fonts.bunny.net, as before. Only whitelisted names and validated hex colours ever reach the CSS.
- **Contrast check:** WCAG AA (4.5:1) for button text on primary, header text on header, text and links on the page, and white on the error colour. It warns in the editor and on the publish confirmation; it never blocks a publish.
- **Preview:** the live preview (dashboard, login, course) renders the draft with sample data, never real student records.
- **Menu labels:** only `courses`, `my_courses`, `catalogue`, `my_certificates` and `certificates` can be renamed (≤ 30 characters, blank = default). The defaults equal today's text, so nothing changes until a label is set; the student catalogue entry defaults to "Browse courses".
- **Login footer:** the login/register pages show the site footer only when the footer has details (text, contact email or phone, address, a link or a social link). The public pages always show it.
- **Emails** are branded through the published vendor mail views (HTML header with the live logo, primary-colour button and header rule, footer text). The plain-text parts are not branded yet.
- **Certificate designer is desktop-only:** below 1024 px it shows "The certificate designer needs a larger screen (at least 1024 px wide)." with a Preview PDF button instead of the canvas.
- **Mobile:** the public pages have a menu button below md (the nav links, plus Sign up when sign-up is on; on pages without nav links only below sm, where Sign up leaves the bar; Escape closes it and returns focus to the button); signed-in pages keep their drawer, now with `aria-controls`/`aria-expanded`. Every web table sits in a `.table-wrap` (or `overflow-x-auto`) card that scrolls sideways; `.table-wrap` is `position: relative` so screen-reader-only header cells can't widen the page. `tests/Feature/MobileLayoutTest.php` scans the views for unwrapped tables (email views under `vendor/mail` are exempt).

## Phase 6 decisions

The operator guide is `docs/deploy.md`; these are the decisions behind it.

### Hosting
- **Host still open:** the user chose "prepare only, deploy later" and the domain is not decided, so nothing is deployed and everything is host-agnostic: ordinary shared hosting (Apache, cron only) or a small VPS (nginx + PHP-FPM). At runtime the app needs one cron line (`* * * * * php /path/to/artisan schedule:run`) and nothing else: no Node, Composer, Redis, supervisor, long-running worker, `mysqldump`, symlinks or shell. Every task is reachable from `schedule:run` or an artisan command a panel can run (SSH, or a one-off cron job).
- **Release zip:** `php artisan lms:package` builds `dist/college-lms-<version>.zip` on the developer PC from the committed tree (`git archive HEAD`; uncommitted files are left out with a warning), then runs `composer install --no-dev --optimize-autoloader` and `npm ci` + `npm run build` in that export, so the zip carries `vendor/` and `public/build/`. A `VERSION` file holds `git describe --tags --always` + UTC stamp (shown by the doctor's `release` line). The zip never holds `.env*` (except `.env.example` and `.env.production.example`), `tests/`, `node_modules/`, `.superpowers`, `docs/superpowers`, dev packages or stored files (`storage/` is only its skeleton). Options `--output=`, `--skip-build`, `--source=` (tests). It refuses to run in production. The build PC needs `composer` on the PATH plus Node/npm. The zip is about 57 MB, mostly mPDF fonts (pruning them is a possible later saving).
- **Three shared-hosting layouts** (`deploy/shared-hosting/README.md`): A document root on `public/` (preferred); B `public_html` holds a copy of `public/` with `deploy/shared-hosting/public_html-index.php` as its `index.php` (one `$appBase` line, `usePublicPath(__DIR__)`; `public/build/` must be re-copied after every release); C, last resort, the whole app inside `public_html` behind `deploy/shared-hosting/root.htaccess` (403 for dotfiles except `.well-known`, the code/data folders and root tool files; everything else rewritten into `public/`). **Layout C is for the domain root only:** in a subfolder Symfony's base-URL detection sees the `public/` rewrite and every page 404s, so a subfolder install is layout B into `public_html/<folder>` (copy `public/*` there, `$appBase` pointing at the app outside `public_html`, `APP_URL` with the subfolder). With C the operator must check that `/.env`, `/composer.json` and `/storage/app/backups/` are refused before go-live, and should keep `BACKUP_PATH` outside `public_html`. With B and C the operator sets `BACKUP_WEB_ROOT` (config `backup.web_root`) to the `public_html` path, and `lms:backup` refuses a backup folder inside it. The trailing-slash redirect in both `.htaccess` files is guarded (`RewriteCond %{REQUEST_URI} !^/[/\\]`) so `//evil.example/` can't become an open redirect.
- **No SSH:** one-off commands (`migrate --force`, `optimize`, `lms:create-admin`, `down`/`up`) run as a cron job set for one specific minute and hour, then deleted; never "every minute". `key:generate` is never put in a cron job (a repeat would replace a live key): without SSH the key is made on the build PC with `php artisan key:generate --show` and pasted into `APP_KEY`. `lms:restore` is never scheduled: it needs SSH or phpMyAdmin Import.
- **Updates:** extracting over the old release leaves deleted files behind, so the guide recommends extracting into a fresh folder and moving `.env` and `storage/` across (layout B re-copies `public/*` except `index.php`); at least, delete everything except `.env` and `storage/` first. Layout C can only use the second way.
- **Host facts are hedged:** hPanel menu paths, `/home/<user>/domains/<domain>/public_html`, `/opt/alt/php83/usr/bin/php` (a CloudLinux convention) and "PHP runs as your user" are given as typical, with "as of December 2026, check your host's help pages". Hostinger may allow choosing the document root only for subdomains. Hostinger shared hosting runs LiteSpeed (reads `.htaccess`). Database: tested on MySQL 8; MariaDB likely works, but the backup round trip is only tested on MySQL 8.
- **`proc_open`:** the scheduler runs each task as a subprocess, so `proc_open` must not be in `disable_functions`; `lms:doctor` checks it. VPS template: `deploy/nginx/college-lms.conf.example` (http→https, `root …/public`, only `index.php` runs PHP, dotfiles denied, `client_max_body_size 24M`, a year's cache for `/build/` and `/fonts/`).

### HTTPS, proxies and headers
- **Proxies:** trusted only from `TRUSTED_PROXIES` (none by default; a comma list, or `*` only behind Cloudflare/a load balancer whose addresses change). With none trusted, a forged `X-Forwarded-For` cannot change the client IP or dodge the `/verify` limiter. `X-Forwarded-Prefix` is not trusted: `APP_URL` is the single source of the root path. Behind a TLS-terminating proxy `TRUSTED_PROXIES` must be set or HSTS is not sent (the request looks like http); secure cookies and https links still follow `APP_URL`.
- **HTTPS URLs:** an `https://` `APP_URL` forces the https scheme and the root URL (subfolder and root-`.htaccess` installs generate correct links). The session cookie is secure by default when `APP_URL` is https (`SESSION_SECURE_COOKIE`).
- **Security headers** on every response (including `/theme.css`, `/branding/*` and error pages), never overwriting a header already set: `X-Content-Type-Options: nosniff`, `X-Frame-Options: SAMEORIGIN`, `Referrer-Policy: strict-origin-when-cross-origin`, `Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=(), usb=()` (fullscreen and autoplay are left alone for the YouTube player). HSTS (`max-age` from `HSTS_MAX_AGE`, default one year) only over https in production, without `includeSubDomains` or `preload` (the domain isn't chosen). **No Content-Security-Policy yet** (Alpine needs `unsafe-eval`, layouts carry inline styles, plus the YouTube and bunny.net origins); that is separate work. The headers are also added to the maintenance-mode response and the 413 (upload too large) response. Not covered, by nature: static files the web server sends straight from disk (`build/`, fonts, `favicon.ico`, `robots.txt`) and the pre-rendered maintenance page; adding headers there is web-server config, optional.
- **Production template:** `.env.production.example` lists every setting the app reads, each with a comment, and no secrets.

### Accounts and data safety
- **First super admin:** a live install is never seeded. Create the first super admin with `php artisan lms:create-admin` (asks for name, email and password, the password hidden and asked twice), or non-interactively with `--name= --email= --password= --no-interaction` (all three required then). The account is an active, email-verified super admin with no department. The password must be at least 12 characters with upper and lower case letters and a digit, must not be `password` and must not contain the email's name part (when that part is 3 or more characters); it is never printed, logged or audited. Audited as `admin.created_cli` (no actor). Prefer the prompt to `--password=`, which leaves the password in the shell history.
- **Promote:** an existing email is refused unless `--promote` is given, which makes that account an active super admin with no department and removes its course assignments (as a role change on the Staff page does). Its name is kept; its password changes only when `--password` is given or a new one is typed at the "leave blank to keep" prompt. Audited as `admin.promoted_cli` with the old role, status and department. Student accounts, pending sign-ups included, are never promoted ("This is a student account. Use a different email for the super admin.").
- **Seeding never in production:** `DatabaseSeeder` refuses to run when `APP_ENV=production` ("Sample data is for development only. Refusing to seed a production database.") and throws before writing anything, so `db:seed --force` exits non-zero. There is deliberately no override: the sample accounts all use the password `password`. To try sample data, use a non-production copy.
- **No wiping in production:** `migrate:fresh`, `migrate:refresh`, `migrate:reset` and `db:wipe` are prohibited when `APP_ENV=production` (`DB::prohibitDestructiveCommands()` in `AppServiceProvider::boot()`). Plain `migrate --force` still runs.
- **Clean-install defaults (unchanged):** with an empty `settings` table the app uses `SettingsStore::DEFAULTS`: college name "College LMS", sign-up **off**, bulk upload on, no allowed email domains, weekly summary off; with no `appearance_versions` row it uses the built-in appearance. Sign-up was already off by default, so nothing changes for existing installs (stored settings always win). Turn sign-up on in Settings after setting the allowed email domains.

### Readiness check
- **`lms:doctor`** runs about 20 checks (PHP version and extensions, `memory_limit` ≥ 256M, `upload_max_filesize` ≥ 20M, `post_max_size` ≥ 24M, time limit, writable folders, `APP_KEY`/`APP_DEBUG`/`APP_ENV`/`APP_URL`, timezones, database, pending migrations, mail, session cookie, scheduler, email queue, failed emails, backup age, release, proxies) with ok/info/warn/fail and a fix line. It exits 1 on any fail; `--strict` also fails on warnings; `--json` for scripts. Secrets show only as "set"/"missing". Thresholds live in `App\Support\Health\Requirements`.
- **System health card:** the same checks for super admins in Settings, run by the web server's PHP. The CLI and web PHP limits can differ, so both must be clean.
- **Scheduler heartbeat:** `lms:heartbeat` runs first every minute and writes `storage/framework/schedule-heartbeat`; older than 5 minutes is a fail in production (warn elsewhere). The heartbeat is not `evenInMaintenanceMode`, so it pauses while the site is down for maintenance and the doctor may warn or fail right after `php artisan up`; that is expected. **Kept by design** (final review ruling): nothing scheduled, the heartbeat included, runs against a half-updated site, and the guide tells the operator to wait two minutes after `up`.
- **`proc_open` check:** the doctor fails when `proc_open` is disabled, because `schedule:run` could then start no task.
- **Backup age:** the newest database backup older than 26 hours (or none) is a warn.

### Error pages and caching
- **Error pages:** 403, 404, 419 and 429 use the live look (logo or college name, colours, fonts) and fall back to the built-in look when the appearance can't be read. 500 and 503 are fully static (no database, Vite, appearance or session), so they render with the database down and when pre-rendered by `php artisan down --render="errors::503" --retry=60` (the 503 page shows the retry time in minutes). No page shows exception details.
- **`php artisan optimize` is supported and tested** (config, route, view and event caches; the app serves its pages from the caches). No `env()` outside `config/` (a test enforces it). After any `.env` change the operator runs `php artisan optimize` again.
- **`/media/{path}`:** course covers and department logos (public disk) are served by a route that accepts only the exact names the uploads write (cover UUID `.webp`, 40-character logo names), with an image content type, `nosniff` and a year's immutable cache. Branding was already served by `/branding/{file}`, so `storage:link` is never needed.

### Backups
- **Command:** `php artisan lms:backup` (scheduled daily at 02:00 (moved from 01:30 on 2026-12-30, so a */16 cron still reaches it) in `lms.schedule_timezone`, `withoutOverlapping(180)`, so the one `schedule:run` cron line covers it). Options: `--path=`, `--keep=`, `--db-only`, `--files-only`. Exit code 1 on any failure; the output lists file names, sizes, table/row/file counts and how many old backups were removed. It never prints database credentials.
- **What:** `lms-backup-{Ymd-His}-db.sql.gz` (UTC stamp) is a pure-PHP dump through the app's own PDO connection (no `mysqldump`, no shell), streamed into gzip so memory stays flat: `DROP TABLE IF EXISTS` + `SHOW CREATE TABLE` for every base table, then multi-row `INSERT`s (at most 500 rows or ~1 MB each, read unbuffered: the connection's `MYSQL_ATTR_USE_BUFFERED_QUERY` is switched off for each table's SELECT and back on after). The whole dump runs inside `START TRANSACTION WITH CONSISTENT SNAPSHOT` (unless the caller already holds a transaction), so every table is from the same moment. NULLs stay `NULL`; binary/blob columns are written as `0x…` hex, BIT as its integer value, DOUBLE/FLOAT with 17 significant digits (exact), everything else through `PDO::quote`; VIRTUAL/STORED generated columns are left out of the INSERTs (the server recomputes them), while columns with an expression default (MySQL reports `DEFAULT_GENERATED`, e.g. `useCurrent()` timestamps) are kept; TIMESTAMPs are read and replayed in UTC. The dump refuses to run if the session `sql_mode` has `NO_BACKSLASH_ESCAPES` (the escaping would not survive the replay). `sessions`, `cache` and `cache_locks` are structure only (`config('backup.skip_data')`); `jobs`, `job_batches` and `failed_jobs` keep their rows so queued email isn't lost. Views (there are none today) are skipped with a comment in the dump. `lms-backup-{stamp}-files.zip` holds the `local` disk (certificates, branding, lesson notes, template assets) under `private/` and the `public` disk (course covers, department logos) under `public/`; `.gitignore` files and the backup folder itself are left out. Without the PHP zip extension the files part is skipped with a warning and the database dump still runs (`--files-only` then fails).
- **Where:** `config('backup.path')`, env `BACKUP_PATH`, default `storage/app/backups` (outside both disks, so never served). A `--path` or `BACKUP_PATH` inside `storage/app/private` or `storage/app/public`, one that contains either of them (such as `storage/` or the project root, which would leave the disk out of the zip), or one under `public/` (downloadable) is refused; the folder being written to and `backup.path` are also never zipped. Files are written as `*.part` and renamed only when complete; a failed run deletes its part file. Failures are logged with the same password-masked message that is printed.
- **Retention:** `config('backup.keep')`, env `BACKUP_KEEP`, default 7 (at least 1): after each run only the newest 7 database dumps and, counted separately, the newest 7 file zips are kept (so `--files-only` runs can never push out the last database dump). Pruning only deletes files named exactly `lms-backup-YYYYmmdd-HHMMSS-db.sql.gz` / `-files.zip`; nothing else in the folder is touched. Backups on the same server don't survive losing the server: copy them off it regularly (download from hPanel File Manager, or `rsync`/`rclone` on a VPS; the folder is 0750 owned by `www-data`, so the copying login joins the `www-data` group or uses `--rsync-path="sudo rsync"`).
- **Restore (database):** `php artisan lms:restore <file.sql.gz> --force` (a path, or just the file name inside the backup folder) replays the dump statement by statement into the default connection (`--database=` for another). Without `--force` it refuses; in production it also asks for confirmation unless `--no-interaction` is given with `--force`. It suggests taking `lms:backup --db-only` first (it doesn't run it). On an error it prints the statement number, the error code and the message only up to the first quoted value, so row data never reaches the screen. Each table in the dump is dropped and recreated; tables not in the dump are left alone, unless `--drop-others` is given, which drops every base table not in the dump so the database matches the backup exactly. A rollback needs it: a plain restore of the pre-update dump leaves the tables the new release created. Without a shell the operator imports in phpMyAdmin and drops those extra tables by hand (compare with the dump's `CREATE TABLE` list or the new release's migrations). Never run a restore from cron. Without a shell (shared hosting): hPanel → phpMyAdmin → Import the `.sql.gz` into the database (empty or the same one). On a VPS `gunzip -c file.sql.gz | mysql -u USER -p DBNAME` also works.
- **Restore (files):** unzip `files.zip` and copy `private/*` into `storage/app/private` and `public/*` into `storage/app/public` (hPanel File Manager can extract zips).
- **After a restore:** `php artisan migrate --force` (for a backup from an older release), then `php artisan optimize:clear`.
- **Health check:** `lms:doctor` and the System health card read `config('backup.path')` (falling back to `storage/app/backups`) and warn when the newest `lms-backup-*-db.sql.gz` is missing or older than 26 hours.

### Go-live checks owed (manual)
- In a real browser before go-live: YouTube playback and full screen in a lesson, and the Appearance preview panels (the new headers should not affect them, but this was reasoned, not seen). The automated-browser pass is done (Chrome, CSP enforced, Phase 7); Edge, Firefox and Safari still need a manual check on the real host.
- The Phase 4 certificate check (a Hindi name such as आशा वर्मा and a very long name, both PDFs by eye) and a QR link that opens the real `APP_URL`.
- Settings → Email → Send test email; `php artisan lms:doctor` with no failures; the System health card clean.

### Left out of Phase 6 (to do before the pilot)
- A load check of the lesson-player heartbeats and of certificate issue under many students at once (spec §17).
- Extra permission tests across roles and departments (spec §17).
- ~~A Content-Security-Policy; re-encoding uploaded department logos (covers already are)~~ done in Phase 7; pruning unused mPDF fonts from the release zip is available as the opt-in `--slim-fonts` (Phase 7).

## Phase 7 decisions (production hardening)

- **Content-Security-Policy, enforced by default** (`CSP_MODE` = enforce | report | off). It keeps `'unsafe-eval'` in `script-src` because Alpine's standard build compiles the expressions in `x-data`/`x-on` with `new Function`; the CSP build of Alpine would need every expression rewritten as registered components. It keeps `'unsafe-inline'` in `style-src` for `style=""` attributes (progress bars, preview scaling) and the generated theme `<style>`. Both are accepted because every inline script needs the per-request nonce, inline event handlers are gone (delegated `data-confirm` / `data-autosubmit` / `data-navigate` in `data-actions.js`), `object-src 'none'`, `base-uri`/`form-action`/`frame-ancestors` are `'self'`, so injected script cannot run even if markup is injected. Browser pass on a scratch database found one expected violation (a remote image in lesson notes, blocked by `img-src`), accepted by decision and documented in `docs/deploy.md` section 6; every other checked screen was clean (see the Task 8 report); the certificate designer's blob: PDF tab opens in Chrome under `object-src 'none'`.
- **Known effect:** images linked from other sites in lesson notes are blocked by `img-src` (notes have no image upload; the hint lists headings, lists, bold and links).
- **Department logos:** re-encoded to PNG, longest side 600 px, stored as `departments/<uuid>.png`; `php artisan lms:reencode-logos` converts older logos once after updating.
- **Slim fonts:** `lms:package --slim-fonts` is opt-in, only when all student names are Latin or Devanagari; the default zip keeps every font.
- **Load numbers** in `docs/deploy.md` section 12 were measured per request on Windows `artisan serve` (one request at a time, no OPcache); re-measure on the real host with `lms:load-fixture` and `tools/loadtest/run.php`.
- **Still manual before go-live:** the browser pass was Chrome only; check the certificate preview tab and lesson full screen in Edge, Firefox and Safari on the real host.

## Phase 8 decisions

Specs: `specs/2026-12-28-lesson-quizzes-and-question-upload-design.md` and `specs/2026-12-28-home-page-catalogue-design.md`.

### Lesson quizzes (owner)
- Any lesson can have a quiz, in addition to the course quiz. A lesson "has a quiz" when it has at least one question that is not deleted.
- Two switches per lesson quiz, both off by default: **Must pass to move on** (later lessons and the course quiz stay locked) and **Must pass for the certificate**. Only the department admin and super admin can change them; assigned faculty edit the questions and other settings and see the switches read-only. Changes are audited.
- Teachers upload questions from an Excel template (.xlsx or .csv, up to 500 rows) into a course or lesson quiz. One bad row means nothing is saved, and every bad row is listed.
- A department admin or super admin can reset one student's attempts on one lesson quiz (kept as history; owner's default when asked, can be widened later). An enrolment reset also resets lesson quiz attempts.

### Lesson quizzes (builder calls)
- Lesson quizzes share the course quiz tables (`questions.lesson_id`, `quiz_attempts.lesson_id`; null means course quiz). The course quiz, its score and the certificate score are unchanged.
- Switches and new lesson quizzes are read live, with two limits: a student who has already unlocked the course quiz is never locked out of it again, and a later lesson they already completed stays open. "Must pass for the certificate" applies to every certificate not yet issued; issued certificates never change.
- Only the per-lesson results page reports lesson quizzes; the learners report and Excel export have no lesson quiz columns.
- `lms:doctor` and System health check outbound HTTPS to `www.youtube.com` (a missing CA bundle caused the YouTube error seen on the dev PC).

### Home page (owner)
- "Catalogue first": search, live numbers, Just added (published in the last 30 days), departments, all courses, certificate check. Teachers' names are shown.

### Home page (rules and builder calls)
- Public page: published courses of active departments only; no drafts, archived courses or student data. Server-rendered, so search and filter work without JavaScript. Sections are cached for up to a minute.
- `courses.published_at` is set at first publication. For older courses the migration takes the first `course.published` audit entry, else the creation date (never `updated_at`, which would mark edited old courses as new).
- There is no dark theme: Tailwind uses `darkMode: 'class'`, so framework views such as pagination don't follow the device's dark mode.

### Known effects (from the final review)
- A student who has watched every lesson but not passed a gating lesson quiz shows Progress 100% and Status "In progress" in the learners report and export, and is not counted as completed on the dashboard or in the weekly summary. This is intended: the course isn't finished until the gate is passed.

### Open for the owner (not judged in review)
- Faculty can lift a department admin's gate or certificate requirement by deleting all of a lesson's questions (or the lesson).
- A switch set on a lesson with no questions takes effect when the first question is added.
- A lesson quiz with no pass mark of its own follows the course's pass mark, including later changes (attempts already made keep the mark they were taken with).

### Build rulings
- Independent tasks were built in parallel lane worktrees; clashes (routes, covered routes) were merged at cherry-pick.
- To save time, the upload (course quiz first) and the health check started before the lesson quiz schema was in, and results/reset started while gating was still under review; the lesson upload was wired afterwards.
- Minor findings from the first task were folded into the next two tasks in the same lane.
- The publish-date backfill was changed from the planned `updated_at` to the audit entry, else creation date (some old courses may miss a NEW badge).
- The narrower wording of the "lesson quiz required" message was accepted: the lock is the same and the message is more accurate.

## Phase 8 deferred minor findings (fine to defer, per final review)

Polish and performance at class size.
- The lesson results page's summary cards and Attempts table include attempts discarded by a reset, so they can disagree with the Students tab (course results behave the same after an enrolment reset).
- The lesson quiz Students tab has no paging or search.
- The quiz stat cards and switch markup are duplicated across views.
- Gate queries repeat within a request (course page, lesson page, heartbeat); memoise only if load tests show a need.
- A lesson attempt flipped to passed by an interrupted re-grade is picked up at the student's next course or lesson page view, not by the re-run.

## Course dates and lesson order (2026-12-29)

### Course dates (owner)
- Every course has start and end dates, required on create and on the next edit; older courses run with no limit until dates are added. Dates are calendar days in Asia/Kolkata, and the end date counts in full.
- Students can enrol before the start; lessons and quizzes open on the start date.
- After the end there is no enrolment (the catalogue shows Closed), enrolled students lose access to lessons, quizzes and notes, and no certificate is issued unless they passed on or before the end date. Certificates already issued stay valid. Extending the end date reopens access with progress kept.

### Lesson order (owner)
- In every course, a lesson must be finished (video watched or text marked read) and its quiz passed at the lesson's pass % (or the course's pass %) before the next lesson opens.
- The "Must pass to move on" and "Needed for the certificate" switches and the admin quiz-rules route were removed. The database columns are kept, unread. This replaces the Phase 8 decisions about those switches.

### Known edges
- A video that becomes unavailable blocks later lessons until staff replace it.
- If the final quiz is switched off after the end date, students who finished their lessons in time get no certificate (`passed_at` is stamped at the time of the switch).
