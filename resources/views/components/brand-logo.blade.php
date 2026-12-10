@props(['height' => 'h-10', 'square' => 'w-10'])
@php
    // The live logo for the header: logo_dark on a dark header background (luminance < 0.5),
    // logo_light otherwise; the other one if only one is set; the built-in mark if neither.
    $appearance = \App\Support\Appearance\Appearance::live();
    $dark = \App\Support\Appearance\Contrast::luminance($appearance['colours']['header_bg']) < 0.5;
    $logo = $dark
        ? ($appearance['identity']['logo_dark'] ?? $appearance['identity']['logo_light'])
        : ($appearance['identity']['logo_light'] ?? $appearance['identity']['logo_dark']);
@endphp
@if ($logo)
    <img src="{{ route('branding.show', $logo) }}" alt="{{ \App\Support\Settings::get('college_name') }}" {{ $attributes->merge(['class' => $height.' w-auto max-w-[12rem] object-contain']) }}>
@else
    <x-application-logo {{ $attributes->merge(['class' => $height.' '.$square]) }} />
@endif
