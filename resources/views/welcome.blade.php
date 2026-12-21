@php
    $college = \App\Support\Settings::get('college_name');
    $signup = Route::has('register') && \App\Support\Settings::get('signup_enabled');
    $deptCount = \App\Models\Department::where('active', true)->count();
    $look = \App\Support\Appearance\Appearance::live();
    // null = the built-in hero; otherwise a validated colour or a /branding image.
    $background = \App\Support\Appearance\Appearance::background($look);
    $dark = $background['dark'] ?? false;
    $heading = $look['login']['welcome_heading'];
    $text = $look['login']['welcome_text'];
@endphp
<x-public-layout>
    <x-slot name="nav">
        <a href="#features" class="hover:text-primary">Features</a>
        <a href="#how" class="hover:text-primary">How it works</a>
    </x-slot>

    {{-- Hero --}}
    <section class="relative overflow-hidden bg-cover bg-center" @if ($background) style="{{ $background['style'] }}" @endif>
        @if (! $background)
            <span class="absolute -left-32 top-10 h-72 w-72 rounded-full bg-primary/[0.06]"></span>
            <span class="dots absolute right-0 top-0 h-40 w-56 opacity-40"></span>
        @elseif ($background['image'])
            <span class="absolute inset-0 bg-ink/55"></span>
        @endif
        <div class="relative mx-auto grid max-w-7xl items-center gap-16 px-4 py-16 sm:px-6 lg:grid-cols-2 lg:px-8 lg:py-24">
            <div class="min-w-0">
                <span class="badge-orange px-3 py-1.5 text-sm"><x-icon name="sparkles" class="h-4 w-4" /> Certificate courses by our departments</span>
                @if ($heading !== '')
                    <h1 class="mt-6 break-words text-4xl font-bold leading-[1.1] sm:text-5xl lg:text-6xl {{ $dark ? 'text-white' : '' }}">{{ $heading }}</h1>
                @else
                    <h1 class="mt-6 text-4xl font-bold leading-[1.1] sm:text-5xl lg:text-6xl {{ $dark ? 'text-white' : '' }}">
                        Learn online and earn a <span class="highlight {{ $dark ? '' : 'text-primary' }}">certificate</span> that counts
                    </h1>
                @endif
                @if ($look['identity']['tagline'] !== '')
                    <p data-tagline class="mt-4 max-w-xl break-words font-display text-xl font-semibold {{ $dark ? 'text-white/90' : 'text-slate-700' }}">{{ $look['identity']['tagline'] }}</p>
                @endif
                @if ($text !== '')
                    <p class="mt-6 max-w-xl whitespace-pre-line break-words text-lg {{ $dark ? 'text-white/85' : 'text-slate-500' }}">{{ $text }}</p>
                @else
                    <p class="mt-6 max-w-xl text-lg {{ $dark ? 'text-white/85' : 'text-slate-500' }}">Short video courses created by {{ $college }}'s own departments. Watch at your pace, pass a quick quiz and download a certificate with your score.</p>
                @endif
                <ul class="mt-6 space-y-2 text-sm font-medium {{ $dark ? 'text-white' : 'text-ink' }}">
                    @foreach (['Lessons from your department\'s own channel', 'Quizzes that check what you learned', 'A certificate printed with your name and score'] as $point)
                        <li class="flex items-center gap-2"><span class="flex h-5 w-5 shrink-0 items-center justify-center rounded-full text-success {{ $dark ? 'bg-white' : 'bg-success/15' }}"><svg class="h-3 w-3" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M16.7 5.3a1 1 0 0 1 0 1.4l-8 8a1 1 0 0 1-1.4 0l-4-4a1 1 0 1 1 1.4-1.4L8 12.58l7.3-7.3a1 1 0 0 1 1.4 0Z" clip-rule="evenodd"/></svg></span>{{ $point }}</li>
                    @endforeach
                </ul>
                <div class="mt-10 flex flex-wrap items-center gap-3">
                    <a href="{{ route('login') }}" class="btn-orange px-6 py-3 text-base">Start learning</a>
                    <a href="#how" class="{{ $dark ? 'btn bg-white text-primary hover:bg-slate-100' : 'btn-soft' }} px-6 py-3 text-base">How it works</a>
                </div>
            </div>
            @if ($look['login']['banners'] !== [])
                <x-banner-slider :appearance="$look" class="w-full min-w-0" />
            @else
                <x-hero-illustration class="lg:ms-auto" />
            @endif
        </div>
    </section>

    {{-- Counters --}}
    <section class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <x-stat-card :value="$deptCount" label="Departments" icon="building" tone="amber" />
            <x-stat-card value="24/7" label="Learn at any time" icon="clock" tone="sky" />
            <x-stat-card value="3" label="Question types" icon="check-circle" tone="violet" />
            <x-stat-card value="PDF" label="Printable certificates" icon="award" tone="teal" />
        </div>
    </section>

    {{-- Features --}}
    <section id="features" class="mx-auto max-w-7xl scroll-mt-24 px-4 py-24 sm:px-6 lg:px-8">
        <div class="mx-auto max-w-2xl text-center">
            <h2 class="text-3xl font-bold sm:text-4xl">Everything in one place</h2>
            <p class="mt-3 text-slate-500">Built for our college: each department runs its own courses and certificates.</p>
        </div>
        <div class="mt-14 grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ([
                ['book', 'tile-sky', 'Video lessons', 'Lessons come from each department\'s YouTube channel, with notes you can download.'],
                ['clock', 'tile-amber', 'Watch tracking', 'Your progress is saved as you watch, so you can pick up where you left off.'],
                ['check-circle', 'tile-violet', 'Smart quizzes', 'Multiple choice, fill in the blank and true/false. Typed answers ignore capital letters.'],
                ['award', 'tile-teal', 'Custom certificates', 'Every department designs its own certificate with its logo and signatures.'],
                ['building', 'tile-rose', 'Department spaces', 'Departments manage their own staff, courses and pass marks.'],
                ['sliders', 'tile-fuchsia', 'Verified results', 'Each certificate carries a number that can be checked online.'],
            ] as [$icon, $tile, $title, $text])
                <div class="card group p-7 transition duration-300 hover:-translate-y-1 hover:shadow-lift">
                    <span class="{{ $tile }} h-14 w-14 transition duration-300 group-hover:rotate-6"><x-icon :name="$icon" class="h-7 w-7" /></span>
                    <h3 class="mt-5 text-lg font-semibold">{{ $title }}</h3>
                    <p class="mt-2 text-sm leading-relaxed text-slate-500">{{ $text }}</p>
                </div>
            @endforeach
        </div>
    </section>

    {{-- How it works --}}
    <section id="how" class="scroll-mt-24 bg-primary/[0.04] py-24">
        <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
            <div class="mx-auto max-w-2xl text-center">
                <h2 class="text-3xl font-bold sm:text-4xl">Three steps to your <span class="highlight">certificate</span></h2>
            </div>
            <div class="mt-14 grid gap-8 md:grid-cols-3">
                @foreach ([['Watch the lessons', 'Open a course and watch each video until you reach your department\'s required percentage.'], ['Pass the quiz', 'Answer the questions. Score at or above the pass mark to complete the course.'], ['Download your certificate', 'Your certificate is ready instantly, printed with the course name and your score.']] as $i => [$title, $text])
                    <div class="relative text-center">
                        <span class="mx-auto flex h-16 w-16 items-center justify-center rounded-full bg-white font-display text-2xl font-bold text-primary shadow-card ring-8 ring-primary/10">{{ $i + 1 }}</span>
                        <h3 class="mt-6 text-lg font-semibold">{{ $title }}</h3>
                        <p class="mx-auto mt-2 max-w-xs text-sm text-slate-500">{{ $text }}</p>
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    {{-- Call to action --}}
    <section class="mx-auto max-w-7xl px-4 py-24 sm:px-6 lg:px-8">
        <div class="relative overflow-hidden rounded-3xl bg-gradient-to-r from-primary to-accent px-8 py-14 text-center sm:px-16">
            <div class="dots-light absolute inset-0 opacity-30"></div>
            <span class="absolute -right-16 -top-16 h-56 w-56 rounded-full bg-white/10"></span>
            <span class="absolute -bottom-20 -left-10 h-48 w-48 rounded-full bg-secondary/30"></span>
            <h2 class="relative text-3xl font-bold text-white sm:text-4xl">Ready to start learning?</h2>
            <p class="relative mx-auto mt-3 max-w-xl text-white/80">Sign in with your college account and explore your department's courses.</p>
            <div class="relative mt-8 flex flex-wrap justify-center gap-3">
                <a href="{{ route('login') }}" class="btn bg-white px-6 py-3 text-base text-primary hover:bg-slate-100">Log in</a>
                @if ($signup)<a href="{{ route('register') }}" class="btn-orange px-6 py-3 text-base">Create an account</a>@endif
            </div>
        </div>
    </section>
</x-public-layout>
