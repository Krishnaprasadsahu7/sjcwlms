@php($college = \App\Support\Settings::get('college_name'))
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>{{ $college }}</title>
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=plus-jakarta-sans:400,500,600,700|fraunces:500,600,700&display=swap" rel="stylesheet" />
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="min-h-full bg-hero font-sans antialiased">
        <div class="relative isolate min-h-screen overflow-hidden">
            <div class="pointer-events-none absolute -right-32 -top-40 -z-10 h-[32rem] w-[32rem] rounded-full bg-fuchsia-500/40 blur-3xl"></div>
            <div class="pointer-events-none absolute -bottom-40 -left-24 -z-10 h-[28rem] w-[28rem] rounded-full bg-accent/30 blur-3xl"></div>

            <header class="mx-auto flex max-w-6xl items-center justify-between px-6 py-6">
                <a href="/" class="flex items-center gap-3">
                    <x-application-logo class="h-10 w-10" />
                    <span class="text-base font-semibold text-white">{{ $college }}</span>
                </a>
                <nav class="flex items-center gap-2">
                    @auth
                        <a href="{{ route('dashboard') }}" class="btn bg-white text-slate-900 hover:bg-slate-100">Go to dashboard</a>
                    @else
                        <a href="{{ route('login') }}" class="btn text-white hover:bg-white/10">Log in</a>
                        @if (Route::has('register') && \App\Support\Settings::get('signup_enabled'))
                            <a href="{{ route('register') }}" class="btn bg-white text-slate-900 hover:bg-slate-100">Sign up</a>
                        @endif
                    @endauth
                </nav>
            </header>

            <main class="mx-auto max-w-6xl px-6 pb-24 pt-16 sm:pt-24">
                <div class="max-w-3xl">
                    <span class="inline-flex items-center gap-2 rounded-full bg-white/10 px-3 py-1 text-xs font-medium text-sidebar-fg ring-1 ring-white/15">
                        <x-icon name="sparkles" class="h-4 w-4 text-accent" /> Certificate courses from every department
                    </span>
                    <h1 class="mt-6 font-display text-5xl font-semibold leading-tight tracking-tight text-white sm:text-6xl">Learn, pass the quiz,<br><span class="bg-gradient-to-r from-white to-teal-300 bg-clip-text text-transparent">earn your certificate.</span></h1>
                    <p class="mt-6 max-w-xl text-lg text-sidebar-fg">Short video courses created by your college's departments. Watch at your own pace, test what you've learned and download a certificate with your score.</p>
                    <div class="mt-10 flex flex-wrap gap-3">
                        <a href="{{ route('login') }}" class="btn bg-white px-6 py-3 text-base text-slate-900 hover:bg-slate-100">Start learning</a>
                    </div>
                </div>

                <div class="mt-20 grid gap-4 sm:grid-cols-3">
                    @foreach ([['book', 'Watch video lessons', 'YouTube lessons from your department, with notes to download.'], ['check-circle', 'Take the quiz', 'Multiple choice, fill in the blank and true/false questions.'], ['award', 'Get certified', 'A certificate with your name, course and score, ready to print.']] as [$icon, $title, $text])
                        <div class="rounded-2xl bg-white/5 p-6 ring-1 ring-white/10 backdrop-blur">
                            <span class="flex h-11 w-11 items-center justify-center rounded-xl bg-accent/20 text-accent"><x-icon :name="$icon" class="h-6 w-6" /></span>
                            <h3 class="mt-4 text-base font-semibold text-white">{{ $title }}</h3>
                            <p class="mt-1 text-sm text-sidebar-fg">{{ $text }}</p>
                        </div>
                    @endforeach
                </div>
            </main>
        </div>
    </body>
</html>
