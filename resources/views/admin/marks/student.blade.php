@php
    $user = $enrollment->user;
    $certificate = $enrollment->activeCertificate;
    $quizLessonIds = $marks->quizLessons->pluck('id')->flip();
@endphp
<x-app-layout>
    <x-slot name="header"><x-breadcrumb :items="['Manage', 'Courses', $course->title, 'Marks sheet', $user->name]" /></x-slot>

    <div class="space-y-6">
        <x-page-header :title="$user->name" :subtitle="collect([$user->roll_number, $user->email, $user->department?->name])->filter()->implode(' · ')">
            <x-slot name="actions">
                <a href="{{ route('admin.courses.marks', $course) }}" class="btn-secondary"><x-icon name="arrow-left" class="h-4 w-4" /> Marks sheet</a>
            </x-slot>
        </x-page-header>

        <section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <x-stat-card label="Lessons done" :value="count($card['completed']).'/'.$lessons->count()" icon="book" tone="sky" />
            <x-stat-card label="Course" :value="$enrollment->passed_at ? 'Passed' : ($enrollment->completed_lessons_at ? 'Lessons done' : 'In progress')" icon="check-circle" tone="teal" />
            <x-stat-card label="Certificate score" :value="$row['score'] ? $row['score'].($row['score_final'] ? '' : ' (so far)') : '—'" icon="chart" tone="amber" />
            <x-stat-card label="Certificate" :value="$certificate ? 'Issued' : 'Not yet'" icon="award" tone="fuchsia" />
        </section>

        <div class="card">
            <div class="card-head"><h2 class="section-title">Certificate</h2></div>
            <div class="card-body text-sm text-slate-600">
                @if ($certificate)
                    <dl class="grid gap-3 sm:grid-cols-4">
                        <div><dt class="text-xs text-slate-400">Number</dt><dd class="font-mono text-ink">{{ $certificate->number }}</dd></div>
                        <div><dt class="text-xs text-slate-400">Issued</dt><dd class="text-ink">{{ $certificate->issued_at?->timezone(config('lms.schedule_timezone'))->format('d M Y') }}</dd></div>
                        <div><dt class="text-xs text-slate-400">Score</dt><dd class="text-ink">{{ ($certificate->data_snapshot['score_marks'] ?? '') ?: '—' }}{{ ($p = $certificate->data_snapshot['score_percent'] ?? '') ? ' ('.$p.')' : '' }}</dd></div>
                        <div><dt class="text-xs text-slate-400">Grade</dt><dd class="text-ink">{{ ($certificate->data_snapshot['grade'] ?? '') ?: '—' }}</dd></div>
                    </dl>
                    <a href="{{ route('admin.certificates.show', $certificate) }}" class="link-action mt-3 inline-block">Open certificate</a>
                @else
                    <p>No certificate yet. Enrolled {{ $enrollment->enrolled_at?->format('d M Y') }}.</p>
                @endif
            </div>
        </div>

        @foreach ($lessons as $lesson)
            <div class="card">
                <div class="card-head flex flex-wrap items-center justify-between gap-2">
                    <h2 class="section-title">Lesson {{ $loop->iteration }} · {{ $lesson->title }}</h2>
                    @if (isset($card['completed'][$lesson->id]))<span class="badge-success">Completed</span>@else<span class="badge-neutral">Not completed</span>@endif
                </div>
                <div class="card-body">
                    @if (isset($quizLessonIds[$lesson->id]))
                        @include('admin.marks._attempts', ['attempts' => $card['attempts']->get($lesson->id, collect()), 'counting' => $card['counting']])
                    @else
                        <p class="text-sm text-slate-400">No quiz in this lesson.</p>
                    @endif
                </div>
            </div>
        @endforeach

        @if ($marks->hasFinal)
            <div class="card">
                <div class="card-head"><h2 class="section-title">Final quiz</h2></div>
                <div class="card-body">
                    @include('admin.marks._attempts', ['attempts' => $card['attempts']->get(0, collect()), 'counting' => $card['counting']])
                </div>
            </div>
        @endif
        <p class="text-xs text-slate-500">Greyed attempts marked "Reset" were cleared by a reset and no longer count.</p>
    </div>
</x-app-layout>
