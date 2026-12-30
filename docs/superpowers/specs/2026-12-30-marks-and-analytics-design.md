# Marks sheet, student report card and course analytics

Agreed in chat on 2026-12-30 ("build all three"). Owner opted out of further questions; the calls below are the builder's.

## Intent
Admins (super admin, the course's dept admin, its faculty: the `viewLearners` policy) should see, in one place,
each student's lesson quiz marks, final quiz marks, what they answered, their certificate score and whether a
certificate was issued, plus course analytics.

## 1. Marks sheet (Course → Learners → Marks sheet)
- One row per enrolled student (search by name, email or roll number; 50 per page), one column per lesson
  that has a quiz (in lesson order), then Final quiz, Certificate score (out of 100), Certificate.
- A quiz cell shows the student's best submitted attempt that still counts (after resets): marks/total and %,
  green when passed, amber when not passed; "—" when not attempted. It links to that attempt's answer page.
- Certificate score: the active certificate's stored score; otherwise the score the student would get now
  (CertificateScore) shown as "so far"; "—" when nothing counts.
- Certificate: number + issued date, "Revoked", or "Not yet".
- Excel download of the same sheet (all rows, search applied), audited as `marks.exported`.

## 2. Student report card (click a student)
- Student details, enrolment date, lessons done, course status, certificate (number, score, grade, issued date
  or "Not yet").
- Each lesson in order: completed or not, and its quiz attempts (number, marks, %, pass/fail, submitted date,
  "View answers" → existing attempt page). Attempts cleared by a reset are shown greyed with "Reset".
- Final quiz attempts the same way.

## 3. Course analytics
- Summary: learners, finished all lessons, passed the course, certificates issued, average certificate score.
- Per quiz (each lesson quiz + final): students who attempted, passed, pass rate, average best %, average
  attempts needed to pass.
- Lesson progress: per lesson, students who completed it and students who passed its quiz (the drop-off
  shows where students are stuck).
- Hardest questions: the 10 questions most often answered wrong in attempts that count (at least 3 answers),
  with the quiz they belong to and % wrong.
- Certificate score spread: issued certificates in bands (below 50, 50–59, … 90–100).

## Not in scope
Cross-course analytics, charts beyond simple bars, editing marks.
