@props(['appearance' => null])
@php
    $appearance ??= \App\Support\Appearance\Appearance::shown();
    $banners = array_values($appearance['login']['banners'] ?? []);
    $count = count($banners);
@endphp
@if ($count)
    {{-- Auto-advances every 6 s (resources/js/banner-slider.js); pauses on hover and focus, stops with the Pause button, and not at all with reduced motion. --}}
    <section x-data="bannerSlider({{ $count }})" @mouseenter="enter()" @mouseleave="leave()" @focusin="focusIn()" @focusout="focusOut($event)"
             aria-roledescription="carousel" aria-label="Highlights"
             {{ $attributes->merge(['class' => 'relative overflow-hidden rounded-3xl bg-slate-100 shadow-card']) }}>
        <div class="relative aspect-[16/9]">
            @foreach ($banners as $i => $banner)
                <div x-show="current === {{ $i }}" x-transition.opacity.duration.500ms role="group" aria-roledescription="slide" aria-label="{{ $i + 1 }} of {{ $count }}"
                     class="absolute inset-0" @if ($i > 0) style="display: none;" @endif>
                    <img src="{{ route('branding.show', $banner) }}" alt="" class="h-full w-full object-cover" @if ($i > 0) loading="lazy" @endif>
                </div>
            @endforeach
        </div>
        @if ($count > 1)
            <button type="button" @click="prev()" class="absolute left-3 top-1/2 flex h-10 w-10 -translate-y-1/2 items-center justify-center rounded-full bg-white/85 text-ink shadow hover:bg-white focus:outline-none focus-visible:ring-4 focus-visible:ring-primary/30" aria-label="Previous slide">
                <x-icon name="chevron-down" class="h-5 w-5 rotate-90" />
            </button>
            <button type="button" @click="next()" class="absolute right-3 top-1/2 flex h-10 w-10 -translate-y-1/2 items-center justify-center rounded-full bg-white/85 text-ink shadow hover:bg-white focus:outline-none focus-visible:ring-4 focus-visible:ring-primary/30" aria-label="Next slide">
                <x-icon name="chevron-down" class="h-5 w-5 -rotate-90" />
            </button>
            <button type="button" @click="toggle()" :aria-pressed="stopped ? 'true' : 'false'" aria-pressed="false" aria-label="Pause slides"
                    class="absolute right-3 top-3 flex h-9 w-9 items-center justify-center rounded-full bg-white/85 text-ink shadow hover:bg-white focus:outline-none focus-visible:ring-4 focus-visible:ring-primary/30">
                <svg x-show="!stopped" class="h-4 w-4" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M7 5h3.5v14H7zM13.5 5H17v14h-3.5z"/></svg>
                <svg x-show="stopped" style="display: none;" class="h-4 w-4" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M8 5.5v13l10.5-6.5z"/></svg>
            </button>
            <div class="absolute inset-x-0 bottom-3 flex justify-center gap-2">
                @foreach ($banners as $i => $banner)
                    <button type="button" @click="go({{ $i }})" class="h-2.5 rounded-full bg-white shadow transition-all focus:outline-none focus-visible:ring-4 focus-visible:ring-primary/30"
                            :class="current === {{ $i }} ? 'w-6 opacity-100' : 'w-2.5 opacity-60'" :aria-current="current === {{ $i }} ? 'true' : 'false'"
                            aria-label="Show slide {{ $i + 1 }}"></button>
                @endforeach
            </div>
        @endif
    </section>
@endif
