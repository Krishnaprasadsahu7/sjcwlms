@props(['course', 'enrollment', 'availability', 'done' => 0, 'total' => 0, 'certificateLesson' => null])
@php
    // The caller has already run finalizeExpired, so $availability is the quiz's real state.
    $bank = $course->questions()->count();
    $per = $course->questions_per_attempt;
    $n = $per ? min($per, $bank) : $bank;
    $pass = $course->passPercent();
    $max = $course->max_attempts;
    $used = $availability->attemptsUsed;
    $open = $availability->openAttempt;

    $state = match (true) {
        $open !== null => 'open',
        $availability->canStart => 'ready',
        // The course's dates close the quiz, but a pass stands and keeps its certificate link.
        in_array($availability->reason, ['not_started', 'ended'], true) && $enrollment->passed_at !== null => 'passed',
        default => $availability->reason,
    };

    $attempts = $enrollment->attempts()->orderBy('id')->get()->values();
    $numbers = $attempts->mapWithKeys(fn ($a, $i) => [$a->id => $i + 1]);
    $previous = $attempts->filter(fn ($a) => $a->submitted_at !== null)->reverse();

    if ($state === 'open') {
        $answered = $open->answers()->get()->filter(function ($a) {
            return ! empty($a->selected_option_ids)
                || collect($a->text_answers ?? [])->contains(fn ($t) => is_string($t) && trim($t) !== '');
        })->count();
        $openCount = count($open->questions_snapshot);
        if ($open->expires_at) {
            $secondsLeft = max(0, $open->expires_at->getTimestamp() - now()->getTimestamp());
            $timeLeft = $secondsLeft < 60 ? 'Less than a minute left' : (int) ceil($secondsLeft / 60).' min left';
        } else {
            $timeLeft = 'No time limit';
        }
    }
    if ($state === 'passed') {
        $record = $enrollment->firstPassingAttempt();
        $certificate = \App\Models\Certificate::active()->where('user_id', $enrollment->user_id)->where('course_id', $enrollment->course_id)->latest('id')->first();
        // Pending only while one may still be issued: a revoked certificate stays revoked until a reset.
        $awaitingCertificate = $certificate === null && \App\Models\Enrollment::whereKey($enrollment->id)->awaitingCertificate()->exists();
    }

    $slate = 'bg-slate-100 text-slate-400';
    $states = [
        // The dates notice at the top of the course page gives the date.
        'not_started' => [$slate, 'clock', 'Quiz locked', 'The quiz opens with the lessons.'],
        'ended' => [$slate, 'clock', 'Quiz closed', 'The course has ended.'],
        'lessons_incomplete' => [$slate, 'clock', 'Quiz locked', "Finish all lessons to unlock the quiz. ({$done}/{$total} done)"],
        'lesson_quiz_required' => [$slate, 'lock', 'Quiz locked', (string) $availability->message()],
        'no_questions' => [$slate, 'clipboard', 'Quiz coming soon', "Your department hasn't added questions yet."],
        'ready' => ['tile-sky', 'sparkles', 'Ready when you are', "You need {$pass}% to pass."],
        'open' => ['tile-amber', 'clock', 'Quiz in progress', isset($answered) ? "{$answered}/{$openCount} answered · {$timeLeft}" : ''],
        'cooldown' => ['tile-amber', 'clock', 'Try again soon', 'You can try again on '.$availability->nextAllowedAt?->format('j M, H:i').'.'],
        'max_attempts' => ['tile-rose', 'x', 'No attempts left', "You've used all {$max} attempts. Contact your department."],
        'passed' => ['tile-teal', 'award', 'Passed!', isset($record) && $record ? 'Score of record' : 'Completed without the final quiz'],
    ];
    [$tile, $icon, $title, $text] = $states[$state] ?? [$slate, 'clock', 'Quiz locked', "This quiz isn't available right now."];
@endphp
<div {{ $attributes->merge(['class' => 'card']) }}>
    <div class="card-head">
        <div class="flex items-center gap-3">
            <span class="tile-violet h-10 w-10"><x-icon name="award" class="h-5 w-5" /></span>
            <h2 class="section-title">Course quiz</h2>
        </div>
    </div>

    <div class="card-body space-y-5">
        <ul class="flex flex-wrap gap-2" aria-label="Quiz details">
            <li class="badge-neutral"><x-icon name="clipboard" class="h-4 w-4" />{{ $per && $per < $bank ? "$n of $bank questions" : $n.' '.Str::plural('question', $n) }}</li>
            <li class="badge-neutral"><x-icon name="clock" class="h-4 w-4" />{{ $course->time_limit_minutes ? $course->time_limit_minutes.' min' : 'No time limit' }}</li>
            <li class="badge-neutral"><x-icon name="check-circle" class="h-4 w-4" />Pass mark {{ $pass }}%</li>
            <li class="badge-neutral"><x-icon name="sliders" class="h-4 w-4" />{{ $max ? "Attempts $used of $max" : 'Unlimited attempts' }}</li>
        </ul>

        <div class="rounded-xl border border-slate-100 bg-slate-50/60 p-4">
            <div class="flex items-start gap-4">
                <span class="{{ $tile }} tile h-12 w-12 rounded-xl"><x-icon :name="$icon" class="h-6 w-6" /></span>
                <div class="min-w-0">
                    <p class="font-display text-base font-semibold text-ink">{{ $title }}</p>
                    <p class="mt-0.5 text-sm text-slate-500">{{ $text }}</p>
                </div>
            </div>

            {{-- No record: passed while the course needed no final quiz, before the switch was turned back on. --}}
            @if ($state === 'passed')
                @if ($record)
                    <p class="mt-3 font-display text-3xl font-bold text-ink">{{ $record->marks_obtained }}/{{ $record->marks_total }} <span class="text-success">({{ $record->percent }}%)</span></p>
                @endif
                <div class="mt-4 flex flex-wrap items-center gap-2">
                    @if ($record)
                        <a href="{{ route('student.quiz.result', $record) }}" class="btn-secondary btn-sm">View result</a>
                    @endif
                    @if ($certificate)
                        <a href="{{ route('student.certificates.download', $certificate) }}" class="btn-primary btn-sm"><x-icon name="download" class="h-4 w-4" /> Download certificate</a>
                    @endif
                </div>
                @if ($certificate === null && $certificateLesson)
                    <p class="mt-3 flex items-center gap-2 text-sm text-slate-500"><x-icon name="lock" class="h-4 w-4 shrink-0 text-secondary" /> <span>Pass the quiz in <a href="{{ route('student.lessons.show', $certificateLesson) }}" class="link-action">“{{ $certificateLesson->title }}”</a> to get your certificate.</span></p>
                @endif
                @if ($awaitingCertificate)
                    <p class="mt-3 flex items-center gap-2 text-sm text-slate-500"><x-icon name="clock" class="h-4 w-4 text-secondary" /> Certificate pending. It will appear in <a href="{{ route('student.certificates.index') }}" class="link-action">My certificates</a> automatically.</p>
                @endif
            @elseif ($state === 'ready')
                <form method="POST" action="{{ route('student.quiz.start', $course) }}" class="mt-4">
                    @csrf
                    <button type="submit" class="btn-orange w-full sm:w-auto">Start quiz</button>
                </form>
            @elseif ($state === 'open')
                <form method="POST" action="{{ route('student.quiz.start', $course) }}" class="mt-4">
                    @csrf
                    <button type="submit" class="btn-primary w-full sm:w-auto">Resume quiz</button>
                </form>
            @endif
        </div>
    </div>

    @if ($previous->isNotEmpty())
        <div class="border-t border-slate-100 px-6 pb-2 pt-4">
            <h3 class="text-xs font-semibold uppercase tracking-wide text-slate-400">Previous attempts</h3>
            <ul class="divide-y divide-slate-100">
                @foreach ($previous as $a)
                    <li class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1.5 py-3">
                        <span class="text-sm text-slate-600">
                            <span class="font-semibold text-ink">Attempt {{ $numbers[$a->id] }}</span>
                            · {{ $a->submitted_at->format('j M') }} · {{ $a->marks_obtained }}/{{ $a->marks_total }} ({{ $a->percent }}%)
                        </span>
                        <span class="flex items-center gap-3">
                            @if ($a->passed)
                                <span class="badge-success"><x-icon name="check-circle" class="h-3.5 w-3.5" /> Passed</span>
                            @else
                                <span class="badge-warning"><x-icon name="x" class="h-3.5 w-3.5" /> Not passed</span>
                            @endif
                            <a href="{{ route('student.quiz.result', $a) }}" class="link-action rounded focus:outline-none focus-visible:ring-4 focus-visible:ring-primary/20">View<span class="sr-only"> attempt {{ $numbers[$a->id] }}</span></a>
                        </span>
                    </li>
                @endforeach
            </ul>
        </div>
    @endif
</div>
