@php
    $me = auth()->user();
    $scopeName = $department?->name ?? ($me->isSuperAdmin() ? 'all departments' : ($me->department?->name ?? 'your department'));
@endphp
<x-app-layout>
    <x-slot name="header"><x-breadcrumb :items="['Manage', 'Learners']" /></x-slot>

    <div class="space-y-6">
        <x-page-header title="Learners" :subtitle="'Students from every department learning courses of '.$scopeName.'.'">
            <x-slot name="actions">
                <a href="{{ route('admin.learners.export', array_filter(['department' => $department?->id])) }}" class="btn-primary"><x-icon name="download" class="h-4 w-4" /> Download Excel</a>
            </x-slot>
        </x-page-header>

        @if ($me->isSuperAdmin())
            <form method="GET" class="flex flex-wrap items-center gap-2">
                <select name="department" class="form-input mt-0 w-auto min-w-56" aria-label="Course department">
                    <option value="">Courses of all departments</option>
                    @foreach ($departments as $d)
                        <option value="{{ $d->id }}" @selected($department?->id === $d->id)>{{ $d->name }}</option>
                    @endforeach
                </select>
                <button class="btn-soft"><x-icon name="filter" class="h-4 w-4" /> Filter</button>
            </form>
        @endif

        <section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
            <x-stat-card label="Enrolments" :value="$summary['total']" icon="users" tone="sky" />
            <x-stat-card label="Different students" :value="$summary['students']" icon="cap" tone="violet" />
            <x-stat-card label="Finished all lessons" :value="$summary['completed']" icon="check-circle" tone="teal" />
            <x-stat-card label="Passed quiz" :value="$summary['passed_quiz']" icon="award" tone="fuchsia" />
            <x-stat-card label="Home departments" :value="$summary['by_department']->count()" icon="building" tone="amber" />
        </section>

        <div class="grid gap-6 xl:grid-cols-3">
            <x-learners-by-department :items="$summary['by_department']" :total="$summary['total']" />

            <div class="table-wrap xl:col-span-2">
                <div class="card-head"><h2 class="section-title">Courses</h2><span class="badge-neutral">{{ $courses->count() }}</span></div>
                <table class="data-table">
                    <thead><tr><th>Course</th><th>Status</th><th>Learners</th><th>Completed</th><th>Completion</th><th class="text-right"></th></tr></thead>
                    <tbody>
                    @forelse ($courses as $c)
                        @php($rate = $c->learners_count > 0 ? round($c->completed_count * 100 / $c->learners_count) : 0)
                        <tr>
                            <td>
                                <p class="font-medium text-ink">{{ $c->title }}</p>
                                <p class="text-xs text-slate-500">{{ $c->department->name }} · {{ $c->lessons_count }} {{ \Illuminate\Support\Str::plural('lesson', $c->lessons_count) }}</p>
                            </td>
                            <td><x-status-badge :status="$c->status" /></td>
                            <td class="font-semibold text-ink">{{ $c->learners_count }}</td>
                            <td>{{ $c->completed_count }}</td>
                            <td class="min-w-[8rem]">
                                <div class="flex items-center gap-2">
                                    <div class="h-2 flex-1 overflow-hidden rounded-full bg-slate-100"><div class="h-full rounded-full bg-gradient-to-r from-success to-primary" style="width: {{ $rate }}%"></div></div>
                                    <span class="w-9 text-right text-xs font-semibold text-slate-600">{{ $rate }}%</span>
                                </div>
                            </td>
                            <td class="text-right"><a href="{{ route('admin.courses.learners', $c) }}" class="link-action whitespace-nowrap">View learners</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="6"><x-empty-state icon="book" title="No courses yet" text="Create a course to start tracking its learners." /></td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</x-app-layout>
