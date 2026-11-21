{{-- Original decorative composition: a course card with floating progress, quiz and certificate chips. --}}
<div {{ $attributes->merge(['class' => 'relative mx-auto w-full max-w-md select-none']) }} aria-hidden="true">
    {{-- Backdrop shapes --}}
    <div class="absolute -right-6 -top-6 h-64 w-64 rounded-[3rem] bg-primary/10 rotate-6"></div>
    <div class="dots absolute -bottom-6 -left-8 h-32 w-40 opacity-70"></div>
    <svg class="absolute -left-10 top-6 h-16 w-16 text-secondary" viewBox="0 0 64 64" fill="none"><path d="M6 40c8-16 18-16 26 0s18 16 26 0" stroke="currentColor" stroke-width="5" stroke-linecap="round"/></svg>
    <span class="absolute -right-3 bottom-24 h-5 w-5 rounded-full bg-accent"></span>
    <span class="absolute left-1/3 -top-4 h-3 w-3 rounded-full bg-success"></span>

    {{-- Course card --}}
    <div class="relative rounded-3xl bg-white p-4 shadow-lift">
        <div class="relative flex aspect-video items-center justify-center overflow-hidden rounded-2xl bg-gradient-to-br from-primary via-primary to-accent">
            <div class="dots-light absolute inset-0 opacity-50"></div>
            <span class="absolute -bottom-10 -right-10 h-36 w-36 rounded-full bg-white/10"></span>
            <span class="relative flex h-16 w-16 items-center justify-center rounded-full bg-white text-primary shadow-lg ring-8 ring-white/25">
                <svg class="ms-1 h-7 w-7" viewBox="0 0 24 24" fill="currentColor"><path d="M8 5.14v13.72a1 1 0 0 0 1.52.85l11.03-6.86a1 1 0 0 0 0-1.7L9.52 4.29A1 1 0 0 0 8 5.14Z"/></svg>
            </span>
        </div>
        <div class="px-1 pb-1 pt-4">
            <div class="flex items-center gap-2">
                <span class="badge-orange">Certificate course</span>
                <span class="badge-primary">8 lessons</span>
            </div>
            <p class="mt-3 font-display text-lg font-semibold text-ink">Foundations of Pharmacology</p>
            <div class="mt-3 flex items-center gap-3">
                <div class="h-2 flex-1 overflow-hidden rounded-full bg-slate-100"><div class="h-full w-3/4 rounded-full bg-gradient-to-r from-success to-primary"></div></div>
                <span class="text-xs font-semibold text-slate-500">75%</span>
            </div>
        </div>
    </div>

    {{-- Floating chips --}}
    <div class="absolute -left-6 top-1/3 flex animate-float items-center gap-3 rounded-2xl bg-white px-4 py-3 shadow-lift sm:-left-12">
        <span class="tile-teal h-10 w-10 rounded-xl"><x-icon name="check-circle" class="h-5 w-5" /></span>
        <span><span class="block text-xs text-slate-500">Quiz score</span><span class="block font-display text-base font-bold text-ink">92%</span></span>
    </div>
    <div class="absolute -right-4 -bottom-6 flex animate-float-slow items-center gap-3 rounded-2xl bg-white px-4 py-3 shadow-lift sm:-right-10">
        <span class="tile-amber h-10 w-10 rounded-xl"><x-icon name="award" class="h-5 w-5" /></span>
        <span><span class="block text-xs text-slate-500">Certificate</span><span class="block font-display text-base font-bold text-ink">Earned!</span></span>
    </div>
</div>
