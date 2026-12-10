<?php

use App\Models\AppearanceVersion;
use App\Models\Department;
use App\Models\User;
use App\Support\Appearance\Appearance;
use App\Support\Appearance\AppearanceDefaults;
use App\Support\Appearance\AppearanceStore;
use App\Support\SettingsStore;
use Illuminate\Support\Carbon;

const BANNER_A = '11111111-1111-4111-8111-111111111111.png';
const BANNER_B = '22222222-2222-4222-8222-222222222222.png';
const LOGIN_BG = '33333333-3333-4333-8333-333333333333.png';

/** Publishes the defaults with $changes merged in, and forgets the per-request caches. */
function publishLook(array $changes): void
{
    AppearanceVersion::create(['data' => array_replace_recursive(AppearanceDefaults::defaults(), $changes)]);
    app()->forgetInstance(AppearanceStore::class);
    app()->forgetInstance(SettingsStore::class);
}

it('shows the welcome heading, text and banners on the landing page', function () {
    publishLook(['login' => [
        'welcome_heading' => '<b>x</b> Welcome to Our College',
        'welcome_text' => "First line\nSecond line",
        'banners' => [BANNER_A, BANNER_B],
    ]]);

    $html = $this->get('/')->assertOk()->getContent();

    expect($html)->toContain('&lt;b&gt;x&lt;/b&gt; Welcome to Our College')
        ->not->toContain('<b>x</b>')
        ->toContain('First line')
        ->toContain('Second line')
        ->toContain('aria-roledescription="carousel"')
        ->toContain('src="'.route('branding.show', BANNER_A).'"')
        ->toContain('src="'.route('branding.show', BANNER_B).'"');

    // The slider wraps the banners.
    $slider = substr($html, strpos($html, 'aria-roledescription="carousel"'));
    expect($slider)->toContain(route('branding.show', BANNER_A));
});

it('keeps the built-in landing hero when nothing is set', function () {
    $html = $this->get('/')->assertOk()->getContent();

    expect($html)->toContain('that counts')
        ->not->toContain('aria-roledescription="carousel"');
});

it('uses the login background image or colour', function () {
    publishLook(['login' => ['background_type' => 'image', 'background_image' => LOGIN_BG, 'welcome_heading' => 'Hello learners']]);
    $this->get('/login')->assertOk()
        ->assertSee(route('branding.show', LOGIN_BG), false)
        ->assertSee('Hello learners');

    publishLook(['login' => ['background_type' => 'colour', 'background_colour' => '#8C1C3A', 'background_image' => LOGIN_BG]]);
    $this->get('/login')->assertOk()
        ->assertSee('background-color: #8C1C3A', false)
        ->assertDontSee(route('branding.show', LOGIN_BG), false);
});

it('shows the announcement only while enabled and before its end date', function () {
    Carbon::setTestNow(Carbon::parse('2026-12-10 12:00', config('lms.schedule_timezone')));
    $student = User::factory()->student()->create();

    publishLook(['announcement' => ['enabled' => true, 'text' => 'Exams <start> Monday', 'colour' => '#8C1C3A', 'ends_at' => '2026-12-11']]);
    $this->get('/')->assertSee('Exams &lt;start&gt; Monday', false)->assertSee('role="status"', false);
    $this->get('/login')->assertSee('Exams &lt;start&gt; Monday', false);
    $this->actingAs($student)->get(route('student.dashboard'))->assertOk()->assertSee('Exams &lt;start&gt; Monday', false);
    auth()->logout();

    // Shown through the last day, in the schedule time zone.
    publishLook(['announcement' => ['enabled' => true, 'text' => 'Last day notice', 'ends_at' => '2026-12-10']]);
    $this->get('/')->assertSee('Last day notice');

    publishLook(['announcement' => ['enabled' => true, 'text' => 'Old notice', 'ends_at' => '2026-12-09']]);
    $this->get('/')->assertDontSee('Old notice');
    $this->get('/login')->assertDontSee('Old notice');

    publishLook(['announcement' => ['enabled' => false, 'text' => 'Switched off', 'ends_at' => null]]);
    $this->get('/')->assertDontSee('Switched off');

    publishLook(['announcement' => ['enabled' => true, 'text' => 'No end date', 'ends_at' => null]]);
    $this->get('/')->assertSee('No end date');

    Carbon::setTestNow();
});

it('renders the footer with contact, links and social links', function () {
    publishLook(['footer' => [
        'text' => 'Affiliated to <State> University',
        'contact_email' => 'office@college.test',
        'contact_phone' => '+91 80 1234 5678',
        'address' => "12 College Road\nBengaluru",
        'links' => [['label' => 'College website', 'url' => 'https://college.test/home']],
        'social' => ['youtube' => 'https://youtube.com/@college', 'facebook' => '', 'instagram' => '', 'linkedin' => '', 'x' => ''],
    ]]);

    foreach (['/', '/login'] as $page) {
        $html = $this->get($page)->assertOk()->getContent();
        expect($html)->toContain('Affiliated to &lt;State&gt; University')
            ->toContain('href="mailto:office@college.test"')
            ->toContain('href="tel:+918012345678"')
            ->toContain('12 College Road')
            ->toContain('College website')
            ->toContain('aria-label="YouTube"')
            ->not->toContain('aria-label="Facebook"');

        foreach (['https://college.test/home', 'https://youtube.com/@college'] as $url) {
            expect($html)->toMatch('#<a href="'.preg_quote($url, '#').'" target="_blank" rel="noopener noreferrer"#');
        }
    }
});

it('renames menu labels', function () {
    $department = Department::factory()->create();
    $student = User::factory()->student()->create();
    $faculty = User::factory()->faculty($department)->create();
    $admin = User::factory()->superAdmin()->create();

    // Blank labels use the defaults.
    $this->actingAs($student)->get(route('student.dashboard'))->assertSee('My courses')->assertSee('My certificates');
    $this->actingAs($faculty)->get(route('admin.dashboard'))->assertSee('Courses')->assertSee('Certificates');

    publishLook(['menu_labels' => ['my_courses' => 'My programs', 'courses' => 'Programs', 'catalogue' => 'Find a <program>', 'my_certificates' => '', 'certificates' => 'Awards']]);

    $this->actingAs($student)->get(route('student.dashboard'))->assertOk()
        ->assertSee('My programs')
        ->assertSee('Find a &lt;program&gt;', false)
        ->assertSee('My certificates');
    $this->actingAs($faculty)->get(route('admin.dashboard'))->assertOk()->assertSee('Programs')->assertSee('Awards');
    $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk()->assertSee('Programs')->assertSee('Awards');

    expect(Appearance::label('my_certificates'))->toBe('My certificates')
        ->and(Appearance::label('courses'))->toBe('Programs')
        ->and(Appearance::label('courses', AppearanceDefaults::defaults()))->toBe('Courses');
});

it('accepts an appearance array instead of the live data in the components', function () {
    $data = array_replace_recursive(AppearanceDefaults::defaults(), [
        'announcement' => ['enabled' => true, 'text' => 'Preview only'],
        'footer' => ['text' => 'Preview footer'],
        'login' => ['banners' => [BANNER_A]],
    ]);

    expect(view('components.announcement-bar', ['appearance' => $data])->render())->toContain('Preview only')
        ->and(view('components.announcement-bar')->render())->not->toContain('Preview only')
        ->and((string) $this->blade('<x-site-footer :appearance="$a" />', ['a' => $data]))->toContain('Preview footer')
        ->and((string) $this->blade('<x-banner-slider :appearance="$a" />', ['a' => $data]))->toContain(route('branding.show', BANNER_A));
});

it('uses the live logo on the verify result and in the public footer', function () {
    publishLook(['identity' => ['logo_light' => LOGIN_BG]]);

    $html = $this->get('/')->getContent();
    $footer = substr($html, strpos($html, '<footer'));
    expect($footer)->toContain(route('branding.show', LOGIN_BG));

    $html = $this->get('/verify/ZZZZZZZZZZZZ')->assertOk()->getContent();
    $result = substr($html, strpos($html, 'aria-labelledby="verify-status"'));
    $result = substr($result, 0, strpos($result, '</section>'));
    expect($result)->toContain(route('branding.show', LOGIN_BG));
});
