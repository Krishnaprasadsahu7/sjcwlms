@props(['url'])
@php
    // Branded header: the live light-background logo (emails are white), else the college name.
    // The colour is re-checked as #RRGGBB here; only a validated hex ever reaches the style attribute.
    $appearance = \App\Support\Appearance\Appearance::live();
    // The live version's name, like the logo (never a stale college_name setting in a queue worker).
    $collegeName = (string) $appearance['identity']['college_name'];
    $rule = \App\Support\Appearance\AppearanceDefaults::hex($appearance['colours']['primary'] ?? null)
        ?? \App\Support\Appearance\AppearanceDefaults::DEFAULT_COLOURS['primary'];
    $logo = $appearance['identity']['logo_light'] ?? null;
    $logoUrl = is_string($logo) && preg_match('/^[0-9a-f-]{36}\.png$/D', $logo)
        ? route('branding.show', $logo, true)
        : null;
@endphp
<tr>
<td class="header" style="border-bottom: 3px solid {{ $rule }};">
<a href="{{ $url }}" style="display: inline-block;">
@if ($logoUrl)
<img src="{{ $logoUrl }}" alt="{{ $collegeName }}" style="border: 0; display: block; height: auto; max-height: 64px; max-width: 280px;">
@else
{{ $collegeName }}
@endif
</a>
</td>
</tr>
