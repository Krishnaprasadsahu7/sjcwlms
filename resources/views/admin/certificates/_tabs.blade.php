{{-- Segmented navigation for the certificates area. Needs $active ('templates' | 'issued' | 'grades') and $department (nullable). --}}
@php
    $deptQuery = auth()->user()->isSuperAdmin() && $department ? ['department_id' => $department->id] : [];
    $tabs = [
        'templates' => ['Templates', route('admin.templates.index', $deptQuery)],
        // The issued list arrives with its own route (Task 7); until then the tab is not shown.
        'issued' => ['Issued certificates', \Illuminate\Support\Facades\Route::has('admin.certificates.index') ? route('admin.certificates.index', $deptQuery) : null],
        'grades' => ['Grade bands', $department ? route('admin.grade-bands.edit', $department) : null],
    ];
@endphp
<nav class="inline-flex w-full rounded-xl bg-slate-100 p-1 sm:w-auto" aria-label="Certificates">
    @foreach ($tabs as $key => [$label, $href])
        @continue($href === null)
        <a href="{{ $href }}" @if ($active === $key) aria-current="page" @endif
           class="{{ $active === $key ? 'bg-white text-ink shadow-card' : 'text-slate-500 hover:text-ink' }} flex flex-1 items-center justify-center gap-2 rounded-lg px-4 py-2 text-sm font-semibold transition focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-primary/20 sm:flex-none">
            {{ $label }}
        </a>
    @endforeach
</nav>
