@props(['icon' => 'sparkles', 'title', 'text' => null])
<div class="flex flex-col items-center justify-center px-6 py-14 text-center">
    <span class="relative flex h-20 w-20 items-center justify-center">
        <span class="dots absolute inset-0 rounded-full opacity-60"></span>
        <span class="relative flex h-14 w-14 items-center justify-center rounded-2xl bg-primary/10 text-primary"><x-icon :name="$icon" class="h-7 w-7" /></span>
    </span>
    <p class="mt-4 font-display text-lg font-semibold text-ink">{{ $title }}</p>
    @if ($text)<p class="mt-1 max-w-sm text-sm text-slate-500">{{ $text }}</p>@endif
    {{ $slot }}
</div>
