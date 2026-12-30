# Certificate score: lesson quizzes 30 + final quiz 70 (out of 100)

Short design, agreed in chat on 2026-12-30.

## Intent
The certificate shows one score out of 100 that counts both the lesson quizzes and the final quiz,
not the final quiz alone.

## Rule (decided by the owner)
- Lesson quizzes together are worth **30 marks**, shared **equally** by the lessons that have a quiz
  (6 lesson quizzes → 5 marks each; 4 → 7.5 each). A lesson's share is earned in proportion to the
  student's score on it (80% on a 5-mark lesson → 4).
- The final quiz is worth **70 marks**, in proportion to the student's score on it.
- Score = lesson marks + final marks, shown as e.g. "76.5 out of 100"; percent and grade come from it.

## Calls made by the builder (told to the owner)
- Fixed 30/70 for every course (no per-course setting).
- Each lesson counts the student's best passing attempt since the last reset (as before); a lesson quiz
  the student has not passed is left out and the 30 is shared by the passed ones.
- The final quiz counts the passing attempt of record (first passing attempt, as before).
- Only lesson quizzes counted (no final quiz passed, e.g. "final quiz needed" switched off): they count for the full 100.
- Only a final quiz (no lesson quizzes): it counts for the full 100.
- Neither: no score (the score clause drops out of the sentence, as before).
- Marks are floored to one decimal, the percent to a whole number, so nothing shows above what was earned.
- Certificates already issued keep their score (reissue keeps it, as before). Only new certificates change.
- Max attempts: no change; dept admins and course faculty can already change them at any time.

## Approaches considered
- Equal share per lesson (chosen by the owner).
- Sum raw lesson marks then scale to 30 (bigger quizzes count more): rejected by the owner.
- Per-course split setting: not asked for.
