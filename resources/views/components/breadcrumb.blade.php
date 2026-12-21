@props(['items' => []])
{{-- Only used in the app header, so with custom header colours it follows header_fg. --}}
@php($customHeader = \App\Support\Appearance\Appearance::customHeader())
<nav class="flex items-center gap-1.5 text-sm" aria-label="Breadcrumb">
    @foreach ($items as $i => $item)
        @if ($i > 0)<span class="{{ $customHeader ? 'text-header-fg/40' : 'text-slate-300' }}">/</span>@endif
        <span class="{{ $loop->last ? 'font-semibold '.($customHeader ? 'text-header-fg' : 'text-slate-900') : ($customHeader ? 'text-header-fg/70' : 'text-slate-500') }} truncate">{{ $item }}</span>
    @endforeach
</nav>
