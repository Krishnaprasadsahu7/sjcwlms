<?php

use App\Models\Department;
use App\Models\TemplateAsset;
use App\Support\Certificates\PageSize;
use App\Support\Certificates\TemplateElements;
use Illuminate\Validation\ValidationException;

// A Feature test (not Unit) because the asset checks need the database.

it('normalises valid elements and fills style defaults', function () {
    $out = TemplateElements::validateForPage([['id' => 'a', 'type' => 'field', 'field' => 'student_name', 'x' => 20.04, 'y' => 80, 'w' => 257, 'h' => 20]], 'A4', 'landscape', 1);
    expect($out[0])->toMatchArray(['x' => 20.0, 'rotation' => 0])->and($out[0]['style'])->toMatchArray(['font' => 'sans', 'align' => 'center']);
});

it('rejects unknown fields, bad colours, off-page boxes and foreign assets', function (array $el, string $key) {
    expect(fn () => TemplateElements::validateForPage([$el + ['id' => 'a', 'x' => 10, 'y' => 10, 'w' => 50, 'h' => 10]], 'A4', 'landscape', 1))
        ->toThrow(ValidationException::class, $key);
})->with([
    [['type' => 'field', 'field' => 'password'], 'field'],
    [['type' => 'text', 'text' => 'x', 'style' => ['color' => 'red']], 'color'],
    [['type' => 'text', 'text' => 'x', 'x' => 290, 'w' => 50], 'x'],
    [['type' => 'image', 'asset_id' => 999999], 'asset'],
]);

it('reports errors under elements.N.key', function () {
    try {
        TemplateElements::validate([
            ['id' => 'a', 'type' => 'text', 'text' => 'ok', 'x' => 10, 'y' => 10, 'w' => 50, 'h' => 10],
            ['id' => 'b', 'type' => 'banner', 'x' => 10, 'y' => 10, 'w' => 50, 'h' => 10],
            ['id' => 'c', 'type' => 'text', 'text' => 'x', 'x' => 290, 'y' => 10, 'w' => 50, 'h' => 10, 'style' => ['color' => 'red']],
            ['id' => 'd', 'type' => 'image', 'asset_id' => 999999, 'x' => 10, 'y' => 10, 'w' => 50, 'h' => 10],
            ['id' => 'e', 'type' => 'field', 'field' => 'password', 'x' => 10, 'y' => 10, 'w' => 50, 'h' => 10, 'rotation' => 45],
        ], 1);
        $this->fail('Expected a ValidationException');
    } catch (ValidationException $e) {
        expect($e->errors())->toHaveKeys(['elements.1.type', 'elements.2.x', 'elements.2.style.color', 'elements.3.asset_id', 'elements.4.field', 'elements.4.rotation'])
            ->not->toHaveKey('elements.0.type')
            ->and($e->errors()['elements.3.asset_id'][0])->toContain('asset');
    }
});

it('accepts an asset of the same department and matching type only', function () {
    $d = Department::factory()->create();
    $image = TemplateAsset::factory()->create(['department_id' => $d->id, 'type' => 'image']);
    $signature = TemplateAsset::factory()->create(['department_id' => $d->id, 'type' => 'signature']);
    $foreign = TemplateAsset::factory()->create(['type' => 'image']);
    $box = ['id' => 'a', 'x' => 10, 'y' => 10, 'w' => 30, 'h' => 30];

    $out = TemplateElements::validate([['type' => 'image', 'asset_id' => $image->id] + $box], $d->id);
    expect($out[0]['asset_id'])->toBe($image->id);

    expect(fn () => TemplateElements::validate([['type' => 'image', 'asset_id' => $foreign->id] + $box], $d->id))
        ->toThrow(ValidationException::class, 'asset')
        ->and(fn () => TemplateElements::validate([['type' => 'image', 'asset_id' => $signature->id] + $box], $d->id))
        ->toThrow(ValidationException::class, 'asset')
        ->and(fn () => TemplateElements::validate([['type' => 'signature', 'asset_id' => $image->id] + $box], $d->id))
        ->toThrow(ValidationException::class, 'asset');

    // A signature without an image is allowed.
    expect(TemplateElements::validate([['type' => 'signature', 'name' => 'Dr A', 'title' => 'Dean'] + $box], $d->id)[0])
        ->toMatchArray(['name' => 'Dr A', 'title' => 'Dean']);
});

it('rejects more than 60 elements', function () {
    $els = array_fill(0, 61, ['type' => 'qr', 'x' => 10, 'y' => 10, 'w' => 20, 'h' => 20]);
    expect(fn () => TemplateElements::validate($els, 1))->toThrow(ValidationException::class, '60');
});

it('allows 1 mm of tolerance at the page edge and checks the page size', function () {
    $edge = [['id' => 'a', 'type' => 'qr', 'x' => 180, 'y' => 250, 'w' => 30.5, 'h' => 47.5]];
    expect(TemplateElements::validateForPage($edge, 'A4', 'portrait', 1))->toHaveCount(1)
        ->and(fn () => TemplateElements::validateForPage($edge, 'A4', 'landscape', 1))->toThrow(ValidationException::class);
});

it('gives page dimensions in mm', function () {
    expect(PageSize::dimensions('A4', 'landscape'))->toBe([297.0, 210.0])
        ->and(PageSize::dimensions('A4', 'portrait'))->toBe([210.0, 297.0])
        ->and(PageSize::dimensions('Letter', 'landscape'))->toBe([279.4, 215.9])
        ->and(PageSize::dimensions('Letter', 'portrait'))->toBe([215.9, 279.4]);
});
