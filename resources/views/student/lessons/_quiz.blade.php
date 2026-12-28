{{-- The lesson's quiz, under the lesson content. Needs $lesson and $lessonQuiz (definition, availability,
     bank, attempts) from LessonPlayerController::show. Only counts and scores are shown: never answers. --}}
@php
    $quiz = $lessonQuiz['definition'];
    $availability = $lessonQuiz['availability'];
    $bank = $lessonQuiz['bank'];
    $per = $quiz->questionsPerAttempt();
    $n = $per ? min($per, $bank) : $bank;
    $max = $quiz->maxAttempts();
    $minutes = $quiz->timeLimitMinutes();
    $used = $availability->attemptsUsed;
    $open = $availability->openAttempt;
    $last = $lessonQuiz['attempts']->sortBy([['submitted_at', 'asc'], ['id', 'asc']])->last();
    $state = match (true) {
        $open !== null => 'open',
        $availability->canStart => 'ready',
        default => $availability->reason,
    };
    [$tile, $icon, $title] = match ($state) {
        'open' => ['tile-amber', 'clock', 'Quiz in progress'],
        'ready' => ['tile-sky', 'sparkles', $used > 0 ? 'Try again' : 'Ready when you are'],
        'passed' => ['tile-teal', 'award', 'Passed'],
        'max_attempts' => ['tile-rose', 'x', 'No attempts left'],
        'cooldown' => ['tile-amber', 'clock', 'Try again soon'],
        'lesson_incomplete' => ['bg-slate-100 text-slate-400', 'lock', 'Quiz locked'],
        default => ['bg-slate-100 text-slate-400', 'clock', 'Quiz not available'],
    };
    $text = match ($state) {
        'open' => 'Pick up where you left off.',
        'ready' => 'You need '.$quiz->passPercent().'% to pass.',
        default => $availability->message(),
    };
@endphp
<section class="card" aria-labelledby="lesson-quiz-title">
    <div class="card-head">
        <div class="flex items-center gap-3">
            <span class="tile-violet h-10 w-10"><x-icon name="clipboard" class="h-5 w-5" /></span>
            <h2 id="lesson-quiz-title" class="section-title">Lesson quiz</h2>
        </div>
    </div>

    <div class="card-body space-y-4">
        <ul class="flex flex-wrap gap-2" aria-label="Quiz details">
            <li class="badge-neutral"><x-icon name="clipboard" class="h-4 w-4" />{{ $per && $per < $bank ? "$n of $bank questions" : $n.' '.Str::plural('question', $n) }}</li>
            <li class="badge-neutral"><x-icon name="clock" class="h-4 w-4" />{{ $minutes ? $minutes.' min' : 'No time limit' }}</li>
            <li class="badge-neutral"><x-icon name="check-circle" class="h-4 w-4" />Pass mark {{ $quiz->passPercent() }}%</li>
            <li class="badge-neutral"><x-icon name="sliders" class="h-4 w-4" />{{ $max ? "Attempts $used of $max" : 'Unlimited attempts' }}</li>
            @if ($lesson->quiz_gates_next)
                <li class="badge-primary"><x-icon name="lock" class="h-4 w-4" />Must pass to move on</li>
            @endif
            @if ($lesson->quiz_required_for_certificate)
                <li class="badge-primary"><x-icon name="award" class="h-4 w-4" />Needed for the certificate</li>
            @endif
        </ul>

        <div class="rounded-xl border border-slate-100 bg-slate-50/60 p-4">
            <div class="flex items-start gap-4">
                <span class="{{ $tile }} tile h-12 w-12 rounded-xl"><x-icon :name="$icon" class="h-6 w-6" /></span>
                <div class="min-w-0">
                    <p class="font-display text-base font-semibold text-ink">{{ $title }}</p>
                    <p class="mt-0.5 text-sm text-slate-500">{{ $text }}</p>
                </div>
            </div>

            @if ($last)
                <p class="mt-3 flex flex-wrap items-center gap-2 text-sm text-slate-600">
                    <span>Last result: <span class="font-semibold text-ink">{{ $last->marks_obtained }}/{{ $last->marks_total }} ({{ $last->percent }}%)</span></span>
                    @if ($last->passed)
                        <span class="badge-success"><x-icon name="check-circle" class="h-3.5 w-3.5" /> Passed</span>
                    @else
                        <span class="badge-warning"><x-icon name="x" class="h-3.5 w-3.5" /> Not passed</span>
                    @endif
                    <a href="{{ route('student.quiz.result', $last) }}" class="link-action">View result</a>
                </p>
            @endif

            @if ($state === 'ready' || $state === 'open')
                <form method="POST" action="{{ route('student.lessons.quiz.start', $lesson) }}" class="mt-4">
                    @csrf
                    <button type="submit" class="{{ $state === 'open' ? 'btn-primary' : 'btn-orange' }} w-full sm:w-auto">{{ $state === 'open' ? 'Resume quiz' : 'Start quiz' }}</button>
                </form>
            @endif
        </div>
    </div>
</section>
