@php
    $fontNames = array_keys(\App\Support\Appearance\AppearanceDefaults::FONTS);
    $previewUrl = 'https://fonts.bunny.net/css?family='.implode('|', array_map(fn ($slug) => $slug.':400,700', \App\Support\Appearance\AppearanceDefaults::FONTS)).'&display=swap';
@endphp
<link href="{{ $previewUrl }}" rel="stylesheet">
<section class="card" x-data="{ heading: @js($f['fonts']['heading']), body: @js($f['fonts']['body']) }">
    <div class="card-head"><h2 class="section-title">Fonts</h2></div>
    <div class="space-y-5 p-6">
        <div class="grid gap-5 sm:grid-cols-2">
            <div>
                <label class="form-label" for="font-heading">Headings</label>
                <select id="font-heading" name="fonts[heading]" x-model="heading" class="form-input">
                    @foreach ($fontNames as $font)
                        <option value="{{ $font }}" @selected($f['fonts']['heading'] === $font)>{{ $font }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="form-label" for="font-body">Body text</label>
                <select id="font-body" name="fonts[body]" x-model="body" class="form-input">
                    @foreach ($fontNames as $font)
                        <option value="{{ $font }}" @selected($f['fonts']['body'] === $font)>{{ $font }}</option>
                    @endforeach
                </select>
            </div>
        </div>
        <fieldset>
            <legend class="form-label">Text size</legend>
            <div class="flex flex-wrap gap-4">
                @foreach (['small' => 'Small (15 px)', 'normal' => 'Normal (16 px)', 'large' => 'Large (17 px)'] as $size => $label)
                    <label class="flex items-center gap-2 text-sm text-slate-700">
                        <input type="radio" name="fonts[size]" value="{{ $size }}" class="form-check" @checked($f['fonts']['size'] === $size)> {{ $label }}
                    </label>
                @endforeach
            </div>
        </fieldset>
        <div class="rounded-xl bg-slate-50 p-4">
            <p class="text-xl font-bold text-ink" :style="`font-family: '${heading}'`">Introduction to Data Science</p>
            <p class="mt-1 text-sm text-slate-600" :style="`font-family: '${body}'`">Watch the lessons, pass the short quiz and download your certificate.</p>
        </div>
    </div>
</section>
