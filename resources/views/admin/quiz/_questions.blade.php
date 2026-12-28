{{-- The question list of a course or lesson quiz. --}}
@php
    use App\Enums\QuestionType;

    $count = $questions->count();
    $ids = $questions->pluck('id')->all();
    $typeBadge = [
        QuestionType::Mcq->value => 'badge-primary',
        QuestionType::FillBlank->value => 'badge-orange',
        QuestionType::TrueFalse->value => 'badge-purple',
    ];
    $circled = fn (int $i) => $i < 20 ? mb_chr(0x2460 + $i) : '('.($i + 1).')';
@endphp
<div class="card min-w-0">
    <div class="card-head">
        <div class="flex items-center gap-2">
            <h2 class="font-display text-base font-semibold text-ink">Questions</h2>
            <span class="badge-neutral">{{ $count }}</span>
        </div>
        @if ($count)
            <a href="{{ $createUrl }}" class="btn-soft btn-sm"><x-icon name="plus" class="h-4 w-4" /> Add question</a>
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
                                    <form method="POST" action="{{ $reorderUrl }}">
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
            <a href="{{ $createUrl }}" class="btn-primary btn-sm"><x-icon name="plus" class="h-4 w-4" /> Add question</a>
        </div>
    @else
        <x-empty-state icon="check-circle" title="No questions yet" text="Add your first question. Students can take the quiz once it has at least one question.">
            <a href="{{ $createUrl }}" class="btn-primary mt-5"><x-icon name="plus" class="h-4 w-4" /> Add question</a>
        </x-empty-state>
    @endif
</div>
