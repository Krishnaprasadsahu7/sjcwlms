# Phase 4 Certificates: UI design spec

Binding for Tasks 3, 4, 6 and 7 of `2026-11-22-phase4-certificates.md`. Use the existing design system only:
- **Components:** `x-app-layout`, `x-breadcrumb`, `x-page-header`, `x-stat-card`, `x-empty-state`, `x-icon`, `x-avatar`, `x-flash` (with `status_tone`), `x-status-badge`.
- **Classes:** `card`, `card-head`, `card-body`, `btn-*`, `badge-*`, `tile-*`, `form-*`, `table-wrap`, `data-table`, `section-title`, `link-action`, `alert-*`.
- **Tokens** `primary` / `secondary` / `accent` / `success` / `warning` / `danger` / `ink`, and `font-display` for headings.

No new colours or CSS files. Pages start with `<div class="space-y-6">`.

**Applies to every screen:**
- **Status always pairs an icon with words:** Valid ✓, Revoked ✗, Default ★, Archived.
- **Real form controls** with visible focus rings (`focus-visible:ring-4 ring-primary/20`).
- **Mobile:** works at 375 px. The designer is the one exception: it needs at least 1024 px, and below that it shows a friendly notice instead (see section 2).
- **Destructive actions** (revoke, reset) ask for confirmation in a modal that explains the consequence in one sentence.

---

## 1. Certificate templates (`admin/certificates/templates/index`), Task 3

Breadcrumb: Manage / Certificates / Templates. Header: "Certificate templates". Actions: **New template** (`btn-primary`). The super admin also gets a department select.

Tabs (segmented control, as in Phase 3 results): **Templates** | **Issued certificates** (Task 7 page) | **Grade bands**.

- **Template grid:** `grid gap-6 sm:grid-cols-2 xl:grid-cols-3`. Each template is a `card` with:
  - **Top:** a live mini preview, `x-certificate-canvas` of the latest version with sample values, inside `rounded-xl ring-1 ring-slate-200 overflow-hidden`.
  - **Body:** the name (`font-display font-semibold`) and badges: `badge-primary` "★ Default", `badge-neutral` "Archived", and "v{n} · saved {diffForHumans}". Also "Used by N courses".
  - **Footer actions:** **Design** (`btn-primary btn-sm`), **Set as default** (`btn-soft btn-sm`, hidden when it's already the default or archived), **Archive** / **Unarchive** (`link-action`).
- **Empty state:** award icon, "No templates yet", "Create your department's first certificate. You can start from a ready-made layout.", with the New template button.
- **New template modal:** a name input and "Start from: Classic layout" (the only option in v1), plus Create.

## 2. Designer (`admin/certificates/templates/designer`), Task 4

Full-width working layout inside the app layout. Below `lg` (1024 px), show a `card` with the message "The certificate designer needs a larger screen. Open it on a laptop or desktop." and a "Preview PDF" button only.

- **Top toolbar** (`card` with `flex flex-wrap items-center gap-3 p-3`, `sticky top-[72px] z-30`):
  - template name (with a back link to the templates list)
  - page size select (A4 / Letter) and orientation toggle (two small segmented buttons with icons)
  - **Background**: upload or replace (a thumbnail chip with ✕ to remove)
  - the "Unsaved changes" indicator (`badge-warning`) or "Saved v{n}" (`badge-success`)
  - **Preview PDF** (`btn-secondary`), **Save** (`btn-primary`), and a **History** dropdown (versions with date and author, each with a "Restore as new version" link)
- **Body:** `grid gap-4 lg:grid-cols-[15rem_minmax(0,1fr)_19rem]`.
  - **Left: Add elements panel** (`card p-3`): buttons with icon and label, stacked:
    - Static text
    - Field
    - Sentence
    - Image
    - Department logo
    - Signature
    - QR code
    
    Under them, the **Layers** list: elements in order, each with a type icon and short label, clickable to select, with an ↑ ↓ reorder (draw order).
  - **Centre: canvas.** A grey work area (`bg-slate-100 rounded-2xl p-6`) holding the page (white, shadow, the true aspect ratio scaled to fit the width).
    - Elements are absolutely positioned boxes showing the sample content.
    - **Hover:** a dashed outline.
    - **Selected:** `ring-2 ring-primary`, with a corner resize handle (`h-3 w-3 rounded-sm bg-primary`) and a floating mini bar (Duplicate, Delete).
    - **Snap guides:** thin `bg-secondary` lines appear when an element's centre aligns with the page's vertical or horizontal centre.
    - **Rulers:** none in v1. A small fixed readout shows "x 42 mm · y 80 mm · 120 × 20 mm" for the selected element.
  - **Right: Properties panel** (`card p-4 space-y-5`), shown when an element is selected. Otherwise a hint: "Select an element to edit it."
    - **Content:**
      - **text:** a textarea.
      - **field:** a select of friendly labels, for example "Student name", "Score (%)".
      - **sentence:** a textarea plus a row of placeholder chips (`badge-primary`, clickable to insert at the cursor), each labelled with the friendly name.
      - **image / logo:** an asset picker grid of thumbnails plus Upload.
      - **signature:** an image picker, a "Name" input and a "Title" input.
      - **qr:** an info line, "Links to the public verification page."
    - **Style** (text-bearing types):
      - font select: Sans, Serif, Script, Hindi (Devanagari)
      - size number (pt) with − / + buttons
      - colour input with swatches of the brand colours
      - Bold and Italic toggles (pressed state `bg-primary/10 text-primary`)
      - alignment segmented control (left / centre / right icons)
    - **Position:** number inputs x, y, w, h (mm), plus rotation 0° / 90°.
- **Preview** opens the PDF in a new tab. While it renders, the Preview button shows a spinner and "Rendering…".
- **Save success:** a toast "Saved as version {n}". **Validation errors** from the server are listed in an `alert-danger` above the canvas, and the offending element is selected.

## 3. Grade bands (`admin/grade-bands/edit`), Task 3

The "Grade bands" tab of the certificates area.
- A `card max-w-2xl` titled "Grade bands", with the help text "Optional. If set, certificates can print a grade. The highest band at or below the student's score is used."
- Rows: "From [ 90 ]%  →  Grade [ A ]" with a remove ✕. Below, **+ Add band** (`btn-soft btn-sm`).
- A live example line: "A student scoring 82% gets grade B" (computed in Alpine from the rows).
- Footer: **Save grade bands**.
- Empty: "No grade bands. Certificates will leave the grade blank."

## 4. My certificates (`student/certificates/index`) and quiz card hook, Task 6

Breadcrumb: Certificates. Header "My certificates", subtitle "Download your certificates or share the verification link."
- **Grid** `sm:grid-cols-2 gap-6` of certificate cards (`card overflow-hidden`):
  - **Top:** `x-certificate-canvas` thumbnail.
  - **Body:** the course title (`font-display`), the department badge, "Issued 21 November 2026", the number in `font-mono text-sm`, and the score chip "18/20 · 90%".
  - **Actions:** **Download PDF** (`btn-primary btn-sm`, download icon) and **Copy verification link** (`btn-soft btn-sm`, which copies the URL and shows "Copied ✓").
  - **Revoked certificates:** shown greyed out (`opacity-60`), with `badge-danger` "✗ Revoked on {date}" and no download.
- **Pending:** for a course that is passed but has no certificate yet, a card with a `tile-amber` clock, "Certificate pending", and "Your department is finishing the certificate design. It will appear here automatically."
- **Empty state:** award icon, "No certificates yet", "Finish a course and pass its quiz to earn your first certificate.", with a link to Browse courses.
- **Quiz card, Passed state** (from Phase 3): add **Download certificate** (`btn-primary btn-sm`) next to View result, or the "Certificate pending" line.
- **Dashboard:** "Certificates earned" shows the real count and links to My certificates.

## 5. Public verification (`verify/index`, `verify/show`), Task 6

These use the public layout: the same light navbar as the landing page, with no app sidebar or profile banner. They're centred, `max-w-3xl`.
- **Search** (`/verify`):
  - Hero heading "Verify a certificate", with subtext "Enter the certificate number printed on the certificate, or scan its QR code."
  - One large input (`font-mono`, placeholder "PHAR-2026-000123") and a **Verify** button (`btn-primary`).
- **Result card** (`card overflow-hidden`):
  - **Status banner** across the top:
    - **valid:** `bg-success/10 text-success` with check-circle, "Valid certificate".
    - **revoked:** `bg-danger/10 text-danger` with ✗, "Revoked on {date}".
    - **not found:** `bg-slate-100 text-slate-600`, "Certificate not found. Check the number and try again."
  - **Then:** a definition list (two columns on `sm`):
    - Student
    - Course
    - Department
    - Score (18/20 · 90%)
    - Issued on
    - Certificate number (mono)
  - **Below:** the certificate thumbnail (`x-certificate-canvas`) in a framed box.
  - **Footer:** the college name and logo, with the small note "This page shows only the details printed on the certificate."
- Revoked certificates still show the details, with the revoked banner. The reason is never shown.
- **Throttled:** a friendly 429 page, "Too many checks. Please wait a minute and try again."

## 6. Issued certificates (staff: `admin/certificates/index`, `show`), Task 7

The "Issued certificates" tab of the certificates area.
- **Stats:** Issued (sky), Active (teal), Revoked (rose), Pending (amber: passed but no certificate).
- **Filters bar** (`card p-4`): search ("Number or student name"), a course select and a status select (Active / Revoked).
- **Table:**
  - Number (mono, linked to the detail page)
  - Student (avatar, name, home department badge)
  - Course
  - Score
  - Issued
  - Status badge
  - Actions: View, Download
- **Pending notice:** if pending > 0, an `alert-warning` "N students passed but have no certificate. Check that the course has a certificate template." with a link to Templates.
- **Detail page:**
  - **Left (`lg:col-span-2`):** the large `x-certificate-canvas` and a **Download PDF** button.
  - **Right:** a details card (the snapshot fields; staff also see the email and roll number), a "Verification link" with a copy button, and a **History** list (issued, revoked, reissued from or to, with links to the related certificate).
  - **Actions card** (dept admin and super admin only):
    - **Reissue** (`btn-soft`), with a confirm modal: "Reissue creates a new certificate number with the student's current name and the latest template. The score and completion date stay the same. The current certificate will show as revoked."
    - **Revoke** (`btn-soft-danger`), with a modal requiring a reason textarea: "Revoking is final. The verification page will show this certificate as revoked."
  - **Reset enrolment** (dept admin and super admin, only on a revoked certificate's detail page and the learners row): a confirm modal: "Reset clears lesson progress and gives the student a fresh set of quiz attempts. Past attempts are kept for the record."
