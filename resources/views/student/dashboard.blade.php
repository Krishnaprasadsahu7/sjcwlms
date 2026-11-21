@php($first = \Illuminate\Support\Str::of(auth()->user()->name)->explode(' ')->first())
<x-app-layout>
    <x-slot name="header"><x-breadcrumb :items="['Dashboard']" /></x-slot>

    <div class="space-y-6">
        <x-page-header :title="'Welcome back, '.$first.' 👋'" subtitle="Pick up where you left off, or start a new course." />

        <section class="grid gap-4 sm:grid-cols-3">
            <x-stat-card label="Courses in progress" value="0" icon="book" tone="amber" />
            <x-stat-card label="Courses completed" value="0" icon="check-circle" tone="violet" />
            <x-stat-card label="Certificates earned" value="0" icon="award" tone="teal" />
        </section>

        <section class="card">
            <div class="card-head"><h2 class="section-title">My courses</h2><span class="badge-primary">Coming soon</span></div>
            <x-empty-state icon="book" title="No courses yet" text="Your department's certificate courses will appear here. Watch the lessons, pass the quiz and download your certificate." />
        </section>
    </div>
</x-app-layout>
