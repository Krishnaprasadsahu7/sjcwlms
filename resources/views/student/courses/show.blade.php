{{-- Keep the layout classes in sync with the Appearance preview copy, admin/appearance/preview/course.blade.php. --}}
@php
    $total = $lessons->count();
    $done = $progress->filter(fn ($p) => $p->completed_at)->count();
    $percent = $total > 0 ? (int) floor($done / $total * 100) : 0;
    $next = $enrollment ? $lessons->first(fn ($l) => ! $progress->get($l->id)?->completed_at) : null;
    // A locked next lesson: continue at the lesson whose quiz unlocks it.
    $next = $next ? ($locks[$next->id] ?? $next) : null;
    // Before the start date or after the end date the lessons are closed to an enrolled student.
    $closedMessage = $enrollment ? $course->accessClosedMessage() : null;
@endphp
<x-app-layout>
    <x-slot name="header"><x-breadcrumb :items="['Courses', $course->title]" /></x-slot>
    <div class="space-y-6">
        <x-page-header :title="$course->title" :subtitle="$course->department->name">
            <x-slot name="actions">
                <a href="{{ route('student.courses.index') }}" class="btn-secondary btn-sm"><x-icon name="arrow-left" class="h-4 w-4" /> My courses</a>
                @if (! $enrollment && ! $course->hasEnded())
                    <form method="POST" action="{{ route('student.courses.enroll', $course) }}">
                        @csrf
                        <button type="submit" class="btn-orange">Enrol</button>
                    </form>
                @elseif ($next && ! $closedMessage)
                    <a href="{{ route('student.lessons.show', $next) }}" class="btn-primary">Continue</a>
                @endif
            </x-slot>
        </x-page-header>

        <x-flash class="!mb-0" />

        {{-- Not repeated when a refused enrolment has just flashed the same text. --}}
        @if (! $enrollment && $course->hasEnded() && session('status') !== $course->enrolmentClosedMessage())
            <div class="alert-warning" role="status"><x-icon name="clock" /><span>{{ $course->enrolmentClosedMessage() }}</span></div>
        @endif
        @if ($closedMessage && session('status') !== $closedMessage)
            <div class="alert-warning" role="status"><x-icon name="clock" /><span>{{ $closedMessage }}</span></div>
        @endif

        <div class="grid gap-6 lg:grid-cols-3">
            <div class="min-w-0 space-y-6 lg:col-span-2">
                @if ($course->description)
                    <div class="card"><div class="card-body whitespace-pre-line text-sm text-slate-600">{{ $course->description }}</div></div>
                @endif

                <div class="card">
                    <div class="card-head"><h2 class="section-title">Lessons</h2></div>
                    @if ($lessons->isEmpty())
                        <x-empty-state icon="book" title="No lessons yet" text="Lessons will appear here once they are added." />
                    @else
                        <ul class="divide-y divide-slate-100">
                            @foreach ($lessons as $lesson)
                                @php($p = $progress->get($lesson->id))
                                @php($lockedBy = $locks[$lesson->id] ?? null)
                                <li class="flex items-center gap-3 px-5 py-3">
                                    @if ($p?->completed_at)
                                        <span class="text-success"><x-icon name="check-circle" class="h-5 w-5" /></span>
                                    @elseif ($lockedBy)
                                        <span class="text-slate-400"><x-icon name="lock" class="h-5 w-5" /><span class="sr-only">Locked</span></span>
                                    @else
                                        <span class="text-slate-400"><x-icon name="clock" class="h-5 w-5" /></span>
                                    @endif
                                    <div class="min-w-0 flex-1 break-words">
                                        @if ($enrollment && ! $lockedBy && ! $closedMessage)
                                            <a href="{{ route('student.lessons.show', $lesson) }}" class="link-action">{{ $lesson->title }}</a>
                                        @else
                                            <span class="font-medium {{ $lockedBy ? 'text-slate-500' : 'text-slate-900' }}">{{ $lesson->title }}</span>
                                        @endif
                                        @if ($lockedBy)
                                            <p class="mt-0.5 text-xs text-slate-500">Pass the quiz in “{{ $lockedBy->title }}” to unlock</p>
                                        @endif
                                        @if ($lesson->questions_count > 0)
                                            <div class="mt-1 flex flex-wrap gap-1.5">
                                                @if ($lessonQuizPassed[$lesson->id] ?? false)
                                                    <span class="badge-success"><x-icon name="check-circle" class="h-3.5 w-3.5" /> Quiz passed</span>
                                                @else
                                                    <span class="badge-neutral"><x-icon name="clipboard" class="h-3.5 w-3.5" /> Quiz</span>
                                                @endif
                                                @if ($lesson->quiz_gates_next)
                                                    <span class="badge-neutral">Must pass to move on</span>
                                                @endif
                                                @if ($lesson->quiz_required_for_certificate)
                                                    <span class="badge-neutral">Needed for the certificate</span>
                                                @endif
                                            </div>
                                        @endif
                                    </div>
                                    @if ($enrollment)
                                        @if ($p?->completed_at)
                                            <span class="badge-success">Done</span>
                                        @elseif ($lockedBy)
                                            <span class="badge-neutral">Locked</span>
                                        @elseif ($p && $p->percent_watched > 0)
                                            <span class="badge-primary">{{ (int) $p->percent_watched }}%</span>
                                        @else
                                            <span class="badge-neutral">Not started</span>
                                        @endif
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            </div>

            <div class="min-w-0 space-y-6">
                @if ($enrollment)
                    <div class="card">
                        <div class="card-body">
                            <h2 class="section-title">Your progress</h2>
                            <div class="mt-3 flex items-center gap-3">
                                <div class="h-2 flex-1 overflow-hidden rounded-full bg-slate-100"><div class="h-full rounded-full bg-gradient-to-r from-success to-primary" style="width: {{ $percent }}%"></div></div>
                                <span class="text-xs font-semibold text-slate-500">{{ $percent }}%</span>
                            </div>
                            <p class="mt-2 text-sm text-slate-500">{{ $done }} of {{ $total }} {{ \Illuminate\Support\Str::plural('lesson', $total) }}</p>
                        </div>
                    </div>
                    @if ($course->requiresFinalQuiz())
                        <x-quiz-card :course="$course" :enrollment="$enrollment" :availability="$availability" :done="$done" :total="$total" :certificate-lesson="$certificateLesson" />
                    @else
                        <x-completion-card :course="$course" :enrollment="$enrollment" :done="$done" :total="$total" :certificate-lesson="$certificateLesson" :gate-lesson="$gateLesson" />
                    @endif
                @else
                    <div class="card">
                        <div class="card-body text-sm text-slate-600">
                            <p>{{ $total }} {{ \Illuminate\Support\Str::plural('lesson', $total) }}</p>
                            <p class="mt-1">Enrol to start learning and track your progress.</p>
                        </div>
                    </div>
                @endif
            </div>
        </div>
    </div>
</x-app-layout>
