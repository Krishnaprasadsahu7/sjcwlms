@php
    $me = auth()->user();
    $first = \Illuminate\Support\Str::of($me->name)->explode(' ')->first();
@endphp
<x-app-layout>
    <x-slot name="header"><x-breadcrumb :items="['Dashboard']" /></x-slot>

    <div class="mx-auto max-w-6xl space-y-8 px-4 py-8 sm:px-6 lg:px-8">
        <section class="relative overflow-hidden rounded-3xl bg-sidebar px-6 py-10 sm:px-10">
            <div class="pointer-events-none absolute -right-16 -top-24 h-72 w-72 rounded-full bg-primary/50 blur-3xl"></div>
            <div class="pointer-events-none absolute -bottom-28 left-1/3 h-64 w-64 rounded-full bg-accent/30 blur-3xl"></div>
            <div class="relative max-w-xl">
                <p class="text-sm font-medium text-sidebar-fg">Welcome back,</p>
                <h1 class="mt-1 text-3xl font-semibold tracking-tight text-white">{{ $first }} 👋</h1>
                <p class="mt-3 text-sm text-sidebar-fg">
                    @if ($me->department) {{ $me->department->name }} &middot; @endif
                    @if ($me->roll_number) Roll no. {{ $me->roll_number }} @endif
                </p>
            </div>
        </section>

        <section class="grid gap-4 sm:grid-cols-3">
            <x-stat-card label="Courses in progress" value="0" icon="book" />
            <x-stat-card label="Courses completed" value="0" icon="check-circle" tone="success" />
            <x-stat-card label="Certificates earned" value="0" icon="award" tone="accent" />
        </section>

        <section class="card">
            <div class="border-b border-slate-100 px-6 py-4">
                <h2 class="text-base font-semibold">My courses</h2>
            </div>
            <x-empty-state icon="book" title="No courses yet" text="Your department's certificate courses will appear here. Watch the lessons, pass the quiz and download your certificate." />
        </section>
    </div>
</x-app-layout>
