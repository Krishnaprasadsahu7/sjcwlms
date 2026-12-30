<?php

use App\Models\AuditLog;
use App\Models\Certificate;
use App\Models\CertificateTemplate;
use App\Models\CertificateTemplateVersion;
use App\Models\Course;
use App\Models\Department;
use App\Models\Enrollment;
use App\Models\Question;
use App\Models\TemplateAsset;
use App\Models\User;
use App\Services\Certificates\CertificateRenderer;
use App\Services\Quiz\QuizAttempts;
use App\Support\Certificates\DefaultLayout;
use App\Support\Certificates\FieldValues;
use App\Support\Certificates\PrincipalSignature;
use App\Support\Certificates\TemplateElements;
use App\Support\Settings;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Smalot\PdfParser\Parser;

/*
 * Certificate signatures (docs/superpowers/specs/2026-12-29-certificate-signatures-design.md):
 * the Principal's signature is set once for the college; each department sets its HoD's.
 */

beforeEach(function () {
    Storage::fake('local');
    config(['certificates.compress' => false]);
});

/** A small transparent PNG with an ink stroke, plus trailing bytes that re-encoding must drop. */
function signaturePng(int $w = 300, int $h = 100, string $trailer = ''): string
{
    $img = imagecreatetruecolor($w, $h);
    imagealphablending($img, false);
    imagesavealpha($img, true);
    imagefill($img, 0, 0, imagecolorallocatealpha($img, 0, 0, 0, 127));
    imagesetthickness($img, 4);
    imageline($img, 10, $h - 20, $w - 10, 20, imagecolorallocate($img, 20, 30, 90));
    ob_start();
    imagepng($img);
    $bytes = (string) ob_get_clean();
    imagedestroy($img);

    return $bytes.$trailer;
}

function signatureUpload(string $name = 'sign.png', string $trailer = ''): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, signaturePng(trailer: $trailer));
}

/** Store a Principal signature directly (as the settings page would). */
function setPrincipal(string $name = 'Dr. P. Menon', string $title = 'Principal', bool $image = true): void
{
    $path = null;
    if ($image) {
        $path = 'principal-signature/test.png';
        Storage::disk('local')->put($path, signaturePng());
    }
    Settings::set(PrincipalSignature::KEY, ['path' => $path, 'name' => $name, 'title' => $title]);
}

// ---- Principal's signature (super admin, Settings) ---------------------------------------

it('lets the super admin upload the Principal signature once, re-encoded, with name and title, and audits it', function () {
    $su = User::factory()->superAdmin()->create();
    $this->actingAs($su)->post(route('admin.settings.principal-signature.update'), [
        'signature' => signatureUpload(trailer: '<?php echo 1; ?>'),
        'name' => 'Dr. P. Menon',
        'title' => '',
    ])->assertRedirect(route('admin.settings.edit'))->assertSessionHasNoErrors();

    $p = PrincipalSignature::get();
    expect($p['name'])->toBe('Dr. P. Menon')
        ->and($p['title'])->toBe('Principal') // blank title falls back to the default
        ->and($p['path'])->toStartWith('principal-signature/');

    $stored = Storage::disk('local')->get($p['path']);
    expect($stored)->toStartWith("\x89PNG")->not->toContain('<?php');
    // Transparency is kept.
    $img = imagecreatefromstring($stored);
    expect((imagecolorat($img, 0, 0) >> 24) & 0x7F)->toBe(127);

    expect(AuditLog::where('action', 'settings.principal_signature_updated')->exists())->toBeTrue();

    // The settings page shows the card with the current image.
    $this->actingAs($su)->get(route('admin.settings.edit'))->assertOk()
        ->assertSee("Principal's signature", false)->assertSee('Dr. P. Menon')
        ->assertSee(route('admin.principal-signature.show'), false);
});

it('replaces the Principal image (keeping the old file for issued certificates), keeps it when only the name changes, and removes it', function () {
    $su = User::factory()->superAdmin()->create();
    $this->actingAs($su)->post(route('admin.settings.principal-signature.update'), ['signature' => signatureUpload(), 'name' => 'A'])->assertRedirect();
    $first = PrincipalSignature::get()['path'];

    $this->actingAs($su)->post(route('admin.settings.principal-signature.update'), ['name' => 'B', 'title' => 'Principal & Director'])->assertRedirect();
    expect(PrincipalSignature::get())->toMatchArray(['path' => $first, 'name' => 'B', 'title' => 'Principal & Director']);

    $this->actingAs($su)->post(route('admin.settings.principal-signature.update'), ['signature' => signatureUpload(), 'name' => 'B'])->assertRedirect();
    $second = PrincipalSignature::get()['path'];
    expect($second)->not->toBe($first)
        ->and(Storage::disk('local')->exists($first))->toBeTrue()
        ->and(Storage::disk('local')->exists($second))->toBeTrue();

    $this->actingAs($su)->delete(route('admin.settings.principal-signature.destroy'))->assertRedirect();
    expect(PrincipalSignature::get())->toMatchArray(['path' => null, 'name' => 'B'])
        ->and(Storage::disk('local')->exists($second))->toBeTrue();
});

it('saves the Principal name and title without an image', function () {
    $this->actingAs(User::factory()->superAdmin()->create())->post(route('admin.settings.principal-signature.update'), ['name' => 'Dr. New', 'title' => 'Principal (acting)'])
        ->assertRedirect(route('admin.settings.edit'))->assertSessionHasNoErrors();
    expect(PrincipalSignature::get())->toBe(['path' => null, 'name' => 'Dr. New', 'title' => 'Principal (acting)']);
});

it('validates the Principal upload', function () {
    $su = User::factory()->superAdmin()->create();
    $this->actingAs($su)->post(route('admin.settings.principal-signature.update'), ['signature' => UploadedFile::fake()->create('s.pdf', 10, 'application/pdf'), 'name' => 'A'])->assertSessionHasErrors('signature');
    $this->actingAs($su)->post(route('admin.settings.principal-signature.update'), ['signature' => UploadedFile::fake()->image('big.png')->size(2100), 'name' => 'A'])->assertSessionHasErrors('signature');
    $this->actingAs($su)->post(route('admin.settings.principal-signature.update'), ['signature' => signatureUpload(), 'name' => str_repeat('x', 101)])->assertSessionHasErrors('name');
    expect(Storage::disk('local')->allFiles())->toBe([]);
});

it('forbids the Principal signature to dept admins and faculty', function () {
    $dept = Department::factory()->create();
    foreach ([User::factory()->deptAdmin($dept)->create(), User::factory()->faculty($dept)->create()] as $user) {
        $this->actingAs($user)->post(route('admin.settings.principal-signature.update'), ['signature' => signatureUpload(), 'name' => 'X'])->assertForbidden();
        $this->actingAs($user)->delete(route('admin.settings.principal-signature.destroy'))->assertForbidden();
    }
    expect(Storage::disk('local')->allFiles())->toBe([])->and(PrincipalSignature::get()['path'])->toBeNull();
});

it('serves the Principal image to certificate admins only, and 404 when none is set', function () {
    $dept = Department::factory()->create();
    $su = User::factory()->superAdmin()->create();
    $this->actingAs($su)->get(route('admin.principal-signature.show'))->assertNotFound();

    setPrincipal();
    $this->actingAs($su)->get(route('admin.principal-signature.show'))->assertOk()->assertHeader('Content-Type', 'image/png');
    $this->actingAs(User::factory()->deptAdmin($dept)->create())->get(route('admin.principal-signature.show'))->assertOk();
    $this->actingAs(User::factory()->faculty($dept)->create())->get(route('admin.principal-signature.show'))->assertForbidden();
});

// ---- Validation ---------------------------------------------------------------------------

it('validates the signature source', function () {
    $d = Department::factory()->create();
    $mine = TemplateAsset::factory()->create(['department_id' => $d->id, 'type' => 'signature']);
    $foreign = TemplateAsset::factory()->create(['type' => 'signature']);
    $box = ['id' => 's', 'type' => 'signature', 'x' => 10, 'y' => 150, 'w' => 60, 'h' => 36];

    expect(fn () => TemplateElements::validate([$box + ['source' => 'dean']], $d->id))->toThrow(ValidationException::class, 'source');

    // A Principal element needs no asset and keeps no name, title or asset of its own.
    $p = TemplateElements::validate([$box + ['source' => 'principal', 'asset_id' => $mine->id, 'name' => 'X', 'title' => 'Y']], $d->id)[0];
    expect($p['source'])->toBe('principal')->and($p)->not->toHaveKeys(['asset_id', 'name', 'title']);

    // Department (the default when missing): today's rules, image optional, own department's asset only.
    $hod = TemplateElements::validate([$box + ['name' => 'Dr A', 'title' => 'Head of Department']], $d->id)[0];
    expect($hod)->toMatchArray(['source' => 'department', 'name' => 'Dr A', 'title' => 'Head of Department'])->not->toHaveKey('asset_id');
    expect(TemplateElements::validate([$box + ['source' => 'department', 'asset_id' => $mine->id]], $d->id)[0]['asset_id'])->toBe($mine->id);
    expect(fn () => TemplateElements::validate([$box + ['source' => 'department', 'asset_id' => $foreign->id]], $d->id))->toThrow(ValidationException::class, 'asset');
});

it('keeps the old classic layout valid', function () {
    $els = DefaultLayout::classicV1Elements();
    $out = TemplateElements::validate($els, Department::factory()->create()->id);
    expect(collect($out)->where('type', 'signature')->pluck('source')->all())->toBe(['department', 'department']);
});

// ---- Rendering ----------------------------------------------------------------------------

function principalVersion(array $extra = []): CertificateTemplateVersion
{
    $style = TemplateElements::STYLE_DEFAULTS + ['size' => 11];

    return CertificateTemplateVersion::factory()->create(['elements' => [
        ['id' => 'p', 'type' => 'signature', 'source' => 'principal', 'x' => 200, 'y' => 150, 'w' => 60, 'h' => 36, 'rotation' => 0, 'style' => ['size' => 11] + $style] + $extra,
    ]]);
}

it('renders a principal element with the college-wide image, name and title', function () {
    setPrincipal('Dr. P. Menon', 'Principal');
    $pdf = app(CertificateRenderer::class)->render(principalVersion(), FieldValues::sample(), null);

    expect((new Parser)->parseContent($pdf)->getText())->toContain('Dr. P. Menon')->toContain('Principal')
        ->and(preg_match_all('/\/I\d+ Do/', $pdf))->toBe(1);
});

it('renders only the title line for a principal element when the Principal is not set', function () {
    $pdf = app(CertificateRenderer::class)->render(principalVersion(['name' => 'Ignored', 'asset_id' => 1]), FieldValues::sample(), null);
    $text = (new Parser)->parseContent($pdf)->getText();

    expect($text)->toContain('Principal')->not->toContain('Ignored')
        ->and(preg_match_all('/\/I\d+ Do/', $pdf))->toBe(0);
});

it('draws the Principal in the HTML canvas from the setting', function () {
    setPrincipal('Dr. P. Menon', 'Principal');
    $els = [['id' => 'p', 'type' => 'signature', 'source' => 'principal', 'x' => 200, 'y' => 150, 'w' => 60, 'h' => 36, 'rotation' => 0, 'style' => []]];
    $html = Blade::render('<x-certificate-canvas :elements="$e" :values="$v" />', ['e' => $els, 'v' => FieldValues::sample()]);
    expect($html)->toContain('Dr. P. Menon')->toContain(route('admin.principal-signature.show'));

    // Outside the staff area (asset-urls given) the image is a data URI.
    $html = Blade::render('<x-certificate-canvas :elements="$e" :values="$v" :asset-urls="$u" />', ['e' => $els, 'v' => FieldValues::sample(), 'u' => ['principal' => 'data:image/png;base64,PPPP']]);
    expect($html)->toContain('data:image/png;base64,PPPP')->not->toContain(route('admin.principal-signature.show'));
});

// ---- Default layout -----------------------------------------------------------------------

it('puts the HoD at the bottom left and the Principal at the bottom right, with nothing overlapping', function () {
    $els = collect(DefaultLayout::elements())->keyBy('id');
    $hod = $els->firstWhere('source', 'department');
    $principal = $els->firstWhere('source', 'principal');

    expect($hod['title'])->toBe('Head of Department')
        ->and($hod['x'] + $hod['w'])->toBeLessThan(297 / 2)
        ->and($principal['x'])->toBeGreaterThan(297 / 2)
        ->and($hod['y'])->toBeGreaterThan(140)->and($principal['y'])->toBe($hod['y'])
        // Mirror images of each other about the page centre.
        ->and(round($hod['x'] + $principal['x'] + $principal['w'], 1))->toBe(297.0);

    $qr = $els->firstWhere('type', 'qr');
    expect(round($qr['x'] + $qr['w'] / 2, 1))->toBe(148.5);

    $list = $els->values()->all();
    foreach ($list as $i => $a) {
        foreach (array_slice($list, $i + 1) as $b) {
            $overlap = $a['x'] < $b['x'] + $b['w'] && $b['x'] < $a['x'] + $a['w'] && $a['y'] < $b['y'] + $b['h'] && $b['y'] < $a['y'] + $a['h'];
            expect($overlap)->toBeFalse("{$a['id']} overlaps {$b['id']}");
        }
    }

    expect(TemplateElements::validate($list, Department::factory()->create()->id))->toBe($list);
});

// ---- Migration ----------------------------------------------------------------------------

it('adds a new-layout version to unedited classic templates only', function () {
    $classic = CertificateTemplate::factory()->withVersion(['elements' => DefaultLayout::classicV1Elements()])->create();
    $creator = $classic->latestVersion->created_by;
    $editedEls = DefaultLayout::classicV1Elements();
    $editedEls[0]['text'] = 'Certificate of Merit';
    $edited = CertificateTemplate::factory()->withVersion(['elements' => $editedEls])->create();
    $migration = require database_path('migrations/2026_12_29_000100_move_classic_certificates_to_corner_signatures.php');

    $migration->up();
    $migration->up(); // running again changes nothing

    $classic->refresh()->load('latestVersion');
    expect($classic->versions()->count())->toBe(2)
        ->and($classic->latestVersion->version)->toBe(2)
        ->and($classic->latestVersion->elements)->toEqual(withPercentSentence(DefaultLayout::elements()))
        ->and($classic->latestVersion->created_by)->toBe($creator)
        ->and($classic->versions()->where('version', 1)->first()->elements)->toEqual(DefaultLayout::classicV1Elements())
        ->and($edited->versions()->count())->toBe(1);
});

/** The 2026-12-29 corner layout as the signatures migration froze it: the sentence still gave the score in %. */
function withPercentSentence(array $elements): array
{
    foreach ($elements as $i => $e) {
        if ($e['id'] === 'sentence') {
            $elements[$i]['text'] = 'This is to certify that {student_name} has successfully completed {course_title} with a score of {score_percent}.';
        }
    }

    return $elements;
}

it('moves templates with the untouched % sentence to the marks sentence, keeping the rest', function () {
    $old = withPercentSentence(DefaultLayout::elements());
    $plain = CertificateTemplate::factory()->withVersion(['elements' => $old])->create();
    $signed = $old;
    $signed[array_search('signature_1', array_column($signed, 'id'))]['name'] = 'Dr. K. Rao';
    $withSignature = CertificateTemplate::factory()->withVersion(['elements' => $signed])->create();
    $edited = $old;
    $edited[array_search('sentence', array_column($edited, 'id'))]['text'] = '{student_name} completed {course_title} ({score_percent}).';
    $own = CertificateTemplate::factory()->withVersion(['elements' => $edited])->create();
    $migration = require database_path('migrations/2026_12_29_000200_certificate_sentence_shows_marks.php');

    $migration->up();
    $migration->up(); // running again changes nothing

    $plain->refresh()->load('latestVersion');
    expect($plain->versions()->count())->toBe(2)
        ->and($plain->latestVersion->elements)->toEqual(DefaultLayout::elements())
        ->and($plain->versions()->where('version', 1)->first()->elements)->toEqual($old);

    $withSignature->refresh()->load('latestVersion');
    $sentence = collect($withSignature->latestVersion->elements)->firstWhere('id', 'sentence');
    expect($withSignature->versions()->count())->toBe(2)
        ->and($sentence['text'])->toContain('{score_marks} marks')
        ->and(collect($withSignature->latestVersion->elements)->firstWhere('id', 'signature_1')['name'])->toBe('Dr. K. Rao')
        ->and($own->versions()->count())->toBe(1);
});

it('prints the score as marks out of the total on new certificates', function () {
    $sentence = collect(DefaultLayout::elements())->firstWhere('id', 'sentence')['text'];

    expect(FieldValues::fill($sentence, FieldValues::sample()))
        ->toContain('with a score of 90 out of 100 marks.')
        ->not->toContain('%');
});

// ---- Quick HoD card -----------------------------------------------------------------------

it('saves the HoD signature from the templates page as a new version of the default template', function () {
    $dept = Department::factory()->create();
    $other = Department::factory()->create();
    $t = CertificateTemplate::factory()->for($dept)->withVersion()->create();
    $dept->update(['default_template_id' => $t->id]);
    $ot = CertificateTemplate::factory()->for($other)->withVersion()->create();
    $other->update(['default_template_id' => $ot->id]);
    $admin = User::factory()->deptAdmin($dept)->create();
    setPrincipal('Dr. P. Menon');

    $this->actingAs($admin)->get(route('admin.templates.index'))->assertOk()
        ->assertSee('Signatures on certificates')->assertSee('Dr. P. Menon');

    $this->actingAs($admin)->post(route('admin.templates.hod-signature', $dept), [
        'hod_signature' => signatureUpload(), 'hod_name' => 'Dr. K. Rao',
    ])->assertRedirect()->assertSessionHasNoErrors();

    $t->refresh()->load('latestVersion');
    $els = collect($t->latestVersion->elements);
    $hod = $els->firstWhere('source', 'department');
    $asset = TemplateAsset::find($hod['asset_id']);
    expect($t->latestVersion->version)->toBe(2)
        ->and($t->latestVersion->created_by)->toBe($admin->id)
        ->and($hod)->toMatchArray(['name' => 'Dr. K. Rao', 'title' => 'Head of Department'])
        ->and($asset->department_id)->toBe($dept->id)->and($asset->type)->toBe('signature')
        ->and(Storage::disk('local')->get($asset->path))->toStartWith("\x89PNG")
        ->and($els->firstWhere('source', 'principal'))->toEqual(collect(DefaultLayout::elements())->firstWhere('source', 'principal'))
        ->and($ot->versions()->count())->toBe(1)
        ->and(AuditLog::where('action', 'template.version_saved')->exists())->toBeTrue();

    // Name only: the image is kept.
    $this->actingAs($admin)->post(route('admin.templates.hod-signature', $dept), ['hod_name' => 'Dr. K. Rao (HoD)'])->assertRedirect();
    $hod = collect($t->refresh()->load('latestVersion')->latestVersion->elements)->firstWhere('source', 'department');
    expect($t->latestVersion->version)->toBe(3)->and($hod)->toMatchArray(['asset_id' => $asset->id, 'name' => 'Dr. K. Rao (HoD)']);
});

it('forbids the HoD card to faculty and to another department\'s admin', function () {
    $dept = Department::factory()->create();
    $t = CertificateTemplate::factory()->for($dept)->withVersion()->create();
    $dept->update(['default_template_id' => $t->id]);

    foreach ([User::factory()->faculty($dept)->create(), User::factory()->deptAdmin(Department::factory()->create())->create()] as $user) {
        $this->actingAs($user)->post(route('admin.templates.hod-signature', $dept), ['hod_signature' => signatureUpload(), 'hod_name' => 'X'])->assertForbidden();
    }
    expect($t->versions()->count())->toBe(1)->and(TemplateAsset::count())->toBe(0);
});

it('says so when the default template has no HoD signature element', function () {
    $dept = Department::factory()->create();
    $t = CertificateTemplate::factory()->for($dept)->withVersion(['elements' => [
        ['id' => 'q', 'type' => 'qr', 'x' => 10, 'y' => 10, 'w' => 20, 'h' => 20, 'rotation' => 0, 'style' => TemplateElements::STYLE_DEFAULTS],
    ]])->create();
    $dept->update(['default_template_id' => $t->id]);
    $admin = User::factory()->deptAdmin($dept)->create();

    $this->actingAs($admin)->get(route('admin.templates.index'))->assertOk()
        ->assertSee('has no Head of Department signature')->assertSee(route('admin.templates.edit', $t), false);
    $this->actingAs($admin)->post(route('admin.templates.hod-signature', $dept), ['hod_name' => 'X'])->assertSessionHasErrors('hod');
    expect($t->versions()->count())->toBe(1)->and(TemplateAsset::count())->toBe(0);
});

// ---- Designer -----------------------------------------------------------------------------

it('gives the designer the Principal and a hint when it is not set', function () {
    $dept = Department::factory()->create();
    $t = CertificateTemplate::factory()->for($dept)->withVersion()->create();
    $admin = User::factory()->deptAdmin($dept)->create();

    $this->actingAs($admin)->get(route('admin.templates.edit', $t))->assertOk()
        ->assertSee("Upload the Principal's signature in Settings (super admin)", false)
        ->assertSee('College Principal (set in Settings)');

    setPrincipal('Dr. P. Menon');
    $html = $this->actingAs($admin)->get(route('admin.templates.edit', $t))->assertOk()->getContent();
    expect($html)->toContain('Dr. P. Menon')->toContain(route('admin.principal-signature.show'));
});

// ---- Fix round 1 ----------------------------------------------------------------------------

it('keeps showing the Principal a certificate was issued with after the Principal changes', function () {
    $su = User::factory()->superAdmin()->create();
    $this->actingAs($su)->post(route('admin.settings.principal-signature.update'), ['signature' => signatureUpload(), 'name' => 'Dr. Old Principal'])->assertRedirect();
    $oldBytes = Storage::disk('local')->get(PrincipalSignature::get()['path']);

    $dept = Department::factory()->create(['code' => 'HIS']);
    $t = CertificateTemplate::factory()->for($dept)->withVersion()->create();
    $dept->update(['default_template_id' => $t->id]);
    $course = Course::factory()->for($dept)->published()->create(['pass_percent' => 50]);
    $q = Question::factory()->for($course)->trueFalse(true)->create(['position' => 1]);
    $student = User::factory()->create(['name' => 'Asha Verma']);
    $enrollment = Enrollment::factory()->for($student)->for($course)->create(['completed_lessons_at' => now()]);
    $svc = app(QuizAttempts::class);
    $a = $svc->start($enrollment->fresh(), now());
    $svc->submit($a, [$q->id => [collect($a->questions_snapshot[0]['options'])->firstWhere('text', 'True')['id']]], now());
    $cert = Certificate::sole();
    expect($cert->data_snapshot)->toMatchArray(['principal_name' => 'Dr. Old Principal', 'principal_title' => 'Principal']);

    // A new Principal, with a different image.
    $newPng = signaturePng(400, 120);
    $this->actingAs($su)->post(route('admin.settings.principal-signature.update'), [
        'signature' => UploadedFile::fake()->createWithContent('new.png', $newPng), 'name' => 'Dr. New Principal',
    ])->assertRedirect();
    $newBytes = Storage::disk('local')->get(PrincipalSignature::get()['path']);
    auth()->logout();

    $oldUri = 'data:image/png;base64,'.base64_encode($oldBytes);
    $newUri = 'data:image/png;base64,'.base64_encode($newBytes);
    $verify = $this->get('/verify/'.$cert->verify_code)->assertOk()->getContent();
    expect($verify)->toContain('Dr. Old Principal')->toContain($oldUri)
        ->not->toContain('Dr. New Principal')->not->toContain($newUri)
        ->not->toContain('principal-signature/');

    $student = $this->actingAs($student)->get(route('student.certificates.index'))->assertOk()->getContent();
    expect($student)->toContain('Dr. Old Principal')->toContain($oldUri)->not->toContain('Dr. New Principal');

    $admin = $this->actingAs($su)->get(route('admin.certificates.show', $cert))->assertOk()->getContent();
    expect($admin)->toContain('Dr. Old Principal')->toContain($oldUri)->not->toContain('Dr. New Principal');
});

it('warns on Settings and on the HoD card when a default template does not print the Principal', function () {
    $su = User::factory()->superAdmin()->create();
    $ok = Department::factory()->create(['name' => 'History']);
    $ok->update(['default_template_id' => CertificateTemplate::factory()->for($ok)->withVersion()->create()->id]);
    $old = Department::factory()->create(['name' => 'Botany']);
    $oldT = CertificateTemplate::factory()->for($old)->withVersion(['elements' => DefaultLayout::classicV1Elements()])->create();
    $old->update(['default_template_id' => $oldT->id]);
    $none = Department::factory()->create(['name' => 'Zoology']);
    $none->update(['default_template_id' => CertificateTemplate::factory()->for($none)->withVersion(['elements' => []])->create()->id]);
    Department::factory()->create(['name' => 'Chemistry']); // no default template: nothing to warn about

    expect(PrincipalSignature::departmentsWithoutPrincipal()->pluck('name')->all())->toBe(['Botany', 'Zoology']);
    $this->actingAs($su)->get(route('admin.settings.edit'))->assertOk()
        ->assertSee('2 departments')->assertSee('Botany, Zoology')->assertDontSee('History, ');

    $this->actingAs(User::factory()->deptAdmin($old)->create())->get(route('admin.templates.index'))->assertOk()
        ->assertSee('This template does not use the college Principal')->assertSee(route('admin.templates.edit', $oldT), false);
    $this->actingAs(User::factory()->deptAdmin($ok)->create())->get(route('admin.templates.index'))->assertOk()
        ->assertDontSee('This template does not use the college Principal');
});

it('refuses the HoD card for an archived default template, and says courses with their own template are not affected', function () {
    $dept = Department::factory()->create();
    $t = CertificateTemplate::factory()->for($dept)->archived()->withVersion()->create(['name' => 'Old classic']);
    $dept->update(['default_template_id' => $t->id]);
    $admin = User::factory()->deptAdmin($dept)->create();

    $this->actingAs($admin)->get(route('admin.templates.index'))->assertOk()
        ->assertSee('is archived, so no certificate uses it')->assertSee('Courses that use their own template are not affected');
    $this->actingAs($admin)->post(route('admin.templates.hod-signature', $dept), ['hod_name' => 'X'])->assertSessionHasErrors('hod');
    expect($t->versions()->count())->toBe(1);
});

it('shows element errors on the HoD card', function () {
    $dept = Department::factory()->create();
    $els = DefaultLayout::elements();
    $els[0]['x'] = 290.0; // runs past the page: a stored layout that no longer validates
    $t = CertificateTemplate::factory()->for($dept)->withVersion(['elements' => $els])->create();
    $dept->update(['default_template_id' => $t->id]);
    $admin = User::factory()->deptAdmin($dept)->create();

    $this->actingAs($admin)->from(route('admin.templates.index'))->post(route('admin.templates.hod-signature', $dept), ['hod_name' => 'X'])
        ->assertSessionHasErrors('elements.0.x');
    $this->actingAs($admin)->get(route('admin.templates.index'))->assertSee('runs past the page width');
    expect($t->versions()->count())->toBe(1);
});
