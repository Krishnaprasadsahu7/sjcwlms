{{-- Segmented navigation for the certificates area. Needs $active ('templates' | 'issued' | 'grades') and $department (nullable). --}}
@php
    $deptQuery = auth()->user()->isSuperAdmin() && $department ? ['department_id' => $department->id] : [];
    // Faculty see only the issued list; design (templates, grade bands) stays with admins.
    $designs = auth()->user()->can('viewAny', \App\Models\CertificateTemplate::class);
    $tabs = [
        'templates' => ['Templates', $designs ? route('admin.templates.index', $deptQuery) : null],
        'issued' => ['Issued certificates', route('admin.certificates.index', $deptQuery)],
        'grades' => ['Grade bands', $designs && $department ? route('admin.grade-bands.edit', $department) : null],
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
