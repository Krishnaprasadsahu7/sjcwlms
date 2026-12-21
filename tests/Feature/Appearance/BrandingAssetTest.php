<?php

use App\Models\AuditLog;
use App\Models\User;
use App\Support\Appearance\AppearanceStore;
use App\Support\SettingsStore;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function () {
    Storage::fake('local');
    $this->admin = User::factory()->superAdmin()->create();
});

function brandingDraft(): array
{
    app()->forgetInstance(AppearanceStore::class);
    app()->forgetInstance(SettingsStore::class);

    return app(AppearanceStore::class)->draft();
}

function uploadBranding($test, string $kind, UploadedFile $file)
{
    return $test->actingAs($test->admin)->postJson(route('admin.appearance.assets.store'), ['kind' => $kind, 'file' => $file]);
}

it('stores a logo re-encoded and serves it publicly with cache headers', function () {
    $res = uploadBranding($this, 'logo_light', UploadedFile::fake()->image('logo.jpg', 1200, 300))->assertOk();
    $file = $res->json('file');

    expect($file)->toMatch('/^[0-9a-f-]{36}\.png$/')
        ->and($res->json('url'))->toBe(route('branding.show', $file));
    Storage::disk('local')->assertExists('branding/'.$file);
    $bytes = Storage::disk('local')->get('branding/'.$file);
    [$w, $h, $type] = getimagesizefromstring($bytes);
    expect([$w, $h, $type])->toBe([600, 150, IMAGETYPE_PNG])
        ->and(brandingDraft()['identity']['logo_light'])->toBe($file)
        ->and(AuditLog::where('action', 'appearance.asset_uploaded')->exists())->toBeTrue();

    auth()->logout();
    $served = $this->get(route('branding.show', $file))->assertOk();
    expect($served->headers->get('Content-Type'))->toBe('image/png')
        ->and($served->headers->get('Cache-Control'))->toContain('public')->toContain('immutable')->toContain('max-age=31536000')
        ->and($served->headers->get('X-Content-Type-Options'))->toBe('nosniff')
        ->and($served->headers->getCookies())->toBe([]);
});

it('crops the favicon to 64x64', function () {
    $file = uploadBranding($this, 'favicon', UploadedFile::fake()->image('f.png', 300, 200))->assertOk()->json('file');

    [$w, $h] = getimagesizefromstring(Storage::disk('local')->get('branding/'.$file));
    expect([$w, $h])->toBe([64, 64])
        ->and(brandingDraft()['identity']['favicon'])->toBe($file);
});

it('flattens backgrounds and banners and keeps at most five banners', function () {
    $bg = uploadBranding($this, 'login_background', UploadedFile::fake()->image('bg.png', 2400, 1200))->assertOk()->json('file');
    [$w, $h] = getimagesizefromstring(Storage::disk('local')->get('branding/'.$bg));
    expect([$w, $h])->toBe([1920, 960])
        ->and(ord(Storage::disk('local')->get('branding/'.$bg)[25]))->toBe(2) // PNG colour type 2: RGB, no alpha
        ->and(brandingDraft()['login']['background_image'])->toBe($bg)
        ->and(brandingDraft()['login']['background_type'])->toBe('image');

    foreach (range(1, 5) as $i) {
        uploadBranding($this, 'banner', UploadedFile::fake()->image("b{$i}.png", 800, 300))->assertOk();
    }
    expect(brandingDraft()['login']['banners'])->toHaveCount(5);
    uploadBranding($this, 'banner', UploadedFile::fake()->image('b6.png', 800, 300))->assertUnprocessable()->assertJsonValidationErrors('file');
    expect(Storage::disk('local')->files('branding'))->toHaveCount(6);
});

it('refuses svg and oversized files', function () {
    $svg = UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
    uploadBranding($this, 'logo_light', $svg)->assertUnprocessable()->assertJsonValidationErrors('file');

    uploadBranding($this, 'logo_light', UploadedFile::fake()->image('big.png', 10, 10)->size(6000))->assertUnprocessable()->assertJsonValidationErrors('file');
    uploadBranding($this, 'nonsense', UploadedFile::fake()->image('a.png', 10, 10))->assertUnprocessable()->assertJsonValidationErrors('kind');

    expect(Storage::disk('local')->files('branding'))->toBe([]);
});

it('404s for traversal and non-branding paths', function () {
    Storage::disk('local')->put('.env', 'SECRET=1');
    $certificate = Str::uuid().'.png';
    Storage::disk('local')->put('certificates/'.$certificate, 'pdf-ish');

    $this->get('/branding/..%2F.env')->assertNotFound();
    $this->get('/branding/../.env')->assertNotFound();
    $this->get('/branding/abc.png')->assertNotFound();
    $this->get('/branding/'.$certificate)->assertNotFound();
    $this->get('/branding/certificates/'.$certificate)->assertNotFound();
    $this->get('/branding/'.strtoupper(Str::uuid()).'.png')->assertNotFound();
});

it('shows the published logo and favicon in the layouts', function () {
    $logo = uploadBranding($this, 'logo_light', UploadedFile::fake()->image('l.png', 200, 80))->json('file');
    $dark = uploadBranding($this, 'logo_dark', UploadedFile::fake()->image('d.png', 200, 80))->json('file');
    $favicon = uploadBranding($this, 'favicon', UploadedFile::fake()->image('f.png', 64, 64))->json('file');

    // Draft only: nothing shows yet.
    auth()->logout();
    $this->get('/login')->assertDontSee(route('branding.show', $logo));

    $this->actingAs($this->admin)->post(route('admin.appearance.publish'));
    auth()->logout();
    app()->forgetInstance(AppearanceStore::class);
    $this->get('/login')->assertSee('<link rel="icon" type="image/png" href="'.route('branding.show', $favicon).'">', false)
        ->assertSee(route('branding.show', $logo))->assertDontSee(route('branding.show', $dark));
    $this->get('/')->assertSee(route('branding.show', $logo));

    // A dark header uses the dark logo; the white menu drawer keeps the light one.
    $store = app(AppearanceStore::class);
    $draft = $store->draft();
    $draft['colours']['header_bg'] = '#101828';
    $store->saveDraft($draft);
    $store->publish($this->admin);
    app()->forgetInstance(AppearanceStore::class);
    $html = $this->actingAs($this->admin)->get(route('admin.dashboard'))->getContent();
    $header = substr($html, strpos($html, '<header'), strpos($html, '</header>') - strpos($html, '<header'));
    $drawer = substr($html, strpos($html, 'id="app-mobile-menu"'));
    expect($header)->toContain(route('branding.show', $dark))->not->toContain(route('branding.show', $logo))
        ->and(substr($drawer, 0, strpos($drawer, 'aria-label="Close menu"')))->toContain(route('branding.show', $logo));
});
