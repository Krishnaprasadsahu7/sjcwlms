@php
    // $review comes from QuizAttemptController::reviewQuestion: its answer fields are empty
    // unless the course's show_answers setting allows them for this student.
    $typeBadge = ['mcq' => 'badge-primary', 'fill_blank' => 'badge-orange', 'true_false' => 'badge-purple'];
    $typeLabel = ['mcq' => 'Multiple choice', 'fill_blank' => 'Fill in the blank', 'true_false' => 'True / False'];
    $circled = fn (int $i) => $i < 20 ? mb_chr(0x2460 + $i) : '('.($i + 1).')';
    $passed = (bool) $attempt->passed;
    $percent = (int) $attempt->percent;
    $radius = 52;
    $circumference = 2 * M_PI * $radius;
    $offset = $circumference * (1 - max(0, min(100, $percent)) / 100);
    $minutes = $attempt->expires_at
        ? max(1, (int) ceil(($attempt->submitted_at->getTimestamp() - $attempt->started_at->getTimestamp()) / 60))
        : null;
    $retry = $availability->canStart;
    $reasonLine = $availability->reason === 'passed' ? null : $availability->message();
@endphp
<x-app-layout>
    <x-slot name="header"><x-breadcrumb :items="['Courses', $course->title, 'Quiz', 'Result']" /></x-slot>

    <div class="space-y-6">
        {{-- Hero --}}
        <section class="card" aria-labelledby="result-title">
            <div class="flex flex-col items-center gap-6 p-6 text-center sm:flex-row sm:items-center sm:text-left">
                <div class="relative h-[120px] w-[120px] shrink-0">
                    <svg viewBox="0 0 120 120" class="h-full w-full -rotate-90" aria-hidden="true">
                        <circle cx="60" cy="60" r="{{ $radius }}" fill="none" stroke-width="10" class="stroke-slate-100" />
                        <circle cx="60" cy="60" r="{{ $radius }}" fill="none" stroke-width="10" stroke-linecap="round"
                                class="{{ $passed ? 'stroke-success' : 'stroke-warning' }}"
                                stroke-dasharray="{{ round($circumference, 2) }}" stroke-dashoffset="{{ round($offset, 2) }}" />
                    </svg>
                    <span class="absolute inset-0 flex items-center justify-center font-display text-3xl font-bold text-ink">{{ $percent }}%</span>
                </div>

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
                    <a href="{{ route('student.courses.show', $course) }}" class="btn-secondary"><x-icon name="arrow-left" class="h-4 w-4" /> Back to course</a>
                    @if ($retry)
                        <form method="POST" action="{{ route('student.quiz.start', $course) }}">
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
                <article class="card border-l-4 {{ $q['correct'] ? 'border-l-success' : 'border-l-danger' }}" aria-labelledby="r-{{ $q['number'] }}">
                    <div class="flex flex-wrap items-center gap-x-3 gap-y-2 border-b border-slate-100 px-5 py-4 sm:px-6">
                        <h3 id="r-{{ $q['number'] }}" class="font-display text-base font-semibold text-ink">
                            Question {{ $q['number'] }}
                            <span class="text-slate-300">·</span>
                            @if ($q['correct'])
                                <span class="text-success">✓ Correct</span>
                            @else
                                <span class="text-danger">✗ Incorrect</span>
                            @endif
                            <span class="text-slate-300">·</span>
                            <span class="font-sans text-sm font-medium text-slate-600">{{ $q['awarded'] }}/{{ $q['marks'] }} {{ Str::plural('mark', $q['marks']) }}</span>
                        </h3>
                        <span class="{{ $typeBadge[$q['type']] }}">{{ $typeLabel[$q['type']] }}</span>
                    </div>

                    <div class="space-y-4 p-5 sm:p-6">
                        @if ($q['type'] === 'fill_blank')
                            <p class="whitespace-pre-line text-base leading-relaxed text-ink">@foreach ($q['segments'] as $i => $segment){{ $segment }}@if (! $loop->last)<span class="mx-0.5 inline-flex min-w-[2.5rem] items-center justify-center border-b-2 border-secondary px-1 text-xs font-semibold text-secondary" aria-label="Blank {{ $i + 1 }}">{{ $circled($i) }}</span>@endif{{-- --}}@endforeach</p>
                        @else
                            <p class="whitespace-pre-line text-base leading-relaxed text-ink">{{ $q['text'] }}</p>
                        @endif

                        @if ($showAnswers)
                            @if ($q['type'] === 'fill_blank')
                                <dl class="space-y-2">
                                    @foreach ($q['blanks'] as $i => $b)
                                        <div class="rounded-xl bg-slate-50 px-4 py-3 text-sm">
                                            <dt class="text-slate-600">
                                                @if (count($q['blanks']) > 1)<span class="font-semibold text-secondary">{{ $circled($i) }}</span>@endif
                                                Your answer:
                                                @if ($b['given'] !== '')<em class="font-semibold text-ink">{{ $b['given'] }}</em>@else<span class="italic text-slate-400">No answer</span>@endif
                                            </dt>
                                            <dd class="mt-1 text-slate-600">Accepted: <span class="font-semibold text-success">{{ implode(', ', $b['accepted']) }}</span></dd>
                                        </div>
                                    @endforeach
                                </dl>
                            @else
                                <ul class="grid gap-3 {{ $q['type'] === 'true_false' ? 'sm:grid-cols-2' : '' }}">
                                    @foreach ($q['options'] as $o)
                                        @php
                                            $wrong = $o['chosen'] && ! $o['isRight'];
                                            $box = $o['isRight'] ? 'border-success bg-success/10' : ($wrong ? 'border-danger bg-danger/10' : 'border-slate-200');
                                            $letter = $o['isRight'] ? 'bg-success text-white' : ($wrong ? 'bg-danger text-white' : 'bg-slate-100 text-slate-600');
                                        @endphp
                                        <li class="flex items-center gap-3 rounded-xl border-2 p-4 {{ $box }}">
                                            <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg text-sm font-semibold {{ $letter }}" aria-hidden="true">{{ chr(65 + $loop->index) }}</span>
                                            <span class="min-w-0 flex-1 break-words text-sm font-medium text-ink">{{ $o['text'] }}</span>
                                            <span class="flex shrink-0 flex-wrap items-center justify-end gap-2">
                                                @if ($o['chosen'])<span class="badge-neutral">Your answer</span>@endif
                                                @if ($o['isRight'])
                                                    <span class="font-semibold text-success"><span aria-hidden="true">✓</span><span class="sr-only">Correct answer</span></span>
                                                @elseif ($wrong)
                                                    <span class="font-semibold text-danger"><span aria-hidden="true">✗</span><span class="sr-only">Incorrect</span></span>
                                                @endif
                                            </span>
                                        </li>
                                    @endforeach
                                </ul>
                            @endif

                            @if ($q['explanation'])
                                <div class="flex items-start gap-3 rounded-xl bg-primary/5 p-4">
                                    <x-icon name="sparkles" class="mt-0.5 h-5 w-5 text-primary" />
                                    <div class="min-w-0">
                                        <p class="text-sm font-semibold text-primary">Explanation</p>
                                        <p class="mt-0.5 whitespace-pre-line text-sm text-slate-700">{{ $q['explanation'] }}</p>
                                    </div>
                                </div>
                            @endif
                        @endif
                    </div>
                </article>
            @endforeach
        </section>
    </div>
</x-app-layout>
