<?php

use App\Models\AppearanceVersion;
use App\Models\User;
use App\Support\Appearance\Appearance;
use App\Support\Appearance\AppearanceDefaults;
use App\Support\Appearance\AppearanceStore;
use App\Support\Appearance\ThemeCss;
use App\Support\SettingsStore;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

function publishWith(array $changes): AppearanceVersion
{
    $store = app(AppearanceStore::class);
    $store->saveDraft(array_replace_recursive($store->draft(), $changes));

    return $store->publish(User::factory()->superAdmin()->create());
}

it('serves default theme css matching today\'s colours', function () {
    $res = $this->get(Appearance::themeUrl());

    $res->assertOk();
    expect($res->headers->get('Content-Type'))->toStartWith('text/css')
        ->and($res->headers->get('Cache-Control'))->toContain('max-age=31536000');

    $css = $res->getContent();
    expect($css)->toContain('--c-primary: 29 92 222;')
        ->toContain('--c-primary-fg: 255 255 255;')
        ->toContain('--c-secondary: 247 112 30;')
        ->toContain('--c-accent: 124 77 255;')
        ->toContain('--c-ink: 22 28 45;')
        ->toContain('--c-page: 245 247 251;')
        ->toContain('--c-success: 12 166 120;')
        ->toContain('--c-warning: 245 158 11;')
        ->toContain('--c-danger: 225 45 57;')
        ->toContain('--c-header-bg: 255 255 255;')
        ->toContain('--c-header-fg: 22 28 45;')
        ->toContain('--c-link: 29 92 222;')
        ->toContain('--font-sans: "DM Sans"')
        ->toContain('--font-display: "Outfit"')
        ->not->toContain('font-size');
});

it('sends no cookies with the theme stylesheet', function () {
    $res = $this->get('/theme.css');

    expect($res->headers->getCookies())->toBe([]);
});

it('compiles a published version', function () {
    publishWith(['colours' => ['primary' => '#8C1C3A'], 'fonts' => ['body' => 'Inter', 'size' => 'large']]);

    $css = $this->get('/theme.css')->assertOk()->getContent();

    expect($css)->toContain('--c-primary: 140 28 58;')
        ->toContain('--font-sans: "Inter"')
        ->toContain('html{font-size:17px}');
});

it('never emits an invalid colour or font', function () {
    $css = ThemeCss::compile([
        'colours' => ['primary' => '#fff;}body{display:none', 'secondary' => 'red', 'accent' => ['#000000'], 'evil;}' => '#000000'],
        'fonts' => ['body' => 'Comic"};x{', 'heading' => '</style>', 'size' => '99px}body{'],
    ]);

    expect($css)->toContain('--c-primary: 29 92 222;')
        ->toContain('--c-secondary: 247 112 30;')
        ->toContain('--c-accent: 124 77 255;')
        ->toContain('--font-sans: "DM Sans"')
        ->toContain('--font-display: "Outfit"')
        ->not->toContain('}body')
        ->not->toContain('Comic')
        ->not->toContain('evil')
        ->not->toContain('<')
        ->not->toContain('99px');
});

it('changes the stylesheet url on publish', function () {
    $this->get('/')->assertOk()->assertSee('theme.css?v=0', false);

    $first = publishWith(['colours' => ['primary' => '#8C1C3A']]);
    $this->get('/')->assertSee('theme.css?v='.$first->id, false);

    $second = publishWith(['colours' => ['primary' => '#1F6E43']]);
    expect($second->id)->not->toBe($first->id);
    $this->get('/')->assertSee('theme.css?v='.$second->id, false)
        ->assertDontSee('theme.css?v='.$first->id.'&amp;', false);
});

it('links the theme stylesheet after the vite bundle on every layout', function () {
    $html = $this->get('/')->getContent();
    expect(strpos($html, 'theme.css?v='))->toBeGreaterThan(strpos($html, '/build/') ?: strpos($html, 'app.css'));

    $this->get('/login')->assertSee('theme.css?v=0', false);

    $this->actingAs(User::factory()->superAdmin()->create())
        ->get('/admin')->assertOk()->assertSee('theme.css?v=0', false);
});

it('loads the live fonts from bunny', function () {
    $this->get('/')->assertSee('https://fonts.bunny.net/css?family=dm-sans:400,500,600,700|outfit:500,600,700,800&amp;display=swap', false);

    publishWith(['fonts' => ['body' => 'Inter', 'heading' => 'Merriweather']]);

    $this->get('/')->assertSee('family=inter:400,500,600,700|merriweather:', false)
        ->assertDontSee('dm-sans', false);
});

it('ignores an unknown version parameter for caching', function () {
    publishWith(['colours' => ['primary' => '#8C1C3A']]);

    $res = $this->get('/theme.css?v=12345');
    expect($res->headers->get('Cache-Control'))->not->toContain('max-age=31536000')
        ->and($res->getContent())->toContain('--c-primary: 140 28 58;');
});

it('exposes the defaults equal to today\'s stylesheet', function () {
    $css = file_get_contents(resource_path('css/app.css'));
    foreach (AppearanceDefaults::COLOUR_KEYS as $key => $var) {
        $hex = AppearanceDefaults::defaults()['colours'][$key];
        $rgb = implode(' ', array_map('hexdec', str_split(ltrim($hex, '#'), 2)));
        expect($css)->toMatch('/'.preg_quote($var, '/').':\s*'.preg_quote($rgb, '/').';/');
    }
});

function themeHash(array $appearance): string
{
    return substr(sha1(ThemeCss::compile($appearance)), 0, 10);
}

it('puts a content hash of the compiled css in the stylesheet url', function () {
    $url = Appearance::themeUrl();

    expect($url)->toBe(route('theme.css', ['v' => 0, 'h' => themeHash(AppearanceDefaults::defaults())]));
    $this->get('/')->assertSee('theme.css?v=0&amp;h='.themeHash(AppearanceDefaults::defaults()), false);
});

it('caches long only when both the version and the hash match', function () {
    $v = publishWith(['colours' => ['primary' => '#8C1C3A']]);
    $h = themeHash(app(AppearanceStore::class)->live());

    expect($this->get("/theme.css?v={$v->id}&h={$h}")->headers->get('Cache-Control'))
        ->toContain('max-age=31536000')->toContain('immutable');

    foreach (["/theme.css?v={$v->id}", "/theme.css?v={$v->id}&h=0123456789", "/theme.css?v=0&h={$h}"] as $url) {
        $res = $this->get($url)->assertOk();
        expect($res->headers->get('Cache-Control'))->toBe('max-age=60, public')
            ->and($res->getContent())->toContain('--c-primary: 140 28 58;');
    }
});

it('changes the stylesheet url when the compiled css changes under the same version id', function () {
    $v = publishWith(['colours' => ['primary' => '#8C1C3A']]);
    app()->forgetInstance(AppearanceStore::class);
    $before = Appearance::themeUrl();

    // Simulates a deploy that changes the compiler or the defaults: same live id, different output.
    DB::table('appearance_versions')->where('id', $v->id)
        ->update(['data' => json_encode(['colours' => ['primary' => '#1F6E43']])]);
    app()->forgetInstance(AppearanceStore::class);
    app()->forgetInstance(SettingsStore::class);
    $after = Appearance::themeUrl();

    expect($after)->not->toBe($before)
        ->and($after)->toContain('v='.$v->id.'&')
        ->and($this->get(str_replace(url('/'), '', $before))->headers->get('Cache-Control'))->toBe('max-age=60, public')
        ->and($this->get(str_replace(url('/'), '', $after))->headers->get('Cache-Control'))->toContain('max-age=31536000');
});

it('treats array query parameters as a mismatch instead of failing', function () {
    $h = themeHash(AppearanceDefaults::defaults());

    foreach (['/theme.css?v[]=0', "/theme.css?v[]=0&h={$h}", '/theme.css?v=0&h[]=x', '/theme.css?v[a]=0&h[b]=1'] as $url) {
        $res = $this->get($url)->assertOk();
        expect($res->headers->get('Cache-Control'))->toBe('max-age=60, public')
            ->and($res->getContent())->toContain('--c-primary: 29 92 222;');
    }
});

it('falls back to the defaults when the live version lookup fails', function () {
    publishWith(['colours' => ['primary' => '#8C1C3A']]);
    app()->forgetInstance(AppearanceStore::class);

    // A TEMPORARY table shadows the real one for this connection without the implicit
    // commit a DROP/RENAME would cause (which would break RefreshDatabase's transaction).
    // It has no id column, so the live lookup fails with a QueryException.
    DB::statement('CREATE TEMPORARY TABLE appearance_versions (broken INT)');

    try {
        expect(Appearance::liveVersionId())->toBeNull()
            ->and(Appearance::themeUrl())->toContain('v=0&');

        app()->forgetInstance(AppearanceStore::class);
        $this->get('/login')->assertOk()->assertSee('theme.css?v=0&amp;h='.themeHash(AppearanceDefaults::defaults()), false);

        app()->forgetInstance(AppearanceStore::class);
        $res = $this->get('/theme.css?v=1')->assertOk();
        expect($res->getContent())->toContain('--c-primary: 29 92 222;')
            ->and($res->headers->get('Cache-Control'))->toBe('max-age=60, public');
    } finally {
        DB::statement('DROP TEMPORARY TABLE IF EXISTS appearance_versions');
    }

    expect(Schema::hasTable('appearance_versions'))->toBeTrue()
        ->and(AppearanceVersion::count())->toBe(1);
});
