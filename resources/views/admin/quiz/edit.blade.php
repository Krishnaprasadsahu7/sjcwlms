@php
    use App\Enums\CourseStatus;

    $count = $questions->count();
    $perAttempt = $course->questions_per_attempt;
    $perAttemptValue = $perAttempt && $perAttempt < $count ? "$perAttempt of $count" : 'All';
    $studentsGet = $perAttempt && $perAttempt < $count ? "Students get $perAttempt of $count questions" : null;
@endphp
<x-app-layout>
    <x-slot name="header"><x-breadcrumb :items="['Manage', 'Courses', $course->title, 'Quiz']" /></x-slot>

    <div class="space-y-6">
        <x-page-header :title="'Quiz · '.$course->title" :subtitle="$course->department->name">
            <x-slot name="actions">
                <a href="{{ route('admin.courses.edit', $course) }}" class="btn-secondary"><x-icon name="arrow-left" class="h-4 w-4" /> Course</a>
                @if (Route::has('admin.courses.quiz.results'))
                    <a href="{{ route('admin.courses.quiz.results', $course) }}" class="btn-secondary"><x-icon name="chart" class="h-4 w-4" /> Results</a>
                @endif
                <a href="{{ route('admin.courses.questions.create', $course) }}" class="btn-primary"><x-icon name="plus" class="h-4 w-4" /> Add question</a>
            </x-slot>
        </x-page-header>

        <x-flash class="!mb-0" />

        @if ($course->status === CourseStatus::Published && $count === 0)
            <div class="alert-warning" role="alert">
                <x-icon name="clock" class="h-5 w-5 shrink-0" />
                <span>Students can't finish this course until the quiz has questions.</span>
            </div>
        @endif

        <section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <x-stat-card label="Questions" :value="$count" icon="clipboard" tone="sky" />
            <x-stat-card label="Total marks" :value="$questions->sum('marks')" icon="award" tone="violet" :hint="$studentsGet ? 'Across the whole question bank' : null" />
            <x-stat-card label="Pass mark" :value="$course->passPercent().'%'" icon="check-circle" tone="teal" :hint="$course->pass_percent === null ? 'Department default' : null" />
            <x-stat-card label="Per attempt" :value="$perAttemptValue" icon="sliders" tone="amber" :hint="$studentsGet ?? ($perAttempt ? 'Set to '.$perAttempt.', the bank has '.$count : 'Every question, every attempt')" />
        </section>

        <div class="grid items-start gap-6 xl:grid-cols-[22rem_minmax(0,1fr)]">
            @include('admin.quiz._settings', [
                'action' => route('admin.courses.quiz.update', $course),
                'values' => $course->only(['pass_percent', 'questions_per_attempt', 'shuffle', 'time_limit_minutes', 'max_attempts', 'cooldown_hours', 'show_answers']),
                'passPlaceholder' => 'Department default: '.$course->department->default_pass_percent.'%',
                'formClass' => 'xl:sticky xl:top-24',
            ])

            <div class="min-w-0 space-y-6">
                @include('admin.quiz._import', ['action' => route('admin.courses.questions.import', $course)])

                @include('admin.quiz._questions', [
                    'createUrl' => route('admin.courses.questions.create', $course),
                    'reorderUrl' => route('admin.courses.questions.reorder', $course),
                ])
            </div>
        </div>
    </div>
</x-app-layout>
