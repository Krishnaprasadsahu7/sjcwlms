# Phase 7: Hardening Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Finish the hardening the design's "Hardening and launch" phase listed and Phase 6 left owed: a permission matrix over every route, a Content-Security-Policy, re-encoded department logos, an optional slim font set for release zips, and a measured load check of video heartbeats and certificate issue.

**Architecture:** No new features. Tests pin who may reach every named route; inline `on*=` handlers move to delegated `data-*` handlers so a nonce-based CSP can be enforced from the existing `SecurityHeaders` middleware; department logos go through `ImageReencoder` like every other upload; `lms:package --slim-fonts` drops mPDF fonts the certificates never use, and the renderer falls back instead of crashing when a font file is missing; a load fixture command plus a `curl_multi` runner measure heartbeat and quiz-submit cost.

**Tech Stack:** Laravel 12, PHP 8.3, Pest, Blade + Alpine 3 (standard build), Vite, mPDF 8, MySQL 8 (dev 127.0.0.1:3307).

**Spec:** `docs/2026-11-20-college-lms-design.md` (sections 2, 3, 15, 17), `docs/deploy.md`, Phase 6 decisions in `docs/superpowers/phase1-followups.md`.

## Global Constraints

- Must still run on shared hosting: no queue worker, Redis, Node or headless Chrome at runtime.
- Tests use `college_lms_test` (or a per-worktree `college_lms_test_<x>`); never migrate:fresh or seed the dev DB `college_lms`.
- No real email or HTTP in tests (`Http::fake`, `Mail::fake`/log mailer). YouTube calls stay faked.
- Never print or commit secrets (`.env`).
- Anti-goal (spec §2): a department admin can never see or change another department's courses, results or certificates. A 404 or 403 are both acceptable refusals; leaking data or changing it is not.
- Rules flag, they don't break: CSP must not break YouTube playback/fullscreen, the Appearance preview, the certificate designer preview, fonts.bunny.net fonts or `/media` images.
- Every commit ends with `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`.
- Run `vendor/bin/pint --test` on touched PHP files and `npm run build` before each task's commit.

## Review Focus

1. A dept admin or faculty member edits an ID in a URL (course, lesson, question, quiz attempt, student, certificate, template, asset, enrolment, grade bands) to one from another department → refused, nothing changed (Task 1).
2. A route added later with no permission row → the matrix's coverage test fails and names it (Task 2).
3. With CSP enforced, the YouTube player, fullscreen, the Appearance preview iframes, the designer's PDF preview tab and the confirm dialogs keep working → browser pass (Task 8), plus header tests (Task 4).
4. A student name in a script whose font is not in a slim release (e.g. Tamil) → the certificate is still issued (missing glyphs at worst), never a 500 (Task 6).
5. The load fixture pointed at the dev DB or a production app → refuses before writing anything (Task 7).

---

### Task 1: Permission matrix: staff area

**Files:**
- Create: `tests/Feature/Access/Matrix/MatrixWorld.php` (builds one shared world)
- Create: `tests/Feature/Access/Matrix/StaffRoutesTest.php`
- Modify (only if a test exposes a leak): the controller/policy for that route

**Interfaces:**
- Produces: `MatrixWorld::build(): MatrixWorld` with public properties:
  - users: `superAdmin`, `deptAdminA`, `deptAdminB`, `facultyA` (assigned to `courseA`), `facultyAUnassigned`, `facultyB`, `studentA` (enrolled in `courseA`, has a passed attempt and an issued certificate), `studentB` (department B, not enrolled in `courseA`), `pendingStudent`;
  - department A: `deptA`, `courseA` (published, with a video `lessonA`, a `questionA`, quiz), `attemptA`, `enrollmentA`, `certificateA`, `templateA`, `assetA`;
  - department B: `deptB`, `courseB`, and the same set of B objects.
  - A helper `MatrixWorld::as(string $actor): static` calls `actingAs` on the test case.
- Task 2 reuses `MatrixWorld`.

- [ ] **Step 1: Write the world builder and the staff matrix test**

Use factories that exist in `database/factories` and the services the app uses (for example `CertificateIssuer::issueIfEligible`) to make real rows, with `Storage::fake('local')` and `Storage::fake('public')`. One Pest dataset row per (route, actor, expected): expected is `allow` (2xx or 3xx redirect that isn't to /login) or `deny` (403 or 404). Mutating routes (POST/PUT/DELETE) in `deny` rows must also assert the target row is unchanged (`refresh()` then compare the relevant column).

Rows to cover, at minimum, for each `admin.*` named route with a model parameter: act on the department B object as `deptAdminA`, `facultyA` and `facultyAUnassigned` → `deny`; as `deptAdminB` and `superAdmin` → `allow`. Faculty rules: `facultyA` → `allow` for reads on `courseA` (edit, learners, quiz results, quiz-attempt show, certificate show and download), `deny` for staff management, departments, approvals, settings, appearance, audit, revoke, reissue, enrolment reset, grade bands and course publish/archive. `facultyAUnassigned` → `deny` on `courseA` itself. Super-admin-only routes (departments create/activate/deactivate, approvals, settings, appearance.*, students import) → `deny` for every dept admin and faculty member. Students and guests → 403 for every `admin.*` route (guests: redirect to `/login`).

Where the existing policy deliberately differs from the rows above (read `app/Policies/*` and the `phase1-followups.md` decisions first), follow the code and put a one-line comment on the row naming the decision. Do not change a rule to make a row pass unless it is a leak under the anti-goal.

- [ ] **Step 2: Run it**

Run: `php artisan test tests/Feature/Access/Matrix/StaffRoutesTest.php`
Expected: all rows pass, or failures that are real leaks.

- [ ] **Step 3: Fix any leak**

For each failing `deny` row that is a real leak: add the missing `Gate::authorize`/policy check or department scope in that controller, with a test row already covering it. List each fix in the task report.

- [ ] **Step 4: Full suite, commit**

Run: `php artisan test` → all pass.
Commit: `test(access): permission matrix for the staff area` (plus `fix(access): …` commits per leak fixed).

### Task 2: Permission matrix: student, shared and public routes, plus route coverage

**Files:**
- Create: `tests/Feature/Access/Matrix/StudentRoutesTest.php`
- Create: `tests/Feature/Access/Matrix/RouteCoverageTest.php`
- Create: `tests/Feature/Access/Matrix/covered-routes.php` (returns `array<string routeName, string where>`: every named route and the test file that covers it, or `'exempt: <reason>'`)

**Interfaces:**
- Consumes: `MatrixWorld::build()` from Task 1.

- [ ] **Step 1: Write the student and shared rows**

Rows: `studentB` on `studentA`'s quiz attempt (show, save, submit, result) → `deny`; `studentB` on `studentA`'s certificate download → `deny`; `studentB` lesson show/progress/read on `courseA` without enrolment → `deny`, and `progress` must not create a progress row; `studentA` on a draft or archived course's lesson → `deny`; `lessons.notes`: enrolled student and assigned faculty `allow`, `studentB` and `facultyB` `deny`; `certificates.download` (staff) for `facultyB`/`deptAdminB` on `certificateA` → `deny`; staff on any `student.*` route → 403; `pendingStudent` cannot log in (already covered: reference it in `covered-routes.php`). Public: `verify.show` with a valid number shows the certificate without the student's email or phone (assert the email string is absent); `/media/*` and `/branding/*` serve with no session cookie (`assertCookieMissing(config('session.cookie'))`).

- [ ] **Step 2: Write the coverage test**

`it('has a permission row or an exemption for every named route')`: iterate `Route::getRoutes()->getRoutesByName()`, skip names starting with `livewire.`, `sanctum.`, `ignition.`, `storage.` (framework routes), and assert each name is a key in `covered-routes.php`. The failure message lists the missing names. Exempt with a reason: auth routes (login, register, password reset, verification), `home`, `theme.css`, `profile.*`.

- [ ] **Step 3: Run, fix any leak (as Task 1 Step 3), full suite, commit**

Run: `php artisan test tests/Feature/Access` then `php artisan test`.
Commit: `test(access): student and public permission matrix; every route covered`.

### Task 3: Remove inline event handlers

**Files:**
- Create: `resources/js/data-actions.js` (imported from `resources/js/app.js`)
- Modify: the 15 views with ` onsubmit=`/` onchange=` (find them with `grep -rnE " on[a-z]+=" resources/views`)
- Create: `tests/Feature/Production/NoInlineHandlersTest.php`

**Interfaces:**
- Produces three attributes, handled by delegated listeners on `document`:
  - `<form data-confirm="Message">`: on `submit`, `if (!window.confirm(message)) event.preventDefault()`.
  - `<select data-autosubmit>`: on `change`, `select.form.requestSubmit()`.
  - `<select data-navigate>`: on `change`, `window.location.assign(select.value)` only when the value is a same-origin URL (`new URL(value, location.href).origin === location.origin`).

- [ ] **Step 1: Write the guard test**

`it('has no inline on* handlers or javascript: links in any Blade view')`: scan `resources/views/**/*.blade.php` for `/\son[a-z]+\s*=\s*["\']/i` and `javascript:`; fail listing file:line. Exempt nothing.

- [ ] **Step 2: Run it** → FAIL listing the 15 handlers.

- [ ] **Step 3: Add `data-actions.js` and convert every view**

Keep each confirm message's exact wording; messages built with `Js::from()` become `data-confirm="{{ $message }}"` (Blade escaping, no JS escaping needed).

- [ ] **Step 4: Run the guard test and the suite; `npm run build`** → PASS.

- [ ] **Step 5: Commit** `refactor(ui): delegated data-confirm/autosubmit/navigate instead of inline handlers`.

### Task 4: Content-Security-Policy

**Files:**
- Create: `app/Support/ContentSecurityPolicy.php`
- Modify: `app/Http/Middleware/SecurityHeaders.php`, `config/lms.php`, `.env.example`, `.env.production.example`
- Modify: `resources/views/admin/appearance/preview/guard.blade.php` (nonce on its `<script>`), any other inline `<script>` (`grep -rn "<script" resources/views`)
- Test: `tests/Feature/Production/ContentSecurityPolicyTest.php`

**Interfaces:**
- Consumes: Task 3 (no inline handlers left).
- Produces: `config('lms.csp')` = `env('CSP_MODE', 'enforce')`, one of `enforce` | `report` | `off`. `ContentSecurityPolicy::nonce(): string` (one per request, 128-bit random, base64; also passed to `Vite::useCspNonce()`). `ContentSecurityPolicy::header(string $nonce): string`.

Policy (exact directives; add `http://localhost:5173 ws://localhost:5173` style origins from `public/hot` to `script-src`, `style-src` and `connect-src` only when `Vite::isRunningHot()`):

```
default-src 'self';
script-src 'self' 'nonce-{nonce}' 'unsafe-eval' https://www.youtube.com https://s.ytimg.com;
style-src 'self' 'unsafe-inline' https://fonts.bunny.net;
font-src 'self' data: https://fonts.bunny.net;
img-src 'self' data: blob: https://i.ytimg.com;
frame-src 'self' blob: https://www.youtube.com https://www.youtube-nocookie.com;
connect-src 'self';
media-src 'self';
object-src 'none';
base-uri 'self';
form-action 'self';
frame-ancestors 'self'
```

`'unsafe-eval'` is needed by Alpine's standard build (expressions in `x-data`/`x-on`); `'unsafe-inline'` in `style-src` covers the `style=""` attributes and the theme `<style>`. Header name: `Content-Security-Policy` for `enforce`, `Content-Security-Policy-Report-Only` for `report`, none for `off`. As with the other headers, never replace one the response already set. Not sent on `BinaryFileResponse`/`StreamedResponse` downloads (PDFs, Excel), nor on `/theme.css`, `/media/*`, `/branding/*` (non-HTML responses: send only when the response `Content-Type` starts with `text/html`).

- [ ] **Step 1: Write the tests**

- `it('sends an enforcing CSP with a fresh nonce on HTML pages')`: GET `/login`; header present; contains `'nonce-` and every directive above; the nonce in the header equals the `nonce="…"` on the Vite `<script>` tags in the body; two requests get different nonces.
- `it('sends Report-Only when CSP_MODE=report and nothing when off')`.
- `it('does not send CSP on PDF downloads, theme.css and media')`.
- `it('puts the nonce on every inline script')`: render the appearance preview (super admin) and assert every `<script` without `src=` carries `nonce="{nonce}"`.
- `it('keeps the policy when the response set its own')`: the appearance preview's own `X-Frame-Options` still wins (existing behaviour).

- [ ] **Step 2: Run** → FAIL.

- [ ] **Step 3: Implement** in `SecurityHeaders` (generate the nonce before `$next($request)` and call `Vite::useCspNonce($nonce)` so the Vite tags get it; share `cspNonce` with views via `View::share` for inline scripts).

- [ ] **Step 4: Run the tests, full suite, `npm run build`** → PASS.

- [ ] **Step 5: Commit** `feat(prod): nonce-based Content-Security-Policy (CSP_MODE enforce|report|off)`.

### Task 5: Re-encode department logos

**Files:**
- Modify: `app/Support/ImageReencoder.php` (new `storePublicLogo`)
- Modify: `app/Http/Controllers/Admin/DepartmentController.php:33-60`
- Modify: `app/Http/Controllers/PublicMediaController.php:19` (`PATH_PATTERN`)
- Create: `app/Console/Commands/ReencodeDepartmentLogos.php` (`lms:reencode-logos {--dry-run}`)
- Test: `tests/Feature/Admin/DepartmentLogoTest.php`, extend `tests/Feature/Production/PublicMediaTest.php`

**Interfaces:**
- Produces: `ImageReencoder::storePublicLogo(string $bytes, string $errorKey = 'logo'): string` → stores `departments/<uuid>.png` on the public disk; longest side `ImageReencoder::DEPARTMENT_LOGO_MAX_SIDE = 600`; keeps alpha only when a pixel is see-through (reuse `fit`, `hasTransparency`, `encodePng`).
- `PATH_PATTERN` additionally accepts `departments/<lowercase uuid>.png`; the old `departments/<40 alnum>.(png|jpe?g|webp)` form stays for logos not yet converted.

- [ ] **Step 1: Write the tests**

- Upload a 2000×1000 PNG with an EXIF/comment chunk → stored path matches `departments/<uuid>.png`, image is 600×300, no `tEXt`/`eXIf` chunk in the bytes, old logo file deleted on replace (existing behaviour kept).
- Upload a non-image renamed `.png` → validation error on `logo`, nothing stored.
- `lms:reencode-logos`: two departments with legacy logos (one JPG, one PNG) and one whose file is missing → the two are converted (new path, old file deleted, audit `department.logo_reencoded`), the missing one is reported "file missing, skipped" and its `logo_path` is unchanged; a second run converts nothing ("0 converted"); `--dry-run` lists and changes nothing; an unreadable file is reported and left as it was.
- `/media/departments/<uuid>.png` serves; `/media/departments/<UUID uppercase>.png` is 404.

- [ ] **Step 2: Run** → FAIL. **Step 3: Implement.** **Step 4: Run, full suite** → PASS.

- [ ] **Step 5: Commit** `feat(media): re-encode department logos on upload; lms:reencode-logos for existing ones`.

### Task 6: Slim fonts for release zips, safe font fallback

**Files:**
- Modify: `app/Support/Release/ReleaseManifest.php`, `app/Console/Commands/PackageRelease.php` (`--slim-fonts`)
- Modify: `app/Services/Certificates/CertificateLanguageToFont.php`
- Create: `config/certificates.php` key `slim_font_files`
- Test: `tests/Feature/Production/SlimFontsTest.php`, extend `tests/Feature/Certificates/RendererTest.php`

**Interfaces:**
- `config('certificates.slim_font_files')`: list of file names under `vendor/mpdf/mpdf/ttfonts/` that the slim zip keeps: every file mPDF's default `fontdata` lists for the keys in `config('certificates.fonts')` (`dejavusans`, `dejavuserif`, `freesans`, all styles), plus the files mPDF itself loads for its defaults (find them by rendering with only this set, see Step 1). Write the list out literally in the config.
- `ReleaseManifest::includes(string $path, bool $slimFonts = false)`: when slim, `vendor/mpdf/mpdf/ttfonts/<file>` is included only if `<file>` is in the list.
- `CertificateLanguageToFont::getLanguageOptions()`: when the font mPDF would choose has no file on disk in any configured `fontDir`, return `[false, config('certificates.fonts.sans')]` instead.

- [ ] **Step 1: Write the tests**

- Renderer: with `fontDir` limited to a temp folder holding only `slim_font_files` (+ `resources/fonts`), render the sample certificate with a Latin name, a Devanagari name (`आशा वर्मा`) and a Tamil name (`அனிதா`): each returns PDF bytes starting with `%PDF` and no exception.
- Manifest: slim on → a DejaVuSans file included, `Sun-ExtA.ttf` excluded; slim off → both included.
- `lms:package --skip-build --slim-fonts --output=<temp>` (as the existing package test does) → zip has no `Sun-ExtA.ttf`; the command prints the size saved and a one-line warning: "Slim fonts: certificates show Latin and Devanagari text only; other scripts print as blank boxes."

- [ ] **Step 2: Run** → FAIL. **Step 3: Implement.** **Step 4: Run, full suite** → PASS.

- [ ] **Step 5: Commit** `feat(release): lms:package --slim-fonts; certificate font fallback when a font file is missing`.

### Task 7: Load check of heartbeats and certificate issue

**Files:**
- Create: `app/Console/Commands/LoadFixture.php` (`lms:load-fixture {action : create|remove} {--students=200}`)
- Create: `tools/loadtest/run.php` (standalone CLI, no Laravel boot)
- Create: `tests/Feature/Production/QueryBudgetTest.php`, `tests/Feature/Production/LoadFixtureTest.php`
- Modify: `docs/deploy.md` (new short section "Capacity", numbers from Step 5), `app/Support/Release/ReleaseManifest.php` (exclude `tools/`)

**Interfaces:**
- `lms:load-fixture create` refuses (exit 1, message, nothing written) when `app()->isProduction()` or when the DB name doesn't end in `_load`. Creates department `LOADTEST`, a published course `loadtest-course` with one video lesson (a made-up 11-character video ID with its length set directly, so YouTube is never called) and a 5-question quiz with pass mark 60, and N active students `load-student-<n>@example.test` with password `LoadTest-Pass-1`, all enrolled, each with an open lesson progress row. Writes `storage/app/loadtest.json` with the base data the runner needs (emails, password, lesson id, course slug). `remove` deletes exactly those rows (and the certificates/attempts/files they produced) and the JSON file.
- `tools/loadtest/run.php --base=http://127.0.0.1:8160 --fixture=storage/app/loadtest.json --scenario=heartbeat|submit --concurrency=20 --minutes=2`: logs each student in (GET /login for the CSRF token + cookie jar, POST /login), then with `curl_multi`:
  - `heartbeat`: each student POSTs `/student/lessons/{id}/progress` with a plausible 15 s interval every 15 s (respecting the 30/min limit);
  - `submit`: each student starts the quiz, saves correct answers (read from the fixture JSON) and submits at the same moment → certificate issue.
  Prints count, errors by status, p50/p95/max ms. Never sends to a host other than `--base`.

- [ ] **Step 1: Write the budget and fixture tests**

- `it('saves a heartbeat in at most 12 queries')` (`DB::enableQueryLog`; tune the number to the measured value + 2, record it in the test name).
- `it('submits a passing quiz and issues the certificate in under 2 s and 64 MB extra memory')` on the test DB (measure with `hrtime` and `memory_get_peak_usage`; mark the test `->group('slow')` if it is over 1 s).
- `it('refuses to create the fixture outside a *_load database or in production')`.
- `it('removes exactly what it created')`: create with `--students=3` on the test DB (allow `_test` names in the test via config `lms.load_fixture_allow` set only in the test), then remove → counts back to before.

- [ ] **Step 2: Run** → FAIL. **Step 3: Implement.** **Step 4: Run, full suite** → PASS.

- [ ] **Step 5: Measure locally and write the Capacity section**

On a scratch DB `college_lms_load` (create, migrate, fixture create --students=200, serve on port 8160 with `DB_DATABASE=college_lms_load MAIL_MAILER=log`), run both scenarios at concurrency 10 and 40. `php artisan serve` is single-process on Windows, so report the numbers as per-request cost, not throughput. In `docs/deploy.md` "Capacity": the measured p50/p95 per request, what that means for N students watching at once (one heartbeat per student per 15 s), the memory a certificate issue needs, and how to re-run the runner on a staging copy of the real host before the pilot (never against live data). Then fixture remove, drop `college_lms_load`, delete `storage/app/loadtest.json`.

- [ ] **Step 6: Commit** `feat(prod): load fixture, load runner and query budgets; capacity notes`.

### Task 8: Docs, decisions and browser pass with CSP on

**Files:**
- Modify: `docs/deploy.md` (CSP_MODE, `lms:reencode-logos` after the first update, `--slim-fonts`), `docs/superpowers/phase1-followups.md` ("Phase 7 decisions"), `.env.production.example` already done in Task 4.

- [ ] **Step 1: Docs**

`deploy.md`: `CSP_MODE` (default `enforce`; set `report` for a day if a page misbehaves, then tell the developer); run `php artisan lms:reencode-logos` once after updating to this release; `lms:package --slim-fonts` only when every student name is in Latin or Devanagari script. Phase 7 decisions: CSP keeps `'unsafe-eval'` (Alpine standard build) and `'unsafe-inline'` styles, with the reason; logos max 600 px PNG; slim fonts opt-in; load numbers are per-request on Windows `artisan serve`, re-measure on the host.

- [ ] **Step 2: Browser pass (read-only on code)** on a scratch DB with `CSP_MODE=enforce`: the login, student dashboard, catalogue, lesson player (play + Fullscreen button), quiz attempt (autosave + submit), certificates list + download, admin dashboard, courses with cover, departments with logo, lesson edit (YouTube duration fetch), question form, certificate designer (preview opens the PDF tab), Appearance edit + Preview iframes, approvals reject confirm dialog, grade-band department switch, error pages. Pass = no `Content Security Policy` / `Refused to` messages in the console and the action works. Any violation goes back to Task 4 as a fix (adjust the directive, or the code that needs it), then re-check that screen.

- [ ] **Step 3: Commit** `docs(deploy): CSP mode, logo re-encode, slim fonts, capacity`.
