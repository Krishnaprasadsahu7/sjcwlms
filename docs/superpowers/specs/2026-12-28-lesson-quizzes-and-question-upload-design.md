# Lesson quizzes and question upload: design

Date: 2026-12-28. Status: agreed in conversation with the owner. A small extra item (an outbound HTTPS check in
`lms:doctor`) comes from the YouTube error found the same day.

## Why

Teachers want to check understanding lesson by lesson, not only at the end of a course, and typing questions
one at a time is slow. The department admin decides how much a lesson quiz matters: whether a student must
pass it to move on, and whether it is needed for the certificate.

## What the owner decided

1. A quiz can be added to any lesson, in addition to the existing course quiz.
2. Each lesson quiz has two switches:
   - **Must pass to move on**: later lessons (and the course quiz) stay locked until the student passes it.
   - **Must pass for the certificate**: no certificate until it is passed.
3. Only the **department admin** (and the super admin) can change the two switches. Faculty assigned to the
   course can write and edit the lesson quiz questions and its other settings, but not the switches.
4. Teachers can **download an Excel template**, fill in questions with options and the correct answer, and
   **upload** it to add the questions to a course quiz or a lesson quiz.

## Goals, non-goals, anti-goals

Goals: lesson quizzes that reuse the existing question builder, grading, attempts and result screens; an upload
that saves a teacher from typing each question; nothing changes for courses that don't use lesson quizzes.

Non-goals: question banks shared between courses; images in questions; new question types; changing how the
course quiz or the certificate score works.

Anti-goals (failure even if it "works"):
- A certificate already issued changes or disappears because a switch was changed later.
- A lesson quiz attempt is counted as a course quiz attempt (score of record, attempts used, reports, certificate).
- A student is locked out of lessons they had already completed because a gate was switched on later.
- Faculty change a switch by posting the form directly.
- An upload half-succeeds: some rows saved, others silently dropped.
- Correct answers reach the browser before the attempt is submitted (existing rule, now also for lesson quizzes).

## Approaches considered

1. **Lesson quiz as a second "quiz owner" on the same tables (chosen).** `questions` and `quiz_attempts` get a
   nullable `lesson_id` (null = course quiz); lesson quiz settings live on `lessons`. The quiz services work on a
   small "quiz definition" (settings + questions + which attempts count) built from either the course or a
   lesson. Reuses grading, snapshots, regrade, timers and screens. Cost: every place that reads course quiz
   attempts must exclude lesson attempts; the permission matrix and existing tests guard this.
2. **Separate lesson-quiz tables.** No risk of mixing attempts, but duplicates the grader, regrader, attempt
   flow and screens. Rejected: two copies of the most delicate code.
3. **Lesson quizzes as extra "courses".** Rejected: breaks enrolment, reports and certificates.

## How it works

**Data.** `lessons` gains the same quiz settings the course has (`quiz_pass_percent`, `quiz_questions_per_attempt`,
`quiz_shuffle`, `quiz_time_limit_minutes`, `quiz_max_attempts`, `quiz_cooldown_hours`, `quiz_show_answers`) plus
`quiz_gates_next` and `quiz_required_for_certificate` (both default false). `questions.lesson_id` and
`quiz_attempts.lesson_id` are nullable foreign keys; deleting a lesson deletes its quiz questions and attempts.
A lesson **has a quiz** when it has at least one (not deleted) question.

**Course quiz unchanged.** Every existing reading of "the enrolment's attempts" means course quiz attempts only.
Lesson attempts are reached separately. The course quiz still unlocks when all lessons are complete, still gives
the score printed on the certificate, and is still required for a certificate.

**Student flow.** A lesson's quiz unlocks once that lesson is complete (watched or read). It appears on the lesson
page under the content, with its attempts left and last result. Attempt and result pages are the existing ones,
returning to the lesson.

**Must pass to move on.** If a lesson quiz has the gate on and is not passed (since the last reset), every later
lesson in course order is locked, and so is the course quiz. Locked lessons show a lock and "Pass the quiz in
<lesson> to unlock". Enforced on the server for opening a lesson, its progress heartbeat, "mark as read", and
starting the course quiz. A later lesson the student had already completed stays open (gates switched on late
never lock finished work).

**Must pass for the certificate.** Certificate eligibility also requires a passing attempt (since the last reset)
for every lesson quiz with this switch on. Passing such a lesson quiz after the course quiz triggers the
certificate. Issued certificates are never affected by later switch changes.

**Who can do what.** Course editors (dept admin, assigned faculty, super admin) manage lesson quiz questions and
settings, like the course quiz. The two switches are saved only for dept admins of the course's department and
the super admin; for faculty they show read-only with "Set by your department admin". Changing a switch is
audited.

**Reset.** An enrolment reset also resets lesson quiz attempts (same reset cutoff). For a student who has used
up the attempts on one lesson quiz, the lesson quiz results page has **"Reset this lesson quiz"** for that
student: it clears only that quiz's attempts (kept as history, like the enrolment reset, via a per-student,
per-lesson cutoff) so they can try again. Allowed for the department admin and super admin only (owner's
default when asked; can be widened later); audited. An open attempt is closed first.

**Late changes (builder check, my call).** Switches and new lesson quizzes are read live, with two limits:
a student who has already unlocked the course quiz (`completed_lessons_at` set) is never locked out of it again,
and a later lesson they already completed stays open. "Must pass for the certificate" applies to every
certificate not yet issued; issued certificates never change.

**Reports (builder check, my call).** Only the per-lesson-quiz results page; the learners report and Excel
export are unchanged for now.

**Reports.** The quiz results page works for each lesson quiz (attempts, scores, accept-answer regrade).

**Question upload.** On every quiz's question list: "Download template" (an .xlsx with an Instructions sheet and a
Questions sheet with example rows) and "Upload questions" (.xlsx or .csv, up to 500 rows). Columns:
`type` (MCQ, TRUE_FALSE or FILL_BLANK), `question`, `option_a` … `option_f`, `correct`, `marks` (default 1),
`explanation`. `correct`: for MCQ one or more option letters (`B`, or `A,C` which makes it multiple-answer);
for TRUE_FALSE `TRUE` or `FALSE`; for FILL_BLANK the accepted answers per blank, blanks separated by `;`,
alternatives by `|` (the question marks each blank with `___`). Each row is checked with the same rules as the
question form. If any row is wrong, nothing is saved and every bad row is listed with its row number and reason;
otherwise all are added at the end of the quiz in file order and the upload is audited.

**Health check.** `lms:doctor` gains an "outbound HTTPS" check that connects to `https://www.youtube.com` with
the app's HTTP client and reports a certificate problem in plain words (the cause of the 2026-12-28 YouTube
error on the dev PC: PHP had no CA bundle).

## Left to the builder

Exact screen layout; how the quiz definition is shaped in code; migration details; the template's example
rows; the order of checks per row.
