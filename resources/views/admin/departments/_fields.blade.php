@php($d = $department ?? null)
@php($isSuper = auth()->user()->isSuperAdmin())
@if ($errors->any())
    <div class="mb-4 text-red-600 text-sm"><ul>@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
@endif
@if ($isSuper)
    <div class="mb-4">
        <label class="block text-sm font-medium" for="name">Name</label>
        <input id="name" name="name" value="{{ old('name', $d?->name) }}" required maxlength="120" class="mt-1 w-full border-gray-300 rounded">
    </div>
    <div class="mb-4">
        <label class="block text-sm font-medium" for="code">Code</label>
        <input id="code" name="code" value="{{ old('code', $d?->code) }}" required maxlength="10" class="mt-1 w-full border-gray-300 rounded">
    </div>
    <div class="mb-4">
        <input type="hidden" name="active" value="0">
        <label><input type="checkbox" name="active" value="1" @checked(old('active', $d?->active ?? true))> Active</label>
    </div>
@endif
<div class="mb-4">
    <label class="block text-sm font-medium" for="default_watch_percent">Default watch % (0-100)</label>
    <input id="default_watch_percent" type="number" min="0" max="100" name="default_watch_percent" value="{{ old('default_watch_percent', $d?->default_watch_percent ?? 80) }}" class="mt-1 w-full border-gray-300 rounded">
</div>
<div class="mb-4">
    <label class="block text-sm font-medium" for="default_pass_percent">Default pass % (1-100)</label>
    <input id="default_pass_percent" type="number" min="1" max="100" name="default_pass_percent" value="{{ old('default_pass_percent', $d?->default_pass_percent ?? 50) }}" class="mt-1 w-full border-gray-300 rounded">
</div>
<div class="mb-4">
    <label class="block text-sm font-medium" for="logo">Logo (png/jpg/webp, max 2 MB)</label>
    <input id="logo" type="file" name="logo" accept="image/png,image/jpeg,image/webp" class="mt-1">
    @if ($d?->logo_path)<img src="{{ asset('storage/'.$d->logo_path) }}" alt="" class="h-12 mt-2">@endif
</div>
