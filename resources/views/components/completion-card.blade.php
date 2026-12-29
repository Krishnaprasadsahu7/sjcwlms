{{-- A course that needs no final quiz: the lessons (and the lesson quizzes the certificate needs) complete it. --}}
@props(['course', 'enrollment', 'done' => 0, 'total' => 0, 'certificateLesson' => null, 'gateLesson' => null])
@php
    // Every lesson done but completion held up by an unpassed lesson quiz, or the certificate lesson quiz left.
    $blocker = $enrollment->completed_lessons_at === null ? ($done >= $total ? $gateLesson : null) : $certificateLesson;
@endphp
@php
    $passed = $enrollment->passed_at !== null;
    // Past the end date nothing is left to do; a pass stays a pass.
    $ended = ! $passed && $course->hasEnded();
    if ($passed) {
        $score = \App\Services\Quiz\LessonQuizScore::for($enrollment);
        $certificate = \App\Models\Certificate::active()->where('user_id', $enrollment->user_id)->where('course_id', $enrollment->course_id)->latest('id')->first();
        // Pending only while one may still be issued: a revoked certificate stays revoked until a reset.
        $awaitingCertificate = $certificate === null && \App\Models\Enrollment::whereKey($enrollment->id)->awaitingCertificate()->exists();
    }
@endphp
<div {{ $attributes->merge(['class' => 'card']) }}>
    <div class="card-head">
        <div class="flex items-center gap-3">
            <span class="tile-violet h-10 w-10"><x-icon name="award" class="h-5 w-5" /></span>
            <h2 class="section-title">Completing the course</h2>
        </div>
    </div>

    <div class="card-body space-y-4">
        @unless ($ended)
            <p class="text-sm text-slate-600">No final quiz: finish all lessons to complete this course.</p>
        @endunless

        <div class="rounded-xl border border-slate-100 bg-slate-50/60 p-4">
            <div class="flex items-start gap-4">
                @if ($passed)
                    <span class="tile-teal tile h-12 w-12 rounded-xl"><x-icon name="award" class="h-6 w-6" /></span>
                    <div class="min-w-0">
                        <p class="font-display text-base font-semibold text-ink">Course complete</p>
                        <p class="mt-0.5 text-sm text-slate-500">{{ $score ? 'Lesson quizzes: '.$score->obtained.' out of '.$score->total.' marks ('.$score->percent().'%)' : 'Completed on '.$enrollment->passed_at->format('j M Y') }}</p>
                    </div>
                @elseif ($ended)
                    <span class="tile bg-slate-100 text-slate-400 h-12 w-12 rounded-xl"><x-icon name="lock" class="h-6 w-6" /></span>
                    <div class="min-w-0">
                        <p class="font-display text-base font-semibold text-ink">Course ended</p>
                        <p class="mt-0.5 text-sm text-slate-500">{{ $done }}/{{ $total }} {{ \Illuminate\Support\Str::plural('lesson', $total) }} done</p>
                    </div>
                @elseif ($blocker)
                    <span class="tile bg-slate-100 text-slate-400 h-12 w-12 rounded-xl"><x-icon name="lock" class="h-6 w-6" /></span>
                    <div class="min-w-0">
                        <p class="font-display text-base font-semibold text-ink">One step left</p>
                        <p class="mt-0.5 text-sm text-slate-500">Pass the quiz in <a href="{{ route('student.lessons.show', $blocker) }}" class="link-action">“{{ $blocker->title }}”</a> to complete this course.</p>
                    </div>
                @else
                    <span class="tile bg-slate-100 text-slate-400 h-12 w-12 rounded-xl"><x-icon name="clock" class="h-6 w-6" /></span>
                    <div class="min-w-0">
                        <p class="font-display text-base font-semibold text-ink">In progress</p>
                        <p class="mt-0.5 text-sm text-slate-500">{{ $done }}/{{ $total }} {{ \Illuminate\Support\Str::plural('lesson', $total) }} done</p>
                    </div>
                @endif
            </div>

            @if ($passed)
                @if ($certificate)
                    <div class="mt-4 flex flex-wrap items-center gap-2">
                        <a href="{{ route('student.certificates.download', $certificate) }}" class="btn-primary btn-sm"><x-icon name="download" class="h-4 w-4" /> Download certificate</a>
                    </div>
                @elseif ($certificateLesson)
                    <p class="mt-3 flex items-center gap-2 text-sm text-slate-500"><x-icon name="lock" class="h-4 w-4 shrink-0 text-secondary" /> <span>Pass the quiz in <a href="{{ route('student.lessons.show', $certificateLesson) }}" class="link-action">“{{ $certificateLesson->title }}”</a> to get your certificate.</span></p>
                @endif
                @if ($awaitingCertificate)
                    <p class="mt-3 flex items-center gap-2 text-sm text-slate-500"><x-icon name="clock" class="h-4 w-4 text-secondary" /> Certificate pending. It will appear in <a href="{{ route('student.certificates.index') }}" class="link-action">My certificates</a> automatically.</p>
                @endif
            @endif
        </div>
    </div>
</div>
