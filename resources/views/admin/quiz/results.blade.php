@php
    $hasFilters = collect($filters)->filter(fn ($v) => $v !== null && $v !== '')->isNotEmpty();
    $circled = fn (int $i) => $i < 20 ? mb_chr(0x2460 + $i) : '('.($i + 1).')';
    $tabs = ['attempts' => 'Attempts'] + ($lesson ? ['students' => 'Students'] : []) + ['review' => 'Typed answers to review'];
    $resultsUrl = $lesson ? route('admin.lessons.quiz.results', $lesson) : route('admin.courses.quiz.results', $course);
    $canReset = $lesson && Gate::allows('resetLessonQuiz', $course);
    $maxAttempts = $lesson?->quiz_max_attempts;
@endphp
<x-app-layout>
    <x-slot name="header"><x-breadcrumb :items="['Manage', 'Courses', $course->title, ...($lesson ? [$lesson->title] : []), 'Quiz', 'Results']" /></x-slot>

    <div class="space-y-6">
        <x-page-header :title="'Quiz results · '.($lesson ?? $course)->title" :subtitle="$lesson ? $course->title : $course->department->name">
            <x-slot name="actions">
                <a href="{{ $lesson ? route('admin.lessons.quiz.edit', $lesson) : route('admin.courses.quiz.edit', $course) }}" class="btn-secondary"><x-icon name="arrow-left" class="h-4 w-4" /> Quiz builder</a>
            </x-slot>
        </x-page-header>

        <x-flash class="!mb-0" />

        <section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4" aria-label="Summary">
            <x-stat-card label="Attempts" :value="$summary['attempts']" icon="clipboard" tone="sky" />
            <x-stat-card label="Students" :value="$summary['students']" icon="users" tone="violet" />
            <x-stat-card label="Pass rate" :value="$summary['pass_rate'] === null ? '—' : $summary['pass_rate'].'%'" icon="award" tone="teal"
                         :hint="$summary['students'] ? $summary['passed'].' of '.$summary['students'].' '.Str::plural('student', $summary['students']).' passed' : null" />
            <x-stat-card label="Average score" :value="$summary['average'] === null ? '—' : $summary['average'].'%'" icon="chart" tone="amber" />
        </section>

        <div x-data="{
                tab: @js($tab),
                show(name) {
                    this.tab = name;
                    const url = new URL(window.location.href);
                    url.searchParams.set('tab', name);
                    url.searchParams.delete('page');
                    history.replaceState(null, '', url);
                }
             }" class="space-y-4">
            <div class="inline-flex w-full rounded-xl bg-slate-100 p-1 sm:w-auto" role="tablist" aria-label="Results views">
                @foreach ($tabs as $key => $label)
                    <button type="button" role="tab" id="tab-{{ $key }}" aria-controls="panel-{{ $key }}"
                            :aria-selected="(tab === '{{ $key }}').toString()" aria-selected="{{ $tab === $key ? 'true' : 'false' }}"
                            @click="show('{{ $key }}')"
                            :class="tab === '{{ $key }}' ? 'bg-white text-ink shadow-card' : 'text-slate-500 hover:text-ink'"
                            class="{{ $tab === $key ? 'bg-white text-ink shadow-card' : 'text-slate-500 hover:text-ink' }} flex flex-1 items-center justify-center gap-2 rounded-lg px-4 py-2 text-sm font-semibold transition focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-primary/20 sm:flex-none">
                        {{ $label }}
                        @if ($key === 'review' && $reviewCount > 0)
                            <span class="badge-orange">{{ $reviewCount }}</span>
                        @endif
                    </button>
                @endforeach
            </div>

            {{-- Attempts --}}
            <section id="panel-attempts" role="tabpanel" aria-labelledby="tab-attempts" x-show="tab === 'attempts'" @if ($tab !== 'attempts') style="display: none" @endif class="space-y-4">
                <form method="GET" class="card flex flex-wrap items-end gap-3 p-4">
                    <input type="hidden" name="tab" value="attempts">
                    <div class="min-w-[12rem] flex-1">
                        <label class="form-label" for="q">Search</label>
                        <input id="q" name="q" value="{{ $filters['q'] }}" maxlength="100" class="form-input" placeholder="Name, email or roll number">
                    </div>
                    <div>
                        <label class="form-label" for="status">Result</label>
                        <select id="status" name="status" class="form-input">
                            <option value="">Any result</option>
                            <option value="passed" @selected($filters['status'] === 'passed')>Passed</option>
                            <option value="failed" @selected($filters['status'] === 'failed')>Failed</option>
                        </select>
                    </div>
                    <button class="btn-soft"><x-icon name="filter" class="h-4 w-4" /> Filter</button>
                    @if ($hasFilters)<a href="{{ $resultsUrl }}" class="link-action pb-2.5">Clear</a>@endif
                </form>

                <div class="table-wrap">
                    <table class="data-table">
                        <thead>
                            <tr><th>Student</th><th>Home dept</th><th>Attempt #</th><th>Score</th><th>%</th><th>Result</th><th>Submitted</th><th><span class="sr-only">Actions</span></th></tr>
                        </thead>
                        <tbody>
                        @forelse ($attempts as $a)
                            @php
                                $user = $a->enrollment->user;
                                $width = $a->marks_total > 0 ? max(0, min(100, intdiv($a->marks_obtained * 100, $a->marks_total))) : 0;
                            @endphp
                            <tr>
                                <td>
                                    <div class="flex items-center gap-3">
                                        <x-avatar :name="$user->name" />
                                        <div class="min-w-0">
                                            <p class="truncate font-medium text-ink">{{ $user->name }}</p>
                                            <p class="truncate text-xs text-slate-500">{{ $user->roll_number ?: $user->email }}</p>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    @if ($user->department)
                                        <span class="{{ $user->department_id === $course->department_id ? 'badge-primary' : 'badge-orange' }}" title="{{ $user->department->name }}">{{ $user->department->code }}</span>
                                    @else
                                        <span class="badge-neutral">None</span>
                                    @endif
                                </td>
                                <td class="whitespace-nowrap">{{ (int) $a->number }}</td>
                                <td class="min-w-[8rem]">
                                    <div class="flex items-center gap-2">
                                        <div class="h-2 w-16 overflow-hidden rounded-full bg-slate-100" aria-hidden="true"><div class="h-full rounded-full {{ $a->passed ? 'bg-success' : 'bg-warning' }}" style="width: {{ $width }}%"></div></div>
                                        <span class="whitespace-nowrap text-sm font-semibold text-ink">{{ $a->marks_obtained }}/{{ $a->marks_total }}</span>
                                    </div>
                                </td>
                                <td class="whitespace-nowrap font-semibold text-ink">{{ $a->percent }}%</td>
                                <td>
                                    @if ($a->passed)
                                        <span class="badge-success"><x-icon name="check-circle" class="h-3.5 w-3.5" /> Passed</span>
                                    @else
                                        <span class="badge-danger"><x-icon name="x" class="h-3.5 w-3.5" /> Failed</span>
                                    @endif
                                </td>
                                <td class="whitespace-nowrap text-slate-500">{{ $a->submitted_at->format('d M Y, H:i') }}</td>
                                <td class="text-right"><a href="{{ route('admin.quiz-attempts.show', $a) }}" class="link-action">View<span class="sr-only"> attempt {{ (int) $a->number }} by {{ $user->name }}</span></a></td>
                            </tr>
                        @empty
                            <tr><td colspan="8"><x-empty-state icon="clipboard" :title="$hasFilters ? 'No attempts match these filters' : 'No attempts yet'" :text="$hasFilters ? 'Try another name or result.' : 'Submitted quiz attempts will appear here.'" /></td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
                <div>{{ $attempts->links() }}</div>
                <p class="text-xs text-slate-500"><span class="badge-primary">Code</span> student from this department · <span class="badge-orange">Code</span> student from another department</p>
            </section>

            @if ($lesson)
                {{-- Students: what counts for each, and the per-student reset. --}}
                <section id="panel-students" role="tabpanel" aria-labelledby="tab-students" x-show="tab === 'students'" @if ($tab !== 'students') style="display: none" @endif class="space-y-4">
                    <p class="text-sm text-slate-500">Attempts that count since the last reset. A reset keeps earlier attempts in the history and lets the student try again. Certificates already issued stay.</p>
                    <div class="table-wrap">
                        <table class="data-table">
                            <thead>
                                <tr><th>Student</th><th>Attempts used</th><th>Result</th><th>Last reset</th><th><span class="sr-only">Actions</span></th></tr>
                            </thead>
                            <tbody>
                            @forelse ($students as $row)
                                @php($user = $row['enrollment']->user)
                                <tr>
                                    <td>
                                        <p class="font-medium text-ink">{{ $user->name }}</p>
                                        <p class="text-xs text-slate-500">{{ $user->roll_number ?: $user->email }}</p>
                                    </td>
                                    <td class="whitespace-nowrap">{{ $row['used'] }}{{ $maxAttempts ? ' of '.$maxAttempts : '' }}</td>
                                    <td>
                                        @if ($row['passed'])
                                            <span class="badge-success">Passed</span>
                                        @else
                                            <span class="badge-neutral">Not passed</span>
                                        @endif
                                        @if ($row['open'])<span class="badge-warning">In progress</span>@endif
                                    </td>
                                    <td class="whitespace-nowrap text-slate-500">{{ $row['reset_at']?->format('d M Y, H:i') ?? '—' }}</td>
                                    <td class="text-right">
                                        @if ($canReset)
                                            <form method="POST" action="{{ route('admin.lessons.quiz.reset', [$lesson, $row['enrollment']]) }}"
                                                  data-confirm="{{ 'Reset this lesson quiz for '.$user->name.'? Their attempts so far stop counting, and an unfinished one is submitted.' }}">
                                                @csrf
                                                <button type="submit" class="btn-secondary btn-sm">Reset this lesson quiz<span class="sr-only"> for {{ $user->name }}</span></button>
                                            </form>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="5"><x-empty-state icon="users" title="No attempts yet" text="Students who try this quiz will appear here." /></td></tr>
                            @endforelse
                            </tbody>
                        </table>
                    </div>
                </section>
            @endif

            {{-- Typed answers to review --}}
            <section id="panel-review" role="tabpanel" aria-labelledby="tab-review" x-show="tab === 'review'" @if ($tab !== 'review') style="display: none" @endif class="space-y-4">
                <p class="text-sm text-slate-500">Wrong answers students typed, grouped when they differ only in capitals, spaces or a final full stop. Accepting one re-marks past attempts. Scores can only go up.</p>

                @forelse ($review as $item)
                    @php($q = $item['question'])
                    <article class="card" aria-labelledby="review-q-{{ $q->id }}">
                        <div class="card-head flex flex-wrap items-start justify-between gap-3">
                            <div class="min-w-0">
                                <span class="badge-orange">Fill in the blank</span>
                                <h3 id="review-q-{{ $q->id }}" class="mt-2 line-clamp-2 font-display text-base font-semibold text-ink">{{ $q->text }}</h3>
                            </div>
                            <span class="badge-neutral shrink-0">{{ $item['count'] }} to review</span>
                        </div>
                        @foreach ($item['blanks'] as $blank)
                            <div class="border-t border-slate-100 px-5 py-4 sm:px-6">
                                <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">
                                    Blank <span class="text-secondary">{{ $circled($blank['index']) }}</span>
                                    @php($accepted = $q->blankAnswers->where('blank_index', $blank['index'])->pluck('answer_text'))
                                    @if ($accepted->isNotEmpty())<span class="normal-case tracking-normal font-normal text-slate-500"> · Accepted: <span class="font-semibold text-success">{{ $accepted->implode(', ') }}</span></span>@endif
                                </p>
                                <ul class="mt-2 divide-y divide-slate-100">
                                    @foreach ($blank['answers'] as $answer)
                                        <li class="flex flex-wrap items-center gap-3 py-3">
                                            <span class="max-w-full break-all rounded-lg bg-slate-100 px-2.5 py-1 font-mono text-sm text-ink">{{ $answer['text'] }}</span>
                                            <span class="text-sm text-slate-500">×{{ $answer['students'] }} {{ Str::plural('student', $answer['students']) }}</span>
                                            @if ($answer['pending'])
                                                <span class="badge-warning">Accepted, not yet re-marked</span>
                                            @endif
                                            <form method="POST" action="{{ route('admin.questions.accept-answer', $q) }}" class="ms-auto"
                                                  data-confirm="{{ ($answer['pending'] ? 'Re-mark past attempts that typed "'.$answer['text'].'"' : 'Accept "'.$answer['text'].'"').' for blank '.($blank['index'] + 1).($answer['pending'] ? '?' : ' and re-mark past attempts?').' Scores can only go up.' }}">
                                                @csrf
                                                <input type="hidden" name="blank_index" value="{{ $blank['index'] }}">
                                                <input type="hidden" name="answer_text" value="{{ $answer['text'] }}">
                                                @if ($answer['pending'])
                                                    <button type="submit" class="btn-soft btn-sm"><x-icon name="sparkles" class="h-4 w-4" /> Re-mark</button>
                                                @else
                                                    <button type="submit" class="btn-soft btn-sm"><x-icon name="check-circle" class="h-4 w-4" /> Accept this answer</button>
                                                @endif
                                            </form>
                                        </li>
                                    @endforeach
                                </ul>
                            </div>
                        @endforeach
                    </article>
                @empty
                    <div class="card"><x-empty-state icon="check-circle" title="Nothing to review" text="Every typed answer matched." /></div>
                @endforelse
            </section>
        </div>
    </div>
</x-app-layout>
