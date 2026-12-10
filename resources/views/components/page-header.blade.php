@props(['title', 'subtitle' => null])
<div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
    <div class="min-w-0">
        <h1 class="page-title break-words">{{ $title }}</h1>
        @if ($subtitle)<p class="page-subtitle break-words">{{ $subtitle }}</p>@endif
    </div>
    @isset($actions)<div class="flex flex-wrap items-center gap-2">{{ $actions }}</div>@endisset
</div>
