<?php

use App\Models\CertificateTemplate;
use App\Models\Department;
use App\Models\TemplateAsset;
use App\Models\User;
use App\Support\Certificates\FieldValues;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Storage;

it('renders the designer with state but never raw storage paths', function () {
    Storage::fake('local');
    $dept = Department::factory()->create();
    $asset = TemplateAsset::factory()->png()->create(['department_id' => $dept->id, 'type' => 'background']);
    $t = CertificateTemplate::factory()->for($dept)->withVersion(['background_asset_id' => $asset->id])->create();
    $html = $this->actingAs(User::factory()->deptAdmin($dept)->create())->get(route('admin.templates.edit', $t))->assertOk()->getContent();
    expect($html)->toContain('certificateDesigner')->toContain(route('admin.template-assets.show', $asset))
        ->not->toContain($asset->path)->toContain('student_name');
});

it('renders the canvas component with positioned elements and values', function () {
    $html = Blade::render('<x-certificate-canvas page-size="A4" orientation="landscape" :elements="$e" :values="$v" />', [
        'e' => [['id' => '1', 'type' => 'field', 'field' => 'student_name', 'x' => 29.7, 'y' => 21, 'w' => 148.5, 'h' => 21, 'rotation' => 0, 'style' => ['font' => 'serif', 'size' => 20, 'color' => '#112233', 'bold' => true, 'italic' => false, 'align' => 'center']]],
        'v' => ['student_name' => '<b>Asha</b>'] + FieldValues::sample(),
    ]);
    expect($html)->toContain('left: 10%')->toContain('top: 10%')->toContain('width: 50%')->toContain('&lt;b&gt;Asha&lt;/b&gt;')->toContain('#112233');
});

it('fills sentences, escapes static text and uses the passed asset urls', function () {
    $html = Blade::render('<x-certificate-canvas page-size="A4" orientation="portrait" :elements="$e" :values="$v" :asset-urls="$u" />', [
        'e' => [
            ['id' => 's', 'type' => 'sentence', 'text' => 'Well done {student_name}, <i>really</i>', 'x' => 10, 'y' => 10, 'w' => 100, 'h' => 20, 'rotation' => 0, 'style' => []],
            ['id' => 'i', 'type' => 'image', 'asset_id' => 7, 'x' => 10, 'y' => 40, 'w' => 50, 'h' => 20, 'rotation' => 90, 'style' => []],
        ],
        'v' => FieldValues::sample(),
        'u' => [7 => 'data:image/png;base64,AAAA'],
    ]);
    expect($html)->toContain('Well done Asha Verma')->toContain('&lt;i&gt;really&lt;/i&gt;')
        ->toContain('data:image/png;base64,AAAA')->toContain('aspect-ratio: 210 / 297');
});

it('shows the latest version as a live canvas on the templates index', function () {
    Storage::fake('local');
    $dept = Department::factory()->create();
    CertificateTemplate::factory()->for($dept)->withVersion()->create();
    $this->actingAs(User::factory()->deptAdmin($dept)->create())->get(route('admin.templates.index'))
        ->assertOk()->assertSee('data-certificate-canvas', false)->assertSee('Certificate of Completion');
});

it('forbids the designer to another department\'s admin', function () {
    $t = CertificateTemplate::factory()->withVersion()->create();
    $this->actingAs(User::factory()->deptAdmin(Department::factory()->create())->create())
        ->get(route('admin.templates.edit', $t))->assertForbidden();
});
