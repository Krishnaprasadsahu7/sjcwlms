@php
    [$stateClass, $stateLabel] = [
        'no_dates' => ['badge-neutral', 'No dates'],
        'not_started' => ['badge-primary', 'Not started'],
        'running' => ['badge-success', 'Running'],
        'ended' => ['badge-warning', 'Ended'],
    ][$course->dateState()];
@endphp
<span class="inline-flex flex-wrap items-center gap-2">
    <span class="{{ $stateClass }}">{{ $stateLabel }}</span>
    @if ($course->starts_on || $course->ends_on)
        <span class="text-sm text-slate-500">{{ $course->starts_on?->format('d M Y') }} – {{ $course->ends_on?->format('d M Y') }}</span>
    @endif
</span>
