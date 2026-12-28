@props(['department', 'size' => 'h-6 w-6 rounded-md text-[10px]'])
@php
    // The department's logo, or its initials on a theme colour that stays the same for that department.
    $tone = ['bg-primary', 'bg-accent', 'bg-secondary', 'bg-success'][$department->id % 4];
@endphp
@if ($department->logo_path)
    <img src="{{ \App\Support\PublicMedia::url($department->logo_path) }}" alt="" {{ $attributes->merge(['class' => "shrink-0 bg-white object-contain $size"]) }} loading="lazy">
@else
    <span aria-hidden="true" {{ $attributes->merge(['class' => "flex shrink-0 items-center justify-center font-display font-bold text-white $tone $size"]) }}>{{ $department->initials() }}</span>
@endif
