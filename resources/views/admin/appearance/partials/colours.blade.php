@php
    $colourLabels = [
        'primary' => ['Primary', 'Buttons, highlights and active links.'],
        'primary_fg' => ['Button text', 'Text on primary buttons.'],
        'secondary' => ['Secondary', 'Second accent colour.'],
        'accent' => ['Accent', 'Badges and decorations.'],
        'header_bg' => ['Header background', 'The top bar.'],
        'header_fg' => ['Header text', 'Text in the top bar.'],
        'link' => ['Links', 'Text links.'],
        'success' => ['Success', 'Passed, done, saved.'],
        'warning' => ['Warning', 'Needs attention.'],
        'danger' => ['Error', 'Errors and destructive actions.'],
        'page' => ['Page background', 'Behind the cards.'],
        'ink' => ['Headings and text', 'Main text colour.'],
    ];
@endphp
<section class="card">
    <div class="card-head"><h2 class="section-title">Colours</h2></div>
    <div class="grid gap-5 p-6 sm:grid-cols-2 lg:grid-cols-3">
        @foreach (\App\Support\Appearance\AppearanceDefaults::COLOUR_KEYS as $key => $_)
            <div>
                <label class="form-label" for="colour-{{ $key }}">{{ $colourLabels[$key][0] }}</label>
                <div class="flex items-center gap-2">
                    <input type="color" class="h-10 w-12 shrink-0 cursor-pointer rounded-lg border border-slate-200 bg-white p-1"
                           value="{{ strtolower(preg_match('/^#[0-9A-Fa-f]{6}$/', (string) $f['colours'][$key]) ? $f['colours'][$key] : '#000000') }}"
                           :value="swatch('{{ $key }}')" @input="pick('{{ $key }}', $event.target.value)" aria-label="{{ $colourLabels[$key][0] }} colour picker">
                    <input id="colour-{{ $key }}" name="colours[{{ $key }}]" value="{{ $f['colours'][$key] }}" x-model="colours.{{ $key }}"
                           required maxlength="7" pattern="#[0-9A-Fa-f]{6}" class="form-input font-mono uppercase" :class="validHex(colours.{{ $key }}) ? '' : 'border-danger'">
                </div>
                <p class="form-hint">{{ $colourLabels[$key][1] }}</p>
            </div>
        @endforeach
    </div>
</section>
