@props(['course', 'enrollment' => null])
@php
    $total = $course->lessons_count ?? $course->lessons()->count();
    $done = $enrollment ? ($enrollment->completed_count ?? $enrollment->completedLessonCount()) : 0;
    $percent = $total > 0 ? (int) floor($done / $total * 100) : 0;
@endphp
<div {{ $attributes->merge(['class' => 'card flex flex-col overflow-hidden']) }}>
    <a href="{{ route('student.courses.show', $course) }}" class="relative flex aspect-video items-center justify-center overflow-hidden bg-gradient-to-br from-primary via-primary to-accent">
        @if ($course->cover_path)
            <img src="{{ \App\Support\PublicMedia::url($course->cover_path) }}" alt="" class="absolute inset-0 h-full w-full object-cover" loading="lazy">
        @else
            <span class="relative flex h-12 w-12 items-center justify-center rounded-full bg-white text-primary shadow-lg ring-8 ring-white/25">
                <svg class="ms-1 h-5 w-5" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M8 5.14v13.72a1 1 0 0 0 1.52.85l11.03-6.86a1 1 0 0 0 0-1.7L9.52 4.29A1 1 0 0 0 8 5.14Z"/></svg>
            </span>
        @endif
    </a>
    <div class="flex flex-1 flex-col p-4">
        <div class="flex flex-wrap items-center gap-2">
            <span class="badge-orange">{{ $course->department->name }}</span>
            <span class="badge-primary">{{ $total }} {{ \Illuminate\Support\Str::plural('lesson', $total) }}</span>
            {{-- An enrolled student's course has ended; to anyone else it is closed to enrolment. --}}
            @switch ($course->dateState())
                @case('ended')
                    <span class="badge-neutral">{{ $enrollment ? 'Ended' : 'Closed' }}</span>
                    @break
                @case('not_started')
                    <span class="badge-neutral">Starts {{ $course->starts_on->format('d M Y') }}</span>
                    @break
            @endswitch
        </div>
        <a href="{{ route('student.courses.show', $course) }}" class="mt-3 font-display text-lg font-semibold text-ink hover:text-primary">{{ $course->title }}</a>

        @if ($enrollment)
            <div class="mt-3 flex items-center gap-3">
                <div class="h-2 flex-1 overflow-hidden rounded-full bg-slate-100"><div class="h-full rounded-full bg-gradient-to-r from-success to-primary" style="width: {{ $percent }}%"></div></div>
                <span class="text-xs font-semibold text-slate-500">{{ $percent }}%</span>
            </div>
        @endif

        <div class="mt-auto pt-4">
            @if ($enrollment)
                <a href="{{ route('student.courses.show', $course) }}" class="btn-primary btn-sm">Continue</a>
            @elseif (! $course->hasEnded())
                <form method="POST" action="{{ route('student.courses.enroll', $course) }}">
                    @csrf
                    <button type="submit" class="btn-orange btn-sm">Enrol</button>
                </form>
            @endif
        </div>
    </div>
</div>
