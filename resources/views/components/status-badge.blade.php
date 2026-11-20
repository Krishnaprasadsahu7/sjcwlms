@props(['status'])
@php
$value = $status instanceof \BackedEnum ? $status->value : (string) $status;
$class = match ($value) {
    'active' => 'badge-success',
    'pending' => 'badge-warning',
    'disabled', 'inactive' => 'badge-neutral',
    default => 'badge-neutral',
};
@endphp
<span class="{{ $class }}"><span class="h-1.5 w-1.5 rounded-full bg-current"></span>{{ ucfirst($value) }}</span>
