@php
    $passed = (bool) $attempt->passed;
    $department = $student->department;
    $lesson = $attempt->lesson;
    $resultsUrl = $lesson ? route('admin.lessons.quiz.results', $lesson) : route('admin.courses.quiz.results', $course);
@endphp
<x-app-layout>
    <x-slot name="header"><x-breadcrumb :items="['Manage', 'Courses', $course->title, ...($lesson ? [$lesson->title] : []), 'Quiz', 'Results', 'Attempt '.$number]" /></x-slot>

    <div class="space-y-6">
        <x-page-header :title="'Attempt '.$number.' · '.$student->name" :subtitle="$lesson ? $course->title.' · '.$lesson->title : $course->title">
            <x-slot name="actions">
                <a href="{{ $resultsUrl }}" class="btn-secondary"><x-icon name="arrow-left" class="h-4 w-4" /> Results</a>
            </x-slot>
        </x-page-header>

        <x-flash class="!mb-0" />

        <section class="card" aria-labelledby="attempt-student">
            <div class="flex flex-col gap-6 p-6 sm:flex-row sm:items-center">
                <x-score-ring :percent="$attempt->percent" :passed="$passed" class="mx-auto sm:mx-0" />

                <div class="min-w-0 flex-1 space-y-4">
                    <div class="flex items-center gap-3">
                        <x-avatar :name="$student->name" size="h-12 w-12 text-sm" />
                        <div class="min-w-0">
                            <h2 id="attempt-student" class="truncate font-display text-xl font-bold text-ink">{{ $student->name }}</h2>
                            <p class="truncate text-sm text-slate-500">{{ $student->email }}{{ $student->roll_number ? ' · '.$student->roll_number : '' }}</p>
                        </div>
                    </div>

                    <div>
                        @if ($passed)
                            <span class="badge-success"><x-icon name="check-circle" class="h-4 w-4" /> Passed</span>
                        @else
                            <span class="badge-danger"><x-icon name="x" class="h-4 w-4" /> Failed</span>
                        @endif
                        <p class="mt-2 text-sm text-slate-600">Scored <span class="font-semibold text-ink">{{ $attempt->marks_obtained }}/{{ $attempt->marks_total }}</span> · Pass mark {{ $attempt->pass_percent }}%</p>
                    </div>

                    <ul class="flex flex-wrap gap-2" aria-label="Attempt details">
                        @if ($department)
                            <li class="{{ $department->id === $course->department_id ? 'badge-primary' : 'badge-orange' }}" title="Home department"><x-icon name="building" class="h-4 w-4" />{{ $department->code }} · {{ $department->name }}</li>
                        @else
                            <li class="badge-neutral"><x-icon name="building" class="h-4 w-4" />No department</li>
                        @endif
                        <li class="badge-neutral"><x-icon name="clipboard" class="h-4 w-4" />Attempt {{ $number }}</li>
                        <li class="badge-neutral"><x-icon name="clock" class="h-4 w-4" />Submitted {{ $attempt->submitted_at->format('j M Y, H:i') }}</li>
                    </ul>
                </div>
            </div>
        </section>

        <section class="space-y-4" aria-labelledby="review-title">
            <h2 id="review-title" class="section-title">Answer review</h2>
            @foreach ($review as $q)
                <x-quiz-review-card :q="$q" :show-answers="true" answer-label="Student's answer"
                                    :accept-url="$acceptable->has($q['id']) ? route('admin.questions.accept-answer', $q['id']) : null"
                                    :return-to="$attempt->id" />
            @endforeach
        </section>
    </div>
</x-app-layout>
