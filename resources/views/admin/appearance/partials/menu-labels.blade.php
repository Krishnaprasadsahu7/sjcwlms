<section class="card">
    <div class="card-head"><h2 class="section-title">Menu labels</h2></div>
    <div class="space-y-5 p-6">
        <p class="text-sm text-slate-600">Rename these menu entries. Leave a box blank to keep the usual name.</p>
        <div class="grid gap-5 sm:grid-cols-2">
            @foreach (\App\Support\Appearance\AppearanceDefaults::MENU_LABEL_KEYS as $key => $default)
                <div>
                    <label class="form-label" for="menu-{{ $key }}">{{ $default }} <span class="font-normal text-slate-400">({{ in_array($key, ['courses', 'certificates'], true) ? 'staff menu' : 'student menu' }})</span></label>
                    <input id="menu-{{ $key }}" name="menu_labels[{{ $key }}]" value="{{ $f['menu_labels'][$key] }}" maxlength="30" placeholder="{{ $default }}" class="form-input">
                </div>
            @endforeach
        </div>
    </div>
</section>
