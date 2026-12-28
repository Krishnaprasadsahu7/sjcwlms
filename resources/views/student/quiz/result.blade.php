@php
    // $review comes from App\Support\QuizReview::question(): its answer fields are empty
    // unless the course's show_answers setting allows them for this student.
    $passed = (bool) $attempt->passed;
    $percent = (int) $attempt->percent;
    $minutes = $attempt->expires_at
        ? max(1, (int) ceil(($attempt->submitted_at->getTimestamp() - $attempt->started_at->getTimestamp()) / 60))
        : null;
    $retry = $availability->canStart;
    $reasonLine = $availability->reason === 'passed' ? null : $availability->message();
    // A lesson attempt returns to its lesson and retries that lesson's quiz.
    $startUrl = $lesson ? route('student.lessons.quiz.start', $lesson) : route('student.quiz.start', $course);
@endphp
<x-app-layout>
    <x-slot name="header"><x-breadcrumb :items="$lesson ? ['Courses', $course->title, $lesson->title, 'Quiz', 'Result'] : ['Courses', $course->title, 'Quiz', 'Result']" /></x-slot>

    <div class="space-y-6">
        {{-- Hero --}}
        <section class="card" aria-labelledby="result-title">
            <div class="flex flex-col items-center gap-6 p-6 text-center sm:flex-row sm:items-center sm:text-left">
                <x-score-ring :percent="$percent" :passed="$passed" />

                <div class="min-w-0 flex-1">
                    @if ($passed)
                        <span class="badge-success"><x-icon name="check-circle" class="h-4 w-4" /> Passed</span>
                        <h1 id="result-title" class="mt-2 font-display text-2xl font-bold text-ink">Passed 🎉</h1>
                        <p class="mt-1 text-sm text-slate-600">You scored <span class="font-semibold text-ink">{{ $attempt->marks_obtained }}/{{ $attempt->marks_total }}</span> · Pass mark {{ $attempt->pass_percent }}%</p>
                    @else
                        <span class="badge-warning"><x-icon name="x" class="h-4 w-4" /> Not passed</span>
                        <h1 id="result-title" class="mt-2 font-display text-2xl font-bold text-ink">Not passed yet</h1>
                        <p class="mt-1 text-sm text-slate-600">You scored <span class="font-semibold text-ink">{{ $attempt->marks_obtained }}/{{ $attempt->marks_total }}</span> · You needed {{ $attempt->pass_percent }}%</p>
                    @endif

                    <ul class="mt-3 flex flex-wrap justify-center gap-2 sm:justify-start" aria-label="Attempt details">
                        <li class="badge-neutral"><x-icon name="clipboard" class="h-4 w-4" />Attempt {{ $number }}</li>
                        <li class="badge-neutral"><x-icon name="check-circle" class="h-4 w-4" />Submitted {{ $attempt->submitted_at->format('j M, H:i') }}</li>
                        @if ($minutes)
                            <li class="badge-neutral"><x-icon name="clock" class="h-4 w-4" />Time taken {{ $minutes }} min</li>
                        @endif
                    </ul>
                </div>
            </div>

            <div class="flex flex-col gap-3 rounded-b-2xl border-t border-slate-100 bg-slate-50 px-6 py-4 sm:flex-row sm:items-center sm:justify-between">
                <p class="text-sm text-slate-500">{{ $retry ? '' : $reasonLine }}</p>
                <div class="flex flex-col-reverse gap-2 sm:flex-row">
                    @if ($lesson)
                        <a href="{{ route('student.lessons.show', $lesson) }}" class="btn-secondary"><x-icon name="arrow-left" class="h-4 w-4" /> Back to lesson</a>
                    @else
                        <a href="{{ route('student.courses.show', $course) }}" class="btn-secondary"><x-icon name="arrow-left" class="h-4 w-4" /> Back to course</a>
                    @endif
                    @if ($retry)
                        <form method="POST" action="{{ $startUrl }}">
                            @csrf
                            <button type="submit" class="btn-orange w-full">{{ $availability->openAttempt ? 'Resume quiz' : 'Try again' }}</button>
                        </form>
                    @endif
                </div>
            </div>
        </section>

        {{-- Answer review --}}
        <section class="space-y-4" aria-labelledby="review-title">
            <h2 id="review-title" class="section-title">{{ $showAnswers ? 'Answer review' : 'Your questions' }}</h2>

            @unless ($showAnswers)
                <div class="card flex items-start gap-4 p-5">
                    <span class="tile-sky h-10 w-10"><x-icon name="sparkles" class="h-5 w-5" /></span>
                    <div class="min-w-0">
                        <p class="font-semibold text-ink">{{ $hiddenReason }}</p>
                        <p class="mt-0.5 text-sm text-slate-500">Each question shows whether you got it right, so you know what to revise.</p>
                    </div>
                </div>
            @endunless

            @foreach ($review as $q)
                <x-quiz-review-card :q="$q" :show-answers="$showAnswers" answer-label="Your answer" />
            @endforeach
        </section>
    </div>
</x-app-layout>
