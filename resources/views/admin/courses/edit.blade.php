<x-app-layout>
    <x-slot name="header"><x-breadcrumb :items="['Manage', 'Courses', $course->title]" /></x-slot>
    <div class="max-w-3xl space-y-6">
        <x-page-header :title="$course->title" :subtitle="$course->department->name">
            <x-slot name="actions">
                <x-status-badge :status="$course->status" />
                @if ($course->status === \App\Enums\CourseStatus::Draft)
                    <form method="POST" action="{{ route('admin.courses.publish', $course) }}">@csrf<button class="btn-primary btn-sm">Publish</button></form>
                @elseif ($course->status === \App\Enums\CourseStatus::Published)
                    <form method="POST" action="{{ route('admin.courses.archive', $course) }}">@csrf<button class="btn-soft btn-sm">Archive</button></form>
                @else
                    <form method="POST" action="{{ route('admin.courses.unarchive', $course) }}">@csrf<button class="btn-primary btn-sm">Unarchive</button></form>
                @endif
            </x-slot>
        </x-page-header>

        {{-- x-form-card renders flash messages and validation errors for the whole page. --}}
        <x-form-card :action="route('admin.courses.update', $course)" method="PUT" files submit="Save changes" :cancel="route('admin.courses.index')">
            @include('admin.courses._fields')
        </x-form-card>

        @can('assignFaculty', $course)
            <form method="POST" action="{{ route('admin.courses.faculty', $course) }}" class="card">
                @csrf
                @method('PUT')
                <div class="card-head"><h2 class="font-display text-base font-semibold text-ink">Faculty</h2></div>
                <div class="space-y-3 p-6">
                    @forelse ($departmentFaculty as $f)
                        <label class="flex items-center gap-3">
                            <input type="checkbox" name="faculty_ids[]" value="{{ $f->id }}" class="form-check" @checked($course->faculty->contains($f->id))>
                            <span class="text-sm text-slate-700">{{ $f->name }}</span>
                        </label>
                    @empty
                        <p class="text-sm text-slate-500">This department has no faculty yet.</p>
                    @endforelse
                </div>
                <div class="flex justify-end rounded-b-2xl border-t border-slate-100 bg-slate-50 px-6 py-4"><button class="btn-primary">Save faculty</button></div>
            </form>
        @else
            <div class="card">
                <div class="card-head"><h2 class="font-display text-base font-semibold text-ink">Faculty</h2></div>
                <p class="p-6 text-sm text-slate-600">{{ $course->faculty->pluck('name')->join(', ') ?: 'None assigned' }}</p>
            </div>
        @endcan

        {{-- Lessons card: read-only for now; lesson editing is added with the lesson routes. --}}
        <div class="card" id="lessons">
            <div class="card-head"><h2 class="font-display text-base font-semibold text-ink">Lessons</h2></div>
            @forelse ($course->lessons as $lesson)
                <div class="flex items-center justify-between gap-4 border-t border-slate-100 px-6 py-3 first:border-t-0">
                    <span class="text-sm font-medium text-slate-900">{{ $loop->iteration }}. {{ $lesson->title }}</span>
                    <span class="text-sm text-slate-500">
                        @if ($lesson->hasVideo())
                            Video{{ $lesson->video_duration_seconds ? ' · '.gmdate($lesson->video_duration_seconds >= 3600 ? 'G:i:s' : 'i:s', $lesson->video_duration_seconds) : '' }}
                        @else
                            Text
                        @endif
                    </span>
                </div>
            @empty
                <x-empty-state icon="book" title="No lessons yet" text="Lessons will be added here." />
            @endforelse
        </div>
    </div>
</x-app-layout>
