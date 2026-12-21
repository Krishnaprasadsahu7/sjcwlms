@php
    $college = \App\Support\Appearance\Appearance::collegeName();
    $signup = Route::has('register') && \App\Support\Settings::get('signup_enabled');
    // Small screens: the nav links (and Sign up, which the bar hides below sm) move into a menu.
    $mobileMenu = isset($nav) || ($signup && ! auth()->check());
    // Without nav links the menu only holds Sign up, which the bar shows from sm up: hide the toggle there.
    $menuHidden = isset($nav) ? 'md:hidden' : 'sm:hidden';
    // Custom header colours: icons, hovers and borders follow header_fg; the defaults keep today's greys.
    $customHeader = \App\Support\Appearance\Appearance::customHeader();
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
        @if (($themeCssInline = \App\Support\Appearance\Appearance::themeCssInline()) !== null)
            {{-- A super admin's draft preview: validated hex and whitelisted fonts only (ThemeCss). --}}
            <style>{!! $themeCssInline !!}</style>
        @else
            <link href="{{ \App\Support\Appearance\Appearance::themeUrl() }}" rel="stylesheet" />
        @endif
    </head>
    <body class="flex min-h-screen flex-col bg-white font-sans antialiased">
        <x-announcement-bar />

        {{-- Navbar --}}
        <header class="sticky top-0 z-40 border-b {{ $customHeader ? 'border-header-fg/10' : 'border-slate-100' }} bg-header-bg/90 backdrop-blur" x-data="{ open: false }" @keydown.escape.window="if (open) { open = false; $refs.menuToggle.focus() }">
            <div class="mx-auto flex h-[72px] max-w-7xl items-center justify-between gap-4 px-4 sm:px-6 lg:px-8">
                <a href="/" class="flex min-w-0 items-center gap-3 rounded-lg focus:outline-none focus-visible:ring-4 focus-visible:ring-primary/20">
                    <x-brand-logo class="shrink-0" width="max-w-[8rem] sm:max-w-[12rem]" />
                    <span class="truncate font-display text-lg font-bold text-header-fg">{{ $college }}</span>
                </a>
                @isset($nav)
                    <nav class="hidden items-center gap-8 text-sm font-medium {{ $customHeader ? 'text-header-fg/80' : 'text-slate-600' }} md:flex">{{ $nav }}</nav>
                @endisset
                <div class="flex shrink-0 items-center gap-2">
                    @auth
                        <a href="{{ route('dashboard') }}" class="btn-primary">Go to dashboard</a>
                    @else
                        <a href="{{ route('login') }}" class="{{ $customHeader ? 'btn bg-header-fg/10 text-header-fg hover:bg-header-fg/20 focus-visible:ring-header-fg/25' : 'btn-soft' }}">Log in</a>
                        @if ($signup)<a href="{{ route('register') }}" class="btn-primary hidden sm:inline-flex">Sign up</a>@endif
                    @endauth
                    @if ($mobileMenu)
                        <button type="button" @click="open = ! open" x-ref="menuToggle"
                                class="-me-1 rounded-lg p-2 {{ $customHeader ? 'text-header-fg/75 hover:bg-header-fg/10' : 'text-slate-500 hover:bg-slate-100' }} focus:outline-none focus-visible:ring-4 focus-visible:ring-primary/20 {{ $menuHidden }}"
                                aria-controls="public-mobile-menu" aria-expanded="false" :aria-expanded="open.toString()" :aria-label="open ? 'Close menu' : 'Open menu'" aria-label="Open menu">
                            <x-icon name="menu" class="h-6 w-6" x-show="! open" />
                            <x-icon name="x" class="h-6 w-6" x-show="open" style="display: none" />
                        </button>
                    @endif
                </div>
            </div>
            @if ($mobileMenu)
                <div id="public-mobile-menu" x-show="open" x-transition.opacity style="display: none" class="border-t {{ $customHeader ? 'border-header-fg/10' : 'border-slate-100' }} bg-header-bg {{ $menuHidden }}">
                    <nav class="mx-auto flex max-w-7xl flex-col gap-1 px-4 py-3 text-sm font-medium sm:px-6 [&>a]:rounded-lg [&>a]:px-3 [&>a]:py-2.5 {{ $customHeader ? 'text-header-fg/80 [&>a:hover]:bg-header-fg/10' : 'text-slate-600 [&>a:hover]:bg-slate-50' }}" aria-label="Menu" @click="if ($event.target.closest('a')) open = false">
                        @isset($nav){{ $nav }}@endisset
                        @if ($signup && ! auth()->check())
                            <a href="{{ route('register') }}" class="sm:hidden !bg-primary !text-primary-fg text-center font-semibold">Sign up</a>
                        @endif
                    </nav>
                </div>
            @endif
        </header>

        <main class="flex-1">
            {{ $slot }}
        </main>

        <x-site-footer />
    </body>
</html>
