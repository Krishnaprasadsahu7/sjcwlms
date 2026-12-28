@props(['course'])
@php
    // A card of the public home page. Expects the relations and counts PublicCatalogue loads.
    $department = $course->department;
    // Staff have no student course page: they go to their own dashboard.
    $href = auth()->check() && auth()->user()->role !== \App\Enums\Role::Student
        ? route('dashboard')
        : route('student.courses.show', $course);
    // Only teachers still in the course's department.
    $teachers = $course->faculty->where('department_id', $course->department_id)->pluck('name');
    $isNew = $course->published_at?->gte(now()->subDays(\App\Services\PublicCatalogue::NEW_DAYS));
    $minutes = (int) round(((int) $course->video_seconds) / 60);
    $length = $minutes >= 60
        ? intdiv($minutes, 60).' h'.($minutes % 60 ? ' '.($minutes % 60).' m' : '')
        : $minutes.' m';
    $gradient = ['from-primary to-accent', 'from-accent to-primary', 'from-secondary to-accent', 'from-success to-primary'][$department->id % 4];
@endphp
<article {{ $attributes->merge(['class' => 'card group relative flex min-w-0 flex-col overflow-hidden transition duration-300 hover:-translate-y-1 hover:shadow-lift focus-within:ring-4 focus-within:ring-primary/25']) }}>
    <div class="relative aspect-video overflow-hidden bg-gradient-to-br {{ $gradient }}">
        @if ($course->cover_path)
            <img src="{{ \App\Support\PublicMedia::url($course->cover_path) }}" alt="" class="absolute inset-0 h-full w-full object-cover transition duration-500 group-hover:scale-105" loading="lazy">
        @else
            <span class="dots-light absolute inset-0 opacity-40" aria-hidden="true"></span>
            <span class="absolute -bottom-10 -right-8 h-32 w-32 rounded-full bg-white/10" aria-hidden="true"></span>
            <span class="absolute inset-0 flex items-center justify-center font-display text-4xl font-bold tracking-wide text-white/90" aria-hidden="true">{{ $department->initials() }}</span>
        @endif
        @if ($isNew)
            <span class="badge absolute left-3 top-3 bg-white text-success shadow">NEW · {{ $course->published_at->isToday() ? 'today' : $course->published_at->diffForHumans() }}</span>
        @endif
    </div>
    <div class="flex flex-1 flex-col p-4">
        <h3 class="break-words text-base font-semibold leading-snug">
            <a href="{{ $href }}" class="after:absolute after:inset-0 group-hover:text-primary focus:outline-none">{{ $course->title }}</a>
        </h3>
        <p class="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-xs font-medium text-slate-500">
            <span class="inline-flex items-center gap-1.5"><x-icon name="book" class="h-4 w-4" /> {{ $course->lessons_count }} {{ \Illuminate\Support\Str::plural('lesson', $course->lessons_count) }}</span>
            @if ($minutes > 0)
                <span class="inline-flex items-center gap-1.5"><x-icon name="clock" class="h-4 w-4" /> {{ $length }}</span>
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
