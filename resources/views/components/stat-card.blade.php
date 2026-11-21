@props(['label', 'value', 'icon' => 'sparkles', 'tone' => 'sky', 'href' => null, 'hint' => null])
@php
// Soft tinted box with a solid icon square.
$tones = [
    'sky' => ['bg-primary/[0.08]', 'tile-sky'],
    'amber' => ['bg-secondary/[0.10]', 'tile-amber'],
    'violet' => ['bg-accent/[0.09]', 'tile-violet'],
    'teal' => ['bg-success/[0.09]', 'tile-teal'],
    'rose' => ['bg-danger/[0.08]', 'tile-rose'],
    'fuchsia' => ['bg-pink-500/[0.09]', 'tile-fuchsia'],
];
[$bg, $tile] = $tones[$tone] ?? $tones['sky'];
$box = "group flex items-center gap-4 rounded-2xl p-5 $bg".($href ? ' transition duration-300 hover:-translate-y-1 hover:shadow-lift' : '');
@endphp
@if ($href)<a href="{{ $href }}" class="{{ $box }}">@else<div class="{{ $box }}">@endif
    <span class="{{ $tile }} h-14 w-14 rounded-xl shadow-sm"><x-icon :name="$icon" class="h-7 w-7" /></span>
    <span class="min-w-0">
        <span class="block font-display text-3xl font-bold leading-none text-ink">{{ $value }}</span>
        <span class="mt-1.5 block text-sm font-medium text-slate-600">{{ $label }}</span>
        @if ($hint)<span class="block text-xs text-slate-400">{{ $hint }}</span>@endif
    </span>
@if ($href)</a>@else</div>@endif
