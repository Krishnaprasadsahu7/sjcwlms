<?php

use App\Http\Requests\Admin\AppearanceRequest;
use App\Models\AppearanceVersion;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Setting;
use App\Models\User;
use App\Support\Appearance\AppearanceDefaults;
use App\Support\Appearance\AppearanceStore;
use App\Support\Appearance\Contrast;
use App\Support\Settings;
use App\Support\SettingsStore;
use Illuminate\Support\Facades\Validator;

/** A complete, valid Appearance form submission (the defaults), with $changes merged in. */
function appearanceForm(array $changes = []): array
{
    return array_replace_recursive(['college_name' => 'College LMS'] + AppearanceDefaults::defaults(), $changes);
}

/** A fresh store (and settings cache), as the next request would see it. */
function appearanceStore(): AppearanceStore
{
    app()->forgetInstance(AppearanceStore::class);
    app()->forgetInstance(SettingsStore::class);

    return app(AppearanceStore::class);
}

/** [method, url] for every Appearance route. */
function appearanceRoutes(): array
{
    $v = AppearanceVersion::create(['data' => AppearanceDefaults::defaults()]);

    return [
        ['get', route('admin.appearance.edit')],
        ['put', route('admin.appearance.update')],
        ['post', route('admin.appearance.publish')],
        ['post', route('admin.appearance.restore', $v)],
        ['post', route('admin.appearance.reset')],
        ['post', route('admin.appearance.presets.store')],
        ['delete', route('admin.appearance.presets.destroy', 'Mine')],
        ['post', route('admin.appearance.assets.store')],
    ];
}

it('lets only the super admin open, save, publish, restore and reset', function () {
    $routes = appearanceRoutes();
    $d = Department::factory()->create();

    foreach ([User::factory()->deptAdmin($d)->create(), User::factory()->faculty($d)->create(), User::factory()->student()->create()] as $user) {
        foreach ($routes as [$method, $url]) {
            $this->actingAs($user);
            ($method === 'get' ? $this->get($url) : $this->{$method}($url, appearanceForm()))->assertForbidden();
        }
    }
    expect(AppearanceVersion::count())->toBe(1)
        ->and(Settings::get('appearance_draft'))->toBeNull();

    auth()->logout();
    foreach ($routes as [$method, $url]) {
        $this->{$method}($url)->assertRedirect(route('login'));
    }

    $this->actingAs(User::factory()->superAdmin()->create())->get(route('admin.appearance.edit'))
        ->assertOk()->assertSee('Appearance');
});

it('shows the Appearance link to the super admin only', function () {
    $this->actingAs(User::factory()->superAdmin()->create())->get(route('admin.dashboard'))
        ->assertSee(route('admin.appearance.edit'));
    $this->actingAs(User::factory()->deptAdmin(Department::factory()->create())->create())->get(route('admin.dashboard'))
        ->assertDontSee(route('admin.appearance.edit'));
});

it('saves a draft, then publishes and audits', function () {
    $admin = User::factory()->superAdmin()->create();
    $before = $this->get('/theme.css')->getContent();

    $this->actingAs($admin)->put(route('admin.appearance.update'), appearanceForm([
        'college_name' => 'City College',
        'identity' => ['short_name' => 'CC', 'tagline' => 'Learning for life'],
        'colours' => ['primary' => '#123456'],
        'fonts' => ['heading' => 'Poppins', 'body' => 'Inter', 'size' => 'large'],
        'menu_labels' => ['courses' => 'Programmes'],
        'footer' => ['links' => [['label' => 'Library', 'url' => 'https://lib.example.edu']]],
    ]))->assertRedirect(route('admin.appearance.edit'))->assertSessionHasNoErrors();

    $draft = appearanceStore()->draft();
    expect($draft['colours']['primary'])->toBe('#123456')
        ->and($draft['fonts'])->toBe(['heading' => 'Poppins', 'body' => 'Inter', 'size' => 'large'])
        ->and($draft['identity']['short_name'])->toBe('CC')
        ->and($draft['menu_labels']['courses'])->toBe('Programmes')
        ->and($draft['footer']['links'])->toBe([['label' => 'Library', 'url' => 'https://lib.example.edu']])
        ->and(Settings::get('college_name'))->toBe('College LMS')
        ->and(AppearanceVersion::count())->toBe(0);
    appearanceStore();
    expect($this->get('/theme.css')->getContent())->toBe($before);

    // The edit page shows the draft, not live.
    $this->actingAs($admin)->get(route('admin.appearance.edit'))->assertSee('#123456')->assertSee('City College');

    $this->actingAs($admin)->post(route('admin.appearance.publish'))->assertRedirect(route('admin.appearance.edit'));
    $version = AppearanceVersion::sole();
    expect($version->published_by)->toBe($admin->id)
        ->and(AuditLog::where('action', 'appearance.published')->where('subject_id', $version->id)->exists())->toBeTrue()
        ->and(Settings::get('college_name'))->toBe('City College');

    appearanceStore();
    expect($this->get('/theme.css')->getContent())->not->toBe($before)->toContain('--c-primary: 18 52 86;');
    appearanceStore();
    $this->actingAs($admin)->get(route('admin.dashboard'))->assertSee('<title>City College</title>', false);
});

it('rejects invalid input', function () {
    $admin = User::factory()->superAdmin()->create();
    $links = array_fill(0, 9, ['label' => 'L', 'url' => 'https://example.edu']);

    $this->actingAs($admin)->put(route('admin.appearance.update'), appearanceForm([
        'college_name' => '',
        'colours' => ['primary' => 'blue', 'ink' => '#fff;}body{display:none'],
        'fonts' => ['heading' => 'Arial'],
        'menu_labels' => ['courses' => str_repeat('a', 31)],
        'footer' => ['links' => $links, 'social' => ['facebook' => 'http://facebook.com/x']],
    ]))->assertSessionHasErrors([
        'college_name', 'colours.primary', 'colours.ink', 'fonts.heading', 'menu_labels.courses', 'footer.links', 'footer.social.facebook',
    ]);

    $this->actingAs($admin)->put(route('admin.appearance.update'), appearanceForm([
        'footer' => ['links' => [['label' => 'Bad', 'url' => 'javascript:alert(1)']]],
        'identity' => ['logo_light' => '../../.env'],
    ]))->assertSessionHasErrors(['footer.links.0.url', 'identity.logo_light']);

    expect(Settings::get('appearance_draft'))->toBeNull();
});

it('applies and saves presets', function () {
    $admin = User::factory()->superAdmin()->create();

    $this->actingAs($admin)->put(route('admin.appearance.update'), appearanceForm([
        'identity' => ['short_name' => 'Kept'],
        'apply_preset' => 'Maroon',
    ]))->assertRedirect(route('admin.appearance.edit'))->assertSessionHasNoErrors();
    $draft = appearanceStore()->draft();
    expect($draft['colours']['primary'])->toBe('#8C1C3A')
        ->and($draft['colours']['secondary'])->toBe('#D9A441')
        ->and($draft['identity']['short_name'])->toBe('Kept');

    // Saving a preset takes the colours on screen (sent with it) and keeps them in the draft.
    $this->actingAs($admin)->post(route('admin.appearance.presets.store'), [
        'preset_name' => 'Our college', 'colours' => ['primary' => '#224466'] + AppearanceDefaults::PRESETS['Maroon'],
    ])->assertRedirect(route('admin.appearance.edit'))->assertSessionHasNoErrors();
    $preset = collect(appearanceStore()->presets())->firstWhere('name', 'Our college');
    expect($preset['colours']['primary'])->toBe('#224466')
        ->and(appearanceStore()->draft()['colours']['primary'])->toBe('#224466')
        ->and(AuditLog::where('action', 'appearance.preset_saved')->exists())->toBeTrue();

    $this->actingAs($admin)->get(route('admin.appearance.edit'))->assertSee('Our college')->assertSee('Maroon');

    foreach (range(2, 10) as $i) {
        $this->actingAs($admin)->post(route('admin.appearance.presets.store'), ['preset_name' => "Preset {$i}"])->assertSessionHasNoErrors();
    }
    $this->actingAs($admin)->post(route('admin.appearance.presets.store'), ['preset_name' => 'Eleventh'])
        ->assertSessionHasErrors('preset_name');
    expect(collect(appearanceStore()->presets())->where('builtin', false))->toHaveCount(10);

    $this->actingAs($admin)->delete(route('admin.appearance.presets.destroy', 'Our college'))->assertRedirect(route('admin.appearance.edit'));
    expect(collect(appearanceStore()->presets())->firstWhere('name', 'Our college'))->toBeNull()
        ->and(AuditLog::where('action', 'appearance.preset_deleted')->exists())->toBeTrue();
});

it('works out WCAG contrast ratios', function () {
    expect(Contrast::ratio('#FFFFFF', '#000000'))->toBe(21.0)
        ->and(Contrast::ratio('#1D5CDE', '#FFFFFF'))->toBeGreaterThan(4.5)
        ->and(round(Contrast::ratio('#FFFFFF', '#FFFF00'), 2))->toBe(1.07)
        ->and(Contrast::warnings(AppearanceDefaults::DEFAULT_COLOURS))->toBe([]);

    $warnings = Contrast::warnings(['primary' => '#FFFF00', 'primary_fg' => '#FFFFFF'] + AppearanceDefaults::DEFAULT_COLOURS);
    expect($warnings)->toHaveCount(1)
        ->and($warnings[0]['ratio'])->toBe(1.07);
});

it('warns about poor contrast but still publishes', function () {
    $admin = User::factory()->superAdmin()->create();
    $this->actingAs($admin)->put(route('admin.appearance.update'), appearanceForm([
        'colours' => ['primary' => '#FFFF00', 'primary_fg' => '#FFFFFF'],
    ]))->assertSessionHasNoErrors();

    $this->actingAs($admin)->get(route('admin.appearance.edit'))
        ->assertSee('Button text on buttons')->assertSee('1.07:1');

    $this->actingAs($admin)->post(route('admin.appearance.publish'))->assertSessionHasNoErrors();
    expect(AppearanceVersion::count())->toBe(1)
        ->and(appearanceStore()->live()['colours']['primary'])->toBe('#FFFF00');
});

it('restores a previous look in one click', function () {
    $admin = User::factory()->superAdmin()->create();
    $this->actingAs($admin)->put(route('admin.appearance.update'), appearanceForm(['colours' => ['primary' => '#111111']]));
    $this->actingAs($admin)->post(route('admin.appearance.publish'));
    $first = AppearanceVersion::sole();
    $this->actingAs($admin)->put(route('admin.appearance.update'), appearanceForm(['colours' => ['primary' => '#222222']]));
    $this->actingAs($admin)->post(route('admin.appearance.publish'));

    $this->actingAs($admin)->get(route('admin.appearance.edit'))
        ->assertSee(route('admin.appearance.restore', $first))->assertSee('unsaved draft edits are discarded');

    $this->actingAs($admin)->post(route('admin.appearance.restore', $first))->assertRedirect(route('admin.appearance.edit'));

    $store = appearanceStore();
    expect(AppearanceVersion::count())->toBe(3)
        ->and($store->live()['colours']['primary'])->toBe('#111111')
        ->and($store->draft()['colours']['primary'])->toBe('#111111')
        ->and(AuditLog::where('action', 'appearance.restored')->exists())->toBeTrue();
});

it('resets the draft to the default look', function () {
    $admin = User::factory()->superAdmin()->create();
    $this->actingAs($admin)->put(route('admin.appearance.update'), appearanceForm(['colours' => ['primary' => '#111111']]));

    $this->actingAs($admin)->post(route('admin.appearance.reset'))->assertRedirect(route('admin.appearance.edit'));

    expect(appearanceStore()->draft()['colours']['primary'])->toBe('#1D5CDE')
        ->and(AppearanceVersion::count())->toBe(0)
        ->and(AuditLog::where('action', 'appearance.reset')->exists())->toBeTrue();
});

it('no longer edits the college name on the Settings page', function () {
    $admin = User::factory()->superAdmin()->create();
    $this->actingAs($admin)->get(route('admin.settings.edit'))->assertOk()->assertDontSee('name="college_name"', false);

    $this->actingAs($admin)->put(route('admin.settings.update'), ['college_name' => 'Hacked'])->assertSessionHasNoErrors();
    expect(Settings::get('college_name'))->toBe('College LMS');
});

it('404s when deleting a built-in preset', function () {
    $this->actingAs(User::factory()->superAdmin()->create())
        ->delete(route('admin.appearance.presets.destroy', 'Maroon'))->assertNotFound();
    expect(collect(appearanceStore()->presets())->firstWhere('name', 'Maroon'))->not->toBeNull();
});

it('limits preset names to plain characters and deletes any allowed name', function () {
    $admin = User::factory()->superAdmin()->create();
    foreach (['Bad/name', '...', '<b>x</b>', 'Semi;colon'] as $bad) {
        $this->actingAs($admin)->post(route('admin.appearance.presets.store'), ['preset_name' => $bad])
            ->assertSessionHasErrors('preset_name');
    }
    expect(collect(appearanceStore()->presets())->where('builtin', false))->toHaveCount(0);

    $name = "Bob's (main)-1_x";
    $this->actingAs($admin)->post(route('admin.appearance.presets.store'), ['preset_name' => $name])->assertSessionHasNoErrors();
    expect(collect(appearanceStore()->presets())->firstWhere('name', $name))->not->toBeNull();

    $this->actingAs($admin)->delete(route('admin.appearance.presets.destroy', $name))->assertRedirect(route('admin.appearance.edit'));
    expect(collect(appearanceStore()->presets())->firstWhere('name', $name))->toBeNull();
});

it('escapes quotes and HTML in text fields on the edit page', function () {
    $admin = User::factory()->superAdmin()->create();
    $nasty = "\"><script>x</script>'";
    $this->actingAs($admin)->put(route('admin.appearance.update'), appearanceForm([
        'college_name' => 'A '.$nasty,
        'identity' => ['tagline' => $nasty],
        'footer' => ['links' => [['label' => 'L'.$nasty, 'url' => 'https://example.edu/?q=1&r=2']]],
    ]))->assertSessionHasNoErrors();

    $html = $this->actingAs($admin)->get(route('admin.appearance.edit'))->assertOk()
        ->assertSee($nasty)->assertDontSee('<script>x</script>', false)->getContent();

    // The Alpine state is one intact attribute: Js::from hex-escapes quotes and tags.
    preg_match('/x-data="appearanceEditor\((.*?)\)"/s', $html, $m);
    expect($m)->toHaveCount(2)
        ->and($m[1])->not->toContain('"')->not->toContain('<')
        ->and($m[1])->toContain('u003Cscript');
});

it('keeps the college name in each version and restores it', function () {
    $admin = User::factory()->superAdmin()->create();
    $this->actingAs($admin)->put(route('admin.appearance.update'), appearanceForm(['college_name' => 'First College']));
    $this->actingAs($admin)->post(route('admin.appearance.publish'));
    $first = AppearanceVersion::sole();
    $this->actingAs($admin)->put(route('admin.appearance.update'), appearanceForm(['college_name' => 'Second College']));
    $this->actingAs($admin)->post(route('admin.appearance.publish'));

    expect($first->fresh()->data['identity']['college_name'])->toBe('First College')
        ->and(Settings::get('college_name'))->toBe('Second College');

    $this->actingAs($admin)->post(route('admin.appearance.restore', $first));
    expect(appearanceStore()->live()['identity']['college_name'])->toBe('First College')
        ->and(Settings::get('college_name'))->toBe('First College')
        ->and(appearanceStore()->draft()['identity']['college_name'])->toBe('First College');
});

it('keeps the current college name when restoring a version saved without one', function () {
    $admin = User::factory()->superAdmin()->create();
    $old = AppearanceVersion::create(['data' => ['colours' => ['primary' => '#111111']], 'published_by' => $admin->id]);
    Settings::set('college_name', 'Current College');

    $this->actingAs($admin)->post(route('admin.appearance.restore', $old))->assertRedirect();
    expect(Settings::get('college_name'))->toBe('Current College')
        ->and(appearanceStore()->live()['colours']['primary'])->toBe('#111111');
});

it('puts the live college name back in the draft on reset', function () {
    $admin = User::factory()->superAdmin()->create();
    $this->actingAs($admin)->put(route('admin.appearance.update'), appearanceForm(['college_name' => 'Live College']));
    $this->actingAs($admin)->post(route('admin.appearance.publish'));
    $this->actingAs($admin)->put(route('admin.appearance.update'), appearanceForm(['college_name' => 'Draft College']));
    expect(appearanceStore()->draft()['identity']['college_name'])->toBe('Draft College')
        ->and(Settings::get('college_name'))->toBe('Live College');

    $this->actingAs($admin)->post(route('admin.appearance.reset'));
    expect(appearanceStore()->draft()['identity']['college_name'])->toBe('Live College');
});

it('rolls a publish back completely when part of it fails', function () {
    $admin = User::factory()->superAdmin()->create();
    $this->actingAs($admin)->put(route('admin.appearance.update'), appearanceForm(['college_name' => 'New College']));
    AuditLog::creating(fn () => throw new RuntimeException('audit down'));

    $this->actingAs($admin)->post(route('admin.appearance.publish'))->assertServerError();

    expect(AppearanceVersion::count())->toBe(0)
        ->and(appearanceStore()->liveVersionId())->toBeNull()
        ->and(Settings::get('college_name'))->toBe('College LMS');
});

it('keeps the college name out of the theme stylesheet', function () {
    $admin = User::factory()->superAdmin()->create();
    $before = $this->get('/theme.css')->getContent();
    $this->actingAs($admin)->put(route('admin.appearance.update'), appearanceForm(['college_name' => 'Renamed College']));
    $this->actingAs($admin)->post(route('admin.appearance.publish'));
    appearanceStore();

    expect($this->get('/theme.css')->getContent())->toBe($before)->not->toContain('Renamed');
});

it('moves a pending college name from the old setting into the draft', function () {
    Settings::set('appearance_draft_college_name', 'Pending College');
    (require database_path('migrations/2026_12_10_000200_move_draft_college_name_into_appearance_draft.php'))->up();

    expect(appearanceStore()->draft()['identity']['college_name'])->toBe('Pending College')
        ->and(Settings::get('appearance_draft_college_name'))->toBeNull()
        ->and(Setting::find('appearance_draft_college_name'))->toBeNull();
});

it('runs the college name migration safely twice and on a fresh install', function () {
    $migration = fn () => (require database_path('migrations/2026_12_10_000200_move_draft_college_name_into_appearance_draft.php'))->up();

    // Fresh install: no old setting, nothing to do, no draft created.
    $migration();
    expect(Setting::find('appearance_draft'))->toBeNull();

    // No draft yet but a published version: the draft starts from it, with the pending name.
    AppearanceVersion::create(['data' => array_replace_recursive(AppearanceDefaults::defaults(), ['colours' => ['primary' => '#8C1C3A']])]);
    Settings::set('appearance_draft_college_name', '  Pending College  ');
    $migration();
    $migration();

    $draft = appearanceStore()->draft();
    expect($draft['identity']['college_name'])->toBe('Pending College')
        ->and($draft['colours']['primary'])->toBe('#8C1C3A')
        ->and(Setting::find('appearance_draft_college_name'))->toBeNull();

    // A blank pending name only drops the old setting.
    Settings::set('appearance_draft_college_name', ' ');
    $migration();
    expect(appearanceStore()->draft()['identity']['college_name'])->toBe('Pending College')
        ->and(Setting::find('appearance_draft_college_name'))->toBeNull();
});

it('rejects image names and colours with a trailing newline', function () {
    // TrimStrings strips a trailing newline from real requests, so check the rules themselves (/D).
    $rules = (new AppearanceRequest)->rules();
    $check = fn (array $changes) => Validator::make(appearanceForm($changes), $rules)->errors()->keys();

    expect($check([]))->toBe([])
        ->and($check(['identity' => ['logo_light' => "11111111-1111-4111-8111-111111111111.png\n"]]))->toBe(['identity.logo_light'])
        ->and($check(['login' => ['banners' => ["22222222-2222-4222-8222-222222222222.png\n"]]]))->toBe(['login.banners.0'])
        ->and($check(['colours' => ['primary' => "#8C1C3A\n"]]))->toBe(['colours.primary']);
});
