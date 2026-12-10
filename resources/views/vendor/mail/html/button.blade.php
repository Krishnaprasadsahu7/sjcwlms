@props([
    'url',
    'color' => 'primary',
    'align' => 'center',
])
@php
    // Button colours come from the live appearance (validated #RRGGBB only):
    // error -> danger, success -> success, anything else -> primary. Text is primary_fg.
    $colours = \App\Support\Appearance\Appearance::live()['colours'] ?? [];
    $defaults = \App\Support\Appearance\AppearanceDefaults::DEFAULT_COLOURS;
    $hex = fn (string $key) => \App\Support\Appearance\AppearanceDefaults::hex($colours[$key] ?? null) ?? $defaults[$key];
    $key = match ($color) {
        'error', 'red' => 'danger',
        'success', 'green' => 'success',
        default => 'primary',
    };
    $bg = $hex($key);
    $fg = $key === 'primary' ? $hex('primary_fg') : '#FFFFFF';
    $style = "background-color: {$bg}; border-bottom: 8px solid {$bg}; border-left: 18px solid {$bg}; border-right: 18px solid {$bg}; border-top: 8px solid {$bg}; color: {$fg};";
@endphp
<table class="action" align="{{ $align }}" width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td align="{{ $align }}">
<table width="100%" border="0" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td align="{{ $align }}">
<table border="0" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td>
<a href="{{ $url }}" class="button button-{{ $color }}" style="{{ $style }}" target="_blank" rel="noopener">{!! $slot !!}</a>
</td>
</tr>
</table>
</td>
</tr>
</table>
</td>
</tr>
</table>
