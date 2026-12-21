@props(['appearance' => null])
@php($announcement = \App\Support\Appearance\Appearance::announcement($appearance))
@if ($announcement)
    {{-- Colours are validated #RRGGBB values (AppearanceDefaults::normalise). --}}
    <div role="status" class="px-4 py-2 text-center text-sm font-medium" style="background-color: {{ $announcement['colour'] }}; color: {{ $announcement['fg'] }};">
        <p class="mx-auto max-w-7xl break-words">{{ $announcement['text'] }}</p>
    </div>
@endif
