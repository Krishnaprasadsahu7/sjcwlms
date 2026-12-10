@php($favicon = \App\Support\Appearance\Appearance::live()['identity']['favicon'])
@if ($favicon)
<link rel="icon" type="image/png" href="{{ route('branding.show', $favicon) }}">
@endif
