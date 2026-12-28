<?php

use App\Models\Certificate;
use App\Models\Course;
use App\Models\Department;
use App\Models\Lesson;
use App\Models\User;
use App\Services\PublicCatalogue;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

function liveCourse(string $title, ?Department $dept = null, array $attributes = []): Course
{
    return Course::factory()->published()->create([
        'title' => $title,
        'department_id' => ($dept ?? Department::factory()->create())->id,
        ...$attributes,
    ]);
}

/** The HTML of one page section, by the id of its <section>. */
function homeSection(string $html, string $id): string
{
    preg_match('/<section id="'.$id.'".*?<\/section>/s', $html, $m);

    return $m[0] ?? '';
}

it('shows published courses with their department, teachers, lessons and video length', function () {
    $dept = Department::factory()->create(['name' => 'Pharmacology', 'code' => 'PHAR']);
    $course = liveCourse('Clinical Pharmacology Basics', $dept);
    Lesson::factory()->for($course)->video(3000)->create();
    Lesson::factory()->for($course)->video(1800)->create();
    foreach (['Asha Verma', 'Bina Rao', 'Chitra Nair'] as $name) {
        $course->faculty()->attach(User::factory()->faculty($dept)->create(['name' => $name]));
    }

    $this->get('/')->assertOk()
        ->assertSee('Clinical Pharmacology Basics')
        ->assertSee('Pharmacology')
        ->assertSee('Asha Verma, Bina Rao +1')
        ->assertSee('2 lessons')
        ->assertSee('1 h 20 m')
        ->assertDontSee('Chitra Nair');
});

it('leaves out teachers who are disabled or have moved to another department', function () {
    $dept = Department::factory()->create();
    $course = liveCourse('Anatomy', $dept);
    $course->faculty()->attach(User::factory()->faculty($dept)->disabled()->create(['name' => 'Gone Teacher']));
    $course->faculty()->attach(User::factory()->faculty(Department::factory()->create())->create(['name' => 'Moved Teacher']));

    $this->get('/')->assertSee('Anatomy')->assertDontSee('Gone Teacher')->assertDontSee('Moved Teacher');
});

it('never shows drafts, archived courses or courses of inactive departments', function () {
    liveCourse('Visible course');
    Course::factory()->create(['title' => 'Secret draft']);
    Course::factory()->create(['title' => 'Old archived', 'status' => 'archived', 'published_at' => now()]);
    liveCourse('Closed course', Department::factory()->create(['active' => false, 'name' => 'Closed department']));
    Department::factory()->create(['name' => 'Empty department']);

    foreach (['/', '/?q=c', '/?q=Secret'] as $url) {
        $this->get($url)->assertOk()
            ->assertDontSee('Secret draft')->assertDontSee('Old archived')
            ->assertDontSee('Closed course')->assertDontSee('Closed department')
            ->assertDontSee('Empty department');
    }
});

it('marks only courses published in the last 30 days as new', function () {
    liveCourse('Fresh course', null, ['published_at' => now()->subDays(2)]);
    liveCourse('Stale course', null, ['published_at' => now()->subDays(31)]);

    $html = $this->get('/')->assertOk()->getContent();
    $added = homeSection($html, 'just-added');

    expect($added)->toContain('Fresh course')->toContain('NEW')->toContain('2 days ago')->not->toContain('Stale course');
    expect(substr_count(homeSection($html, 'courses'), 'NEW ·'))->toBe(1);
});

it('shows at most six just added courses, newest first, and hides the section when none are new', function () {
    liveCourse('Ancient', null, ['published_at' => now()->subYear()]);
    expect($this->get('/')->getContent())->not->toContain('id="just-added"');

    cache()->flush();
    foreach (range(1, 7) as $days) {
        liveCourse("Recent {$days}", null, ['published_at' => now()->subDays($days)]);
    }

    expect(app(PublicCatalogue::class)->justAdded()->pluck('title')->all())
        ->toBe(['Recent 1', 'Recent 2', 'Recent 3', 'Recent 4', 'Recent 5', 'Recent 6']);
});

it('lists departments with published and new course counts, linking to the filtered list', function () {
    $dept = Department::factory()->create(['name' => 'Anatomy', 'code' => 'ANAT']);
    liveCourse('Heart', $dept);
    liveCourse('Bones', $dept, ['published_at' => now()->subYear()]);

    $section = homeSection($this->get('/')->getContent(), 'departments');

    expect($section)->toContain('Anatomy')->toContain('2 courses')->toContain('1 new')
        ->toContain('href="'.route('home', ['department' => 'ANAT']).'#courses"');
});

it('filters the course list by department code', function () {
    $anat = Department::factory()->create(['code' => 'ANAT']);
    liveCourse('Heart', $anat);
    liveCourse('Drugs', Department::factory()->create(['code' => 'PHAR']));

    $list = homeSection($this->get('/?department=ANAT')->assertOk()->getContent(), 'courses');
    expect($list)->toContain('Heart')->not->toContain('Drugs');

    $list = homeSection($this->get('/?department=NOPE')->assertOk()->getContent(), 'courses');
    expect($list)->not->toContain('Heart')->toContain('No courses match');
});

it('searches titles and descriptions, taking wildcards and quotes literally', function () {
    liveCourse('Score 100% guide', null, ['description' => 'plain']);
    liveCourse('Snake_case naming', null, ['description' => 'plain']);
    liveCourse("Alzheimer's care", null, ['description' => 'plain']);
    liveCourse('Unrelated', null, ['description' => 'covers enzymes']);

    $list = fn (string $q) => homeSection($this->get('/?q='.urlencode($q))->assertOk()->getContent(), 'courses');

    expect($list('100%'))->toContain('Score 100% guide')->not->toContain('Unrelated');
    expect($list('%'))->toContain('Score 100% guide')->not->toContain('Snake_case')->not->toContain('Unrelated');
    expect($list('_'))->toContain('Snake_case naming')->not->toContain('Unrelated')->not->toContain('Score 100%');
    expect($list("'"))->toContain('Alzheimer&#039;s care')->not->toContain('Unrelated');
    expect($list('  enzymes  '))->toContain('Unrelated')->not->toContain('Snake_case');
    expect($list('\\'))->toContain('No courses match');
});

it('cuts a long search to 100 characters and survives array input', function () {
    $title = str_repeat('a', 100);
    liveCourse($title);

    $this->get('/?q='.str_repeat('a', 500))->assertOk()->assertSee($title);
    $this->get('/?q[]=x&department[]=y&page[]=2')->assertOk()->assertSee($title);
});

it('pages the list twelve at a time and keeps the filters in the links', function () {
    $dept = Department::factory()->create(['code' => 'ANAT']);
    foreach (range(10, 22) as $i) {
        liveCourse("Paged {$i}", $dept, ['published_at' => now()->subYear()]);
    }

    $list = homeSection($this->get('/?department=ANAT&q=Paged')->getContent(), 'courses');
    expect($list)->toContain('Paged 21')->not->toContain('Paged 22')
        ->toContain('department=ANAT')->toContain('q=Paged')->toContain('page=2');

    expect(homeSection($this->get('/?page=2')->getContent(), 'courses'))->toContain('Paged 22')->not->toContain('Paged 10');
});

it('counts published courses, active departments, unrevoked certificates and new courses', function () {
    $dept = Department::factory()->create();
    $a = liveCourse('One', $dept);
    liveCourse('Two', $dept, ['published_at' => now()->subYear()]);
    Course::factory()->create(['department_id' => $dept->id]);
    Department::factory()->create(['active' => false]);
    Certificate::factory()->create(['course_id' => $a->id]);
    Certificate::factory()->revoked()->create(['course_id' => $a->id]);

    expect(app(PublicCatalogue::class)->stats())
        ->toBe(['courses' => 2, 'departments' => 1, 'certificates' => 1, 'new_this_month' => 1]);

    $this->get('/')->assertSee('1 new course this month');
});

it('shows a coming soon state with a log in button when nothing is published', function () {
    $html = $this->get('/')->assertOk()->getContent();

    expect($html)->toContain('Courses are coming soon')
        ->not->toContain('id="just-added"')
        ->not->toContain('id="departments"')
        ->not->toContain('new course');
    expect(homeSection($html, 'courses'))->toContain('href="'.route('login').'"');
});

it('has search and certificate verification forms that work without JavaScript', function () {
    $html = $this->get('/')->getContent();

    expect($html)->toMatch('#<form method="GET" action="'.preg_quote(route('home'), '#').'\#courses" role="search"#')
        ->toContain('name="q"')
        ->toContain('action="'.route('verify.index').'"')
        ->toContain('name="number"');
});

it('brings a guest who picks a course to it after logging in', function () {
    $course = liveCourse('Heart');
    $url = route('student.courses.show', $course);
    $this->get('/')->assertSee('href="'.route('courses.preview', $course).'"', false);

    $this->get($url)->assertRedirect(route('login'));
    $student = User::factory()->student()->create();
    $this->post('/login', ['email' => $student->email, 'password' => 'password'])->assertRedirect($url);
});

it('links a student to the course preview and staff to their dashboard', function () {
    $course = liveCourse('Heart');
    $url = 'href="'.route('courses.preview', $course).'"';

    $this->actingAs(User::factory()->student()->create())->get('/')->assertSee($url, false);

    $html = $this->actingAs(User::factory()->superAdmin()->create())->get('/')->assertOk()->getContent();
    expect($html)->not->toContain($url);
    expect(homeSection($html, 'courses'))->toContain('href="'.route('dashboard').'"');
});

it('keeps the publish date from the first publication', function () {
    $dept = Department::factory()->create();
    $course = Course::factory()->create(['department_id' => $dept->id]);
    Lesson::factory()->for($course)->create();
    expect($course->published_at)->toBeNull();

    $this->actingAs(User::factory()->deptAdmin($dept)->create());
    $this->post(route('admin.courses.publish', $course))->assertRedirect();
    $first = $course->fresh()->published_at;
    expect($first)->not->toBeNull();

    $this->travel(40)->days();
    $this->post(route('admin.courses.archive', $course));
    $this->post(route('admin.courses.unarchive', $course));
    expect($course->fresh()->published_at->equalTo($first))->toBeTrue();
});

it('has no inline handlers or unnonced scripts and does not query per course', function () {
    foreach (range(1, 12) as $i) {
        $dept = Department::factory()->create();
        $course = liveCourse("Course {$i}", $dept);
        Lesson::factory()->for($course)->create();
        $course->faculty()->attach(User::factory()->faculty($dept)->create());
    }

    DB::enableQueryLog();
    $html = $this->get('/')->assertOk()->getContent();
    expect(count(DB::getQueryLog()))->toBeLessThanOrEqual(15);

    expect($html)->not->toMatch('/\son[a-z]+\s*=\s*["\']/i')->not->toContain('javascript:')
        ->not->toMatch('/<script\b(?![^>]*\s(?:src|nonce)\s*=)[^>]*>/i');
});

it('backfills the publish date from the first publish audit entry, else the creation date', function () {
    $this->freezeSecond();
    $audited = liveCourse('Audited', null, ['created_at' => now()->subDays(200)]);
    $unaudited = liveCourse('Unaudited', null, ['created_at' => now()->subDays(100)]);
    $draft = Course::factory()->create();
    foreach ([['course.published', 150], ['course.published', 3], ['course.updated', 180]] as [$action, $days]) {
        DB::table('audit_logs')->insert(['action' => $action, 'subject_type' => Course::class,
            'subject_id' => $audited->id, 'created_at' => now()->subDays($days)]);
    }
    DB::table('courses')->update(['published_at' => null, 'updated_at' => now()]);

    (require database_path('migrations/2026_12_28_000200_add_published_at_to_courses.php'))->backfill();

    expect($audited->fresh()->published_at->equalTo(now()->subDays(150)))->toBeTrue()
        ->and($unaudited->fresh()->published_at->equalTo(now()->subDays(100)))->toBeTrue()
        ->and($draft->fresh()->published_at)->toBeNull()
        ->and(app(PublicCatalogue::class)->justAdded())->toBeEmpty();
});

it('drops an archived course or a closed department from the cached sections at once', function () {
    $course = liveCourse('Going away');
    $other = liveCourse('Closing down');
    expect(homeSection($this->get('/')->getContent(), 'just-added'))->toContain('Going away')->toContain('Closing down');

    $course->update(['status' => 'archived']);
    $html = $this->get('/')->getContent();
    expect(homeSection($html, 'just-added'))->not->toContain('Going away')->toContain('Closing down');
    expect($html)->not->toContain('Going away');

    $other->department->update(['active' => false]);
    expect($this->get('/')->getContent())->not->toContain('Closing down')->toContain('Courses are coming soon');
});

it('offers page one when the page is past the end', function () {
    liveCourse('Only one', Department::factory()->create(['code' => 'ANAT']));

    $list = homeSection($this->get('/?department=ANAT&page=99')->assertOk()->getContent(), 'courses');

    expect($list)->not->toContain('No courses match')->toContain('Back to page 1')
        ->toContain('href="'.route('home').'?department=ANAT&amp;page=1#courses"');
});

it('renders from a cache that serialises its values', function () {
    config(['cache.stores.array.serialize' => true]);
    Cache::purge('array');
    $course = liveCourse('Cached course');
    $course->faculty()->attach(User::factory()->faculty($course->department)->create(['name' => 'Cached Teacher']));

    $this->get('/')->assertOk();
    $html = $this->get('/')->assertOk()->getContent();

    expect(homeSection($html, 'just-added'))->toContain('Cached course')->toContain('Cached Teacher');
    expect(homeSection($html, 'departments'))->toContain($course->department->name);
});
