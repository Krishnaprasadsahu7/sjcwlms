# Phase 5B: Appearance and Mobile Polish Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Give the super admin an Appearance screen that rebrands the whole portal (identity, colours, presets, fonts, login/landing page, footer, emails, menu labels) with a live preview, publish and one-click restore, and make every screen usable on a phone.

**Architecture:** Appearance data lives as a JSON draft in `settings` (`appearance_draft`) and as published, immutable rows in a new `appearance_versions` table; the latest row is live. A `ThemeCss` compiler turns a version into CSS custom properties served at `/theme.css?v={version}` with long cache headers (the version id busts the cache on publish), loaded after the Vite bundle. Tailwind already reads `rgb(var(--c-*))` tokens (`tailwind.config.js`), so no rebuild is needed for colour changes. Branding images go on the private disk through `ImageReencoder` and are served by a public, cached route (no `storage:link` needed on shared hosting).

**Tech Stack:** PHP 8.3, Laravel 12, Blade + Alpine, Tailwind (tokens via CSS variables), Pest.

**Spec:** `docs/2026-11-20-college-lms-design.md` §11a (Appearance), §12 (screens), §15 (security), §17 phase 5 ("mobile polish"). Builds on Phase 5A (`docs/superpowers/plans/2026-12-09-phase5a-emails-videos-dashboards.md`) for queued emails.

## Global Constraints

- **Super admin only.** Every Appearance route checks `isSuperAdmin()` server-side (403 otherwise). Department admins can't change the portal look.
- **Colour keys** (each a `#RRGGBB` hex, validated `^#[0-9A-Fa-f]{6}$`), mapped to CSS variables as space-separated RGB triplets: `primary`→`--c-primary`, `primary_fg` (button text)→`--c-primary-fg`, `secondary`→`--c-secondary`, `accent`→`--c-accent`, `header_bg`→`--c-header-bg`, `header_fg`→`--c-header-fg`, `link`→`--c-link`, `success`→`--c-success`, `warning`→`--c-warning`, `danger` (error)→`--c-danger`, `page`→`--c-page`, `ink` (headings/text)→`--c-ink`. Defaults are today's values in `resources/css/app.css` `:root`; `header_bg` `#FFFFFF`, `header_fg` `#161C2D`, `link` `#1D5CDE`.
- **Fonts:** heading and body each chosen from this fixed list (loaded from fonts.bunny.net, as today): `DM Sans`, `Outfit`, `Inter`, `Poppins`, `Lato`, `Merriweather`, `Noto Sans`. Defaults: body `DM Sans`, heading `Outfit`. Base size `small` (15px) | `normal` (16px, default) | `large` (17px) on `html`.
- **Presets:** four built-in — `Default` (current colours), `Ocean` (primary `#1D5A8A`, secondary `#12B0C8`, accent `#1C2563`), `Maroon` (primary `#8C1C3A`, secondary `#D9A441`, accent `#3B2F63`), `Forest` (primary `#1F6E43`, secondary `#E3A008`, accent `#2B4C7E`); other keys from Default. "Save current as preset" (name ≤ 40 chars, at most 10 custom presets, stored in setting `appearance_presets`) and "Reset to default".
- **Identity:** `college_name` (≤ 150, the existing setting key — Appearance becomes its only editor; remove the field from the Settings page), `short_name` (≤ 30), `tagline` (≤ 150), `logo_light`, `logo_dark`, `favicon`.
- **Images:** PNG or JPG ≤ 5 MB, re-encoded through `App\Support\ImageReencoder` (keep alpha only when present, as it does): logos longest side ≤ 600 px, favicon 64×64 (square crop centre), login background and banners longest side ≤ 1920 px flattened to RGB. Stored on the private `local` disk under `branding/{uuid}.png`, rows never overwritten (new upload = new file). Served by `GET /branding/{file}` (public, `Cache-Control: public, max-age=31536000, immutable`, `X-Content-Type-Options: nosniff`, 404 for anything not under `branding/` or not a `[0-9a-f-]{36}\.png` name). No SVG.
- **Login and landing:** background `image` or `colour` (hex); `welcome_heading` (≤ 120), `welcome_text` (≤ 600, plain text, line breaks kept); up to 5 banner images (slider on the landing page, auto-advance 6 s, pauses on hover, respects `prefers-reduced-motion`); announcement bar: `text` (≤ 200), `colour` (hex), `enabled` bool, optional `ends_at` date (hidden after that date, in `config('lms.schedule_timezone')`).
- **Footer:** `text` (≤ 300), `contact_email`, `contact_phone` (≤ 30), `address` (≤ 300), up to 8 links (`label` ≤ 40, `url` must be `http://` or `https://`), social links for exactly `facebook`, `instagram`, `youtube`, `linkedin`, `x` (https URLs, optional).
- **Menu labels:** only these keys are renamable, each ≤ 30 chars, blank = default: `courses` ("Courses", staff nav), `my_courses` ("My courses"), `catalogue` ("Catalogue"), `my_certificates` ("My certificates"), `certificates` ("Certificates", staff nav).
- **Draft, preview, publish:** edits save to the draft; nothing changes for other users until **Publish**, which inserts an `appearance_versions` row (`data` JSON, `published_by`, `created_at`) and becomes live. **Restore** publishes a copy of an older version (new row). Keep all rows. The draft starts as a copy of the live version.
- **Contrast check (warning, never a block):** WCAG AA ratio ≥ 4.5 for `primary_fg` on `primary`, `header_fg` on `header_bg`, `ink` on `page`, `link` on `page`, `#FFFFFF` on `danger`. Shown live in the editor and listed on the publish confirmation.
- **Audit:** `appearance.published`, `appearance.restored`, `appearance.reset`, `appearance.preset_saved`, `appearance.preset_deleted`, `appearance.asset_uploaded`.
- **Escaping:** all appearance text is plain text rendered with `{{ }}`; colours only ever reach CSS after hex validation; URLs only http/https. No HTML from the Appearance screen reaches a page.
- **Emails** use the live logo (absolute URL to `/branding/...`), primary colour for the button and header rule, and the footer text, via published Laravel mail views (`resources/views/vendor/mail`).

## Review Focus

1. **CSS injection through a colour or font value** (e.g. `#fff;}body{display:none` or a font name with quotes) must be impossible: only validated hex and whitelisted font names reach `/theme.css`. Test in Task 1.
2. **A non-super-admin or a guest editing or publishing** must get 403/redirect; a guest may only read `/theme.css` and `/branding/{file}`. Test in Task 2.
3. **Path traversal or arbitrary file reads through `/branding/{file}`** (`../.env`, `certificates/...`) must 404. Test in Task 2.
4. **A stale cached theme after publish:** the layout's `theme.css` URL must change on every publish. Test in Task 1.
5. **Phone-width use:** at 375 px wide, navigation is reachable, every table scrolls inside its card instead of widening the page, and the certificate designer shows a "use a larger screen" notice instead of a broken canvas. Test in Task 6.

## File Structure

- `database/migrations/2026_12_10_000100_create_appearance_versions_table.php`; `app/Models/AppearanceVersion.php`.
- `app/Support/Appearance/AppearanceDefaults.php` (defaults, presets, font list, colour keys, menu label keys), `AppearanceStore.php` (draft/live/publish/restore/presets), `ThemeCss.php` (compiler), `Contrast.php` (WCAG ratio).
- `app/Http/Controllers/ThemeCssController.php`, `BrandingAssetController.php`; `app/Http/Controllers/Admin/AppearanceController.php`, `AppearancePreviewController.php`; `app/Http/Requests/Admin/AppearanceRequest.php`.
- `app/View/Composers/AppearanceComposer.php` (shares `$appearance` = live data with layouts) or a `Appearance` facade-style helper `App\Support\Appearance\Appearance::live()` — pick one, used everywhere.
- Views: `resources/views/admin/appearance/{edit,preview}.blade.php` and partials; layouts `app`, `guest`, `public`; `resources/views/welcome.blade.php`; components `announcement-bar`, `site-footer`, `banner-slider`; `resources/views/vendor/mail/html/*`.
- Tests: `tests/Feature/Appearance/*`, `tests/Feature/MobileLayoutTest.php`.

---

### Task 1: Appearance store, versions and the theme stylesheet

**Files:** Create the migration, `AppearanceVersion`, `AppearanceDefaults`, `AppearanceStore`, `ThemeCss`, `ThemeCssController`, `tests/Feature/Appearance/ThemeCssTest.php`, `tests/Unit/Appearance/AppearanceStoreTest.php` (or Feature if DB needed). Modify `routes/web.php` (`GET /theme.css` name `theme.css`, no auth, outside throttles), `resources/views/layouts/{app,guest,public}.blade.php` (link `route('theme.css', ['v' => $liveVersionId ?? 0])` after `@vite`; font `<link>` built from the live fonts), `tailwind.config.js` (tokens `header-bg`, `header-fg`, `link`; `fontFamily.sans`/`display` read `var(--font-sans)` / `var(--font-display)` with today's fallbacks), `resources/css/app.css` (`:root` gains the three new tokens and the two font variables with defaults identical to today).

**Interfaces:**
- Produces: `AppearanceStore::live(): array` (merged with defaults; cached per request), `liveVersionId(): ?int`, `draft(): array`, `saveDraft(array $data): void`, `publish(User $by): AppearanceVersion`, `restore(AppearanceVersion $v, User $by): AppearanceVersion`, `reset(): void` (draft := defaults), `presets(): array`, `savePreset(string $name): void`, `deletePreset(string $name): void`; `ThemeCss::compile(array $appearance): string`; `AppearanceDefaults::COLOUR_KEYS`, `FONTS`, `PRESETS`, `MENU_LABEL_KEYS`, `defaults(): array`.
- Data shape (`appearance_versions.data` and the draft): `{ identity: {short_name, tagline, logo_light, logo_dark, favicon}, colours: {<key>: '#RRGGBB'}, fonts: {heading, body, size}, login: {background_type, background_colour, background_image, welcome_heading, welcome_text, banners: [file...]}, announcement: {text, colour, enabled, ends_at}, footer: {text, contact_email, contact_phone, address, links: [{label,url}], social: {facebook,...}}, menu_labels: {<key>: string} }`. `college_name` stays in its own setting.

- [ ] **Step 1: Write the failing tests:**
  - `it('serves default theme css matching today\'s colours')`: GET `/theme.css` → 200, `Content-Type: text/css`, body contains `--c-primary: 29 92 222;` and `--font-sans: "DM Sans"`, header `Cache-Control` contains `max-age=31536000`.
  - `it('compiles a published version')`: publish with primary `#8C1C3A`, body font `Inter`, size `large` → CSS contains `--c-primary: 140 28 58;`, `--font-sans: "Inter"`, `html{font-size:17px}`.
  - `it('never emits an invalid colour or font')`: `ThemeCss::compile` given colours `#fff;}body{display:none`, `red`, and font `Comic"};x{` falls back to defaults for those keys; output contains no `}body` and no `Comic`.
  - `it('changes the stylesheet url on publish')`: GET `/` (welcome) contains `theme.css?v=0`; after publish contains `theme.css?v={id}`; after a second publish a different id.
  - `it('keeps the draft private until publish')`: saveDraft with a new primary → `/theme.css` unchanged; publish → changed. `restore` of version 1 creates version 3 equal to version 1's data.
  - `it('saves at most ten custom presets')`.
- [ ] **Step 2: Run** `php artisan test --filter=Appearance` — FAIL.
- [ ] **Step 3: Implement.** Colours compile as `--c-x: R G B;`. Fonts quoted from the whitelist only. Unknown keys dropped on save and on compile. `/theme.css` reads only the live version (never the draft) — the preview in Task 4 compiles the draft inline. Layouts must render identically to today with no published version.
- [ ] **Step 4: Run** focused, full suite, `npm run build` — PASS; open the welcome page and a staff page and confirm they look unchanged (screenshot or describe in the report).
- [ ] **Step 5: Commit** `feat(appearance): versioned appearance store and cached theme stylesheet`

---

### Task 2: Appearance screen — identity, colours, fonts, presets, publish/restore, branding images

**Files:** Create `AppearanceController`, `AppearanceRequest`, `BrandingAssetController`, `resources/views/admin/appearance/edit.blade.php` (+ partials), `app/Support/Appearance/Contrast.php`, `tests/Feature/Appearance/AppearanceScreenTest.php`, `tests/Feature/Appearance/BrandingAssetTest.php`. Modify `routes/web.php` (admin group: `admin.appearance.edit` GET, `admin.appearance.update` PUT (save draft), `admin.appearance.publish` POST, `admin.appearance.restore` POST `{version}`, `admin.appearance.reset` POST, `admin.appearance.presets.store` POST, `admin.appearance.presets.destroy` DELETE `{name}`, `admin.appearance.assets.store` POST (multipart `kind` = logo_light|logo_dark|favicon|login_background|banner); public `GET /branding/{file}` name `branding.show`), `resources/views/layouts/admin-nav.blade.php` (super admin link "Appearance", icon `palette` or an existing icon), `Admin/SettingsController` + settings view (remove `college_name`; keep its tests passing by moving the assertion to Appearance), `App\Support\ImageReencoder` (a `storeBrandingPng(UploadedFile $file, string $kind): string` that applies the Global Constraints sizes; reuse existing decode caps), favicon `<link rel="icon">` in the three layouts when set, logo `<img>` in the layouts when set (fallback `<x-application-logo>`; `logo_dark` used on dark header backgrounds — pick by `header_bg` luminance < 0.5).

**Interfaces:**
- Consumes: Task 1 store/compiler/defaults.
- Produces: routes above; `Contrast::ratio(string $hexA, string $hexB): float`, `Contrast::warnings(array $colours): array` (list of `{pair, ratio}` under 4.5).

- [ ] **Step 1: Write the failing tests:**
  - `it('lets only the super admin open, save, publish, restore and reset')`: dept admin, faculty, student → 403 on each route; guest → redirect to login.
  - `it('saves a draft, then publishes and audits')`: PUT valid colours/fonts/identity/menu labels → draft saved, `/theme.css` unchanged; POST publish → new version, `appearance.published` audit, CSS changed; `college_name` updated via Appearance shows in the page `<title>`.
  - `it('rejects invalid input')`: colour `blue`, font `Arial`, footer link `javascript:alert(1)`, menu label of 31 chars, more than 8 links → validation errors.
  - `it('applies and saves presets')`: applying `Maroon` sets the draft's primary to `#8C1C3A`; saving "Our college" adds a preset and audits `appearance.preset_saved`; an 11th preset is refused.
  - `it('warns about poor contrast but still publishes')`: `primary_fg #FFFFFF` on `primary #FFFF00` → the edit page shows the warning with the ratio; publish succeeds.
  - `it('restores a previous look in one click')`.
  - Branding: `it('stores a logo re-encoded and serves it publicly with cache headers')` (PNG, ≤ 600 px, `Cache-Control` immutable, no auth); `it('crops the favicon to 64x64')`; `it('refuses svg and oversized files')`; `it('404s for traversal and non-branding paths')`: `/branding/..%2F.env`, `/branding/abc.png`, a real `certificates/...` file name → 404.
- [ ] **Step 2: Run** `php artisan test --filter=Appearance` — FAIL.
- [ ] **Step 3: Implement.** The edit page: sections Identity, Colours (colour input + hex text, synced with Alpine), Fonts, Presets, Login & landing, Announcement, Footer, Menu labels (the last four are fields only in this task's form; their rendering on pages is Task 3), contrast panel updating live (port `Contrast` to a tiny Alpine function), buttons Save draft / Preview (Task 4 link, hidden until then) / Publish (confirmation modal listing contrast warnings) / Reset to default, and a "Versions" list (date, publisher, Restore). Menu labels feed the navs in Task 3.
- [ ] **Step 4: Run** focused, full suite, `npm run build` — PASS.
- [ ] **Step 5: Commit** `feat(appearance): super admin appearance screen with presets, branding images and restore`

---

### Task 3: Login and landing page, announcement bar, footer, menu labels

**Files:** Create components `resources/views/components/{announcement-bar,site-footer,banner-slider}.blade.php`, `tests/Feature/Appearance/PublicBrandingTest.php`. Modify `resources/views/layouts/{guest,public,app}.blade.php`, `resources/views/welcome.blade.php`, `resources/views/layouts/{navigation,admin-nav}.blade.php`.

**Interfaces:**
- Consumes: `AppearanceStore::live()`; `branding.show` route.
- Produces: `App\Support\Appearance\Appearance::label(string $key): string` (menu label or its default) used by both navs.

- [ ] **Step 1: Write the failing tests:**
  - `it('shows the welcome heading, text and banners on the landing page')` (text escaped: a heading `<b>x</b>` renders as text); banners render as `<img src="/branding/...">` inside the slider with `aria-roledescription="carousel"`.
  - `it('uses the login background image or colour')` on the login page.
  - `it('shows the announcement only while enabled and before its end date')`: enabled + future `ends_at` → shown on landing, login and app pages; past date → hidden; disabled → hidden.
  - `it('renders the footer with contact, links and social links')` on landing and login; links have `rel="noopener"` and open in a new tab.
  - `it('renames menu labels')`: `my_courses` = "My programs" → student nav shows "My programs"; staff nav `courses` = "Programs"; blank → defaults.
- [ ] **Step 2: Run** — FAIL.
- [ ] **Step 3: Implement** (slider: Alpine, no new JS dependency; reduced motion disables auto-advance).
- [ ] **Step 4: Run** focused, full suite, `npm run build` — PASS.
- [ ] **Step 5: Commit** `feat(appearance): branded landing and login, announcement bar, footer and menu labels`

---

### Task 4: Live preview

**Files:** Create `AppearancePreviewController`, `resources/views/admin/appearance/preview.blade.php` and `resources/views/admin/appearance/preview/{dashboard,login,course}.blade.php`, `tests/Feature/Appearance/PreviewTest.php`. Modify `routes/web.php` (`admin.appearance.preview` GET `{screen}` where screen ∈ `dashboard|login|course`, super admin only), the edit page (a Preview tab with the three screens in iframes and a device toggle 1280 / 768 / 375 px).

**Interfaces:**
- Consumes: `AppearanceStore::draft()`, `ThemeCss::compile()`, the real layouts/components.
- Produces: preview pages that embed the draft CSS inline (`<style>` from `ThemeCss::compile($draft)`) instead of `/theme.css`, with sample data (no DB writes, no real student data): a student dashboard with two sample courses, the login page, and a course page with three lessons.

- [ ] **Step 1: Write the failing tests:** super admin GET each screen → 200, contains the draft's primary as an RGB triplet and the draft welcome heading (login), and does not contain any real student's name (seed one and assert absent); non-super-admin → 403; unknown screen → 404; previews send `X-Frame-Options: SAMEORIGIN`.
- [ ] **Step 2: Run** — FAIL.
- [ ] **Step 3: Implement.** The layouts accept an optional `$themeCssInline` that replaces the `/theme.css` link.
- [ ] **Step 4: Run** focused, full suite, `npm run build` — PASS.
- [ ] **Step 5: Commit** `feat(appearance): live preview of dashboard, login and course pages`

---

### Task 5: Branded emails

**Files:** Publish and edit `resources/views/vendor/mail/html/{header,footer,button,themes/default.css}.blade.php` (only the files changed), create `tests/Feature/Appearance/BrandedEmailTest.php`.

**Interfaces:** Consumes `AppearanceStore::live()`, `branding.show`. Produces nothing new.

- [ ] **Step 1: Write the failing test:** render `(new CertificateIssued($cert))->toMail($student)->render()` (and `AccountApproved`) after publishing a logo, primary `#8C1C3A` and footer text "St Joseph's College, Vizag" → HTML contains `url('/branding/...')` as an absolute URL in an `<img>`, the button background `#8C1C3A`, and the footer text; with nothing published it contains the college name and today's default primary.
- [ ] **Step 2: Run** — FAIL.
- [ ] **Step 3: Implement** (colours inline-styled from validated hex; header shows logo or college name).
- [ ] **Step 4: Run** focused and full suite — PASS.
- [ ] **Step 5: Commit** `feat(mail): branded email header, button and footer`

---

### Task 6: Mobile polish and Phase 5B notes

**Files:** Create `tests/Feature/MobileLayoutTest.php`. Modify every view with a `<table>` not already inside `.table-wrap` (today: admin approvals, audit, certificates, courses, dashboard, departments, learners course + index, quiz results, staff, students import (2) + index — verify each), `resources/views/layouts/public.blade.php` (a mobile menu toggle: today its nav is `hidden md:flex` with no small-screen menu), the certificate designer view (a `lg:hidden` notice "The certificate designer needs a larger screen (at least 1024 px wide)." and the canvas `hidden lg:block`), the student lesson player and quiz pages (no horizontal overflow at 375 px: long titles wrap, buttons full width on small screens), `docs/superpowers/phase1-followups.md` ("Phase 5B decisions").

- [ ] **Step 1: Write the failing tests:**
  - `it('wraps every table in a scrolling card')`: scan `resources/views/**/*.blade.php`; every `<table` is preceded (within the same file) by an element with class `table-wrap` or `overflow-x-auto` that encloses it — a simple check: for each file, the count of `<table` ≤ the count of `table-wrap|overflow-x-auto` wrappers.
  - `it('gives the public pages a mobile menu')`: GET `/` contains a button with `aria-controls` for the mobile nav and `aria-expanded`.
  - `it('shows the designer notice on small screens')`: designer page contains the notice text in an `lg:hidden` element.
- [ ] **Step 2: Run** — FAIL.
- [ ] **Step 3: Implement**, then check at 375 px and 768 px in a browser (Chrome device toolbar) the pages: landing, login, student dashboard, catalogue, course page, lesson player, quiz attempt, My certificates, admin dashboard, learners page, certificates list. Record what was fixed per page in the report. Docs "Phase 5B decisions": draft/publish/versions model, `/theme.css?v=` caching, branding images served by route (no storage:link), fonts from bunny.net from a fixed list, contrast warns only, preview uses sample data, menu label keys, designer desktop-only.
- [ ] **Step 4: Run** focused, full suite, `npm run build` — PASS.
- [ ] **Step 5: Commit** `feat(ui): mobile polish across student and staff screens; phase 5B notes`

---

### Task 7: Phase 5A follow-ups

**Files:** Modify `app/Http/Requests/Admin/LessonRequest.php` + `app/Http/Controllers/Admin/LessonController.php`, `app/Services/Video/VideoMetadata.php` + `YouTubeVideoMetadata.php` + `app/Console/Commands/RecheckVideos.php`, `Admin/SettingsController.php` + `resources/views/admin/settings/edit.blade.php` + `routes/web.php`, `docs/superpowers/phase1-followups.md`. Tests in the existing `tests/Feature/Notifications/RecheckVideosTest.php`, `tests/Feature/Courses/*Lesson*Test.php` (or a new `tests/Feature/Courses/FlaggedLessonSaveTest.php`) and `tests/Feature/Admin/SettingsAndAuditTest.php`.

**Interfaces:** Produces `VideoMetadata::status(string $videoId): VideoInfo` (oEmbed only, no Data API duration call; throws like `lookup`), route `admin.settings.retry-failed-emails` (POST, super admin).

- [ ] **Step 1: Write the failing tests:**
  - `it('saves other edits on a flagged lesson when YouTube cannot confirm the video')`: lesson `unavailable`, URL unchanged, title changed, stub throws `VideoUnavailableException` (and, separately, a plain `VideoLookupException`) → saved with the new title, `video_status` still `unavailable`, a `warning` flash "The video is still unavailable on YouTube." (definite) or "Couldn't reach YouTube to re-check the video; it stays flagged." (unreachable). A **changed** URL that fails still blocks with the existing validation message.
  - `it('re-checks status without the duration call')`: with `YOUTUBE_API_KEY` set and `Http::fake`, `lms:recheck-videos` makes only oEmbed requests (assert no `googleapis.com` request).
  - `it('shows failed emails and retries them')`: insert two `failed_jobs` rows → the settings Email card shows "2 emails failed"; POST `admin.settings.retry-failed-emails` as super admin → `failed_jobs` empty and two jobs queued (or `Artisan::call('queue:retry', ['id' => ['all']])` asserted), audit `mail.retried`; dept admin 403; zero failed → no retry button.
- [ ] **Step 2: Run** — FAIL.
- [ ] **Step 3: Implement.** Docs: correct the retry wording to "waits 1, 5, 15 and 15 minutes between its five tries"; note the failed-email card.
- [ ] **Step 4: Run** focused, full suite, `npm run build` — PASS.
- [ ] **Step 5: Commit** `fix(phase5a): flagged lessons save other edits, status-only re-check, failed-email retry`
