<?php

use App\Http\Controllers\Admin\AppearancePreviewController;
use App\Models\AuditLog;
use App\Models\Course;
use App\Models\Department;
use App\Models\Enrollment;
use App\Models\User;
use App\Support\Appearance\AppearanceDefaults;
use App\Support\Appearance\AppearanceStore;
use App\Support\Settings;
use App\Support\SettingsStore;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\View;

/** Saves a draft (the defaults with $changes merged in) and forgets the per-request caches. */
function previewDraft(array $changes = []): void
{
    Settings::set('appearance_draft', array_replace_recursive(AppearanceDefaults::defaults(), $changes));
    app()->forgetInstance(AppearanceStore::class);
    app()->forgetInstance(SettingsStore::class);
}

/** The text inside the page's first <style> element. */
function previewInlineCss(string $html): string
{
    expect(preg_match('#<style>(.*?)</style>#s', $html, $m))->toBe(1);

    return $m[1];
}

const PREVIEW_SCREENS = ['dashboard', 'login', 'course'];

it('shows each screen with the draft colours inline to a super admin', function (string $screen) {
    previewDraft([
        'colours' => ['primary' => '#123456'],
        'login' => ['welcome_heading' => 'Draft welcome heading'],
        'identity' => ['college_name' => 'Draft College Name'],
        'fonts' => ['body' => 'Poppins'],
        'announcement' => ['enabled' => true, 'text' => 'Draft announcement text'],
    ]);

    $response = $this->actingAs(User::factory()->superAdmin()->create())
        ->get(route('admin.appearance.preview', $screen))
        ->assertOk();

    $html = $response->getContent();
    expect(previewInlineCss($html))->toContain('--c-primary: 18 52 86;')
        ->and($html)->not->toContain(route('theme.css'))
        ->and($html)->toContain('Draft College Name')
        ->toContain('Draft announcement text')
        ->toContain('family=poppins');

    if ($screen === 'login') {
        expect($html)->toContain('Draft welcome heading');
    }
})->with(PREVIEW_SCREENS);

it('sends no-store, noindex and same-origin framing headers', function (string $screen) {
    $response = $this->actingAs(User::factory()->superAdmin()->create())
        ->get(route('admin.appearance.preview', $screen))
        ->assertOk()
        ->assertHeader('X-Frame-Options', 'SAMEORIGIN');

    expect($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and($response->headers->get('X-Robots-Tag'))->toContain('noindex');
})->with(PREVIEW_SCREENS);

it('uses sample data, never a real student', function (string $screen) {
    $department = Department::factory()->create();
    $student = User::factory()->student()->create(['name' => 'Realname Zebulon', 'department_id' => $department->id]);
    $course = Course::factory()->create(['department_id' => $department->id, 'title' => 'Real Course Quokka']);
    Enrollment::create(['user_id' => $student->id, 'course_id' => $course->id, 'enrolled_at' => now()]);
    $admin = User::factory()->superAdmin()->create(['name' => 'Admin Person Ximena']);

    $html = $this->actingAs($admin)->get(route('admin.appearance.preview', $screen))->assertOk()->getContent();

    expect($html)->not->toContain('Realname Zebulon')
        ->not->toContain('Real Course Quokka');
    if ($screen !== 'login') {
        // The student screens show the sample student, not the admin looking at them.
        expect($html)->toContain('Asha Sample')->not->toContain('Admin Person Ximena');
    }
})->with(PREVIEW_SCREENS);

it('shows the sample dashboard and course with the draft menu labels', function () {
    previewDraft(['menu_labels' => ['my_courses' => 'Draft learning', 'catalogue' => 'Draft shelf']]);
    $admin = User::factory()->superAdmin()->create();

    $dashboard = $this->actingAs($admin)->get(route('admin.appearance.preview', 'dashboard'))->getContent();
    expect($dashboard)->toContain('Draft learning')->toContain('Draft shelf')
        ->and(substr_count($dashboard, 'class="card flex flex-col overflow-hidden"'))->toBe(2);

    $course = $this->get(route('admin.appearance.preview', 'course'))->getContent();
    expect($course)->toContain('Draft learning')
        ->and(substr_count($course, 'data-preview-lesson'))->toBe(3);
});

it('refuses everyone but the super admin', function () {
    $department = Department::factory()->create();
    foreach ([User::factory()->deptAdmin($department)->create(), User::factory()->faculty($department)->create(), User::factory()->student()->create()] as $user) {
        $this->actingAs($user)->get(route('admin.appearance.preview', 'dashboard'))->assertForbidden();
    }
    auth()->logout();
    $this->get(route('admin.appearance.preview', 'login'))->assertRedirect('/login');
});

it('404s an unknown screen', function () {
    $this->actingAs(User::factory()->superAdmin()->create())
        ->get('/admin/appearance/preview/settings')
        ->assertNotFound();
});

it('keeps the inline CSS inside its style element even with a hostile stored draft', function () {
    // Bypasses the form validation: the stored draft itself is hostile.
    Settings::set('appearance_draft', [
        'colours' => ['primary' => '#fff</style><script>alert(1)</script>', 'ink' => '#000;}body{display:none'],
        'fonts' => ['body' => 'Inter"</style><script>x()</script>', 'heading' => "Outfit'; }", 'size' => '</style>'],
    ]);
    app()->forgetInstance(SettingsStore::class);
    app()->forgetInstance(AppearanceStore::class);

    $html = $this->actingAs(User::factory()->superAdmin()->create())
        ->get(route('admin.appearance.preview', 'dashboard'))->assertOk()->getContent();

    $css = previewInlineCss($html);
    expect($css)->toMatch('/^[:a-z0-9{}\-; "\n]+$/i')
        ->and($html)->not->toContain('<script>alert(1)')
        ->not->toContain('<script>x()')
        ->and(substr_count($html, '<style>'))->toBe(substr_count($html, '</style>'));
});

it('never shows the draft on live pages, before or after a preview', function () {
    previewDraft(['colours' => ['primary' => '#123456'], 'login' => ['welcome_heading' => 'Draft welcome heading']]);
    $admin = User::factory()->superAdmin()->create();

    $this->get('/login')->assertOk()->assertDontSee('Draft welcome heading')->assertDontSee('18 52 86');

    $this->actingAs($admin)->get(route('admin.appearance.preview', 'login'))->assertOk();
    $this->get(route('admin.appearance.edit'))->assertOk()
        ->assertSee(route('theme.css'), false)
        ->assertDontSee('<style>:root', false);
    $this->get('/admin')->assertOk()->assertDontSee('<style>:root', false)->assertDontSee('18 52 86');

    auth()->logout();
    $this->get('/login')->assertOk()->assertDontSee('Draft welcome heading')->assertDontSee('<style>:root', false);
});

it('writes nothing and keeps the admin signed in as themselves', function () {
    previewDraft(['colours' => ['primary' => '#123456']]);
    $admin = User::factory()->superAdmin()->create();
    $users = User::count();
    $draft = Settings::get('appearance_draft');

    $this->actingAs($admin)->get(route('admin.appearance.edit'))->assertOk();
    foreach (PREVIEW_SCREENS as $screen) {
        $this->get(route('admin.appearance.preview', $screen))->assertOk();
    }

    expect(User::count())->toBe($users)
        ->and(Course::count())->toBe(0)
        ->and(Enrollment::count())->toBe(0)
        ->and(AuditLog::count())->toBe(0)
        ->and(Settings::get('appearance_draft'))->toEqual($draft)
        ->and(auth()->id())->toBe($admin->id)
        // The editor stays the page the session remembers (validation redirects go back there).
        ->and(session()->previousUrl())->toBe(route('admin.appearance.edit'));
});

it('puts the three screens and the device sizes on the edit page', function () {
    $html = $this->actingAs(User::factory()->superAdmin()->create())
        ->get(route('admin.appearance.edit'))->assertOk()->getContent();

    foreach (PREVIEW_SCREENS as $screen) {
        expect($html)->toContain(route('admin.appearance.preview', $screen));
    }
    expect($html)->toContain('1280')->toContain('768')->toContain('375');
});

it('puts the admin back when the sample student render throws', function () {
    $admin = User::factory()->superAdmin()->create();
    $this->actingAs($admin);
    $request = Request::create('/admin/appearance/preview/dashboard');
    $request->setUserResolver(fn () => Auth::user());

    $swap = new ReflectionMethod(AppearancePreviewController::class, 'asSampleStudent');
    $controller = app(AppearancePreviewController::class);

    expect(fn () => $swap->invoke($controller, $request, function () {
        expect(Auth::user()->name)->toBe('Asha Sample')->and(Auth::id())->toBeNull();

        throw new RuntimeException('render failed');
    }))->toThrow(RuntimeException::class, 'render failed');

    expect(Auth::user()->is($admin))->toBeTrue();
});

it('shows the live look and the admin again after a preview render fails', function () {
    previewDraft(['colours' => ['primary' => '#123456']]);
    $admin = User::factory()->superAdmin()->create();
    View::composer('admin.appearance.preview.dashboard', fn () => throw new RuntimeException('render failed'));

    $this->actingAs($admin)->get(route('admin.appearance.preview', 'dashboard'))->assertServerError();

    expect(auth()->id())->toBe($admin->id)
        ->and(app(AppearanceStore::class)->previewing())->toBeNull();
    $this->get('/admin')->assertOk()->assertDontSee('<style>:root', false)->assertDontSee('18 52 86');
});
