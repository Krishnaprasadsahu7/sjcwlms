@props(['label', 'value', 'icon' => 'sparkles', 'tone' => 'violet', 'href' => null, 'hint' => null])
@php
$tones = [
    'violet' => ['tile-violet', 'bg-violet-500/10'],
    'teal' => ['tile-teal', 'bg-teal-500/10'],
    'amber' => ['tile-amber', 'bg-amber-500/10'],
    'rose' => ['tile-rose', 'bg-rose-500/10'],
    'sky' => ['tile-sky', 'bg-sky-500/10'],
    'fuchsia' => ['tile-fuchsia', 'bg-fuchsia-500/10'],
];
[$tile, $blob] = $tones[$tone] ?? $tones['violet'];
$box = 'card group relative overflow-hidden p-5'.($href ? ' transition duration-300 hover:-translate-y-1 hover:shadow-xl' : '');
@endphp
@if ($href)<a href="{{ $href }}" class="{{ $box }}">@else<div class="{{ $box }}">@endif
    <span class="pointer-events-none absolute -right-8 -top-8 h-28 w-28 rounded-full {{ $blob }} transition duration-500 group-hover:scale-125"></span>
    <span class="relative flex items-start justify-between">
        <span>
            <span class="block text-sm font-medium text-slate-500">{{ $label }}</span>
            <span class="mt-2 block font-display text-4xl font-semibold tracking-tight text-slate-900">{{ $value }}</span>
            @if ($hint)<span class="mt-1 block text-xs text-slate-400">{{ $hint }}</span>@endif
        </span>
        <span class="{{ $tile }} h-12 w-12"><x-icon :name="$icon" class="h-6 w-6" /></span>
    </span>
@if ($href)</a>@else</div>@endif
