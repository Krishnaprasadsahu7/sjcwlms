@php
    // $questions is a safe view-model built in QuizAttemptController::safeQuestion: no correct flags,
    // accepted answers or explanations ever reach this page.
    $typeBadge = ['mcq' => 'badge-primary', 'fill_blank' => 'badge-orange', 'true_false' => 'badge-purple'];
    $typeLabel = ['mcq' => 'Multiple choice', 'fill_blank' => 'Fill in the blank', 'true_false' => 'True / False'];
    $n = count($questions);
    $answeredNow = collect($questions)->filter(fn ($q) => $q['type'] === 'fill_blank'
        ? collect($q['texts'])->contains(fn ($t) => is_string($t) && trim($t) !== '')
        : $q['selected'] !== [])->count();
    $timed = $attempt->expires_at !== null;
    $secondsLeft = $timed ? max(0, $attempt->expires_at->getTimestamp() - now()->getTimestamp()) : 0;
    $clock = $secondsLeft >= 3600
        ? sprintf('%d:%02d:%02d', intdiv($secondsLeft, 3600), intdiv($secondsLeft % 3600, 60), $secondsLeft % 60)
        : sprintf('%d:%02d', intdiv($secondsLeft, 60), $secondsLeft % 60);
    $navClass = "answered[%d] ? 'bg-primary text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200'";
@endphp
<x-app-layout>
    <x-slot name="header"><x-breadcrumb :items="$lesson ? ['Courses', $course->title, $lesson->title, 'Quiz'] : ['Courses', $course->title, 'Quiz']" /></x-slot>

    <div class="space-y-6">
        <form id="quiz-form" method="POST" action="{{ route('student.quiz.submit', $attempt) }}" class="space-y-6"
              x-data="quizAttempt"
              data-save-url="{{ route('student.quiz.save', $attempt) }}"
              data-expires-at="{{ $timed ? $attempt->expires_at->getTimestampMs() : '' }}"
              data-server-now="{{ now()->getTimestampMs() }}"
              @input="changed()" @change="changed()" @submit="submitting = true"
              autocomplete="off">
            @csrf

            {{-- Sticky quiz bar: one compact row below xl --}}
            <div class="card sticky top-[72px] z-30 px-4 py-3">
                <div x-show="timeUp && !expired" style="display: none" class="alert-warning mb-3" role="alert">
                    <x-icon name="clock" class="h-5 w-5 shrink-0" />
                    <span>Time's up, submitting your answers…</span>
                </div>
                <div x-show="expired" style="display: none" class="alert-warning mb-3" role="alert">
                    <x-icon name="clock" class="h-5 w-5 shrink-0" />
                    <span>
                        Your session expired — reload the page to keep your answers.
                        <span x-show="timeUp">Time's up: your last saved answers will be graded.</span>
                    </span>
                </div>

                <div class="flex items-center gap-3 xl:gap-6">
                    <div class="hidden min-w-0 flex-1 xl:block">
                        <p class="truncate font-display text-base font-semibold text-ink">{{ $lesson ? $lesson->title.' · quiz' : $course->title }}</p>
                        <p class="text-xs text-slate-500">Question set · {{ $n }} {{ Str::plural('question', $n) }}</p>
                    </div>

                    <div class="min-w-0 flex-1 xl:w-48 xl:flex-none">
                        <div class="flex items-baseline justify-between gap-2">
                            <p class="truncate text-xs font-medium text-slate-600">Answered <span class="font-semibold text-ink" x-text="answeredCount">{{ $answeredNow }}</span>/{{ $n }}</p>
                            <span class="shrink-0 whitespace-nowrap text-xs font-medium xl:hidden" aria-live="polite">
                                <span x-show="status === 'saving'" style="display: none" class="text-slate-500">Saving…</span>
                                <span x-show="status === 'saved'" style="display: none" class="text-success">Saved ✓</span>
                                <span x-show="status === 'offline'" style="display: none" class="text-warning">Offline, will retry</span>
                                <span x-show="status === 'expired'" style="display: none" class="font-semibold text-warning">⚠ Session expired</span>
                            </span>
                        </div>
                        <div class="mt-1.5 h-1.5 overflow-hidden rounded-full bg-slate-100" role="progressbar" aria-label="Questions answered" aria-valuemin="0" aria-valuemax="{{ $n }}" :aria-valuenow="answeredCount" aria-valuenow="{{ $answeredNow }}">
                            <div class="h-full rounded-full bg-primary transition-all duration-300" style="width: {{ $n ? round($answeredNow / $n * 100) : 0 }}%" :style="`width: ${progress}%`"></div>
                        </div>
                    </div>

                    <div class="flex shrink-0 items-center gap-2 sm:gap-3">
                        @if ($timed)
                            <span class="tabular-nums" role="timer" aria-label="Time left"
                                  :class="remaining < 60 ? 'badge-danger animate-pulse' : (remaining < 300 ? 'badge-warning' : 'badge-neutral')">
                                <x-icon name="clock" class="h-4 w-4" /><span x-text="clock">{{ $clock }}</span>
                            </span>
                        @endif
                        <span class="hidden xl:inline text-xs font-medium" aria-live="polite">
                            <span x-show="status === 'saving'" style="display: none" class="text-slate-500">Saving…</span>
                            <span x-show="status === 'saved'" style="display: none" class="text-success">Saved ✓</span>
                            <span x-show="status === 'offline'" style="display: none" class="text-warning">Offline, will retry</span>
                            <span x-show="status === 'expired'" style="display: none" class="font-semibold text-warning">⚠ Session expired</span>
                        </span>
                        <span class="sr-only" aria-live="assertive" x-text="announce"></span>
                        <button type="submit" class="btn-primary" @click.prevent="openConfirm()">Submit</button>
                    </div>
                </div>
            </div>

            {{-- Navigator for smaller screens: a chip row under the bar that scrolls sideways inside itself --}}
            <nav class="card overflow-x-auto px-4 py-3 xl:hidden" aria-label="Jump to question">
                <ol class="flex w-max gap-2">
                    @foreach ($questions as $q)
                        <li>
                            <a href="#q-{{ $q['number'] }}" class="flex h-9 min-w-[2.25rem] items-center justify-center rounded-lg px-2 text-sm font-semibold transition focus:outline-none focus-visible:ring-4 focus-visible:ring-primary/20"
                               :class="{{ sprintf($navClass, $q['id']) }}"
                               :aria-label="'Question {{ $q['number'] }}, ' + (answered[{{ $q['id'] }}] ? 'answered' : 'not answered')">{{ $q['number'] }}</a>
                        </li>
                    @endforeach
                </ol>
            </nav>

            <div class="grid items-start gap-6 xl:grid-cols-[minmax(0,1fr)_16rem]">
                {{-- Questions --}}
                <div class="min-w-0 space-y-6">
                    @foreach ($questions as $q)
                        <section id="q-{{ $q['number'] }}" class="card scroll-mt-40" data-question="{{ $q['id'] }}" data-type="{{ $q['type'] }}" aria-labelledby="q-{{ $q['number'] }}-title">
                            <div class="flex flex-wrap items-center gap-x-3 gap-y-2 border-b border-slate-100 px-5 py-4 sm:px-6">
                                <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-primary/10 font-display text-sm font-bold text-primary" aria-hidden="true">{{ $q['number'] }}</span>
                                <h2 id="q-{{ $q['number'] }}-title" class="font-display text-base font-semibold text-ink">Question {{ $q['number'] }} of {{ $n }}</h2>
                                <span class="{{ $typeBadge[$q['type']] }}">{{ $typeLabel[$q['type']] }}</span>
                                <span class="badge-neutral">{{ $q['marks'] }} {{ Str::plural('mark', $q['marks']) }}</span>
                            </div>

                            <div class="space-y-4 p-5 sm:p-6">
                                @if ($q['type'] === 'fill_blank')
                                    {{-- One line on purpose: the paragraph keeps the question's line breaks. --}}
                                    <p class="whitespace-pre-line break-words text-base leading-loose text-ink">@foreach ($q['segments'] as $i => $segment){{ $segment }}@if ($i < $q['blankCount'])<input type="text" name="answers[{{ $q['id'] }}][{{ $i }}]" value="{{ $q['texts'][$i] ?? '' }}" data-blank aria-label="Blank {{ $i + 1 }}" maxlength="255" autocapitalize="off" spellcheck="false" class="mx-1 inline-block w-40 max-w-full !rounded-none !border-0 !border-b-2 !border-slate-300 !bg-transparent px-1 py-0.5 text-center !text-base text-ink focus:!border-primary focus:!ring-0 focus-visible:!bg-primary/5">@endif{{-- --}}@endforeach</p>
                                @else
                                    <p class="whitespace-pre-line break-words text-base leading-relaxed text-ink">{{ $q['text'] }}</p>
                                    @if ($q['multiple'])
                                        <span class="badge-neutral"><x-icon name="check-circle" class="h-4 w-4" /> Select all that apply</span>
                                    @endif
                                    <fieldset>
                                        <legend class="sr-only">Answer for question {{ $q['number'] }}</legend>
                                        {{-- Sent when nothing is ticked, so clearing a choice is saved too. --}}
                                        <input type="hidden" name="answers[{{ $q['id'] }}][]" value="">
                                        <div class="grid gap-3 {{ $q['type'] === 'true_false' ? 'sm:grid-cols-2' : '' }}">
                                            @foreach ($q['options'] as $o)
                                                <label class="flex cursor-pointer items-center gap-3 rounded-xl border-2 border-slate-200 p-4 transition hover:border-primary/40 has-[:checked]:border-primary has-[:checked]:bg-primary/5 has-[:focus-visible]:ring-4 has-[:focus-visible]:ring-primary/20">
                                                    <input type="{{ $q['multiple'] ? 'checkbox' : 'radio' }}" name="answers[{{ $q['id'] }}][]" value="{{ $o['id'] }}" class="peer sr-only" @checked(in_array($o['id'], $q['selected'], true))>
                                                    <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-slate-100 text-sm font-semibold text-slate-600 transition peer-checked:bg-primary peer-checked:text-white" aria-hidden="true">{{ chr(65 + $loop->index) }}</span>
                                                    <span class="min-w-0 break-words text-sm font-medium text-ink">{{ $o['text'] }}</span>
                                                </label>
                                            @endforeach
                                        </div>
                                    </fieldset>
                                @endif
                            </div>
                        </section>
                    @endforeach

                    <div class="flex flex-col items-center gap-3 rounded-2xl border border-dashed border-slate-200 p-6 text-center sm:flex-row sm:justify-between sm:text-left">
                        <p class="text-sm text-slate-600">Your answers save automatically. Submit when you're done.</p>
                        <button type="submit" class="btn-primary w-full sm:w-auto" @click.prevent="openConfirm()">Submit answers</button>
                    </div>
                </div>

                {{-- Navigator rail (xl only) --}}
                <aside class="hidden xl:sticky xl:top-40 xl:block" aria-label="Questions">
                    <div class="card p-5">
                        <h2 class="font-display text-base font-semibold text-ink">Questions</h2>
                        <ol class="mt-4 grid grid-cols-5 gap-2">
                            @foreach ($questions as $q)
                                <li>
                                    <a href="#q-{{ $q['number'] }}" class="flex h-9 items-center justify-center rounded-lg text-sm font-semibold transition focus:outline-none focus-visible:ring-4 focus-visible:ring-primary/20"
                                       :class="{{ sprintf($navClass, $q['id']) }}"
                                       :aria-label="'Question {{ $q['number'] }}, ' + (answered[{{ $q['id'] }}] ? 'answered' : 'not answered')">{{ $q['number'] }}</a>
                                </li>
                            @endforeach
                        </ol>
                        <div class="mt-4 flex flex-wrap gap-x-4 gap-y-2 border-t border-slate-100 pt-4 text-xs text-slate-500">
                            <span class="flex items-center gap-1.5"><span class="h-3 w-3 rounded bg-primary"></span> Answered</span>
                            <span class="flex items-center gap-1.5"><span class="h-3 w-3 rounded bg-slate-100 ring-1 ring-slate-200"></span> Not answered</span>
                        </div>
                    </div>
                </aside>
            </div>

            {{-- Submit confirm --}}
            <div x-show="confirmOpen" style="display: none" class="fixed inset-0 z-50 flex items-end justify-center p-4 sm:items-center"
                 role="dialog" aria-modal="true" aria-labelledby="confirm-title" @keydown.escape.window="confirmOpen = false">
                <div class="absolute inset-0 bg-slate-900/50" @click="confirmOpen = false"
                     x-show="confirmOpen" x-transition.opacity></div>
                <div class="card relative w-full max-w-md p-6"
                     x-show="confirmOpen" x-transition>
                    <div class="flex items-start gap-4">
                        <span class="tile-sky h-12 w-12"><x-icon name="check-circle" class="h-6 w-6" /></span>
                        <div class="min-w-0">
                            <h2 id="confirm-title" class="font-display text-lg font-semibold text-ink">Submit your answers?</h2>
                            <p class="mt-1 text-sm text-slate-500">You can't change them after submitting.</p>
                        </div>
                    </div>
                    <div x-show="expired" style="display: none" class="alert-warning mt-4">
                        <x-icon name="clock" class="h-5 w-5 shrink-0" />
                        <span>Your session expired — reload the page to keep your answers.</span>
                    </div>
                    <div x-show="unanswered > 0" class="alert-warning mt-4">
                        <x-icon name="clock" class="h-5 w-5 shrink-0" />
                        <span x-text="`You have ${unanswered} unanswered ${unanswered === 1 ? 'question' : 'questions'}`"></span>
                    </div>
                    <div x-show="unanswered === 0" class="alert-success mt-4">
                        <x-icon name="check-circle" class="h-5 w-5 shrink-0" />
                        <span>All questions answered.</span>
                    </div>
                    <div class="mt-6 flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                        <button type="button" class="btn-secondary" @click="confirmOpen = false">Cancel</button>
                        <button type="submit" class="btn-primary" x-ref="confirmSubmit">Submit</button>
                    </div>
                </div>
            </div>
        </form>
    </div>
</x-app-layout>
