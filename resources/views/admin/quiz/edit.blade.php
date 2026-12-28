@php
    use App\Enums\CourseStatus;
    use App\Enums\QuestionType;
    use App\Enums\ShowAnswers;

    $count = $questions->count();
    $perAttempt = $course->questions_per_attempt;
    $default = $course->department->default_pass_percent;
    $typeBadge = [
        QuestionType::Mcq->value => 'badge-primary',
        QuestionType::FillBlank->value => 'badge-orange',
        QuestionType::TrueFalse->value => 'badge-purple',
    ];
    $circled = fn (int $i) => $i < 20 ? mb_chr(0x2460 + $i) : '('.($i + 1).')';
    $ids = $questions->pluck('id')->all();
    $showAnswers = old('show_answers', $course->show_answers?->value ?? ShowAnswers::AfterPass->value);
    $answerChoices = [
        ShowAnswers::Never->value => ['Never', 'Students only see their score.'],
        ShowAnswers::AfterAttempt->value => ['After every attempt', 'Answers and explanations show after each submission.'],
        ShowAnswers::AfterPass->value => ['Only after passing', 'Answers stay hidden until the student passes.'],
    ];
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
            {{-- Settings --}}
            <form method="POST" action="{{ route('admin.courses.quiz.update', $course) }}" class="card xl:sticky xl:top-24" novalidate>
                @csrf
                @method('PUT')
                <div class="card-head"><h2 class="font-display text-base font-semibold text-ink">Quiz settings</h2></div>
                <div class="space-y-6 p-6">
                    <fieldset class="space-y-3">
                        <legend class="text-xs font-semibold uppercase tracking-wide text-slate-400">Passing</legend>
                        <div>
                            <label class="form-label" for="pass_percent">Pass mark (%)</label>
                            <input id="pass_percent" name="pass_percent" type="number" inputmode="numeric" min="1" max="100" value="{{ old('pass_percent', $course->pass_percent) }}" class="form-input" placeholder="Department default: {{ $default }}%">
                            @error('pass_percent')<p class="mt-1 text-sm text-danger">{{ $message }}</p>@enderror
                        </div>
                    </fieldset>

                    <fieldset class="space-y-3">
                        <legend class="text-xs font-semibold uppercase tracking-wide text-slate-400">Questions</legend>
                        <div>
                            <label class="form-label" for="questions_per_attempt">Questions per attempt</label>
                            <input id="questions_per_attempt" name="questions_per_attempt" type="number" inputmode="numeric" min="1" max="1000" value="{{ old('questions_per_attempt', $course->questions_per_attempt) }}" class="form-input" placeholder="All questions">
                            <p class="form-hint">Leave blank to use every question. Otherwise each attempt picks this many at random.</p>
                            @error('questions_per_attempt')<p class="mt-1 text-sm text-danger">{{ $message }}</p>@enderror
                        </div>
                        <input type="hidden" name="shuffle" value="0">
                        <label class="flex cursor-pointer items-start justify-between gap-4">
                            <span>
                                <span class="form-label">Shuffle</span>
                                <span class="form-hint block">Mix the order of questions and options for each attempt.</span>
                            </span>
                            <span class="relative mt-0.5 inline-flex shrink-0">
                                <input type="checkbox" name="shuffle" value="1" class="peer sr-only" role="switch" @checked(old('shuffle', $course->shuffle))>
                                <span class="h-6 w-11 rounded-full bg-slate-200 transition peer-checked:bg-primary peer-focus-visible:ring-4 peer-focus-visible:ring-primary/20"></span>
                                <span class="pointer-events-none absolute start-0.5 top-0.5 h-5 w-5 rounded-full bg-white shadow transition peer-checked:translate-x-5"></span>
                            </span>
                        </label>
                    </fieldset>

                    <fieldset class="space-y-3">
                        <legend class="text-xs font-semibold uppercase tracking-wide text-slate-400">Attempts</legend>
                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="form-label" for="max_attempts">Max attempts</label>
                                <input id="max_attempts" name="max_attempts" type="number" inputmode="numeric" min="1" max="100" value="{{ old('max_attempts', $course->max_attempts) }}" class="form-input" placeholder="Unlimited">
                            </div>
                            <div>
                                <label class="form-label" for="cooldown_hours">Cooldown (hours)</label>
                                <input id="cooldown_hours" name="cooldown_hours" type="number" inputmode="numeric" min="1" max="720" value="{{ old('cooldown_hours', $course->cooldown_hours) }}" class="form-input" placeholder="None">
                            </div>
                        </div>
                        <p class="form-hint !mt-1">The cooldown is the wait between a submitted attempt and the next one.</p>
                        @error('max_attempts')<p class="text-sm text-danger">{{ $message }}</p>@enderror
                        @error('cooldown_hours')<p class="text-sm text-danger">{{ $message }}</p>@enderror
                    </fieldset>

                    <fieldset class="space-y-3">
                        <legend class="text-xs font-semibold uppercase tracking-wide text-slate-400">Timing</legend>
                        <div>
                            <label class="form-label" for="time_limit_minutes">Time limit (minutes)</label>
                            <input id="time_limit_minutes" name="time_limit_minutes" type="number" inputmode="numeric" min="1" max="600" value="{{ old('time_limit_minutes', $course->time_limit_minutes) }}" class="form-input" placeholder="No limit">
                            @error('time_limit_minutes')<p class="mt-1 text-sm text-danger">{{ $message }}</p>@enderror
                        </div>
                    </fieldset>

                    <fieldset class="space-y-2">
                        <legend class="mb-3 text-xs font-semibold uppercase tracking-wide text-slate-400">Show correct answers</legend>
                        @foreach ($answerChoices as $value => [$label, $hint])
                            <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-slate-200 p-3 transition hover:border-primary/40 has-[:checked]:border-primary has-[:checked]:bg-primary/5 has-[:checked]:ring-2 has-[:checked]:ring-primary has-[:focus-visible]:ring-4 has-[:focus-visible]:ring-primary/20">
                                <input type="radio" name="show_answers" value="{{ $value }}" class="form-check mt-0.5 rounded-full focus:ring-0 focus:ring-offset-0" @checked($showAnswers === $value)>
                                <span>
                                    <span class="block text-sm font-semibold text-ink">{{ $label }}</span>
                                    <span class="block text-xs text-slate-500">{{ $hint }}</span>
                                </span>
                            </label>
                        @endforeach
                        @error('show_answers')<p class="text-sm text-danger">{{ $message }}</p>@enderror
                    </fieldset>
                </div>
                <div class="rounded-b-2xl border-t border-slate-100 bg-slate-50 px-6 py-4">
                    <button class="btn-primary w-full">Save settings</button>
                </div>
            </form>

            <div class="min-w-0 space-y-6">
                @include('admin.quiz._import', ['action' => route('admin.courses.questions.import', $course)])

                {{-- Question bank --}}
                <div class="card min-w-0">
                    <div class="card-head">
                        <div class="flex items-center gap-2">
                            <h2 class="font-display text-base font-semibold text-ink">Questions</h2>
                            <span class="badge-neutral">{{ $count }}</span>
                        </div>
                        @if ($count)
                            <a href="{{ route('admin.courses.questions.create', $course) }}" class="btn-soft btn-sm"><x-icon name="plus" class="h-4 w-4" /> Add question</a>
                        @endif
                    </div>

                    @if ($count)
                        <div class="divide-y divide-slate-100">
                            @foreach ($questions as $q)
                                @php
                                    $i = $loop->index;
                                    $excerpt = Str::limit($q->text, 300);
                                @endphp
                                <div class="flex gap-4 p-5">
                                    <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-primary/10 font-display text-sm font-bold text-primary">{{ $loop->iteration }}</span>
                                    <div class="flex min-w-0 flex-1 flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                                        <div class="min-w-0 flex-1">
                                            <div class="flex flex-wrap items-center gap-2">
                                                <span class="{{ $typeBadge[$q->type->value] }}">{{ $q->type->label() }}</span>
                                                <span class="badge-neutral">{{ $q->marks }} {{ Str::plural('mark', $q->marks) }}</span>
                                            </div>

                                            @if ($q->type === QuestionType::FillBlank)
                                                @php
                                                    $n = 0;
                                                    $withChips = preg_replace_callback('/_{3,}/', function () use (&$n, $circled) {
                                                        return '<span class="mx-0.5 inline-flex min-w-[2.5rem] items-center justify-center border-b-2 border-secondary px-1 text-xs font-semibold text-secondary">'.$circled($n++).'</span>';
                                                    }, e($excerpt));
                                                    $accepted = $q->blankAnswers->groupBy('blank_index')->sortKeys();
                                                @endphp
                                                <p class="mt-2 line-clamp-2 text-sm text-ink">{!! $withChips !!}</p>
                                                <p class="mt-2 text-xs text-slate-500">
                                                    <span class="font-semibold text-slate-600">Accepted:</span>
                                                    @foreach ($accepted as $index => $answers)
                                                        @if ($accepted->count() > 1)<span class="text-secondary">{{ $circled($index) }}</span>@endif
                                                        {{ $answers->pluck('answer_text')->join(', ') }}@if (! $loop->last)<span class="mx-1 text-slate-300">·</span>@endif
                                                    @endforeach
                                                </p>
                                            @else
                                                <p class="mt-2 line-clamp-2 text-sm text-ink">{{ $excerpt }}</p>
                                                @if ($q->type === QuestionType::TrueFalse)
                                                    <p class="mt-2 text-xs text-slate-500">Answer: <span class="font-semibold text-success">{{ $q->options->firstWhere('is_correct', true)?->text ?? 'Not set' }}</span></p>
                                                @else
                                                    <div class="mt-2 flex flex-wrap gap-1.5">
                                                        @foreach ($q->options as $o)
                                                            @if ($o->is_correct)
                                                                <span class="badge-success"><span aria-hidden="true">✓</span><span class="sr-only">Correct:</span> {{ Str::limit($o->text, 60) }}</span>
                                                            @else
                                                                <span class="badge-neutral">{{ Str::limit($o->text, 60) }}</span>
                                                            @endif
                                                        @endforeach
                                                        @if ($q->allow_multiple)<span class="text-xs text-slate-400 self-center">More than one correct</span>@endif
                                                    </div>
                                                @endif
                                            @endif
                                        </div>

                                        <div class="flex shrink-0 items-center gap-1">
                                            @foreach ([-1 => 'Move up', 1 => 'Move down'] as $dir => $label)
                                                @php $j = $i + $dir; @endphp
                                                @if (isset($ids[$j]))
                                                    @php
                                                        $order = $ids;
                                                        [$order[$i], $order[$j]] = [$order[$j], $order[$i]];
                                                    @endphp
                                                    <form method="POST" action="{{ route('admin.courses.questions.reorder', $course) }}">
                                                        @csrf
                                                        @foreach ($order as $id)<input type="hidden" name="question_ids[]" value="{{ $id }}">@endforeach
                                                        <button class="inline-flex h-8 w-8 items-center justify-center rounded-lg text-slate-500 transition hover:bg-slate-100 hover:text-primary focus:outline-none focus-visible:ring-4 focus-visible:ring-primary/20" title="{{ $label }}" aria-label="{{ $label }}: question {{ $loop->parent->iteration }}">
                                                            <x-icon name="chevron-down" class="h-4 w-4 {{ $dir < 0 ? 'rotate-180' : '' }}" />
                                                        </button>
                                                    </form>
                                                @else
                                                    <span class="h-8 w-8" aria-hidden="true"></span>
                                                @endif
                                            @endforeach
                                            <a href="{{ route('admin.questions.edit', $q) }}" class="link-action ms-2 rounded px-1 focus:outline-none focus-visible:ring-4 focus-visible:ring-primary/20">Edit</a>
                                            <form method="POST" action="{{ route('admin.questions.destroy', $q) }}" data-confirm="Delete question {{ $loop->iteration }}? Past attempts keep their scores.">
                                                @csrf
                                                @method('DELETE')
                                                <button class="link-danger ms-2 rounded px-1 focus:outline-none focus-visible:ring-4 focus-visible:ring-danger/20">Delete</button>
                                            </form>
                                        </div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                        <div class="flex flex-wrap items-center justify-between gap-3 rounded-b-2xl border-t border-slate-100 bg-slate-50 px-5 py-4">
                            <p class="text-sm text-slate-600">
                                Total marks <span class="font-semibold text-ink">{{ $questions->sum('marks') }}</span>
                                @if ($studentsGet)<span class="mx-1 text-slate-300">·</span>{{ $studentsGet }}@endif
                            </p>
                            <a href="{{ route('admin.courses.questions.create', $course) }}" class="btn-primary btn-sm"><x-icon name="plus" class="h-4 w-4" /> Add question</a>
                        </div>
                    @else
                        <x-empty-state icon="check-circle" title="No questions yet" text="Add your first question. Students can take the quiz once it has at least one question.">
                            <a href="{{ route('admin.courses.questions.create', $course) }}" class="btn-primary mt-5"><x-icon name="plus" class="h-4 w-4" /> Add question</a>
                        </x-empty-state>
                    @endif
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
