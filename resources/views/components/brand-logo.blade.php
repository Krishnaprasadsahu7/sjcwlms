@props(['height' => 'h-10', 'square' => 'w-10', 'width' => 'max-w-[12rem]', 'appearance' => null, 'surface' => null])
@php
    // The shown logo (live, or the draft in a preview; or $appearance's): logo_dark on a dark surface
    // (luminance < 0.5), logo_light otherwise; the other one if only one is set; the built-in
    // mark if neither. The surface is the header background unless $surface (a hex) is given.
    // $width caps a wide logo image (the public header narrows it on phones).
    $appearance ??= \App\Support\Appearance\Appearance::shown();
    $dark = \App\Support\Appearance\Contrast::luminance($surface ?? $appearance['colours']['header_bg']) < 0.5;
    $logo = $dark
        ? ($appearance['identity']['logo_dark'] ?? $appearance['identity']['logo_light'])
        : ($appearance['identity']['logo_light'] ?? $appearance['identity']['logo_dark']);
@endphp
@if ($logo)
    <img src="{{ route('branding.show', $logo) }}" alt="{{ $appearance['identity']['college_name'] }}" {{ $attributes->merge(['class' => $height.' w-auto '.$width.' object-contain']) }}>
@else
    <x-application-logo {{ $attributes->merge(['class' => $height.' '.$square]) }} />
@endif
