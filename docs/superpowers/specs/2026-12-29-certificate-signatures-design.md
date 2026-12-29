# Certificate signatures: HoD and Principal at the bottom corners — design

**Date:** 2026-12-29 · **Status:** approved by the owner (chat, 2026-12-29)

## Why
Certificates must carry two signatures at the bottom, one on each side: the **Head of the Department** and the **Principal**. The designer already has a `signature` element (image + name + title) whose image comes from a department `template_assets` row of type `signature`, but:
- the default layout puts both signature boxes in the middle, without images;
- the Principal is the same person for every department, and uploading their signature 23 times (once per department) is wasteful and error-prone.

## What the owner decided
- **The Principal's signature is uploaded once, for the whole college,** by a super admin. Every department's certificate uses it.
- **Each department uploads only its own HoD signature** (and the HoD's name).
- Layout: **HoD at the bottom left, Principal at the bottom right.**

## How it works

### 1. College-wide Principal signature (super admin)
- In Admin → Settings (super admin only), a new **"Principal's signature"** card: signature image upload (PNG/JPG/WEBP, max 2 MB, a transparent PNG recommended), the Principal's **name**, and the **title** (default "Principal"). Show the current image with a Replace / Remove action.
- Store it as a college-wide asset: re-encode the image (keep PNG transparency; use or extend `ImageReencoder`), store it on the private/public disk following how branding/appearance assets are stored, and save path + name + title through the existing settings store (`App\Support\Settings` / `SettingsStore`). Audit `settings.principal_signature_updated`.

### 2. Signature element source
- A `signature` element gains `source`: `"department"` (default: today's behaviour; `asset_id` references this department's `signature` asset, plus `name` / `title` typed in the element) or `"principal"` (no `asset_id`; image, name and title come from the college-wide setting at render time).
- `TemplateElements` validation/normalisation: `source` in [department, principal]; `asset_id` required only for `department` sources **that have an image** (keep today's rule for whether an image is mandatory: check the current code: the DefaultLayout signatures have no image and print only name and title lines, so an image must stay optional). A `principal` element stores no name/title/asset of its own.
- Renderer (`CertificateRenderer` / mPDF) and the designer preview render a `principal` element with the setting's image, name and title. If the Principal's signature is not set yet, render the name/title line only (like an image-less signature today) and show a hint in the designer: "Upload the Principal's signature in Settings (super admin)".
- Issued certificates are stored PDFs, so changing the Principal's signature later never changes certificates already issued (the spec's "issued certificates never change" holds).

### 3. Designer
- When a signature element is selected: a "Signature of" choice: **This department (HoD)** / **College Principal (set in Settings)**. For the Principal choice hide the image upload and name/title inputs and show the current Principal's name read-only.
- The existing upload flow for department signature images stays.

### 4. New default layout (A4 landscape)
- `DefaultLayout`: HoD signature (`source: department`, title "Head of Department") at the **bottom left**, Principal (`source: principal`) at the **bottom right**, QR code moved to the **bottom centre**, issue date and certificate number moved so nothing overlaps (e.g. a small line above the signatures or under the QR; pick a clean arrangement and check it in the rendered PDF).
- **Existing templates:** a migration adds a new version to every template whose latest version's elements are exactly the old default layout (unedited "Classic" templates, e.g. History's), using the new default layout, with `created_by` = that version's creator. Templates someone has edited are left alone. Do not edit existing versions (they are immutable).

### 5. Quick HoD setup for department admins
- On the department's certificate templates page, a small **"Signatures on certificates"** card: shows the HoD signature (upload image + HoD name) and the Principal's (read-only, from Settings). Saving the HoD part creates a new version of the department's **default template** with its `source: department` signature element(s) titled "Head of Department" updated (image asset + name). This saves dept admins from having to use the designer. If the default template has no HoD signature element, say so and link to the designer.

## Must not
- Allow a dept admin to change the Principal's signature (super admin only; 403 otherwise; matrix rows for every new route).
- Break CSP (no inline handlers / un-nonced scripts), the permission matrix, or existing templates' validation.
- Change any issued certificate.

## Tests
Principal upload: super admin saves image + name; dept admin/faculty → 403; image re-encoded. Rendering: a `principal` element renders the setting's image/name/title in the PDF (assert via the renderer's HTML or a spy, the way existing renderer tests do); unset → name/title line only. Validation: `source` values; `principal` element without asset passes; `department` with a foreign department's asset fails (existing rule). Default layout: HoD left / Principal right / no overlaps (x ranges). Migration: unedited Classic gets a v2 with the new layout; an edited template does not. Quick HoD card: saving creates a new default-template version with the HoD image and name; other department's template untouched; faculty can't.
