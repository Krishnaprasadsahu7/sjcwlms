<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ \App\Support\Settings::get('college_name') }}</title>

        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=plus-jakarta-sans:400,500,600,700|fraunces:500,600,700&display=swap" rel="stylesheet" />

        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="h-full font-sans antialiased">
        <div x-data="{ sidebar: false }" @keydown.escape.window="sidebar = false" class="min-h-full">
            {{-- Mobile sidebar --}}
            <div x-show="sidebar" class="relative z-50 lg:hidden" style="display: none;">
                <div x-show="sidebar" x-transition.opacity class="fixed inset-0 bg-slate-900/60" @click="sidebar = false"></div>
                <div x-show="sidebar"
                     x-transition:enter="transition ease-out duration-200" x-transition:enter-start="-translate-x-full" x-transition:enter-end="translate-x-0"
                     x-transition:leave="transition ease-in duration-150" x-transition:leave-start="translate-x-0" x-transition:leave-end="-translate-x-full"
                     class="fixed inset-y-0 left-0 flex w-72 max-w-[85%]">
                    <div class="flex grow flex-col bg-side">
                        <div class="flex justify-end p-3">
                            <button type="button" @click="sidebar = false" class="rounded-lg p-2 text-sidebar-fg hover:bg-white/10" aria-label="Close menu">
                                <x-icon name="x" />
                            </button>
                        </div>
                        @include('layouts.navigation')
                    </div>
                </div>
            </div>

            {{-- Desktop sidebar --}}
            <aside class="hidden overflow-hidden lg:fixed lg:inset-y-0 lg:z-40 lg:flex lg:w-64 lg:flex-col bg-side">
                <div class="pointer-events-none absolute -left-20 top-1/3 h-64 w-64 rounded-full bg-fuchsia-500/20 blur-3xl"></div>
                <div class="pointer-events-none absolute -bottom-20 -right-16 h-56 w-56 rounded-full bg-teal-400/15 blur-3xl"></div>
                <div class="relative flex h-full flex-col">@include('layouts.navigation')</div>
            </aside>

            <div class="lg:pl-64">
                {{-- Top bar --}}
                <header class="sticky top-0 z-30 flex h-16 items-center gap-4 border-b border-slate-200 bg-white/85 px-4 backdrop-blur sm:px-6 lg:px-8">
                    <button type="button" @click="sidebar = true" class="-ms-1 rounded-lg p-2 text-slate-500 hover:bg-slate-100 lg:hidden" aria-label="Open menu">
                        <x-icon name="menu" class="h-6 w-6" />
                    </button>

                    <div class="min-w-0 flex-1 truncate [&_h2]:text-lg [&_h2]:font-semibold [&_h2]:text-slate-900">
                        @isset($header){{ $header }}@endisset
                    </div>

                    <x-dropdown align="right" width="w-60">
                        <x-slot name="trigger">
                            <button type="button" class="flex items-center gap-3 rounded-full py-1 ps-1 pe-2 text-start transition hover:bg-slate-100">
                                <span class="flex h-9 w-9 items-center justify-center rounded-full bg-primary/10 text-sm font-semibold text-primary">
                                    {{ \Illuminate\Support\Str::of(Auth::user()->name)->explode(' ')->filter()->take(2)->map(fn ($p) => mb_substr($p, 0, 1))->implode('') }}
                                </span>
                                <span class="hidden sm:block">
                                    <span class="block text-sm font-medium leading-tight text-slate-900">{{ Auth::user()->name }}</span>
                                    <span class="block text-xs leading-tight text-slate-500">{{ str_replace('_', ' ', ucfirst(Auth::user()->role->value)) }}</span>
                                </span>
                                <x-icon name="chevron-down" class="h-4 w-4 text-slate-400" />
                            </button>
                        </x-slot>

                        <x-slot name="content">
                            <div class="border-b border-slate-100 px-4 py-3">
                                <p class="truncate text-sm font-medium text-slate-900">{{ Auth::user()->name }}</p>
                                <p class="truncate text-xs text-slate-500">{{ Auth::user()->email }}</p>
                            </div>
                            <x-dropdown-link :href="route('profile.edit')">
                                <x-icon name="user" class="h-4 w-4 text-slate-400" /> {{ __('Profile') }}
                            </x-dropdown-link>
                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <x-dropdown-link :href="route('logout')" onclick="event.preventDefault(); this.closest('form').submit();">
                                    <x-icon name="logout" class="h-4 w-4 text-slate-400" /> {{ __('Log Out') }}
                                </x-dropdown-link>
                            </form>
                        </x-slot>
                    </x-dropdown>
                </header>

                <main class="app-content">
                    {{ $slot }}
                </main>
            </div>
        </div>
    </body>
</html>
