@php
    $first = \Illuminate\Support\Str::of(auth()->user()->name)->explode(' ')->first();
    $enrollments = auth()->user()->enrollments()
        ->whereHas('course', fn ($q) => $q->where('status', '!=', \App\Enums\CourseStatus::Draft->value))
        ->with(['course' => fn ($q) => $q->with('department')->withCount('lessons')])
        ->withCount(['progress as completed_count' => fn ($q) => $q->whereNotNull('completed_at')])
        ->latest('enrolled_at')->get();
    $inProgress = $enrollments->whereNull('completed_lessons_at')->count();
    $quizzesPassed = $enrollments->whereNotNull('passed_at')->count();
    $completed = $enrollments->whereNotNull('completed_lessons_at')->count();
    $certificatesEarned = \App\Models\Certificate::active()->where('user_id', auth()->id())->count();
@endphp
<x-app-layout>
    <x-slot name="header"><x-breadcrumb :items="['Dashboard']" /></x-slot>

    <div class="space-y-6">
        <section class="relative overflow-hidden rounded-2xl border border-slate-100 bg-gradient-to-br from-white via-white to-primary/[0.06] p-6 shadow-card sm:p-7">
            <span class="pointer-events-none absolute -right-16 -top-20 h-56 w-56 rounded-full bg-primary/[0.05]"></span>
            <div class="relative flex flex-col gap-5 sm:flex-row sm:items-center sm:justify-between">
                <div class="min-w-0">
                    <p class="text-sm font-medium text-slate-400">{{ now(config('lms.schedule_timezone', 'Asia/Kolkata'))->format('l, j F Y') }}</p>
                    <h1 class="mt-1 font-display text-2xl font-bold text-ink sm:text-3xl">Welcome back, {{ $first }}</h1>
                    <p class="mt-1.5 text-sm text-slate-500">Pick up where you left off, or start a new course.</p>
                </div>
                <a href="{{ route('student.catalogue') }}" class="btn-primary self-start sm:self-auto"><x-icon name="book" class="h-4 w-4" /> Browse courses</a>
            </div>
        </section>

        <section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <x-stat-card label="Courses in progress" :value="$inProgress" icon="book" tone="amber" />
            <x-stat-card label="Courses completed" :value="$completed" icon="check-circle" tone="violet" />
            <x-stat-card label="Quizzes passed" :value="$quizzesPassed" icon="clipboard" tone="sky" />
            <x-stat-card label="Certificates earned" :value="$certificatesEarned" icon="award" tone="teal" :href="route('student.certificates.index')" />
        </section>

        <section class="card">
            <div class="card-head"><h2 class="section-title">My courses</h2></div>
            @if ($enrollments->isEmpty())
                <x-empty-state icon="book" title="No courses yet" text="Browse your department's certificate courses and enrol to start watching.">
                    <a href="{{ route('student.catalogue') }}" class="btn-primary btn-sm">Browse courses</a>
                </x-empty-state>
            @else
                <div class="grid gap-4 p-6 sm:grid-cols-2 xl:grid-cols-3">
                    @foreach ($enrollments as $enrollment)
                        <x-course-card :course="$enrollment->course" :enrollment="$enrollment" />
                    @endforeach
                </div>
            @endif
        </section>
    </div>
</x-app-layout>
