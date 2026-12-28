@php
    use App\Enums\QuestionType;

    $q = $question;
    $type = old('type', $q?->type->value ?? QuestionType::Mcq->value);

    // Options: old input after a failed save, else the saved MCQ options.
    if (is_array(old('options'))) {
        $options = collect(old('options'))->map(fn ($o) => [
            'text' => is_array($o) ? (string) ($o['text'] ?? '') : '',
            'correct' => is_array($o) && filter_var($o['correct'] ?? false, FILTER_VALIDATE_BOOLEAN),
        ])->values()->all();
    } elseif ($q?->type === QuestionType::Mcq) {
        $options = $q->options->map(fn ($o) => ['text' => $o->text, 'correct' => (bool) $o->is_correct])->values()->all();
    } else {
        $options = [];
    }

    $tf = old('correct', $q?->type === QuestionType::TrueFalse
        ? ($q->options->firstWhere('is_correct', true)?->text === 'False' ? 'false' : 'true')
        : '');

    if (is_array(old('blanks'))) {
        $blanks = array_values(array_map(fn ($b) => is_string($b) ? $b : '', old('blanks')));
    } elseif ($q?->type === QuestionType::FillBlank) {
        $grouped = $q->blankAnswers->groupBy('blank_index')->sortKeys();
        $blanks = [];
        for ($i = 0, $n = $q->blankCount(); $i < $n; $i++) {
            $blanks[] = ($grouped[$i] ?? collect())->pluck('answer_text')->join("\n");
        }
    } else {
        $blanks = [];
    }

    $tolerance = old('numeric_tolerance', $q?->numeric_tolerance === null ? null : rtrim(rtrim((string) $q->numeric_tolerance, '0'), '.'));

    $initial = [
        'type' => $type,
        'text' => old('text', $q?->text ?? ''),
        // After a failed save the old input is authoritative: an unticked toggle sends only the hidden 0.
        'allowMultiple' => old('type') !== null ? filter_var(old('allow_multiple'), FILTER_VALIDATE_BOOLEAN) : (bool) ($q?->allow_multiple ?? false),
        'options' => $options,
        'tf' => $tf,
        'blanks' => $blanks,
        'errors' => $errors->getMessages(),
    ];

    $types = [
        QuestionType::Mcq->value => ['tile-sky', 'check-circle', 'Pick one or more right options'],
        QuestionType::FillBlank->value => ['tile-amber', 'clipboard', 'Students type the missing words'],
        QuestionType::TrueFalse->value => ['tile-violet', 'sliders', 'A statement that is true or false'],
    ];
    $store = $lesson ? route('admin.lessons.questions.store', $lesson) : route('admin.courses.questions.store', $course);
    $action = $q ? route('admin.questions.update', $q) : $store;
    $quizUrl = $lesson ? route('admin.lessons.quiz.edit', $lesson) : route('admin.courses.quiz.edit', $course);
    $quizTitle = $lesson ? $lesson->title : $course->title;
    $heading = $q ? 'Edit question' : 'New question';
@endphp
<x-app-layout>
    <x-slot name="header"><x-breadcrumb :items="array_values(array_filter(['Manage', 'Courses', $course->title, $lesson?->title, 'Quiz', $heading]))" /></x-slot>

    <div class="max-w-4xl space-y-6">
        <x-page-header :title="$heading" :subtitle="'Quiz · '.$quizTitle">
            <x-slot name="actions">
                <a href="{{ $quizUrl }}" class="btn-secondary"><x-icon name="arrow-left" class="h-4 w-4" /> Quiz</a>
            </x-slot>
        </x-page-header>

        <x-flash class="!mb-0" />

        <form method="POST" action="{{ $action }}" x-data="questionForm(@js($initial))" class="space-y-6">
            @csrf
            @if ($q) @method('PUT') @endif

            {{-- 1. Type picker --}}
            <fieldset class="card p-6">
                <legend class="sr-only">Question type</legend>
                <p class="section-title" aria-hidden="true">Question type</p>
                <div class="mt-4 grid gap-3 sm:grid-cols-3">
                    @foreach ($types as $value => [$tile, $icon, $description])
                        <label class="relative flex cursor-pointer items-start gap-3 rounded-xl border border-slate-200 p-4 transition hover:border-primary/40 has-[:checked]:border-primary has-[:checked]:bg-primary/5 has-[:checked]:ring-2 has-[:checked]:ring-primary has-[:focus-visible]:ring-4 has-[:focus-visible]:ring-primary/20">
                            <input type="radio" name="type" value="{{ $value }}" x-model="type" class="sr-only" @checked($type === $value)>
                            <span class="{{ $tile }} h-10 w-10"><x-icon :name="$icon" class="h-5 w-5" /></span>
                            <span class="min-w-0">
                                <span class="block text-sm font-semibold text-ink">{{ QuestionType::from($value)->label() }}</span>
                                <span class="block text-xs text-slate-500">{{ $description }}</span>
                            </span>
                            <span x-show="type === '{{ $value }}'" class="absolute end-3 top-3 text-primary" aria-hidden="true" @if ($type !== $value) style="display: none" @endif><x-icon name="check-circle" class="h-5 w-5" /></span>
                        </label>
                    @endforeach
                </div>
                @error('type')<p class="mt-2 text-sm text-danger">{{ $message }}</p>@enderror
            </fieldset>

            {{-- 2. Question text and live preview --}}
            <div class="card">
                <div class="card-head"><h2 class="font-display text-base font-semibold text-ink">Question</h2></div>
                <div class="space-y-4 p-6">
                    <div>
                        <label class="form-label" for="text">Question</label>
                        <textarea id="text" name="text" rows="4" maxlength="2000" required x-model="text" class="form-input" placeholder="e.g. The capital of France is ___.">{{ $initial['text'] }}</textarea>
                        <p x-show="type === 'fill_blank'" class="form-hint" @if ($type !== 'fill_blank') style="display: none" @endif>Type ___ (three underscores) where each blank goes.</p>
                        @error('text')<p class="mt-1 text-sm text-danger">{{ $message }}</p>@enderror
                    </div>
                    <template x-if="type === 'fill_blank'">
                        <div>
                            <p class="text-xs font-semibold uppercase tracking-wide text-slate-400">Preview</p>
                            <div class="mt-2 rounded-xl bg-slate-50 p-4 text-sm leading-relaxed text-ink" aria-live="polite">
                                <template x-if="text.trim() === ''"><span class="text-slate-400">Your question will appear here.</span></template>
                                <template x-for="(part, i) in parts" :key="i">
                                    <span><span class="whitespace-pre-wrap" x-text="part"></span><template x-if="i < parts.length - 1"><span class="mx-1 inline-flex min-w-[3rem] items-center justify-center border-b-2 border-secondary px-1 text-xs font-semibold text-secondary" x-text="circled(i)"></span></template></span>
                                </template>
                            </div>
                            <p class="mt-2 text-xs text-slate-500">
                                <span x-text="blankCount"></span> <span x-text="blankCount === 1 ? 'blank' : 'blanks'"></span>
                                <span x-show="blankCount > maxBlanks" class="ms-1 font-semibold text-danger">A question can have at most 10 blanks.</span>
                            </p>
                        </div>
                    </template>
                </div>
            </div>

            {{-- 3. Answers --}}
            <div class="card">
                <div class="card-head"><h2 class="font-display text-base font-semibold text-ink">Answers</h2></div>
                <div class="p-6">
                    {{-- Multiple choice --}}
                    <template x-if="type === 'mcq'">
                        <div class="space-y-4">
                            <label class="flex cursor-pointer items-center justify-between gap-4 rounded-xl bg-slate-50 p-4">
                                <span>
                                    <span class="block text-sm font-semibold text-ink">More than one correct answer</span>
                                    <span class="block text-xs text-slate-500">Students must pick every correct option, and no wrong ones.</span>
                                </span>
                                <span class="relative inline-flex shrink-0">
                                    <input type="hidden" name="allow_multiple" value="0">
                                    <input type="checkbox" name="allow_multiple" value="1" x-model="allowMultiple" @change="onMultipleChange()" class="peer sr-only" role="switch">
                                    <span class="h-6 w-11 rounded-full bg-slate-200 transition peer-checked:bg-primary peer-focus-visible:ring-4 peer-focus-visible:ring-primary/20"></span>
                                    <span class="pointer-events-none absolute start-0.5 top-0.5 h-5 w-5 rounded-full bg-white shadow transition peer-checked:translate-x-5"></span>
                                </span>
                            </label>

                            <p x-show="err('options')" x-text="err('options')" class="text-sm text-danger" role="alert"></p>

                            <div class="space-y-3">
                                <template x-for="(opt, i) in options" :key="i">
                                    <div>
                                        <div class="flex items-center gap-2 sm:gap-3">
                                            <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-slate-100 text-sm font-semibold text-slate-600" x-text="letter(i)" aria-hidden="true"></span>
                                            <input type="text" :name="`options[${i}][text]`" x-model="opt.text" maxlength="500" required class="form-input !mt-0 min-w-0 flex-1" :aria-label="`Option ${letter(i)}`" placeholder="Option text">
                                            <label class="shrink-0 cursor-pointer">
                                                <input type="checkbox" :name="`options[${i}][correct]`" value="1" x-model="opt.correct" @change="toggleCorrect(i)" class="peer sr-only" :aria-label="`Option ${letter(i)} is correct`">
                                                <span class="badge rounded-full ring-0 transition peer-focus-visible:ring-4 peer-focus-visible:ring-primary/20" :class="opt.correct ? 'bg-success/10 text-success' : 'bg-slate-100 text-slate-500 hover:bg-slate-200'">
                                                    <span x-show="opt.correct" aria-hidden="true">✓</span>
                                                    <span>Correct</span>
                                                </span>
                                            </label>
                                            <button type="button" x-show="options.length > 2" @click="removeOption(i)" class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg text-slate-400 transition hover:bg-danger/10 hover:text-danger focus:outline-none focus-visible:ring-4 focus-visible:ring-danger/20" :aria-label="`Remove option ${letter(i)}`">
                                                <x-icon name="x" class="h-4 w-4" />
                                            </button>
                                        </div>
                                        <p x-show="err(`options.${i}.text`)" x-text="err(`options.${i}.text`)" class="mt-1 ps-10 text-sm text-danger sm:ps-11"></p>
                                    </div>
                                </template>
                            </div>

                            <div class="flex flex-wrap items-center gap-3">
                                <button type="button" @click="addOption()" :disabled="options.length >= maxOptions" class="btn-soft btn-sm"><x-icon name="plus" class="h-4 w-4" /> Add option</button>
                                <span class="text-xs text-slate-500" x-text="`${options.length} of ${maxOptions} options`"></span>
                            </div>
                        </div>
                    </template>

                    {{-- True / False --}}
                    <template x-if="type === 'true_false'">
                        <fieldset>
                            <legend class="form-label">Which is correct?</legend>
                            <div class="mt-3 grid grid-cols-2 gap-3">
                                @foreach (['true' => 'True', 'false' => 'False'] as $value => $label)
                                    <label class="relative flex cursor-pointer flex-col items-center justify-center gap-2 rounded-xl border-2 border-slate-200 p-6 transition hover:border-primary/40 has-[:checked]:border-primary has-[:checked]:bg-primary/5 has-[:checked]:ring-2 has-[:checked]:ring-primary has-[:focus-visible]:ring-4 has-[:focus-visible]:ring-primary/20">
                                        <input type="radio" name="correct" value="{{ $value }}" x-model="tf" class="sr-only">
                                        <span class="flex h-10 w-10 items-center justify-center rounded-full transition" :class="tf === '{{ $value }}' ? 'bg-primary text-white' : 'bg-slate-100 text-slate-300'">
                                            <x-icon name="check-circle" class="h-6 w-6" />
                                        </span>
                                        <span class="font-display text-lg font-semibold text-ink">{{ $label }}</span>
                                        <span x-show="tf === '{{ $value }}'" class="text-xs font-semibold text-primary">Correct answer</span>
                                    </label>
                                @endforeach
                            </div>
                            @error('correct')<p class="mt-2 text-sm text-danger">{{ $message }}</p>@enderror
                        </fieldset>
                    </template>

                    {{-- Fill in the blank --}}
                    <template x-if="type === 'fill_blank'">
                        <div class="space-y-4">
                            <p x-show="err('blanks')" x-text="err('blanks')" class="text-sm text-danger" role="alert"></p>
                            <div x-show="blanksChanged && blankCount > 0" class="alert-warning" role="status" style="display: none">
                                <x-icon name="clock" class="h-5 w-5 shrink-0" />
                                <span>Blanks changed. Check each blank's answers: they are kept in order (first box, second box, ...), not moved with the text.</span>
                            </div>
                            <template x-if="blankCount === 0">
                                <div class="rounded-xl border border-dashed border-slate-200 p-6 text-center text-sm text-slate-500">
                                    Add ___ to the question to create a blank. A box for its accepted answers will appear here.
                                </div>
                            </template>
                            <template x-for="i in blankIndexes" :key="i">
                                <div class="rounded-xl border border-slate-200 p-4">
                                    <label class="form-label" :for="`blank-${i}`">Blank <span class="text-secondary" x-text="circled(i)"></span> accepted answers</label>
                                    <textarea :id="`blank-${i}`" :name="`blanks[${i}]`" x-model="blanks[i]" rows="3" class="form-input" placeholder="One answer per line"></textarea>
                                    <p class="form-hint">Capital letters, extra spaces and a final full stop or comma are ignored.</p>
                                    <p x-show="err(`blanks.${i}`)" x-text="err(`blanks.${i}`)" class="mt-1 text-sm text-danger"></p>
                                </div>
                            </template>

                            <details class="group rounded-xl bg-slate-50 p-4" @if ($tolerance !== null && $tolerance !== '') open @endif>
                                <summary class="flex cursor-pointer list-none items-center justify-between gap-3 rounded text-sm font-semibold text-ink focus:outline-none focus-visible:ring-4 focus-visible:ring-primary/20 [&::-webkit-details-marker]:hidden">
                                    Numeric answer
                                    <x-icon name="chevron-down" class="h-4 w-4 text-slate-400 transition group-open:rotate-180" />
                                </summary>
                                <div class="mt-3">
                                    <label class="form-label" for="numeric_tolerance">Accept answers within ±</label>
                                    <input id="numeric_tolerance" name="numeric_tolerance" type="number" step="any" min="0" value="{{ $tolerance }}" class="form-input sm:max-w-[12rem]" placeholder="Exact match">
                                    <p class="form-hint">For number answers. For example, 0.5 accepts 9.5 to 10.5 when the answer is 10. Leave blank for an exact match.</p>
                                    @error('numeric_tolerance')<p class="mt-1 text-sm text-danger">{{ $message }}</p>@enderror
                                </div>
                            </details>
                        </div>
                    </template>
                </div>
            </div>

            {{-- 4. Marks and explanation --}}
            <div class="card">
                <div class="card-head"><h2 class="font-display text-base font-semibold text-ink">Marks and explanation</h2></div>
                <div class="space-y-5 p-6">
                    <div>
                        <label class="form-label" for="marks">Marks</label>
                        <input id="marks" name="marks" type="number" inputmode="numeric" min="1" max="100" required value="{{ old('marks', $q?->marks ?? 1) }}" class="form-input max-w-[8rem]">
                        @error('marks')<p class="mt-1 text-sm text-danger">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="form-label" for="explanation">Explanation</label>
                        <textarea id="explanation" name="explanation" rows="3" maxlength="5000" class="form-input" placeholder="Optional">{{ old('explanation', $q?->explanation) }}</textarea>
                        <p class="form-hint">Shown with the correct answers, if students are allowed to see them.</p>
                        @error('explanation')<p class="mt-1 text-sm text-danger">{{ $message }}</p>@enderror
                    </div>
                </div>
            </div>

            {{-- 5. Sticky footer --}}
            <div class="sticky bottom-0 z-10 flex items-center justify-end gap-3 rounded-t-xl border-t border-slate-100 bg-white/90 px-4 py-3 backdrop-blur">
                <a href="{{ $quizUrl }}" class="btn-secondary">Cancel</a>
                <button class="btn-primary">Save question</button>
            </div>
        </form>
    </div>
</x-app-layout>
