@php
    use App\Enums\Role;

    $me = auth()->user();
    $super = $me->isSuperAdmin();
    $hour = (int) now()->format('G');
    $greeting = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');

    $actions = match (true) {
        $super => [
            ['building', 'tile-sky', 'Manage departments', 'Logos, watch % and pass marks', route('admin.departments.index')],
            ['users', 'tile-amber', 'Manage staff', 'Appoint department admins', route('admin.staff.index')],
            ['check-circle', 'tile-teal', 'Review sign-ups', 'Approve new student accounts', route('admin.approvals.index')],
            ['sliders', 'tile-violet', 'Portal settings', 'College name, sign-up rules', route('admin.settings.edit')],
        ],
        $me->role === Role::DeptAdmin => array_values(array_filter([
            $me->department_id ? ['building', 'tile-sky', 'Department settings', 'Logo, watch % and pass mark', route('admin.departments.edit', $me->department_id)] : null,
            ['users', 'tile-amber', 'Faculty', 'Add and manage teachers', route('admin.staff.index')],
            ['cap', 'tile-teal', 'Students', 'Students in your department', route('admin.students.index')],
        ])),
        default => [
            ['cap', 'tile-teal', 'Students', 'Students in your department', route('admin.students.index')],
            ['user', 'tile-violet', 'My profile', 'Update your details and password', route('profile.edit')],
        ],
    };
@endphp
<x-app-layout>
    <x-slot name="header"><x-breadcrumb :items="['Dashboard']" /></x-slot>

    <div class="space-y-6">
        <x-page-header :title="$greeting.', '.\Illuminate\Support\Str::of($me->name)->explode(' ')->first().' 👋'" subtitle="Here's what's happening in your portal today.">
            @if ($super)
                <x-slot name="actions">
                    <a href="{{ route('admin.students.import.form') }}" class="btn-soft"><x-icon name="upload" class="h-4 w-4" /> Import students</a>
                    <a href="{{ route('admin.departments.create') }}" class="btn-primary"><x-icon name="plus" class="h-4 w-4" /> New department</a>
                </x-slot>
            @elseif ($me->role === Role::DeptAdmin)
                <x-slot name="actions">
                    <a href="{{ route('admin.staff.create') }}" class="btn-primary"><x-icon name="plus" class="h-4 w-4" /> Add faculty</a>
                </x-slot>
            @endif
        </x-page-header>

        <section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            @if ($super)
                <x-stat-card label="Active departments" :value="$stats['departments']" icon="building" tone="amber" :href="route('admin.departments.index')" />
            @endif
            <x-stat-card label="Students" :value="$stats['students']" icon="cap" tone="sky" :href="route('admin.students.index')" />
            <x-stat-card label="Courses" :value="$stats['courses']" icon="book" tone="teal" :href="route('admin.courses.index')" />
            <x-stat-card label="Faculty" :value="$stats['faculty']" icon="users" tone="violet" :href="$me->role === Role::Faculty ? null : route('admin.staff.index')" />
            @if ($super)
                <x-stat-card label="Pending sign-ups" :value="$stats['pending']" icon="clock" tone="teal" :href="route('admin.approvals.index')" />
            @else
                <x-stat-card label="Department admins" :value="$stats['dept_admins']" icon="building" tone="teal" />
            @endif
        </section>

        <section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <x-stat-card label="Enrolments" :value="$stats['enrolments']" icon="users" tone="sky" :hint="'+'.$stats['new_enrolments_7d'].' in the last 7 days'" />
            <x-stat-card label="Completed" :value="$stats['completed']" icon="check-circle" tone="teal" />
            <x-stat-card label="Quiz pass rate" hint="of submitted attempts" :value="$stats['pass_rate'] === null ? '—' : $stats['pass_rate'].'%'" icon="award" tone="violet" />
            <x-stat-card label="Certificates issued" :value="$stats['certificates']" icon="award" tone="amber" />
        </section>

        @if ($stats['flagged_lessons']->isNotEmpty())
            <div class="alert-warning block">
                <h2 class="section-title">Videos need attention</h2>
                <ul class="mt-2 list-inside list-disc text-sm">
                    @foreach ($stats['flagged_lessons'] as $lesson)
                        <li><a href="{{ route('admin.lessons.edit', $lesson) }}" class="font-medium underline">{{ $lesson->title }}</a> <span class="text-amber-700">· {{ $lesson->course->title }}</span></li>
                    @endforeach
                </ul>
            </div>
        @endif

        <section class="grid gap-6 xl:grid-cols-3">
            <div class="card xl:col-span-3">
                <div class="card-head"><h2 class="section-title">Quick actions</h2></div>
                <div class="grid gap-4 p-6 sm:grid-cols-2">
                    @foreach ($actions as [$icon, $tile, $title, $text, $href])
                        <a href="{{ $href }}" class="group flex items-center gap-4 rounded-xl border border-slate-100 p-4 transition duration-300 hover:-translate-y-0.5 hover:border-primary/20 hover:shadow-card">
                            <span class="{{ $tile }} h-12 w-12 transition duration-300 group-hover:rotate-6"><x-icon :name="$icon" class="h-6 w-6" /></span>
                            <span class="min-w-0 flex-1">
                                <span class="block font-display text-base font-semibold text-ink group-hover:text-primary">{{ $title }}</span>
                                <span class="block text-sm text-slate-500">{{ $text }}</span>
                            </span>
                            <x-icon name="arrow-left" class="h-4 w-4 rotate-180 text-slate-300 transition group-hover:translate-x-1 group-hover:text-primary" />
                        </a>
                    @endforeach
                </div>
            </div>
        </section>

        <div class="card overflow-hidden">
            <div class="card-head"><h2 class="section-title">Courses</h2></div>
            <div class="table-wrap">
                <table class="data-table">
                    <thead><tr><th>Course</th><th>Department</th><th>Learners</th><th>Completed</th><th>Passed</th><th><span class="sr-only">Actions</span></th></tr></thead>
                    <tbody>
                        @forelse ($stats['top_courses'] as $course)
                            <tr>
                                <td class="font-medium text-ink">{{ $course->title }}</td>
                                <td><span class="badge-primary">{{ $course->department?->code ?? '—' }}</span></td>
                                <td>{{ $course->learners_count }}</td>
                                <td>{{ $course->completed_count }}</td>
                                <td>{{ $course->passed_count }}</td>
                                <td class="text-right"><a href="{{ route('admin.courses.learners', $course) }}" class="btn-soft">Learners</a></td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="py-6 text-center text-slate-500">No courses yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</x-app-layout>
