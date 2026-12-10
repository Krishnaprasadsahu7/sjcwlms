{{-- Appearance preview: the student dashboard (student/dashboard.blade.php) with sample data only. --}}
<x-app-layout>
    <x-slot name="header"><x-breadcrumb :items="['Dashboard']" /></x-slot>

    <div class="space-y-6">
        <x-page-header :title="'Welcome back, Asha 👋'" subtitle="Pick up where you left off, or start a new course." />

        <section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <x-stat-card label="Courses in progress" :value="$stats['in_progress']" icon="book" tone="amber" />
            <x-stat-card label="Courses completed" :value="$stats['completed']" icon="check-circle" tone="violet" />
            <x-stat-card label="Quizzes passed" :value="$stats['passed']" icon="clipboard" tone="sky" />
            <x-stat-card label="Certificates earned" :value="$stats['certificates']" icon="award" tone="teal" :href="route('student.certificates.index')" />
        </section>

        <section class="card">
            <div class="card-head"><h2 class="section-title">{{ \App\Support\Appearance\Appearance::label('my_courses') }}</h2></div>
            <div class="grid gap-4 p-6 sm:grid-cols-2 xl:grid-cols-3">
                @foreach ($courses as $row)
                    <x-course-card :course="$row['course']" :enrollment="$row['enrollment']" />
                @endforeach
            </div>
        </section>
    </div>
</x-app-layout>
