<?php

use App\Models\CertificateTemplateVersion;
use App\Models\TemplateAsset;
use App\Services\Certificates\CertificateRenderer;
use App\Services\Certificates\QrImage;
use App\Support\Certificates\FieldValues;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Smalot\PdfParser\Parser;

// mPDF writes subset-font text as glyph ids, so text is checked through a PDF parser.
function pdfText(string $pdf): string
{
    return (new Parser)->parseContent($pdf)->getText();
}

beforeEach(fn () => config(['certificates.compress' => false]));

it('renders a PDF with text, a Devanagari name, an image and a QR code', function () {
    Storage::fake('local');
    $asset = TemplateAsset::factory()->png()->create();
    $v = CertificateTemplateVersion::factory()->create(['page_size' => 'A4', 'orientation' => 'landscape', 'elements' => [
        ['id' => '1', 'type' => 'text', 'text' => 'Certificate of Completion', 'x' => 20, 'y' => 20, 'w' => 257, 'h' => 20, 'rotation' => 0, 'style' => ['font' => 'serif', 'size' => 32, 'color' => '#1D5CDE', 'bold' => true, 'italic' => false, 'align' => 'center']],
        ['id' => '2', 'type' => 'field', 'field' => 'student_name', 'x' => 20, 'y' => 80, 'w' => 257, 'h' => 20, 'rotation' => 0, 'style' => ['font' => 'sans', 'size' => 28, 'color' => '#000000', 'bold' => false, 'italic' => false, 'align' => 'center']],
        ['id' => '3', 'type' => 'image', 'asset_id' => $asset->id, 'x' => 10, 'y' => 10, 'w' => 30, 'h' => 30, 'rotation' => 0, 'style' => []],
        ['id' => '4', 'type' => 'qr', 'x' => 260, 'y' => 170, 'w' => 25, 'h' => 25, 'rotation' => 0, 'style' => []],
    ]]);
    $pdf = app(CertificateRenderer::class)->render($v, ['student_name' => 'आशा वर्मा'] + FieldValues::sample(), 'https://lms.test/verify/ABCDEFGHIJKL');

    expect($pdf)->toStartWith('%PDF')
        ->and(pdfText($pdf))->toContain('Certificate of Completion')
        ->and($pdf)->toMatch('/FreeSans/i')
        ->and(substr_count($pdf, '/Subtype /Image'))->toBeGreaterThanOrEqual(2);
});

it('shrinks a very long name instead of failing', function () {
    $v = CertificateTemplateVersion::factory()->create(['elements' => [
        ['id' => '1', 'type' => 'field', 'field' => 'student_name', 'x' => 20, 'y' => 80, 'w' => 80, 'h' => 10, 'rotation' => 0, 'style' => ['font' => 'sans', 'size' => 40, 'color' => '#000000', 'bold' => false, 'italic' => false, 'align' => 'center']],
    ]]);
    $pdf = app(CertificateRenderer::class)->render($v, ['student_name' => str_repeat('Venkata ', 9)] + FieldValues::sample(), null);

    expect($pdf)->toStartWith('%PDF')->and(pdfText($pdf))->toContain('Venkata');
});

it('renders rotated elements and Letter portrait pages', function () {
    $v = CertificateTemplateVersion::factory()->create(['page_size' => 'Letter', 'orientation' => 'portrait', 'elements' => [
        ['id' => '1', 'type' => 'text', 'text' => 'SIDE', 'x' => 10, 'y' => 100, 'w' => 60, 'h' => 10, 'rotation' => 90, 'style' => ['font' => 'sans', 'size' => 12, 'color' => '#000000', 'bold' => false, 'italic' => false, 'align' => 'left']],
    ]]);
    $pdf = app(CertificateRenderer::class)->render($v, FieldValues::sample(), null);

    expect($pdf)->toStartWith('%PDF')
        ->and(pdfText($pdf))->toContain('SIDE')
        // The content is turned 90 degrees clockwise (PDF matrix 0 -1 1 0 e f).
        ->and($pdf)->toMatch('/\b0\.0+ -1\.0+ 1\.0+ 0\.0+ -?[\d.]+ -?[\d.]+ cm/')
        // Letter portrait is 215.9 x 279.4 mm = 612 x 792 pt.
        ->and($pdf)->toMatch('/MediaBox \[0 0 612\.0+ 792\.0+\]/');
});

it('renders the background, a signature, sentences and static line breaks, and sets the title', function () {
    Storage::fake('local');
    $bg = TemplateAsset::factory()->png()->create(['type' => 'background']);
    $sig = TemplateAsset::factory()->png()->create(['type' => 'signature', 'department_id' => $bg->department_id]);
    $style = ['font' => 'serif', 'size' => 14, 'color' => '#333333', 'bold' => false, 'italic' => true, 'align' => 'left'];
    $v = CertificateTemplateVersion::factory()->create(['background_asset_id' => $bg->id, 'elements' => [
        ['id' => 's', 'type' => 'sentence', 'text' => 'Awarded to {student_name} <b>for</b> {course_title}', 'x' => 20, 'y' => 60, 'w' => 257, 'h' => 20, 'rotation' => 0, 'style' => $style],
        ['id' => 't', 'type' => 'text', 'text' => "Line one\nLine two", 'x' => 20, 'y' => 100, 'w' => 257, 'h' => 20, 'rotation' => 0, 'style' => $style],
        ['id' => 'g', 'type' => 'signature', 'asset_id' => $sig->id, 'name' => 'Dr Rao', 'title' => 'Head of Department', 'x' => 200, 'y' => 150, 'w' => 60, 'h' => 30, 'rotation' => 0, 'style' => $style],
        ['id' => 'n', 'type' => 'signature', 'name' => 'Ms Iyer', 'title' => 'Registrar', 'x' => 40, 'y' => 150, 'w' => 60, 'h' => 30, 'rotation' => 0, 'style' => $style],
    ]]);
    $pdf = app(CertificateRenderer::class)->render($v, FieldValues::sample(), null);
    $parsed = (new Parser)->parseContent($pdf);
    $text = $parsed->getText();

    expect($text)->toContain('Sample Certificate Course')
        ->toContain('<b>for</b>')
        ->toContain('Line one')->toContain('Line two')
        ->toContain('Dr Rao')->toContain('Head of Department')
        ->toContain('Ms Iyer')->toContain('Registrar')
        // The two factory PNGs are identical, so mPDF embeds one image object and draws it twice.
        ->and(preg_match_all('/\/I\d+ Do/', $pdf))->toBe(2)
        ->and($parsed->getDetails()['Title'] ?? null)->toBe('DEPT-2026-000000');
});

it('skips an image whose file is missing and logs a warning', function () {
    Storage::fake('local');
    Log::spy();
    $asset = TemplateAsset::factory()->create(); // no file written
    $v = CertificateTemplateVersion::factory()->create(['elements' => [
        ['id' => 'i', 'type' => 'image', 'asset_id' => $asset->id, 'x' => 10, 'y' => 10, 'w' => 30, 'h' => 30, 'rotation' => 0, 'style' => []],
        ['id' => 't', 'type' => 'text', 'text' => 'Still here', 'x' => 20, 'y' => 60, 'w' => 200, 'h' => 20, 'rotation' => 0, 'style' => []],
    ]]);
    $pdf = app(CertificateRenderer::class)->render($v, FieldValues::sample(), null);

    expect(pdfText($pdf))->toContain('Still here')
        ->and(substr_count($pdf, '/Subtype /Image'))->toBe(0);
    Log::shouldHaveReceived('warning')->once();
});

it('makes a PNG QR code', function () {
    expect(QrImage::png('https://lms.test/verify/ABCDEFGHIJKL'))->toStartWith("\x89PNG");
});

it('prints mPDF page and date aliases in text and field values literally', function () {
    $style = ['font' => 'sans', 'size' => 12, 'color' => '#000000', 'bold' => false, 'italic' => false, 'align' => 'left'];
    $v = CertificateTemplateVersion::factory()->create(['elements' => [
        ['id' => 't', 'type' => 'text', 'text' => 'Static {nb} {nbpg} {PAGENO} {DATE j-m-Y}', 'x' => 20, 'y' => 20, 'w' => 250, 'h' => 15, 'rotation' => 0, 'style' => $style],
        ['id' => 's', 'type' => 'sentence', 'text' => 'Course: {course_title}', 'x' => 20, 'y' => 60, 'w' => 250, 'h' => 15, 'rotation' => 0, 'style' => $style],
        ['id' => 'f', 'type' => 'field', 'field' => 'student_name', 'x' => 20, 'y' => 100, 'w' => 250, 'h' => 15, 'rotation' => 0, 'style' => $style],
    ]]);
    $values = ['course_title' => 'Pharma {nb} {PAGENO}', 'student_name' => 'Asha {nbpg}'] + FieldValues::sample();
    $text = pdfText(app(CertificateRenderer::class)->render($v, $values, null));

    expect($text)->toContain('Static {nb} {nbpg} {PAGENO} {DATE j-m-Y}')
        ->toContain('Course: Pharma {nb} {PAGENO}')
        ->toContain('Asha {nbpg}');
});

it('renders Latin, Devanagari and Tamil names with only the slim font files available', function (string $name) {
    $dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'lms-slim-fonts-'.Str::random(8);
    File::ensureDirectoryExists($dir);
    foreach (config('certificates.slim_font_files') as $file) {
        File::copy(base_path('vendor/mpdf/mpdf/ttfonts/'.$file), $dir.'/'.$file);
    }
    config(['certificates.font_dirs' => [$dir, resource_path('fonts')]]);

    try {
        $v = CertificateTemplateVersion::factory()->create(['elements' => [
            ['id' => '1', 'type' => 'field', 'field' => 'student_name', 'x' => 20, 'y' => 80, 'w' => 200, 'h' => 20, 'rotation' => 0, 'style' => ['font' => 'sans', 'size' => 28, 'color' => '#000000', 'bold' => false, 'italic' => false, 'align' => 'center']],
        ]]);
        $pdf = app(CertificateRenderer::class)->render($v, ['student_name' => $name] + FieldValues::sample(), null);
    } finally {
        File::deleteDirectory($dir);
    }

    expect($pdf)->toStartWith('%PDF');
})->with(['latin' => 'Asha Verma', 'devanagari' => 'आशा वर्मा', 'tamil' => 'அனிதா']);
