@props(['items' => []])
<nav class="flex items-center gap-1.5 text-sm" aria-label="Breadcrumb">
    @foreach ($items as $i => $item)
        @if ($i > 0)<span class="text-slate-300">/</span>@endif
        <span class="{{ $loop->last ? 'font-semibold text-slate-900' : 'text-slate-500' }} truncate">{{ $item }}</span>
    @endforeach
</nav>
