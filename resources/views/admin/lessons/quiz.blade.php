@php
    $count = $questions->count();
    $perAttempt = $lesson->quiz_questions_per_attempt;
    $perAttemptValue = $perAttempt && $perAttempt < $count ? "$perAttempt of $count" : 'All';
    $studentsGet = $perAttempt && $perAttempt < $count ? "Students get $perAttempt of $count questions" : null;
    $passPercent = $lesson->quiz_pass_percent ?? $course->passPercent();
@endphp
<x-app-layout>
    <x-slot name="header"><x-breadcrumb :items="['Manage', 'Courses', $course->title, $lesson->title, 'Quiz']" /></x-slot>

    <div class="space-y-6">
        <x-page-header :title="'Quiz · '.$lesson->title" :subtitle="$course->title">
            <x-slot name="actions">
                <a href="{{ route('admin.courses.edit', $course) }}#lessons" class="btn-secondary"><x-icon name="arrow-left" class="h-4 w-4" /> Course</a>
                <a href="{{ route('admin.lessons.quiz.results', $lesson) }}" class="btn-secondary"><x-icon name="chart" class="h-4 w-4" /> Results</a>
                <a href="{{ route('admin.lessons.questions.create', $lesson) }}" class="btn-primary"><x-icon name="plus" class="h-4 w-4" /> Add question</a>
            </x-slot>
        </x-page-header>

        <x-flash class="!mb-0" />

        <section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <x-stat-card label="Questions" :value="$count" icon="clipboard" tone="sky" :hint="$count ? null : 'The lesson has no quiz yet'" />
            <x-stat-card label="Total marks" :value="$questions->sum('marks')" icon="award" tone="violet" :hint="$studentsGet ? 'Across the whole question bank' : null" />
            <x-stat-card label="Pass mark" :value="$passPercent.'%'" icon="check-circle" tone="teal" :hint="$lesson->quiz_pass_percent === null ? 'Course pass mark' : null" />
            <x-stat-card label="Per attempt" :value="$perAttemptValue" icon="sliders" tone="amber" :hint="$studentsGet ?? ($perAttempt ? 'Set to '.$perAttempt.', the bank has '.$count : 'Every question, every attempt')" />
        </section>

        <div class="grid items-start gap-6 xl:grid-cols-[22rem_minmax(0,1fr)]">
            <div class="space-y-6">
                <div class="card">
                    <div class="card-head"><h2 class="font-display text-base font-semibold text-ink">Quiz rules</h2></div>
                    <div class="space-y-2 p-6">
                        <p class="text-sm text-slate-600">Students must pass this quiz to open the next lesson.</p>
                        @if ($count === 0)
                            <p class="form-hint">This takes effect once the quiz has a question.</p>
                        @endif
                    </div>
                </div>

                @include('admin.quiz._settings', [
                    'action' => route('admin.lessons.quiz.update', $lesson),
                    'values' => collect(['pass_percent', 'questions_per_attempt', 'shuffle', 'time_limit_minutes', 'max_attempts', 'cooldown_hours', 'show_answers'])
                        ->mapWithKeys(fn ($key) => [$key => $lesson->{'quiz_'.$key}])->all(),
                    'passPlaceholder' => 'Course pass mark: '.$course->passPercent().'%',
                ])
            </div>

            <div class="min-w-0 space-y-6">
                @include('admin.quiz._import', ['action' => route('admin.lessons.questions.import', $lesson)])
                @include('admin.quiz._questions', [
                    'createUrl' => route('admin.lessons.questions.create', $lesson),
                    'reorderUrl' => route('admin.lessons.questions.reorder', $lesson),
                ])
            </div>
        </div>
    </div>
</x-app-layout>
