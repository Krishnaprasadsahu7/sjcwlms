@php
    $me = auth()->user();
    $first = \Illuminate\Support\Str::of($me->name)->explode(' ')->first();
@endphp
<x-app-layout>
    <x-slot name="header"><x-breadcrumb :items="['Dashboard']" /></x-slot>

    <div class="mx-auto max-w-6xl space-y-8 px-4 py-8 sm:px-6 lg:px-8">
        <section class="relative overflow-hidden rounded-3xl bg-hero px-6 py-10 shadow-xl shadow-violet-900/20 sm:px-10">
            <div class="pointer-events-none absolute -right-16 -top-24 h-72 w-72 rounded-full bg-fuchsia-400/40 blur-3xl"></div>
            <div class="pointer-events-none absolute -bottom-28 left-1/3 h-64 w-64 rounded-full bg-teal-300/30 blur-3xl"></div>
            <svg class="pointer-events-none absolute right-8 top-1/2 hidden h-40 w-40 -translate-y-1/2 text-white/10 sm:block" viewBox="0 0 100 100" fill="none" stroke="currentColor" stroke-width="1"><circle cx="50" cy="50" r="48"/><circle cx="50" cy="50" r="34"/><circle cx="50" cy="50" r="20"/></svg>
            <div class="relative max-w-xl">
                <p class="text-sm font-medium text-violet-200">Welcome back,</p>
                <h1 class="mt-1 font-display text-4xl font-semibold tracking-tight text-white">{{ $first }} 👋</h1>
                <p class="mt-3 inline-flex items-center gap-2 rounded-full bg-white/10 px-3 py-1 text-xs font-medium text-white ring-1 ring-white/20">
                    @if ($me->department) {{ $me->department->name }} &middot; @endif
                    @if ($me->roll_number) Roll no. {{ $me->roll_number }} @endif
                </p>
            </div>
        </section>

        <section class="grid gap-4 sm:grid-cols-3">
            <x-stat-card label="Courses in progress" value="0" icon="book" tone="violet" hint="Keep going!" />
            <x-stat-card label="Courses completed" value="0" icon="check-circle" tone="teal" hint="Watched and passed" />
            <x-stat-card label="Certificates earned" value="0" icon="award" tone="amber" hint="Ready to download" />
        </section>

        <section class="card">
            <div class="border-b border-slate-100 px-6 py-4">
                <h2 class="section-title">My courses</h2>
            </div>
            <x-empty-state icon="book" title="No courses yet" text="Your department's certificate courses will appear here. Watch the lessons, pass the quiz and download your certificate." />
        </section>
    </div>
</x-app-layout>
