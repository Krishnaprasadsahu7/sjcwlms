@php
    $isSuper = auth()->user()->isSuperAdmin();
    $hasFilters = collect($filters)->filter(fn ($v) => $v !== null && $v !== '')->isNotEmpty();
    $deptQuery = $isSuper && $department ? ['department_id' => $department->id] : [];
    $canDesign = auth()->user()->can('viewAny', \App\Models\CertificateTemplate::class);
@endphp
<x-app-layout>
    <x-slot name="header"><x-breadcrumb :items="['Manage', 'Certificates', 'Issued certificates']" /></x-slot>
    <div class="space-y-6">
        <x-page-header title="Issued certificates" :subtitle="$department ? 'Certificates issued for '.$department->name.' courses.' : 'Certificates issued for the courses you can see.'">
            @if ($isSuper && $departments->isNotEmpty())
                <x-slot name="actions">
                    <form method="GET" action="{{ route('admin.certificates.index') }}">
                        <label for="dept-filter" class="sr-only">Department</label>
                        <select id="dept-filter" name="department_id" class="form-input max-w-xs" onchange="this.form.submit()">
                            <option value="">All departments</option>
                            @foreach ($departments as $d)
                                <option value="{{ $d->id }}" @selected($department?->id === $d->id)>{{ $d->name }}</option>
                            @endforeach
                        </select>
                        <noscript><button class="btn-soft btn-sm">Show</button></noscript>
                    </form>
                </x-slot>
            @endif
        </x-page-header>

        <x-flash />

        @include('admin.certificates._tabs', ['active' => 'issued'])

        <section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <x-stat-card label="Issued" :value="$stats['issued']" icon="award" tone="sky" />
            <x-stat-card label="Active" :value="$stats['active']" icon="check-circle" tone="teal" />
            <x-stat-card label="Revoked" :value="$stats['revoked']" icon="x" tone="rose" />
            <x-stat-card label="Pending" :value="$stats['pending']" icon="clock" tone="amber" hint="Passed but no certificate" />
        </section>

        @if ($stats['pending'] > 0)
            <div class="alert-warning" role="status">
                <x-icon name="clock" />
                <span>
                    {{ $stats['pending'] }} {{ \Illuminate\Support\Str::plural('student', $stats['pending']) }} passed but {{ $stats['pending'] === 1 ? 'has' : 'have' }} no certificate. Check that the course has a certificate template.
                    @if ($canDesign)
                        <a href="{{ route('admin.templates.index', $deptQuery) }}" class="link-action">Templates</a>
                    @endif
                </span>
            </div>
        @endif

        <form method="GET" class="card flex flex-wrap items-end gap-3 p-4">
            @if ($deptQuery)<input type="hidden" name="department_id" value="{{ $department->id }}">@endif
            <div class="min-w-[12rem] flex-1">
                <label class="form-label" for="q">Search</label>
                <input id="q" name="q" value="{{ $filters['q'] }}" maxlength="100" class="form-input" placeholder="Number or student name">
            </div>
            <div>
                <label class="form-label" for="course">Course</label>
                <select id="course" name="course" class="form-input">
                    <option value="">All courses</option>
                    @foreach ($courses as $c)
                        <option value="{{ $c->id }}" @selected((int) $filters['course'] === $c->id)>{{ $c->title }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="form-label" for="status">Status</label>
                <select id="status" name="status" class="form-input">
                    <option value="">Any status</option>
                    <option value="active" @selected($filters['status'] === 'active')>Active</option>
                    <option value="revoked" @selected($filters['status'] === 'revoked')>Revoked</option>
                </select>
            </div>
            <button class="btn-soft"><x-icon name="filter" class="h-4 w-4" /> Filter</button>
            @if ($hasFilters)<a href="{{ route('admin.certificates.index', $deptQuery) }}" class="link-action pb-2.5">Clear</a>@endif
        </form>

        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr><th>Number</th><th>Student</th><th>Course</th><th>Score</th><th>Issued</th><th>Status</th><th><span class="sr-only">Actions</span></th></tr>
                </thead>
                <tbody>
                @forelse ($rows as $c)
                    @php($snapshot = $c->data_snapshot ?? [])
                    <tr>
                        <td class="whitespace-nowrap"><a href="{{ route('admin.certificates.show', $c) }}" class="link-action font-mono text-sm">{{ $c->number }}</a></td>
                        <td>
                            <div class="flex items-center gap-3">
                                <x-avatar :name="$c->user->name" />
                                <div class="min-w-0">
                                    <p class="truncate font-medium text-ink">{{ $c->user->name }}</p>
                                    @if ($c->user->department)
                                        <span class="badge-neutral" title="{{ $c->user->department->name }}">{{ $c->user->department->code }}</span>
                                    @else
                                        <span class="badge-neutral">None</span>
                                    @endif
                                </div>
                            </div>
                        </td>
                        <td class="text-slate-600">{{ $c->course?->title ?? ($snapshot['course_title'] ?? '') }}</td>
                        <td class="whitespace-nowrap text-slate-600">{{ collect([$snapshot['score_marks'] ?? '', $snapshot['score_percent'] ?? ''])->filter()->implode(' · ') ?: '—' }}</td>
                        <td class="whitespace-nowrap text-slate-500">{{ $c->issued_at->copy()->setTimezone(config('certificates.timezone'))->format('d M Y') }}</td>
                        <td class="whitespace-nowrap">
                            @if ($c->isRevoked())
                                <span class="badge-danger"><x-icon name="x" class="h-3.5 w-3.5" />Revoked</span>
                            @else
                                <span class="badge-success"><x-icon name="check" class="h-3.5 w-3.5" />Valid</span>
                            @endif
                        </td>
                        <td class="whitespace-nowrap text-right">
                            <a href="{{ route('admin.certificates.show', $c) }}" class="link-action">View</a>
                            <a href="{{ route('certificates.download', $c) }}" class="link-action ms-3">Download</a>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7"><x-empty-state icon="award" :title="$hasFilters ? 'No certificates match these filters' : 'No certificates yet'" :text="$hasFilters ? 'Try another number, name, course or status.' : 'Certificates appear here as students pass their course quizzes.'" /></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div>{{ $rows->links() }}</div>
    </div>
</x-app-layout>
