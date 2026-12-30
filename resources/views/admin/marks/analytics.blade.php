@php
    $s = $data['summary'];
    $learners = max(1, $s['learners']);
    $spreadMax = max(1, max($data['spread']));
@endphp
<x-app-layout>
    <x-slot name="header"><x-breadcrumb :items="['Manage', 'Courses', $course->title, 'Analytics']" /></x-slot>

    <div class="space-y-6">
        <x-page-header :title="'Analytics · '.$course->title" subtitle="How students are doing on each lesson and quiz of this course." />

        @include('admin.marks._nav', ['current' => 'analytics'])

        <section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
            <x-stat-card label="Learners" :value="$s['learners']" icon="users" tone="sky" />
            <x-stat-card label="Finished all lessons" :value="$s['finished']" icon="check-circle" tone="teal" />
            <x-stat-card label="Passed the course" :value="$s['passed']" icon="award" tone="fuchsia" />
            <x-stat-card label="Certificates issued" :value="$s['certificates']" icon="award" tone="violet" />
            <x-stat-card label="Average certificate score" :value="$s['average_score'] === null ? '—' : $s['average_score'].'%'" icon="chart" tone="amber" />
        </section>

        <div class="card">
            <div class="card-head"><h2 class="section-title">Quizzes</h2></div>
            <div class="overflow-x-auto">
                <table class="data-table">
                    <thead><tr><th>Quiz</th><th>Students attempted</th><th>Passed</th><th>Pass rate</th><th>Average best score</th><th>Attempts to pass (average)</th><th><span class="sr-only">Results</span></th></tr></thead>
                    <tbody>
                    @forelse ($data['quizzes'] as $q)
                        <tr>
                            <td class="font-medium text-ink">{{ $q['lesson'] ? 'L'.($marks->lessonNumbers[$q['lesson']->id] ?? '').' · '.$q['label'] : $q['label'] }}</td>
                            <td>{{ $q['attempted'] }}</td>
                            <td>{{ $q['passed'] }}</td>
                            <td>{{ $q['pass_rate'] === null ? '—' : $q['pass_rate'].'%' }}</td>
                            <td>{{ $q['average'] === null ? '—' : $q['average'].'%' }}</td>
                            <td>{{ $q['attempts_to_pass'] ?? '—' }}</td>
                            <td class="text-right"><a href="{{ $q['lesson'] ? route('admin.lessons.quiz.results', $q['lesson']) : route('admin.courses.quiz.results', $course) }}" class="link-action">Results</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="7"><x-empty-state icon="chart" title="No quizzes yet" text="Add a quiz to a lesson or a final quiz to see results here." /></td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="grid gap-6 xl:grid-cols-2">
            <div class="card">
                <div class="card-head">
                    <h2 class="section-title">Lesson progress</h2>
                    <p class="text-sm text-slate-500">Students who completed each lesson. A big drop shows where students get stuck.</p>
                </div>
                <div class="card-body space-y-3">
                    @forelse ($data['progress'] as $p)
                        <div>
                            <div class="flex justify-between gap-3 text-sm">
                                <span class="truncate text-ink">L{{ $loop->iteration }} · {{ $p['lesson']->title }}</span>
                                <span class="whitespace-nowrap text-slate-500">{{ $p['completed'] }} completed{{ $p['quiz_passed'] !== null ? ' · '.$p['quiz_passed'].' passed quiz' : '' }}</span>
                            </div>
                            <div class="mt-1 h-2 overflow-hidden rounded-full bg-slate-100"><div class="h-full rounded-full bg-gradient-to-r from-success to-primary" style="width: {{ (int) round(100 * $p['completed'] / $learners) }}%"></div></div>
                        </div>
                    @empty
                        <p class="text-sm text-slate-400">No lessons yet.</p>
                    @endforelse
                </div>
            </div>

            <div class="card">
                <div class="card-head">
                    <h2 class="section-title">Certificate scores</h2>
                    <p class="text-sm text-slate-500">Issued certificates by score (lesson quizzes 30 + final quiz 70).</p>
                </div>
                <div class="card-body space-y-3">
                    @foreach ($data['spread'] as $band => $n)
                        <div class="flex items-center gap-3 text-sm">
                            <span class="w-20 shrink-0 text-slate-600">{{ $band }}</span>
                            <div class="h-3 flex-1 overflow-hidden rounded-full bg-slate-100"><div class="h-full rounded-full bg-primary" style="width: {{ (int) round(100 * $n / $spreadMax) }}%"></div></div>
                            <span class="w-8 text-right font-semibold text-ink">{{ $n }}</span>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-head">
                <h2 class="section-title">Hardest questions</h2>
                <p class="text-sm text-slate-500">Questions most often answered wrong (at least 3 answers). Worth explaining again or rewording.</p>
            </div>
            <div class="overflow-x-auto">
                <table class="data-table">
                    <thead><tr><th>Question</th><th>Quiz</th><th>Answers</th><th>Wrong</th></tr></thead>
                    <tbody>
                    @forelse ($data['hardest'] as $h)
                        <tr>
                            <td class="max-w-xl text-ink">{{ \Illuminate\Support\Str::limit($h['question'], 160) }}</td>
                            <td class="whitespace-nowrap text-slate-600">{{ $h['quiz'] }}</td>
                            <td>{{ $h['answered'] }}</td>
                            <td class="whitespace-nowrap"><span class="font-semibold {{ $h['wrong_rate'] >= 50 ? 'text-danger' : 'text-warning' }}">{{ $h['wrong_rate'] }}%</span> <span class="text-xs text-slate-500">({{ $h['wrong'] }})</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="4"><x-empty-state icon="chart" title="Not enough answers yet" text="Questions appear here once at least 3 students have answered them." /></td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</x-app-layout>
