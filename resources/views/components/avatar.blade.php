@props(['name', 'size' => 'h-9 w-9 text-xs'])
@php
$initials = \Illuminate\Support\Str::of($name)->explode(' ')->filter()->take(2)->map(fn ($p) => mb_strtoupper(mb_substr($p, 0, 1)))->implode('');
$palette = [
    'from-violet-500 to-indigo-600',
    'from-pink-500 to-rose-600',
    'from-teal-400 to-emerald-600',
    'from-amber-400 to-orange-500',
    'from-sky-400 to-blue-600',
    'from-fuchsia-500 to-purple-600',
];
$gradient = $palette[abs(crc32($name)) % count($palette)];
@endphp
<span {{ $attributes->merge(['class' => "flex shrink-0 items-center justify-center rounded-full bg-gradient-to-br $gradient font-semibold text-white shadow-sm ring-2 ring-white $size"]) }}>{{ $initials }}</span>
