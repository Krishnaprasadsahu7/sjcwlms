@props(['label', 'value', 'icon' => 'sparkles', 'tone' => 'primary', 'href' => null])
@php
$tones = [
    'primary' => 'bg-primary/10 text-primary',
    'accent' => 'bg-accent/10 text-accent',
    'warning' => 'bg-warning/10 text-warning',
    'success' => 'bg-success/10 text-success',
];
$box = 'card card-body flex items-center gap-4'.($href ? ' transition hover:-translate-y-0.5 hover:shadow-md' : '');
@endphp
@if ($href)<a href="{{ $href }}" class="{{ $box }}">@else<div class="{{ $box }}">@endif
    <span class="flex h-12 w-12 items-center justify-center rounded-xl {{ $tones[$tone] ?? $tones['primary'] }}">
        <x-icon :name="$icon" class="h-6 w-6" />
    </span>
    <span>
        <span class="block text-sm text-slate-500">{{ $label }}</span>
        <span class="block text-2xl font-semibold tracking-tight text-slate-900">{{ $value }}</span>
    </span>
@if ($href)</a>@else</div>@endif
