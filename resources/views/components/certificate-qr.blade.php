{{-- A stand-in QR graphic for canvases that have no real code to show (designer, thumbnails). --}}
@php
    $finder = fn (int $x, int $y) => "M{$x} {$y}h7v7h-7Z M".($x + 1).' '.($y + 1).'v5h5v-5Z M'.($x + 2).' '.($y + 2).'h3v3h-3Z';
    $modules = '';
    for ($r = 0; $r < 21; $r++) {
        for ($c = 0; $c < 21; $c++) {
            $inFinder = ($r < 8 && $c < 8) || ($r < 8 && $c > 12) || ($r > 12 && $c < 8);
            if (! $inFinder && (($r * 7 + $c * 13 + $r * $c) % 5) < 2) {
                $modules .= "M{$c} {$r}h1v1h-1Z";
            }
        }
    }
@endphp
<svg viewBox="-1 -1 23 23" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" {{ $attributes->merge(['class' => 'block h-full w-full']) }}>
    <rect x="-1" y="-1" width="23" height="23" fill="#ffffff" />
    <path fill="#111827" fill-rule="evenodd" d="{{ $finder(0, 0) }} {{ $finder(14, 0) }} {{ $finder(0, 14) }} {{ $modules }}" />
</svg>
