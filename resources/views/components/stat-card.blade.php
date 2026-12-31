@props(['label', 'value', 'icon' => 'sparkles', 'tone' => 'sky', 'href' => null, 'hint' => null])
@php
// White card with a soft tinted icon chip; links lift gently on hover.
$tones = [
    'sky' => 'bg-primary/10 text-primary',
    'amber' => 'bg-secondary/10 text-secondary',
    'violet' => 'bg-accent/10 text-accent',
    'teal' => 'bg-success/10 text-success',
    'rose' => 'bg-danger/10 text-danger',
    'fuchsia' => 'bg-pink-500/10 text-pink-600',
];
$chip = $tones[$tone] ?? $tones['sky'];
$box = 'group flex items-center gap-4 rounded-2xl border border-slate-100 bg-white p-5 shadow-card'
    .($href ? ' transition duration-300 ease-out hover:-translate-y-0.5 hover:border-primary/20 hover:shadow-lift' : '');
@endphp
@if ($href)<a href="{{ $href }}" class="{{ $box }}">@else<div class="{{ $box }}">@endif
    <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl {{ $chip }} transition duration-300 {{ $href ? 'group-hover:scale-105' : '' }}"><x-icon :name="$icon" class="h-6 w-6" /></span>
    <span class="min-w-0">
        <span class="block font-display text-2xl font-bold leading-tight text-ink">{{ $value }}</span>
        <span class="block text-sm font-medium text-slate-500">{{ $label }}</span>
        @if ($hint)<span class="mt-0.5 block text-xs text-slate-400">{{ $hint }}</span>@endif
    </span>
@if ($href)</a>@else</div>@endif
