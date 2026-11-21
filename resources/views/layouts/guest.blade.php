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
        @php($college = \App\Support\Settings::get('college_name'))
        <div class="flex min-h-full">
            {{-- Brand panel --}}
            <div class="relative hidden w-0 flex-1 overflow-hidden bg-hero lg:flex lg:flex-col lg:justify-between lg:p-12">
                <div class="pointer-events-none absolute -right-24 -top-24 h-96 w-96 rounded-full bg-fuchsia-400/40 blur-3xl"></div>
                <div class="pointer-events-none absolute -bottom-32 -left-16 h-96 w-96 rounded-full bg-teal-300/30 blur-3xl"></div>

                <a href="/" class="relative flex items-center gap-3">
                    <x-application-logo class="h-11 w-11" />
                    <span class="text-lg font-semibold text-white">{{ $college }}</span>
                </a>

                <div class="relative max-w-md">
                    <h2 class="font-display text-5xl font-semibold leading-tight tracking-tight text-white">Learn at your pace.<br>Earn certificates that count.</h2>
                    <p class="mt-4 text-base text-sidebar-fg">Watch lessons from your department, pass the quiz and download your certificate in one place.</p>

                    <dl class="mt-10 grid grid-cols-3 gap-4">
                        @foreach ([['book', 'Video lessons'], ['check-circle', 'Quick quizzes'], ['award', 'Certificates']] as [$icon, $label])
                            <div class="rounded-2xl bg-white/5 p-4 ring-1 ring-white/10">
                                <x-icon :name="$icon" class="h-6 w-6 text-accent" />
                                <dt class="mt-3 text-sm font-medium text-white">{{ $label }}</dt>
                            </div>
                        @endforeach
                    </dl>
                </div>

                <p class="relative text-xs text-sidebar-fg/70">&copy; {{ date('Y') }} {{ $college }}</p>
            </div>

            {{-- Form panel --}}
            <div class="flex flex-1 flex-col justify-center bg-white px-6 py-12 lg:flex-none lg:w-[34rem] lg:px-16">
                <div class="mx-auto w-full max-w-sm">
                    <a href="/" class="flex items-center gap-3 lg:hidden">
                        <x-application-logo class="h-10 w-10" />
                        <span class="text-base font-semibold text-slate-900">{{ $college }}</span>
                    </a>

                    <div class="mt-8 lg:mt-0">
                        {{ $slot }}
                    </div>
                </div>
            </div>
        </div>
    </body>
</html>
