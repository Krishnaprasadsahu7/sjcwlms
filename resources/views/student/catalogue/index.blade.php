<x-app-layout>
    <x-slot name="header"><x-breadcrumb :items="['Courses', 'Browse']" /></x-slot>
    <div class="space-y-6">
        <x-page-header title="Browse courses" subtitle="Find a course and enrol to start learning." />

        <form method="GET" class="flex flex-col gap-3 sm:flex-row sm:items-center">
            <input type="search" name="q" value="{{ request('q') }}" maxlength="100" placeholder="Search courses" class="form-input sm:max-w-xs" aria-label="Search courses">
            <select name="department" class="form-input sm:max-w-xs" aria-label="Department" onchange="this.form.submit()">
                <option value="">All departments</option>
                @foreach ($departments as $d)
                    <option value="{{ $d->id }}" @selected(request('department') == $d->id)>{{ $d->name }}</option>
                @endforeach
            </select>
            <button class="btn-soft btn-sm"><x-icon name="filter" class="h-4 w-4" /> Filter</button>
        </form>

        @if ($courses->isEmpty())
            <div class="card"><x-empty-state icon="book" title="No courses found" text="Try a different search or department." /></div>
        @else
            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                @foreach ($courses as $course)
                    <x-course-card :course="$course" :enrollment="$enrollments->get($course->id)" />
                @endforeach
            </div>
            {{ $courses->links() }}
        @endif
    </div>
</x-app-layout>
