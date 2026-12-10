@php
    $college = \App\Support\Settings::get('college_name');
    $signup = Route::has('register') && \App\Support\Settings::get('signup_enabled');
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        @if ($noindex)
            <meta name="robots" content="noindex">
        @endif
        <title>{{ $title ? $title.' · '.$college : $college }}</title>
        <x-favicon />
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="{{ \App\Support\Appearance\Appearance::fontsUrl() }}" rel="stylesheet" />
        @vite(['resources/css/app.css', 'resources/js/app.js'])
        <link href="{{ \App\Support\Appearance\Appearance::themeUrl() }}" rel="stylesheet" />
    </head>
    <body class="flex min-h-screen flex-col bg-white font-sans antialiased">
        {{-- Navbar --}}
        <header class="sticky top-0 z-40 border-b border-slate-100 bg-white/90 backdrop-blur">
            <div class="mx-auto flex h-[72px] max-w-7xl items-center justify-between gap-4 px-4 sm:px-6 lg:px-8">
                <a href="/" class="flex min-w-0 items-center gap-3 rounded-lg focus:outline-none focus-visible:ring-4 focus-visible:ring-primary/20">
                    <x-brand-logo class="shrink-0" />
                    <span class="truncate font-display text-lg font-bold text-ink">{{ $college }}</span>
                </a>
                @isset($nav)
                    <nav class="hidden items-center gap-8 text-sm font-medium text-slate-600 md:flex">{{ $nav }}</nav>
                @endisset
                <div class="flex shrink-0 items-center gap-2">
                    @auth
                        <a href="{{ route('dashboard') }}" class="btn-primary">Go to dashboard</a>
                    @else
                        <a href="{{ route('login') }}" class="btn-soft">Log in</a>
                        @if ($signup)<a href="{{ route('register') }}" class="btn-primary hidden sm:inline-flex">Sign up</a>@endif
                    @endauth
                </div>
            </div>
        </header>

        <main class="flex-1">
            {{ $slot }}
        </main>

        <footer class="border-t border-slate-100">
            <div class="mx-auto flex max-w-7xl flex-col items-center justify-between gap-4 px-4 py-8 text-sm text-slate-500 sm:flex-row sm:px-6 lg:px-8">
                <span class="flex items-center gap-2"><x-application-logo class="h-7 w-7" /> {{ $college }}</span>
                <a href="{{ route('verify.index') }}" class="link-action inline-flex items-center gap-1.5 rounded focus:outline-none focus-visible:ring-4 focus-visible:ring-primary/20"><x-icon name="award" class="h-4 w-4" /> Verify a certificate</a>
                <span>&copy; {{ date('Y') }} {{ $college }}. All rights reserved.</span>
            </div>
        </footer>
    </body>
</html>
