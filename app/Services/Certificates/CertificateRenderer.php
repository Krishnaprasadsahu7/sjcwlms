<?php

namespace App\Services\Certificates;

use App\Models\CertificateTemplateVersion;
use App\Models\TemplateAsset;
use App\Support\Certificates\FieldValues;
use App\Support\Certificates\PageSize;
use App\Support\Certificates\PrincipalSignature;
use App\Support\Certificates\TemplateElements;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Mpdf\Config\FontVariables;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;

/**
 * Draws a template version as a one-page PDF. Every element's x/y/w/h box (mm from
 * the top-left) is what appears on the page; a rotated element's content is turned
 * 90° clockwise inside its box. Not final, so tests can mock it from the container.
 */
class CertificateRenderer
{
    /** Share of a signature box taken by the signature image; the name and title go below. */
    private const SIGNATURE_IMAGE_SHARE = 0.6;

    private const LINE_HEIGHT = 1.2;

    /**
     * @param  array<string, string>  $values  field values keyed by FieldKey (FieldValues)
     * @return string PDF bytes
     */
    public function render(CertificateTemplateVersion $version, array $values, ?string $verifyUrl): string
    {
        [$pageW, $pageH] = PageSize::dimensions($version->page_size, $version->orientation);
        $mpdf = $this->makeMpdf($pageW, $pageH);
        $mpdf->SetTitle($values['certificate_number'] ?? '');
        $mpdf->AddPage();

        $assets = $this->loadAssets($version);

        if ($version->background_asset_id !== null) {
            $key = $this->imageVar($mpdf, $assets, (int) $version->background_asset_id, $version, 'background');
            if ($key !== null) {
                $mpdf->Image('var:'.$key, 0, 0, $pageW, $pageH, 'png', '', true, false);
            }
        }

        foreach ($version->elements ?? [] as $el) {
            $this->drawElement($mpdf, $el, $values, $verifyUrl, $assets, $version);
        }

        return $mpdf->Output('', Destination::STRING_RETURN);
    }

    private function makeMpdf(float $pageW, float $pageH): Mpdf
    {
        $tempDir = storage_path('app/mpdf');
        File::ensureDirectoryExists($tempDir);

        $defaultFontData = (new FontVariables)->getDefaults()['fontdata'];

        $mpdf = new CertificateMpdf([
            'mode' => 'utf-8',
            'format' => [$pageW, $pageH],
            'orientation' => 'P', // the format is already in the page's orientation
            'margin_left' => 0,
            'margin_right' => 0,
            'margin_top' => 0,
            'margin_bottom' => 0,
            'margin_header' => 0,
            'margin_footer' => 0,
            'tempDir' => $tempDir,
            'fontDir' => CertificateLanguageToFont::fontDirs(),
            'fontdata' => $defaultFontData + config('certificates.font_files'),
            'default_font' => config('certificates.fonts.sans'),
            'autoScriptToLang' => true,
            'autoLangToFont' => true,
            'languageToFont' => new CertificateLanguageToFont,
            'showImageErrors' => false,
        ]);
        $mpdf->SetCompression((bool) config('certificates.compress', true));
        $mpdf->SetAutoPageBreak(false);
        $mpdf->SetDisplayMode('fullpage');

        return $mpdf;
    }

    /**
     * @param  array<string, mixed>  $el  a validated element (TemplateElements)
     * @param  array<string, string>  $values
     * @param  array<int, TemplateAsset>  $assets
     */
    private function drawElement(Mpdf $mpdf, array $el, array $values, ?string $verifyUrl, array $assets, CertificateTemplateVersion $version): void
    {
        $style = ($el['style'] ?? []) + TemplateElements::STYLE_DEFAULTS;

        $draw = match ($el['type'] ?? null) {
            'text' => fn ($x, $y, $w, $h) => $this->html($mpdf, $this->paragraph(nl2br(e($el['text'] ?? ''), false), $style), $x, $y, $w, $h),
            'sentence' => fn ($x, $y, $w, $h) => $this->html($mpdf, $this->paragraph(nl2br(e(FieldValues::fill($el['text'] ?? '', $values)), false), $style), $x, $y, $w, $h),
            'field' => fn ($x, $y, $w, $h) => $this->html($mpdf, $this->paragraph(e($values[$el['field'] ?? ''] ?? ''), $style), $x, $y, $w, $h),
            'image' => $this->imageDrawer($mpdf, $assets, $el, $version),
            'signature' => $this->signatureDrawer($mpdf, $assets, $el, $style, $version),
            'qr' => $this->qrDrawer($mpdf, $el, $verifyUrl),
            default => null,
        };

        if ($draw !== null) {
            $this->inBox($mpdf, $el, $draw);
        }
    }

    /**
     * Call $draw(x, y, w, h) with the box to fill. For rotation 90 the content is laid out
     * unrotated in an h × w box at the page origin and then turned 90° clockwise about the
     * point that lands it exactly on the element's w × h box.
     *
     * @param  array<string, mixed>  $el
     * @param  callable(float, float, float, float): void  $draw
     */
    private function inBox(Mpdf $mpdf, array $el, callable $draw): void
    {
        [$x, $y, $w, $h] = [(float) $el['x'], (float) $el['y'], (float) $el['w'], (float) $el['h']];

        if ((int) ($el['rotation'] ?? 0) !== 90) {
            $draw($x, $y, $w, $h);

            return;
        }

        // Clockwise about (px, py) maps local (u, v) at (u, v) to (px + py - v, py - px + u);
        // requiring that to be (x + w - v, y + u) gives px and py below.
        $mpdf->StartTransform();
        $mpdf->transformRotate(90, ($x + $w - $y) / 2, ($x + $w + $y) / 2);

        // WriteFixedPosHTML clamps boxes wider than the page, and the unrotated layout box
        // (h wide) can be wider than a portrait page, so widen the page while laying out.
        $pageW = $mpdf->w;
        $mpdf->w = max($pageW, $h);
        try {
            $draw(0.0, 0.0, $h, $w);
        } finally {
            $mpdf->w = $pageW;
            $mpdf->pgwidth = $mpdf->w - $mpdf->lMargin - $mpdf->rMargin;
            $mpdf->StopTransform();
        }
    }

    /** Fixed-position HTML that shrinks to fit (then wraps) inside the box. */
    private function html(Mpdf $mpdf, string $html, float $x, float $y, float $w, float $h): void
    {
        $mpdf->WriteFixedPosHTML($html, $x, $y, $w, $h, 'auto');
    }

    /**
     * @param  array<string, mixed>  $style
     */
    private function paragraph(string $innerHtml, array $style, float $sizeFactor = 1.0, string $align = ''): string
    {
        $font = config('certificates.fonts.'.$style['font']) ?? config('certificates.fonts.sans');
        $css = sprintf(
            'font-family: %s; font-size: %spt; color: %s; font-weight: %s; font-style: %s; text-align: %s; line-height: %s;',
            $font,
            round((float) $style['size'] * $sizeFactor, 2),
            preg_match('/^#[0-9A-Fa-f]{6}$/', (string) $style['color']) === 1 ? $style['color'] : '#000000',
            $style['bold'] ? 'bold' : 'normal',
            $style['italic'] ? 'italic' : 'normal',
            in_array($align ?: $style['align'], TemplateElements::ALIGNS, true) ? ($align ?: $style['align']) : 'center',
            self::LINE_HEIGHT,
        );

        return '<div style="'.$css.'">'.$innerHtml.'</div>';
    }

    /**
     * @param  array<int, TemplateAsset>  $assets
     * @param  array<string, mixed>  $el
     */
    private function imageDrawer(Mpdf $mpdf, array $assets, array $el, CertificateTemplateVersion $version): ?callable
    {
        $id = isset($el['asset_id']) ? (int) $el['asset_id'] : 0;
        $key = $this->imageVar($mpdf, $assets, $id, $version, (string) ($el['id'] ?? ''));

        return $key === null ? null : fn ($x, $y, $w, $h) => $this->fitImage($mpdf, $key, $x, $y, $w, $h);
    }

    /**
     * The signature image fills the top 60% of the box; the name and then the title are
     * centred lines below. Without an asset only the two lines are drawn. A "principal"
     * signature takes its image, name and title from the college-wide setting.
     *
     * @param  array<int, TemplateAsset>  $assets
     * @param  array<string, mixed>  $el
     * @param  array<string, mixed>  $style
     */
    private function signatureDrawer(Mpdf $mpdf, array $assets, array $el, array $style, CertificateTemplateVersion $version): callable
    {
        if (($el['source'] ?? TemplateElements::SOURCE_DEPARTMENT) === TemplateElements::SOURCE_PRINCIPAL) {
            // The college-wide Principal: the element's own name, title and asset are ignored.
            $principal = PrincipalSignature::get();
            $el = array_replace($el, ['name' => $principal['name'], 'title' => $principal['title']]);
            unset($el['asset_id']);
            $key = $this->principalVar($mpdf, $version, (string) ($el['id'] ?? ''));
        } else {
            $key = isset($el['asset_id'])
                ? $this->imageVar($mpdf, $assets, (int) $el['asset_id'], $version, (string) ($el['id'] ?? ''))
                : null;
        }

        $lines = [];
        if (($el['name'] ?? '') !== '') {
            $lines[] = $this->paragraph(e($el['name']), $style, 1.0, 'center');
        }
        if (($el['title'] ?? '') !== '') {
            $lines[] = $this->paragraph(e($el['title']), ['bold' => false] + $style, 0.85, 'center');
        }

        return function ($x, $y, $w, $h) use ($mpdf, $key, $lines) {
            $imageH = $h * self::SIGNATURE_IMAGE_SHARE;
            if ($key !== null) {
                $this->fitImage($mpdf, $key, $x, $y, $w, $imageH);
            }
            if ($lines !== []) {
                $this->html($mpdf, implode('', $lines), $x, $y + $imageH, $w, $h - $imageH);
            }
        };
    }

    /**
     * @param  array<string, mixed>  $el
     */
    private function qrDrawer(Mpdf $mpdf, array $el, ?string $verifyUrl): callable
    {
        $key = 'qr_'.($el['id'] ?? '');
        $mpdf->imageVars[$key] = QrImage::png($verifyUrl ?? url('/verify/SAMPLE'));

        return fn ($x, $y, $w, $h) => $this->fitImage($mpdf, $key, $x, $y, $w, $h);
    }

    /** Draw an image var as large as fits in the box, keeping its proportions, centred. */
    private function fitImage(Mpdf $mpdf, string $key, float $x, float $y, float $w, float $h): void
    {
        $size = getimagesizefromstring($mpdf->imageVars[$key]);
        [$pxW, $pxH] = [$size[0] ?? 1, $size[1] ?? 1];
        $scale = min($w / max(1, $pxW), $h / max(1, $pxH));
        [$drawW, $drawH] = [$pxW * $scale, $pxH * $scale];

        $mpdf->Image('var:'.$key, $x + ($w - $drawW) / 2, $y + ($h - $drawH) / 2, $drawW, $drawH, 'png', '', true, false);
    }

    /**
     * Register an asset's PNG bytes as an mPDF image var and return its key, or null (with a
     * warning naming only ids) when the asset or its file is missing or not a readable image.
     *
     * @param  array<int, TemplateAsset>  $assets
     */
    private function imageVar(Mpdf $mpdf, array $assets, int $assetId, CertificateTemplateVersion $version, string $elementId): ?string
    {
        $key = 'asset_'.$assetId;
        if (isset($mpdf->imageVars[$key])) {
            return $key;
        }

        $asset = $assets[$assetId] ?? null;
        $bytes = $asset !== null ? Storage::disk('local')->get($asset->path) : null;
        if ($bytes === null || $bytes === '' || getimagesizefromstring($bytes) === false) {
            Log::warning('Certificate asset could not be drawn; skipping it.', [
                'template_version_id' => $version->id,
                'element_id' => $elementId,
                'asset_id' => $assetId,
            ]);

            return null;
        }

        $mpdf->imageVars[$key] = $bytes;

        return $key;
    }

    /** Register the Principal's signature image (Settings) as an image var, or null when none is set. */
    private function principalVar(Mpdf $mpdf, CertificateTemplateVersion $version, string $elementId): ?string
    {
        $key = 'principal_signature';
        if (isset($mpdf->imageVars[$key])) {
            return $key;
        }
        if (PrincipalSignature::get()['path'] === null) {
            return null; // not set yet: the name and title lines only
        }

        $bytes = PrincipalSignature::bytes();
        if ($bytes === null || getimagesizefromstring($bytes) === false) {
            Log::warning('The Principal signature could not be drawn; skipping it.', [
                'template_version_id' => $version->id,
                'element_id' => $elementId,
            ]);

            return null;
        }
        $mpdf->imageVars[$key] = $bytes;

        return $key;
    }

    /**
     * The background and element assets of the version, keyed by id.
     *
     * @return array<int, TemplateAsset>
     */
    private function loadAssets(CertificateTemplateVersion $version): array
    {
        $ids = collect($version->elements ?? [])
            ->reject(fn ($el) => is_array($el) && ($el['source'] ?? null) === TemplateElements::SOURCE_PRINCIPAL)
            ->pluck('asset_id')
            ->push($version->background_asset_id)
            ->filter()->map(fn ($id) => (int) $id)->unique()->values();

        return $ids->isEmpty() ? [] : TemplateAsset::query()->whereIn('id', $ids)->get()->keyBy('id')->all();
    }
}
