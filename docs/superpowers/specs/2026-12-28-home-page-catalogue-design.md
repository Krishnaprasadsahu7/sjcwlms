# New home page ("Catalogue first"): design

Date: 2026-12-28. Status: direction A picked by the owner from browser mockups
(`.superpowers/brainstorm/.../landing-options.html`).

## Why

The current home page is a generic description of the LMS with made-up numbers. The owner wants it to show what
is actually on offer: real course names, the departments that made them, and a highlight for newly added
courses, with an attractive look.

## What it shows (top to bottom)

1. **Hero:** the college's heading and text from Appearance (as today), a **search box** ("Search courses")
   and **live numbers**: published courses, active departments, certificates issued (not revoked). A chip
   "N new courses this month" when there are any. Banner slider/illustration stays as today when set.
2. **Just added:** up to 6 courses published in the last 30 days, newest first, each card with cover, a
   **NEW · <time ago>** badge, title, lesson count, total video length, department (logo or initials) and the
   assigned teachers' names ("Dr. A, Dr. B +1"). Hidden when there are none.
3. **Departments:** one card per active department that has at least one published course: logo (or coloured
   initials), name, number of published courses, "1 new" when it has new ones. Clicking filters the list below.
4. **All courses:** every published course (not drafts, not archived), filterable by department chips and by
   the search box, with the same card. Paged (12 per page) when long.
5. **Verify a certificate** box and the existing log in / sign up call to action.

Clicking a course sends a signed-out visitor to log in and then straight to that course's page
(`student.courses.show`); a signed-in student goes there directly; staff go to their dashboard.

## Rules

- Public page: only published courses of active departments; never drafts, archived courses, student data or
  counts per student. Teacher names shown are staff names only (owner chose A, which shows them).
- Search and filter work without JavaScript (query string `?q=&department=`), Alpine only enhances.
- Colours, fonts and logo follow the live Appearance; no new colours outside the theme tokens.
- Mobile first: cards stack on phones; the search box stays usable at 375 px.
- Must pass the existing CSP (no inline scripts/handlers) and the permission matrix (route coverage test).
- Fast: one query per section, eager-loaded; the page is cacheable for a minute (counts may lag a minute).
- Empty states: no courses yet → a friendly "Courses are coming soon" with the log in button.

## Approaches

A. Server-rendered Blade sections with query-string search/filter (chosen): works without JS, SEO-friendly,
fits the existing public layout. B. A JS-only catalogue fetching JSON: rejected, worse on slow phones and adds
an API. C. Keep the page and add one "courses" strip: rejected, doesn't meet "new look".

## Left to the builder

Exact spacing and card styling within the theme; "time ago" wording; the cover placeholder when a course has no
cover (gradient from the department colour/initials).
