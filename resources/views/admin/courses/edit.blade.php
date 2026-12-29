<x-app-layout>
    <x-slot name="header"><x-breadcrumb :items="['Manage', 'Courses', $course->title]" /></x-slot>
    <div class="max-w-3xl space-y-6">
        <x-page-header :title="$course->title" :subtitle="$course->department->name">
            <x-slot name="actions">
                @include('admin.courses._dates')
                <x-status-badge :status="$course->status" />
                <a href="{{ route('admin.courses.learners', $course) }}" class="btn-secondary btn-sm"><x-icon name="chart" class="h-4 w-4" /> Learners</a>
                <a href="{{ route('admin.courses.quiz.edit', $course) }}" class="btn-secondary btn-sm"><x-icon name="clipboard" class="h-4 w-4" /> Quiz <span class="badge-neutral !px-1.5 !py-0">{{ $course->questions_count }}</span><span class="sr-only">{{ \Illuminate\Support\Str::plural('question', $course->questions_count) }}</span></a>
                @if ($course->status === \App\Enums\CourseStatus::Draft)
                    <form method="POST" action="{{ route('admin.courses.publish', $course) }}">@csrf<button class="btn-primary btn-sm">Publish</button></form>
                @elseif ($course->status === \App\Enums\CourseStatus::Published)
                    <form method="POST" action="{{ route('admin.courses.archive', $course) }}">@csrf<button class="btn-soft btn-sm">Archive</button></form>
                @else
                    <form method="POST" action="{{ route('admin.courses.unarchive', $course) }}">@csrf<button class="btn-primary btn-sm">Unarchive</button></form>
                @endif
            </x-slot>
        </x-page-header>

        @if ($course->requiresFinalQuiz() && $course->status === \App\Enums\CourseStatus::Published && $course->questions_count === 0)
            <div class="alert-warning" role="alert">
                <x-icon name="clock" class="h-5 w-5 shrink-0" />
                <div class="flex flex-1 flex-wrap items-center justify-between gap-3">
                    <span><strong>No quiz yet:</strong> students can't finish this course until the quiz has questions.</span>
                    <a href="{{ route('admin.courses.quiz.edit', $course) }}" class="btn-soft btn-sm">Add questions</a>
                </div>
            </div>
        @endif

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

        <div class="card" id="lessons">
            <div class="card-head flex items-center justify-between gap-3">
                <h2 class="font-display text-base font-semibold text-ink">Lessons</h2>
                <a href="{{ route('admin.courses.lessons.create', $course) }}" class="btn-soft btn-sm"><x-icon name="plus" class="h-4 w-4" /> Add lesson</a>
            </div>
            @php
                $lessonIds = $course->lessons->pluck('id')->all();
            @endphp
            @forelse ($course->lessons as $lesson)
                @php $i = $loop->index; @endphp
                <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 px-6 py-3 first:border-t-0">
                    <div class="min-w-0">
                        <span class="text-sm font-medium text-slate-900">{{ $loop->iteration }}. {{ $lesson->title }}</span>
                        <span class="ms-2 text-sm text-slate-500">
                            @if ($lesson->hasVideo())
                                Video{{ $lesson->video_duration_seconds ? ' · '.gmdate($lesson->video_duration_seconds >= 3600 ? 'G:i:s' : 'i:s', $lesson->video_duration_seconds) : '' }}
                            @else
                                Text
                            @endif
                            @if ($lesson->notes_pdf_path) · PDF @endif
                        </span>
                        @if ($lesson->isVideoUnavailable())
                            <span class="badge-danger ms-2" title="YouTube reports this video as private or missing. Set it to Public or Unlisted, or replace the link.">Video unavailable</span>
                        @endif
                        {{-- The switches only take effect on a lesson that has questions. --}}
                        @if ($lesson->questions_count && $lesson->quiz_gates_next)
                            <span class="badge-orange ms-2">Must pass to move on</span>
                        @endif
                        @if ($lesson->questions_count && $lesson->quiz_required_for_certificate)
                            <span class="badge-purple ms-2">Needed for certificate</span>
                        @endif
                    </div>
                    <div class="flex items-center gap-3">
                        @foreach ([-1 => 'Move up', 1 => 'Move down'] as $dir => $label)
                            @php $j = $i + $dir; @endphp
                            @if (isset($lessonIds[$j]))
                                @php
                                    $order = $lessonIds;
                                    [$order[$i], $order[$j]] = [$order[$j], $order[$i]];
                                @endphp
                                <form method="POST" action="{{ route('admin.courses.lessons.reorder', $course) }}">
                                    @csrf
                                    @foreach ($order as $id)<input type="hidden" name="lesson_ids[]" value="{{ $id }}">@endforeach
                                    <button class="link-action" title="{{ $label }}" aria-label="{{ $label }}: {{ $lesson->title }}">{{ $dir < 0 ? 'Up' : 'Down' }}</button>
                                </form>
                            @endif
                        @endforeach
                        <a href="{{ route('admin.lessons.quiz.edit', $lesson) }}" class="link-action" aria-label="{{ $lesson->questions_count ? 'Quiz' : 'Add quiz' }}: {{ $lesson->title }}">
                            {{ $lesson->questions_count ? 'Quiz: '.$lesson->questions_count.' '.\Illuminate\Support\Str::plural('question', $lesson->questions_count) : 'Add quiz' }}
                        </a>
                        <a href="{{ route('admin.lessons.edit', $lesson) }}" class="link-action">Edit</a>
                        <form method="POST" action="{{ route('admin.lessons.destroy', $lesson) }}" data-confirm="{{ $lesson->questions_count ? 'Delete this lesson, every student\'s progress on it, its quiz questions and every student\'s attempts on them?' : 'Delete this lesson and every student\'s progress on it?' }}">
                            @csrf
                            @method('DELETE')
                            <button class="link-danger">Delete</button>
                        </form>
                    </div>
                </div>
            @empty
                <x-empty-state icon="book" title="No lessons yet" text="Add a video, notes or a PDF as the first lesson." />
            @endforelse
        </div>
    </div>
</x-app-layout>
