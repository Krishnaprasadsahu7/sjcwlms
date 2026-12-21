<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ \App\Support\Appearance\Appearance::collegeName() }}</title>
        <x-favicon />

        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="{{ \App\Support\Appearance\Appearance::fontsUrl() }}" rel="stylesheet" />

        @vite(['resources/css/app.css', 'resources/js/app.js'])

        @if (($themeCssInline = \App\Support\Appearance\Appearance::themeCssInline()) !== null)
            {{-- A super admin's draft preview: validated hex and whitelisted fonts only (ThemeCss). --}}
            <style>{!! $themeCssInline !!}</style>
        @else
            <link href="{{ \App\Support\Appearance\Appearance::themeUrl() }}" rel="stylesheet" />
        @endif
    </head>
    <body class="flex min-h-full flex-col bg-white font-sans antialiased">
        @php
            $college = \App\Support\Appearance\Appearance::collegeName();
            $look = \App\Support\Appearance\Appearance::shown();
            // null = the built-in look; otherwise a validated colour or a /branding image.
            $background = \App\Support\Appearance\Appearance::background($look);
            $dark = $background['dark'] ?? false;
            $heading = $look['login']['welcome_heading'];
            $text = $look['login']['welcome_text'];
            // The site footer (and its copyright line) shows only when it has details.
            $siteFooter = \App\Support\Appearance\Appearance::footerHasDetails($look);
        @endphp
        <x-announcement-bar :appearance="$look" />

        <div class="flex flex-1 bg-cover bg-center" @if ($background) style="{{ $background['style'] }}" @endif>
            {{-- Illustration panel --}}
            <div class="relative hidden flex-1 flex-col justify-between overflow-hidden p-12 lg:flex {{ $background ? '' : 'bg-primary/[0.06]' }}">
                @if (! $background)
                    <span class="absolute -left-24 -top-24 h-80 w-80 rounded-full bg-primary/10"></span>
                    <span class="absolute -bottom-32 right-10 h-72 w-72 rounded-full bg-secondary/10"></span>
                @elseif ($background['image'])
                    <span class="absolute inset-0 bg-ink/55"></span>
                @endif

                <a href="/" class="relative flex items-center gap-3">
                    <x-brand-logo :appearance="$look" :surface="$dark ? '#000000' : '#FFFFFF'" height="h-11" square="w-11" />
                    <span class="font-display text-xl font-bold {{ $dark ? 'text-white' : 'text-ink' }}">{{ $college }}</span>
                </a>

                <div class="relative mx-auto w-full max-w-lg">
                    @if ($heading !== '')
                        <h2 class="break-words text-center text-4xl font-bold leading-tight {{ $dark ? 'text-white' : '' }}">{{ $heading }}</h2>
                    @else
                        <h2 class="text-center text-4xl font-bold leading-tight {{ $dark ? 'text-white' : '' }}">Learn something new <span class="highlight">every day</span></h2>
                    @endif
                    <p class="mx-auto mt-4 max-w-md whitespace-pre-line break-words text-center {{ $dark ? 'text-white/85' : 'text-slate-500' }}">{{ $text !== '' ? $text : 'Watch lessons from your department, pass a short quiz and download your certificate.' }}</p>
                    @unless ($background['image'] ?? null)
                        <x-hero-illustration class="mt-14 max-w-sm" />
                    @endunless
                </div>

                {{-- One copyright on the page: the site footer's when it shows, else this one. --}}
                @unless ($siteFooter)
                    <p class="relative text-center text-xs {{ $dark ? 'text-white/70' : 'text-slate-400' }}">&copy; {{ date('Y') }} {{ $college }}</p>
                @else
                    <span aria-hidden="true"></span>
                @endunless
            </div>

            {{-- Form panel (a card over the background on small screens when one is set) --}}
            <div class="flex flex-1 flex-col justify-center px-4 py-12 sm:px-6 lg:w-[34rem] lg:flex-none lg:bg-white lg:px-16 {{ $background ? '' : 'bg-white' }}">
                <div class="mx-auto w-full max-w-sm {{ $background ? 'rounded-2xl bg-white p-6 shadow-card sm:p-8 lg:rounded-none lg:p-0 lg:shadow-none' : 'px-2 sm:px-0' }}">
                    <a href="/" class="flex items-center gap-3 lg:hidden">
                        <x-brand-logo :appearance="$look" surface="#FFFFFF" />
                        <span class="font-display text-lg font-bold text-ink">{{ $college }}</span>
                    </a>
                    <div class="mt-8 lg:mt-0">
                        {{ $slot }}
                    </div>
                </div>
            </div>
        </div>

        {{-- Only with footer details: the built-in login page has no footer bar. --}}
        @if ($siteFooter)
            <x-site-footer :appearance="$look" />
        @endif
    </body>
</html>
