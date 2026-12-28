# Phase 8: Lesson quizzes, question upload, catalogue home page — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Quizzes on any lesson with two department-admin switches (must pass to move on / for the certificate), an Excel question upload for any quiz, a per-student lesson-quiz reset, a catalogue-style public home page, and an outbound-HTTPS health check.

**Architecture:** Lesson quizzes reuse the course quiz machinery: `questions.lesson_id` and `quiz_attempts.lesson_id` (null = course quiz), lesson quiz settings on `lessons`, and a `QuizDefinition` value object the quiz services read instead of the course directly. Gates live in one `LessonGates` service used by the player, the course quiz, course completion and certificate eligibility. The home page is a controller + `PublicCatalogue` query service rendering Blade with query-string search/filter.

**Tech Stack:** Laravel 12, PHP 8.3, Pest, Blade + Alpine, Tailwind tokens, PhpSpreadsheet (via maatwebsite/excel, already installed), MySQL 8.

**Spec:** `docs/superpowers/specs/2026-12-28-lesson-quizzes-and-question-upload-design.md`, `docs/superpowers/specs/2026-12-28-home-page-catalogue-design.md` (and `docs/2026-11-20-college-lms-design.md` §6–9 for the existing quiz/certificate rules).

## Global Constraints

- Tests on `college_lms_test` or a per-worktree `college_lms_test_<x>`; never migrate:fresh/seed the dev DB `college_lms`. New migrations must run cleanly on the dev DB with existing data (`php artisan migrate --force`).
- No real email or HTTP in tests (`Http::fake()`, `Mail::fake()`); the doctor's new HTTPS check must be faked in every test that runs `lms:doctor`.
- Shared hosting: no queue worker, Redis or Node at runtime.
- CSP is enforced: no inline `<script>` without the nonce, no `on*=` attributes (guard test `NoInlineHandlersTest`).
- Every new named route needs real rows in the permission matrix (`tests/Feature/Access/Matrix/*`, `covered-routes.php`); `RouteCoverageTest` fails otherwise.
- Course quiz behaviour is unchanged: score of record, attempts used, reports and certificate still come only from course quiz attempts (`lesson_id IS NULL`).
- Issued certificates never change because of later settings.
- Correct answers never reach the browser before submission (lesson quizzes included).
- Only dept admins of the course's department and super admins can change `quiz_gates_next`, `quiz_required_for_certificate`, or reset a lesson quiz; faculty get read-only switches.
- UI uses existing components/classes (`card`, `btn-*`, `badge-*`, `x-icon`, `x-stat-card`, theme tokens) and the existing admin/student layouts.
- Pint clean on touched PHP; `npm run build` passes; commits end with `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`.

## Review Focus

1. A lesson attempt leaking into course-quiz logic (attempts used, `passed_at`, score of record, results page, learner export, certificate) — Task 1 tests.
2. Gate on the **last** lesson: course completion must not unlock the course quiz while that gate is unpassed — Task 3.
3. Faculty posting the switches or the reset directly → 403, nothing changed — Tasks 2 and 4 (matrix rows).
4. Upload with one bad row among good ones → nothing saved, every bad row listed with its row number — Task 5.
5. Home page never shows drafts, archived courses or inactive departments, and search input can't break the query (`%`, `_`, quotes, 500 chars) — Task 6.

## Lanes (for parallel execution)

- Lane Q: Task 1 → Task 2 → Task 3 → Task 4 (sequential; shared quiz code).
- Lane H: Task 6 → Task 7 (independent; start at once).
- Lane U: Task 5 (start after Task 2 is integrated: needs `lesson_id` and the lesson quiz page).

---

### Task 1: Data model and QuizDefinition

**Files:**
- Create migration `database/migrations/2026_12_28_000100_add_lesson_quizzes.php`: `lessons` gets `quiz_pass_percent` (tinyint null), `quiz_questions_per_attempt` (smallint null), `quiz_shuffle` (bool default false), `quiz_time_limit_minutes`, `quiz_max_attempts`, `quiz_cooldown_hours` (smallint null), `quiz_show_answers` (string default `after_pass`), `quiz_gates_next` (bool default false), `quiz_required_for_certificate` (bool default false); `questions.lesson_id` and `quiz_attempts.lesson_id` nullable FK → lessons `cascadeOnDelete`, indexed with their parent id; new table `lesson_quiz_resets` (id, enrollment_id FK cascade, lesson_id FK cascade, reset_at timestamp, reset_by FK users nullOnDelete, timestamps, unique [enrollment_id, lesson_id]).
- Create `app/Services/Quiz/QuizDefinition.php`, `app/Models/LessonQuizReset.php`
- Modify: `app/Models/{Course,Lesson,Question,QuizAttempt,Enrollment}.php`, `app/Services/Quiz/{QuizAttempts,QuizRegrader,QuizAvailability}.php`, `app/Http/Controllers/Admin/{QuizController,QuestionController,QuizResultController}.php`, `app/Http/Controllers/Student/QuizAttemptController.php`, anything else reading `$course->questions()` or `$enrollment->attempts()` (grep both).
- Test: `tests/Feature/Quiz/LessonQuizModelTest.php`

**Interfaces:**
- Produces: `Course::questions()` = course quiz questions only (`whereNull('lesson_id')`); `Lesson::questions()` (ordered by position); `Lesson::hasQuiz(): bool` (≥1 non-deleted question); `Enrollment::attempts()` = course quiz attempts only (`whereNull('lesson_id')`), `currentAttempts()` unchanged on top of it; `Enrollment::lessonAttempts(Lesson $l): HasMany` (that lesson's attempts after both the enrolment reset and the `lesson_quiz_resets` cutoff for that pair).
- `final readonly class QuizDefinition` with `public Course $course; public ?Lesson $lesson;` and: `static forCourse(Course $c): self`, `static forLesson(Lesson $l): self`, `isLesson(): bool`, `questions(): HasMany`, `passPercent(): int` (lesson: `quiz_pass_percent` ?? course `passPercent()`), `questionsPerAttempt(): ?int`, `shuffle(): bool`, `timeLimitMinutes(): ?int`, `maxAttempts(): ?int`, `cooldownHours(): ?int`, `showAnswers(): ShowAnswers`, `attempts(Enrollment $e): HasMany` (course → `currentAttempts()`, lesson → `lessonAttempts($lesson)`), `title(): string` ("Course quiz" / lesson title).
- `QuizAttempts::availability(Enrollment $e, CarbonInterface $now, ?QuizDefinition $quiz = null)`, `start(Enrollment $e, CarbonInterface $now, ?QuizDefinition $quiz = null)`: null = course quiz (existing callers unchanged). New attempts store `lesson_id`. Submitting a passing **course** attempt sets `passed_at` as today; a passing **lesson** attempt never touches `passed_at`. The lesson-quiz unlock reason (`lesson_incomplete`: "Finish this lesson to unlock its quiz.") applies when the lesson's progress has no `completed_at`.
- `QuizAttempt::definition(): QuizDefinition` (from its `lesson_id`).

- [ ] **Step 1: Write failing tests** — lesson question not in `Course::questions()`; lesson attempt not in `Enrollment::attempts()/currentAttempts()/passingAttempt` and doesn't set `passed_at`; course quiz availability's `attemptsUsed` ignores lesson attempts; `QuizDefinition::forLesson` falls back to the course pass percent when `quiz_pass_percent` is null; lesson availability says `lesson_incomplete` until the lesson is complete, then `canStart`; a lesson attempt's snapshot/grading/regrade works like a course attempt; `lessonAttempts` respects a `lesson_quiz_resets` row; deleting a lesson removes its questions and attempts but leaves course attempts; the migration runs on a DB with existing course questions/attempts (all keep `lesson_id` null).
- [ ] **Step 2: Run → FAIL. Step 3: Implement. Step 4: `php artisan test` → all pass (existing quiz/certificate suites untouched and green).**
- [ ] **Step 5: Commit** `feat(quiz): lesson quiz data model and QuizDefinition`.

### Task 2: Lesson quiz builder for staff, switches for dept admins

**Files:**
- Create: `app/Http/Controllers/Admin/LessonQuizController.php` (edit, update settings, updateRules), `resources/views/admin/lessons/quiz.blade.php`
- Modify: `routes/web.php`, `app/Policies/CoursePolicy.php`, `app/Http/Controllers/Admin/QuestionController.php` + `QuestionRequest` (questions created under a lesson), `resources/views/admin/courses/edit.blade.php` (lesson list: "Quiz: N questions" / "Add quiz" link per lesson, badges "Must pass to move on" / "Needed for certificate"), `tests/Feature/Access/Matrix/*` + `covered-routes.php`
- Test: `tests/Feature/Quiz/LessonQuizAdminTest.php`

**Interfaces:**
- Routes (inside the admin group): `GET lessons/{lesson}/quiz` `admin.lessons.quiz.edit`; `PUT lessons/{lesson}/quiz` `admin.lessons.quiz.update` (settings, `can:update` course); `PUT lessons/{lesson}/quiz/rules` `admin.lessons.quiz.rules` (`quiz_gates_next`, `quiz_required_for_certificate`; `CoursePolicy::manageQuizRules`); `GET lessons/{lesson}/questions/create` `admin.lessons.questions.create`; `POST lessons/{lesson}/questions` `admin.lessons.questions.store`; `POST lessons/{lesson}/questions/reorder` `admin.lessons.questions.reorder`. Existing shallow `admin.questions.edit/update/destroy` serve lesson questions too (return to the lesson quiz page when `lesson_id` is set).
- `CoursePolicy::manageQuizRules(User $u, Course $c): bool` — super admin, or dept admin whose `department_id` equals the course's.
- Audit: `lesson_quiz.settings_updated`, `lesson_quiz.rules_changed` (details: old/new values).

- [ ] **Step 1: Failing tests** — faculty assigned to the course can open the lesson quiz page, add/edit/reorder lesson questions and save settings; faculty PUT to `rules` → 403 and values unchanged; dept admin of the department and super admin can save rules (audited); dept admin of another department → 403/404; the page shows the switches disabled with "Set by your department admin" for faculty; course quiz page still lists only course questions; settings validation mirrors `QuizSettingsRequest`.
- [ ] **Step 2–4: FAIL → implement → full suite incl. matrix green.**
- [ ] **Step 5: Commit** `feat(quiz): lesson quiz builder; gate switches for department admins`.

### Task 3: Student flow, gates and certificate rule

**Files:**
- Create: `app/Services/Quiz/LessonGates.php`
- Modify: `routes/web.php` (`POST lessons/{lesson}/quiz` `student.lessons.quiz.start`), `app/Http/Controllers/Student/{LessonPlayerController,QuizAttemptController,EnrollmentController}.php`, `app/Services/WatchTracker.php` (`refreshCourseCompletion`), `app/Services/Quiz/QuizAttempts.php` (course availability reason `lesson_quiz_required`; after a passing lesson attempt: refresh course completion and call `CertificateIssuer::issueIfEligible`), `app/Services/Certificates/CertificateIssuer.php` (`looksEligible`), `app/Models/Enrollment.php` (`scopeAwaitingCertificate`), views `student/lessons/show.blade.php`, `student/courses/show.blade.php`, quiz attempt/result views (back link to the lesson for lesson attempts), matrix files.
- Test: `tests/Feature/Quiz/LessonGatesTest.php`

**Interfaces:**
- `LessonGates::blockingLesson(Enrollment $e, Lesson $target): ?Lesson` — the first lesson before `$target` (course order) with `quiz_gates_next` on, a quiz, and no passing `lessonAttempts`; null if `$target` was already completed by this student.
- `LessonGates::allGatesPassed(Enrollment $e): bool` — every gating lesson quiz passed.
- `LessonGates::certificateQuizzesPassed(Enrollment $e): bool` — every lesson with `quiz_required_for_certificate` on and a quiz has a passing `lessonAttempts`.
- Course quiz availability: reason `lesson_quiz_required` (message "Pass the quiz in “<lesson>” to unlock the course quiz.") when `completed_lessons_at` is null and a gate is unpassed; never re-locks once `completed_lessons_at` is set. `refreshCourseCompletion` does not set `completed_lessons_at` while `allGatesPassed` is false.
- Player: `show`, `progress`, `read` on a blocked lesson → redirect to the course page with flash "Pass the quiz in “<lesson>” to unlock this lesson." (`progress` → 423 JSON with that message).
- Eligibility adds `certificateQuizzesPassed`; `scopeAwaitingCertificate` stays a cheap pre-filter (issuer re-checks).

- [ ] **Step 1: Failing tests** — lesson quiz card appears on a completed lesson and starts an attempt (answers not in the page before submit); gate on lesson 2 → lesson 3 locked (show/progress/read) until a pass, open after; a lesson already completed before the gate was switched on stays open; gate on the last lesson → course quiz locked (`lesson_quiz_required`) even after all lessons are complete, unlocks after passing; switching a gate on after `completed_lessons_at` doesn't re-lock the course quiz; certificate-required lesson quiz unpassed → passing the course quiz issues no certificate; passing that lesson quiz afterwards issues it (score of record = course attempt); switching the certificate rule on never touches issued certificates; non-gating, non-required lesson quiz fail → nothing blocked; course page shows lock icons and quiz status per lesson.
- [ ] **Step 2–4: FAIL → implement → full suite green.**
- [ ] **Step 5: Commit** `feat(quiz): lesson quizzes for students; gates and certificate requirement`.

### Task 4: Lesson quiz results and per-student reset

**Files:**
- Modify: `app/Http/Controllers/Admin/QuizResultController.php` (index/show/acceptAnswer work for a `QuizDefinition`), `routes/web.php` (`GET lessons/{lesson}/quiz/results` `admin.lessons.quiz.results`; `POST lessons/{lesson}/quiz/reset/{enrollment}` `admin.lessons.quiz.reset`), `app/Policies/CoursePolicy.php` (`resetLessonQuiz` = same rule as `manageQuizRules`), `app/Http/Controllers/Admin/EnrollmentResetController.php` (an enrolment reset also clears `lesson_quiz_resets` rows' relevance — they stay, the enrolment cutoff covers them), results views, matrix files.
- Test: `tests/Feature/Quiz/LessonQuizResultsTest.php`

**Interfaces:**
- Reset: inside a transaction with the enrolment row locked, close an open lesson attempt (finalize), then upsert `lesson_quiz_resets` (reset_at = now, reset_by); audit `lesson_quiz.reset` (enrollment_id, lesson_id, user_id). Confirm dialog via `data-confirm`.

- [ ] **Step 1: Failing tests** — results page lists only that lesson's attempts (course results page unchanged); accept-answer regrade on a lesson question regrades lesson attempts only; dept admin reset → old attempts hidden from counts but kept, student can start again; faculty reset → 403, nothing changed; reset of a student whose open attempt exists closes it; course quiz attempts untouched by a lesson reset.
- [ ] **Step 2–4: FAIL → implement → full suite green.**
- [ ] **Step 5: Commit** `feat(quiz): lesson quiz results and per-student lesson quiz reset`.

### Task 5: Question upload from an Excel template

**Files:**
- Create: `app/Services/Quiz/QuestionImporter.php`, `app/Http/Controllers/Admin/QuestionImportController.php`, `resources/views/admin/quiz/_import.blade.php` (included on the course quiz page and the lesson quiz page)
- Modify: `routes/web.php`, `QuestionRequest` (extract the per-question rules into a reusable validator the importer calls, so form and upload agree), matrix files
- Test: `tests/Feature/Quiz/QuestionImportTest.php` (+ fixture builder making .xlsx/.csv in a temp dir)

**Interfaces:**
- Routes: `GET questions/import/template` `admin.questions.import.template` (any staff); `POST courses/{course}/questions/import` `admin.courses.questions.import`; `POST lessons/{lesson}/questions/import` `admin.lessons.questions.import` (both `can:update` course). Upload: `file` required, mimes xlsx,csv, max 5 MB, ≤ 500 data rows.
- Template (.xlsx built with PhpSpreadsheet): sheet "Questions" with header `type, question, option_a, option_b, option_c, option_d, option_e, option_f, correct, marks, explanation` and 3 example rows (one MCQ single, one MCQ multiple `A,C`, one TRUE_FALSE, plus one FILL_BLANK `Paris|paris;France`); sheet "Instructions" explaining each column in plain words.
- `QuestionImporter::import(string $path, QuizDefinition $quiz, User $actor): ImportReport` — `ImportReport { int $added; array $errors /* list of ['row'=>int,'message'=>string] */ }`. Rules per row: `type` MCQ|TRUE_FALSE|FILL_BLANK (case-insensitive); MCQ needs 2–6 options filled consecutively from A and `correct` letters that point at filled options (more than one letter → allow_multiple); TRUE_FALSE `correct` TRUE|FALSE; FILL_BLANK: question has `___` blanks, `correct` has one `;`-separated group per blank, alternatives split by `|`; `marks` integer 1–100 (blank → 1); same length limits as the form. Blank rows skipped. Any error → nothing saved. Success → all questions appended in file order in one transaction (positions after the current max, locked), audit `questions.imported` (count, quiz).
- UI: "Download template" link + upload form; on errors show a table "Row · Problem"; on success flash "N questions added".

- [ ] **Step 1: Failing tests** — template downloads as xlsx with both sheets and headers; a valid file adds every type correctly (options, correct flags, allow_multiple, blanks with alternatives, marks default 1); one bad row among good → 0 added, errors list the exact row numbers (header = row 1); CSV works; > 500 rows refused; wrong letters (`correct=E` with only 4 options) reported; faculty of another department → 403; import into a lesson quiz sets `lesson_id`; positions continue after existing questions.
- [ ] **Step 2–4: FAIL → implement → full suite green.**
- [ ] **Step 5: Commit** `feat(quiz): upload questions from an Excel template`.

### Task 6: Catalogue home page

**Files:**
- Create: migration `2026_12_28_000200_add_published_at_to_courses.php` (nullable timestamp; backfill published/archived rows with `updated_at`), `app/Http/Controllers/HomeController.php`, `app/Services/PublicCatalogue.php`, `resources/views/components/course-card.blade.php`
- Modify: `routes/web.php` (`/` → `HomeController`, name `home` kept), `app/Http/Controllers/Admin/CourseController.php` (`publish` sets `published_at` when null), `app/Models/Course.php` (cast), `resources/views/welcome.blade.php` (rewritten per spec), matrix `covered-routes.php` if needed
- Test: `tests/Feature/HomePageTest.php`

**Interfaces:**
- `PublicCatalogue`: `stats(): array{courses:int, departments:int, certificates:int, new_this_month:int}`; `justAdded(int $limit = 6): Collection` (published in last 30 days, newest first); `departments(): Collection` (active, ≥1 published course, with `published_courses_count`, `new_courses_count`); `courses(?string $q, ?string $departmentCode, int $perPage = 12): LengthAwarePaginator`. Only `status = published` courses of active departments; eager-load department, faculty (names), lessons count and total `video_duration_seconds`. Search: `title`/`description` LIKE with `%`/`_` escaped, trimmed, max 100 chars. Stats + justAdded + departments cached 60 s (`Cache::remember`).
- Card link: guest → `route('student.courses.show', $slug)` (auth redirects to login and back); student → same; staff → `route('dashboard')`.

- [ ] **Step 1: Failing tests** — shows published course titles, department names and teacher names; never shows draft/archived courses or courses of inactive departments; NEW badge only for courses published within 30 days; department filter and search narrow the list and survive `%`, `_`, `'`, 500-char input; stats numbers correct (revoked certificates not counted); empty state text when no courses; guest clicking a card ends at login with intended URL to the course; page passes CSP (no inline handlers) and has no N+1 (query count ≤ 15).
- [ ] **Step 2–4: FAIL → implement → full suite green; `npm run build`.**
- [ ] **Step 5: Commit** `feat(home): catalogue home page with new courses, departments and search`.

### Task 7: Outbound HTTPS health check

**Files:** Modify `app/Support/Health/HealthCheck.php` (+ `Requirements` if checks are listed there), `resources/views/admin/settings/_health.blade.php` if it lists names; Test: extend `tests/Feature/Production/DoctorCommandTest.php` (or the existing health tests).

**Interfaces:** check name `outbound_https`: `Http::timeout(5)->head('https://www.youtube.com/')`; OK on any HTTP response; on `ConnectionException` whose message mentions certificate/SSL → **fail** in production / **warn** elsewhere with fix text "PHP cannot check website certificates. Set curl.cainfo and openssl.cafile in php.ini to a CA bundle (cacert.pem)."; other connection errors → warn "The server cannot reach YouTube; new video links cannot be checked."

- [ ] **Step 1: Failing tests** (Http::fake for OK, certificate error, timeout). **Step 2–4.** Make sure every existing test running `lms:doctor` fakes HTTP.
- [ ] **Step 5: Commit** `feat(prod): lms:doctor checks outbound HTTPS (certificate bundle)`.

### Task 8: Docs and browser pass

- [ ] Update `docs/deploy.md` (doctor's new row; nothing else operational changes) and add "Phase 8 decisions" to `docs/superpowers/phase1-followups.md` (decisions from both specs, my calls marked).
- [ ] Browser pass on a scratch DB with CSP enforced (Chrome over CDP): home page desktop + 375 px (search, filter, NEW badge, card → login → course); lesson quiz build (faculty: switches read-only; dept admin: switches save); student: locked lesson, lesson quiz attempt + result, course quiz locked/unlocked, certificate after the required lesson quiz; upload template download + a good and a bad upload; lesson quiz reset. No CSP violations. Clean up DB, servers, files.
- [ ] Commit `docs: Phase 8 decisions and deploy notes`.
