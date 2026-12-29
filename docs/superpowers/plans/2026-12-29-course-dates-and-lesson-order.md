# Course Dates and Strict Lesson Order Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Courses get a required start and end date that control enrolment, access and certificates, and every course makes students finish each lesson and pass its quiz before the next lesson opens.

**Architecture:** Two nullable `DATE` columns on `courses`, read through new `Course` methods that compare calendar days in `config('lms.schedule_timezone')`. The existing shared gates read them: `Course::isOpenForEnrolment()`, `QuizAttempts::availability()`, `LessonPlayerController::locked()`, and `CertificateIssuer::looksEligible()`. `LessonGates` is reworked so the blocker is the first lesson that is not done (completed, plus its quiz passed if it has one), with no per-lesson switches.

**Tech Stack:** Laravel 12, PHP 8.3, Pest, Blade + Alpine, Tailwind; MySQL 8.4 locally, MySQL 5.7 on the live server.

**Spec:** `docs/superpowers/specs/2026-12-29-course-dates-and-lesson-order-design.md`

## Global Constraints

- PHP: `/c/Users/EASEE/AppData/Local/Microsoft/WinGet/Packages/PHP.PHP.8.3_Microsoft.Winget.Source_8wekyb3d8bbwe/php.exe`. Tests use DB `college_lms_test` on 127.0.0.1:3307 as root. **Never** run `migrate:fresh` or `db:seed` on the dev DB `college_lms`.
- When working in a git worktree, `vendor` must be a real copy, never a junction.
- Tests never send real email or HTTP: use `Mail::fake()`, `Notification::fake()`, `Http::fake()`, `Storage::fake()`.
- Migrations must be additive, safe to re-run (check each column with `Schema::hasColumn`), and valid on MySQL 5.7.
- Course dates are calendar days in `config('lms.schedule_timezone')` (default `Asia/Kolkata`). The end date counts in full, up to 23:59:59 IST.
- A course with null dates behaves exactly as before for dates: always started, never ended.
- Do not drop `lessons.quiz_gates_next` or `lessons.quiz_required_for_certificate`. Stop reading them.
- Use the existing Blade components and badge classes (`badge-orange`, `badge-neutral`, `x-stat-card`, the `status` / `status_tone` flash). Add no new UI primitives.
- Student-facing message texts (use them verbatim):
  - Before the start date: `Lessons open on {d M Y}.`
  - After the end date: `This course ended on {d M Y}.`
  - Enrolment closed: `Enrolment for this course closed on {d M Y}.`
  - Lesson not finished: `Finish “{lesson}” to unlock this lesson.`
  - Lesson quiz not passed: `Pass the quiz in “{lesson}” to unlock this lesson.`
- Full suite (`php artisan test`) must pass before merge. Baseline: 1019 passed.

## Review Focus

1. **Midnight IST boundary.** At 2026-03-31 18:29:59 UTC a course ending 2026-03-31 is still running; at 18:30:00 UTC it has ended. Tested in Task 1.
2. **A certificate that failed at pass time is healed after the end date.** If `passed_at` is on or before the end, the certificate must still be issued when the course page is opened after the end. Tested in Task 4.
3. **A student partway through a live course.** Finished lessons stay open even when an earlier lesson's quiz is unpassed; only unfinished later lessons lock. Tested in Task 5.
4. **Extending the end date reopens access and keeps progress.** Tested in Task 4.
5. **A lesson with no questions needs only completion; a lesson whose quiz has used all its attempts unlocks after an admin lesson quiz reset.** Tested in Task 5.

---

### Task 1: Course date columns and Course date methods

**Files:**
- Create: `database/migrations/2026_12_29_000400_add_course_dates.php`
- Modify: `app/Models/Course.php` (fillable, casts, new methods, `isOpenForEnrolment`)
- Modify: `database/factories/CourseFactory.php` (add state `dated(string $start, string $end)`; default stays no dates)
- Test: `tests/Feature/Courses/CourseDatesTest.php`

**Interfaces:**
- Produces, on `Course`:
  - `starts_on` / `ends_on`: cast `'date:Y-m-d'`, fillable.
  - `hasStarted(?CarbonInterface $now = null): bool`
  - `hasEnded(?CarbonInterface $now = null): bool`
  - `isRunning(?CarbonInterface $now = null): bool`
  - `endsAt(): ?CarbonImmutable` (UTC instant of `ends_on` 23:59:59 in the schedule zone; null without an end date)
  - `startsAt(): ?CarbonImmutable` (UTC instant of `starts_on` 00:00 in the schedule zone)
  - `isOpenForEnrolment()` now also requires `! hasEnded()`.
  - `CourseFactory::dated(string $start, string $end)`

- [ ] **Step 1: Write failing tests** in `CourseDatesTest.php`:
  - `it('treats a course without dates as always running')`: `hasStarted()` true, `hasEnded()` false, `endsAt()` null.
  - `it('has started from midnight IST on the start date')`: with dates `2026-03-01`..`2026-03-31`, travel to `2026-02-28 18:29:59` UTC gives `hasStarted()` false; `2026-02-28 18:30:00` UTC gives true.
  - `it('ends after the whole end date in IST')`: `2026-03-31 18:29:59` UTC gives `hasEnded()` false; `2026-03-31 18:30:00` UTC gives true; `endsAt()->toDateTimeString()` equals `'2026-03-31 18:29:59'`.
  - `it('closes enrolment after the end date but not before the start')`: published course in an active department; before the start `isOpenForEnrolment()` is true; after the end it is false.
  - `it('adds the columns again safely')`: running the migration's `up()` a second time does not throw.
- [ ] **Step 2:** Run `php artisan test --filter=CourseDatesTest`. Expected: FAIL.
- [ ] **Step 3:** Write the migration. Add each column only if missing: `date('starts_on')->nullable()` and `date('ends_on')->nullable()`, after `status`. `down()` drops them. Then add the model methods and the factory state.
- [ ] **Step 4:** Run the filter again, then the full suite. Expected: PASS, with no other test changed.
- [ ] **Step 5: Commit:** `feat(courses): start and end dates on courses`

### Task 2: Admin course form, list and edit page show dates

**Files:**
- Modify: `app/Http/Requests/Admin/CourseRequest.php` (rules + messages)
- Modify: `app/Http/Controllers/Admin/CourseController.php` (store/update pass dates through, if fields are taken explicitly)
- Modify: `resources/views/admin/courses/_fields.blade.php`, `index.blade.php`, `edit.blade.php`
- Test: `tests/Feature/Courses/CourseDatesAdminTest.php`

**Interfaces:**
- Consumes: Task 1 `Course` methods.
- Produces: `Course::dateState(?CarbonInterface $now = null): string`, one of `'no_dates' | 'not_started' | 'running' | 'ended'`, used by admin and student views.

- [ ] **Step 1: Write failing tests:**
  - Creating a course without `starts_on` / `ends_on` fails validation on both fields.
  - `ends_on` before `starts_on` fails with an error on `ends_on`.
  - A start date in the past is accepted.
  - Updating an existing course with no dates also requires both dates.
  - A valid create stores both dates.
  - Faculty who can edit the course can set the dates.
  - The admin course list shows `Not started`, `Running`, `Ended` or `No dates` for courses in each state.
  - `dateState()` unit cases.
- [ ] **Step 2:** Run the tests. Expected: FAIL.
- [ ] **Step 3:** Add the rules `['required', 'date']` for `starts_on`, and `['required', 'date', 'after_or_equal:starts_on']` for `ends_on`. Add the messages `Choose the date the course starts.`, `Choose the date the course ends.` and `The end date can't be before the start date.` Add two `<input type="date">` fields labelled **Start date** and **End date**. Show the state badge and the dates in the list and on the edit page.
- [ ] **Step 4:** Run the tests. Fix existing tests that create or update courses through the form by adding valid dates to their payloads; do not loosen the rule. Then run the full suite. Expected: PASS.
- [ ] **Step 5: Commit:** `feat(courses): admins set course start and end dates`

### Task 3: Catalogue, public preview and enrolment respect the dates

**Files:**
- Modify: `resources/views/student/catalogue/index.blade.php` (card shows `Starts {d M Y}` or `Closed`; no Enrol button when ended)
- Modify: `app/Http/Controllers/CoursePreviewController.php` and its view (dates shown; closed text instead of the enrol call to action when ended)
- Modify: `app/Http/Controllers/Student/EnrollmentController.php` (`show` for a non-enrolled student of an ended published course renders the closed message instead of a 404; `store` refuses with a redirect and the flash `Enrolment for this course closed on {d M Y}.`)
- Modify: `app/Models/Course.php` (`scopeCatalogue` keeps ended courses; unchanged if it already does)
- Test: `tests/Feature/Courses/CourseDatesEnrolmentTest.php`

**Interfaces:**
- Consumes: Task 1 (`hasEnded`, `isOpenForEnrolment`) and Task 2 (`dateState`).

- [ ] **Step 1: Write failing tests:**
  - An ended course is listed in the catalogue with `Closed` and no enrol form.
  - A not-started course shows `Starts 01 Mar 2026` and can be enrolled in.
  - A POST to enrol in an ended course creates no enrolment and redirects with the closed message.
  - A non-enrolled student's GET of an ended course returns 200 with the closed message.
  - The public preview of an ended course shows the closed text and no enrol link.
  - A course without dates is unchanged.
- [ ] **Step 2:** Run the tests. Expected: FAIL.
- [ ] **Step 3:** Implement.
- [ ] **Step 4:** Run the tests and the full suite. Expected: PASS.
- [ ] **Step 5: Commit:** `feat(courses): enrolment closes after the end date`

### Task 4: Enrolled students: no lessons before the start, no access or certificate after the end

**Files:**
- Modify: `app/Http/Controllers/Student/LessonPlayerController.php` (`locked()` checks the dates first: show/read redirect to the course page with the flash; `progress` returns 423 JSON `{message}`)
- Modify: `app/Services/Quiz/QuizAttempts.php`:
  - `availability()` returns reason `'not_started'` or `'ended'` before the other checks, after `'draft'`.
  - `save()` and `submit()` refuse an attempt whose course has ended at `$now`: no answers stored, no grading, and the attempt stays as it was.
- Modify: `app/Services/Quiz/QuizAvailability.php` (`message()` for `'not_started'` and `'ended'`, using the global message texts)
- Modify: `app/Http/Controllers/Student/QuizAttemptController.php`:
  - `show`, `save` and `submit` send an ended course back to the course page with the ended message.
  - `save` returns 423 JSON.
- Modify: `app/Services/Certificates/CertificateIssuer.php` (`looksEligible()` requires `passed_at <= course->endsAt()` when there is an end date)
- Modify: `resources/views/student/courses/show.blade.php` (top notice `Lessons open on …` or `This course ended on …`; after the end, hide the lesson links and quiz buttons but keep the certificate link)
- Modify: `resources/views/student/courses/index.blade.php` and `resources/views/student/dashboard.blade.php` (small `Starts …` / `Ended` badge, via `dateState()`)
- Test: `tests/Feature/Courses/CourseDatesAccessTest.php`

**Interfaces:**
- Consumes: Task 1, `dateState()` from Task 2.
- Produces: QuizAvailability reasons `'not_started'` and `'ended'`.

- [ ] **Step 1: Write failing tests:**
  - Before the start, an enrolled student:
    - opening a lesson is redirected with `Lessons open on …`;
    - progress POST returns 423;
    - mark read is refused;
    - course quiz start and lesson quiz start are both refused with the same message.
  - After the end: the same five actions are refused with `This course ended on …`.
  - An open attempt: saving or submitting after the end is refused and the attempt stays unsubmitted.
  - Passing on the last day issues a certificate. The issued certificate still downloads after the end.
  - Certificate healing after the end: when `passed_at` is before the end but no certificate was issued (no template at pass time, template added later), opening the course page after the end issues it.
  - The issuer refuses when `passed_at` is after `endsAt()`.
  - Extending `ends_on` reopens lessons, and the existing `lesson_progress` rows are untouched.
  - A course without dates is unchanged.
- [ ] **Step 2:** Run the tests. Expected: FAIL.
- [ ] **Step 3:** Implement. The date check comes first in `LessonPlayerController::locked()`, so every lesson action shares it.
- [ ] **Step 4:** Run the tests and the full suite. Expected: PASS.
- [ ] **Step 5: Commit:** `feat(courses): course dates control lesson, quiz and certificate access`

### Task 5: Strict lesson order for every course

**Files:**
- Modify: `app/Services/Quiz/LessonGates.php`
- Modify: `app/Services/Quiz/QuizAttempts.php` (the `lessons_incomplete` / `lesson_quiz_required` branch uses the new blocker)
- Modify: `app/Http/Controllers/Student/LessonPlayerController.php` (`lockedMessage()` names the lesson or its quiz)
- Modify: `app/Http/Controllers/Admin/LessonQuizController.php`:
  - stop validating and saving `quiz_gates_next` and `quiz_required_for_certificate`;
  - drop the "gate turned off" audit and catch-up logic that depends on them, keeping any completion catch-up still needed after a quiz change.
- Modify these views to remove the two switches and their badges and notes:
  - `resources/views/admin/lessons/quiz.blade.php`
  - `resources/views/admin/lessons/edit.blade.php`
  - `resources/views/admin/courses/edit.blade.php`
  - `resources/views/student/courses/show.blade.php`
  - `resources/views/student/lessons/_quiz.blade.php`
- On the admin lesson quiz page, add the line `Students must pass this quiz to open the next lesson.`
- Test: `tests/Feature/Quiz/LessonOrderTest.php`; update `tests/Feature/Quiz/LessonGatesTest.php` and the other tests that set the switches.

**Interfaces:**
- `LessonGates`, new or changed:
  - `firstNotDone(Enrollment $e): ?Lesson` (new): the first lesson in course order that is not completed, or whose quiz (it has questions) is not passed.
  - `blockingLesson(Enrollment $e, Lesson $target): ?Lesson`: returns `firstNotDone`'s lesson if it comes before `$target` and `$target` is not completed.
  - `locks(Enrollment $e): array<int, Lesson>`: same rule, for every lesson.
  - `allGatesPassed(Enrollment $e): bool`: every lesson with questions is passed.
  - `firstUnpassedGate(Enrollment $e): ?Lesson`: the first lesson with questions that is not passed. Keep the name, since callers use it.
  - `firstUnpassedForCertificate(Enrollment $e): ?Lesson`: same as `firstUnpassedGate`.
  - `certificateQuizzesPassed(Enrollment $e): bool`
- `LessonPlayerController::lockedMessage(Enrollment $e, Lesson $blocker): string` returns:
  - the "Finish" message when the blocker is not completed;
  - the "Pass the quiz" message otherwise.

  Update its callers.

- [ ] **Step 1: Write failing tests** in `LessonOrderTest.php`:
  - Three text lessons. Lesson 2 is locked until lesson 1 is marked read, with the message `Finish “L1” to unlock this lesson.`
  - Lesson 1 has a quiz:
    - after marking it read, lesson 2 is still locked with `Pass the quiz in “L1” to unlock this lesson.`;
    - passing at the lesson's `quiz_pass_percent` unlocks it;
    - a score below that pass mark does not unlock it.
  - Without its own pass mark, the lesson quiz uses the course pass mark.
  - A lesson with no questions needs only completion.
  - A student who already completed lesson 3 can open it even while lesson 1's quiz is unpassed (live mid-course students).
  - Course completion (`completed_lessons_at`) waits for every lesson quiz to pass, even with both old switch columns false in the DB.
  - The course final quiz is refused until every lesson is done.
  - With max attempts used up and the quiz unpassed, the next lesson is locked; after an admin lesson quiz reset, a new attempt that passes unlocks it.
  - Reordering lessons moves the lock.
  - The admin lesson quiz page no longer shows "Must pass to move on" or "Needed for the certificate", and shows the new line.
- [ ] **Step 2:** Run the tests. Expected: FAIL.
- [ ] **Step 3:** Implement. Then fix the existing tests that relied on lessons opening freely or on the switches. Change the test setup (complete earlier lessons, pass quizzes); do not weaken the behaviour under test. In the report, list each existing test you changed and why.
- [ ] **Step 4:** Run the full suite. Expected: PASS.
- [ ] **Step 5: Commit:** `feat(lessons): finish each lesson and pass its quiz to open the next`

### Task 6: Docs and changelog

**Files:**
- Modify:
  - the repo's user-facing docs on courses and lessons (look for `docs/` guides that mention "Must pass to move on" or course creation, and update them);
  - `CHANGELOG.md` if the repo has one.

- [ ] **Step 1:** `grep -rn "Must pass to move on\|Needed for the certificate" docs resources` finds nothing outside the spec, the plan and history.
- [ ] **Step 2:** Run the full suite once more. Expected: PASS.
- [ ] **Step 3: Commit:** `docs: course dates and lesson order`
