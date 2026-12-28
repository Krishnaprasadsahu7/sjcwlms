# Public course page with free preview lessons — design

**Date:** 2026-12-28 · **Status:** approved by the owner (chat, 2026-12-28)

## Why
Today a visitor who clicks a course on the home page is sent straight to the login page. The owner wants visitors to see what a course contains before they log in or register: the list of lessons with a lock on each, the number of lessons, and a video they can actually play as a taster.

## What the owner decided
- Teachers choose which lessons are free to watch: each lesson gets a **"Free preview"** tick in the lesson editor. Ticked video lessons play for anyone; every other lesson shows a lock.
- Default: the **first lesson is ticked** (new courses: the lesson at position 1 is created ticked; existing courses: the migration ticks the first lesson of every course).

## The page — `GET /courses/{course:slug}`, route name `courses.preview`, public (no auth)
Only courses in `Course::catalogue()` (published, active department); anything else is 404.

Top to bottom (reuse the home page look: `public-course-card` palette, guest layout, `x-icon`):
1. **Header:** cover (or the same gradient + department initials fallback as the home cards), title, department (logo/initials + name), teacher names (active non-student faculty, as on the home cards), facts row: N lessons · total video length · "Quiz + certificate" when the course has a course quiz (count of course-quiz questions > 0). Description.
2. **Preview player:** a YouTube embed (`https://www.youtube-nocookie.com/embed/{id}`) of the first preview video lesson, with its lesson title above it. If no preview video lesson exists, show the cover with a short "Log in to start watching" panel instead. No progress tracking for visitors.
3. **Course content:** "Course content · N lessons · total length". One row per lesson in course order: number, title, type icon (video / notes), video length (m:ss) when known, and on the right either:
   - **Preview** button (preview video lessons) — clicking it switches the player to that lesson's video (small Alpine component, no inline handlers; CSP nonce rules apply) and scrolls to the player;
   - or a **lock** icon with "Log in to watch" (non-preview lessons, and notes lessons — notes are never public).
   - A lesson that has a lesson quiz shows a small "Quiz" chip (no questions, no answers ever on this page).
4. **Call to action:** guests: "Log in to enrol" + "Create an account" — log in must return to `student.courses.show` for this course afterwards (set the intended URL). Logged-in students: "Go to course" → `student.courses.show`. Staff: "Open in admin" → `admin.courses.edit` if they can update it, else no button.

Home page course cards link to `courses.preview` for everyone except staff (staff keep `dashboard`).

## Data
- Migration `add_is_preview_to_lessons`: `lessons.is_preview` boolean default false; backfill: for each course, set `is_preview = true` on its lowest-position lesson (ties by id). Must run cleanly on the dev DB with existing data.
- `Lesson` fillable + boolean cast; lesson create/edit form gets a "Free preview — anyone can watch this lesson before logging in" checkbox (create form: checked by default when the course has no lessons yet); `LessonRequest` validates it as boolean; saved on create and update; audit details include it.
- Only video lessons can play publicly; a ticked notes-only lesson just shows as unlocked-but-"Log in to read" (i.e. treat as locked). Keep this simple: the page plays a lesson only if `is_preview && youtube_video_id`.

## Must not
- Leak anything beyond titles, lengths and the preview videos: no notes text, no PDFs, no quiz questions/answers, no enrolment counts, no student data.
- Break CSP (frame-src already allows youtube-nocookie) or the permission matrix: the new route needs a row (guest 200 for a published course; 404 for draft/archived/inactive department).
- Change the student course page or the player.

## Tests (Pest)
Guest sees title, lesson count, every lesson title, a lock on non-preview lessons and an embed for the preview lesson; draft / archived / inactive-department course → 404; notes text and question text never appear in the HTML; course with no preview video shows the log-in panel; login from this page lands on `student.courses.show`; home card links to the preview page for guests and students; the lesson form saves the tick; the migration backfill ticks exactly one lesson per course; the toggle-player markup has no `on*=` attributes.
