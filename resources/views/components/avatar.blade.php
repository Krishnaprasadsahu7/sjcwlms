@props(['name', 'size' => 'h-9 w-9 text-xs'])
@php($initials = \Illuminate\Support\Str::of($name)->explode(' ')->filter()->take(2)->map(fn ($p) => mb_strtoupper(mb_substr($p, 0, 1)))->implode(''))
<span {{ $attributes->merge(['class' => "flex shrink-0 items-center justify-center rounded-full bg-primary/10 font-semibold text-primary $size"]) }}>{{ $initials }}</span>
