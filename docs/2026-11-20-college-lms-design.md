# College Certificate-Course LMS: Design

Date: 2026-11-20
Status: Draft for approval

## 1. Intent

The college wants one web platform where each department publishes short
**certificate courses**. Students watch lessons, read notes, pass a quiz and
automatically receive a certificate for that course. Every department designs
its own certificate. The certificate shows the student's score, and anyone can
check that a certificate is genuine.

Today this is done by hand, if at all. The goal is to let departments run
courses themselves, issue certificates automatically and keep central
oversight with a super admin.

## 2. Goals, non-goals, anti-goals

**Goals**
- Departments manage their own courses, quizzes, watch rules and certificate
  designs without developer help.
- Certificates are generated automatically, with every field filled from data:
  student, course, score, department and date.
- A super admin controls all departments and can see everything.
- Each certificate can be verified publicly with a QR code or certificate number.
- The system runs on ordinary PHP and MySQL hosting (for example Hostinger).

**Non-goals (version 1)**
- Running regular semester teaching: timetables, attendance, gradebooks, batches.
- Hosting or uploading video. Videos live on each department's own YouTube channel.
- Payments or paid courses.
- Mobile apps. The website must still work well on phones.
- Live classes, discussion forums, assignments with file submission.

**Anti-goals (failure even if it "works")**
- A department admin can see or change another department's courses,
  students' results or certificates.
- A certificate's appearance or score changes after it was issued.
- A student gets a certificate without meeting the course's rules, for example
  by skipping videos or by passing a score sent from the browser.
- Departments need a developer to change a logo, signature or wording.

## 3. Roles and permissions

| Action | Super admin | Department admin | Faculty (course editor) | Student |
| --- | --- | --- | --- | --- |
| Create, rename, deactivate departments | Yes | No | No | No |
| Appoint or remove department admins | Yes | No | No | No |
| Add faculty to a department | Yes | Own department | No | No |
| Create, edit, publish courses | Any | Own department | Courses assigned to them | No |
| Set department watch % default | Any | Own department | No | No |
| Design certificates | Any | Own department | No | No |
| View results and reports | All | Own department | Assigned courses | Own only |
| Revoke or reissue a certificate | Any | Own department | No | No |
| Approve student sign-ups, bulk upload students | Yes | No (designer's call, see 13) | No | No |
| Enrol in and take courses | No | No | No | Any department's published courses |

Rules:
- A user has exactly one role. Department admins and faculty belong to exactly
  one department.
- Students are college-wide. They can take courses from any department.
- Access is checked on the server for every request (Laravel policies scoped by
  `department_id`), never only by hiding buttons.

## 4. Core student flow

1. The student logs in and browses published courses, filtered by department.
2. The student enrols (one click, free).
3. Lessons appear in order. Each lesson has a YouTube video and optional notes
   (text and/or a PDF).
4. A lesson counts as complete when the student has watched at least the
   course's required percentage of the video. A lesson without a video is
   complete once the student opens it and marks it as read.
5. When all lessons are complete, the quiz unlocks.
6. The student attempts the quiz. It is graded on the server.
7. On the first passing attempt the certificate is issued immediately. The
   student can download the PDF and share its verification link.
8. Certificates are listed in "My certificates".

## 5. Departments

- Fields: name, short code (for example `PHAR`, used in certificate numbers),
  logo, active flag, default watch % (default 80), default pass mark % (default 50),
  default certificate template.
- Deactivating a department hides its courses from the catalogue and blocks
  new enrolment. Students already enrolled can finish, and certificates are
  still issued, the same as for an archived course. All issued certificates stay
  valid and verifiable.

## 6. Courses and lessons

**Course** fields: title, description, cover image, department, assigned
faculty, status (`draft`, `published`, `archived`), watch % override (blank =
department default), certificate template override (blank = department
default), quiz settings (see 8). Certificates do not expire (no validity
period in version 1).

- Only published courses are visible to students. Archived courses are hidden
  from new enrolment. Students already enrolled can finish them.
- The course title printed on the certificate is the title **when the
  certificate was issued** (stored in a snapshot, see 9.4).

**Editing a published course**
- Lessons can be added, edited, reordered or removed at any time. Completion is
  evaluated against the lessons that exist **when the student finishes**:
  - A student who has already unlocked the quiz (`completed_lessons_at` set)
    keeps it, even if a lesson is added later. New lessons show as optional
    "new" content for them.
  - A student who hasn't unlocked the quiz yet must complete all current lessons.
- Quiz questions can be edited at any time. Changes apply to **new attempts
  only**. Each attempt stores a snapshot of the questions and options it drew
  (text, options, correct flags, marks), so attempts in progress are graded and
  past results displayed exactly as they were. A question that has been used in
  an attempt is soft-deleted, not hard-deleted.

**Lesson** fields: title, order, YouTube URL (optional), notes text (rich text,
optional), notes PDF (optional, max 20 MB).

**YouTube links**
- The department admin or faculty pastes a link from their department's own
  channel. The LMS never uploads video and needs no channel login.
- On save, the server extracts the video ID (it accepts `youtube.com/watch?v=`,
  `youtu.be/` and `/shorts/` links), checks the video exists via YouTube oEmbed,
  and stores the title and thumbnail. The video length is captured from the
  player the first time the video loads (oEmbed does not return it). It can
  optionally be fetched with a YouTube Data API key if one is configured.
  **Correction:** the length is never taken from a student's browser. It is
  set either from the YouTube Data API (preferred, if a key is configured) or
  by the editor's player when the lesson is saved: the lesson editor loads the
  embedded player, reads the duration and saves it with the lesson. A lesson
  with a video but no known length cannot be published.
- Departments are advised to upload videos as **Unlisted**.
  Private videos will not play in the embed.
- A daily scheduled job re-checks every lesson's video. If a video becomes
  unavailable, the lesson is flagged and the department admin gets an email
  and a dashboard warning.

## 7. Watch tracking

- Videos play inside the LMS through the YouTube IFrame Player API.
- The browser records which **seconds** of the video were actually played
  (watched intervals), not just the furthest point reached, so seeking ahead
  does not count.
- Every 15 seconds while the video plays, on pause and on page close, the
  browser sends the new intervals to the server.
- The server merges the intervals, caps them at the video length, and stores
  `watched_seconds` and `percent_watched` per student per lesson. It marks the
  lesson complete when `percent_watched >= required %`.
- The required % comes from the course override, otherwise the department
  default. It can be set from 0 to 100.
- Progress is saved, so students can resume across sessions and devices.
- This is best-effort. A determined student could fake browser requests.
  Mitigation: the server rejects intervals that claim more seconds than the
  elapsed real time since the last heartbeat (playback speed up to 2x allowed).
  The quiz is the real gate.
- If an admin changes the watch % later, lessons already marked complete stay
  complete.

## 8. Quiz

One quiz per course (version 1).

**Question types** (exactly these three):

1. **MCQ.** Choose one correct option from 2–6. The editor can tick "more than
   one correct answer", in which case the student must select all the correct
   options and no wrong ones to get the marks.
2. **Fill in the blank.** The question text contains one or more blanks, written
   as `___` in the editor. For each blank, the editor lists **one or more accepted
   answers** (for example `apple`, plus alternative spellings or synonyms).
   Matching rules:
   - **Not case-sensitive:** `APPLE`, `Apple` and `apple` are all correct.
     Uses Unicode-aware lowercasing (`mb_strtolower`), so it also works for Hindi text.
   - Leading and trailing spaces are ignored, and repeated spaces inside the
     answer count as one.
   - A full stop or comma at the end is ignored (`apple.` = `apple`).
   - Otherwise the match is exact. Spelling mistakes are not auto-accepted,
     so editors add common variants as extra accepted answers.
   - With more than one blank, every blank must be correct to get the marks.
   - Per-question option for numeric answers: "numeric, accept ±tolerance".
     Optional, off by default.
3. **True / False.**

Each question has marks (default 1) and an optional explanation shown after
the attempt.

**Results review:** after an attempt, the department can see each student's
typed fill-in answers. If an admin decides a typed answer should have been
accepted, they can add it as an accepted answer and **re-grade** that question
for submitted attempts. Re-grading can only raise scores. It never takes away
a pass or a certificate, and it is audit-logged. If re-grading turns a failed
attempt into a pass, the certificate is issued.

**Settings (per course):**
- Pass mark % (defaults to the department's setting)
- Number of questions per attempt: all, or a random N from the bank
- Shuffle questions and options (on/off)
- Time limit in minutes (optional)
- Maximum attempts (blank = unlimited), and a cool-down between attempts in hours (optional)
- Show correct answers after the attempt: never / after each attempt / only after passing

**Rules:**
- Grading happens on the server. The browser never receives which answers are correct.
- A timed attempt is auto-submitted at expiry, using the server time.
- Once a student passes, they can't attempt the quiz again for that course.
- **The score on the certificate is the score of the first passing attempt**,
  shown as marks (for example 18/20) and percentage (90%).
- Grade bands are optional per department (for example 90%+ = A, 75%+ = B).
  If defined, the grade can be printed.

## 9. Certificates

### 9.1 Templates (designer)

Each department has one or more templates. One template is the department
default, and a course can pick a different one.

A template contains:
- Page: A4 or Letter, landscape or portrait.
- Background image (PNG or JPG, uploaded; may be a full pre-designed certificate
  or just a border).
- Any number of placed **elements**. Each element has a position (x, y in mm),
  width, rotation 0/90, and style (font, size, colour, bold/italic, alignment).

Element types:

| Element | Content |
| --- | --- |
| Static text | Any wording typed by the admin, for example "Certificate of Completion" |
| Dynamic field | One of: student name, roll number, student department, course title, course department, score (marks), score (%), grade, issue date, completion date, certificate number, course duration (sum of video lengths) |
| Rich sentence | Text with placeholders, for example "This is to certify that {student_name} has completed {course_title} with {score_percent}." |
| Image | Logo (department or college) or any uploaded image |
| Signature block | Signature image plus name line and title line |
| QR code | Encodes the public verification URL |

Designer behaviour:
- Drag-and-drop canvas in the browser (built with Fabric.js or Konva) over the
  background, with a field panel, a style panel and snap guides.
- **Preview** renders a real PDF with sample data.
- The template is saved as JSON (elements) plus the uploaded asset files.
- Fonts: a set of bundled TTF fonts (serif, sans, script, plus one Devanagari
  font so Hindi names render correctly). Font upload is out of scope for version 1.
- Templates are versioned. Saving creates a new version, and courses always use
  the latest version for **new** certificates.

### 9.2 Generation

- PDFs are rendered on the server with **mPDF** (pure PHP, no headless browser,
  so it works on shared hosting). It supports absolute positioning in mm,
  TTF/Unicode fonts and images, and it shapes Indic scripts correctly, so Hindi
  (Devanagari) names render properly. TCPDF was rejected because it breaks
  Devanagari conjuncts. QR codes come from `chillerlan/php-qrcode` or
  `endroid/qr-code`, embedded as images.
- The designer preview uses the same mPDF renderer. The browser canvas is for
  placement only, and the PDF preview is the source of truth.
- Long text (for example long names) shrinks to fit its box down to a minimum
  size, then wraps.

### 9.3 Issue

- Triggered automatically on the first passing attempt when all lessons are
  complete. It runs immediately and must not depend on a background worker.
- Certificate number: `{DEPTCODE}-{YYYY}-{6-digit sequence per department per year}`,
  for example `PHAR-2026-000123`. Plus a random 12-character **verification code**
  used in the QR URL (`/verify/{code}`), so numbers can't be guessed in sequence.
- One certificate per student per course. Re-enrolling does not create another.

### 9.4 Immutability (snapshot)

On issue, the system stores:
- A **data snapshot** (JSON): student name, roll number, course title,
  department name, marks, %, grade, dates and certificate number.
- The **template version ID**, with its assets kept forever. Assets used by a
  version are never deleted or overwritten. Replacing a logo or signature
  creates a new file.
- The **rendered PDF file**, stored privately.

Downloads always serve the stored PDF. Later changes to the student's name,
course title, template, logo or signature do not affect issued certificates.

### 9.5 Revoke and reissue

- A department admin or the super admin can **revoke** with a reason. The
  verification page then shows "Revoked on {date}".
- **Reissue** (for example after a name correction) revokes the old certificate
  and creates a new one with a new number. It keeps the **original passing
  attempt's score and the original completion date**, and refreshes the
  student's name and roll number, the course title, the template (latest
  version) and the issue date. The old record links to the new one.
- **A plain revoke is final** for that student and course. "One certificate per
  student per course" counts only non-revoked certificates. If a department
  wants the student to earn it again, the admin uses **Reset enrolment**, which
  clears lesson progress and reopens the quiz with a fresh set of attempts. Past
  attempts are kept for the record and the action is audit-logged.
- Every revoke or reissue is written to the audit log.

### 9.6 Public verification

- `/verify/{code}` and a search box at `/verify` (enter the certificate number).
- It shows: valid / revoked / not found, student name, course, department,
  score, issue date, and a thumbnail of the certificate. It shows nothing else
  about the student. No login required. Rate-limited.

## 10. Student accounts

Both methods, each can be switched on or off by the super admin:

1. **Bulk upload** by the super admin from Excel/CSV: name, roll number, email,
   phone (optional), student's department (optional). Accounts are created with
   a set-password email.
2. **Self sign-up** with an email from allowed college domains (configurable).
   The super admin approves the account before the student can enrol.

- Login is by email and password, with "forgot password" by email.
- Roll number is unique. A student's own name and roll number can only be
  changed by an admin, because they print on certificates.

## 11. Notifications (email)

- Account created / approved, password reset.
- Certificate issued (with download link).
- To department admin: video became unavailable, weekly summary (enrolments,
  completions, pass rate). The weekly summary is optional.

Emails go via SMTP through the hosting provider's mail or a transactional
service, sent through Laravel's queue. On shared hosting, the queue is processed
by the scheduler running every minute from cron.

## 11a. Portal branding and appearance (super admin only)

The whole portal's look is controlled by the super admin from an
**Appearance** screen, with no developer needed. Department admins can't change
it. Their customisation is limited to their certificates and course content.

What the super admin controls:
- **Identity:** college name, short name, logo (light and dark versions),
  favicon, tagline.
- **Colours:** primary, secondary, accent, header/sidebar background, header
  text, button colour and button text, link colour, success/warning/error colours,
  page background. Each is picked with a colour picker or hex code.
- **Theme presets:** a few ready-made palettes to start from, plus
  "save current as preset" and "reset to default".
- **Typography:** heading font and body font from the bundled font list, and
  base font size (small/normal/large).
- **Login and landing page:** background image or colour, welcome heading and
  text, optional banner images (slider) and announcement bar (text, colour,
  on/off, optional end date).
- **Footer:** text, contact details, address, links (for example college website,
  privacy policy), social links.
- **Emails:** logo, colours and footer used in all system emails follow the
  portal branding.
- **Menu labels:** rename key labels (for example "Courses" to "Programs").
  Optional, a small fixed set only.

Behaviour:
- **Live preview** of the student dashboard, login page and a course page before
  saving. Changes take effect for everyone on Publish.
- **Contrast check:** a warning (not a block) when text/background colour pairs
  fail WCAG AA readability.
- Implementation: settings are stored in the `settings` table (and versioned in
  `appearance_versions` so the previous look can be restored with one click),
  compiled into CSS custom properties (`--color-primary` and so on) that the
  Tailwind theme reads. No rebuild is needed when colours change, and the
  generated CSS is cached and busted on publish.
- All theme changes are audit-logged.

## 12. Screens

**Public:** landing, login, sign-up, forgot password, certificate verification.

**Student:** course catalogue (filter by department, search), course page
(lessons list with progress), lesson player (video, notes, progress bar), quiz
attempt, quiz result, my courses, my certificates, profile.

**Department admin / faculty:** dashboard (courses, enrolments, completions,
flagged videos), course list and editor (details, lessons with drag-to-reorder,
quiz builder, settings), certificate templates (list, designer, preview),
department settings (logo, defaults, grade bands), results (per course:
students, progress, attempts, scores; export to Excel), issued certificates
(search, revoke, reissue), faculty management (department admin only).

**Super admin:** everything above for any department, plus departments,
users (admins, faculty, students, bulk upload, approvals), **Appearance**
(full portal branding and colours, see 11a), global settings
(allowed email domains, sign-up on/off, SMTP),
audit log, college-wide reports.

## 13. Data model (MySQL 8)

Primary keys are auto-increment BIGINT. All department-owned tables carry
`department_id`. Timestamps on all tables.

| Table | Key columns |
| --- | --- |
| `departments` | name, code (unique), logo_path, active, default_watch_percent, default_pass_percent, default_template_id |
| `users` | name, email (unique), password, role (`super_admin`/`dept_admin`/`faculty`/`student`), department_id (nullable for super_admin; optional "home" dept for students), roll_number (unique, nullable), status (`pending`/`active`/`disabled`) |
| `courses` | department_id, title, slug, description, cover_path, status, watch_percent (nullable), template_id (nullable), pass_percent, questions_per_attempt, shuffle, time_limit_minutes, max_attempts, cooldown_hours, show_answers |
| `course_faculty` | course_id, user_id |
| `lessons` | course_id, position, title, youtube_video_id, video_title, video_thumbnail, video_duration_seconds, video_status (`ok`/`unavailable`), notes_html, notes_pdf_path |
| `enrollments` | user_id, course_id (unique pair), enrolled_at, completed_lessons_at, passed_at |
| `lesson_progress` | enrollment_id, lesson_id (unique pair), watched_intervals (JSON), watched_seconds, percent_watched, completed_at, last_heartbeat_at |
| `questions` | course_id, type (`mcq`/`fill_blank`/`true_false`), text, allow_multiple (MCQ), numeric_tolerance (nullable, fill-blank), marks, explanation, position, deleted_at |
| `question_options` | question_id, text, is_correct, position (MCQ options; true/false stored as two fixed options) |
| `question_blank_answers` | question_id, blank_index, answer_text (one row per accepted answer per blank) |
| `quiz_attempts` | enrollment_id, started_at, expires_at, submitted_at, questions_snapshot (JSON: drawn questions, options, correct flags, marks), marks_obtained, marks_total, percent, passed |
| `quiz_answers` | attempt_id, question_id, selected_option_ids (JSON, MCQ/TF), text_answers (JSON, one per blank, as typed), is_correct, marks_awarded, regraded_at |
| `grade_bands` | department_id, min_percent, label |
| `certificate_templates` | department_id, name, is_archived |
| `certificate_template_versions` | template_id, version, page_size, orientation, background_path, elements (JSON), created_by |
| `template_assets` | department_id, type (`logo`/`signature`/`image`/`background`), path, original_name. Immutable files. |
| `certificates` | user_id, course_id, department_id, template_version_id, quiz_attempt_id, number (unique), verify_code (unique), data_snapshot (JSON), pdf_path, issued_at, revoked_at, revoke_reason, replaced_by_id |
| `certificate_sequences` | department_id, year, last_value (incremented under row lock) |
| `audit_logs` | user_id, action, subject_type, subject_id, details (JSON), ip, created_at |
| `settings` | key, value (allowed domains, sign-up flags, SMTP, etc.) |
| `appearance_versions` | data (JSON: identity, colours, fonts, login page, footer, labels), published_at, published_by, is_current |

## 14. Technology

| Area | Choice |
| --- | --- |
| Language and framework | PHP 8.3, Laravel 12 |
| Database | MySQL 8 (Hostinger-compatible) |
| UI | Blade templates + Livewire 3 + Alpine.js, styled with Tailwind CSS. Server-rendered, so no separate SPA. |
| Auth and roles | Laravel Breeze (login, reset), Laravel policies scoped by department |
| Certificate designer | Fabric.js (or Konva) canvas embedded in a Blade page |
| PDF and QR | mPDF, plus chillerlan/php-qrcode or endroid/qr-code |
| Excel import/export | maatwebsite/excel (PhpSpreadsheet) |
| Video | YouTube IFrame Player API, oEmbed for validation |
| Files | Laravel storage. Notes PDFs and issued certificates on a private disk, served through authorised routes. Template assets private too. |
| Jobs and schedule | Database queue + `schedule:run` cron every minute |
| Testing | Pest/PHPUnit feature tests for permissions, completion rules, grading, issuing and immutability |

**Development:** built and run **locally first** on Windows, using Laravel Herd
or Laragon (PHP 8.3, MySQL 8, Composer, Node for the Tailwind/Vite build).
Seeders provide a super admin, two sample departments, sample courses with
public YouTube videos, quizzes, a certificate template and test students.

**Hosting: deferred.** The user will choose shared hosting or a VPS later.
The build must stay deployable to **both**, which means these constraints apply
from day one:
- No dependency on a long-running queue worker, Redis, headless Chrome or
  Node at runtime. The database queue is processed by `schedule:run` from cron.
- Certificate PDFs are rendered within the passing request (mPDF is fast
  enough), not in a background job.
- Watch heartbeats are a lightweight endpoint: a single upsert, no heavy
  framework work. Interval ≥ 15 s, configurable in `.env`.
- Files go through Laravel's storage abstraction, so moving to S3-compatible
  storage later is a configuration change.
- All environment-specific values live in `.env`. Front-end assets are built
  before deploying (`npm run build`) and committed or uploaded, so the server
  needs no Node.
Before go-live: daily database and storage backups, and HTTPS.

## 15. Security and quality

- Every admin route checks role and department through policies. Tests prove
  that a department admin gets 403 on another department's data.
- Quiz answers and correctness never reach the browser before submission.
- Uploads are restricted by type and size. Images are re-encoded and PDFs are
  checked by MIME type. SVG uploads are not allowed.
- Rate limits on login, sign-up, verification and progress heartbeats.
- Audit log for: role changes, department changes, course publish/archive,
  template version saves, certificate issue/revoke/reissue, bulk uploads.
- Passwords are hashed (bcrypt via Laravel). Sessions and CSRF use Laravel defaults.
- Student personal data is shown only to the student, their course's department
  staff and the super admin. The public verification page shows only the
  certificate fields.

## 16. Approaches considered

| Approach | Trade-off | Decision |
| --- | --- | --- |
| Custom build on Next.js + Fastify + PostgreSQL (team's existing Easee stack) | Best fit, but a stack the college hosting may not support | Not chosen. The user chose PHP. |
| Moodle + plugins (PHP) | Fastest start, but YouTube watch % needs fragile or paid plugins, there are no department-default certificates, and the admin experience is dated | Not chosen |
| Hosted LMS (Thinkific, TalentLMS) | Per-student cost, weak department separation, limited certificate design | Rejected |
| **Custom build in Laravel (PHP) + MySQL** | Longer build (about 8–10 weeks), but fits every requirement and runs on ordinary PHP hosting | **Chosen** |

## 17. Delivery phases

| Phase | Scope | Est. |
| --- | --- | --- |
| 1. Foundation | Laravel project, auth, roles, departments, users, bulk upload, sign-up approval, settings, audit log | 1.5 wk |
| 2. Courses | Course and lesson CRUD, YouTube link validation, notes, catalogue, enrolment, lesson player with watch tracking | 2 wk |
| 3. Quiz | Question bank, quiz settings, attempts, server grading, results | 1.5 wk |
| 4. Certificates | Template designer, assets, versioning, TCPDF rendering, issue on pass, snapshot, download, verification page, revoke/reissue | 2.5 wk |
| 5. Reports, appearance and polish | Dashboards, Excel exports, emails, video re-check job, super admin Appearance screen (theme, branding, login page, footer, preview, restore), mobile polish | 1.5 wk |
| 6. Hardening and launch | Permission tests, load check of heartbeats and certificate issue, choose hosting, backups, deployment, pilot with one department | 1 wk |

Total: about 10 weeks for one experienced Laravel developer.
Pilot with one department before opening to all.

## 18. Left to the builder

- Exact UI layout and visual style, within a clean, mobile-friendly design.
- Fabric.js vs Konva for the designer.
- Exact bundled font list (must include at least one Devanagari font).
- Shrink-to-fit algorithm details and minimum font size.
- Heartbeat interval tuning and the interval-merging implementation.
- Folder structure, naming and package versions within Laravel conventions.

## 19. Decisions made by the designer (to confirm)

- Students may take courses from any department.
- Faculty exists as a role under department admins, limited to assigned courses.
- Only the super admin bulk-uploads and approves students.
- First passing attempt's score is printed, and no retakes after passing.
- One quiz per course. Question types (user's decision): MCQ, fill in the blank
  (not case-sensitive), true/false. Designer's calls within that: MCQ may
  optionally allow several correct options. Fill-blank ignores surrounding spaces
  and trailing full stops/commas, accepts several answers per blank, needs all
  blanks right for marks, has no automatic spelling tolerance, and departments
  can re-grade upward after adding an accepted answer.
- Certificate number format `DEPTCODE-YYYY-NNNNNN` plus a random verification code.
- Reissue gives a new number, and the old one shows as revoked.
- No payments, no mobile app, no video hosting in version 1.
- Certificates never expire (validity period dropped from version 1).
- Portal appearance (user's decision): fully controlled by the super admin.
  Designer's calls: department admins get no portal theming, there's a live
  preview with publish/restore, the contrast check warns rather than blocks,
  and fonts come from the bundled list only.
- mPDF instead of TCPDF, so Hindi names render correctly.
- Course edits after publishing: students who already unlocked the quiz keep
  it, and quiz edits apply only to new attempts (attempts snapshot their questions).
- Video length comes from the YouTube Data API or the editor's player, never
  from a student's browser.
- A deactivated department behaves like an archived course: enrolled students
  can finish.
- Reissue keeps the original score and completion date. A plain revoke is final
  unless an admin resets the enrolment.
