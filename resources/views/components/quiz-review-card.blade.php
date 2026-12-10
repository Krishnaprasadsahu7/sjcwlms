{{--
    One answer-review card, shared by the student result page and the staff attempt detail.
    $q comes from App\Support\QuizReview::question(). $acceptUrl (staff only) adds an inline
    "Accept this answer" action to each wrong, non-empty fill-in answer. Answers stay hidden
    unless the caller passes :show-answers="true". $answerLabel names whose answer is shown.
--}}
@props(['q', 'showAnswers' => false, 'answerLabel' => 'Your answer', 'acceptUrl' => null, 'returnTo' => null])
@php
    $typeBadge = ['mcq' => 'badge-primary', 'fill_blank' => 'badge-orange', 'true_false' => 'badge-purple'];
    $typeLabel = ['mcq' => 'Multiple choice', 'fill_blank' => 'Fill in the blank', 'true_false' => 'True / False'];
    $circled = fn (int $i) => $i < 20 ? mb_chr(0x2460 + $i) : '('.($i + 1).')';
@endphp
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
        @if ($acceptUrl && ($q['regraded'] ?? false))
            <span class="badge-neutral"><x-icon name="sparkles" class="h-3.5 w-3.5" /> Re-marked</span>
        @endif
    </div>

    <div class="space-y-4 p-5 sm:p-6">
        @if ($q['type'] === 'fill_blank')
            <p class="whitespace-pre-line text-base leading-relaxed text-ink">@foreach ($q['segments'] as $i => $segment){{ $segment }}@if (! $loop->last)<span class="mx-0.5 inline-flex min-w-[2.5rem] items-center justify-center border-b-2 border-secondary px-1 text-xs font-semibold text-secondary" aria-label="Blank {{ $i + 1 }}">{{ $circled($i) }}</span>@endif{{-- --}}@endforeach</p>
        @else
            <p class="whitespace-pre-line break-words text-base leading-relaxed text-ink">{{ $q['text'] }}</p>
        @endif

        @if ($showAnswers)
            @if ($q['type'] === 'fill_blank')
                <dl class="space-y-2">
                    @foreach ($q['blanks'] as $i => $b)
                        <div class="rounded-xl bg-slate-50 px-4 py-3 text-sm">
                            <dt class="text-slate-600">
                                @if (count($q['blanks']) > 1)<span class="font-semibold text-secondary">{{ $circled($i) }}</span>@endif
                                {{ $answerLabel }}:
                                @if ($b['given'] !== '')<em class="font-semibold text-ink">{{ $b['given'] }}</em>@else<span class="italic text-slate-400">No answer</span>@endif
                                @if ($acceptUrl)
                                    @if ($b['matched'] ?? false)
                                        <span class="ms-1 font-semibold text-success"><span aria-hidden="true">✓</span><span class="sr-only">Accepted</span></span>
                                    @elseif ($b['given'] !== '')
                                        <span class="ms-1 font-semibold text-danger"><span aria-hidden="true">✗</span><span class="sr-only">Not accepted</span></span>
                                    @endif
                                @endif
                            </dt>
                            <dd class="mt-1 text-slate-600">Accepted: <span class="font-semibold text-success">{{ implode(', ', $b['accepted']) }}</span></dd>
                            @if ($acceptUrl && $b['given'] !== '' && ! ($b['matched'] ?? false))
                                <dd class="mt-2">
                                    <form method="POST" action="{{ $acceptUrl }}"
                                          onsubmit="return confirm({{ Js::from('Accept "'.$b['given'].'" for blank '.($i + 1).' and re-mark past attempts? Scores can only go up.') }})">
                                        @csrf
                                        <input type="hidden" name="blank_index" value="{{ $i }}">
                                        <input type="hidden" name="answer_text" value="{{ $b['given'] }}">
                                        @if ($returnTo)<input type="hidden" name="from_attempt" value="{{ $returnTo }}">@endif
                                        <button type="submit" class="link-action rounded focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-primary/20">Accept this answer</button>
                                    </form>
                                </dd>
                            @endif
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
                                @if ($o['chosen'])<span class="badge-neutral">{{ $answerLabel }}</span>@endif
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
