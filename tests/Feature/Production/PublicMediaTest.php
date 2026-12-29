<?php

use App\Models\Course;
use App\Models\Department;
use App\Models\User;
use App\Support\PublicMedia;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(fn () => Storage::fake('public'));

it('serves course covers and department logos from the public disk', function (string $path, string $type) {
    Storage::disk('public')->put($path, 'image-bytes');

    $response = $this->get('/media/'.$path)->assertOk()
        ->assertHeader('Content-Type', $type)
        ->assertHeader('X-Content-Type-Options', 'nosniff');

    expect($response->headers->get('Cache-Control'))->toContain('public')->toContain('max-age=31536000')->toContain('immutable')
        ->and($response->headers->has('Set-Cookie'))->toBeFalse()
        ->and($response->streamedContent())->toBe('image-bytes');
})->with([
    'cover' => fn () => ['courses/covers/'.Str::uuid().'.webp', 'image/webp'],
    'uuid png logo' => fn () => ['departments/'.Str::uuid().'.png', 'image/png'],
    'png logo' => fn () => ['departments/'.Str::random(40).'.png', 'image/png'],
    'jpg logo' => fn () => ['departments/'.Str::random(40).'.jpg', 'image/jpeg'],
    'jpeg logo' => fn () => ['departments/'.Str::random(40).'.jpeg', 'image/jpeg'],
    'webp logo' => fn () => ['departments/'.Str::random(40).'.webp', 'image/webp'],
]);

it('refuses anything that is not a stored cover or logo', function (string $url) {
    Storage::disk('public')->put('.env', 'APP_KEY=secret');
    Storage::disk('public')->put('departments/x.php', '<?php echo 1;');
    Storage::disk('public')->put('certificates/2026/0b0e8f3c-1d2a-4c55-9a7b-2f6e8d1c0a11.pdf', '%PDF');
    Storage::disk('public')->put('branding/0b0e8f3c-1d2a-4c55-9a7b-2f6e8d1c0a11.png', 'png');
    // Files that exist under names the pattern must still refuse (case variants).
    Storage::disk('public')->put('courses/covers/1C1E8F3C-1D2A-4C55-9A7B-2F6E8D1C0A22.webp', 'webp');
    Storage::disk('public')->put('courses/covers/1c1e8f3c-1d2a-4c55-9a7b-2f6e8d1c0a33.WEBP', 'webp');
    Storage::disk('public')->put('departments/'.str_repeat('c', 40).'.PNG', 'png');
    Storage::disk('public')->put('departments/1C1E8F3C-1D2A-4C55-9A7B-2F6E8D1C0A22.png', 'png');

    $this->get($url)->assertNotFound();
})->with([
    'encoded traversal' => '/media/..%2F.env',
    'dot-dot traversal' => '/media/courses/covers/../../.env',
    'encoded dot-dot in folder' => '/media/courses/covers/%2E%2E/%2E%2E/.env',
    'certificate pdf' => '/media/certificates/2026/0b0e8f3c-1d2a-4c55-9a7b-2f6e8d1c0a11.pdf',
    'branding image' => '/media/branding/0b0e8f3c-1d2a-4c55-9a7b-2f6e8d1c0a11.png',
    'php file' => '/media/departments/x.php',
    'svg logo' => '/media/departments/'.str_repeat('a', 40).'.svg',
    'cover with another type' => '/media/courses/covers/0b0e8f3c-1d2a-4c55-9a7b-2f6e8d1c0a11.png',
    'missing cover' => '/media/courses/covers/0b0e8f3c-1d2a-4c55-9a7b-2f6e8d1c0a11.webp',
    'missing logo' => '/media/departments/'.str_repeat('b', 40).'.png',
    'empty' => '/media/',
    'encoded backslash traversal' => '/media/courses/covers/..%5C..%5C.env',
    'backslash in folder' => '/media/courses%5Ccovers%5C0b0e8f3c-1d2a-4c55-9a7b-2f6e8d1c0a11.webp',
    'null byte' => '/media/courses/covers/0b0e8f3c-1d2a-4c55-9a7b-2f6e8d1c0a11.webp%00.png',
    'double slash' => '/media//courses/covers/0b0e8f3c-1d2a-4c55-9a7b-2f6e8d1c0a11.webp',
    'double slash inside' => '/media/courses//covers/0b0e8f3c-1d2a-4c55-9a7b-2f6e8d1c0a11.webp',
    'uppercase uuid' => '/media/courses/covers/1C1E8F3C-1D2A-4C55-9A7B-2F6E8D1C0A22.webp',
    'uppercase cover extension' => '/media/courses/covers/1c1e8f3c-1d2a-4c55-9a7b-2f6e8d1c0a33.WEBP',
    'uppercase uuid logo' => '/media/departments/1C1E8F3C-1D2A-4C55-9A7B-2F6E8D1C0A22.png',
    'uppercase logo extension' => '/media/departments/'.str_repeat('c', 40).'.PNG',
]);

it('builds media urls only for stored paths', function () {
    expect(PublicMedia::url(null))->toBeNull()
        ->and(PublicMedia::url(''))->toBeNull()
        ->and(PublicMedia::url('courses/covers/0b0e8f3c-1d2a-4c55-9a7b-2f6e8d1c0a11.webp'))
        ->toBe(url('/media/courses/covers/0b0e8f3c-1d2a-4c55-9a7b-2f6e8d1c0a11.webp'));
});

it('uses the media route in the course card and admin lists', function () {
    $d = Department::factory()->create(['logo_path' => 'departments/'.Str::random(40).'.png']);
    Course::factory()->for($d)->published()->create(['title' => 'Covered', 'cover_path' => 'courses/covers/'.Str::uuid().'.webp']);

    $this->actingAs(User::factory()->create())->get(route('student.catalogue'))->assertOk()
        ->assertSee('/media/courses/covers/', false)->assertDontSee('/storage/', false);

    $admin = User::factory()->superAdmin()->create();
    $this->actingAs($admin)->get(route('admin.courses.index'))->assertOk()
        ->assertSee('/media/courses/covers/', false)->assertDontSee('/storage/', false);
    $this->actingAs($admin)->get(route('admin.courses.edit', Course::first()))->assertOk()
        ->assertSee('/media/courses/covers/', false)->assertDontSee('/storage/', false);
    $this->actingAs($admin)->get(route('admin.departments.index'))->assertOk()
        ->assertSee('/media/departments/', false)->assertDontSee('/storage/', false);
    $this->actingAs($admin)->get(route('admin.departments.edit', $d))->assertOk()
        ->assertSee('/media/departments/', false)->assertDontSee('/storage/', false);
});

it('serves a cover uploaded through the course form', function () {
    $d = Department::factory()->create();
    $admin = User::factory()->deptAdmin($d)->create();
    $this->actingAs($admin)->post(route('admin.courses.store'), ['title' => 'T', 'cover' => UploadedFile::fake()->image('c.png', 800, 450), 'starts_on' => '2026-01-01', 'ends_on' => '2030-12-31'])->assertRedirect();

    $this->get(PublicMedia::url(Course::firstWhere('title', 'T')->cover_path))->assertOk()->assertHeader('Content-Type', 'image/webp');
});

it('serves a logo uploaded through the department form', function () {
    $admin = User::factory()->superAdmin()->create();
    $this->actingAs($admin)->post(route('admin.departments.store'), [
        'name' => 'Optics', 'code' => 'OPT', 'logo' => UploadedFile::fake()->image('l.jpg', 200, 200),
    ])->assertRedirect();

    $path = Department::firstWhere('code', 'OPT')->logo_path;
    expect($path)->toMatch('/^departments\/[0-9a-f-]{36}\.png$/');
    $this->get(PublicMedia::url($path))->assertOk()->assertHeader('Content-Type', 'image/png');
});
