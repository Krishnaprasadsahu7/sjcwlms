@php
    use App\Enums\CourseStatus;

    $count = $questions->count();
    $perAttempt = $course->questions_per_attempt;
    $perAttemptValue = $perAttempt && $perAttempt < $count ? "$perAttempt of $count" : 'All';
    $studentsGet = $perAttempt && $perAttempt < $count ? "Students get $perAttempt of $count questions" : null;
    $canSetRequired = Gate::allows('manageQuizRules', $course);
    $required = $course->requiresFinalQuiz();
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

        @if ($required && $course->status === CourseStatus::Published && $count === 0)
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
            <div class="space-y-6 xl:sticky xl:top-24">
                {{-- The switch: a form only for department admins and super admins. --}}
                <div class="card">
                    <div class="card-head"><h2 class="font-display text-base font-semibold text-ink">Completing the course</h2></div>
                    @if ($canSetRequired)
                        <form method="POST" action="{{ route('admin.courses.quiz.final', $course) }}">
                            @csrf
                            @method('PUT')
                    @endif
                    <div class="space-y-4 p-6">
                        <div>
                            @if ($canSetRequired)<input type="hidden" name="final_quiz_required" value="0">@endif
                            <label class="flex items-start justify-between gap-4 {{ $canSetRequired ? 'cursor-pointer' : '' }}">
                                <span>
                                    <span class="form-label">Final quiz needed to complete the course</span>
                                    <span class="form-hint block">{{ $required ? 'Students must pass this quiz for the course to count as passed and for the certificate.' : 'Off: students complete the course by finishing its lessons (and the lesson quizzes the certificate needs). The questions here are kept.' }}</span>
                                </span>
                                <span class="relative mt-0.5 inline-flex shrink-0 {{ $canSetRequired ? '' : 'opacity-60' }}">
                                    <input type="checkbox" name="final_quiz_required" value="1" class="peer sr-only" role="switch" @checked($required) @disabled(! $canSetRequired)>
                                    <span class="h-6 w-11 rounded-full bg-slate-200 transition peer-checked:bg-primary peer-focus-visible:ring-4 peer-focus-visible:ring-primary/20"></span>
                                    <span class="pointer-events-none absolute start-0.5 top-0.5 h-5 w-5 rounded-full bg-white shadow transition peer-checked:translate-x-5"></span>
                                </span>
                            </label>
                            @error('final_quiz_required')<p class="mt-1 text-sm text-danger">{{ $message }}</p>@enderror
                        </div>
                        @unless ($canSetRequired)
                            <p class="text-sm font-medium text-slate-600">Set by your department admin</p>
                        @endunless
                    </div>
                    @if ($canSetRequired)
                            <div class="rounded-b-2xl border-t border-slate-100 bg-slate-50 px-6 py-4">
                                <button class="btn-primary w-full">Save</button>
                            </div>
                        </form>
                    @endif
                </div>

                @include('admin.quiz._settings', [
                    'action' => route('admin.courses.quiz.update', $course),
                    'values' => $course->only(['pass_percent', 'questions_per_attempt', 'shuffle', 'time_limit_minutes', 'max_attempts', 'cooldown_hours', 'show_answers']),
                    'passPlaceholder' => 'Department default: '.$course->department->default_pass_percent.'%',
                ])
            </div>

            <div class="min-w-0 space-y-6">
                @include('admin.quiz._import', ['action' => route('admin.courses.questions.import', $course)])

                @include('admin.quiz._questions', [
                    'createUrl' => route('admin.courses.questions.create', $course),
                    'reorderUrl' => route('admin.courses.questions.reorder', $course),
                ])
            </div>
        </div>
    </div>
</x-app-layout>
