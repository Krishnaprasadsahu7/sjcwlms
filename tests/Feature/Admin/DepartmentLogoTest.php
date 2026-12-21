<?php

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(fn () => Storage::fake('public'));

function pngBytes(int $w, int $h, bool $comment = false): string
{
    $im = imagecreatetruecolor($w, $h);
    imagefill($im, 0, 0, imagecolorallocate($im, 10, 120, 200));
    ob_start();
    imagepng($im);
    $png = (string) ob_get_clean();
    if ($comment) {
        $chunk = 'tEXt'."Comment\0secret-metadata";
        $png = substr($png, 0, 33).pack('N', strlen($chunk) - 4).$chunk.pack('N', crc32($chunk)).substr($png, 33);
    }

    return $png;
}

it('re-encodes an uploaded logo to a 600px png without metadata and deletes the old one', function () {
    $admin = User::factory()->superAdmin()->create();
    $old = 'departments/'.Str::random(40).'.png';
    Storage::disk('public')->put($old, 'old');
    $d = Department::factory()->create(['logo_path' => $old]);

    $file = UploadedFile::fake()->createWithContent('logo.png', pngBytes(2000, 1000, true));
    expect($file->get())->toContain('secret-metadata');

    $this->actingAs($admin)->put(route('admin.departments.update', $d), ['name' => $d->name, 'code' => $d->code, 'logo' => $file])->assertRedirect();

    $path = $d->fresh()->logo_path;
    expect($path)->toMatch('/^departments\/[0-9a-f-]{36}\.png$/');
    $bytes = Storage::disk('public')->get($path);
    expect($bytes)->not->toContain('secret-metadata')->not->toContain('tEXt')->not->toContain('eXIf')
        ->and(array_slice(getimagesizefromstring($bytes), 0, 2))->toBe([600, 300]);
    Storage::disk('public')->assertMissing($old);
});

it('rejects a non-image renamed to png and stores nothing', function () {
    $admin = User::factory()->superAdmin()->create();
    $this->actingAs($admin)->post(route('admin.departments.store'), [
        'name' => 'Fake', 'code' => 'FKE', 'logo' => UploadedFile::fake()->createWithContent('logo.png', 'not an image at all'),
    ])->assertSessionHasErrors('logo');

    expect(Storage::disk('public')->allFiles())->toBe([])->and(Department::where('code', 'FKE')->exists())->toBeFalse();
});

it('converts legacy logos with lms:reencode-logos', function () {
    $jpg = imagecreatetruecolor(900, 300);
    ob_start();
    imagejpeg($jpg);
    $jpgBytes = (string) ob_get_clean();

    Storage::disk('public')->put($a = 'departments/'.Str::random(40).'.jpg', $jpgBytes);
    Storage::disk('public')->put($b = 'departments/'.Str::random(40).'.png', pngBytes(100, 100));
    Storage::disk('public')->put($bad = 'departments/'.Str::random(40).'.png', 'garbage');
    $missing = 'departments/'.Str::random(40).'.png';
    $da = Department::factory()->create(['logo_path' => $a]);
    $db = Department::factory()->create(['logo_path' => $b]);
    $dm = Department::factory()->create(['logo_path' => $missing]);
    $dx = Department::factory()->create(['logo_path' => $bad]);

    $this->artisan('lms:reencode-logos', ['--dry-run' => true])->expectsOutputToContain('2 would be converted')->assertSuccessful();
    expect($da->fresh()->logo_path)->toBe($a);
    Storage::disk('public')->assertExists($a);

    $this->artisan('lms:reencode-logos')
        ->expectsOutputToContain('file missing, skipped')
        ->expectsOutputToContain('file unreadable')
        ->expectsOutputToContain('2 converted')
        ->assertSuccessful();

    foreach ([$da, $db] as $d) {
        expect($d->fresh()->logo_path)->toMatch('/^departments\/[0-9a-f-]{36}\.png$/');
        Storage::disk('public')->assertExists($d->fresh()->logo_path);
    }
    Storage::disk('public')->assertMissing($a);
    Storage::disk('public')->assertMissing($b);
    expect($dm->fresh()->logo_path)->toBe($missing)->and($dx->fresh()->logo_path)->toBe($bad);
    Storage::disk('public')->assertExists($bad);
    expect(AuditLog::where('action', 'department.logo_reencoded')->count())->toBe(2);

    $this->artisan('lms:reencode-logos')->expectsOutputToContain('0 converted')->assertSuccessful();
});

it('still copies a re-encoded logo into certificate assets', function () {
    $admin = User::factory()->superAdmin()->create();
    Storage::fake('local');
    $this->actingAs($admin)->post(route('admin.departments.store'), [
        'name' => 'Logo', 'code' => 'LGO', 'logo' => UploadedFile::fake()->createWithContent('l.png', pngBytes(300, 300)),
    ])->assertRedirect();
    expect(Department::firstWhere('code', 'LGO')->logo_path)->toMatch('/^departments\/[0-9a-f-]{36}\.png$/');
});
