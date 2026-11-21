@props(['percent', 'passed'])
@php
    // A 120 px donut: success stroke when passed, warning otherwise, percent in the middle.
    $percent = (int) $percent;
    $radius = 52;
    $circumference = 2 * M_PI * $radius;
    $offset = $circumference * (1 - max(0, min(100, $percent)) / 100);
@endphp
<div {{ $attributes->merge(['class' => 'relative h-[120px] w-[120px] shrink-0']) }}>
    <svg viewBox="0 0 120 120" class="h-full w-full -rotate-90" aria-hidden="true">
        <circle cx="60" cy="60" r="{{ $radius }}" fill="none" stroke-width="10" class="stroke-slate-100" />
        <circle cx="60" cy="60" r="{{ $radius }}" fill="none" stroke-width="10" stroke-linecap="round"
                class="{{ $passed ? 'stroke-success' : 'stroke-warning' }}"
                stroke-dasharray="{{ round($circumference, 2) }}" stroke-dashoffset="{{ round($offset, 2) }}" />
    </svg>
    <span class="absolute inset-0 flex items-center justify-center font-display text-3xl font-bold text-ink">{{ $percent }}%</span>
</div>
