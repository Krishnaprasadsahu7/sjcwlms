@php
    $percent = (int) $progress->percent_watched;
    $completed = $progress->completed_at !== null;
    $notes = $lesson->notesHtml();
    $heartbeat = \App\Http\Controllers\Student\LessonPlayerController::heartbeatSeconds();@endphp
<x-app-layout>
    <x-slot name="header"><x-breadcrumb :items="['Courses', $course->title, $lesson->title]" /></x-slot>
    <div class="space-y-6">
        <x-page-header :title="$lesson->title" :subtitle="$course->title">
            <x-slot name="actions">
                <a href="{{ route('student.courses.show', $course) }}" class="btn-secondary btn-sm"><x-icon name="arrow-left" class="h-4 w-4" /> Course</a>
            </x-slot>
        </x-page-header>

        <x-flash />

        <div class="grid gap-6 lg:grid-cols-3">
            <div class="min-w-0 space-y-6 lg:col-span-2">
                @if ($lesson->isVideoUnavailable())
                    <div class="alert-warning" role="status">
                        <span>This video is currently unavailable on YouTube. Your department has been told.</span>
                    </div>
                @endif
                @if ($lesson->hasVideo())
                    <div class="card overflow-hidden"
                         x-data="watchTracker"
                         data-video-id="{{ $lesson->youtube_video_id }}"
                         data-progress-url="{{ route('student.lessons.progress', $lesson) }}"
                         data-heartbeat-seconds="{{ $heartbeat }}"
                         data-percent="{{ $percent }}"
                         data-completed="{{ $completed ? '1' : '0' }}">
                        <div x-ref="frame" class="flex flex-col bg-slate-900 [&:fullscreen]:h-screen">
                            <div class="relative aspect-video w-full [:fullscreen_&]:aspect-auto [:fullscreen_&]:flex-1">
                                {{-- The player gets no mouse events, so YouTube's hover overlay (title, share,
                                     "More videos", logo) never appears; a click on the video pauses via our controls. --}}
                                <div class="absolute inset-0 cursor-pointer" :class="playing ? '' : 'invisible'" @click="togglePlay()">
                                    <div class="pointer-events-none h-full w-full">
                                        <div x-ref="player" class="h-full w-full"></div>
                                    </div>
                                </div>

                                {{-- Our cover while not playing: YouTube's paused/end screens (related videos) never show --}}
                                <button type="button" x-show="!playing" @click="togglePlay()" :disabled="!ready"
                                        class="group absolute inset-0 flex items-center justify-center overflow-hidden focus:outline-none"
                                        :aria-label="ended ? 'Replay lesson' : 'Play lesson'">
                                    <img src="{{ $lesson->video_thumbnail ?: 'https://i.ytimg.com/vi/'.$lesson->youtube_video_id.'/hqdefault.jpg' }}"
                                         alt="" class="absolute inset-0 h-full w-full object-cover" loading="lazy">
                                    <span class="absolute inset-0 bg-gradient-to-t from-ink/90 via-ink/50 to-ink/30"></span>
                                    <span class="relative flex flex-col items-center gap-3 text-white">
                                        <span class="flex h-16 w-16 items-center justify-center rounded-full bg-primary shadow-lg ring-8 ring-white/20 transition group-hover:scale-105 group-disabled:opacity-60">
                                            <svg x-show="!ended" class="ms-1 h-7 w-7" viewBox="0 0 24 24" fill="currentColor"><path d="M8 5.14v13.72a1 1 0 0 0 1.52.85l11.03-6.86a1 1 0 0 0 0-1.7L9.52 4.29A1 1 0 0 0 8 5.14Z"/></svg>
                                            <svg x-show="ended" style="display: none" class="h-7 w-7" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><path d="M3 3v5h5"/></svg>
                                        </span>
                                        <span class="font-display text-lg font-semibold"
                                              x-text="!ready ? 'Loading…' : (ended ? 'Lesson video finished — watch again' : (started ? 'Paused — continue watching' : 'Play lesson'))">Loading…</span>
                                    </span>
                                </button>

                                <p x-show="error" x-cloak x-text="error" class="absolute inset-x-0 bottom-0 bg-slate-900/80 p-3 text-sm text-white"></p>
                            </div>

                            {{-- Our own controls (YouTube's control bar is turned off) --}}
                            <div class="flex items-center gap-3 bg-ink px-3 py-2.5 text-white sm:px-4">
                                <button type="button" @click="togglePlay()" :disabled="!ready"
                                        class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-primary transition hover:bg-primary/90 disabled:opacity-50"
                                        :aria-label="playing ? 'Pause' : 'Play'">
                                    <svg x-show="!playing" class="ms-0.5 h-4 w-4" viewBox="0 0 24 24" fill="currentColor"><path d="M8 5.14v13.72a1 1 0 0 0 1.52.85l11.03-6.86a1 1 0 0 0 0-1.7L9.52 4.29A1 1 0 0 0 8 5.14Z"/></svg>
                                    <svg x-show="playing" style="display: none" class="h-4 w-4" viewBox="0 0 24 24" fill="currentColor"><path d="M7 5h3.5v14H7zM13.5 5H17v14h-3.5z"/></svg>
                                </button>

                                <span class="w-[5.5rem] shrink-0 text-xs tabular-nums text-white/80" x-text="clock(time) + ' / ' + clock(duration)">0:00 / 0:00</span>

                                {{-- Position only: students can't drag or click to seek --}}
                                <div class="h-1.5 flex-1 overflow-hidden rounded-full bg-white/15" role="progressbar" aria-label="Video position"
                                     :aria-valuenow="Math.floor(time)" aria-valuemin="0" :aria-valuemax="Math.floor(duration)">
                                    <div class="h-full rounded-full bg-secondary transition-[width] duration-200" :style="{ width: (duration ? Math.min(100, time / duration * 100) : 0) + '%' }"></div>
                                </div>

                                <button type="button" @click="toggleMute()" :disabled="!ready" class="rounded-lg p-1.5 text-white/80 hover:bg-white/10 hover:text-white" :aria-label="muted ? 'Unmute' : 'Mute'">
                                    <svg x-show="!muted" class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M11 5 6 9H3v6h3l5 4V5Z"/><path d="M15.5 8.5a5 5 0 0 1 0 7M18.5 5.5a9 9 0 0 1 0 13"/></svg>
                                    <svg x-show="muted" style="display: none" class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M11 5 6 9H3v6h3l5 4V5Z"/><path d="m22 9-6 6M16 9l6 6"/></svg>
                                </button>

                                <select @change="setRate($event.target.value)" :disabled="!ready" aria-label="Playback speed"
                                        class="hidden rounded-md border-0 bg-white/10 py-1 pe-7 ps-2 text-xs text-white focus:ring-2 focus:ring-secondary sm:block">
                                    <option value="1" class="text-ink">1×</option>
                                    <option value="1.25" class="text-ink">1.25×</option>
                                    <option value="1.5" class="text-ink">1.5×</option>
                                    <option value="2" class="text-ink">2×</option>
                                </select>

                                <button type="button" @click="fullscreen()" class="rounded-lg p-1.5 text-white/80 hover:bg-white/10 hover:text-white" aria-label="Fullscreen">
                                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4 9V4h5M20 9V4h-5M4 15v5h5M20 15v5h-5"/></svg>
                                </button>
                            </div>
                        </div>
                        <div class="card-body">
                            <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1 text-sm">
                                <span class="font-medium text-slate-700"><span x-text="percent">{{ $percent }}</span>% watched</span>
                                <span class="text-slate-500">{{ $required }}% needed to complete</span>
                            </div>
                            <div class="relative mt-2 h-2 rounded-full bg-slate-100">
                                <div class="h-full rounded-full bg-gradient-to-r from-success to-primary transition-all" style="width: {{ $percent }}%" :style="{ width: percent + '%' }"></div>
                                @if ($required > 0 && $required < 100)
                                    <span class="absolute -top-1 h-4 w-0.5 rounded bg-slate-400" style="left: {{ $required }}%" aria-hidden="true"></span>
                                @endif
                            </div>
                            <p class="mt-3 text-sm" x-show="completed" @unless ($completed) style="display: none" @endunless>
                                <span class="badge-success"><x-icon name="check-circle" class="h-4 w-4" /> Lesson complete</span>
                            </p>
                        </div>

                        <div x-show="toast" x-transition role="status" style="display: none"
                             class="fixed bottom-6 right-6 z-50 flex items-center gap-2 rounded-xl bg-white px-4 py-3 text-sm font-semibold text-success shadow-lg ring-1 ring-slate-200">
                            <x-icon name="check-circle" class="h-5 w-5" /> Lesson complete ✓
                        </div>
                    </div>
                @endif

                <div class="card">
                    <div class="card-head flex flex-wrap items-center justify-between gap-3">
                        <h2 class="section-title">Notes</h2>
                        @if ($lesson->notes_pdf_path)
                            <a href="{{ route('lessons.notes', $lesson) }}" class="btn-soft btn-sm"><x-icon name="download" class="h-4 w-4" /> Notes PDF</a>
                        @endif
                    </div>
                    @if ($notes)
                        <div class="card-body space-y-3 break-words text-sm leading-relaxed text-slate-700 [&_img]:h-auto [&_img]:max-w-full [&_pre]:overflow-x-auto max-sm:[&_table]:block max-sm:[&_table]:max-w-full max-sm:[&_table]:overflow-x-auto [&_a]:[overflow-wrap:anywhere] [&_a]:text-link [&_a]:underline [&_blockquote]:border-l-4 [&_blockquote]:border-slate-200 [&_blockquote]:ps-3 [&_blockquote]:text-slate-500 [&_code]:rounded [&_code]:bg-slate-100 [&_code]:px-1 [&_h1]:text-xl [&_h1]:font-semibold [&_h1]:text-slate-900 [&_h2]:text-lg [&_h2]:font-semibold [&_h2]:text-slate-900 [&_h3]:font-semibold [&_h3]:text-slate-900 [&_ol]:list-decimal [&_ol]:ps-5 [&_ul]:list-disc [&_ul]:ps-5">
                            {!! $notes !!}
                        </div>
                    @else
                        <x-empty-state icon="book" title="No notes" text="This lesson has no written notes." />
                    @endif
                    @unless ($lesson->hasVideo())
                        <div class="card-body border-t border-slate-100">
                            @if ($completed)
                                <span class="badge-success"><x-icon name="check-circle" class="h-4 w-4" /> Lesson complete</span>
                            @else
                                <form method="POST" action="{{ route('student.lessons.read', $lesson) }}">
                                    @csrf
                                    <button type="submit" class="btn-primary w-full sm:w-auto"><x-icon name="check-circle" class="h-4 w-4" /> Mark as read</button>
                                </form>
                            @endif
                        </div>
                    @endunless
                </div>

                @if ($lessonQuiz)
                    @include('student.lessons._quiz')
                @endif

                <div class="flex flex-col-reverse gap-3 sm:flex-row sm:items-center sm:justify-between">
                    @if ($previous)
                        <a href="{{ route('student.lessons.show', $previous) }}" class="btn-secondary btn-sm w-full sm:w-auto"><x-icon name="arrow-left" class="h-4 w-4" /> Previous</a>
                    @else
                        <span class="hidden sm:block"></span>
                    @endif
                    @if ($next && isset($locks[$next->id]))
                        <span class="flex items-center gap-2 text-sm text-slate-500"><x-icon name="lock" class="h-4 w-4 shrink-0" /> {{ $progressByLesson->get($locks[$next->id]->id)?->completed_at ? 'Pass the quiz in' : 'Finish' }} “{{ $locks[$next->id]->title }}” to unlock the next lesson.</span>
                    @elseif ($next)
                        <a href="{{ route('student.lessons.show', $next) }}" class="btn-primary btn-sm w-full sm:w-auto">Next lesson</a>
                    @endif
                </div>
            </div>

            <div class="min-w-0">
                <div class="card">
                    <div class="card-head"><h2 class="section-title">Lessons</h2></div>
                    <ul class="divide-y divide-slate-100">
                        @foreach ($lessons as $item)
                            @php($p = $progressByLesson->get($item->id))
                            @php($lockedBy = $locks[$item->id] ?? null)
                            <li class="flex items-center gap-3 px-5 py-3 {{ $item->id === $lesson->id ? 'bg-slate-50' : '' }}">
                                @if ($p?->completed_at)
                                    <span class="text-success"><x-icon name="check-circle" class="h-5 w-5" /></span>
                                @elseif ($lockedBy)
                                    <span class="text-slate-400"><x-icon name="lock" class="h-5 w-5" /><span class="sr-only">Locked</span></span>
                                @else
                                    <span class="text-slate-400"><x-icon name="clock" class="h-5 w-5" /></span>
                                @endif
                                @if ($item->id === $lesson->id)
                                    <span class="min-w-0 flex-1 break-words text-sm font-semibold text-slate-900" aria-current="page">{{ $item->title }}</span>
                                @elseif ($lockedBy)
                                    <span class="min-w-0 flex-1 break-words text-sm text-slate-500" title="{{ $progressByLesson->get($lockedBy->id)?->completed_at ? 'Pass the quiz in' : 'Finish' }} “{{ $lockedBy->title }}” to unlock">{{ $item->title }}</span>
                                @else
                                    <a href="{{ route('student.lessons.show', $item) }}" class="link-action min-w-0 flex-1 break-words text-sm">{{ $item->title }}</a>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
