@props(['status'])
@php
$value = $status instanceof \BackedEnum ? $status->value : (string) $status;
$class = match ($value) {
    'active', 'published' => 'badge-success',
    'pending', 'archived' => 'badge-warning',
    'disabled', 'inactive', 'draft' => 'badge-neutral',
    default => 'badge-neutral',
};
@endphp
<span class="{{ $class }}"><span class="h-1.5 w-1.5 rounded-full bg-current"></span>{{ ucfirst($value) }}</span>
