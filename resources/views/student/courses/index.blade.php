<x-app-layout>
    <x-slot name="header"><x-breadcrumb :items="['Courses', 'My courses']" /></x-slot>
    <div class="space-y-6">
        <x-page-header title="My courses" subtitle="Courses you are enrolled in, with your progress.">
            <x-slot name="actions">
                <a href="{{ route('student.catalogue') }}" class="btn-soft btn-sm"><x-icon name="book" class="h-4 w-4" /> Browse courses</a>
            </x-slot>
        </x-page-header>

        @if ($enrollments->isEmpty())
            <div class="card">
                <x-empty-state icon="cap" title="You have not enrolled in any course yet" text="Browse the catalogue to find your first course.">
                    <a href="{{ route('student.catalogue') }}" class="btn-primary mt-4">Browse courses</a>
                </x-empty-state>
            </div>
        @else
            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                @foreach ($enrollments as $enrollment)
                    <x-course-card :course="$enrollment->course" :enrollment="$enrollment" />
                @endforeach
            </div>
        @endif
    </div>
</x-app-layout>
