# Phase 4: Certificates Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:**
- Each department designs its own certificates: background, logos, signatures, wording and fields.
- A student who has finished all lessons and passed the quiz gets a PDF certificate straight away, printed with their name, the course and their score.
- Anyone can verify a certificate at `/verify`.
- Department admins can revoke, reissue or reset.

**Architecture:** This uses the same Laravel monolith (Blade + Alpine). The work splits into these parts:

- **Templates:** a versioned JSON list of elements, positioned in mm, with immutable asset files.
- **Renderer:** one server renderer, `CertificateRenderer`, draws a template version and a data array into a PDF with mPDF. The designer preview, issuing and reissuing all use it.
- **Issuing:** `CertificateIssuer` issues from the pass record inside the same request, with no background worker. It numbers certificates with a locked per-department, per-year sequence. It snapshots the data, renders the PDF and stores it privately.
- **HTML preview:** a scaled, absolutely positioned HTML version of a template (`x-certificate-canvas`) serves as both the designer canvas and the public verification thumbnail. The PDF is still the source of truth.

**Tech Stack:** PHP 8.3, Laravel 12, MySQL 8, `mpdf/mpdf` ^8.3, `chillerlan/php-qrcode` ^5.0, GD, Blade + Alpine + Tailwind, Pest.

**Spec:** `C:\Users\EASEE\Desktop\college-lms\docs\2026-11-20-college-lms-design.md`, section 9 (Certificates), plus section 3 (who can design, revoke and reissue), section 8 (grade bands), sections 12, 13 and 15.

**UI design spec (binding for Tasks 4, 6, 7):** `docs/superpowers/plans/2026-11-22-phase4-certificates-ui.md`.

**Branch:** `feat/phase4-certificates` (already created from `main`).

**Local environment:**
- **PHP:** `C:\Users\EASEE\AppData\Local\Microsoft\WinGet\Packages\PHP.PHP.8.3_Microsoft.Winget.Source_8wekyb3d8bbwe\php.exe`. Composer is `composer.bat` in the same folder (run it from PowerShell).
- **MySQL:** `127.0.0.1:3307`, never 3306.
- **Tests:** `php artisan test`.
- **Assets:** `npm run build` after any Blade or JS change.
- **Dev database:** never `migrate:fresh`. Use `migrate --force` and `db:seed --force`.

## Global Constraints

- **Rendering:** PDFs are rendered on the server with **mPDF** only. No headless browser, no TCPDF, no queue worker. Issuing and previews happen inside the request.
- **Page:** `A4` (297 × 210 mm) or `Letter` (279.4 × 215.9 mm), landscape or portrait. Element positions and sizes are in **mm** from the top-left corner. Rotation is `0` or `90` only.
- **Element JSON** (each element in `certificate_template_versions.elements`):
  `{ "id": string, "type": "text"|"field"|"sentence"|"image"|"signature"|"qr", "x": num, "y": num, "w": num, "h": num, "rotation": 0|90, "style": { "font": "sans"|"serif"|"script"|"devanagari", "size": 6–96 (pt), "color": "#RRGGBB", "bold": bool, "italic": bool, "align": "left"|"center"|"right" }, "text"?: string, "field"?: FieldKey, "asset_id"?: int, "name"?: string, "title"?: string }`
  - `text`: static `text`.
  - `field`: one `field`.
  - `sentence`: `text` with `{placeholders}`.
  - `image`: `asset_id`.
  - `signature`: `asset_id`, `name` and `title`.
  - `qr`: the verification URL.
  - At most 60 elements per version.
- **FieldKey** (also used as `{placeholder}` names): exactly these: `student_name`, `roll_number`, `student_department`, `course_title`, `course_department`, `score_marks`, `score_percent`, `grade`, `issue_date`, `completion_date`, `certificate_number`, `course_duration`.
- **Field values:**
  - `score_marks`: "18/20"
  - `score_percent`: "90%"
  - dates: "21 November 2026" (`j F Y`)
  - `course_duration`: the sum of lesson video lengths, as "2 h 15 min" (or "45 min")
  - `grade`: the department's grade band label, or "" when there are no bands
  - unknown placeholders render as-is
- **Fonts:**
  - **sans:** DejaVu Sans, bundled with mPDF.
  - **serif:** DejaVu Serif, bundled.
  - **script:** Great Vibes (OFL TTF), committed in `resources/fonts`.
  - **devanagari:** FreeSans (GNU FreeFont), bundled with mPDF, with `useOTL` shaping. (Task 2 decision: mPDF 8.3 cannot parse the GSUB lookups of Noto Sans Devanagari v2.x. The Noto Regular copy stays in `public/fonts` for the browser canvas preview.)
  - mPDF `autoScriptToLang` and `autoLangToFont` are on, so Hindi text in any element still renders. Font uploads are out of scope.
- **Long text:** shrinks to fit its box (mPDF fixed-position `overflow: auto`), then wraps.
- **Assets:**
  - PNG or JPG, at most 5 MB, re-encoded through GD to PNG, stored on the **private** (`local`) disk under `certificate-assets/{department_id}/{uuid}.png`.
  - Rows in `template_assets` are **immutable**: never updated or deleted. Replacing an asset means uploading a new one.
  - Types: `background`, `logo`, `signature` and `image`.
  - The department logo can be added to a template. It is **copied into a new template asset** (re-encoded) when added, so later logo changes don't affect templates. No SVG.
- **Templates:**
  - Each department has templates (name, archived flag) with versions.
  - **Saving creates a new version** (`version = max + 1`), and old versions are never changed.
  - A course uses `courses.template_id ?? departments.default_template_id`. Issuing always uses that template's **latest version**.
  - Archived templates can't be chosen for new courses or as the department default, but they still render existing certificates.
- **Grade bands:** `grade_bands` per department (`min_percent` 0–100 unique per department, `label` up to 20 characters). The grade is the label of the highest band where `min_percent <= percent`.
- **Issuing rules:**
  - **When:** the enrollment has `completed_lessons_at` and `passed_at`, and **no non-revoked certificate** exists for that user and course.
  - **Score of record:** `enrollment->firstPassingAttempt()` among attempts after `attempts_reset_at` (marks, %, `submitted_at` = completion date).
  - **Trigger:** right after a pass is recorded (`QuizAttempts::recordPass`, after commit). A **self-heal** also calls `issueIfEligible` on the student course page, My certificates, and the staff learners and certificates pages.
  - **No template:** nothing is issued. Staff see "No certificate template set" and the student sees "Certificate pending". Self-heal issues it once a template exists.
  - **Render failure:** logged, nothing is stored, and the quiz result is unaffected. Self-heal retries.
- **Numbering:**
  - The certificate number is `{DEPTCODE}-{YYYY}-{NNNNNN}`, for example `PHAR-2026-000123`. The sequence is per department per year, in `certificate_sequences`, incremented under a row lock (`lockForUpdate`, inserting when missing).
  - `verify_code` is 12 random characters from `[A-Za-z0-9]`, unique. The QR code and verify link use `url('/verify/'.$code)`.
  - **One non-revoked certificate per user per course.** This is enforced in code under a lock on the enrollment row.
- **Snapshot (immutability):**
  - On issue, store `data_snapshot` (every FieldKey value plus `student_email` for staff use), `template_version_id`, `quiz_attempt_id`, and the rendered PDF on the private disk (`certificates/{year}/{uuid}.pdf`).
  - Downloads always serve the stored PDF. Later changes to names, titles, templates or assets never change an issued certificate.
- **Revoke:**
  - Super admin, or the dept admin of the course's department. A reason is required (5–500 characters). Sets `revoked_at` and `revoke_reason`. It's final.
  - Audit `certificate.revoked`.
- **Reissue:**
  - Same permission. Revokes the old certificate (reason "Reissued") and issues a new one with a new number and code.
  - **Kept:** the original passing attempt's score and the original completion date.
  - **Refreshed:** the student name and roll number, the student department, the course title and department, the template (latest version), the issue date and the duration.
  - Sets `old.replaced_by_id = new.id`. Audit `certificate.reissued`.
- **Reset enrolment:**
  - Same permission. Allowed only when the enrollment has **no non-revoked certificate**.
  - Steps:
    1. Submit any open attempt.
    2. Delete the lesson progress.
    3. Set `completed_lessons_at`, `passed_at` = null and `attempts_reset_at` = now.
  - Afterwards, attempts started before `attempts_reset_at` are ignored by availability (attempts used, cooldown, open attempt), by `firstPassingAttempt()`, `passingAttempt` and the learners quiz status. Past attempts are kept.
  - Audit `enrollment.reset`.
- **Public verification:**
  - `/verify` (search by certificate number) and `/verify/{code}`. No login. Throttled at **30 requests per minute per IP** (`verify` limiter).
  - Shows only: valid / revoked (with date) / not found, the student name, course, department, score (marks and %), issue date, certificate number, and a scaled HTML thumbnail of the certificate (template version and snapshot data).
  - It shows nothing else about the student: no email, roll number or other courses.
- **Permissions:**
  - **Design templates and grade bands:** super admin (any department) or the dept admin of their own department. Faculty can't.
  - **View certificates:** super admin, a dept admin (own department), or faculty (assigned courses).
  - **Revoke, reissue, reset:** super admin or a dept admin of the course's department.
  - **Students:** download only their own certificates.
  - **Asset files:** served only to staff who can design for that department.
  - Every check is server-side.
- **Audit actions:** `template.version_saved`, `template.created`, `template.archived`, `template.default_set`, `grade_bands.updated`, `certificate.issued`, `certificate.revoked`, `certificate.reissued`, `enrollment.reset`.
- **Phase 3 decisions this phase settles:**
  - The certificate prints the first passing attempt *as of issue time*. A later re-grade never changes an issued certificate (its snapshot is frozen).
  - The quiz unlock and pass record respect `attempts_reset_at`.

## Review Focus

1. **Hindi names and long names:** `आशा वर्मा`, or a 70-character name, must render as shaped Devanagari, shrinking to fit or wrapping, never cut off or shown as boxes. Tested in Task 2 (by checking that the PDF embeds the Devanagari font and the text). A manual visual check is listed at the end.
2. **Two passes at once or a double submit:** these must never create two certificates or two identical numbers. Year rollover starts at 000001. Tested in Task 5.
3. **Issued certificates staying unchanged** after a name change, course rename, new template version or new logo. The download stays byte-identical, while reissue picks up the new name. Tested in Tasks 5 and 7.
4. **The public verify page leaking personal data** (email, roll number, other courses) or allowing enumeration by guessing sequential numbers. Lookup by number shows the same restricted card, and lookups are rate-limited. Tested in Task 6.
5. **Access across departments:** other departments' templates, assets, certificate PDFs, revoke, reissue and reset → 403 or 404. A student downloading another student's certificate → 404. Tested in Tasks 3, 6 and 7.

---

## File Structure

```
app/Models/{CertificateTemplate,CertificateTemplateVersion,TemplateAsset,GradeBand,Certificate,CertificateSequence}.php
app/Support/Certificates/{TemplateElements,FieldValues,PageSize}.php     schema validation, field data, page dims
app/Services/Certificates/{CertificateRenderer,CertificateIssuer,QrImage}.php
app/Policies/{CertificateTemplatePolicy,CertificatePolicy}.php
app/Http/Controllers/Admin/{CertificateTemplateController,TemplateAssetController,GradeBandController,CertificateController,EnrollmentResetController}.php
app/Http/Controllers/Student/CertificateController.php
app/Http/Controllers/VerifyController.php
resources/fonts/{GreatVibes-Regular.ttf,NotoSansDevanagari-Regular.ttf,NotoSansDevanagari-Bold.ttf,OFL.txt}
resources/views/components/certificate-canvas.blade.php    scaled HTML render (thumbnail + designer base)
resources/views/admin/certificates/templates/{index,designer}.blade.php
resources/views/admin/certificates/{index,show}.blade.php, admin/grade-bands/edit.blade.php
resources/views/student/certificates/index.blade.php, verify/{index,show}.blade.php
resources/js/certificate-designer.js
tests/Feature/Certificates/*.php, tests/Unit/{TemplateElementsTest,FieldValuesTest}.php
```

---

### Task 1: Packages, fonts, schema, models and the element schema

**Files:**
- Modify: `composer.json`/`composer.lock` (add `mpdf/mpdf:^8.3`, `chillerlan/php-qrcode:^5.0`). Add the fonts and the OFL licence text to `resources/fonts` (download from the official Google Fonts / Noto GitHub releases; OFL).
- Create: migrations for `certificate_templates`, `certificate_template_versions`, `template_assets`, `grade_bands`, `certificates`, `certificate_sequences`; add `departments.default_template_id`, `courses.template_id` and `enrollments.attempts_reset_at`. Also create the models and factories, plus `app/Support/Certificates/{TemplateElements,PageSize}.php`.
- Modify: `Enrollment` (`certificates()`, `activeCertificate()`, attempt cutoff in `attempts()` consumers; see Interfaces), `Course` (`template()`, `effectiveTemplate()`), `Department` (`defaultTemplate()`, `gradeBands()`)
- Test: `tests/Feature/Certificates/CertificateModelTest.php`, `tests/Unit/TemplateElementsTest.php`

**Interfaces (produces):**
- `PageSize::dimensions(string $size, string $orientation): array{0: float, 1: float}`: width and height in mm, for example `('A4','landscape') → [297, 210]`
- `TemplateElements::validate(array $elements, int $departmentId): array`: returns normalised elements (rounded to 0.1 mm, defaults filled in, ids kept) or throws `ValidationException` with `elements.N.key` messages
  - Checks: type, numeric bounds (x, y ≥ 0; w, h > 0; within the page plus 1 mm tolerance, given by `validateForPage(array, size, orientation, deptId)`), font, size, colour regex, align, rotation, a known `field`, `asset_id` belonging to `template_assets` of the same department (and of a matching type), and at most 60 elements.
- **Models:**
  - `CertificateTemplate` (`department()`, `versions()`, `latestVersion()`, `is_archived`)
  - `CertificateTemplateVersion` (`template()`; casts `elements` array; `background()` → TemplateAsset)
  - `TemplateAsset` (`department()`, `type`, `path`, `original_name`; `booted()` throws on `updating` and `deleting`)
  - `GradeBand`
  - `Certificate` (`user()`, `course()`, `department()`, `templateVersion()`, `quizAttempt()`, `replacedBy()`; casts `data_snapshot` array, `issued_at` and `revoked_at` datetime; `isRevoked()`; `scopeActive` (revoked_at null))
  - `CertificateSequence`
- `Department::gradeFor(int $percent): ?string`
- `Course::effectiveTemplate(): ?CertificateTemplate`: course template if set and not archived, otherwise the department default if not archived, otherwise null
- **Attempt cutoff:**
  - Add `Enrollment::currentAttempts(): HasMany`, which is `attempts()` filtered `started_at >= attempts_reset_at` when that is set.
  - Change `firstPassingAttempt()` and the `passingAttempt` relation to use the cutoff. Update `QuizAttempts::availability` and `finalizeExpired*` and `LearnerReport` quiz counts to use `currentAttempts`.
  - Existing tests must still pass.

**Columns:** follow spec section 13 exactly, plus:
- `certificate_template_versions.page_size` (`A4`/`Letter`), `orientation` (`landscape`/`portrait`), `background_asset_id` (nullable FK template_assets), `created_by` (FK users)
- `certificates.verify_code` (char 12, unique), `number` (string 30, unique), `revoke_reason` (string 500, nullable), `replaced_by_id` (nullable self FK)
- `certificate_sequences` unique (department_id, year)

- [ ] **Step 1: Write the failing tests**

```php
// tests/Unit/TemplateElementsTest.php (as a Feature test if it needs the DB for asset checks)
it('normalises valid elements and fills style defaults', function () {
    $out = TemplateElements::validateForPage([['id' => 'a', 'type' => 'field', 'field' => 'student_name', 'x' => 20.04, 'y' => 80, 'w' => 257, 'h' => 20]], 'A4', 'landscape', 1);
    expect($out[0])->toMatchArray(['x' => 20.0, 'rotation' => 0])->and($out[0]['style'])->toMatchArray(['font' => 'sans', 'align' => 'center']);
});

it('rejects unknown fields, bad colours, off-page boxes and foreign assets', function (array $el, string $key) {
    expect(fn () => TemplateElements::validateForPage([$el + ['id' => 'a', 'x' => 10, 'y' => 10, 'w' => 50, 'h' => 10]], 'A4', 'landscape', 1))
        ->toThrow(ValidationException::class, $key);
})->with([
    [['type' => 'field', 'field' => 'password'], 'field'],
    [['type' => 'text', 'text' => 'x', 'style' => ['color' => 'red']], 'color'],
    [['type' => 'text', 'text' => 'x', 'x' => 290, 'w' => 50], 'x'],
    [['type' => 'image', 'asset_id' => 999999], 'asset'],
]);

// tests/Feature/Certificates/CertificateModelTest.php
it('picks the course template, then the department default, never an archived one', function () {
    $d = Department::factory()->create();
    $default = CertificateTemplate::factory()->for($d)->create();
    $d->update(['default_template_id' => $default->id]);
    $course = Course::factory()->for($d)->create();
    expect($course->effectiveTemplate()->id)->toBe($default->id);
    $own = CertificateTemplate::factory()->for($d)->create();
    $course->update(['template_id' => $own->id]);
    expect($course->fresh()->effectiveTemplate()->id)->toBe($own->id);
    $own->update(['is_archived' => true]);
    expect($course->fresh()->effectiveTemplate()->id)->toBe($default->id);
});

it('maps percent to the highest matching grade band', function () {
    $d = Department::factory()->create();
    GradeBand::insert([['department_id' => $d->id, 'min_percent' => 90, 'label' => 'A'], ['department_id' => $d->id, 'min_percent' => 75, 'label' => 'B']]);
    expect($d->gradeFor(95))->toBe('A')->and($d->gradeFor(75))->toBe('B')->and($d->gradeFor(50))->toBeNull();
});

it('never updates or deletes template assets', function () {
    $a = TemplateAsset::factory()->create();
    expect(fn () => $a->update(['original_name' => 'x']))->toThrow(LogicException::class)
        ->and(fn () => $a->delete())->toThrow(LogicException::class);
});

it('ignores attempts before a reset', function () {
    $e = Enrollment::factory()->create();
    QuizAttempt::factory()->for($e)->create(['started_at' => now()->subDays(3), 'submitted_at' => now()->subDays(3), 'passed' => true]);
    $e->update(['attempts_reset_at' => now()->subDay()]);
    expect($e->fresh()->firstPassingAttempt())->toBeNull()->and($e->fresh()->currentAttempts()->count())->toBe(0);
});
```

- [ ] **Step 2: Run the tests to make sure they fail.** Run `php artisan test --filter="TemplateElementsTest|CertificateModelTest"`. Expected: FAIL.
- [ ] **Step 3: Implement.** Run `composer require mpdf/mpdf:^8.3 chillerlan/php-qrcode:^5.0`, add the fonts, then build the migrations, models, factories, the two support classes and the attempt cutoff wiring.
- [ ] **Step 4: Run the full suite.** Run `php artisan test`. Expected: all pass, including every Phase 1–3 test.
- [ ] **Step 5: Commit.** `git commit -m "feat(certificates): schema, models, element schema and attempt reset cutoff"`

---

### Task 2: Field values and the PDF renderer

**Files:**
- Create: `app/Support/Certificates/FieldValues.php`, `app/Services/Certificates/{CertificateRenderer,QrImage}.php`, `config/certificates.php` (fonts map, sample data)
- Test: `tests/Unit/FieldValuesTest.php`, `tests/Feature/Certificates/RendererTest.php`

**Interfaces (produces):**
- `FieldValues::forEnrollment(Enrollment $e, QuizAttempt $passing, CarbonInterface $issuedAt, string $number): array<FieldKey, string>`
- `FieldValues::sample(): array<FieldKey, string>`: the sample student "Asha Verma (आशा वर्मा)", course "Sample Certificate Course", 18/20, 90%, grade "A", today's dates, number `DEPT-2026-000000`, duration "1 h 30 min"
- `FieldValues::fill(string $sentence, array $values): string`: replaces each known `{key}`
- `QrImage::png(string $url): string`: PNG bytes
- `CertificateRenderer::render(CertificateTemplateVersion $v, array $values, ?string $verifyUrl): string`: PDF bytes
  - Page size and orientation from the version, zero margins.
  - The background asset is drawn full-page.
  - Each element is placed with `WriteFixedPosHTML` at x, y, w, h, with overflow `auto` (shrink to fit, then wrap).
  - Rotation 90 uses mPDF transforms around the box origin.
  - Image and signature elements read their asset file from the private disk.
  - Signature: the image fills the top 60% of the box; the name, then the title, are centred lines below.
  - QR: `QrImage::png($verifyUrl ?? url('/verify/SAMPLE'))`.
  - Text is escaped (`e()`). Line breaks in static text become `<br>`.
  - Fonts per `config/certificates.php`; set `autoScriptToLang` and `autoLangToFont` true and `useOTL` 0xFF for devanagari.
  - Set `$mpdf->SetTitle($values['certificate_number'])`. In tests, `compress` can be disabled through config `certificates.compress=false` so assertions can grep the content.

- [ ] **Step 1: Write the failing tests**

```php
// tests/Unit/FieldValuesTest.php (Feature if DB needed)
it('formats score, dates, grade and duration from the passing attempt', function () {
    $d = Department::factory()->create(['code' => 'PHAR', 'name' => 'Pharmacology']);
    GradeBand::create(['department_id' => $d->id, 'min_percent' => 90, 'label' => 'A']);
    $course = Course::factory()->for($d)->create(['title' => 'Drug Basics']);
    Lesson::factory()->for($course)->video(3600)->create(); Lesson::factory()->for($course)->video(900)->create();
    $user = User::factory()->create(['name' => 'Asha Verma', 'roll_number' => 'R-7']);
    $e = Enrollment::factory()->for($user)->for($course)->create();
    $a = QuizAttempt::factory()->for($e)->create(['marks_obtained' => 18, 'marks_total' => 20, 'percent' => 90, 'passed' => true, 'submitted_at' => '2026-11-20 10:00:00']);
    $v = FieldValues::forEnrollment($e, $a, Carbon::parse('2026-11-21'), 'PHAR-2026-000001');
    expect($v)->toMatchArray(['student_name' => 'Asha Verma', 'roll_number' => 'R-7', 'course_title' => 'Drug Basics', 'course_department' => 'Pharmacology',
        'score_marks' => '18/20', 'score_percent' => '90%', 'grade' => 'A', 'completion_date' => '20 November 2026', 'issue_date' => '21 November 2026',
        'certificate_number' => 'PHAR-2026-000001', 'course_duration' => '1 h 15 min']);
    expect(FieldValues::fill('{student_name} scored {score_percent} {unknown}', $v))->toBe('Asha Verma scored 90% {unknown}');
});

// tests/Feature/Certificates/RendererTest.php
beforeEach(fn () => config(['certificates.compress' => false]));

it('renders a PDF with text, a Devanagari name, an image and a QR code', function () {
    Storage::fake('local');
    $asset = TemplateAsset::factory()->png()->create();
    $v = CertificateTemplateVersion::factory()->create(['page_size' => 'A4', 'orientation' => 'landscape', 'elements' => [
        ['id' => '1', 'type' => 'text', 'text' => 'Certificate of Completion', 'x' => 20, 'y' => 20, 'w' => 257, 'h' => 20, 'rotation' => 0, 'style' => ['font' => 'serif', 'size' => 32, 'color' => '#1D5CDE', 'bold' => true, 'italic' => false, 'align' => 'center']],
        ['id' => '2', 'type' => 'field', 'field' => 'student_name', 'x' => 20, 'y' => 80, 'w' => 257, 'h' => 20, 'rotation' => 0, 'style' => ['font' => 'sans', 'size' => 28, 'color' => '#000000', 'bold' => false, 'italic' => false, 'align' => 'center']],
        ['id' => '3', 'type' => 'image', 'asset_id' => $asset->id, 'x' => 10, 'y' => 10, 'w' => 30, 'h' => 30, 'rotation' => 0, 'style' => []],
        ['id' => '4', 'type' => 'qr', 'x' => 260, 'y' => 170, 'w' => 25, 'h' => 25, 'rotation' => 0, 'style' => []],
    ]]);
    $pdf = app(CertificateRenderer::class)->render($v, ['student_name' => 'आशा वर्मा'] + FieldValues::sample(), 'https://lms.test/verify/ABCDEFGHIJKL');
    expect($pdf)->toStartWith('%PDF')
        ->and($pdf)->toContain('Certificate of Completion')
        ->and($pdf)->toMatch('/NotoSansDevanagari/i')
        ->and(substr_count($pdf, '/Subtype /Image'))->toBeGreaterThanOrEqual(2);
});

it('shrinks a very long name instead of failing', function () {
    $v = CertificateTemplateVersion::factory()->create(['elements' => [
        ['id' => '1', 'type' => 'field', 'field' => 'student_name', 'x' => 20, 'y' => 80, 'w' => 80, 'h' => 10, 'rotation' => 0, 'style' => ['font' => 'sans', 'size' => 40, 'color' => '#000000', 'bold' => false, 'italic' => false, 'align' => 'center']],
    ]]);
    $pdf = app(CertificateRenderer::class)->render($v, ['student_name' => str_repeat('Venkata ', 9)] + FieldValues::sample(), null);
    expect($pdf)->toStartWith('%PDF')->and($pdf)->toContain('Venkata');
});

it('renders rotated elements and Letter portrait pages', function () {
    $v = CertificateTemplateVersion::factory()->create(['page_size' => 'Letter', 'orientation' => 'portrait', 'elements' => [
        ['id' => '1', 'type' => 'text', 'text' => 'SIDE', 'x' => 10, 'y' => 100, 'w' => 60, 'h' => 10, 'rotation' => 90, 'style' => ['font' => 'sans', 'size' => 12, 'color' => '#000000', 'bold' => false, 'italic' => false, 'align' => 'left']],
    ]]);
    expect(app(CertificateRenderer::class)->render($v, FieldValues::sample(), null))->toStartWith('%PDF')->toContain('SIDE');
});
```

- [ ] **Step 2: Run the tests to make sure they fail.** Run `php artisan test --filter="FieldValuesTest|RendererTest"`. Expected: FAIL.
- [ ] **Step 3: Implement as described in the interfaces above.** mPDF's temp dir is `storage_path('app/mpdf')`, which is created if missing. Duration is `floor(minutes / 60)` h and `minutes % 60` min; under an hour, "N min".
- [ ] **Step 4: Run the tests to make sure they pass.** Run `php artisan test`. Expected: all pass.
- [ ] **Step 5: Commit.** `git commit -m "feat(certificates): field values and mPDF renderer with Devanagari and QR"`

---

### Task 3: Templates, assets, versions, grade bands and course template choice (backend + simple pages)

**Files:**
- Create: `app/Policies/CertificateTemplatePolicy.php`, `app/Http/Controllers/Admin/{CertificateTemplateController,TemplateAssetController,GradeBandController}.php`, `resources/views/admin/certificates/templates/index.blade.php`, `resources/views/admin/grade-bands/edit.blade.php`
- Modify: `routes/web.php` (admin group); `resources/views/layouts/admin-nav.blade.php` (**Certificates** with icon `award` for super admin and dept admin; faculty see it too, for the issued list in Task 7); `resources/views/admin/departments/_fields.blade.php` (default template select); `resources/views/admin/courses/_fields.blade.php` (template select, "Department default" option)
- Test: `tests/Feature/Certificates/TemplateManagementTest.php`

**Interfaces (produces):**
- **Routes:**
  - `admin.templates.index|store` (create with a name; creates version 1 with the default layout, see below)
  - `admin.templates.edit` (the designer, Task 4)
  - `admin.templates.versions.store` (POST JSON `{page_size, orientation, background_asset_id, elements}` → new version, returns `{version}`)
  - `admin.templates.preview` (POST the same JSON → `application/pdf` rendered with `FieldValues::sample()`, not saved)
  - `admin.templates.restore` (POST `{version}` → copies that version as a new version)
  - `admin.templates.archive` / `unarchive`
  - `admin.templates.default` (POST → set the department default)
  - `admin.template-assets.store` (multipart `file`, `type`, `department_id` for super admin → `{id, url, type, original_name}`)
  - `admin.template-assets.logo` (POST → copies the department logo into a new `logo` asset → `{id, url}`)
  - `admin.template-assets.show` (GET the PNG; authorised)
  - `admin.grade-bands.edit|update` (`{department}`)
- **CertificateTemplatePolicy:**
  - `manage(User, Department)`: super admin, or a dept admin of that department
  - `update(User, CertificateTemplate)`: `manage` on the template's department
- **Default layout for a new template** (A4 landscape), so departments start from something good:
  - a title text "Certificate of Completion" (serif 34 bold)
  - the sentence "This is to certify that {student_name} has successfully completed {course_title} with a score of {score_percent}." (serif 16, centred)
  - a `student_name` field (script 40)
  - `issue_date` and `certificate_number` fields (sans 10)
  - a QR code at the bottom right
  - two empty signature placeholders without assets are allowed: a signature with no `asset_id` renders only the name and title lines

**Rules:**
- **Templates page:** one card per template (name, version count, last saved, Default badge, Archived badge, and the courses using it), with actions: Design, Set as default, Archive/Unarchive. "New template" asks for a name. The super admin gets a department selector.
- **Saving a version:** validate with `TemplateElements::validateForPage` and check that the background asset is of type `background` in the same department. Audit `template.version_saved` (template id, version).
- **Uploads:** `image|mimes:png,jpg,jpeg|max:5120`, re-encoded to PNG (reuse `App\Support\ImageReencoder` logic, adapted to the private disk and PNG output). Refuse SVG. Store `original_name` (truncated to 255).
- **Grade bands page:** an editable list of rows (min % and label) with add and remove. Save replaces the department's bands in a transaction. Validation: min 0–100, unique per department, label 1–20 characters. Audit `grade_bands.updated`.
- **Course and department forms:**
  - The course form gets "Certificate template" (Department default, or any non-archived template of the course's department). Faculty can't change it, only dept admin and super admin.
  - The department form gets "Default certificate template".

- [ ] **Step 1: Write the failing tests**

```php
beforeEach(function () {
    Storage::fake('local');
    $this->dept = Department::factory()->create();
    $this->admin = User::factory()->deptAdmin($this->dept)->create();
});

it('creates a template with a default first version and saves new versions', function () {
    $this->actingAs($this->admin)->post(route('admin.templates.store'), ['name' => 'Main'])->assertRedirect();
    $t = CertificateTemplate::firstWhere('name', 'Main');
    expect($t->versions()->count())->toBe(1)->and($t->latestVersion()->elements)->not->toBeEmpty();
    $els = $t->latestVersion()->elements;
    $this->actingAs($this->admin)->postJson(route('admin.templates.versions.store', $t), ['page_size' => 'A4', 'orientation' => 'landscape', 'background_asset_id' => null, 'elements' => $els])
        ->assertOk()->assertJson(['version' => 2]);
    expect(AuditLog::where('action', 'template.version_saved')->exists())->toBeTrue();
    $this->actingAs($this->admin)->postJson(route('admin.templates.versions.store', $t), ['page_size' => 'A4', 'orientation' => 'landscape', 'elements' => [['type' => 'field', 'field' => 'password', 'x' => 1, 'y' => 1, 'w' => 5, 'h' => 5]]])
        ->assertStatus(422);
});

it('previews a PDF without saving', function () {
    $t = CertificateTemplate::factory()->for($this->dept)->withVersion()->create();
    $this->actingAs($this->admin)->postJson(route('admin.templates.preview', $t), ['page_size' => 'A4', 'orientation' => 'landscape', 'elements' => $t->latestVersion()->elements])
        ->assertOk()->assertHeader('content-type', 'application/pdf');
    expect($t->versions()->count())->toBe(1);
});

it('uploads re-encoded private assets and copies the department logo', function () {
    $res = $this->actingAs($this->admin)->post(route('admin.template-assets.store'), ['type' => 'signature', 'file' => UploadedFile::fake()->image('sig.jpg', 400, 120)])->assertOk();
    $asset = TemplateAsset::find($res->json('id'));
    expect($asset->path)->toEndWith('.png')->and($asset->department_id)->toBe($this->dept->id);
    Storage::disk('local')->assertExists($asset->path);
    $this->actingAs($this->admin)->post(route('admin.template-assets.store'), ['type' => 'image', 'file' => UploadedFile::fake()->create('x.svg', 3, 'image/svg+xml')])->assertSessionHasErrors('file');
});

it('saves grade bands and lets courses pick a template', function () {
    $this->actingAs($this->admin)->put(route('admin.grade-bands.update', $this->dept), ['bands' => [['min_percent' => 90, 'label' => 'A'], ['min_percent' => 75, 'label' => 'B']]])->assertRedirect();
    expect($this->dept->gradeFor(80))->toBe('B');
    $this->actingAs($this->admin)->put(route('admin.grade-bands.update', $this->dept), ['bands' => [['min_percent' => 90, 'label' => 'A'], ['min_percent' => 90, 'label' => 'B']]])->assertSessionHasErrors();
});

it('keeps templates, assets and bands inside the department', function () {
    $other = Department::factory()->create();
    $t = CertificateTemplate::factory()->for($other)->withVersion()->create();
    $asset = TemplateAsset::factory()->png()->create(['department_id' => $other->id]);
    $this->actingAs($this->admin)->get(route('admin.templates.edit', $t))->assertForbidden();
    $this->actingAs($this->admin)->get(route('admin.template-assets.show', $asset))->assertForbidden();
    $this->actingAs($this->admin)->put(route('admin.grade-bands.update', $other), ['bands' => []])->assertForbidden();
    $this->actingAs(User::factory()->faculty($this->dept)->create())->post(route('admin.templates.store'), ['name' => 'X'])->assertForbidden();
    $mine = CertificateTemplate::factory()->for($this->dept)->withVersion()->create();
    $this->actingAs($this->admin)->postJson(route('admin.templates.versions.store', $mine), ['page_size' => 'A4', 'orientation' => 'landscape', 'elements' => [['id' => 'a', 'type' => 'image', 'asset_id' => $asset->id, 'x' => 1, 'y' => 1, 'w' => 5, 'h' => 5]]])->assertStatus(422);
});
```

- [ ] **Step 2: Run the tests to make sure they fail.** Run `php artisan test --filter=TemplateManagementTest`. Expected: FAIL.
- [ ] **Step 3: Implement as described above.** The templates index and grade bands pages follow UI spec sections 1 and 3.
- [ ] **Step 4: Run the tests to make sure they pass, then build.** Run `php artisan test` then `npm run build`. Expected: all pass.
- [ ] **Step 5: Commit.** `git commit -m "feat(certificates): templates, versions, assets, grade bands and template choice"`

---

### Task 4: Certificate designer and HTML canvas

**Files:**
- Create: `resources/views/admin/certificates/templates/designer.blade.php`, `resources/views/components/certificate-canvas.blade.php`, `resources/js/certificate-designer.js`
- Modify: `resources/js/app.js`, `App\Http\Controllers\Admin\CertificateTemplateController@edit`
- Test: `tests/Feature/Certificates/DesignerTest.php`
- UI: follow section 2 of `2026-11-22-phase4-certificates-ui.md` exactly.

**Interfaces:**
- **Consumes:** the Task 3 routes (versions.store, preview, restore, assets store/logo/show).
- **Produces:** `x-certificate-canvas :page-size :orientation :background-url :elements :values`, a static scaled HTML render that Task 6 reuses for the verification thumbnail.
  - A relative box with `aspect-ratio: W/H` and `container-type: inline-size`.
  - Each element is an absolutely positioned div: `left = x/W*100%`, `top = y/H*100%`, width and height as percentages, `font-size = size_pt * 0.3528 / W * 100cqw`.
  - Font families map to web stacks: serif → Georgia/serif, sans → system sans, script → 'Great Vibes' loaded from `@font-face` with the bundled TTF served at `/fonts/GreatVibes-Regular.ttf` (copy it into `public/fonts`), devanagari → 'Noto Sans Devanagari' the same way.
  - Images use the asset URL for staff, or a passed URL map. For the public thumbnail, images are passed as data URIs by the controller.

**Rules:**
- **The designer** (Alpine component `certificateDesigner`, initial state from `@js($state)`; never output asset paths, only route URLs) lets staff:
  - add each element type
  - drag to move and drag the corner handle to resize, with positions snapping to 1 mm and showing guide lines at the page's centre lines
  - edit the selected element's content and style in the right panel
  - delete and duplicate (keyboard: Delete removes, arrow keys nudge 1 mm, Shift+arrow nudges 5 mm)
  - choose the page size and orientation (elements outside the new page are clamped)
  - upload a background, images or signatures, or insert the department logo
  - choose a field from the field list, and insert placeholders into a sentence with chips
  - preview a PDF (POSTs the current state and opens the PDF in a new tab via a blob URL)
  - save (POST → toast "Saved as version N")
  - restore from version history
- The canvas shows the sample values.
- An "Unsaved changes" indicator appears, and a `beforeunload` prompt when dirty.

- [ ] **Step 1: Write the failing tests** (server-observable behaviour only; the drag logic is JS)

```php
it('renders the designer with state but never raw storage paths', function () {
    Storage::fake('local');
    $dept = Department::factory()->create();
    $asset = TemplateAsset::factory()->png()->create(['department_id' => $dept->id, 'type' => 'background']);
    $t = CertificateTemplate::factory()->for($dept)->withVersion(['background_asset_id' => $asset->id])->create();
    $html = $this->actingAs(User::factory()->deptAdmin($dept)->create())->get(route('admin.templates.edit', $t))->assertOk()->getContent();
    expect($html)->toContain('certificateDesigner')->toContain(route('admin.template-assets.show', $asset))
        ->not->toContain($asset->path)->toContain('student_name');
});

it('renders the canvas component with positioned elements and values', function () {
    $html = Blade::render('<x-certificate-canvas page-size="A4" orientation="landscape" :elements="$e" :values="$v" />', [
        'e' => [['id' => '1', 'type' => 'field', 'field' => 'student_name', 'x' => 29.7, 'y' => 21, 'w' => 148.5, 'h' => 21, 'rotation' => 0, 'style' => ['font' => 'serif', 'size' => 20, 'color' => '#112233', 'bold' => true, 'italic' => false, 'align' => 'center']]],
        'v' => ['student_name' => '<b>Asha</b>'] + FieldValues::sample(),
    ]);
    expect($html)->toContain('left: 10%')->toContain('top: 10%')->toContain('width: 50%')->toContain('&lt;b&gt;Asha&lt;/b&gt;')->toContain('#112233');
});
```

- [ ] **Step 2: Run the tests to make sure they fail.** Run `php artisan test --filter=DesignerTest`. Expected: FAIL.
- [ ] **Step 3: Implement the designer view, JS and canvas component as described above.**
- [ ] **Step 4: Run the tests to make sure they pass, then build.** Run `php artisan test` then `npm run build`. Expected: all pass.
- [ ] **Step 5: Commit.** `git commit -m "feat(certificates): drag-and-drop designer and HTML certificate canvas"`

---

### Task 5: Issuing certificates

**Files:**
- Create: `app/Services/Certificates/CertificateIssuer.php`
- Modify: `app/Services/Quiz/QuizAttempts.php` (after `recordPass` commits a new `passed_at`, call `CertificateIssuer::issueIfEligible`; never inside the lock transaction), `app/Http/Controllers/Student/EnrollmentController.php` (self-heal on the course page), `app/Http/Controllers/Admin/LearnerController.php` (self-heal for the course's enrollments that are passed but have no active certificate, limited to 25 per request)
- Test: `tests/Feature/Certificates/IssueTest.php`

**Interfaces (produces):**
- `CertificateIssuer::issueIfEligible(Enrollment $e, ?CarbonInterface $now = null): ?Certificate`
  - Returns the active certificate if one already exists.
  - Returns null when not eligible, when there's no template, or when rendering failed (logged with `Log::warning`, with no personal data beyond ids).
  - Otherwise issues: inside a transaction locking the enrollment row, re-check that there's no active certificate. Then:
    1. Next number via `certificate_sequences` (lock or insert the row for (dept, year of `$now`)).
    2. Unique verify code (retry on collision).
    3. Build values with `FieldValues::forEnrollment`.
    4. Render via `CertificateRenderer` with `url('/verify/'.$code)`.
    5. Store the PDF.
    6. Create the row (template_version_id = the effective template's latest version, quiz_attempt_id, data_snapshot = values + `student_email`).
    7. Audit `certificate.issued`.
  - Render before the insert. If the DB insert fails, delete the stored file.
- `CertificateIssuer::reissue(Certificate $old, User $actor): Certificate`, used by Task 7. Keeps the old snapshot's `score_marks`, `score_percent`, `grade` and `completion_date` and the old `quiz_attempt_id`, and refreshes everything else.

- [ ] **Step 1: Write the failing tests**

```php
beforeEach(function () {
    Storage::fake('local');
    config(['certificates.compress' => false]);
    $this->travelTo(Carbon::parse('2026-11-21 10:00'));
    $this->dept = Department::factory()->create(['code' => 'PHAR']);
    $t = CertificateTemplate::factory()->for($this->dept)->withVersion()->create();
    $this->dept->update(['default_template_id' => $t->id]);
    $this->course = Course::factory()->for($this->dept)->published()->create(['pass_percent' => 50]);
    $this->q = Question::factory()->for($this->course)->trueFalse(true)->create(['position' => 1]);
    $this->student = User::factory()->create(['name' => 'Asha Verma']);
    $this->enrollment = Enrollment::factory()->for($this->student)->for($this->course)->create(['completed_lessons_at' => now()]);
    $this->pass = function () {
        $svc = app(QuizAttempts::class);
        $a = $svc->start($this->enrollment->fresh(), now());
        return $svc->submit($a, [$this->q->id => [collect($a->questions_snapshot[0]['options'])->firstWhere('text', 'True')['id']]], now());
    };
});

it('issues a numbered, snapshotted certificate the moment the quiz is passed', function () {
    ($this->pass)();
    $c = Certificate::sole();
    expect($c->number)->toBe('PHAR-2026-000001')->and($c->verify_code)->toMatch('/^[A-Za-z0-9]{12}$/')
        ->and($c->data_snapshot)->toMatchArray(['student_name' => 'Asha Verma', 'score_percent' => '100%'])
        ->and(AuditLog::where('action', 'certificate.issued')->exists())->toBeTrue();
    Storage::disk('local')->assertExists($c->pdf_path);
    expect(Storage::disk('local')->get($c->pdf_path))->toStartWith('%PDF');
});

it('issues only one active certificate and numbers per department and year', function () {
    ($this->pass)();
    app(CertificateIssuer::class)->issueIfEligible($this->enrollment->fresh());
    expect(Certificate::count())->toBe(1);
    $e2 = Enrollment::factory()->for(User::factory()->create())->for($this->course)->create(['completed_lessons_at' => now(), 'passed_at' => now()]);
    QuizAttempt::factory()->for($e2)->create(['submitted_at' => now(), 'passed' => true, 'marks_obtained' => 1, 'marks_total' => 1, 'percent' => 100]);
    expect(app(CertificateIssuer::class)->issueIfEligible($e2)->number)->toBe('PHAR-2026-000002');
    $this->travelTo(Carbon::parse('2027-01-02'));
    $e3 = Enrollment::factory()->for(User::factory()->create())->for($this->course)->create(['completed_lessons_at' => now(), 'passed_at' => now()]);
    QuizAttempt::factory()->for($e3)->create(['submitted_at' => now(), 'passed' => true, 'marks_obtained' => 1, 'marks_total' => 1, 'percent' => 100]);
    expect(app(CertificateIssuer::class)->issueIfEligible($e3)->number)->toBe('PHAR-2027-000001');
});

it('keeps the stored PDF unchanged after names, titles and templates change', function () {
    ($this->pass)();
    $c = Certificate::sole(); $before = Storage::disk('local')->get($c->pdf_path);
    $this->student->update(['name' => 'Changed Name']); $this->course->update(['title' => 'Renamed']);
    expect(Storage::disk('local')->get($c->fresh()->pdf_path))->toBe($before)->and($c->fresh()->data_snapshot['student_name'])->toBe('Asha Verma');
});

it('waits without a template and issues once one is set (self-heal)', function () {
    $this->dept->update(['default_template_id' => null]);
    ($this->pass)();
    expect(Certificate::count())->toBe(0);
    $this->dept->update(['default_template_id' => CertificateTemplate::factory()->for($this->dept)->withVersion()->create()->id]);
    $this->actingAs($this->student)->get(route('student.courses.show', $this->course))->assertOk();
    expect(Certificate::count())->toBe(1);
});

it('does not break the quiz result when rendering fails', function () {
    $this->mock(CertificateRenderer::class)->shouldReceive('render')->andThrow(new RuntimeException('boom'));
    $attempt = ($this->pass)();
    expect($attempt->passed)->toBeTrue()->and($this->enrollment->fresh()->passed_at)->not->toBeNull()->and(Certificate::count())->toBe(0);
});

it('issues from a re-grade that creates the pass', function () {
    $fill = Question::factory()->for($this->course)->fillBlank('Colour: ___', [['grey']])->create(['position' => 2]);
    $this->course->update(['pass_percent' => 100]);
    $svc = app(QuizAttempts::class); $a = $svc->start($this->enrollment, now());
    $tf = collect($a->questions_snapshot)->firstWhere('type', 'true_false');
    $svc->submit($a, [$this->q->id => [collect($tf['options'])->firstWhere('text', 'True')['id']], $fill->id => ['gray']], now());
    expect(Certificate::count())->toBe(0);
    app(QuizRegrader::class)->acceptAnswer($fill, 0, 'gray');
    expect(Certificate::count())->toBe(1);
});
```

- [ ] **Step 2: Run the tests to make sure they fail.** Run `php artisan test --filter=IssueTest`. Expected: FAIL.
- [ ] **Step 3: Implement the issuer and the hooks as described above.** The hook in `recordPass` calls the issuer *after* its transaction commits (`DB::afterCommit` or a call after the closure returns). The re-grade path reaches `recordPass` and therefore issues too.
- [ ] **Step 4: Run the tests to make sure they pass.** Run `php artisan test`. Expected: all pass.
- [ ] **Step 5: Commit.** `git commit -m "feat(certificates): issue numbered, snapshotted certificates on pass"`

---

### Task 6: Student certificates and public verification

**Files:**
- Create: `app/Http/Controllers/Student/CertificateController.php`, `app/Http/Controllers/VerifyController.php`, `resources/views/student/certificates/index.blade.php`, `resources/views/verify/{index,show}.blade.php`
- Modify: `routes/web.php` (student routes plus public `/verify` routes with `throttle:verify`), `AppServiceProvider` (`verify` limiter, 30 per minute by IP), `resources/views/layouts/navigation.blade.php` (student **My certificates**, icon `award`), `resources/views/components/quiz-card.blade.php` (the Passed state gets **Download certificate**, or "Certificate pending" when there's none), `resources/views/student/dashboard.blade.php` ("Certificates earned" = active certificate count), `resources/views/welcome.blade.php` (a "Verify a certificate" link in the footer)
- Test: `tests/Feature/Certificates/StudentAndVerifyTest.php`
- UI: follow sections 4 and 5 of `2026-11-22-phase4-certificates-ui.md` exactly.

**Interfaces:**
- **Routes:**
  - `student.certificates.index` (calls `issueIfEligible` for each enrollment that is passed but has no active certificate, at most 10 per request)
  - `student.certificates.download` (GET `{certificate}` → stored PDF as `attachment; filename="{number}.pdf"`; 404 unless it's the owner's)
  - `certificates.download` for staff (Task 7)
  - `verify.index` (GET with optional `?number=`)
  - `verify.show` (GET `{code}`)
- **Public thumbnail:** `x-certificate-canvas` with the certificate's template version and `data_snapshot`. Image assets are passed as data URIs; the QR element shows the real QR PNG as a data URI.

- [ ] **Step 1: Write the failing tests**

```php
beforeEach(function () {
    Storage::fake('local');
    $this->cert = Certificate::factory()->create(['number' => 'PHAR-2026-000007', 'verify_code' => 'AbCdEfGhIjKl',
        'data_snapshot' => ['student_name' => 'Asha Verma', 'student_email' => 'asha@college.test', 'roll_number' => 'R-99', 'course_title' => 'Drug Basics',
            'course_department' => 'Pharmacology', 'score_marks' => '18/20', 'score_percent' => '90%', 'issue_date' => '21 November 2026'] + FieldValues::sample()]);
    Storage::disk('local')->put($this->cert->pdf_path, '%PDF-1.4 test');
});

it('lets the owner download, and nobody else', function () {
    $this->actingAs($this->cert->user)->get(route('student.certificates.download', $this->cert))->assertOk()->assertDownload('PHAR-2026-000007.pdf');
    $this->actingAs(User::factory()->create())->get(route('student.certificates.download', $this->cert))->assertNotFound();
    $this->actingAs($this->cert->user)->get(route('student.certificates.index'))->assertSee('Drug Basics')->assertSee('PHAR-2026-000007');
});

it('verifies by code and by number showing only allowed fields', function () {
    $html = $this->get('/verify/AbCdEfGhIjKl')->assertOk()->assertSee('Valid')->assertSee('Asha Verma')->assertSee('Drug Basics')->assertSee('90%')->getContent();
    expect($html)->not->toContain('asha@college.test')->not->toContain('R-99');
    $this->get('/verify?number=PHAR-2026-000007')->assertOk()->assertSee('Asha Verma');
    $this->get('/verify/ZZZZZZZZZZZZ')->assertOk()->assertSee('not found');
    $this->get('/verify?number=PHAR-2026-000008')->assertOk()->assertSee('not found');
});

it('shows revoked certificates as revoked', function () {
    $this->cert->update(['revoked_at' => '2026-12-01 09:00:00', 'revoke_reason' => 'Error']);
    $this->get('/verify/AbCdEfGhIjKl')->assertSee('Revoked on 1 December 2026')->assertDontSee('Error');
});

it('rate-limits verification', function () {
    foreach (range(1, 30) as $i) { $this->get('/verify/AAAAAAAAAAA'.($i % 10)); }
    $this->get('/verify/AbCdEfGhIjKl')->assertStatus(429);
});

it('counts certificates on the dashboard and offers the download on the course page', function () {
    $html = $this->actingAs($this->cert->user)->get(route('student.dashboard'))->getContent();
    expect(preg_match('/>\s*1\s*<\/span>\s*<span[^>]*>\s*Certificates earned\s*</', $html))->toBe(1);
});
```

- [ ] **Step 2: Run the tests to make sure they fail.** Run `php artisan test --filter=StudentAndVerifyTest`. Expected: FAIL.
- [ ] **Step 3: Implement as described above.**
- [ ] **Step 4: Run the tests to make sure they pass, then build.** Run `php artisan test` then `npm run build`. Expected: all pass.
- [ ] **Step 5: Commit.** `git commit -m "feat(certificates): my certificates, downloads and public verification"`

---

### Task 7: Staff certificates: list, revoke, reissue, reset enrolment

**Files:**
- Create: `app/Policies/CertificatePolicy.php`, `app/Http/Controllers/Admin/{CertificateController,EnrollmentResetController}.php`, `resources/views/admin/certificates/{index,show}.blade.php`
- Modify: `routes/web.php`, `app/Services/LearnerReport.php`, `app/Services/LearnerExport.php` and `resources/views/admin/learners/course.blade.php` (a **Certificate** column with the number, a "Revoked" badge or "—", plus the Excel column "Certificate number"), `resources/views/admin/learners/course.blade.php` (row action "Reset enrolment" when permitted)
- Test: `tests/Feature/Certificates/StaffCertificatesTest.php`
- UI: follow section 6 of `2026-11-22-phase4-certificates-ui.md` exactly.

**Interfaces:**
- **Routes:**
  - `admin.certificates.index` (search number or name; filters course, status `active|revoked`; scoped like the learners pages)
  - `admin.certificates.show`
  - `certificates.download` (staff: the PDF, for viewers)
  - `admin.certificates.revoke` (POST `reason`)
  - `admin.certificates.reissue` (POST)
  - `admin.enrollments.reset` (POST `{enrollment}`)
- **CertificatePolicy:**
  - `view(User, Certificate)`: `viewLearners` on the course
  - `revoke` / `reissue` (`User, Certificate`): super admin, or a dept admin of the certificate's course department
  - `resetEnrollment(User, Enrollment)`: the same rule for the enrollment's course

- [ ] **Step 1: Write the failing tests**

```php
beforeEach(function () {
    Storage::fake('local');
    config(['certificates.compress' => false]);
    $this->dept = Department::factory()->create(['code' => 'PHAR']);
    $this->dept->update(['default_template_id' => CertificateTemplate::factory()->for($this->dept)->withVersion()->create()->id]);
    $this->course = Course::factory()->for($this->dept)->published()->create();
    $this->student = User::factory()->create(['name' => 'Old Name']);
    $this->enrollment = Enrollment::factory()->for($this->student)->for($this->course)->create(['completed_lessons_at' => now(), 'passed_at' => now()->subDay()]);
    $this->attempt = QuizAttempt::factory()->for($this->enrollment)->create(['submitted_at' => now()->subDay(), 'passed' => true, 'marks_obtained' => 9, 'marks_total' => 10, 'percent' => 90]);
    $this->cert = app(CertificateIssuer::class)->issueIfEligible($this->enrollment);
    $this->admin = User::factory()->deptAdmin($this->dept)->create();
});

it('revokes with a reason and audits it', function () {
    $this->actingAs($this->admin)->post(route('admin.certificates.revoke', $this->cert), ['reason' => 'Issued in error'])->assertRedirect();
    expect($this->cert->fresh()->revoked_at)->not->toBeNull()->and(AuditLog::where('action', 'certificate.revoked')->exists())->toBeTrue();
    $this->actingAs($this->admin)->post(route('admin.certificates.revoke', Certificate::factory()->create()), ['reason' => 'x'])->assertForbidden();
});

it('reissues with a new number, the refreshed name and the original score and completion date', function () {
    $this->student->update(['name' => 'Corrected Name']);
    $this->actingAs($this->admin)->post(route('admin.certificates.reissue', $this->cert))->assertRedirect();
    $new = Certificate::whereNull('revoked_at')->sole();
    expect($new->number)->not->toBe($this->cert->number)->and($new->data_snapshot['student_name'])->toBe('Corrected Name')
        ->and($new->data_snapshot['score_percent'])->toBe('90%')->and($new->data_snapshot['completion_date'])->toBe($this->cert->data_snapshot['completion_date'])
        ->and($this->cert->fresh()->replaced_by_id)->toBe($new->id)->and(AuditLog::where('action', 'certificate.reissued')->exists())->toBeTrue();
});

it('resets an enrolment only after the certificate is revoked', function () {
    $this->actingAs($this->admin)->post(route('admin.enrollments.reset', $this->enrollment))->assertSessionHasErrors();
    $this->cert->update(['revoked_at' => now(), 'revoke_reason' => 'Needs to redo']);
    $this->actingAs($this->admin)->post(route('admin.enrollments.reset', $this->enrollment))->assertRedirect();
    $e = $this->enrollment->fresh();
    expect($e->completed_lessons_at)->toBeNull()->and($e->passed_at)->toBeNull()->and($e->attempts_reset_at)->not->toBeNull()
        ->and(QuizAttempt::count())->toBe(1)->and($e->firstPassingAttempt())->toBeNull()
        ->and(AuditLog::where('action', 'enrollment.reset')->exists())->toBeTrue();
});

it('lists certificates for staff with search, and blocks faculty from revoking', function () {
    $this->actingAs($this->admin)->get(route('admin.certificates.index', ['q' => 'PHAR-']))->assertOk()->assertSee($this->cert->number)->assertSee('Old Name');
    $faculty = User::factory()->faculty($this->dept)->create(); $this->course->faculty()->attach($faculty);
    $this->actingAs($faculty)->get(route('admin.certificates.show', $this->cert))->assertOk();
    $this->actingAs($faculty)->post(route('admin.certificates.revoke', $this->cert), ['reason' => 'Because'])->assertForbidden();
    $this->actingAs(User::factory()->deptAdmin(Department::factory()->create())->create())->get(route('certificates.download', $this->cert))->assertForbidden();
});

it('shows the certificate number in the learners report', function () {
    $this->actingAs($this->admin)->get(route('admin.courses.learners', $this->course))->assertSee($this->cert->number);
});
```

- [ ] **Step 2: Run the tests to make sure they fail.** Run `php artisan test --filter=StaffCertificatesTest`. Expected: FAIL.
- [ ] **Step 3: Implement as described above.** Reset steps:
  1. Submit open attempts via `QuizAttempts::submit($a, null, now)`.
  2. Delete the `lesson_progress` rows.
  3. Update the enrollment.
  4. Audit.

  Do all of this in a transaction, except the submit, which manages its own.
- [ ] **Step 4: Run the tests to make sure they pass, then build.** Run `php artisan test` then `npm run build`. Expected: all pass.
- [ ] **Step 5: Commit.** `git commit -m "feat(certificates): staff list, revoke, reissue and reset enrolment"`

---

### Task 8: Sample template, seed and docs

**Files:**
- Modify: `database/seeders/DatabaseSeeder.php` (a "Classic" template for PHAR and ANAT set as the department default, built from the default layout; grade bands A ≥ 90, B ≥ 75, C ≥ 50 for PHAR; idempotent), `docs/superpowers/phase1-followups.md` (a "Phase 4 decisions" section)
- Test: `tests/Feature/Certificates/SeedTest.php`

**Rules:**
- **Docs:** record these:
  - the HTML canvas designer (no Fabric.js)
  - fonts and the OFL licences
  - the public thumbnail is an HTML render, not an image of the PDF
  - reset needs a revoked certificate first
  - the score of record is frozen at issue time
  - self-heal issuing
  - email on issue is Phase 5
  - a manual visual check of a Hindi name is recommended before go-live

- [ ] **Step 1: Write the failing test**

```php
it('seeds default certificate templates and grade bands idempotently', function () {
    $this->seed(); $this->seed();
    $phar = Department::firstWhere('code', 'PHAR');
    expect(CertificateTemplate::count())->toBe(2)->and($phar->defaultTemplate)->not->toBeNull()->and($phar->gradeFor(80))->toBe('B');
});
```

- [ ] **Step 2: Run the test to make sure it fails.** Run `php artisan test --filter=SeedTest`. Expected: FAIL.
- [ ] **Step 3: Implement the seeder and docs.**
- [ ] **Step 4: Run the tests to make sure they pass, then update the dev database.** Run `php artisan test`, `npm run build`, `php artisan migrate --force` and `php artisan db:seed --force`. Expected: all pass. The dev student who already passed gets a certificate on their next course page visit (self-heal).
- [ ] **Step 5: Commit.** `git commit -m "feat(certificates): sample templates, grade bands and phase 4 notes"`

---

**Manual check after Task 8 (controller, before finishing):** download a certificate for a student named `आशा वर्मा` and one with a 70-character name, then open both PDFs and look at them.
