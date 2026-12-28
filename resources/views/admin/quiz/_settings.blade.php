{{-- Settings of a course or lesson quiz. $values uses the form's field names. --}}
@php
    use App\Enums\ShowAnswers;

    $showAnswers = old('show_answers', $values['show_answers']?->value ?? ShowAnswers::AfterPass->value);
    $answerChoices = [
        ShowAnswers::Never->value => ['Never', 'Students only see their score.'],
        ShowAnswers::AfterAttempt->value => ['After every attempt', 'Answers and explanations show after each submission.'],
        ShowAnswers::AfterPass->value => ['Only after passing', 'Answers stay hidden until the student passes.'],
    ];
@endphp
<form method="POST" action="{{ $action }}" class="card {{ $formClass ?? '' }}" novalidate>
    @csrf
    @method('PUT')
    <div class="card-head"><h2 class="font-display text-base font-semibold text-ink">Quiz settings</h2></div>
    <div class="space-y-6 p-6">
        <fieldset class="space-y-3">
            <legend class="text-xs font-semibold uppercase tracking-wide text-slate-400">Passing</legend>
            <div>
                <label class="form-label" for="pass_percent">Pass mark (%)</label>
                <input id="pass_percent" name="pass_percent" type="number" inputmode="numeric" min="1" max="100" value="{{ old('pass_percent', $values['pass_percent']) }}" class="form-input" placeholder="{{ $passPlaceholder }}">
                @error('pass_percent')<p class="mt-1 text-sm text-danger">{{ $message }}</p>@enderror
            </div>
        </fieldset>

        <fieldset class="space-y-3">
            <legend class="text-xs font-semibold uppercase tracking-wide text-slate-400">Questions</legend>
            <div>
                <label class="form-label" for="questions_per_attempt">Questions per attempt</label>
                <input id="questions_per_attempt" name="questions_per_attempt" type="number" inputmode="numeric" min="1" max="1000" value="{{ old('questions_per_attempt', $values['questions_per_attempt']) }}" class="form-input" placeholder="All questions">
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
                    <input type="checkbox" name="shuffle" value="1" class="peer sr-only" role="switch" @checked(old('shuffle', $values['shuffle']))>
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
                    <input id="max_attempts" name="max_attempts" type="number" inputmode="numeric" min="1" max="100" value="{{ old('max_attempts', $values['max_attempts']) }}" class="form-input" placeholder="Unlimited">
                </div>
                <div>
                    <label class="form-label" for="cooldown_hours">Cooldown (hours)</label>
                    <input id="cooldown_hours" name="cooldown_hours" type="number" inputmode="numeric" min="1" max="720" value="{{ old('cooldown_hours', $values['cooldown_hours']) }}" class="form-input" placeholder="None">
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
                <input id="time_limit_minutes" name="time_limit_minutes" type="number" inputmode="numeric" min="1" max="600" value="{{ old('time_limit_minutes', $values['time_limit_minutes']) }}" class="form-input" placeholder="No limit">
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
