@props(['course'])
@php
    // A card of the public home page. Expects the relations and counts PublicCatalogue loads.
    $department = $course->department;
    // Guests and students see the course page; staff go to their own dashboard.
    $href = auth()->check() && auth()->user()->role !== \App\Enums\Role::Student
        ? route('dashboard')
        : route('courses.preview', $course);
    // Only teachers still in the course's department.
    $teachers = $course->faculty->where('department_id', $course->department_id)->pluck('name');
    $isNew = $course->published_at?->gte(now()->subDays(\App\Services\PublicCatalogue::NEW_DAYS));
    $seconds = (int) $course->video_seconds;
@endphp
<article {{ $attributes->merge(['class' => 'card group relative flex min-w-0 flex-col overflow-hidden transition duration-300 hover:-translate-y-1 hover:shadow-lift focus-within:ring-4 focus-within:ring-primary/25']) }}>
    <x-course-cover :course="$course" image-class="transition duration-500 group-hover:scale-105">
        @if ($isNew)
            <span class="badge absolute left-3 top-3 bg-white text-success shadow">NEW · {{ $course->published_at->isToday() ? 'today' : $course->published_at->diffForHumans() }}</span>
        @endif
    </x-course-cover>
    <div class="flex flex-1 flex-col p-4">
        <h3 class="break-words text-base font-semibold leading-snug">
            <a href="{{ $href }}" class="after:absolute after:inset-0 group-hover:text-primary focus:outline-none">{{ $course->title }}</a>
        </h3>
        <p class="mt-2 flex flex-wrap items-center gap-x-4 gap-y-1 text-xs font-medium text-slate-500">
            @switch ($course->dateState())
                @case('ended')
                    <span class="badge-neutral">Closed</span>
                    @break
                @case('not_started')
                    <span class="badge-neutral">Starts {{ $course->starts_on->format('d M Y') }}</span>
                    @break
            @endswitch
            <span class="inline-flex items-center gap-1.5"><x-icon name="book" class="h-4 w-4" /> {{ $course->lessons_count }} {{ \Illuminate\Support\Str::plural('lesson', $course->lessons_count) }}</span>
            @if ($seconds >= 30)
                <span class="inline-flex items-center gap-1.5"><x-icon name="clock" class="h-4 w-4" /> {{ \App\Support\Duration::total($seconds) }}</span>
            @endif
        </p>
        <div class="mt-auto flex items-start gap-2 pt-4">
            <x-department-mark :department="$department" />
            <p class="min-w-0 break-words text-xs leading-6 text-slate-500">
                <span class="font-semibold text-slate-700">{{ $department->name }}</span>
                @if ($teachers->isNotEmpty())
                    <span class="block leading-5">{{ $teachers->take(2)->implode(', ') }}{{ $teachers->count() > 2 ? ' +'.($teachers->count() - 2) : '' }}</span>
                @endif
            </p>
        </div>
    </div>
</article>
