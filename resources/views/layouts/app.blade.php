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
    <body class="min-h-full font-sans antialiased">
        @php
            $college = \App\Support\Appearance\Appearance::collegeName();
            // Custom header colours: icons, hovers and borders follow header_fg; the defaults keep today's greys.
            $customHeader = \App\Support\Appearance\Appearance::customHeader();
        @endphp
        <x-announcement-bar />
        <div x-data="{ menu: false }" @keydown.escape.window="menu = false" class="min-h-full">
            {{-- Top navbar --}}
            <header class="sticky top-0 z-40 border-b {{ $customHeader ? 'border-header-fg/10' : 'border-slate-100' }} bg-header-bg/90 backdrop-blur">
                <div class="mx-auto flex h-[72px] {{ $wide ? 'max-w-[1600px]' : 'max-w-7xl' }} items-center gap-4 px-4 sm:px-6 lg:px-8">
                    <button type="button" @click="menu = true" class="-ms-1 rounded-lg p-2 {{ $customHeader ? 'text-header-fg/75 hover:bg-header-fg/10' : 'text-slate-500 hover:bg-slate-100' }} {{ $wide ? '' : 'lg:hidden' }}" aria-label="Open menu" aria-controls="app-mobile-menu" aria-expanded="false" :aria-expanded="menu.toString()">
                        <x-icon name="menu" class="h-6 w-6" />
                    </button>

                    <a href="{{ route('dashboard') }}" class="flex min-w-0 items-center gap-3">
                        <x-brand-logo class="shrink-0" width="max-w-[8rem] sm:max-w-[12rem]" />
                        <span class="hidden font-display text-lg font-bold text-header-fg sm:block">{{ $college }}</span>
                        <span class="min-w-0 truncate font-display text-lg font-bold text-header-fg sm:hidden">{{ \App\Support\Appearance\Appearance::shortName() }}</span>
                    </a>

                    <div class="ms-4 hidden min-w-0 flex-1 border-s {{ $customHeader ? 'border-header-fg/20' : 'border-slate-200' }} ps-4 md:block">
                        @isset($header){{ $header }}@endisset
                    </div>
                    <div class="flex-1 md:hidden"></div>

                    <x-dropdown align="right" width="w-64">
                        <x-slot name="trigger">
                            <button type="button" class="flex items-center gap-2 rounded-full p-1 pe-2 transition {{ $customHeader ? 'hover:bg-header-fg/10' : 'hover:bg-slate-100' }}">
                                <x-avatar :name="Auth::user()->name" size="h-10 w-10 text-sm" />
                                <x-icon name="chevron-down" class="hidden h-4 w-4 {{ $customHeader ? 'text-header-fg/60' : 'text-slate-400' }} sm:block" />
                            </button>
                        </x-slot>
                        <x-slot name="content">
                            <div class="flex items-center gap-3 border-b border-slate-100 px-4 py-3">
                                <x-avatar :name="Auth::user()->name" size="h-10 w-10 text-sm" />
                                <div class="min-w-0">
                                    <p class="truncate text-sm font-semibold text-ink">{{ Auth::user()->name }}</p>
                                    <p class="truncate text-xs text-slate-500">{{ Auth::user()->email }}</p>
                                </div>
                            </div>
                            <x-dropdown-link :href="route('profile.edit')"><x-icon name="user" class="h-4 w-4 text-slate-400" /> {{ __('Profile') }}</x-dropdown-link>
                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <x-dropdown-link :href="route('logout')" onclick="event.preventDefault(); this.closest('form').submit();"><x-icon name="logout" class="h-4 w-4 text-slate-400" /> {{ __('Log Out') }}</x-dropdown-link>
                            </form>
                        </x-slot>
                    </x-dropdown>
                </div>
            </header>

            {{-- Mobile menu drawer --}}
            <div x-show="menu" id="app-mobile-menu" class="relative z-50 {{ $wide ? '' : 'lg:hidden' }}" style="display: none;">
                <div x-show="menu" x-transition.opacity class="fixed inset-0 bg-ink/50" @click="menu = false"></div>
                <div x-show="menu"
                     x-transition:enter="transition ease-out duration-200" x-transition:enter-start="-translate-x-full" x-transition:enter-end="translate-x-0"
                     x-transition:leave="transition ease-in duration-150" x-transition:leave-start="translate-x-0" x-transition:leave-end="-translate-x-full"
                     class="fixed inset-y-0 left-0 w-72 max-w-[85%] overflow-y-auto bg-white p-4">
                    <div class="mb-4 flex items-center justify-between">
                        <span class="flex items-center gap-2"><x-brand-logo surface="#FFFFFF" height="h-9" square="w-9" /><span class="font-display font-bold text-ink">{{ $college }}</span></span>
                        <button type="button" @click="menu = false" class="rounded-lg p-2 text-slate-500 hover:bg-slate-100" aria-label="Close menu"><x-icon name="x" /></button>
                    </div>
                    @include('layouts.navigation')
                </div>
            </div>

            <div class="relative mx-auto {{ $wide ? 'max-w-[1600px]' : 'max-w-7xl' }} px-4 py-6 sm:px-6 lg:px-8 lg:py-8">
                @unless ($wide)
                    <x-profile-banner />
                @endunless

                <div class="{{ $wide ? '' : 'mt-6 grid gap-6 lg:grid-cols-[250px_minmax(0,1fr)]' }}">
                    @unless ($wide)
                        <aside class="hidden lg:block">
                            <div class="card sticky top-24 p-3">
                                @include('layouts.navigation')
                            </div>
                        </aside>
                    @endunless

                    <main class="app-content min-w-0">
                        {{ $slot }}
                    </main>
                </div>
            </div>
        </div>
    </body>
</html>
