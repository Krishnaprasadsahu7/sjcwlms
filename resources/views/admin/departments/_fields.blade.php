@php($d = $department ?? null)
@php($isSuper = auth()->user()->isSuperAdmin())
@if ($isSuper)
    <div class="grid gap-6 sm:grid-cols-3">
        <div class="sm:col-span-2">
            <label class="form-label" for="name">Name</label>
            <input id="name" name="name" value="{{ old('name', $d?->name) }}" required maxlength="120" class="form-input" placeholder="e.g. Pharmacology">
        </div>
        <div>
            <label class="form-label" for="code">Code</label>
            <input id="code" name="code" value="{{ old('code', $d?->code) }}" required maxlength="10" class="form-input uppercase" placeholder="PHAR">
            <p class="form-hint">Used in certificate numbers.</p>
        </div>
    </div>
    <div>
        <input type="hidden" name="active" value="0">
        <label class="flex items-center gap-3">
            <input type="checkbox" name="active" value="1" class="form-check" @checked(old('active', $d?->active ?? true))>
            <span class="text-sm font-medium text-slate-700">Active</span>
        </label>
        <p class="form-hint ms-7">Inactive departments are hidden from students.</p>
    </div>
@endif

<div class="grid gap-6 sm:grid-cols-2">
    <div>
        <label class="form-label" for="default_watch_percent">Default watch %</label>
        <div class="relative">
            <input id="default_watch_percent" type="number" min="0" max="100" name="default_watch_percent" value="{{ old('default_watch_percent', $d?->default_watch_percent ?? 80) }}" class="form-input pe-10">
            <span class="pointer-events-none absolute inset-y-0 end-3 mt-1 flex items-center text-sm text-slate-400">%</span>
        </div>
        <p class="form-hint">How much of each video a student must watch (0–100).</p>
    </div>
    <div>
        <label class="form-label" for="default_pass_percent">Default pass %</label>
        <div class="relative">
            <input id="default_pass_percent" type="number" min="1" max="100" name="default_pass_percent" value="{{ old('default_pass_percent', $d?->default_pass_percent ?? 50) }}" class="form-input pe-10">
            <span class="pointer-events-none absolute inset-y-0 end-3 mt-1 flex items-center text-sm text-slate-400">%</span>
        </div>
        <p class="form-hint">Quiz score needed for a certificate (1–100).</p>
    </div>
</div>

@if ($d && isset($templates))
    <div>
        <label class="form-label" for="default_template_id">Default certificate template</label>
        <select id="default_template_id" name="default_template_id" class="form-input">
            <option value="">None</option>
            @foreach ($templates as $t)
                <option value="{{ $t->id }}" @selected((string) old('default_template_id', $d->default_template_id) === (string) $t->id)>{{ $t->name }}{{ $t->is_archived ? ' (archived — not used)' : '' }}</option>
            @endforeach
        </select>
        <p class="form-hint">
            Used by courses that don't choose their own template.
            <a href="{{ route('admin.templates.index', $isSuper ? ['department_id' => $d->id] : []) }}" class="link-action">Manage templates</a>
        </p>
    </div>
@endif

<div>
    <label class="form-label" for="logo">Logo</label>
    <div class="mt-2 flex items-center gap-4">
        @if ($d?->logo_path)
            <img src="{{ \App\Support\PublicMedia::url($d->logo_path) }}" alt="" class="h-14 w-14 rounded-xl object-contain ring-1 ring-slate-200">
        @else
            <span class="flex h-14 w-14 items-center justify-center rounded-xl bg-slate-100 text-slate-400"><x-icon name="building" class="h-6 w-6" /></span>
        @endif
        <input id="logo" type="file" name="logo" accept="image/png,image/jpeg,image/webp">
    </div>
    <p class="form-hint">PNG, JPG or WebP, up to 2 MB.</p>
</div>
