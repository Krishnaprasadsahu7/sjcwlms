@use('App\Support\Appearance\AppearanceDefaults')
@use('App\Support\Appearance\Contrast')
@php
    // Form values: the last submission after a validation error, else the draft.
    $section = fn (string $key) => array_merge($draft[$key], is_array(old($key)) ? old($key) : []);
    $f = [
        'college_name' => old('college_name', $collegeName),
        'identity' => $section('identity'),
        'colours' => $section('colours'),
        'fonts' => $section('fonts'),
        'login' => $section('login'),
        'announcement' => $section('announcement'),
        'footer' => $section('footer'),
        'menu_labels' => $section('menu_labels'),
    ];
    $f['footer']['social'] = array_merge($draft['footer']['social'], is_array(old('footer.social')) ? old('footer.social') : []);

    $initial = [
        'colours' => $f['colours'],
        'defaults' => AppearanceDefaults::DEFAULT_COLOURS,
        'pairs' => collect(Contrast::PAIRS)->map(fn ($p, $label) => ['label' => $label, 'fg' => $p[0], 'bg' => $p[1]])->values(),
        'images' => [
            'logo_light' => $f['identity']['logo_light'],
            'logo_dark' => $f['identity']['logo_dark'],
            'favicon' => $f['identity']['favicon'],
            'background_image' => $f['login']['background_image'],
            'banners' => array_values((array) $f['login']['banners']),
        ],
        'links' => array_values((array) $f['footer']['links']),
        'maxBanners' => AppearanceDefaults::MAX_BANNERS,
        'uploadUrl' => route('admin.appearance.assets.store'),
        // A real-looking name the route accepts; url() in appearance-editor.js swaps it for the file.
        'brandingPlaceholder' => $placeholder = '00000000-0000-0000-0000-000000000000.png',
        'brandingUrl' => route('branding.show', $placeholder),
    ];
@endphp
<x-app-layout>
    <x-slot name="header"><x-breadcrumb :items="['Manage', 'Appearance']" /></x-slot>

    <div class="space-y-6" x-data="appearanceEditor(@js($initial))">
        <x-page-header title="Appearance" subtitle="The college name, logo, colours and fonts everyone sees. Changes stay in a draft until you publish them." />

        <x-flash />

        @if ($unpublished)
            <div class="alert-warning" role="status"><x-icon name="clock" /><span>The draft has changes that are not published yet. Only you can see them here.</span></div>
        @endif

        {{-- Edit / Preview tabs (tab lives in appearanceEditor, so $refs.form stays in its scope). --}}
        <div class="space-y-6">
            <div class="inline-flex w-full rounded-xl bg-slate-100 p-1 sm:w-auto" role="tablist" aria-label="Appearance views">
                @foreach (['edit' => 'Edit', 'preview' => 'Preview'] as $key => $label)
                    <button type="button" role="tab" id="tab-{{ $key }}" aria-controls="panel-{{ $key }}"
                            :aria-selected="(tab === '{{ $key }}').toString()" aria-selected="{{ $key === 'edit' ? 'true' : 'false' }}"
                            @click="tab = '{{ $key }}'"
                            :class="tab === '{{ $key }}' ? 'bg-white text-ink shadow-card' : 'text-slate-500 hover:text-ink'"
                            class="{{ $key === 'edit' ? 'bg-white text-ink shadow-card' : 'text-slate-500 hover:text-ink' }} flex flex-1 items-center justify-center gap-2 rounded-lg px-4 py-2 text-sm font-semibold transition focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-primary/20 sm:flex-none">
                        @if ($key === 'preview')<x-icon name="eye" class="h-4 w-4" />@endif {{ $label }}
                    </button>
                @endforeach
            </div>

            <div id="panel-edit" role="tabpanel" aria-labelledby="tab-edit" x-show="tab === 'edit'" class="grid gap-6 xl:grid-cols-[minmax(0,1fr)_320px]">
                <form method="POST" action="{{ route('admin.appearance.update') }}" id="appearance-form" x-ref="form" class="min-w-0 space-y-6">
                    @csrf
                    @method('PUT')
                    {{-- Default button: Enter in a field saves the draft (not the first preset's Apply). --}}
                    <button type="submit" class="sr-only" tabindex="-1" aria-hidden="true">Save draft</button>

                    @include('admin.appearance.partials.identity')
                    @include('admin.appearance.partials.colours')
                    @include('admin.appearance.partials.fonts')
                    @include('admin.appearance.partials.presets')
                    @include('admin.appearance.partials.login')
                    @include('admin.appearance.partials.announcement')
                    @include('admin.appearance.partials.footer')
                    @include('admin.appearance.partials.menu-labels')
                </form>

                <aside class="space-y-6 xl:sticky xl:top-24 xl:self-start">
                    @include('admin.appearance.partials.actions')
                    @include('admin.appearance.partials.contrast')
                    @include('admin.appearance.partials.versions')
                </aside>
            </div>

            @include('admin.appearance.preview')
        </div>

        {{-- Forms the controls above point at with form="…" (forms cannot be nested). --}}
        <form method="POST" action="{{ route('admin.appearance.presets.store') }}" id="save-preset-form" class="hidden">
            @csrf
            @foreach (AppearanceDefaults::COLOUR_KEYS as $key => $_)
                <input type="hidden" name="colours[{{ $key }}]" value="{{ $f['colours'][$key] }}" :value="colours['{{ $key }}']">
            @endforeach
        </form>
        @foreach ($presets as $preset)
            @unless ($preset['builtin'])
                <form method="POST" action="{{ route('admin.appearance.presets.destroy', $preset['name']) }}" id="delete-preset-{{ $loop->index }}" class="hidden"
                      onsubmit="return confirm({{ Js::from('Delete the preset "'.$preset['name'].'"?') }})">
                    @csrf
                    @method('DELETE')
                </form>
            @endunless
        @endforeach

        <x-modal name="publish-appearance" maxWidth="md" focusable>
            <form method="POST" action="{{ route('admin.appearance.publish') }}" class="space-y-5 p-6">
                @csrf
                <div>
                    <h2 class="font-display text-lg font-semibold text-ink">Publish this look?</h2>
                    <p class="mt-1 text-sm text-slate-500">Everyone will see the saved draft straight away. You can restore an earlier version at any time.</p>
                </div>
                <p x-show="dirty" class="alert-warning" style="display: none"><x-icon name="clock" /><span>You have edits on this page that are not saved. Publish uses the saved draft, so save the draft first.</span></p>
                <div x-show="warnings.length" class="rounded-xl border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900">
                    <p class="font-medium">Some colours may be hard to read:</p>
                    <ul class="mt-1 list-disc ps-5">
                        <template x-for="w in warnings" :key="w.label">
                            <li><span x-text="w.label"></span>: <span x-text="w.ratio + ':1'"></span> (needs 4.5:1)</li>
                        </template>
                    </ul>
                    <p class="mt-1">You can still publish.</p>
                </div>
                <div class="flex justify-end gap-3">
                    <button type="button" class="btn-secondary" x-on:click="$dispatch('close')">Cancel</button>
                    <button class="btn-primary">Publish</button>
                </div>
            </form>
        </x-modal>
    </div>
</x-app-layout>
