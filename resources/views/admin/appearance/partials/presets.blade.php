<section class="card">
    <div class="card-head"><h2 class="section-title">Presets</h2></div>
    <div class="space-y-5 p-6">
        <p class="text-sm text-slate-600">Applying a preset saves the draft with the preset's colours (your other edits on this page are saved too).</p>
        <ul class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($presets as $preset)
                <li class="flex items-center justify-between gap-3 rounded-xl border border-slate-200 p-3">
                    <div class="min-w-0">
                        <p class="truncate text-sm font-semibold text-ink">{{ $preset['name'] }}</p>
                        <div class="mt-1 flex gap-1" aria-hidden="true">
                            @foreach (['primary', 'secondary', 'accent', 'header_bg', 'page'] as $key)
                                <span class="h-4 w-4 rounded-full ring-1 ring-slate-200" style="background-color: {{ $preset['colours'][$key] }}"></span>
                            @endforeach
                        </div>
                    </div>
                    <div class="flex shrink-0 items-center gap-2">
                        <button type="submit" name="apply_preset" value="{{ $preset['name'] }}" class="btn-soft btn-sm">Apply</button>
                        @unless ($preset['builtin'])
                            @php($deleteForm = 'delete-preset-'.$loop->index)
                            <button type="submit" form="{{ $deleteForm }}" class="link-danger text-sm" aria-label="Delete preset {{ $preset['name'] }}"><x-icon name="trash" class="h-4 w-4" /></button>
                        @endunless
                    </div>
                </li>
            @endforeach
        </ul>
        <div>
            <label class="form-label" for="preset_name">Save the current colours as a preset</label>
            <div class="flex flex-wrap gap-2">
                <input id="preset_name" name="preset_name" form="save-preset-form" maxlength="{{ \App\Support\Appearance\AppearanceStore::PRESET_NAME_MAX }}" value="{{ old('preset_name') }}" class="form-input max-w-xs" placeholder="Our college">
                <button type="submit" form="save-preset-form" class="btn-secondary">Save preset</button>
            </div>
            <p class="form-hint">Up to {{ \App\Support\Appearance\AppearanceStore::MAX_CUSTOM_PRESETS }} presets of your own. The colours are kept in the draft too.</p>
        </div>
    </div>
</section>
