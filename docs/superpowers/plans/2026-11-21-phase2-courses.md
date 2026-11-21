# Phase 2: Courses and Watch Tracking Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Departments build certificate courses from YouTube lessons and notes. Students browse the catalogue, enrol, and watch lessons while the server tracks how much of each video they really watched and marks lessons and courses complete.

**Architecture:** This uses the same server-rendered Laravel monolith as Phase 1: controllers, Blade and Alpine, with policies for every access rule.
- **YouTube:** reached through a small port (`VideoMetadata`) with an oEmbed adapter, so tests never touch the network.
- **Watch tracking:** a pure service (`WatchTracker`) that merges watched intervals, caps them at the video length, rejects implausible jumps and sets completion. The lesson player only reports intervals.
- **Files:** notes PDFs live on the private disk and are served through an authorised route. Cover images are re-encoded with GD on the public disk.

**Tech Stack:** PHP 8.3, Laravel 12, MySQL 8, Blade + Alpine + Tailwind (existing `feat/ui-refresh` design system), Pest, YouTube IFrame Player API, YouTube oEmbed, `league/commonmark` via `Str::markdown`, GD.

**Spec:** `C:\Users\EASEE\Desktop\college-lms\docs\2026-11-20-college-lms-design.md` (sections 3, 4, 5, 6, 7, 12, 13, 14 and 15 apply; the quiz, certificates and the daily video re-check job are later phases).

**Branch:** create `feat/phase2-courses` from `feat/ui-refresh`, which contains Phase 1 and the new design.

**Local environment (same as Phase 1):**
- **PHP:** `C:\Users\EASEE\AppData\Local\Microsoft\WinGet\Packages\PHP.PHP.8.3_Microsoft.Winget.Source_8wekyb3d8bbwe\php.exe`
- **MySQL 8.4:** `127.0.0.1:3307`. Never use 3306, which is XAMPP. Start it with `C:\Users\EASEE\dev\mysql-8.4.9-winx64\bin\mysqld.exe --defaults-file=C:\Users\EASEE\dev\my.ini` if it isn't running.
- **Tests:** `php artisan test`, which uses the `college_lms_test` database.
- **Assets:** run `npm run build` after any Blade or CSS change.

## Global Constraints

- **Runtime and hosting:** PHP 8.3, Laravel 12, MySQL 8. Shared-hosting safe: no queue worker, Redis, headless Chrome or Node at runtime.
- **Course status:** exactly `draft`, `published` or `archived`.
  - Students only see `published` courses of **active** departments in the catalogue.
  - Students already enrolled can keep studying an `archived` course, or a course whose department was deactivated.
  - Nobody can enrol in a draft, an archived course, or a course from an inactive department.
- **Required watch %:** `course.watch_percent ?? department.default_watch_percent`, an integer from 0 to 100. Changing it later never un-completes a lesson.
- **YouTube links:** accept `youtube.com/watch?v=ID`, `youtu.be/ID`, `youtube.com/shorts/ID` and `youtube.com/embed/ID`, with or without `www.`/`m.`, `http(s)` and extra query parameters. A video ID is exactly 11 characters from `[A-Za-z0-9_-]`.
  - On save the server checks the video through oEmbed `https://www.youtube.com/oembed?url=<watch url>&format=json` and stores the title and thumbnail.
  - The video length is never taken from a student's browser. It comes from the YouTube Data API when `YOUTUBE_API_KEY` is set. Otherwise it comes from the editor's player, sent as `video_duration_seconds` with the lesson form.
  - A lesson with a video must have a duration between 1 and 86400 seconds.
- **Watch tracking:**
  - The browser sends played intervals every **15 s** (`WATCH_HEARTBEAT_SECONDS`, default 15), on pause, on video end and on page hide.
  - The server merges intervals, caps them at the duration and stores `watched_seconds` and `percent_watched` (integer, floored, maximum 100).
  - It rejects a heartbeat whose *new* watched seconds exceed `2 × elapsed seconds since last_heartbeat_at + 5` with HTTP 422, and saves nothing.
  - A lesson is complete when `percent_watched >= required %`. `completed_at` is set once and never cleared.
- **Lessons without a video:** complete when the enrolled student presses "Mark as read".
- **Course completion:** `enrollments.completed_lessons_at` is set once, when every lesson in the course is complete. It is never cleared, even if lessons are added later.
- **Notes:** Markdown text rendered with `Str::markdown($text, ['html_input' => 'strip', 'allow_unsafe_links' => false])`. Optional PDF: MIME `application/pdf`, at most 20 MB, stored on the `local` (private) disk and downloaded only through an authorised route.
- **Cover image:** PNG, JPG or WebP, at most 2 MB, re-encoded through GD before storing on the `public` disk. No SVG.
- **Permissions (spec section 3):**
  - Super admin: any course.
  - Department admin: courses in their own department, including assigning faculty.
  - Faculty: only courses assigned to them. They may edit, manage lessons and publish, but not create courses or assign faculty.
  - Students: never reach admin course routes (403).
  - Every check is server-side.
- **Audit-logged actions:** `course.created`, `course.updated`, `course.published`, `course.archived`, `course.unarchived`, `course.faculty_assigned`.
- **Rate limiting:** heartbeats are limited by the `heartbeat` limiter, 30 per minute per user.
- **Tests:** never reach the network. Tests use `Http::fake()` and call `Http::preventStrayRequests()` in `tests/Pest.php`.

## Review Focus

1. **Seeking ahead or replaying** (jumping to 90 %, or watching the same minute five times) must never raise `watched_seconds` beyond the unique seconds actually played. Tested in Task 6.
2. **A forged heartbeat claiming a whole video in one request** → 422 and nothing saved. A heartbeat 2× faster than real time is accepted. Tested in Task 6.
3. **A student opening another course's lesson, a draft course's lesson, or a lesson of a course they never enrolled in by editing the URL** → 403 or 404, never content. A department admin or faculty member opening another department's course editor → 403. Tested in Tasks 3, 5 and 6.
4. **Odd YouTube links** (shorts, `youtu.be` with `?t=30`, mobile links, playlists with `&list=`, private, deleted or non-YouTube URLs) → either the correct 11-character ID, or a clear validation error. Tested in Tasks 2 and 4.
5. **Course content changing under a student:** a lesson added after they finished keeps their course completion; a watch % raised later keeps their completed lessons. Tested in Task 6.

---

## File Structure

```
app/Enums/CourseStatus.php
app/Models/{Course,Lesson,Enrollment,LessonProgress}.php
app/Policies/CoursePolicy.php
app/Services/Video/VideoMetadata.php          interface (port)
app/Services/Video/VideoInfo.php              readonly DTO
app/Services/Video/YouTubeVideoMetadata.php   oEmbed (+ optional Data API) adapter
app/Services/Video/VideoLookupException.php
app/Support/YouTubeUrl.php                    parseId()
app/Support/ImageReencoder.php                GD re-encode
app/Services/WatchTracker.php                 interval merging + completion
app/Http/Controllers/Admin/CourseController.php
app/Http/Controllers/Admin/LessonController.php
app/Http/Controllers/Student/CatalogueController.php
app/Http/Controllers/Student/EnrollmentController.php
app/Http/Controllers/Student/LessonPlayerController.php
app/Http/Controllers/LessonNotesController.php  PDF download (staff + enrolled students)
app/Http/Requests/Admin/{CourseRequest,LessonRequest}.php
database/migrations/2026_11_21_0001xx_*.php   courses, course_faculty, lessons, enrollments, lesson_progress
database/factories/{Course,Lesson,Enrollment}Factory.php
resources/views/admin/courses/{index,create,edit,_fields}.blade.php
resources/views/admin/lessons/{create,edit,_fields}.blade.php
resources/views/student/catalogue/index.blade.php
resources/views/student/courses/{index,show}.blade.php
resources/views/student/lessons/show.blade.php
resources/views/components/course-card.blade.php
resources/js/youtube-duration.js              editor: read duration from player
resources/js/watch-tracker.js                 player: record + send intervals
tests/Feature/Courses/*.php, tests/Unit/{YouTubeUrlTest,WatchTrackerMergeTest}.php
```

---

### Task 1: Schema, enums and models

**Files:**
- Create: `app/Enums/CourseStatus.php`, `app/Models/{Course,Lesson,Enrollment,LessonProgress}.php`, migrations for `courses`, `course_faculty`, `lessons`, `enrollments`, `lesson_progress`, and `database/factories/{Course,Lesson,Enrollment}Factory.php`
- Modify: `app/Models/Department.php` (add `courses()`), `app/Models/User.php` (add `enrollments()`, `assignedCourses()`)
- Test: `tests/Feature/Models/CourseModelTest.php`

**Interfaces:**
- **Produces:**
  - `enum CourseStatus: string { Draft = 'draft'; Published = 'published'; Archived = 'archived'; label(): string }`
  - **Course:** `department(): BelongsTo`, `faculty(): BelongsToMany` (pivot `course_faculty`), `lessons(): HasMany` ordered by `position`, `enrollments(): HasMany`, `requiredWatchPercent(): int`, `isOpenForEnrolment(): bool` (published and department active), `scopeCatalogue($q)` (published and active department)
  - **Lesson:** `course()`, `hasVideo(): bool`, `notesHtml(): ?string` (rendered with the Global Constraints options)
  - **Enrollment:** `user()`, `course()`, `progress(): HasMany`, `progressFor(Lesson $l): ?LessonProgress`, `completedLessonCount(): int`
  - **LessonProgress:** casts `watched_intervals` as `array`, `completed_at` and `last_heartbeat_at` as `datetime`
  - **Factories:** `Course::factory()->for($dept)->published()`, `Lesson::factory()->for($course)->video(int $seconds = 300)` and `->textOnly()`, `Enrollment::factory()->for($user)->for($course)`

**Columns** (spec section 13; quiz and template columns come in later phases):
- `courses`: department_id (FK), title (150), slug (unique), description (text, nullable), cover_path (nullable), status (string, default `draft`), watch_percent (unsigned tinyint, nullable), timestamps
- `course_faculty`: course_id, user_id (unique pair, cascade on delete)
- `lessons`: course_id (FK cascade), position (unsigned int), title (150), youtube_video_id (char 11, nullable), video_title (nullable), video_thumbnail (nullable), video_duration_seconds (unsigned int, nullable), video_status (string, default `ok`), notes_text (longText, nullable), notes_pdf_path (nullable), timestamps. Index (course_id, position).
- `enrollments`: user_id, course_id (unique pair), enrolled_at, completed_lessons_at (nullable), passed_at (nullable), timestamps
- `lesson_progress`: enrollment_id (FK cascade), lesson_id (FK cascade), unique pair, watched_intervals (json, nullable), watched_seconds (unsigned int, default 0), percent_watched (unsigned tinyint, default 0), completed_at (nullable), last_heartbeat_at (nullable), timestamps

Ruling: notes are stored as Markdown in `notes_text` instead of the spec's `notes_html`. It is rendered with HTML stripped, which gives safe rich text without adding an HTML sanitiser dependency.

- [ ] **Step 1: Write the failing tests**

```php
it('falls back to the department watch percent', function () {
    $d = Department::factory()->create(['default_watch_percent' => 70]);
    expect(Course::factory()->for($d)->create(['watch_percent' => null])->requiredWatchPercent())->toBe(70)
        ->and(Course::factory()->for($d)->create(['watch_percent' => 0])->requiredWatchPercent())->toBe(0);
});

it('lists only published courses of active departments in the catalogue', function () {
    $active = Department::factory()->create();
    $inactive = Department::factory()->create(['active' => false]);
    $ok = Course::factory()->for($active)->published()->create();
    Course::factory()->for($active)->create();                    // draft
    Course::factory()->for($active)->create(['status' => 'archived']);
    Course::factory()->for($inactive)->published()->create();
    expect(Course::catalogue()->pluck('id')->all())->toBe([$ok->id]);
});

it('orders lessons by position and renders notes without raw html', function () {
    $c = Course::factory()->create();
    Lesson::factory()->for($c)->create(['position' => 2, 'title' => 'B']);
    Lesson::factory()->for($c)->create(['position' => 1, 'title' => 'A', 'notes_text' => "**Bold** <script>x</script>"]);
    expect($c->lessons->pluck('title')->all())->toBe(['A', 'B'])
        ->and($c->lessons->first()->notesHtml())->toContain('<strong>Bold</strong>')->not->toContain('<script>');
});

it('enforces one enrollment per student per course', function () {
    $e = Enrollment::factory()->create();
    expect(fn () => Enrollment::factory()->for($e->user)->for($e->course)->create())
        ->toThrow(\Illuminate\Database\QueryException::class);
});
```

- [ ] **Step 2: Run the tests to make sure they fail.** Run `php artisan test --filter=CourseModelTest`. Expected: FAIL (`Course` not found).
- [ ] **Step 3: Implement the migrations, enum, models and factories above.** The slug is generated on create as `Str::slug($title).'-'.Str::lower(Str::random(6))`.
- [ ] **Step 4: Run the tests to make sure they pass.** Run `php artisan test --filter=CourseModelTest`, then `php artisan test`. Expected: all pass.
- [ ] **Step 5: Commit.** `git commit -m "feat(courses): course, lesson, enrollment and progress schema"`

---

### Task 2: YouTube link parsing and video lookup

**Files:**
- Create: `app/Support/YouTubeUrl.php`, `app/Services/Video/{VideoMetadata,VideoInfo,YouTubeVideoMetadata,VideoLookupException}.php`
- Modify: `app/Providers/AppServiceProvider.php` (bind `VideoMetadata` to `YouTubeVideoMetadata`), `config/services.php` (`'youtube' => ['key' => env('YOUTUBE_API_KEY')]`), `.env.example`, `tests/Pest.php` (`Http::preventStrayRequests()` in `beforeEach`)
- Test: `tests/Unit/YouTubeUrlTest.php`, `tests/Feature/Courses/VideoMetadataTest.php`

**Interfaces:**
- **Produces:**
  - `YouTubeUrl::parseId(string $url): ?string`
  - `interface VideoMetadata { public function lookup(string $videoId): VideoInfo; }`, which throws `VideoLookupException` with a user-facing message
  - `final readonly class VideoInfo { string $title; string $thumbnailUrl; ?int $durationSeconds; }`. `durationSeconds` is non-null only when the Data API key is configured.

- [ ] **Step 1: Write the failing tests**

```php
// tests/Unit/YouTubeUrlTest.php
it('extracts the video id from supported links', function (string $url) {
    expect(YouTubeUrl::parseId($url))->toBe('dQw4w9WgXcQ');
})->with([
    'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
    'https://youtube.com/watch?v=dQw4w9WgXcQ&list=PL123&t=42',
    'http://m.youtube.com/watch?feature=share&v=dQw4w9WgXcQ',
    'https://youtu.be/dQw4w9WgXcQ?t=30',
    'https://www.youtube.com/shorts/dQw4w9WgXcQ',
    'https://www.youtube.com/embed/dQw4w9WgXcQ',
    '  https://youtu.be/dQw4w9WgXcQ  ',
]);

it('rejects non-youtube or malformed links', function (string $url) {
    expect(YouTubeUrl::parseId($url))->toBeNull();
})->with(['https://vimeo.com/123', 'https://youtube.com/watch?v=short', 'not a url', 'https://evil.com/watch?v=dQw4w9WgXcQ', 'https://www.youtube.com/playlist?list=PL123']);

// tests/Feature/Courses/VideoMetadataTest.php
it('returns title and thumbnail from oEmbed', function () {
    Http::fake(['www.youtube.com/oembed*' => Http::response(['title' => 'Intro', 'thumbnail_url' => 'https://i.ytimg.com/vi/x/hq.jpg'])]);
    $info = app(VideoMetadata::class)->lookup('dQw4w9WgXcQ');
    expect($info->title)->toBe('Intro')->and($info->durationSeconds)->toBeNull();
});

it('explains private and missing videos', function (int $status, string $message) {
    Http::fake(['www.youtube.com/oembed*' => Http::response('', $status)]);
    expect(fn () => app(VideoMetadata::class)->lookup('dQw4w9WgXcQ'))->toThrow(VideoLookupException::class, $message);
})->with([[401, 'private'], [403, 'private'], [404, 'not found']]);

it('reports when YouTube cannot be reached', function () {
    Http::fake(fn () => throw new \Illuminate\Http\Client\ConnectionException('down'));
    expect(fn () => app(VideoMetadata::class)->lookup('dQw4w9WgXcQ'))->toThrow(VideoLookupException::class, 'try again');
});

it('reads duration from the Data API when a key is set', function () {
    config(['services.youtube.key' => 'k']);
    Http::fake([
        'www.youtube.com/oembed*' => Http::response(['title' => 'T', 'thumbnail_url' => 'u']),
        'www.googleapis.com/youtube/v3/videos*' => Http::response(['items' => [['contentDetails' => ['duration' => 'PT1H2M3S']]]]),
    ]);
    expect(app(VideoMetadata::class)->lookup('dQw4w9WgXcQ')->durationSeconds)->toBe(3723);
});
```

- [ ] **Step 2: Run the tests to make sure they fail.** Run `php artisan test --filter="YouTubeUrlTest|VideoMetadataTest"`. Expected: FAIL.
- [ ] **Step 3: Implement.**
  - `parseId` uses `parse_url`. The host must be `youtube.com`, `www.youtube.com`, `m.youtube.com` or `youtu.be`. It takes the ID from the `v` query parameter, from the `youtu.be` path, or from the `/shorts/`, `/embed/` or `/live/` path, then validates it against `/^[A-Za-z0-9_-]{11}$/`.
  - The adapter uses `Http::timeout(8)`. Exception messages:
    - 401/403: "This video is private. Set it to Public or Unlisted on YouTube."
    - 404: "Video not found. Check the link."
    - Connection failure: "Couldn't reach YouTube to check the video. Please try again."
  - The Data API is called with `part=contentDetails&id=…&key=…`. Parse the ISO 8601 duration with `new DateInterval($iso)`.
- [ ] **Step 4: Run the tests to make sure they pass.** Run `php artisan test`. Expected: all pass.
- [ ] **Step 5: Commit.** `git commit -m "feat(courses): youtube link parsing and oEmbed video lookup"`

---

### Task 3: Course policy and course management

**Files:**
- Create: `app/Policies/CoursePolicy.php`, `app/Http/Controllers/Admin/CourseController.php`, `app/Http/Requests/Admin/CourseRequest.php`, `app/Support/ImageReencoder.php`, `resources/views/admin/courses/{index,create,edit,_fields}.blade.php`
- Modify: `routes/web.php` (in the existing `admin.` group), `resources/views/layouts/admin-nav.blade.php` (add **Courses**, icon `book`, for super admin, dept admin and faculty)
- Test: `tests/Feature/Courses/CourseManagementTest.php`

**Interfaces:**
- **Consumes:** the Task 1 models, `Audit::log()` and `UserPolicy` patterns.
- **Produces:**
  - **Routes:** `admin.courses.index|create|store|edit|update`, `admin.courses.publish`, `admin.courses.archive`, `admin.courses.unarchive` (POST) and `admin.courses.faculty` (PUT, body `faculty_ids[]`)
  - **CoursePolicy methods:** `viewAny`, `create`, `update(Course)` (also covers publish and lessons), `assignFaculty(Course)`
  - `ImageReencoder::store(UploadedFile $file, string $dir): string`, which returns a public-disk path

**Policy:**
- `viewAny`: staff.
- `create`: super admin, or a dept admin who has a department.
- `update`: super admin, a dept admin of `course.department_id`, or faculty with a `course_faculty` row.
- `assignFaculty`: super admin, or a dept admin of the course's department.

**Index scoping:**
- Super admin: all courses, with a department filter.
- Department admin: their own department.
- Faculty: their assigned courses.

**Other rules:**
- **Department on create:** the super admin picks it. A department admin always gets their own; any `department_id` in the request is ignored.
- **Faculty assignment:** only faculty of the course's department are accepted. Any other ID → validation error.
- **Publish:** needs at least 1 lesson, and every lesson with a video must have `video_duration_seconds`. Otherwise redirect back with the error "Add at least one lesson before publishing", or "Lesson "X" has no video length", for each such lesson.
- **Status moves:** draft → published (publish), published → archived (archive), archived → published (unarchive). Any other move → 422 validation error.
- **Edit page:** shows details, faculty and status actions, then the lessons list with links to Task 4's routes.

- [ ] **Step 1: Write the failing tests**

```php
it('lets a dept admin create a course in their own department only', function () {
    [$own, $other] = Department::factory()->count(2)->create();
    $admin = User::factory()->deptAdmin($own)->create();
    $this->actingAs($admin)->post(route('admin.courses.store'), ['title' => 'Pharma 101', 'department_id' => $other->id, 'watch_percent' => 90])
        ->assertRedirect();
    $course = Course::firstWhere('title', 'Pharma 101');
    expect($course->department_id)->toBe($own->id)->and($course->status)->toBe(CourseStatus::Draft)
        ->and(AuditLog::where('action', 'course.created')->exists())->toBeTrue();
});

it('forbids staff from other departments and unassigned faculty', function () {
    $course = Course::factory()->create();
    $otherAdmin = User::factory()->deptAdmin(Department::factory()->create())->create();
    $faculty = User::factory()->faculty($course->department)->create();
    $this->actingAs($otherAdmin)->get(route('admin.courses.edit', $course))->assertForbidden();
    $this->actingAs($faculty)->put(route('admin.courses.update', $course), ['title' => 'X'])->assertForbidden();
    $course->faculty()->attach($faculty);
    $this->actingAs($faculty)->put(route('admin.courses.update', $course), ['title' => 'Renamed'])->assertRedirect();
    $this->actingAs($faculty)->post(route('admin.courses.store'), ['title' => 'New'])->assertForbidden();
    $this->actingAs($faculty)->put(route('admin.courses.faculty', $course), ['faculty_ids' => [$faculty->id]])->assertForbidden();
});

it('forbids students from course management', function () {
    $this->actingAs(User::factory()->create())->get(route('admin.courses.index'))->assertForbidden();
});

it('scopes the course list', function () {
    $d = Department::factory()->create();
    $mine = Course::factory()->for($d)->create(['title' => 'Mine']);
    Course::factory()->create(['title' => 'Theirs']);
    $this->actingAs(User::factory()->deptAdmin($d)->create())->get(route('admin.courses.index'))
        ->assertSee('Mine')->assertDontSee('Theirs');
});

it('assigns only faculty from the course department', function () {
    $course = Course::factory()->create();
    $admin = User::factory()->deptAdmin($course->department)->create();
    $ownFaculty = User::factory()->faculty($course->department)->create();
    $foreign = User::factory()->faculty(Department::factory()->create())->create();
    $this->actingAs($admin)->put(route('admin.courses.faculty', $course), ['faculty_ids' => [$foreign->id]])->assertSessionHasErrors('faculty_ids.0');
    $this->actingAs($admin)->put(route('admin.courses.faculty', $course), ['faculty_ids' => [$ownFaculty->id]])->assertRedirect();
    expect($course->faculty()->pluck('users.id')->all())->toBe([$ownFaculty->id]);
});

it('publishes only when lessons are ready, then archives and unarchives with audits', function () {
    $course = Course::factory()->create();
    $admin = User::factory()->deptAdmin($course->department)->create();
    $this->actingAs($admin)->post(route('admin.courses.publish', $course))->assertSessionHasErrors();
    Lesson::factory()->for($course)->create(['youtube_video_id' => 'dQw4w9WgXcQ', 'video_duration_seconds' => null]);
    $this->actingAs($admin)->post(route('admin.courses.publish', $course))->assertSessionHasErrors();
    $course->lessons()->update(['video_duration_seconds' => 120]);
    $this->actingAs($admin)->post(route('admin.courses.publish', $course))->assertRedirect();
    expect($course->fresh()->status)->toBe(CourseStatus::Published);
    $this->actingAs($admin)->post(route('admin.courses.archive', $course));
    $this->actingAs($admin)->post(route('admin.courses.unarchive', $course));
    expect($course->fresh()->status)->toBe(CourseStatus::Published)
        ->and(AuditLog::whereIn('action', ['course.published', 'course.archived', 'course.unarchived'])->count())->toBe(3);
});

it('validates watch percent and re-encodes the cover', function () {
    Storage::fake('public');
    $d = Department::factory()->create();
    $admin = User::factory()->deptAdmin($d)->create();
    $this->actingAs($admin)->post(route('admin.courses.store'), ['title' => 'T', 'watch_percent' => 101])->assertSessionHasErrors('watch_percent');
    $this->actingAs($admin)->post(route('admin.courses.store'), ['title' => 'T', 'cover' => UploadedFile::fake()->image('c.png', 800, 450)])->assertRedirect();
    Storage::disk('public')->assertExists(Course::firstWhere('title', 'T')->cover_path);
    $this->actingAs($admin)->post(route('admin.courses.store'), ['title' => 'S', 'cover' => UploadedFile::fake()->create('x.svg', 5, 'image/svg+xml')])->assertSessionHasErrors('cover');
});
```

- [ ] **Step 2: Run the tests to make sure they fail.** Run `php artisan test --filter=CourseManagementTest`. Expected: FAIL.
- [ ] **Step 3: Implement the policy, request, controller, views and nav link.**
  - **Request rules:** `title` required|max:150, `description` nullable|max:5000, `watch_percent` nullable|integer|0..100, `cover` nullable|image|mimes:png,jpg,jpeg,webp|max:2048, `department_id` required for super admin only (exists, active).
  - **ImageReencoder:** `imagecreatefromstring`, then write WebP (quality 85) to `courses/covers/{uuid}.webp`.
  - **Views:** reuse `x-page-header`, `x-form-card`, `table-wrap`/`data-table`, `x-status-badge` (extend it with `draft` → `badge-neutral`, `published` → `badge-success`, `archived` → `badge-warning`) and `x-empty-state`.
- [ ] **Step 4: Run the tests to make sure they pass.** Run `php artisan test`. Expected: all pass.
- [ ] **Step 5: Commit.** `git commit -m "feat(courses): course policy, management screens, publish and faculty assignment"`

---

### Task 4: Lesson management (video, notes, PDF, order)

**Files:**
- Create: `app/Http/Controllers/Admin/LessonController.php`, `app/Http/Requests/Admin/LessonRequest.php`, `resources/views/admin/lessons/{create,edit,_fields}.blade.php`, `resources/js/youtube-duration.js`
- Modify: `routes/web.php`, `resources/js/app.js` (import the duration helper), `resources/views/admin/courses/edit.blade.php` (lesson list with up/down, edit and delete)
- Test: `tests/Feature/Courses/LessonManagementTest.php`

**Interfaces:**
- **Consumes:** `CoursePolicy::update`, `YouTubeUrl::parseId`, `VideoMetadata::lookup`.
- **Produces:** routes `admin.courses.lessons.create|store|edit|update|destroy` (shallow: `admin.lessons.edit|update|destroy`) and `admin.courses.lessons.reorder` (POST, body `lesson_ids[]` in the new order).

**Rules:**
- **Form fields:** `title` (required, max 150), `youtube_url` (nullable), `video_duration_seconds` (integer 1..86400; required when `youtube_url` is filled and the Data API returned no duration), `notes_text` (nullable, max 50000), `notes_pdf` (nullable, mimetypes:application/pdf, max 20480), `remove_pdf` (boolean).
- **Video check:** `youtube_url` must parse to an ID, or the error is "Paste a YouTube video link (youtube.com/watch, youtu.be or shorts)". `VideoLookupException` messages become `youtube_url` errors.
- **Duration:** if the Data API gives one, it wins over the form value.
- **Position:** a new lesson gets `max(position) + 1`. Reorder rewrites positions 1..n and must contain exactly the course's lesson IDs; anything else → 422.
- **Changing the video:** if the video ID changes, reset `watched_intervals`, `watched_seconds` and `percent_watched` on `lesson_progress` rows where `completed_at` is null. Completed rows stay completed.
- **Deleting:** removes the lesson, its progress rows (cascade) and its PDF file.
- **Editor UI:** when the URL field changes, `youtube-duration.js` loads a hidden IFrame player (`https://www.youtube.com/iframe_api`). On `onReady` it writes `getDuration()` (rounded) into the hidden `video_duration_seconds` input and shows a preview with the length. The submit button is disabled while a pasted link's duration is still loading.

- [ ] **Step 1: Write the failing tests**

```php
beforeEach(function () {
    Http::fake(['www.youtube.com/oembed*' => Http::response(['title' => 'Video T', 'thumbnail_url' => 'https://i.ytimg.com/t.jpg'])]);
    $this->course = Course::factory()->create();
    $this->admin = User::factory()->deptAdmin($this->course->department)->create();
});

it('adds a video lesson with title, thumbnail and duration', function () {
    $this->actingAs($this->admin)->post(route('admin.courses.lessons.store', $this->course), [
        'title' => 'Intro', 'youtube_url' => 'https://youtu.be/dQw4w9WgXcQ?t=5', 'video_duration_seconds' => 212,
    ])->assertRedirect(route('admin.courses.edit', $this->course));
    expect($this->course->lessons()->first())
        ->youtube_video_id->toBe('dQw4w9WgXcQ')->video_title->toBe('Video T')->video_duration_seconds->toBe(212)->position->toBe(1);
});

it('rejects bad links, private videos and missing duration', function () {
    $post = fn (array $d) => $this->actingAs($this->admin)->post(route('admin.courses.lessons.store', $this->course), ['title' => 'L'] + $d);
    $post(['youtube_url' => 'https://vimeo.com/1', 'video_duration_seconds' => 10])->assertSessionHasErrors('youtube_url');
    $post(['youtube_url' => 'https://youtu.be/dQw4w9WgXcQ'])->assertSessionHasErrors('video_duration_seconds');
    Http::fake(['www.youtube.com/oembed*' => Http::response('', 401)]);
    $post(['youtube_url' => 'https://youtu.be/aaaaaaaaaaa', 'video_duration_seconds' => 10])->assertSessionHasErrors(['youtube_url' => 'private']);
});

it('stores notes and a private pdf, and deletes the pdf with the lesson', function () {
    Storage::fake('local');
    $this->actingAs($this->admin)->post(route('admin.courses.lessons.store', $this->course), [
        'title' => 'Reading', 'notes_text' => '# Heading', 'notes_pdf' => UploadedFile::fake()->create('n.pdf', 100, 'application/pdf'),
    ])->assertRedirect();
    $lesson = $this->course->lessons()->first();
    Storage::disk('local')->assertExists($lesson->notes_pdf_path);
    $this->actingAs($this->admin)->delete(route('admin.lessons.destroy', $lesson))->assertRedirect();
    Storage::disk('local')->assertMissing($lesson->notes_pdf_path);
    $this->actingAs($this->admin)->post(route('admin.courses.lessons.store', $this->course), ['title' => 'X', 'notes_pdf' => UploadedFile::fake()->create('a.exe', 10, 'application/x-msdownload')])->assertSessionHasErrors('notes_pdf');
});

it('reorders lessons and rejects foreign ids', function () {
    [$a, $b] = Lesson::factory()->for($this->course)->count(2)->sequence(['position' => 1], ['position' => 2])->create();
    $foreign = Lesson::factory()->create();
    $this->actingAs($this->admin)->post(route('admin.courses.lessons.reorder', $this->course), ['lesson_ids' => [$b->id, $foreign->id]])->assertStatus(422);
    $this->actingAs($this->admin)->post(route('admin.courses.lessons.reorder', $this->course), ['lesson_ids' => [$b->id, $a->id]])->assertRedirect();
    expect($this->course->lessons()->pluck('id')->all())->toBe([$b->id, $a->id]);
});

it('resets unfinished progress when the video changes', function () {
    $lesson = Lesson::factory()->for($this->course)->video(300)->create();
    $done = LessonProgress::factory()->for($lesson)->create(['watched_seconds' => 290, 'percent_watched' => 96, 'completed_at' => now()]);
    $partial = LessonProgress::factory()->for($lesson)->create(['watched_seconds' => 60, 'percent_watched' => 20, 'watched_intervals' => [[0, 60]]]);
    $this->actingAs($this->admin)->put(route('admin.lessons.update', $lesson), ['title' => 'New', 'youtube_url' => 'https://youtu.be/bbbbbbbbbbb', 'video_duration_seconds' => 100]);
    expect($partial->fresh()->watched_seconds)->toBe(0)->and($done->fresh()->completed_at)->not->toBeNull();
});

it('forbids lesson changes on another department course', function () {
    $foreign = Lesson::factory()->create();
    $this->actingAs($this->admin)->put(route('admin.lessons.update', $foreign), ['title' => 'X'])->assertForbidden();
    $this->actingAs($this->admin)->delete(route('admin.lessons.destroy', $foreign))->assertForbidden();
});
```

Add `LessonProgress::factory()` (state: an enrollment for a fresh student in the lesson's course) to Task 1's factories if it's missing.

- [ ] **Step 2: Run the tests to make sure they fail.** Run `php artisan test --filter=LessonManagementTest`. Expected: FAIL.
- [ ] **Step 3: Implement the controller, request, views and the duration helper as described in the rules above.**
- [ ] **Step 4: Run the tests to make sure they pass, then build.** Run `php artisan test` then `npm run build`. Expected: all pass and the build succeeds.
- [ ] **Step 5: Commit.** `git commit -m "feat(courses): lesson editor with youtube validation, notes, pdf and ordering"`

---

### Task 5: Catalogue, enrolment and the student course page

**Files:**
- Create: `app/Http/Controllers/Student/{CatalogueController,EnrollmentController}.php`, `resources/views/student/catalogue/index.blade.php`, `resources/views/student/courses/{index,show}.blade.php`, `resources/views/components/course-card.blade.php`
- Modify: `routes/web.php` (in the existing `student.` group), `resources/views/layouts/navigation.blade.php` (for students: **Browse courses** with icon `book`, **My courses** with icon `cap`)
- Test: `tests/Feature/Courses/CatalogueAndEnrolmentTest.php`

**Interfaces:**
- **Consumes:** `Course::scopeCatalogue`, `Course::isOpenForEnrolment`, `Enrollment::completedLessonCount`.
- **Produces:**
  - **Routes:** `student.catalogue` (GET, `?department=ID&q=text`), `student.courses.enroll` (POST `{course:slug}`), `student.courses.index` (my courses), `student.courses.show` (GET `{course:slug}`)
  - **Helper:** `Enrollment::forStudentOrFail(User $u, Course $c): Enrollment`, which aborts 404 when the student isn't enrolled or the course is a draft. Task 6 uses it.

**Rules:**
- **Catalogue:** `Course::catalogue()`, with a department filter and a title search (`like %q%`, `q` max 100), paginated 12 per page. Each card shows the cover, department badge, title, lesson count and an **Enrol** or **Continue** button.
- **Enrolling:**
  - Only when `isOpenForEnrolment()`, otherwise 404.
  - It's idempotent: `firstOrCreate` with `enrolled_at = now()`.
  - It redirects to `student.courses.show`.
- **Course page:** a student who isn't enrolled sees an overview and the Enrol button, only if the course is open for enrolment, otherwise 404. An enrolled student sees:
  - the lesson list with per-lesson status (done, percent, not started)
  - a progress bar (`completedLessonCount / lessons count`)
  - a "Continue" button to the first incomplete lesson
  - a "Quiz unlocks when all lessons are complete" placeholder card
- **Access when closed:** an enrolled student can still open an archived course, or one from an inactive department. A draft course → 404 for everyone except staff (staff use the admin screens).
- **My courses:** the enrolled courses with progress, in progress first.

- [ ] **Step 1: Write the failing tests**

```php
beforeEach(fn () => $this->student = User::factory()->create());

it('shows the catalogue with filters and search', function () {
    $d = Department::factory()->create(['name' => 'Anatomy']);
    Course::factory()->for($d)->published()->create(['title' => 'Bones Basics']);
    Course::factory()->published()->create(['title' => 'Heart Health']);
    Course::factory()->for($d)->create(['title' => 'Draft Course']);
    $this->actingAs($this->student)->get(route('student.catalogue'))->assertSee('Bones Basics')->assertSee('Heart Health')->assertDontSee('Draft Course');
    $this->actingAs($this->student)->get(route('student.catalogue', ['department' => $d->id]))->assertSee('Bones Basics')->assertDontSee('Heart Health');
    $this->actingAs($this->student)->get(route('student.catalogue', ['q' => 'heart']))->assertSee('Heart Health')->assertDontSee('Bones Basics');
});

it('enrols once and redirects to the course page', function () {
    $c = Course::factory()->published()->create();
    $this->actingAs($this->student)->post(route('student.courses.enroll', $c))->assertRedirect(route('student.courses.show', $c));
    $this->actingAs($this->student)->post(route('student.courses.enroll', $c));
    expect(Enrollment::where('user_id', $this->student->id)->count())->toBe(1);
});

it('refuses enrolment in closed courses', function (array $course, array $dept) {
    $c = Course::factory()->for(Department::factory()->create($dept))->create($course);
    $this->actingAs($this->student)->post(route('student.courses.enroll', $c))->assertNotFound();
})->with([
    'draft' => [['status' => 'draft'], []],
    'archived' => [['status' => 'archived'], []],
    'inactive department' => [['status' => 'published'], ['active' => false]],
]);

it('lets enrolled students keep studying an archived course', function () {
    $c = Course::factory()->published()->create();
    Enrollment::factory()->for($this->student)->for($c)->create();
    $c->update(['status' => 'archived']);
    $this->actingAs($this->student)->get(route('student.courses.show', $c))->assertOk();
    $this->actingAs(User::factory()->create())->get(route('student.courses.show', $c))->assertNotFound();
});

it('shows lesson progress on the course page and in my courses', function () {
    $c = Course::factory()->published()->create(['title' => 'Course A']);
    [$l1] = Lesson::factory()->for($c)->video(100)->count(2)->sequence(['position' => 1], ['position' => 2])->create();
    $e = Enrollment::factory()->for($this->student)->for($c)->create();
    LessonProgress::factory()->for($e)->for($l1)->create(['percent_watched' => 100, 'completed_at' => now()]);
    $this->actingAs($this->student)->get(route('student.courses.show', $c))->assertSee('1 of 2 lessons');
    $this->actingAs($this->student)->get(route('student.courses.index'))->assertSee('Course A')->assertSee('50%');
});

it('keeps staff out of student routes', function () {
    $this->actingAs(User::factory()->superAdmin()->create())->get(route('student.catalogue'))->assertForbidden();
});
```

- [ ] **Step 2: Run the tests to make sure they fail.** Run `php artisan test --filter=CatalogueAndEnrolmentTest`. Expected: FAIL.
- [ ] **Step 3: Implement the controllers, views (using the `x-course-card` component, `card`, `badge-*` and the progress-bar styles from the design system) and nav links.**
- [ ] **Step 4: Run the tests to make sure they pass, then build.** Run `php artisan test` then `npm run build`. Expected: all pass.
- [ ] **Step 5: Commit.** `git commit -m "feat(courses): catalogue, enrolment, my courses and course page"`

---

### Task 6: Lesson player and watch tracking

**Files:**
- Create: `app/Services/WatchTracker.php`, `app/Http/Controllers/Student/LessonPlayerController.php`, `app/Http/Controllers/LessonNotesController.php`, `resources/views/student/lessons/show.blade.php`, `resources/js/watch-tracker.js`
- Modify: `routes/web.php`, `app/Providers/AppServiceProvider.php` (define `RateLimiter::for('heartbeat', fn ($r) => Limit::perMinute(30)->by($r->user()->id))`), `config/app.php` or `config/services.php` (`'watch' => ['heartbeat_seconds' => env('WATCH_HEARTBEAT_SECONDS', 15)]`), `.env.example`, `resources/js/app.js`
- Test: `tests/Unit/WatchTrackerMergeTest.php`, `tests/Feature/Courses/WatchTrackingTest.php`

**Interfaces:**
- **Consumes:** `Enrollment::forStudentOrFail`, `Course::requiredWatchPercent`.
- **Produces:**
  - `WatchTracker::merge(array $intervals): array`, a static, pure function taking and returning `[[int start, int end], …]` sorted and non-overlapping
  - `WatchTracker::total(array $merged): int`
  - `WatchTracker::record(LessonProgress $p, array $intervals, CarbonInterface $now): RecordResult`, which throws `ImplausibleProgressException`
  - `WatchTracker::markRead(LessonProgress $p): void` (lessons without a video only)
  - `WatchTracker::refreshCourseCompletion(Enrollment $e): void`
  - **Routes:** `student.lessons.show` (GET `{lesson}`), `student.lessons.progress` (POST `{lesson}`, `throttle:heartbeat`, JSON `{intervals: [[s, e], …]}`), `student.lessons.read` (POST `{lesson}`), `lessons.notes` (GET `{lesson}`, for staff who can update the course or enrolled students)

**Algorithms:**
- **merge:** round each bound to the nearest int and drop pairs where `end <= start`. Sort by start, then join pairs where `next.start <= current.end + 1`.
- **record:**
  1. If the lesson has no video, throw `ImplausibleProgressException`, which the controller turns into a 422.
  2. Clamp each incoming bound to `[0, duration]`.
  3. `$before = total(stored)`, `$merged = merge(stored + incoming)`, `$after = total($merged)`.
  4. `$elapsed = $now->diffInSeconds(last_heartbeat_at ?? created_at)`.
  5. If `$after - $before > 2 * $elapsed + 5`, throw `ImplausibleProgressException` and save nothing.
  6. Otherwise save `watched_intervals = $merged`, `watched_seconds = $after`, `percent_watched = min(100, intdiv($after * 100, duration))` and `last_heartbeat_at = $now`.
  7. If it isn't complete yet and `percent_watched >= requiredWatchPercent()`, set `completed_at = $now` and call `refreshCourseCompletion`.
- **refreshCourseCompletion:** if `completed_lessons_at` is null and every lesson in the course has a progress row with `completed_at`, set it to now.
- **Opening the lesson page:** the controller does `firstOrCreate` on the progress row with `last_heartbeat_at = now()` on create; on later opens it sets `last_heartbeat_at = now()` only when the row isn't complete. If `requiredWatchPercent()` is 0 and the lesson has a video, opening completes it.
- **Heartbeat validation:** `intervals` is a required array, max 50 items. Each item is an array of exactly 2 numbers ≥ 0, with the second number bigger than the first.

**Player UI (`show.blade.php` + `watch-tracker.js`):**
- **Layout:** a 16:9 player, the lesson title, a progress bar showing `percent_watched` against the required %, notes HTML, the PDF download link, the course's lesson list on the side, and Previous/Next.
- **Recording:** `watch-tracker.js` creates the player with `playerVars: {rel: 0, modestbranding: 1}`. While the state is PLAYING it samples `getCurrentTime()` every second. When the jump from the previous sample is between 0 and 3 seconds it extends the current interval; otherwise it starts a new one. Unsent intervals are buffered.
- **Sending:** every `heartbeat_seconds`, on PAUSED, on ENDED and on `visibilitychange`→hidden. It sends `fetch(POST, {intervals}, X-CSRF-TOKEN, keepalive: true)` and clears the buffer on 2xx. On 422 it drops the buffer. Otherwise it keeps the buffer and retries.
- **Response JSON:** `{percent, completed, course_completed}`. The page updates its bar live and shows a "Lesson complete ✓" toast.
- **Lessons without a video:** notes plus a **Mark as read** button that posts to `student.lessons.read`.

- [ ] **Step 1: Write the failing tests**

```php
// tests/Unit/WatchTrackerMergeTest.php
it('merges overlapping, adjacent and unordered intervals', function () {
    expect(WatchTracker::merge([[10, 20], [0, 5], [5.4, 9.6], [18, 30], [40, 40]]))->toBe([[0, 30]]);
    expect(WatchTracker::merge([[0, 10], [50, 60]]))->toBe([[0, 10], [50, 60]])
        ->and(WatchTracker::total([[0, 10], [50, 60]]))->toBe(20);
});

// tests/Feature/Courses/WatchTrackingTest.php
beforeEach(function () {
    $this->dept = Department::factory()->create(['default_watch_percent' => 80]);
    $this->course = Course::factory()->for($this->dept)->published()->create();
    $this->lesson = Lesson::factory()->for($this->course)->video(100)->create(['position' => 1]);
    $this->student = User::factory()->create();
    $this->enrollment = Enrollment::factory()->for($this->student)->for($this->course)->create();
    $this->travelTo(now()->startOfMinute());
    $this->actingAs($this->student)->get(route('student.lessons.show', $this->lesson))->assertOk();
});

$beat = fn (array $intervals) => test()->actingAs(test()->student)->postJson(route('student.lessons.progress', test()->lesson), ['intervals' => $intervals]);

it('counts only unique seconds played, ignoring seeks and replays', function () use ($beat) {
    $this->travel(30)->seconds();
    $beat([[0, 20], [0, 20], [90, 95]])->assertOk()->assertJson(['percent' => 25, 'completed' => false]);
    expect($this->enrollment->progressFor($this->lesson)->watched_seconds)->toBe(25);
});

it('rejects a heartbeat claiming more than 2x real time and saves nothing', function () use ($beat) {
    $this->travel(10)->seconds();
    $beat([[0, 100]])->assertStatus(422);
    expect($this->enrollment->progressFor($this->lesson)->watched_seconds)->toBe(0);
    $beat([[0, 25]])->assertOk();   // 25 <= 2*10+5
});

it('completes the lesson at the required percent and the course when all lessons are done', function () use ($beat) {
    foreach ([[0, 40], [40, 80]] as $chunk) { $this->travel(40)->seconds(); $res = $beat([$chunk]); }
    $res->assertJson(['percent' => 80, 'completed' => true, 'course_completed' => true]);
    expect($this->enrollment->fresh()->completed_lessons_at)->not->toBeNull();
});

it('caps at the video length and keeps completion when the percent is raised later', function () use ($beat) {
    $this->travel(120)->seconds();
    $beat([[0, 500]])->assertJson(['percent' => 100, 'completed' => true]);
    $this->course->update(['watch_percent' => 100]);
    $this->lesson->update(['video_duration_seconds' => 1000]);
    $this->travel(60)->seconds();
    $beat([[100, 110]])->assertJson(['completed' => true]);
});

it('keeps course completion when a lesson is added afterwards', function () use ($beat) {
    $this->travel(120)->seconds();
    $beat([[0, 100]]);
    Lesson::factory()->for($this->course)->video(50)->create(['position' => 2]);
    expect($this->enrollment->fresh()->completed_lessons_at)->not->toBeNull();
});

it('completes text lessons with mark as read only', function () use ($beat) {
    $text = Lesson::factory()->for($this->course)->textOnly()->create(['position' => 2]);
    $this->actingAs($this->student)->get(route('student.lessons.show', $text))->assertOk();
    $this->actingAs($this->student)->postJson(route('student.lessons.progress', $text), ['intervals' => [[0, 5]]])->assertStatus(422);
    $this->actingAs($this->student)->post(route('student.lessons.read', $text))->assertRedirect();
    expect($this->enrollment->progressFor($text)->completed_at)->not->toBeNull();
});

it('blocks lessons of courses the student is not enrolled in, and drafts', function () {
    $other = Lesson::factory()->for(Course::factory()->published()->create())->video()->create();
    $this->actingAs($this->student)->get(route('student.lessons.show', $other))->assertNotFound();
    $this->actingAs($this->student)->postJson(route('student.lessons.progress', $other), ['intervals' => [[0, 5]]])->assertNotFound();
    $this->course->update(['status' => 'draft']);
    $this->actingAs($this->student)->get(route('student.lessons.show', $this->lesson))->assertNotFound();
});

it('validates heartbeat payloads', function () use ($beat) {
    $beat([[5, 2]])->assertStatus(422);
    $beat(array_fill(0, 51, [0, 1]))->assertStatus(422);
    $beat('nope')->assertStatus(422);
});

it('serves notes pdfs only to enrolled students and course staff', function () {
    Storage::fake('local');
    Storage::disk('local')->put('lesson-notes/n.pdf', '%PDF-1.4');
    $this->lesson->update(['notes_pdf_path' => 'lesson-notes/n.pdf']);
    $this->actingAs($this->student)->get(route('lessons.notes', $this->lesson))->assertOk();
    $this->actingAs(User::factory()->create())->get(route('lessons.notes', $this->lesson))->assertNotFound();
    $this->actingAs(User::factory()->deptAdmin($this->dept)->create())->get(route('lessons.notes', $this->lesson))->assertOk();
    $this->actingAs(User::factory()->deptAdmin(Department::factory()->create())->create())->get(route('lessons.notes', $this->lesson))->assertForbidden();
});
```

- [ ] **Step 2: Run the tests to make sure they fail.** Run `php artisan test --filter="WatchTracker"`. Expected: FAIL.
- [ ] **Step 3: Implement the service, controllers, rate limiter, view and JS as described above.**
- [ ] **Step 4: Run the tests to make sure they pass, then build.** Run `php artisan test` then `npm run build`. Expected: all pass.
- [ ] **Step 5: Commit.** `git commit -m "feat(courses): lesson player with server-side watch tracking and completion"`

---

### Task 7: Dashboards, navigation, sample data and docs

**Files:**
- Modify: `resources/views/student/dashboard.blade.php` (real counts for in progress and completed, and the "My courses" list using `x-course-card` with progress; certificates stay 0), `resources/views/admin/dashboard.blade.php` (a **Courses** stat card scoped like the course list, and remove "Courses & video lessons" from "Coming next"), `database/seeders/DatabaseSeeder.php`, `docs/superpowers/phase1-followups.md` (add a "Phase 2 decisions" section)
- Test: `tests/Feature/Courses/DashboardTest.php`

**Rules:**
- **Student "in progress":** enrolled courses with `completed_lessons_at` null.
- **Student "completed":** enrolled courses with `completed_lessons_at` set.
- **Seeder** (idempotent, using `firstOrCreate` by slug or title):
  - PHAR gets a published course "Foundations of Pharmacology" with 3 lessons: 2 video lessons and 1 text lesson with Markdown notes. The faculty member is assigned.
  - ANAT gets a draft course "Introduction to Anatomy" with 1 lesson.
  - Video lessons use public YouTube IDs with their known durations.
  - The seeder makes no network calls. A comment says to re-save a lesson in the editor to refresh its title, thumbnail and length.
  - `student01` is enrolled in the PHAR course.
- **Docs:** record these rulings:
  - Markdown notes
  - up/down reordering instead of drag
  - the video re-check job deferred to Phase 5
  - a changed video resetting unfinished progress
  - text lessons using Mark as read

- [ ] **Step 1: Write the failing tests**

```php
it('shows a student their courses and counts', function () {
    $s = User::factory()->create();
    $c = Course::factory()->published()->create(['title' => 'Course A']);
    Enrollment::factory()->for($s)->for($c)->create();
    Enrollment::factory()->for($s)->for(Course::factory()->published()->create(['title' => 'Course B']))->create(['completed_lessons_at' => now()]);
    $this->actingAs($s)->get(route('student.dashboard'))->assertSee('Course A')->assertSee('Course B')->assertSeeInOrder(['1', 'Courses in progress'])->assertSeeInOrder(['1', 'Courses completed']);
});

it('shows staff a scoped course count', function () {
    $d = Department::factory()->create();
    Course::factory()->for($d)->count(2)->create();
    Course::factory()->create();
    $this->actingAs(User::factory()->deptAdmin($d)->create())->get(route('admin.dashboard'))->assertSeeInOrder(['2', 'Courses']);
});

it('seeds sample courses without network access', function () {
    $this->seed();
    expect(Course::count())->toBe(2)->and(Lesson::count())->toBe(4)->and(Enrollment::count())->toBe(1);
});
```

- [ ] **Step 2: Run the tests to make sure they fail.** Run `php artisan test --filter=DashboardTest`. Expected: FAIL.
- [ ] **Step 3: Implement the dashboard queries, seeder and docs.**
- [ ] **Step 4: Run the tests to make sure they pass, then build and reseed.** Run `php artisan test`, `npm run build`, then `php artisan migrate:fresh --seed` on the dev database. Expected: all pass, and the seeded PHAR course plays in the browser for `student01@college.test`.
- [ ] **Step 5: Commit.** `git commit -m "feat(courses): dashboards, sample courses and phase 2 notes"`
