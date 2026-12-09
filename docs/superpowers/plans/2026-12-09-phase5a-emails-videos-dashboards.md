# Phase 5A: Emails, Video Re-check and Dashboards Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Send every system email through the database queue run by the scheduler, email students when a certificate is issued, re-check lesson videos daily and warn department admins, add an optional weekly summary, and turn the staff dashboard into a real report.

**Architecture:** Laravel Notifications implementing `ShouldQueue` on the existing `database` queue. `routes/console.php` schedules `queue:work --stop-when-empty` every minute plus two artisan commands (`lms:recheck-videos`, `lms:weekly-summary`), so shared hosting needs only one cron line (`schedule:run`). Dashboard numbers move out of Blade `@php` into a `DashboardStats` service built on the existing `LearnerReport`.

**Tech Stack:** PHP 8.3, Laravel 12, Blade + Alpine, Pest, MySQL (dev 127.0.0.1:3307).

**Spec:** `docs/2026-11-20-college-lms-design.md` §6 (video re-check), §11 (notifications), §12 (dashboard screens), §14 (hosting constraints), §17 phase 5. Plan 5B (Appearance + mobile polish) follows this one; email branding beyond the college name belongs to 5B.

## Global Constraints

- **No long-running worker, Redis or Node at runtime.** The database queue is processed by `schedule:run` from cron every minute (§14). Certificate PDFs stay rendered inside the passing request; only the email is queued.
- **Schedule:** `queue:work --stop-when-empty --max-time=50 --tries=3` every minute, `withoutOverlapping()`; `lms:recheck-videos` daily at `02:00`; `lms:weekly-summary` Mondays at `08:00`. All schedule times are in `config('lms.schedule_timezone')` = env `SCHEDULE_TIMEZONE`, default `Asia/Kolkata`.
- **Every notification class implements `ShouldQueue`** and sets `$afterCommit = true`, so nothing is sent for a rolled-back transaction. Exception: the settings "Send test email" sends synchronously so the admin sees the result.
- **SMTP lives in `.env` only** (`MAIL_*`); no SMTP password is ever stored in the database or shown on screen. The settings page shows the current mailer name and from-address read-only.
- **Email copy** uses `Settings::get('college_name')` as the sign-off (`->salutation('Regards, '.$college)`). No other branding in 5A.
- **Video status values:** `lessons.video_status` is `ok` or `unavailable` (§13). Only a definite answer from YouTube (HTTP 401, 403 or 404 from oEmbed) marks a lesson `unavailable`; timeouts, 429 and 5xx leave the status unchanged.
- **Flags warn, they don't block.** An unavailable video does not change completion rules or hide the lesson.
- **Scoping:** dashboard numbers use `Course::visibleTo($user)` (super admin: all; dept admin: own department; faculty: assigned courses), exactly like the learners pages.
- **Weekly summary** is off by default: setting `weekly_summary_enabled` (bool, default `false`), super admin toggles it on the settings page.
- **Tests:** `Notification::fake()` / `Queue::fake()` in every test that would send mail; no real mail leaves the machine (`MAIL_MAILER=log` in dev, `array` in tests).

## Review Focus

1. **A transient YouTube failure (timeout, 429, 500) must not flag a healthy video or email admins.** Test in Task 3.
2. **The same unavailable video must not email every day.** Only an `ok → unavailable` transition notifies; one email per department per run lists all newly flagged lessons. Test in Task 3.
3. **A failed certificate render or rolled-back issue must not email "your certificate is ready".** Test in Task 2 (`afterCommit`, render failure → nothing sent).
4. **A department admin's dashboard must never count another department's enrolments**, and faculty see only assigned courses. Test in Task 4.
5. **Queued set-password emails:** creating staff/students must still succeed and say the email was queued when the mailer is down at send time; the queue retries 3 times. Test in Task 1 (a dispatch that throws still shows the warning).

## File Structure

- `config/lms.php` — new: `schedule_timezone`.
- `routes/console.php` — the schedule.
- `app/Notifications/QueuedResetPassword.php` — new; `app/Models/User.php` uses it.
- `app/Notifications/AccountApproved.php` — becomes queued.
- `app/Notifications/CertificateIssued.php` — new.
- `app/Services/Video/VideoUnavailableException.php` — new; thrown by `YouTubeVideoMetadata`.
- `app/Console/Commands/RecheckVideos.php`, `app/Notifications/VideosUnavailable.php` — new.
- `database/migrations/2026_12_09_000100_add_video_checked_at_to_lessons_table.php` — new.
- `app/Services/DashboardStats.php` — new; `resources/views/admin/dashboard.blade.php` rewritten to use it.
- `app/Console/Commands/SendWeeklySummary.php`, `app/Notifications/WeeklySummary.php` — new.
- `app/Http/Controllers/Admin/SettingsController.php`, `resources/views/admin/settings/edit.blade.php` — weekly toggle, mail status, test email.
- Tests under `tests/Feature/Notifications/` and `tests/Feature/Admin/DashboardTest.php`.

---

### Task 1: Queue foundation, schedule, queued account emails, test email

**Files:**
- Create: `config/lms.php`, `app/Notifications/QueuedResetPassword.php`, `tests/Feature/Notifications/QueuedAccountEmailsTest.php`
- Modify: `routes/console.php`, `app/Models/User.php`, `app/Notifications/AccountApproved.php`, `app/Http/Controllers/Admin/SettingsController.php`, `resources/views/admin/settings/edit.blade.php`, `routes/web.php` (POST `admin.settings.test-email`), `.env.example` (`SCHEDULE_TIMEZONE=Asia/Kolkata`, `MAIL_FROM_ADDRESS` comment), `app/Http/Controllers/Admin/StaffController.php` + `app/Services/StudentImporter.php` (success copy says "queued"), existing tests that assert `ResetPassword::class` (`tests/Feature/Admin/StaffTest.php`, `StudentImportTest.php`, `tests/Feature/Auth/PasswordResetTest.php`) → assert `QueuedResetPassword::class`.

**Interfaces:**
- Produces: `App\Notifications\QueuedResetPassword extends Illuminate\Auth\Notifications\ResetPassword implements ShouldQueue` (uses `Queueable`, `$afterCommit = true`); `User::sendPasswordResetNotification($token)` notifies with it. `config('lms.schedule_timezone')`. Route `admin.settings.test-email` (super admin only).

- [ ] **Step 1: Write the failing tests** in `QueuedAccountEmailsTest.php`:
  - `it('queues the set-password email for new staff')`: `Notification::fake()`; super admin posts to `admin.staff.store`; `Notification::assertSentTo($user, QueuedResetPassword::class)`; `expect(new QueuedResetPassword('t'))->toBeInstanceOf(ShouldQueue::class)`; session `status` contains `queued`.
  - `it('queues the approval email')`: approve a pending student; `Notification::assertSentTo($u, AccountApproved::class)` and `AccountApproved` is `ShouldQueue`.
  - `it('schedules the queue worker and the jobs')`: `$events = collect(app(Schedule::class)->events())`; assert one event whose `command` contains `queue:work` with `--stop-when-empty`, expression `* * * * *`; one containing `lms:recheck-videos` with expression `0 2 * * *`; one containing `lms:weekly-summary` with expression `0 8 * * 1`; each `timezone` equals `'Asia/Kolkata'`. (The two commands are registered by Tasks 3 and 5; until then assert only the worker — Tasks 3 and 5 extend this test.)
  - `it('sends a test email to the super admin and reports failure')`: `Notification::fake()` is not used here; `Mail::fake()`; super admin posts `admin.settings.test-email` → redirect with `status`; `Mail::assertSent` (or assert the on-demand notification) to the admin's email. With `config(['mail.default' => 'failing'])` and a mailer that throws (`Mail::shouldReceive('raw')->andThrow(new RuntimeException('x'))` or equivalent), the redirect carries a `warning` that names no secret. A dept admin gets 403.
- [ ] **Step 2: Run** `php artisan test --filter=QueuedAccountEmailsTest` — expect FAIL.
- [ ] **Step 3: Implement.** `config/lms.php` returns `['schedule_timezone' => env('SCHEDULE_TIMEZONE', 'Asia/Kolkata')]`. In `routes/console.php`: `Schedule::command('queue:work --stop-when-empty --max-time=50 --tries=3')->everyMinute()->withoutOverlapping()->timezone(config('lms.schedule_timezone'));`. Settings page: a read-only "Email" card showing `config('mail.default')` and `config('mail.from.address')`, and a "Send test email" button (sends synchronously to the signed-in super admin, subject "Test email from {college}", catches `Throwable`, reports it, shows a warning). Update existing tests that asserted `ResetPassword::class`.
- [ ] **Step 4: Run** the focused test, then `php artisan test` — expect all PASS.
- [ ] **Step 5: Commit** `git commit -m "feat(mail): queued account emails, scheduler and test email"`

---

### Task 2: Certificate issued email

**Files:**
- Create: `app/Notifications/CertificateIssued.php`, `tests/Feature/Notifications/CertificateIssuedTest.php`
- Modify: `app/Services/Certificates/CertificateIssuer.php` (notify after `certificate.issued` and `certificate.reissued` audits, inside the transaction — `afterCommit` defers the send)

**Interfaces:**
- Consumes: `CertificateIssuer::issueIfEligible(Enrollment, ?CarbonInterface): ?Certificate`, `reissue(Certificate, User): Certificate`; route `student.certificates.download` and `student.certificates.index`.
- Produces: `App\Notifications\CertificateIssued(Certificate $certificate, bool $reissued = false)` — queued, `$afterCommit = true`.

- [ ] **Step 1: Write the failing tests:**
  - `it('emails the student when a certificate is issued')`: `Notification::fake()`; a passing enrolment; `issueIfEligible`; `Notification::assertSentTo($student, CertificateIssued::class, fn ($n) => $n->certificate->is($cert) && ! $n->reissued)`. The mail (`$n->toMail($student)`) has subject `Your certificate for {course title}`, an action URL equal to `route('student.certificates.download', $cert)`, and a line containing the certificate number.
  - `it('emails the reissued certificate')`: reissue → sent with `reissued === true`, subject `Your certificate for {course title} has been reissued`.
  - `it('sends nothing when rendering fails')`: mock `CertificateRenderer::render` to throw; `issueIfEligible` returns null; `Notification::assertNothingSent()`.
  - `it('does not email again on self-heal of an existing certificate')`: second `issueIfEligible` returns the active certificate; still exactly one notification.
- [ ] **Step 2: Run** `php artisan test --filter=CertificateIssuedTest` — expect FAIL.
- [ ] **Step 3: Implement** the notification (mail only; lines: certificate number, score `score_marks (score_percent)` from the snapshot, "You can also find it under My certificates." with `route('student.certificates.index')`; salutation per Global Constraints) and the two `notify()` calls in the issuer.
- [ ] **Step 4: Run** focused, then full suite — PASS.
- [ ] **Step 5: Commit** `git commit -m "feat(mail): email the student when a certificate is issued or reissued"`

---

### Task 3: Daily video re-check

**Files:**
- Create: `app/Services/Video/VideoUnavailableException.php`, `app/Console/Commands/RecheckVideos.php`, `app/Notifications/VideosUnavailable.php`, `database/migrations/2026_12_09_000100_add_video_checked_at_to_lessons_table.php`, `tests/Feature/Notifications/RecheckVideosTest.php`
- Modify: `app/Services/Video/YouTubeVideoMetadata.php` (throw `VideoUnavailableException` for 401/403/404, same messages), `app/Models/Lesson.php` (`video_checked_at` datetime cast; `scopeVideoUnavailable`), `routes/console.php`, `resources/views/admin/courses/edit.blade.php` (lesson row badge `badge-rose` "Video unavailable"), `resources/views/student/lessons/show.blade.php` (an `alert-warning` above the player: "This video is currently unavailable on YouTube. Your department has been told."), `tests/Feature/Notifications/QueuedAccountEmailsTest.php` (assert the `0 2 * * *` event)

**Interfaces:**
- Consumes: `App\Services\Video\VideoMetadata::lookup(string): VideoInfo` (bound in the container; fake it in tests with a stub class).
- Produces: `VideoUnavailableException extends VideoLookupException`; artisan `lms:recheck-videos`; `Lesson::scopeVideoUnavailable(Builder)`; `App\Notifications\VideosUnavailable(Department $department, Collection $lessons)` (queued). Task 4 uses `Lesson::videoUnavailable()`.

- [ ] **Step 1: Write the failing tests** (bind a stub `VideoMetadata` whose `lookup` returns or throws per video id):
  - `it('flags a video YouTube reports missing and emails the department admins once')`: lesson `ok`; stub throws `VideoUnavailableException`; run `lms:recheck-videos`; lesson `video_status === 'unavailable'`, `video_checked_at` set; `Notification::assertSentTo($deptAdmin, VideosUnavailable::class)` listing the lesson; run again → still one notification in total.
  - `it('leaves the status alone when YouTube cannot be reached')`: stub throws plain `VideoLookupException` → status stays `ok`, nothing sent, `video_checked_at` unchanged.
  - `it('clears the flag when the video is back, without email')`: lesson `unavailable`; stub returns `VideoInfo` → `ok`, nothing sent.
  - `it('looks each video id up once and sends one email per department')`: two lessons in two courses of PHAR share an id, one ANAT lesson unavailable → stub called once per distinct id; PHAR admins get one email with 2 lessons, ANAT admins one with 1.
  - `it('emails super admins when the department has no admin')`.
  - `it('shows the flag to staff and a notice to students')`: course edit page shows "Video unavailable"; the student lesson page shows the notice text.
- [ ] **Step 2: Run** `php artisan test --filter=RecheckVideosTest` — expect FAIL.
- [ ] **Step 3: Implement.** Migration adds nullable `video_checked_at` timestamp after `video_status` (guarded `if (! Schema::hasColumn(...))`; reversible). Command: lessons with a video, grouped by `youtube_video_id`, chunked; one lookup per id; `usleep(200_000)` between lookups (skip the sleep when `app()->runningUnitTests()`); on `VideoInfo` set `ok` + `video_checked_at`; on `VideoUnavailableException` set `unavailable` + `video_checked_at`, and collect lessons that changed from `ok`; on other `VideoLookupException` skip. After the loop, group newly flagged lessons by course department and notify that department's active dept admins (`role = dept_admin`, active), else active super admins. Mail: subject `Videos unavailable in {department name}`, one line per lesson `"{course title} – {lesson title}"` with `route('admin.lessons.edit', $lesson)` (use the existing lesson edit route name), and a line advising to set the YouTube video to Public or Unlisted or replace the link. Print a one-line summary (`checked N, flagged N, cleared N, skipped N`). Schedule `lms:recheck-videos` daily at 02:00 `withoutOverlapping()`, schedule timezone.
- [ ] **Step 4: Run** focused, then full suite — PASS. Run `php artisan migrate` on the test DB only via the suite (never `migrate:fresh` on dev).
- [ ] **Step 5: Commit** `git commit -m "feat(videos): daily YouTube re-check with flags and department emails"`

---

### Task 4: Staff dashboard

**Files:**
- Create: `app/Services/DashboardStats.php`, `tests/Feature/Admin/DashboardTest.php`
- Modify: `resources/views/admin/dashboard.blade.php` (replace the `@php` queries and the "Coming next / Roadmap" card), `routes/web.php` only if the dashboard needs a controller (preferred: `Route::get('/', AdminDashboardController::class)` with `app/Http/Controllers/Admin/DashboardController.php`)

**Interfaces:**
- Consumes: `new LearnerReport(Course::visibleTo($user))` → `summary(): array` (keys `total`, `completed`, `passed_quiz`, `in_progress`, `students`, `by_department`) and `courses(): Collection` (`learners_count`, `completed_count`, `lessons_count`); `Lesson::videoUnavailable()`; `Certificate::active()`.
- Produces: `DashboardStats::for(User $user): array` with keys `enrolments`, `new_enrolments_7d`, `completed`, `passed`, `pass_rate` (int % or null), `certificates`, `flagged_lessons` (Collection of Lesson with `course`), `top_courses` (≤ 8, by learners desc, each with `learners_count`, `completed_count`, `passed_count`), plus the existing people counts (`students`, `faculty`, `dept_admins`, `departments`, `pending`) with today's scoping rules.

**Definitions:** `pass_rate` = submitted quiz attempts that passed ÷ submitted attempts, over the visible courses, counting only current-cycle attempts (`QuizAttempt` after-reset scope); null when there are none. `certificates` = `Certificate::active()` for visible courses.

- [ ] **Step 1: Write the failing tests:**
  - `it('counts only the dept admin’s own department')`: PHAR and ANAT courses with enrolments, completions, passes, an active and a revoked certificate; PHAR admin's `DashboardStats::for` returns PHAR-only numbers (exact values) and `certificates` excludes the revoked one.
  - `it('limits faculty to assigned courses')`.
  - `it('computes the pass rate from current attempts')`: 3 submitted (2 passed) + 1 before `attempts_reset_at` → `67`; none → `null`.
  - `it('lists flagged videos on the dashboard')`: GET `admin.dashboard` as PHAR admin shows the unavailable lesson's title with a link to its edit page and not ANAT's; the "Roadmap" text is gone.
  - `it('shows the top courses table linking to learners')`: link to `route('admin.courses.learners', $course)`.
- [ ] **Step 2: Run** `php artisan test --filter=DashboardTest` — expect FAIL.
- [ ] **Step 3: Implement** the service and view: existing stat cards row (keep tones), a second row Enrolments / Completed / Pass rate / Certificates issued, a "Videos need attention" card (`alert-warning` list; hidden when empty), a "Courses" table (title, department badge, learners, completed, passed, link), quick actions kept.
- [ ] **Step 4: Run** focused, then full suite — PASS; `npm run build`.
- [ ] **Step 5: Commit** `git commit -m "feat(dashboard): staff dashboard with completions, pass rate and flagged videos"`

---

### Task 5: Optional weekly summary and Phase 5A notes

**Files:**
- Create: `app/Console/Commands/SendWeeklySummary.php`, `app/Notifications/WeeklySummary.php`, `tests/Feature/Notifications/WeeklySummaryTest.php`
- Modify: `app/Support/SettingsStore.php` (`'weekly_summary_enabled' => false` in DEFAULTS), `SettingsController` + settings view (checkbox "Email department admins a weekly summary", audited with the other settings), `routes/console.php` (Mondays 08:00), `QueuedAccountEmailsTest` (assert `0 8 * * 1`), `docs/superpowers/phase1-followups.md` ("Phase 5A decisions")

**Interfaces:**
- Consumes: `DashboardStats` definitions (same pass-rate rule), `Lesson::videoUnavailable()`.
- Produces: artisan `lms:weekly-summary`; `App\Notifications\WeeklySummary(Department $department, array $figures)` queued.

- [ ] **Step 1: Write the failing tests:**
  - `it('sends nothing while the summary is switched off')`.
  - `it('emails each department admin their department’s last seven days')`: setting on; travel to a Monday 08:00; PHAR has 3 enrolments in the window and 1 older, 2 completions, 1 pass, 2 submitted attempts → figures `new_enrolments 3`, `completed 2`, `passed 1`, `pass_rate 50`, plus `flagged_videos` count; ANAT admin gets ANAT figures only.
  - `it('skips a department with no activity and no flagged videos')`.
  - `it('lets only the super admin switch it on')`: settings update with `weekly_summary_enabled=1` by super admin saves `true` and writes the `settings.updated` audit; dept admin → 403.
- [ ] **Step 2: Run** `php artisan test --filter=WeeklySummaryTest` — expect FAIL.
- [ ] **Step 3: Implement.** Window = the 7 days ending at the command's run time. Mail subject `Weekly summary for {department name}`, one line per figure, action "Open dashboard" → `route('admin.dashboard')`. Docs: "Phase 5A decisions" — queue via scheduler and the single cron line `* * * * * php /path/artisan schedule:run`, SMTP in `.env` only with the test-email button, definite-404 rule for flags and one email per transition, pass-rate definition, weekly summary off by default, email branding in 5B.
- [ ] **Step 4: Run** focused, full suite and `npm run build` — PASS.
- [ ] **Step 5: Commit** `git commit -m "feat(mail): optional weekly department summary and phase 5A notes"`
