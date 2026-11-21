@php($c = $course ?? null)
@if (auth()->user()->isSuperAdmin() && ! $c)
    <div>
        <label class="form-label" for="department_id">Department</label>
        <select id="department_id" name="department_id" required class="form-input">
            <option value="">Choose a department</option>
            @foreach ($departments as $d)
                <option value="{{ $d->id }}" @selected(old('department_id') == $d->id)>{{ $d->name }}</option>
            @endforeach
        </select>
    </div>
@endif

<div>
    <label class="form-label" for="title">Title</label>
    <input id="title" name="title" value="{{ old('title', $c?->title) }}" required maxlength="150" class="form-input" placeholder="e.g. Pharmacology basics">
</div>

<div>
    <label class="form-label" for="description">Description</label>
    <textarea id="description" name="description" rows="5" maxlength="5000" class="form-input">{{ old('description', $c?->description) }}</textarea>
</div>

<div>
    <label class="form-label" for="watch_percent">Watch % override</label>
    <input id="watch_percent" type="number" min="0" max="100" name="watch_percent" value="{{ old('watch_percent', $c?->watch_percent) }}" class="form-input" placeholder="Department default">
    <p class="form-hint">Leave empty to use the department default (0-100).</p>
</div>

<div>
    <label class="form-label" for="cover">Cover image</label>
    <div class="mt-2 flex items-center gap-4">
        @if ($c?->cover_path)
            <img src="{{ asset('storage/'.$c->cover_path) }}" alt="" class="h-14 w-24 rounded-xl object-cover ring-1 ring-slate-200">
        @endif
        <input id="cover" type="file" name="cover" accept="image/png,image/jpeg,image/webp">
    </div>
    <p class="form-hint">PNG, JPG or WebP, up to 2 MB.</p>
</div>
