@php
    $user = auth()->user();
    $isStudent = $user?->role === \App\Enums\Role::Student;
    $signup = Route::has('register') && \App\Support\Settings::get('signup_enabled');
    $department = $course->department;
    // Only teachers still in the course's department, as on the home cards.
    $teachers = $course->faculty->where('department_id', $course->department_id)->pluck('name');
    $count = $lessons->count().' '.\Illuminate\Support\Str::plural('lesson', $lessons->count());
    $length = $totalSeconds > 0 ? \App\Support\Duration::total($totalSeconds) : null;
    // A guest following this link is asked to log in and then lands on the course.
    $courseUrl = route('student.courses.show', $course);
@endphp
<x-public-layout :title="$course->title">
    <div x-data="coursePreview">
        <section class="relative overflow-hidden bg-primary/[0.04]" aria-labelledby="course-title">
            <span class="dots absolute right-0 top-0 h-40 w-56 opacity-40" aria-hidden="true"></span>
            <div class="relative mx-auto grid max-w-7xl gap-8 px-4 py-10 sm:px-6 lg:grid-cols-5 lg:items-center lg:px-8 lg:py-14">
                <div class="min-w-0 lg:col-span-3">
                    <a href="{{ route('home') }}#courses" class="link-action inline-flex items-center gap-1.5 text-sm"><x-icon name="arrow-left" class="h-4 w-4" /> All courses</a>
                    <div class="mt-5 flex min-w-0 items-center gap-2">
                        <x-department-mark :department="$department" size="h-8 w-8 rounded-lg text-xs" />
                        <span class="min-w-0 break-words text-sm font-semibold text-slate-700">{{ $department->name }}</span>
                    </div>
                    <h1 id="course-title" class="mt-4 break-words text-3xl font-bold leading-tight sm:text-4xl lg:text-5xl">{{ $course->title }}</h1>
                    @if ($teachers->isNotEmpty())
                        <p class="mt-3 break-words text-sm text-slate-500">Taught by <span class="font-semibold text-slate-700">{{ $teachers->implode(', ') }}</span></p>
                    @endif
                    <ul class="mt-5 flex flex-wrap gap-2 text-sm font-medium text-slate-600">
                        <li class="inline-flex items-center gap-1.5 rounded-full bg-white px-3 py-1.5 shadow-card"><x-icon name="book" class="h-4 w-4 text-primary" /> {{ $count }}</li>
                        @if ($length)
                            <li class="inline-flex items-center gap-1.5 rounded-full bg-white px-3 py-1.5 shadow-card"><x-icon name="clock" class="h-4 w-4 text-primary" /> {{ $length }}</li>
                        @endif
                        @foreach (['Starts' => $course->starts_on, 'Ends' => $course->ends_on] as $label => $date)
                            @if ($date)
                                <li class="inline-flex items-center gap-1.5 rounded-full bg-white px-3 py-1.5 shadow-card"><x-icon name="clock" class="h-4 w-4 text-primary" /> {{ $label }} {{ $date->format('d M Y') }}</li>
                            @endif
                        @endforeach
                        @if ($hasCourseQuiz)
                            <li class="inline-flex items-center gap-1.5 rounded-full bg-white px-3 py-1.5 shadow-card"><x-icon name="award" class="h-4 w-4 text-primary" /> Quiz + certificate</li>
                        @endif
                    </ul>
                    @if (filled($course->description))
                        <p class="mt-6 max-w-2xl whitespace-pre-line break-words text-slate-500">{{ $course->description }}</p>
                    @endif

                    @if ($course->hasEnded())
                        <div class="alert-warning mt-6"><x-icon name="clock" /><span>{{ $course->enrolmentClosedMessage() }}</span></div>
                    @endif

                    <div class="mt-8 flex flex-wrap gap-3">
                        @guest
                            @if (! $course->hasEnded())
                                <a href="{{ $courseUrl }}" class="btn-orange px-6 py-3 text-base">Log in to enrol</a>
                                @if ($signup)<a href="{{ route('register') }}" class="btn-soft px-6 py-3 text-base">Create an account</a>@endif
                            @endif
                        @else
                            @if ($isStudent)
                                <a href="{{ $courseUrl }}" class="btn-orange px-6 py-3 text-base">Go to course</a>
                            @else
                                @can('update', $course)
                                    <a href="{{ route('admin.courses.edit', $course) }}" class="btn-primary px-6 py-3 text-base">Open in admin</a>
                                @endcan
                            @endif
                        @endguest
                    </div>
                </div>
                <x-course-cover :course="$course" class="w-full min-w-0 rounded-3xl shadow-lift lg:col-span-2" />
            </div>
        </section>

        <div class="mx-auto max-w-4xl px-4 py-12 sm:px-6 lg:px-8">
            <section x-ref="player" class="scroll-mt-24" aria-label="Preview">
                @if ($first)
                    <p class="text-sm font-semibold text-primary">Free preview</p>
                    <h2 x-ref="title" x-text="title" aria-live="polite" class="mt-1 break-words text-xl font-bold">{{ $first->title }}</h2>
                    <div class="mt-4 aspect-video overflow-hidden rounded-2xl bg-ink shadow-lift">
                        <iframe x-ref="frame" src="https://www.youtube-nocookie.com/embed/{{ $first->youtube_video_id }}" title="Lesson preview video"
                                class="h-full w-full" allow="autoplay; encrypted-media; picture-in-picture; fullscreen"
                                referrerpolicy="strict-origin-when-cross-origin"></iframe>
                    </div>
                @else
                    <x-course-cover :course="$course" class="rounded-2xl shadow-lift">
                        <div class="absolute inset-0 flex flex-col items-center justify-center gap-3 bg-ink/65 p-4 text-center">
                            <x-icon name="lock" class="h-8 w-8 text-white" />
                            <p class="font-display text-lg font-semibold text-white">{{ $course->hasEnded() && (! $user || $isStudent) ? 'This course has ended' : (! $user ? 'Log in to start watching' : ($isStudent ? 'Open the course to start watching' : 'No free preview for this course yet')) }}</p>
                            @if (! $user)<a href="{{ $courseUrl }}" class="btn bg-white text-primary hover:bg-slate-100">Log in</a>@endif
                        </div>
                    </x-course-cover>
                @endif
            </section>

            <section class="mt-12" aria-labelledby="content-title">
                <h2 id="content-title" class="text-2xl font-bold sm:text-3xl">Course <span class="highlight">content</span></h2>
                <p class="mt-2 text-sm text-slate-500">{{ $count }}{{ $length ? ' · '.$length : '' }}</p>

                @if ($lessons->isEmpty())
                    <div class="card mt-6">
                        <x-empty-state icon="book" title="Lessons are coming soon" text="The teachers are still preparing this course." />
                    </div>
                @else
                    <ol class="card mt-6 divide-y divide-slate-100 overflow-hidden">
                        @foreach ($lessons as $lesson)
                            <li data-lesson="{{ $lesson->id }}" class="flex flex-wrap items-center gap-x-4 gap-y-2 p-4 sm:flex-nowrap">
                                <span class="tile-teal h-9 w-9 shrink-0 text-sm font-bold">{{ $loop->iteration }}</span>
                                <div class="min-w-0 flex-1">
                                    <p class="break-words font-semibold text-ink">{{ $lesson->title }}</p>
                                    <p class="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs font-medium text-slate-500">
                                        <span class="inline-flex items-center gap-1.5">
                                            <x-icon :name="$lesson->hasVideo() ? 'monitor' : 'text'" class="h-4 w-4" /> {{ $lesson->hasVideo() ? 'Video' : 'Notes' }}
                                        </span>
                                        @if ($lesson->hasVideo() && $lesson->video_duration_seconds)
                                            <span>{{ \App\Support\Duration::clock($lesson->video_duration_seconds) }}</span>
                                        @endif
                                        @if ($lesson->has_quiz)<span class="badge bg-primary/10 text-primary">Quiz</span>@endif
                                    </p>
                                </div>
                                <div class="ms-auto shrink-0">
                                    @if ($lesson->isPublicPreview())
                                        <button type="button" class="btn-soft btn-sm" data-video="{{ $lesson->youtube_video_id }}" data-title="{{ $lesson->title }}" aria-label="Preview: {{ $lesson->title }}" @click="play($el)">
                                            <x-icon name="eye" class="h-4 w-4" /> Preview
                                        </button>
                                    @elseif ($user)
                                        <span class="inline-flex items-center gap-1.5 text-xs font-medium text-slate-400"><x-icon name="lock" class="h-4 w-4" /> {{ $isStudent ? 'In the course' : 'Locked' }}</span>
                                    @else
                                        <a href="{{ $courseUrl }}" class="inline-flex items-center gap-1.5 text-xs font-medium text-slate-500 hover:text-primary"><x-icon name="lock" class="h-4 w-4" /> {{ $course->hasEnded() ? 'Log in' : ($lesson->hasVideo() ? 'Log in to watch' : 'Log in to read') }}</a>
                                    @endif
                                </div>
                            </li>
                        @endforeach
                    </ol>
                @endif
            </section>
        </div>
    </div>
</x-public-layout>
