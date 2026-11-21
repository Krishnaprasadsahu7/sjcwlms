@props(['icon' => 'sparkles', 'title', 'text' => null])
<div class="flex flex-col items-center justify-center px-6 py-14 text-center">
    <span class="relative">
        <span class="absolute inset-0 -m-3 rounded-full bg-gradient-to-br from-violet-200/60 to-fuchsia-200/60 blur-xl"></span>
        <span class="tile-fuchsia relative h-14 w-14 rounded-2xl"><x-icon :name="$icon" class="h-7 w-7" /></span>
    </span>
    <p class="mt-5 font-display text-lg font-semibold text-slate-900">{{ $title }}</p>
    @if ($text)<p class="mt-1 max-w-sm text-sm text-slate-500">{{ $text }}</p>@endif
    {{ $slot }}
</div>
