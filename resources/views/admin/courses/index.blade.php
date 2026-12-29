<x-app-layout>
    <x-slot name="header"><x-breadcrumb :items="['Manage', 'Courses']" /></x-slot>
    <div class="space-y-6">
        <x-page-header title="Courses" subtitle="Build lessons, assign faculty and publish courses for students.">
            <x-slot name="actions">
                @can('create', \App\Models\Course::class)
                    <a href="{{ route('admin.courses.create') }}" class="btn-primary"><x-icon name="plus" class="h-4 w-4" /> New course</a>
                @endcan
            </x-slot>
        </x-page-header>

        <x-flash />

        @if ($departments->isNotEmpty())
            <form method="GET" class="flex items-center gap-3">
                <select name="department_id" class="form-input max-w-xs" data-autosubmit>
                    <option value="">All departments</option>
                    @foreach ($departments as $d)
                        <option value="{{ $d->id }}" @selected(request('department_id') == $d->id)>{{ $d->name }}</option>
                    @endforeach
                </select>
                <noscript><button class="btn-soft btn-sm">Filter</button></noscript>
            </form>
        @endif

        <div class="table-wrap">
            <table class="data-table">
                <thead><tr><th>Course</th><th>Department</th><th>Lessons</th><th>Dates</th><th>Status</th><th class="text-right">Actions</th></tr></thead>
                <tbody>
                @forelse ($courses as $course)
                    <tr>
                        <td>
                            <div class="flex items-center gap-3">
                                @if ($course->cover_path)
                                    <img src="{{ \App\Support\PublicMedia::url($course->cover_path) }}" alt="" class="h-10 w-16 rounded-lg object-cover ring-1 ring-slate-200">
                                @else
                                    <span class="tile-violet h-10 w-10"><x-icon name="book" class="h-5 w-5" /></span>
                                @endif
                                <span class="font-medium text-slate-900">{{ $course->title }}</span>
                            </div>
                        </td>
                        <td>{{ $course->department->name }}</td>
                        <td>{{ $course->lessons_count }}</td>
                        <td class="whitespace-nowrap">@include('admin.courses._dates')</td>
                        <td><x-status-badge :status="$course->status" /></td>
                        <td>
                            <div class="flex items-center justify-end gap-4">
                                <a href="{{ route('admin.courses.learners', $course) }}" class="link-action">Learners</a>
                                <a href="{{ route('admin.courses.edit', $course) }}" class="link-action">Manage</a>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6"><x-empty-state icon="book" title="No courses yet" text="Courses you create or are assigned to will appear here." /></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-app-layout>
