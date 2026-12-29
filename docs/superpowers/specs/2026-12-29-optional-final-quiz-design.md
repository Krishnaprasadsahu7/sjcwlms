# Optional final quiz, and lesson quizzes from the lesson page

Date: 2026-12-29. Asked by the owner: "every lesson has an option that we can assign a quiz, along with if they wish to add a final quiz to complete the course, that should also be an option".

## Why

Today every lesson can already have its own quiz, but the "Add quiz" link is only in the lesson list on the course edit page, so teachers miss it. The final (course) quiz is effectively compulsory: a course with no final-quiz questions can be published, but students who finish every lesson see "Quiz coming soon" forever and can never pass or get a certificate. Some courses are meant to be finished by lessons (and lesson quizzes) alone.

## Decisions (owner, 2026-12-29)

1. A per-course switch **"Final quiz needed to complete the course"**. Default **on** for every existing and new course, so nothing changes until someone switches it off.
2. **Only the course's department admin and super admins** may change it (same policy as the lesson quiz rules: `CoursePolicy::manageQuizRules`). Faculty see it greyed out with a short note.
3. With the switch **off**, the certificate's score is the **total of the lesson quizzes**: for every lesson that has a quiz, the student's best passing attempt since the last reset (marks obtained / marks total), summed across lessons; percent = obtained / total rounded as the app rounds percents elsewhere; grade from the department's grade bands on that percent. If the course has **no quizzes at all**, there is no score: the default sentence then reads "This is to certify that {student_name} has successfully completed {course_title}." (the "with a score of … marks" / "with a score of …%" clause is dropped when the score is blank).

## Behaviour with the switch off

- **Completion and passing:** when the student's lessons are complete (`completed_lessons_at`, which already includes "must pass to move on" lesson quizzes) **and** every "needed for certificate" lesson quiz is passed, the enrollment counts as passed (`passed_at` set, at that moment). Passing an extra lesson quiz later doesn't change it.
- **Certificate:** issued the same way as today (same issuer, numbering, template, snapshot, email), without a final-quiz attempt. Certificates rows must allow no quiz attempt; anything that finds an enrollment's certificates through quiz attempts must still find these.
- **Student view:** the course page shows no final quiz card for taking a quiz; instead a short line such as "No final quiz: finish all lessons to complete this course" (and the lesson quizzes needed for the certificate, as today's badges show). Course-quiz start routes refuse when the switch is off.
- **Admin view:** the "No quiz yet: students can't finish this course…" warning only shows when the switch is on. The course quiz page shows the switch; the questions stay (switching back on brings them back).
- **Switching off later:** students who already finished their lessons (and the certificate lesson quizzes) become passed and get certificates, using the existing catch-up pattern (a few issued at once, the rest by the existing scheduled/queued issuing). **Switching on later:** students already passed stay passed and keep their certificates; others must now pass the final quiz.
- Re-issue, revoke, verify page, staff certificate lists, learner export and the "Courses completed" counts keep working for both kinds of course.

## Lesson quiz from the lesson page

The lesson edit page gets a small "Quiz for this lesson" card: the number of questions, a link "Add quiz" / "Edit quiz (N questions)" to the existing lesson quiz page, and whether the two dept-admin rules are on. Nothing else about lesson quizzes changes.

## Not in scope

No change to how quizzes are written, uploaded (Excel/CSV), timed or marked; no change to the existing lesson-quiz rules.
