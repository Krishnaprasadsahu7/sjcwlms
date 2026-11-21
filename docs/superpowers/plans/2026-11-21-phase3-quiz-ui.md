# Phase 3 Quiz: UI design spec

Binding for Tasks 3, 5 and 6 of `2026-11-21-phase3-quiz.md`. Use the existing design system only:
- **Components:** `x-app-layout`, `x-breadcrumb`, `x-page-header`, `x-stat-card`, `x-empty-state`, `x-icon`, `x-avatar`, `x-flash`, `x-status-badge`.
- **Classes:** `card`, `card-head`, `card-body`, `btn-primary`, `btn-soft`, `btn-orange`, `btn-secondary`, `btn-sm`, `btn-soft-danger`, `badge-*`, `tile-*`, `form-*`, `table-wrap`, `data-table`, `section-title`, `link-action`.
- **Tokens:** `primary` (blue), `secondary` (orange), `accent` (purple), `success`, `warning`, `danger`, `ink`.
- **Fonts:** headings use `font-display`. No new CSS files, colours or fonts. Pages start with `<div class="space-y-6">` (the layout already provides the container).

**Applies to every screen:**
- **Question type colours.** Use the same colour everywhere a type appears:
  - **MCQ:** `badge-primary` / `tile-sky`, label "Multiple choice"
  - **Fill in the blank:** `badge-orange` / `tile-amber`, label "Fill in the blank"
  - **True/False:** `badge-purple` / `tile-violet`, label "True / False"
- **Status never relies on colour alone.** Always pair it with an icon and words (✓ Correct / ✗ Incorrect, Passed / Not passed).
- **Use real form controls.** Radios and checkboxes stay real `<input>`s (visually styled cards with `sr-only` inputs or `peer` styling), with visible keyboard focus rings (`focus-visible:ring-4 ring-primary/20`).
- **Mobile first.** Every layout works at 375 px wide with no horizontal scrolling of the page. Wide tables scroll inside `table-wrap`.
- **Copy.** Short and plain. Numbers are shown as "18/20" and "90%".

---

## 1. Quiz builder (`admin/quiz/edit`), Task 3

Breadcrumb: Manage / Courses / {course} / Quiz. Page header: "Quiz · {course}". Actions: **Results** (`btn-secondary`), **Add question** (`btn-primary`, plus icon).

**Summary strip** (4 `x-stat-card`s): Questions (sky), Total marks (violet), Pass mark (teal, "60%"), Per attempt (amber: "All" or "10 of 24").

**Layout:** `grid gap-6 xl:grid-cols-[22rem_minmax(0,1fr)]`.

- **Left: settings card** (`card`, `xl:sticky xl:top-24`), titled "Quiz settings". The fields are grouped with small uppercase group labels:
  1. *Passing:* pass mark % (placeholder shows the department default, for example "Department default: 50%").
  2. *Questions:* "Questions per attempt" (blank = all) and a **Shuffle** toggle switch with a hint.
  3. *Attempts:* max attempts (blank = unlimited) and a cooldown in hours.
  4. *Timing:* time limit in minutes (blank = no limit).
  5. *Show correct answers:* **three radio cards**, stacked: Never / After every attempt / Only after passing. Each has a one-line hint. The selected card gets `ring-2 ring-primary bg-primary/5`.
  
  The footer has **Save settings** (`btn-primary`, full width).
- **Right: question list.** A `card` with `card-head` "Questions" and a count badge.
  - Each question is a row block (`p-5 border-t`):
    - **Left:** a number circle (`h-8 w-8 rounded-full bg-primary/10 text-primary font-display font-bold`).
    - **Middle:** the type badge and marks pill ("2 marks", `badge-neutral`), then the question text (2-line clamp).
    - **Preview line:**
      - MCQ: options as small chips, with the correct ones as `badge-success` with ✓.
      - T/F: "Answer: True".
      - Fill in the blank: the text with each blank as a numbered chip `①`, plus "Accepted: apple, apples".
    - **Right:** icon buttons: ↑ ↓ (reorder POST forms), Edit (`link-action`), Delete (`link-danger` with a confirm).
  - **Empty state:** `x-empty-state` icon `check-circle`, "No questions yet", "Add your first question. Students can take the quiz once it has at least one question.", with an Add question button.
- **Warning banner** (on the course edit page and here) when the course is published and has 0 questions: `alert-warning` "Students can't finish this course until the quiz has questions."

## 2. Question form (`admin/quiz/question-form`), create and edit, Task 3

Breadcrumb: … / Quiz / New question (or Edit question). Max width `max-w-4xl`. One `<form>`, with Alpine `x-data` holding `type`, the options and the blank count.

1. **Type picker:** 3 selectable cards in a row (`grid sm:grid-cols-3 gap-3`).
   - Each card has the type tile icon, the label, and a one-line description:
     - MCQ: "Pick one or more right options"
     - Fill in the blank: "Students type the missing words"
     - T/F: "A statement that is true or false"
   - Use radio inputs. The selected card gets `ring-2 ring-primary bg-primary/5`. Changing the type keeps the question text.
2. **Question card:** a "Question" textarea (4 rows).
   - For Fill in the blank, a hint under it: "Type ___ (three underscores) where each blank goes."
   - Then a **live preview** box (`rounded-xl bg-slate-50 p-4`) that renders the text with numbered underline chips for the blanks, updated as the editor types.
3. **Answers card** (changes with the type):
   - **MCQ:**
     - Option rows: a letter badge A–F (`h-8 w-8 rounded-lg bg-slate-100 font-semibold`), a text input, a **Correct** toggle (a checkbox styled as a pill that turns `badge-success` with ✓ when on), and a remove ✕ (hidden when only 2 options remain).
     - **+ Add option** (`btn-soft btn-sm`, disabled at 6).
     - Above the rows, a toggle "More than one correct answer". When it's off, the Correct controls behave as a single choice (ticking one unticks the others, in Alpine).
   - **True/False:** two large choice cards side by side, **True** and **False**, with a check icon. Pick the correct one.
   - **Fill in the blank:** one block per blank, shown automatically from the preview count. Each has the label "Blank ① accepted answers", a textarea with one answer per line, and the hint "Capital letters, extra spaces and a final full stop or comma are ignored."
     - A collapsible "Numeric answer" section with the tolerance input ("Accept answers within ±").
4. **Marks and explanation card:** marks (number, default 1), and an explanation textarea with the hint "Shown with the correct answers, if students are allowed to see them."
5. **Sticky footer bar** (`sticky bottom-0 bg-white/90 backdrop-blur border-t`): Cancel (`btn-secondary`) and **Save question** (`btn-primary`).

Validation errors appear at the top (`x-flash`) and next to the relevant field (`text-danger text-sm`).

## 3. Quiz card on the student course page (`x-quiz-card`), Task 5

A `card` titled "Course quiz", with an `award` tile on the left of the header.

**Info chips row** (`badge-neutral` with icons): "10 questions" (or "10 of 24"), "20 min" (or "No time limit"), "Pass mark 60%", "Attempts 1 of 3" (or "Unlimited attempts").

**State block.** One per state, each with a tile, a title, one line of text and an action:

| State | Tile | Title | Text | Action |
| --- | --- | --- | --- | --- |
| lessons_incomplete | `bg-slate-100 text-slate-400` lock-style (`clock` icon) | Quiz locked | Finish all lessons to unlock the quiz. ({done}/{total} done) | none |
| no_questions | slate | Quiz coming soon | Your department hasn't added questions yet. | none |
| ready | `tile-sky` | Ready when you are | You need {pass}% to pass. | **Start quiz** `btn-orange` |
| open attempt | `tile-amber` | Quiz in progress | {answered}/{n} answered · {time left} | **Resume quiz** `btn-primary` |
| cooldown | `tile-amber` | Try again soon | You can try again on {date, time}. | none |
| max_attempts | `tile-rose` | No attempts left | You've used all {n} attempts. Contact your department. | none |
| passed | `tile-teal` | Passed! | Score of record **18/20 (90%)**, shown big (`font-display text-3xl`) | View result |

**Previous attempts:** a compact list under the state block (`divide-y`): "Attempt 2 · 12 Nov · 14/20 (70%)" with a Passed or Not passed badge and a "View" link.

## 4. Attempt page (`student/quiz/attempt`), Task 5

The layout is focused: keep the app layout and breadcrumb (Courses / {course} / Quiz).

- **Sticky quiz bar** (`sticky top-[72px] z-30 card px-4 py-3`), a flex row that wraps on mobile:
  - **Left:** the course title (truncated) and "Question set · {n} questions".
  - **Middle:** an answered progress bar, "Answered 3/10", with the thin `h-1.5` bar.
  - **Right:**
    - **Timer pill** (only when timed): `badge-neutral` with a clock icon and "12:34". It turns `badge-warning` under 5 min and `badge-danger` with a pulse under 1 min.
    - **Save indicator:** "Saving…", then "Saved ✓" (`text-success text-xs`), or "Offline, will retry" (`text-warning`).
    - **Submit** button (`btn-primary`).
- **Body:** `grid gap-6 xl:grid-cols-[minmax(0,1fr)_16rem]`.
  - **Questions column:** each question is a `card` with `id="q-{n}"` and `scroll-mt-40`.
    - **Header:** a number circle, "Question 3 of 10", the type badge and the marks pill.
    - **Text:** `text-base text-ink leading-relaxed`. For fill-in, the inline inputs sit within the sentence: `inline-block w-40 border-0 border-b-2 border-slate-300 focus:border-primary bg-transparent text-center`, each with an `aria-label` "Blank 1".
    - **MCQ and T/F options:** full-width clickable option cards (`flex items-center gap-3 rounded-xl border-2 p-4`), with the letter badge A–F and the option text.
      - Unselected: `border-slate-200 hover:border-primary/40`. Selected: `border-primary bg-primary/5` with the letter badge `bg-primary text-white`.
      - Multiple choice shows a hint chip "Select all that apply" and uses checkboxes; otherwise radios.
      - T/F shows two cards side by side on `sm` screens and up.
  - **Navigator rail** (`xl` only, `sticky top-40`): a `card` "Questions" with a 5-column grid of numbered squares (`h-9 rounded-lg`). Answered squares are `bg-primary text-white`; unanswered are `bg-slate-100`. Clicking jumps to the question. A legend sits underneath. On smaller screens the navigator becomes a horizontal scrollable chip row under the quiz bar.
- **Submit confirm** (Alpine modal, `x-modal`-like markup in the page): "Submit your answers?" plus "You have {k} unanswered questions" (in warning style when k > 0), with Cancel and Submit buttons. When the time runs out, show a full-width banner "Time's up, submitting your answers…" and submit without asking.

## 5. Result page (`student/quiz/result`), Task 5

- **Hero card:**
  - **Left:** an SVG **score ring** (a 120 px donut). The stroke is `success` when passed, otherwise `warning`. The percent is in the middle (`font-display text-3xl font-bold`).
  - **Right:**
    - **Passed:** title "Passed 🎉" with `badge-success`, then "You scored 18/20 · Pass mark 60%".
    - **Not passed:** "Not passed yet" with `badge-warning`, then "You scored 9/20 · You needed 60%".
    - **Meta chips:** "Attempt 2", "Submitted 12 Nov, 10:42", and "Time taken 14 min" when timed.
  - **Actions:** Back to course (`btn-secondary`); **Try again** (`btn-orange`) only when availability allows, otherwise the reason line, for example "You can try again on …".
- **Answer review** (only when allowed by `show_answers`). Otherwise a calm info card: "Correct answers aren't shown for this quiz." or "Correct answers are shown once you pass."
  - Each question is a `card` with a coloured left border (`border-l-4 border-success` / `border-danger`) and a header "Question 3 · ✓ Correct · 2/2 marks" (or "✗ Incorrect · 0/2").
  - Option cards repeat the attempt styling, read-only:
    - The student's choice is marked "Your answer".
    - Correct options get `bg-success/10 border-success` with ✓.
    - A wrongly chosen option gets `bg-danger/10 border-danger` with ✗.
  - Fill-in: "Your answer: *gray*", then "Accepted: grey".
  - **Explanation box:** `rounded-xl bg-primary/5 p-4` with an `sparkles` icon, the label "Explanation", and the text.
- When answers aren't shown, still list each question with only "✓ Correct / ✗ Incorrect", without the answers. Ruling: this tells students which questions to revise without giving the answers away.

## 6. Results (`admin/quiz/results`), Task 6

Breadcrumb: … / Quiz / Results. Header actions: back to the quiz builder.

- **Stats row:** Attempts (sky), Students (violet), Pass rate (teal, "62%"), Average score (amber).
- **Tabs** (two buttons styled as segmented control: `rounded-xl bg-slate-100 p-1`, active `bg-white shadow-card`), using an Alpine tab state plus a `?tab=` query so the tab survives reloads:
  1. **Attempts:** filters (search, status). The table has these columns:
     - Student (avatar, name, roll)
     - Home dept badge (own department blue, others orange, as on the Learners page)
     - Attempt #
     - Score (a mini bar plus "14/20")
     - % 
     - Result badge
     - Submitted
     - View link
  2. **Typed answers to review:** one `card` per fill-in question.
     - **Header:** the question text and the blank number.
     - **List:** wrong typed answers as rows, each with the answer in a `font-mono` chip, "×3 students", and an **Accept this answer** button (`btn-soft btn-sm`, with a confirm: "Accept "gray" for blank 1 and re-mark past attempts? Scores can only go up.").
     - **Empty state:** "Nothing to review. Every typed answer matched."
- **Flash after re-grade:** "Accepted "gray". 3 attempts re-marked, 2 students now pass."

## 7. Attempt detail (`admin/quiz/attempt`), Task 6

- **Header card:** the student (avatar, name, email, home department badge), the attempt number, the score ring (same as the result page), and the submitted time.
- **Then** the same answer-review cards as the student result page, always showing the correct answers and explanations.
- **Accept shortcut:** each wrong fill-in answer has an inline "Accept this answer" link.
