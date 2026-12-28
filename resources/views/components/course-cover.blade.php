@props(['course', 'imageClass' => ''])
@php
    // The cover, or a gradient with the department's initials; used by the public cards and course page.
    $department = $course->department;
    $gradient = ['from-primary to-accent', 'from-accent to-primary', 'from-secondary to-accent', 'from-success to-primary'][$department->id % 4];
@endphp
<div {{ $attributes->merge(['class' => "relative aspect-video overflow-hidden bg-gradient-to-br $gradient"]) }}>
    @if ($course->cover_path)
        <img src="{{ \App\Support\PublicMedia::url($course->cover_path) }}" alt="" class="absolute inset-0 h-full w-full object-cover {{ $imageClass }}" loading="lazy">
    @else
        <span class="dots-light absolute inset-0 opacity-40" aria-hidden="true"></span>
        <span class="absolute -bottom-10 -right-8 h-32 w-32 rounded-full bg-white/10" aria-hidden="true"></span>
        <span class="absolute inset-0 flex items-center justify-center font-display text-4xl font-bold tracking-wide text-white/90" aria-hidden="true">{{ $department->initials() }}</span>
    @endif
    {{ $slot }}
</div>
