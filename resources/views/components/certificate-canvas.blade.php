{{--
    A static, scaled HTML render of a certificate layout that mirrors CertificateRenderer:
    boxes in mm from the top-left, text anchored at the top of its box and shrunk to fit
    (resources/js/certificate-fit.js), rotation 90 turning the content clockwise inside the
    box, signatures as an image in the top 60% with name and title lines below (a "principal"
    signature uses the college-wide Principal from Settings, or :principal (name, title) and
    asset-urls key 'principal' for an issued certificate's snapshot).

    Pass either :version (a CertificateTemplateVersion) or page-size / orientation /
    background-url / elements. asset-urls maps asset id → URL; when it is not given, staff
    asset routes are used. qr-url (e.g. a data URI) replaces the placeholder QR graphic.
    All text is escaped.
--}}
@props([
    'version' => null,
    'pageSize' => 'A4',
    'orientation' => 'landscape',
    'backgroundUrl' => null,
    'elements' => [],
    'values' => [],
    'assetUrls' => null,
    'qrUrl' => null,
    'principal' => null,
])
@php
    use App\Support\Certificates\FieldValues;
    use App\Support\Certificates\PageSize;
    use App\Support\Certificates\PrincipalSignature;
    use App\Support\Certificates\TemplateElements;

    $backgroundId = null;
    $principal = is_array($principal) ? $principal : null;
    if ($version) {
        $pageSize = $version->page_size;
        $orientation = $version->orientation;
        $elements = $version->elements ?? [];
        $backgroundId = $version->background_asset_id;
    }
    [$pageW, $pageH] = PageSize::isValid($pageSize, $orientation) ? PageSize::dimensions($pageSize, $orientation) : PageSize::dimensions('A4', 'landscape');

    $assetUrl = function ($id) use ($assetUrls) {
        if ($id === null || $id === '') {
            return null;
        }
        if (is_array($assetUrls)) {
            return $assetUrls[(int) $id] ?? null;
        }

        return route('admin.template-assets.show', (int) $id);
    };
    $backgroundUrl ??= $assetUrl($backgroundId);

    $num = fn (float $v) => rtrim(rtrim(number_format($v, 4, '.', ''), '0'), '.');
    $pct = fn ($v, float $total) => $num((float) $v / $total * 100).'%';
    $families = [
        'sans' => "ui-sans-serif, system-ui, 'DejaVu Sans', Arial, sans-serif",
        'serif' => "Georgia, 'DejaVu Serif', 'Times New Roman', serif",
        'script' => "'Great Vibes', cursive",
        'devanagari' => "'Noto Sans Devanagari', sans-serif",
    ];
    $textStyle = function (array $style, float $factor = 1.0, ?string $align = null, ?bool $bold = null) use ($families, $num, $pageW) {
        $style += TemplateElements::STYLE_DEFAULTS;
        // Script and Devanagari have no bold or italic faces in the PDF.
        $faces = ! in_array($style['font'], ['script', 'devanagari'], true);
        $color = is_string($style['color']) && preg_match('/^#[0-9A-Fa-f]{6}$/', $style['color']) ? $style['color'] : '#000000';
        $align = $align ?? (in_array($style['align'], TemplateElements::ALIGNS, true) ? $style['align'] : 'center');

        // 1 pt = 0.3528 mm; cqw is a hundredth of the page width.
        return sprintf(
            'font-family: %s; font-size: calc(%scqw * var(--fit, 1)); color: %s; font-weight: %s; font-style: %s; text-align: %s; line-height: 1.2;',
            $families[$style['font']] ?? $families['sans'],
            $num((float) $style['size'] * $factor * 0.3528 / $pageW * 100),
            $color,
            $faces && ($bold ?? $style['bold']) ? 'bold' : 'normal',
            $faces && $style['italic'] ? 'italic' : 'normal',
            $align,
        );
    };
@endphp
<div data-certificate-canvas {{ $attributes->merge(['class' => 'relative w-full select-none overflow-hidden bg-white']) }}
     style="aspect-ratio: {{ $num($pageW) }} / {{ $num($pageH) }}; container-type: inline-size;">
    @if ($backgroundUrl)
        <img src="{{ $backgroundUrl }}" alt="" class="absolute inset-0 h-full w-full" style="object-fit: fill;" loading="lazy">
    @endif

    @foreach ($elements as $el)
        @php
            if (! is_array($el)) {
                continue;
            }
            [$x, $y, $w, $h] = [(float) ($el['x'] ?? 0), (float) ($el['y'] ?? 0), max(0.1, (float) ($el['w'] ?? 1)), max(0.1, (float) ($el['h'] ?? 1))];
            $style = is_array($el['style'] ?? null) ? $el['style'] : [];
            $type = $el['type'] ?? null;
            // The content box: the footprint itself, or an h × w box turned 90° clockwise onto it.
            $inner = (int) ($el['rotation'] ?? 0) === 90
                ? 'left: 100%; top: 0; width: '.$pct($h, $w).'; height: '.$pct($w, $h).'; transform-origin: 0 0; transform: rotate(90deg);'
                : 'left: 0; top: 0; width: 100%; height: 100%;';
            $text = match ($type) {
                'text' => (string) ($el['text'] ?? ''),
                'sentence' => FieldValues::fill((string) ($el['text'] ?? ''), $values),
                'field' => (string) ($values[$el['field'] ?? ''] ?? ''),
                default => null,
            };
            $src = in_array($type, ['image', 'signature'], true) ? $assetUrl($el['asset_id'] ?? null) : null;
            if ($type === 'signature' && ($el['source'] ?? null) === TemplateElements::SOURCE_PRINCIPAL) {
                // The college-wide Principal (Settings), as the PDF draws it.
                // An issued certificate passes the name and title it was issued with.
                $principal ??= PrincipalSignature::get();
                $el = array_replace($el, ['name' => $principal['name'], 'title' => $principal['title']]);
                $src = is_array($assetUrls) ? ($assetUrls['principal'] ?? null) : PrincipalSignature::url();
            }
        @endphp
        <div class="absolute" style="left: {{ $pct($x, $pageW) }}; top: {{ $pct($y, $pageH) }}; width: {{ $pct($w, $pageW) }}; height: {{ $pct($h, $pageH) }};">
            <div class="absolute overflow-hidden" style="{{ $inner }}">
                @if ($text !== null)
                    <div data-fit style="{{ $textStyle($style) }} white-space: pre-line; overflow-wrap: anywhere;">{{ $text }}</div>
                @elseif ($type === 'image' && $src)
                    <img src="{{ $src }}" alt="" class="absolute inset-0 h-full w-full object-contain" loading="lazy">
                @elseif ($type === 'signature')
                    @if ($src)
                        <img src="{{ $src }}" alt="" class="absolute inset-x-0 top-0 h-[60%] w-full object-contain" loading="lazy">
                    @endif
                    <div class="absolute inset-x-0 bottom-0 h-[40%] overflow-hidden">
                        <div data-fit style="overflow-wrap: anywhere;">
                            @if (($el['name'] ?? '') !== '')
                                <div style="{{ $textStyle($style, 1.0, 'center') }}">{{ $el['name'] }}</div>
                            @endif
                            @if (($el['title'] ?? '') !== '')
                                <div style="{{ $textStyle($style, 0.85, 'center', false) }}">{{ $el['title'] }}</div>
                            @endif
                        </div>
                    </div>
                @elseif ($type === 'qr')
                    @if ($qrUrl)
                        <img src="{{ $qrUrl }}" alt="" class="absolute inset-0 h-full w-full object-contain">
                    @else
                        <x-certificate-qr class="absolute inset-0" />
                    @endif
                @endif
            </div>
        </div>
    @endforeach
</div>
