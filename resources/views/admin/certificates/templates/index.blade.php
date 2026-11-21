@php
    use App\Support\Certificates\FieldValues;
    use App\Support\Certificates\PageSize;
    use Illuminate\Support\Facades\View;
    use Illuminate\Support\Str;

    $isSuper = auth()->user()->isSuperAdmin();
    // Task 4's live canvas replaces the placeholder thumbnail as soon as the component exists.
    $hasCanvas = View::exists('components.certificate-canvas');
    $sample = $hasCanvas ? FieldValues::sample() : [];
    $openModal = $errors->has('name') || $errors->has('department_id');
@endphp
<x-app-layout>
    <x-slot name="header"><x-breadcrumb :items="['Manage', 'Certificates', 'Templates']" /></x-slot>
    <div class="space-y-6">
        <x-page-header title="Certificate templates" :subtitle="$department ? 'Design the certificates '.$department->name.' students receive.' : null">
            <x-slot name="actions">
                @if ($isSuper && $departments->isNotEmpty())
                    <form method="GET" action="{{ route('admin.templates.index') }}">
                        <label for="dept-filter" class="sr-only">Department</label>
                        <select id="dept-filter" name="department_id" class="form-input max-w-xs" onchange="this.form.submit()">
                            @foreach ($departments as $d)
                                <option value="{{ $d->id }}" @selected($department?->id === $d->id)>{{ $d->name }}</option>
                            @endforeach
                        </select>
                        <noscript><button class="btn-soft btn-sm">Show</button></noscript>
                    </form>
                @endif
                @if ($department)
                    <button type="button" class="btn-primary" x-data @click="$dispatch('open-modal', 'new-template')">
                        <x-icon name="plus" class="h-4 w-4" /> New template
                    </button>
                @endif
            </x-slot>
        </x-page-header>

        <x-flash />

        @include('admin.certificates._tabs', ['active' => 'templates'])

        @if (! $department)
            <div class="card">
                <x-empty-state icon="building" title="No departments yet" text="Create a department first, then design its certificates." />
            </div>
        @elseif ($templates->isEmpty())
            <div class="card">
                <x-empty-state icon="award" title="No templates yet" text="Create your department's first certificate. You can start from a ready-made layout.">
                    <button type="button" class="btn-primary mt-5" x-data @click="$dispatch('open-modal', 'new-template')">
                        <x-icon name="plus" class="h-4 w-4" /> New template
                    </button>
                </x-empty-state>
            </div>
        @else
            <div class="grid gap-6 sm:grid-cols-2 xl:grid-cols-3">
                @foreach ($templates as $t)
                    @php
                        $v = $t->latestVersion;
                        $isDefault = $department->default_template_id === $t->id;
                        [$pw, $ph] = $v ? PageSize::dimensions($v->page_size, $v->orientation) : [297, 210];
                    @endphp
                    <article class="card flex flex-col overflow-hidden">
                        <div class="p-4 pb-0">
                            <div class="overflow-hidden rounded-xl ring-1 ring-slate-200 {{ $t->is_archived ? 'opacity-60' : '' }}">
                                @if ($hasCanvas && $v)
                                    <x-dynamic-component component="certificate-canvas" :version="$v" :values="$sample" />
                                @else
                                    <div class="flex items-center justify-center bg-slate-50 p-4 text-center" style="aspect-ratio: {{ $pw }} / {{ $ph }}">
                                        <div class="flex flex-col items-center gap-2 text-slate-400">
                                            <x-icon name="award" class="h-8 w-8" />
                                            <span class="font-display text-sm font-semibold text-slate-500">{{ $t->name }}</span>
                                        </div>
                                    </div>
                                @endif
                            </div>
                        </div>
                        <div class="flex-1 space-y-2 p-5">
                            <h2 class="font-display font-semibold text-ink">{{ $t->name }}</h2>
                            <div class="flex flex-wrap items-center gap-2">
                                @if ($isDefault && $t->is_archived)
                                    <span class="badge-warning">★ Default (archived — not used)</span>
                                @elseif ($isDefault)
                                    <span class="badge-primary">★ Default</span>
                                @endif
                                @if ($t->is_archived)
                                    <span class="badge-neutral">Archived</span>
                                @endif
                            </div>
                            <p class="text-xs text-slate-500">
                                @if ($v)
                                    v{{ $v->version }} · saved {{ $v->created_at?->diffForHumans() }}
                                @else
                                    No saved version
                                @endif
                                · {{ $t->versions_count }} {{ Str::plural('version', $t->versions_count) }}
                            </p>
                            @if ($t->is_archived && $t->courses_count > 0)
                                <p><span class="badge-warning">Used by {{ $t->courses_count }} {{ Str::plural('course', $t->courses_count) }} (archived — not used)</span></p>
                            @else
                                <p class="text-sm text-slate-600">Used by {{ $t->courses_count }} {{ Str::plural('course', $t->courses_count) }}</p>
                            @endif
                        </div>
                        <div class="flex flex-wrap items-center gap-3 border-t border-slate-100 px-5 py-4">
                            <a href="{{ route('admin.templates.edit', $t) }}" class="btn-primary btn-sm">Design</a>
                            @if (! $isDefault && ! $t->is_archived)
                                <form method="POST" action="{{ route('admin.templates.default', $t) }}">
                                    @csrf
                                    <button class="btn-soft btn-sm">Set as default</button>
                                </form>
                            @endif
                            <form method="POST" action="{{ route($t->is_archived ? 'admin.templates.unarchive' : 'admin.templates.archive', $t) }}" class="ms-auto">
                                @csrf
                                <button class="link-action rounded focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-primary/20">{{ $t->is_archived ? 'Unarchive' : 'Archive' }}</button>
                            </form>
                        </div>
                    </article>
                @endforeach
            </div>
        @endif
    </div>

    @if ($department)
        <x-modal name="new-template" :show="$openModal" maxWidth="md" focusable>
            <form method="POST" action="{{ route('admin.templates.store') }}" class="space-y-5 p-6">
                @csrf
                <div>
                    <h2 class="font-display text-lg font-semibold text-ink">New template</h2>
                    <p class="mt-1 text-sm text-slate-500">You can change everything in the designer afterwards.</p>
                </div>
                @if ($isSuper)
                    <div>
                        <label class="form-label" for="new-department">Department</label>
                        <select id="new-department" name="department_id" required class="form-input">
                            @foreach ($departments as $d)
                                <option value="{{ $d->id }}" @selected((int) old('department_id', $department->id) === $d->id)>{{ $d->name }}</option>
                            @endforeach
                        </select>
                        @error('department_id')<p class="mt-1 text-sm text-danger">{{ $message }}</p>@enderror
                    </div>
                @endif
                <div>
                    <label class="form-label" for="new-name">Name</label>
                    <input id="new-name" name="name" value="{{ old('name') }}" required maxlength="120" class="form-input" placeholder="e.g. Course completion">
                    @error('name')<p class="mt-1 text-sm text-danger">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="form-label" for="new-start">Start from</label>
                    <select id="new-start" class="form-input" disabled>
                        <option>Classic layout</option>
                    </select>
                    <p class="form-hint">Title, student name, sentence, signatures, date, number and QR code.</p>
                </div>
                <div class="flex justify-end gap-3">
                    <button type="button" class="btn-secondary" x-on:click="$dispatch('close')">Cancel</button>
                    <button class="btn-primary">Create</button>
                </div>
            </form>
        </x-modal>
    @endif
</x-app-layout>
