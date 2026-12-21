{{-- Appearance preview: a student course page with sample data only. Keep its layout classes in sync with student/courses/show.blade.php. --}}
@php
    $total = $lessons->count();
    $done = $progress->filter(fn ($p) => $p->completed_at)->count();
    $percent = $total > 0 ? (int) floor($done / $total * 100) : 0;
    $myCourses = \App\Support\Appearance\Appearance::label('my_courses');
@endphp
<x-app-layout>
    <x-slot name="header"><x-breadcrumb :items="[$myCourses, $course->title]" /></x-slot>
    <div class="space-y-6">
        <x-page-header :title="$course->title" :subtitle="$course->department->name">
            <x-slot name="actions">
                <a href="{{ route('student.courses.index') }}" class="btn-secondary btn-sm"><x-icon name="arrow-left" class="h-4 w-4" /> {{ $myCourses }}</a>
                <a href="{{ route('student.courses.index') }}" class="btn-primary">Continue</a>
            </x-slot>
        </x-page-header>

        <div class="grid gap-6 lg:grid-cols-3">
            <div class="min-w-0 space-y-6 lg:col-span-2">
                <div class="card"><div class="card-body whitespace-pre-line text-sm text-slate-600">{{ $course->description }}</div></div>

                <div class="card">
                    <div class="card-head"><h2 class="section-title">Lessons</h2></div>
                    <ul class="divide-y divide-slate-100">
                        @foreach ($lessons as $lesson)
                            @php($p = $progress->get($lesson->id))
                            <li class="flex items-center gap-3 px-5 py-3" data-preview-lesson>
                                @if ($p?->completed_at)
                                    <span class="text-success"><x-icon name="check-circle" class="h-5 w-5" /></span>
                                @else
                                    <span class="text-slate-400"><x-icon name="clock" class="h-5 w-5" /></span>
                                @endif
                                <div class="min-w-0 flex-1 break-words">
                                    <a href="{{ route('student.courses.index') }}" class="link-action">{{ $lesson->title }}</a>
                                </div>
                                @if ($p?->completed_at)
                                    <span class="badge-success">Done</span>
                                @elseif ($p && $p->percent_watched > 0)
                                    <span class="badge-primary">{{ (int) $p->percent_watched }}%</span>
                                @else
                                    <span class="badge-neutral">Not started</span>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </div>
            </div>

            <div class="min-w-0 space-y-6">
                <div class="card">
                    <div class="card-body">
                        <h2 class="section-title">Your progress</h2>
                        <div class="mt-3 flex items-center gap-3">
                            <div class="h-2 flex-1 overflow-hidden rounded-full bg-slate-100"><div class="h-full rounded-full bg-gradient-to-r from-success to-primary" style="width: {{ $percent }}%"></div></div>
                            <span class="text-xs font-semibold text-slate-500">{{ $percent }}%</span>
                        </div>
                        <p class="mt-2 text-sm text-slate-500">{{ $done }} of {{ $total }} {{ \Illuminate\Support\Str::plural('lesson', $total) }}</p>
                    </div>
                </div>

                {{-- The quiz card's "locked" state, drawn statically (the real card reads the database). --}}
                <div class="card">
                    <div class="card-head">
                        <div class="flex items-center gap-3">
                            <span class="tile-violet h-10 w-10"><x-icon name="award" class="h-5 w-5" /></span>
                            <h2 class="section-title">Course quiz</h2>
                        </div>
                    </div>
                    <div class="card-body space-y-5">
                        <ul class="flex flex-wrap gap-2" aria-label="Quiz details">
                            <li class="badge-neutral"><x-icon name="clipboard" class="h-4 w-4" />10 questions</li>
                            <li class="badge-neutral"><x-icon name="clock" class="h-4 w-4" />20 min</li>
                            <li class="badge-neutral"><x-icon name="check-circle" class="h-4 w-4" />Pass mark 60%</li>
                        </ul>
                        <div class="rounded-xl border border-slate-100 bg-slate-50/60 p-4">
                            <div class="flex items-start gap-4">
                                <span class="tile h-12 w-12 rounded-xl bg-slate-100 text-slate-400"><x-icon name="clock" class="h-6 w-6" /></span>
                                <div class="min-w-0">
                                    <p class="font-display text-base font-semibold text-ink">Quiz locked</p>
                                    <p class="mt-0.5 text-sm text-slate-500">Finish all lessons to unlock the quiz. ({{ $done }}/{{ $total }} done)</p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
