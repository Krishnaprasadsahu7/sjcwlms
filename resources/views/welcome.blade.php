@php
    $college = \App\Support\Settings::get('college_name');
    $signup = Route::has('register') && \App\Support\Settings::get('signup_enabled');
    $look = \App\Support\Appearance\Appearance::live();
    // null = the built-in hero; otherwise a validated colour or a /branding image.
    $background = \App\Support\Appearance\Appearance::background($look);
    $dark = $background['dark'] ?? false;
    $heading = $look['login']['welcome_heading'];
    $text = $look['login']['welcome_text'];
@endphp
<x-public-layout>
    <x-slot name="nav">
        <a href="#courses" class="hover:text-primary">Courses</a>
        @if ($departments->isNotEmpty())<a href="#departments" class="hover:text-primary">Departments</a>@endif
        <a href="{{ route('verify.index') }}" class="hover:text-primary">Verify</a>
    </x-slot>

    {{-- Hero --}}
    <section class="relative overflow-hidden bg-cover bg-center" @if ($background) style="{{ $background['style'] }}" @endif>
        @if (! $background)
            <span class="absolute -left-32 top-10 h-72 w-72 rounded-full bg-primary/[0.06]"></span>
            <span class="dots absolute right-0 top-0 h-40 w-56 opacity-40"></span>
        @elseif ($background['image'])
            <span class="absolute inset-0 bg-ink/55"></span>
        @endif
        <div class="relative mx-auto grid max-w-7xl items-center gap-16 px-4 py-16 sm:px-6 lg:grid-cols-2 lg:px-8 lg:py-20">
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

                {{-- Search: a plain GET, so it works without JavaScript. --}}
                <form method="GET" action="{{ route('home') }}#courses" role="search" class="mt-8 flex max-w-xl flex-col gap-3 sm:flex-row">
                    @if ($departmentCode !== '')<input type="hidden" name="department" value="{{ $departmentCode }}">@endif
                    <input type="search" name="q" value="{{ $q }}" maxlength="100" placeholder="Search courses" aria-label="Search courses"
                           class="w-full min-w-0 flex-1 rounded-xl border-slate-200 bg-white px-4 py-3 text-base text-ink shadow-card placeholder:text-slate-400 focus:border-primary focus:ring-4 focus:ring-primary/20">
                    <button type="submit" class="btn-orange px-6 py-3 text-base">Search</button>
                </form>

                <dl class="mt-8 flex flex-wrap gap-x-8 gap-y-4">
                    @foreach ([
                        [$stats['courses'], \Illuminate\Support\Str::plural('course', $stats['courses'])],
                        [$stats['departments'], \Illuminate\Support\Str::plural('department', $stats['departments'])],
                        [$stats['certificates'], \Illuminate\Support\Str::plural('certificate', $stats['certificates']).' issued'],
                    ] as [$number, $label])
                        <div class="flex flex-col-reverse">
                            <dt class="text-sm font-medium {{ $dark ? 'text-white/80' : 'text-slate-500' }}">{{ $label }}</dt>
                            <dd class="font-display text-3xl font-bold {{ $dark ? 'text-white' : 'text-ink' }}">{{ number_format($number) }}</dd>
                        </div>
                    @endforeach
                </dl>
                @if ($stats['new_this_month'] > 0)
                    <a href="{{ $justAdded->isNotEmpty() ? '#just-added' : '#courses' }}" class="badge mt-5 bg-success/10 px-3 py-1.5 text-sm text-success {{ $dark ? '!bg-white' : '' }}">
                        <x-icon name="sparkles" class="h-4 w-4" /> {{ $stats['new_this_month'] }} new {{ \Illuminate\Support\Str::plural('course', $stats['new_this_month']) }} this month
                    </a>
                @endif
            </div>
            @if ($look['login']['banners'] !== [])
                <x-banner-slider :appearance="$look" class="w-full min-w-0" />
            @else
                <x-hero-illustration class="lg:ms-auto" />
            @endif
        </div>
    </section>

    @if ($justAdded->isNotEmpty())
        <section id="just-added" class="mx-auto max-w-7xl scroll-mt-24 px-4 pt-14 sm:px-6 lg:px-8" aria-labelledby="just-added-title">
            <div class="flex flex-wrap items-end justify-between gap-2">
                <div>
                    <h2 id="just-added-title" class="text-2xl font-bold sm:text-3xl">Just <span class="highlight">added</span></h2>
                    <p class="mt-2 text-sm text-slate-500">New courses from the last 30 days.</p>
                </div>
                <a href="#courses" class="link-action">See all courses</a>
            </div>
            <div class="mt-6 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($justAdded as $course)
                    <x-public-course-card :course="$course" />
                @endforeach
            </div>
        </section>
    @endif

    @if ($departments->isNotEmpty())
        <section id="departments" class="mt-14 scroll-mt-24 bg-primary/[0.04] py-12" aria-labelledby="departments-title">
            <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                <h2 id="departments-title" class="text-2xl font-bold sm:text-3xl">Departments</h2>
                <div class="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
                    @foreach ($departments as $department)
                        <a href="{{ route('home', ['department' => $department->code]) }}#courses"
                           class="card flex min-w-0 items-center gap-4 p-4 transition duration-300 hover:-translate-y-1 hover:shadow-lift focus:outline-none focus-visible:ring-4 focus-visible:ring-primary/25">
                            <x-department-mark :department="$department" size="h-12 w-12 rounded-xl text-base" />
                            <span class="min-w-0">
                                <span class="block break-words font-display font-semibold text-ink">{{ $department->name }}</span>
                                <span class="mt-0.5 flex flex-wrap items-center gap-2 text-xs text-slate-500">
                                    {{ $department->published_courses_count }} {{ \Illuminate\Support\Str::plural('course', $department->published_courses_count) }}
                                    @if ($department->new_courses_count > 0)<span class="badge-success px-1.5 py-0.5">{{ $department->new_courses_count }} new</span>@endif
                                </span>
                            </span>
                        </a>
                    @endforeach
                </div>
            </div>
        </section>
    @endif

    <section id="courses" class="mx-auto max-w-7xl scroll-mt-24 px-4 py-14 sm:px-6 lg:px-8" aria-labelledby="courses-title">
        <h2 id="courses-title" class="text-2xl font-bold sm:text-3xl">All courses</h2>

        @if ($stats['courses'] === 0 && $courses->total() === 0)
            <div class="card mt-6">
                <x-empty-state icon="book" title="Courses are coming soon" text="Our departments are preparing their first courses.">
                    @auth
                        <a href="{{ route('dashboard') }}" class="btn-primary mt-5">Go to dashboard</a>
                    @else
                        <a href="{{ route('login') }}" class="btn-primary mt-5">Log in</a>
                    @endauth
                </x-empty-state>
            </div>
        @else
            @if ($departments->isNotEmpty())
                <nav class="mt-5 flex flex-wrap gap-2" aria-label="Filter courses by department">
                    @foreach ($departments->pluck('name', 'code')->prepend('All', '') as $code => $name)
                        @php $active = (string) $code === $departmentCode; @endphp
                        <a href="{{ route('home', array_filter(['department' => (string) $code, 'q' => $q], fn ($v) => $v !== '')) }}#courses"
                           @if ($active) aria-current="true" @endif
                           class="max-w-full break-words rounded-full px-4 py-2 text-sm font-semibold transition focus:outline-none focus-visible:ring-4 focus-visible:ring-primary/25 {{ $active ? 'bg-primary text-primary-fg' : 'bg-slate-100 text-slate-600 hover:bg-primary/10 hover:text-primary' }}">{{ $name }}</a>
                    @endforeach
                </nav>
            @endif

            @if ($q !== '')
                <p class="mt-4 break-words text-sm text-slate-500">{{ $courses->total() }} {{ \Illuminate\Support\Str::plural('result', $courses->total()) }} for “{{ $q }}”. <a href="{{ route('home') }}#courses" class="link-action">Clear</a></p>
            @endif

            @if ($courses->total() === 0)
                <div class="card mt-6">
                    <x-empty-state icon="book" title="No courses match" text="Try a different search or department.">
                        <a href="{{ route('home') }}#courses" class="btn-soft mt-5">Show all courses</a>
                    </x-empty-state>
                </div>
            @elseif ($courses->isEmpty())
                <div class="card mt-6">
                    <x-empty-state icon="book" title="There is no such page" text="The list is shorter than that.">
                        <a href="{{ $courses->url(1) }}" class="btn-soft mt-5">Back to page 1</a>
                    </x-empty-state>
                </div>
            @else
                <div class="mt-6 grid gap-5 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
                    @foreach ($courses as $course)
                        <x-public-course-card :course="$course" />
                    @endforeach
                </div>
                <div class="mt-8">{{ $courses->links() }}</div>
            @endif
        @endif
    </section>

    <section id="verify" class="mx-auto max-w-7xl scroll-mt-24 px-4 sm:px-6 lg:px-8" aria-labelledby="verify-title">
        <div class="card grid items-center gap-6 p-6 sm:p-8 lg:grid-cols-2">
            <div class="flex items-start gap-4">
                <span class="tile-teal h-12 w-12"><x-icon name="award" class="h-6 w-6" /></span>
                <div class="min-w-0">
                    <h2 id="verify-title" class="text-xl font-bold">Verify a certificate</h2>
                    <p class="mt-1 text-sm text-slate-500">Enter the certificate number printed on the certificate.</p>
                </div>
            </div>
            <form method="GET" action="{{ route('verify.index') }}" class="flex flex-col gap-3 sm:flex-row">
                <input type="text" name="number" maxlength="40" required placeholder="PHAR-2026-000123" aria-label="Certificate number" autocomplete="off" autocapitalize="characters" spellcheck="false"
                       class="form-input !mt-0 min-w-0 flex-1 py-3 font-mono">
                <button type="submit" class="btn-primary px-6 py-3">Verify</button>
            </form>
        </div>
    </section>

    {{-- Call to action --}}
    <section class="mx-auto max-w-7xl px-4 py-14 sm:px-6 lg:px-8">
        <div class="relative overflow-hidden rounded-3xl bg-gradient-to-r from-primary to-accent px-8 py-14 text-center sm:px-16">
            <div class="dots-light absolute inset-0 opacity-30"></div>
            <span class="absolute -right-16 -top-16 h-56 w-56 rounded-full bg-white/10"></span>
            <span class="absolute -bottom-20 -left-10 h-48 w-48 rounded-full bg-secondary/30"></span>
            <h2 class="relative text-3xl font-bold text-white sm:text-4xl">Ready to start learning?</h2>
            <p class="relative mx-auto mt-3 max-w-xl text-white/80">Sign in with your college account and explore your department's courses.</p>
            <div class="relative mt-8 flex flex-wrap justify-center gap-3">
                @auth
                    <a href="{{ route('dashboard') }}" class="btn bg-white px-6 py-3 text-base text-primary hover:bg-slate-100">Go to dashboard</a>
                @else
                    <a href="{{ route('login') }}" class="btn bg-white px-6 py-3 text-base text-primary hover:bg-slate-100">Log in</a>
                    @if ($signup)<a href="{{ route('register') }}" class="btn-orange px-6 py-3 text-base">Create an account</a>@endif
                @endauth
            </div>
        </div>
    </section>
</x-public-layout>
