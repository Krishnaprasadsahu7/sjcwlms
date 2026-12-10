<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ \App\Support\Settings::get('college_name') }}</title>
        <x-favicon />

        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="{{ \App\Support\Appearance\Appearance::fontsUrl() }}" rel="stylesheet" />

        @vite(['resources/css/app.css', 'resources/js/app.js'])

        <link href="{{ \App\Support\Appearance\Appearance::themeUrl() }}" rel="stylesheet" />
    </head>
    <body class="h-full bg-white font-sans antialiased">
        @php($college = \App\Support\Settings::get('college_name'))
        <div class="flex min-h-full">
            {{-- Illustration panel --}}
            <div class="relative hidden flex-1 flex-col justify-between overflow-hidden bg-primary/[0.06] p-12 lg:flex">
                <span class="absolute -left-24 -top-24 h-80 w-80 rounded-full bg-primary/10"></span>
                <span class="absolute -bottom-32 right-10 h-72 w-72 rounded-full bg-secondary/10"></span>

                <a href="/" class="relative flex items-center gap-3">
                    <x-brand-logo height="h-11" square="w-11" />
                    <span class="font-display text-xl font-bold text-ink">{{ $college }}</span>
                </a>

                <div class="relative mx-auto w-full max-w-lg">
                    <h2 class="text-center text-4xl font-bold leading-tight">Learn something new <span class="highlight">every day</span></h2>
                    <p class="mx-auto mt-4 max-w-md text-center text-slate-500">Watch lessons from your department, pass a short quiz and download your certificate.</p>
                    <x-hero-illustration class="mt-14 max-w-sm" />
                </div>

                <p class="relative text-center text-xs text-slate-400">&copy; {{ date('Y') }} {{ $college }}</p>
            </div>

            {{-- Form panel --}}
            <div class="flex flex-1 flex-col justify-center px-6 py-12 lg:w-[34rem] lg:flex-none lg:px-16">
                <div class="mx-auto w-full max-w-sm">
                    <a href="/" class="flex items-center gap-3 lg:hidden">
                        <x-brand-logo />
                        <span class="font-display text-lg font-bold text-ink">{{ $college }}</span>
                    </a>
                    <div class="mt-8 lg:mt-0">
                        {{ $slot }}
                    </div>
                </div>
            </div>
        </div>
    </body>
</html>
