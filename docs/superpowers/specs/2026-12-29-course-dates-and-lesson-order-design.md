# Course dates and strict lesson order: design

Date: 2026-12-29. Asked for by the owner. Decisions marked **(owner)** were the owner's; **(our call)** were proposals played back with no objection, or settled while writing.

## Why

The college runs each course for a fixed period. A course should only take students during that period, and a certificate should mean the student finished inside it. The owner also wants students to work through the lessons in order: finish a lesson and pass its quiz before the next one opens.

## Goals

1. Every course has a **start date** and an **end date** (owner). Both are required when a course is created (owner) and when an existing course is next saved (our call: courses already live keep running with no limit until an admin adds dates, so nothing is cut off the day this ships).
2. **Before the start date** students can enrol, but lessons and quizzes stay closed until the start date (owner). The course page tells them when it opens.
3. **After the end date** nobody can enrol (owner). Enrolled students who have not finished **lose access and get no certificate** (owner).
4. Every lesson must be **finished** (video watched to the course's watch %, or text marked read) and, if it has a quiz, that quiz **passed at the pass mark the admin set**, before the next lesson opens (owner). This holds for **every course**, with no switch (our call, owner did not object).

## Non-goals

- Separate runs/batches of a course with their own dates (option 2, not chosen; can be added later).
- Changing the pass mark from a percentage to marks (our call: a lesson quiz may draw a different set of questions each attempt, so a fixed mark would be wrong).
- Reminder emails about end dates.
- Changing the public course preview page's free preview lessons: they stay playable as now, whatever the dates (our call: they are the course's advert).

## Anti-goals

- Locking a student out of a lesson they already finished.
- Taking away a certificate that was earned before the end date.
- Breaking courses already live (History) on the day this deploys.

## Approaches

1. **One start and end date on each course (chosen by the owner).** Two date columns on `courses`; the existing shared gates (enrolment check, lesson locks, quiz availability, certificate eligibility) read them. Small, testable. Re-running a course means editing its dates (which reopens it to last term's unfinished students, with their progress) or copying it.
2. **Course runs with their own dates.** Each run has its own enrolments, progress and certificates. Clean for repeat terms, but touches enrolments, reports, certificates and the catalogue: about three times the work and risk. Not chosen.

## Design

### Data

- `courses.starts_on` and `courses.ends_on`: `DATE`, nullable in the database (existing rows have none). Migration is additive and re-run safe (check each column before adding), and must work on MySQL 5.7 (live server).
- `lessons.quiz_gates_next` and `lessons.quiz_required_for_certificate` columns stay in the database but are no longer read (our call: no destructive migration). Every lesson quiz now gates the next lesson and is needed to complete the course.

### Dates are calendar days in India time

- The app stores UTC; course dates are calendar dates in `config('lms.schedule_timezone')` (Asia/Kolkata).
- A course **has started** when today's date in that zone is on or after `starts_on`. It **has ended** when today's date in that zone is after `ends_on` (the end date counts in full, until 23:59:59 IST).
- A course with no dates has always started and never ends.
- Put this on `Course`: `hasStarted(?CarbonInterface $now = null): bool`, `hasEnded(?CarbonInterface $now = null): bool`, `isRunning()` (started and not ended), plus the end moment as a UTC instant for comparisons with stored timestamps (`endsAt(): ?CarbonImmutable`, end of `ends_on` in IST, converted to UTC).

### Course form (admin)

- `_fields.blade.php` gets **Start date** and **End date** date inputs. Validation in `CourseRequest`: both `required|date`, `ends_on` `after_or_equal:starts_on`. Anyone who may edit the course may set them (our call: same as the title).
- A start date in the past is allowed (a course may already be running).
- The admin course list and course edit page show the dates and a state: *Not started*, *Running*, *Ended*, or *No dates* for old courses.
- Changing the dates is recorded in the audit log like other course edits (if course edits are audited today; follow the existing pattern).

### Enrolling

- `Course::isOpenForEnrolment()` adds "has not ended". The catalogue still lists an ended published course, marked **Closed**, with no Enrol button (our call). `Course::scopeCatalogue` therefore keeps ended courses; the view decides the button.
- A course that has not started shows **Starts &lt;date&gt;** in the catalogue and can be enrolled in.
- The public preview page (`/courses/{slug}`) shows the dates; for an ended course it says the course is closed for enrolment instead of offering to enrol.
- `EnrollmentController::show` for a student who is not enrolled: an ended course shows the closed message, not a 404 (our call).

### Access for enrolled students

- **Before start:** the course page shows "Lessons open on &lt;date&gt;". Opening a lesson, sending progress, marking read, and starting any quiz are refused with that message.
- **After end:** the course page shows "This course ended on &lt;date&gt;" and, if earned, the certificate link. Lesson player, progress, mark read, quiz start/save/submit are all refused. An attempt still open at the end is not accepted after the end (our call: simple and fair enough; the deadline is known in advance).
- One place decides this: a small service or `Course` method used by `LessonPlayerController` (show, progress, read), `QuizAttemptController` (start, startLesson, show, save, submit) and the course page. Refusals redirect to the course page with a status message (web) or return 423 with the message (JSON), following the existing lock style.
- Staff are not affected; their own views of lessons are unchanged.

### Certificates

- A certificate is issued only if the student **passed (completed) on or before the end of the end date**: compare the enrolment's `passed_at` with `Course::endsAt()` (our call: comparing the completion time, not "now", so the existing self-healing issue of a certificate that failed at pass time still works after the end date for a student who finished in time).
- Certificates already issued stay valid, downloadable and verifiable after the end date.
- Admin reissue is unchanged.

### Strict lesson order

- Lesson *n* is open only when every earlier lesson is **done**: completed (`lesson_progress.completed_at` set) **and**, if it has quiz questions, its quiz passed (existing `LessonGates::passed`, which already respects resets and the lesson's pass %).
- A lesson the student already completed is never locked (as today).
- Rework `LessonGates`: the "blocker" becomes the first lesson in course order that is not done; `blockingLesson`, `locks`, and `allGatesPassed` (used by completion) follow from it. Completion (`completed_lessons_at`) requires all lessons completed and all lesson quizzes passed. The course (final) quiz stays locked until then (existing behaviour via `completed_lessons_at`).
- `firstUnpassedForCertificate` becomes "first lesson with a quiz not passed" so the certificate path matches.
- Locked messages name the lesson to finish and say whether it is the lesson or its quiz that is outstanding.
- Admin UI: remove the "Must pass to move on" and "Needed for the certificate" switches from the lesson quiz settings and the badges/notes that show them (lesson edit, course edit, student course page, lesson quiz partial). Replace with one plain line on the lesson quiz page: "Students must pass this quiz to open the next lesson."
- Students mid-course on the live site keep finished lessons; later unfinished lessons lock until earlier ones are done.

## Edge cases the builder must cover with tests

- End date today: still open all day in IST; closed from 00:00 IST the next day (test with times near midnight IST, i.e. 18:30 UTC).
- Course with no dates behaves exactly as before (except lesson order).
- Student who passed before the end but whose certificate failed then: certificate still issued after the end when the course page heals it.
- Student who completes after the end: impossible via the UI; issuer also refuses if `passed_at` is after the end.
- Extending the end date reopens access; progress kept.
- Lesson quiz with max attempts used up blocks the student; the existing admin lesson quiz reset frees them (no change needed, but a test that the lock clears after a reset).
- Lesson with no questions needs only completion.
- Reordering lessons: locks follow the current order.
- Ended course in catalogue: listed as Closed, enrol POST refused.
- MySQL 5.7: migration runs (live server).

## Left to the builder

- Exact wording and placement of badges and messages, using the existing components and badge styles.
- Whether the date checks live on `Course` alone or in a small `CourseAccess` service.
- Factories: give course factories dates only where a test needs them; default stays no dates so existing tests keep passing.
