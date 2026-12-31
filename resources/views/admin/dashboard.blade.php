@php
    use App\Enums\Role;

    $me = auth()->user();
    $super = $me->isSuperAdmin();
    // The college's own clock, not the server's UTC, for the greeting and the date line.
    $local = now(config('lms.schedule_timezone', 'Asia/Kolkata'));
    $hour = (int) $local->format('G');
    $greeting = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');
    $first = \Illuminate\Support\Str::of($me->name)->explode(' ')->first();

    $pct = fn (int $part, int $whole) => $whole > 0 ? (int) round($part * 100 / $whole) : 0;

    $actions = match (true) {
        $super => [
            ['building', 'bg-primary/10 text-primary', 'Departments', 'Logos, watch % and pass marks', route('admin.departments.index')],
            ['book', 'bg-success/10 text-success', 'Courses', 'Lessons, quizzes, marks and analytics', route('admin.courses.index')],
            ['users', 'bg-secondary/10 text-secondary', 'Staff', 'Appoint department admins', route('admin.staff.index')],
            ['sliders', 'bg-accent/10 text-accent', 'Portal settings', 'College name, sign-up rules', route('admin.settings.edit')],
        ],
        $me->role === Role::DeptAdmin => array_values(array_filter([
            ['book', 'bg-success/10 text-success', 'Courses', 'Lessons, quizzes, marks and analytics', route('admin.courses.index')],
            ['users', 'bg-secondary/10 text-secondary', 'Faculty', 'Add and manage teachers', route('admin.staff.index')],
            ['cap', 'bg-primary/10 text-primary', 'Students', 'Students in your department', route('admin.students.index')],
            $me->department_id ? ['building', 'bg-accent/10 text-accent', 'Department settings', 'Logo, watch % and pass mark', route('admin.departments.edit', $me->department_id)] : null,
        ])),
        default => [
            ['book', 'bg-success/10 text-success', 'My courses', 'Lessons, quizzes, marks and analytics', route('admin.courses.index')],
            ['cap', 'bg-primary/10 text-primary', 'Students', 'Students in your department', route('admin.students.index')],
            ['user', 'bg-accent/10 text-accent', 'My profile', 'Update your details and password', route('profile.edit')],
        ],
    };

    $learning = [
        ['Enrolments', $stats['enrolments'], '+'.$stats['new_enrolments_7d'].' in the last 7 days', null, 'bg-primary'],
        ['Completed', $stats['completed'], $pct($stats['completed'], $stats['enrolments']).'% of enrolments', $pct($stats['completed'], $stats['enrolments']), 'bg-success'],
        ['Quiz pass rate', $stats['pass_rate'] === null ? '—' : $stats['pass_rate'].'%', 'of submitted attempts', $stats['pass_rate'], 'bg-accent'],
        ['Certificates issued', $stats['certificates'], $stats['passed'].' passed the final quiz', null, 'bg-secondary'],
    ];
@endphp
<x-app-layout>
    <x-slot name="header"><x-breadcrumb :items="['Dashboard']" /></x-slot>

    <div class="space-y-6">
        {{-- Welcome --}}
        <section class="relative overflow-hidden rounded-2xl border border-slate-100 bg-gradient-to-br from-white via-white to-primary/[0.06] p-6 shadow-card sm:p-7">
            <span class="pointer-events-none absolute -right-16 -top-20 h-56 w-56 rounded-full bg-primary/[0.05]"></span>
            <div class="relative flex flex-col gap-5 sm:flex-row sm:items-center sm:justify-between">
                <div class="min-w-0">
                    <p class="text-sm font-medium text-slate-400">{{ $local->format('l, j F Y') }}</p>
                    <h1 class="mt-1 font-display text-2xl font-bold text-ink sm:text-3xl">{{ $greeting }}, {{ $first }}</h1>
                    <p class="mt-1.5 text-sm text-slate-500">
                        Here's what's happening in {{ $super ? 'your portal' : ($me->department?->name ?? 'your department') }} today.
                    </p>
                </div>
                @if ($super)
                    <div class="flex flex-wrap items-center gap-2">
                        <a href="{{ route('admin.students.import.form') }}" class="btn-secondary"><x-icon name="upload" class="h-4 w-4" /> Import students</a>
                        <a href="{{ route('admin.departments.create') }}" class="btn-primary"><x-icon name="plus" class="h-4 w-4" /> New department</a>
                    </div>
                @elseif ($me->role === Role::DeptAdmin)
                    <div class="flex flex-wrap items-center gap-2">
                        <a href="{{ route('admin.courses.create') }}" class="btn-secondary"><x-icon name="book" class="h-4 w-4" /> New course</a>
                        <a href="{{ route('admin.staff.create') }}" class="btn-primary"><x-icon name="plus" class="h-4 w-4" /> Add faculty</a>
                    </div>
                @endif
            </div>
        </section>

        @if ($super && $stats['pending'] > 0)
            <a href="{{ route('admin.approvals.index') }}" class="alert-warning flex items-center justify-between">
                <span class="inline-flex items-center gap-2"><x-icon name="clock" class="h-4 w-4" /> {{ $stats['pending'] }} student {{ \Illuminate\Support\Str::plural('sign-up', $stats['pending']) }} waiting for review</span>
                <span class="font-semibold underline">Review</span>
            </a>
        @endif

        {{-- People and content --}}
        <section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            @if ($super)
                <x-stat-card label="Active departments" :value="$stats['departments']" icon="building" tone="amber" :href="route('admin.departments.index')" />
            @endif
            <x-stat-card label="Students" :value="$stats['students']" icon="cap" tone="sky" :href="route('admin.students.index')" />
            <x-stat-card label="Courses" :value="$stats['courses']" icon="book" tone="teal" :href="route('admin.courses.index')" />
            <x-stat-card label="Faculty" :value="$stats['faculty']" icon="users" tone="violet" :href="$me->role === Role::Faculty ? null : route('admin.staff.index')" />
            @unless ($super)
                <x-stat-card label="Department admins" :value="$stats['dept_admins']" icon="user" tone="amber" />
            @endunless
        </section>

        {{-- Learning at a glance --}}
        <section class="card">
            <div class="card-head">
                <h2 class="section-title">Learning at a glance</h2>
                <span class="text-xs font-medium text-slate-400">{{ $super ? 'All departments' : 'Your courses' }}</span>
            </div>
            <div class="grid divide-y divide-slate-100 sm:grid-cols-2 sm:divide-y-0 xl:grid-cols-4 xl:divide-x">
                @foreach ($learning as [$label, $value, $hint, $bar, $colour])
                    <div class="p-6">
                        <p class="text-sm font-medium text-slate-500">{{ $label }}</p>
                        <p class="mt-1 font-display text-3xl font-bold text-ink">{{ $value }}</p>
                        @if ($bar !== null)
                            <div class="mt-3 h-1.5 overflow-hidden rounded-full bg-slate-100"><div class="h-full rounded-full {{ $colour }} transition-all duration-700" style="width: {{ max(0, min(100, (int) $bar)) }}%"></div></div>
                        @endif
                        <p class="mt-2 text-xs text-slate-400">{{ $hint }}</p>
                    </div>
                @endforeach
            </div>
        </section>

        <section class="grid gap-6 xl:grid-cols-3">
            {{-- Courses --}}
            <div class="card overflow-hidden xl:col-span-2">
                <div class="card-head">
                    <h2 class="section-title">Courses</h2>
                    <a href="{{ route('admin.courses.index') }}" class="link-action">View all</a>
                </div>
                @if ($stats['top_courses']->isEmpty())
                    <x-empty-state icon="book" title="No courses yet" text="Courses you create will show their learners and progress here." />
                @else
                    <ul class="divide-y divide-slate-100">
                        @foreach ($stats['top_courses'] as $course)
                            @php($done = $pct($course->completed_count, $course->learners_count))
                            <li class="flex flex-col gap-3 px-6 py-4 transition hover:bg-slate-50/70 sm:flex-row sm:items-center sm:gap-5">
                                <div class="min-w-0 flex-1">
                                    <p class="truncate font-medium text-ink">{{ $course->title }}</p>
                                    <p class="mt-0.5 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-slate-500">
                                        <span class="badge-primary px-2 py-0.5">{{ $course->department?->code ?? '—' }}</span>
                                        <span>{{ $course->learners_count }} {{ \Illuminate\Support\Str::plural('learner', $course->learners_count) }}</span>
                                        <span>{{ $course->passed_count }} passed</span>
                                    </p>
                                </div>
                                <div class="w-full sm:w-40">
                                    <div class="flex items-center justify-between text-xs"><span class="text-slate-400">Completed</span><span class="font-semibold text-ink">{{ $course->completed_count }} · {{ $done }}%</span></div>
                                    <div class="mt-1.5 h-1.5 overflow-hidden rounded-full bg-slate-100"><div class="h-full rounded-full bg-success" style="width: {{ $done }}%"></div></div>
                                </div>
                                <div class="flex shrink-0 gap-2">
                                    <a href="{{ route('admin.courses.marks', $course) }}" class="btn-secondary btn-sm">Marks</a>
                                    <a href="{{ route('admin.courses.learners', $course) }}" class="btn-soft btn-sm">Learners</a>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>

            <div class="space-y-6">
                @if ($stats['flagged_lessons']->isNotEmpty())
                    <div class="card border-amber-200 bg-amber-50/60">
                        <div class="card-head border-amber-100"><h2 class="section-title text-amber-800">Videos need attention</h2></div>
                        <ul class="space-y-2 p-5 text-sm">
                            @foreach ($stats['flagged_lessons'] as $lesson)
                                <li><a href="{{ route('admin.lessons.edit', $lesson) }}" class="font-medium text-amber-900 underline">{{ $lesson->title }}</a> <span class="text-amber-700">· {{ $lesson->course->title }}</span></li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                {{-- Quick actions --}}
                <div class="card">
                    <div class="card-head"><h2 class="section-title">Quick actions</h2></div>
                    <div class="space-y-1 p-3">
                        @foreach ($actions as [$icon, $chip, $title, $text, $href])
                            <a href="{{ $href }}" class="group flex items-center gap-3 rounded-xl p-3 transition duration-200 hover:bg-slate-50">
                                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg {{ $chip }}"><x-icon :name="$icon" class="h-5 w-5" /></span>
                                <span class="min-w-0 flex-1">
                                    <span class="block text-sm font-semibold text-ink group-hover:text-primary">{{ $title }}</span>
                                    <span class="block truncate text-xs text-slate-500">{{ $text }}</span>
                                </span>
                                <x-icon name="arrow-left" class="h-4 w-4 rotate-180 text-slate-300 transition group-hover:translate-x-0.5 group-hover:text-primary" />
                            </a>
                        @endforeach
                    </div>
                </div>
            </div>
        </section>
    </div>
</x-app-layout>
