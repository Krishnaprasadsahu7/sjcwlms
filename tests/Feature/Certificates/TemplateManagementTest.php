<?php

use App\Models\AuditLog;
use App\Models\CertificateTemplate;
use App\Models\Course;
use App\Models\Department;
use App\Models\GradeBand;
use App\Models\TemplateAsset;
use App\Models\User;
use App\Support\Certificates\DefaultLayout;
use App\Support\Certificates\TemplateElements;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    $this->dept = Department::factory()->create();
    $this->admin = User::factory()->deptAdmin($this->dept)->create();
});

it('creates a template with a default first version and saves new versions', function () {
    $this->actingAs($this->admin)->post(route('admin.templates.store'), ['name' => 'Main'])->assertRedirect();
    $t = CertificateTemplate::firstWhere('name', 'Main');
    // The brief wrote latestVersion()->elements; latestVersion() is a HasOne relation, so read the loaded model.
    expect($t->versions()->count())->toBe(1)->and($t->latestVersion->elements)->not->toBeEmpty();
    $els = $t->latestVersion->elements;
    $this->actingAs($this->admin)->postJson(route('admin.templates.versions.store', $t), ['page_size' => 'A4', 'orientation' => 'landscape', 'background_asset_id' => null, 'elements' => $els])
        ->assertOk()->assertJson(['version' => 2]);
    expect(AuditLog::where('action', 'template.version_saved')->exists())->toBeTrue();
    $this->actingAs($this->admin)->postJson(route('admin.templates.versions.store', $t), ['page_size' => 'A4', 'orientation' => 'landscape', 'elements' => [['type' => 'field', 'field' => 'password', 'x' => 1, 'y' => 1, 'w' => 5, 'h' => 5]]])
        ->assertStatus(422);
});

it('previews a PDF without saving', function () {
    $t = CertificateTemplate::factory()->for($this->dept)->withVersion()->create();
    $this->actingAs($this->admin)->postJson(route('admin.templates.preview', $t), ['page_size' => 'A4', 'orientation' => 'landscape', 'elements' => $t->latestVersion->elements])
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

// Beyond the brief: controller rulings for Task 3.

it('renders the templates page, the designer placeholder and the grade bands page', function () {
    $t = CertificateTemplate::factory()->for($this->dept)->withVersion()->create(['name' => 'Classic']);
    $this->dept->update(['default_template_id' => $t->id]);
    Course::factory()->for($this->dept)->create(['template_id' => $t->id]);

    $this->actingAs($this->admin)->get(route('admin.templates.index'))->assertOk()
        ->assertSee('Certificate templates')->assertSee('Classic')->assertSee('Default')->assertSee('Used by 1 course');
    $this->actingAs($this->admin)->get(route('admin.templates.edit', $t))->assertOk()->assertSee('Classic');
    GradeBand::create(['department_id' => $this->dept->id, 'min_percent' => 90, 'label' => 'A']);
    $this->actingAs($this->admin)->get(route('admin.grade-bands.edit', $this->dept))->assertOk()->assertSee('Grade bands');
});

it('shows the empty state and keeps faculty off the templates page', function () {
    $this->actingAs($this->admin)->get(route('admin.templates.index'))->assertOk()->assertSee('No templates yet');
    $this->actingAs(User::factory()->faculty($this->dept)->create())->get(route('admin.templates.index'))->assertForbidden();
});

it('restores an old version as a new version', function () {
    $t = CertificateTemplate::factory()->for($this->dept)->withVersion()->create();
    $this->actingAs($this->admin)->postJson(route('admin.templates.versions.store', $t), ['page_size' => 'Letter', 'orientation' => 'portrait', 'elements' => []])->assertOk()->assertJson(['version' => 2]);

    $this->actingAs($this->admin)->post(route('admin.templates.restore', $t), ['version' => 1])->assertRedirect();
    $latest = $t->fresh()->latestVersion;
    expect($latest->version)->toBe(3)->and($latest->page_size)->toBe('A4')->and($latest->orientation)->toBe('landscape')
        ->and($latest->elements)->toBe($t->versions()->firstWhere('version', 1)->elements)
        ->and($latest->created_by)->toBe($this->admin->id);
    $this->actingAs($this->admin)->post(route('admin.templates.restore', $t), ['version' => 99])->assertSessionHasErrors('version');

    // Restoring is a save too: both the save (twice: v2 and v3) and the restore are logged.
    expect(AuditLog::where('action', 'template.version_saved')->pluck('details')->pluck('version')->all())->toBe([2, 3])
        ->and(AuditLog::where('action', 'template.version_restored')->sole()->details)->toEqual(['template_id' => $t->id, 'from_version' => 1, 'version' => 3]);
});

it('checks the background asset type and department', function () {
    $t = CertificateTemplate::factory()->for($this->dept)->withVersion()->create();
    $logo = TemplateAsset::factory()->create(['department_id' => $this->dept->id, 'type' => 'logo']);
    $bg = TemplateAsset::factory()->create(['department_id' => $this->dept->id, 'type' => 'background']);
    $foreignBg = TemplateAsset::factory()->create(['type' => 'background']);
    $payload = fn ($id) => ['page_size' => 'A4', 'orientation' => 'landscape', 'background_asset_id' => $id, 'elements' => []];

    $this->actingAs($this->admin)->postJson(route('admin.templates.versions.store', $t), $payload($logo->id))->assertStatus(422)->assertJsonValidationErrors('background_asset_id');
    $this->actingAs($this->admin)->postJson(route('admin.templates.versions.store', $t), $payload($foreignBg->id))->assertStatus(422)->assertJsonValidationErrors('background_asset_id');
    $this->actingAs($this->admin)->postJson(route('admin.templates.versions.store', $t), ['page_size' => 'A3', 'orientation' => 'landscape', 'elements' => []])->assertStatus(422);
    $this->actingAs($this->admin)->postJson(route('admin.templates.versions.store', $t), $payload($bg->id))->assertOk();
    expect($t->fresh()->latestVersion->background_asset_id)->toBe($bg->id);
});

it('archives, unarchives and sets the department default', function () {
    $t = CertificateTemplate::factory()->for($this->dept)->withVersion()->create();

    $this->actingAs($this->admin)->post(route('admin.templates.default', $t))->assertRedirect();
    expect($this->dept->fresh()->default_template_id)->toBe($t->id);

    $this->actingAs($this->admin)->post(route('admin.templates.archive', $t))->assertRedirect();
    expect($t->fresh()->is_archived)->toBeTrue();
    $this->actingAs($this->admin)->get(route('admin.templates.index'))->assertSee('Default (archived — not used)');

    // An archived template can't become the default.
    $other = CertificateTemplate::factory()->for($this->dept)->withVersion()->archived()->create();
    $this->actingAs($this->admin)->post(route('admin.templates.default', $other))->assertSessionHasErrors();
    expect($this->dept->fresh()->default_template_id)->toBe($t->id);

    $this->actingAs($this->admin)->post(route('admin.templates.unarchive', $t))->assertRedirect();
    expect($t->fresh()->is_archived)->toBeFalse();

    $logs = AuditLog::where('action', 'template.default_set')->get();
    expect($logs)->toHaveCount(1)->and($logs[0]->details)->toEqual(['department_id' => $this->dept->id, 'template_id' => $t->id])
        ->and(AuditLog::where('action', 'template.set_default')->exists())->toBeFalse()
        ->and(AuditLog::whereIn('action', ['template.archived', 'template.unarchived'])->count())->toBe(2);
});

it('lets the super admin work in any department', function () {
    $super = User::factory()->superAdmin()->create();
    $this->actingAs($super)->post(route('admin.templates.store'), ['name' => 'No dept'])->assertSessionHasErrors('department_id');
    $this->actingAs($super)->post(route('admin.templates.store'), ['name' => 'Super', 'department_id' => $this->dept->id])->assertRedirect();
    expect(CertificateTemplate::firstWhere('name', 'Super')->department_id)->toBe($this->dept->id);

    // A dept admin's department_id is ignored.
    $other = Department::factory()->create();
    $this->actingAs($this->admin)->post(route('admin.templates.store'), ['name' => 'Mine', 'department_id' => $other->id])->assertRedirect();
    expect(CertificateTemplate::firstWhere('name', 'Mine')->department_id)->toBe($this->dept->id);

    $res = $this->actingAs($super)->post(route('admin.template-assets.store'), ['type' => 'logo', 'department_id' => $other->id, 'file' => UploadedFile::fake()->image('l.png', 50, 50)])->assertOk();
    expect(TemplateAsset::find($res->json('id'))->department_id)->toBe($other->id);
    $this->actingAs($super)->get(route('admin.templates.index', ['department_id' => $other->id]))->assertOk();
});

it('streams assets privately and copies the department logo', function () {
    $asset = TemplateAsset::factory()->png()->create(['department_id' => $this->dept->id]);
    $res = $this->actingAs($this->admin)->get(route('admin.template-assets.show', $asset))->assertOk()->assertHeader('content-type', 'image/png');
    expect($res->headers->get('cache-control'))->toContain('private');

    $this->actingAs($this->admin)->postJson(route('admin.template-assets.logo'))->assertStatus(422);

    Storage::fake('public');
    $img = imagecreatetruecolor(30, 30);
    ob_start();
    imagejpeg($img);
    Storage::disk('public')->put('departments/logo.jpg', (string) ob_get_clean());
    $this->dept->update(['logo_path' => 'departments/logo.jpg']);

    $res = $this->actingAs($this->admin)->postJson(route('admin.template-assets.logo'))->assertOk()->assertJsonStructure(['id', 'url']);
    $logo = TemplateAsset::find($res->json('id'));
    expect($logo->type)->toBe('logo')->and($logo->path)->toEndWith('.png')->and($logo->department_id)->toBe($this->dept->id);
    Storage::disk('local')->assertExists($logo->path);
    expect(substr(Storage::disk('local')->get($logo->path), 0, 8))->toBe("\x89PNG\r\n\x1a\n");
});

it('lets admins, not faculty, choose a course template', function () {
    $t = CertificateTemplate::factory()->for($this->dept)->withVersion()->create();
    $archived = CertificateTemplate::factory()->for($this->dept)->withVersion()->archived()->create();
    $foreign = CertificateTemplate::factory()->withVersion()->create();
    $course = Course::factory()->for($this->dept)->create();
    $put = fn (User $u, $templateId) => $this->actingAs($u)->put(route('admin.courses.update', $course), ['title' => $course->title, 'template_id' => $templateId, 'starts_on' => '2026-01-01', 'ends_on' => '2030-12-31']);

    $put($this->admin, $foreign->id)->assertSessionHasErrors('template_id');
    $put($this->admin, $archived->id)->assertSessionHasErrors('template_id');
    $put($this->admin, $t->id)->assertSessionHasNoErrors();
    expect($course->fresh()->template_id)->toBe($t->id);

    $faculty = User::factory()->faculty($this->dept)->create();
    $course->faculty()->attach($faculty);
    $put($faculty, null)->assertSessionHasNoErrors();
    expect($course->fresh()->template_id)->toBe($t->id);

    // A template archived after it was chosen does not block saving other fields.
    $t->update(['is_archived' => true]);
    $put($this->admin, $t->id)->assertSessionHasNoErrors();
    $put($this->admin, '')->assertSessionHasNoErrors();
    expect($course->fresh()->template_id)->toBeNull();
});

it('lets the department form choose a default template', function () {
    $t = CertificateTemplate::factory()->for($this->dept)->withVersion()->create();
    $foreign = CertificateTemplate::factory()->withVersion()->create();

    $this->actingAs($this->admin)->put(route('admin.departments.update', $this->dept), ['default_template_id' => $foreign->id])->assertSessionHasErrors('default_template_id');
    $this->actingAs($this->admin)->put(route('admin.departments.update', $this->dept), ['default_template_id' => $t->id])->assertSessionHasNoErrors();
    expect($this->dept->fresh()->default_template_id)->toBe($t->id);
    $log = AuditLog::where('action', 'template.default_set')->sole();
    expect($log->details)->toEqual(['department_id' => $this->dept->id, 'template_id' => $t->id]);

    // Saving without a change logs nothing more; clearing it logs a null template.
    $this->actingAs($this->admin)->put(route('admin.departments.update', $this->dept), ['default_template_id' => $t->id])->assertSessionHasNoErrors();
    expect(AuditLog::where('action', 'template.default_set')->count())->toBe(1);
    $this->actingAs($this->admin)->put(route('admin.departments.update', $this->dept), ['default_template_id' => ''])->assertSessionHasNoErrors();
    expect(AuditLog::where('action', 'template.default_set')->latest('id')->first()->details)->toEqual(['department_id' => $this->dept->id, 'template_id' => null]);

    $this->actingAs($this->admin)->get(route('admin.departments.edit', $this->dept))->assertOk()->assertSee('Default certificate template');
});

it('refuses images with too many pixels before decoding them', function () {
    $upload = fn (int $w, int $h) => $this->actingAs($this->admin)->post(route('admin.template-assets.store'), [
        'type' => 'background', 'file' => UploadedFile::fake()->createWithContent('big.png', largePng($w, $h)),
    ]);

    $upload(7000, 100)->assertSessionHasErrors(['file' => 'This image is too large — use one at most 6000 pixels a side and 16 megapixels in all.']);
    $upload(4100, 4000)->assertSessionHasErrors('file'); // under 6000 a side but over 16 megapixels
    expect(Storage::disk('local')->allFiles())->toBe([]);
    $upload(4000, 4000)->assertOk();

    Storage::fake('public');
    Storage::disk('public')->put('departments/huge.png', largePng(100, 7000));
    $this->dept->update(['logo_path' => 'departments/huge.png']);
    $this->actingAs($this->admin)->postJson(route('admin.template-assets.logo'))->assertStatus(422)->assertJsonValidationErrors('logo');
});

it('removes the stored file when the asset row cannot be saved', function () {
    TemplateAsset::creating(fn () => throw new RuntimeException('insert failed'));

    $this->actingAs($this->admin)->post(route('admin.template-assets.store'), ['type' => 'image', 'file' => UploadedFile::fake()->image('a.png', 40, 40)])
        ->assertStatus(500);
    expect(Storage::disk('local')->allFiles())->toBe([]);
});

it('throttles previews', function () {
    expect(app('router')->getRoutes()->getByName('admin.templates.preview')->gatherMiddleware())->toContain('throttle:30,1');
});

it('starts new templates from a valid classic layout', function () {
    $els = DefaultLayout::elements();
    expect(TemplateElements::validate($els, $this->dept->id))->toBe($els)
        ->and(collect($els)->where('type', 'signature')->count())->toBe(2)
        ->and(collect($els)->firstWhere('type', 'sentence')['text'])->toStartWith('This is to certify that {student_name}');
});

/** A truecolor PNG: a navy block on a background that is fully transparent ($transparent) or opaque grey. */
function assetPng(int $width, int $height, bool $transparent): string
{
    $img = imagecreatetruecolor($width, $height);
    imagealphablending($img, false);
    imagesavealpha($img, true);
    imagefill($img, 0, 0, $transparent ? imagecolorallocatealpha($img, 0, 0, 0, 127) : imagecolorallocate($img, 200, 200, 200));
    imagefilledrectangle($img, 0, 0, intdiv($width, 2), intdiv($height, 2), imagecolorallocate($img, 28, 37, 99));
    ob_start();
    imagepng($img, null, 1);
    $bytes = (string) ob_get_clean();
    imagedestroy($img);

    return $bytes;
}

/** The PNG IHDR colour type: 2 = RGB (no alpha channel), 6 = RGBA. */
function pngColourType(string $png): int
{
    return ord($png[25]);
}

it('downscales uploaded backgrounds and flattens them onto white without an alpha channel', function () {
    $res = $this->actingAs($this->admin)->post(route('admin.template-assets.store'), [
        'type' => 'background', 'file' => UploadedFile::fake()->createWithContent('bg.png', assetPng(5000, 3000, true)),
    ])->assertOk();

    $png = Storage::disk('local')->get(TemplateAsset::find($res->json('id'))->path);
    [$w, $h] = getimagesizefromstring($png);
    expect([$w, $h])->toBe([3508, 2105])->and(pngColourType($png))->toBe(2);

    // The transparent area became white; the navy block survived.
    $img = imagecreatefromstring($png);
    expect(imagecolorat($img, 3400, 2000) & 0xFFFFFF)->toBe(0xFFFFFF)
        ->and(imagecolorat($img, 10, 10) & 0xFFFFFF)->toBe(0x1C2563);
});

it('keeps alpha only on logos and signatures that are transparent, and caps them at 1500 px', function () {
    $upload = function (string $type, string $name, string $bytes) {
        $res = $this->actingAs($this->admin)->post(route('admin.template-assets.store'), [
            'type' => $type, 'file' => UploadedFile::fake()->createWithContent($name, $bytes),
        ])->assertOk();

        return Storage::disk('local')->get(TemplateAsset::find($res->json('id'))->path);
    };

    $sig = $upload('signature', 'sig.png', assetPng(2400, 600, true));
    expect(array_slice(getimagesizefromstring($sig), 0, 2))->toBe([1500, 375])->and(pngColourType($sig))->toBe(6);
    expect((imagecolorat(imagecreatefromstring($sig), 1400, 300) >> 24) & 0x7F)->toBe(127);

    $logo = $upload('logo', 'logo.png', assetPng(800, 800, false));
    expect(array_slice(getimagesizefromstring($logo), 0, 2))->toBe([800, 800])->and(pngColourType($logo))->toBe(2);

    $photo = UploadedFile::fake()->image('p.jpg', 3000, 2000);
    $jpg = $upload('image', 'photo.jpg', (string) file_get_contents($photo->getRealPath()));
    expect(array_slice(getimagesizefromstring($jpg), 0, 2))->toBe([1500, 1000])->and(pngColourType($jpg))->toBe(2);

    // The department-logo copy goes through the same rules.
    Storage::fake('public');
    Storage::disk('public')->put('departments/logo.png', assetPng(3000, 3000, true));
    $this->dept->update(['logo_path' => 'departments/logo.png']);
    $res = $this->actingAs($this->admin)->postJson(route('admin.template-assets.logo'))->assertOk();
    $copied = Storage::disk('local')->get(TemplateAsset::find($res->json('id'))->path);
    expect(array_slice(getimagesizefromstring($copied), 0, 2))->toBe([1500, 1500])->and(pngColourType($copied))->toBe(6);
});
