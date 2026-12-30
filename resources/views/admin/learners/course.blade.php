@php
    $exportUrl = route('admin.courses.learners.export', [$course] + array_filter($filters, fn ($v) => $v !== null && $v !== ''));
    $hasFilters = collect($filters)->filter(fn ($v) => $v !== null && $v !== '')->isNotEmpty();
    // Every row is an enrolment in this course, so one check covers the page.
    $canReset = $rows->isNotEmpty() && auth()->user()->can('resetEnrollment', [\App\Models\Certificate::class, $rows->first()]);
@endphp
<x-app-layout>
    <x-slot name="header"><x-breadcrumb :items="['Manage', 'Courses', $course->title, 'Learners']" /></x-slot>

    <div class="space-y-6">
        <x-page-header :title="'Learners · '.$course->title" :subtitle="'Students from every department learning this '.$course->department->name.' course.'">
            <x-slot name="actions">
                <a href="{{ route('admin.courses.edit', $course) }}" class="btn-secondary"><x-icon name="arrow-left" class="h-4 w-4" /> Course</a>
                <a href="{{ route('admin.courses.marks', $course) }}" class="btn-secondary"><x-icon name="award" class="h-4 w-4" /> Marks sheet</a>
                <a href="{{ route('admin.courses.analytics', $course) }}" class="btn-secondary"><x-icon name="chart" class="h-4 w-4" /> Analytics</a>
                <a href="{{ $exportUrl }}" class="btn-primary"><x-icon name="download" class="h-4 w-4" /> Download Excel</a>
            </x-slot>
        </x-page-header>

        <x-flash />

        <section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
            <x-stat-card label="Learners" :value="$summary['total']" icon="users" tone="sky" />
            <x-stat-card label="Finished all lessons" :value="$summary['completed']" icon="check-circle" tone="teal" />
            <x-stat-card label="In progress" :value="$summary['in_progress']" icon="clock" tone="amber" />
            <x-stat-card label="Passed quiz" :value="$summary['passed_quiz']" icon="award" tone="fuchsia" />
            <x-stat-card label="Departments" :value="$summary['by_department']->count()" icon="building" tone="violet" />
        </section>

        <div class="grid gap-6 xl:grid-cols-3">
            <x-learners-by-department :items="$summary['by_department']" :total="$summary['total']" class="min-w-0 xl:col-span-1" />

            <div class="min-w-0 space-y-4 xl:col-span-2">
                <form method="GET" class="card flex flex-wrap items-end gap-3 p-4">
                    <div class="min-w-[12rem] flex-1">
                        <label class="form-label" for="q">Search</label>
                        <input id="q" name="q" value="{{ $filters['q'] }}" maxlength="100" class="form-input" placeholder="Name, email or roll number">
                    </div>
                    <div>
                        <label class="form-label" for="home_department">Home department</label>
                        <select id="home_department" name="home_department" class="form-input">
                            <option value="">All departments</option>
                            @foreach ($homeDepartments as $d)
                                @php($value = $d['id'] === null ? 'none' : (string) $d['id'])
                                <option value="{{ $value }}" @selected($filters['home_department'] === $value)>{{ $d['name'] }} ({{ $d['count'] }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="form-label" for="status">Status</label>
                        <select id="status" name="status" class="form-input">
                            <option value="">Any status</option>
                            <option value="in_progress" @selected($filters['status'] === 'in_progress')>In progress</option>
                            <option value="completed" @selected($filters['status'] === 'completed')>Completed</option>
                        </select>
                    </div>
                    <div>
                        <label class="form-label" for="quiz">Quiz</label>
                        <select id="quiz" name="quiz" class="form-input">
                            <option value="">Any quiz result</option>
                            <option value="passed" @selected($filters['quiz'] === 'passed')>Passed</option>
                            <option value="failed" @selected($filters['quiz'] === 'failed')>Failed</option>
                            <option value="not_attempted" @selected($filters['quiz'] === 'not_attempted')>Not attempted</option>
                        </select>
                    </div>
                    <button class="btn-soft"><x-icon name="filter" class="h-4 w-4" /> Filter</button>
                    @if ($hasFilters)<a href="{{ route('admin.courses.learners', $course) }}" class="link-action pb-2.5">Clear</a>@endif
                </form>

                <div class="table-wrap" x-data="{ resetUrl: '', resetName: '' }">
                    <table class="data-table">
                        <thead>
                            <tr><th>Student</th><th>Home department</th><th>Enrolled</th><th>Lessons</th><th>Progress</th><th>Status</th><th>Quiz</th><th>Best %</th><th>Certificate</th><th>Last activity</th>@if ($canReset)<th><span class="sr-only">Actions</span></th>@endif</tr>
                        </thead>
                        <tbody>
                        @forelse ($rows as $e)
                            @php($percent = \App\Services\LearnerReport::percent($e))
                            <tr>
                                <td>
                                    <div class="flex items-center gap-3">
                                        <x-avatar :name="$e->user->name" />
                                        <div class="min-w-0">
                                            <a href="{{ route('admin.courses.marks.student', [$course, $e]) }}" class="block truncate font-medium text-ink hover:underline">{{ $e->user->name }}</a>
                                            <p class="truncate text-xs text-slate-500">{{ $e->user->roll_number ? $e->user->roll_number.' · ' : '' }}{{ $e->user->email }}</p>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    @if ($e->user->department)
                                        <span class="{{ $e->user->department_id === $course->department_id ? 'badge-primary' : 'badge-orange' }}" title="{{ $e->user->department->name }}">{{ $e->user->department->code }}</span>
                                        <span class="ms-1 hidden text-xs text-slate-500 2xl:inline">{{ $e->user->department->name }}</span>
                                    @else
                                        <span class="badge-neutral">None</span>
                                    @endif
                                </td>
                                <td class="whitespace-nowrap text-slate-500">{{ $e->enrolled_at?->format('d M Y') }}</td>
                                <td class="whitespace-nowrap">{{ (int) $e->completed_count }}/{{ (int) $e->course->lessons_count }}</td>
                                <td class="min-w-[8rem]">
                                    <div class="flex items-center gap-2">
                                        <div class="h-2 flex-1 overflow-hidden rounded-full bg-slate-100"><div class="h-full rounded-full bg-gradient-to-r from-success to-primary" style="width: {{ $percent }}%"></div></div>
                                        <span class="w-9 text-right text-xs font-semibold text-slate-600">{{ $percent }}%</span>
                                    </div>
                                </td>
                                <td>
                                    @if ($e->completed_lessons_at)
                                        <span class="badge-success">Completed</span>
                                    @else
                                        <span class="badge-warning">In progress</span>
                                    @endif
                                </td>
                                <td class="whitespace-nowrap">
                                    @if (($tone = \App\Services\LearnerReport::quizTone($e)) === 'success')<span class="badge-success">{{ \App\Services\LearnerReport::quizStatus($e) }}</span>
                                    @elseif ($tone === 'warning')<span class="badge-warning">{{ \App\Services\LearnerReport::quizStatus($e) }}</span>
                                    @else<span class="text-slate-400">{{ \App\Services\LearnerReport::quizStatus($e) }}</span>@endif
                                </td>
                                <td class="whitespace-nowrap text-slate-600">{{ ($best = \App\Services\LearnerReport::bestPercent($e)) !== null ? $best.'%' : '—' }}</td>
                                <td class="whitespace-nowrap">
                                    @if ($e->certificate_number)
                                        <span class="font-mono text-xs text-ink">{{ $e->certificate_number }}</span>
                                        @if ($e->certificate_revoked_at)<span class="badge-danger ms-1"><x-icon name="x" class="h-3.5 w-3.5" />Revoked</span>@endif
                                    @else
                                        <span class="text-slate-400">—</span>
                                    @endif
                                </td>
                                <td class="whitespace-nowrap text-slate-500">{{ $e->last_activity_at ? \Illuminate\Support\Carbon::parse($e->last_activity_at)->diffForHumans() : '—' }}</td>
                                @if ($canReset)
                                    <td class="whitespace-nowrap text-right">
                                        {{-- Only without an active certificate, and only when there is something to reset. --}}
                                        @if ((! $e->certificate_number || $e->certificate_revoked_at)
                                            && ($e->certificate_number || $e->completed_count > 0 || $e->submitted_attempts_count > 0 || $e->completed_lessons_at || $e->passed_at))
                                            <button type="button" class="link-action rounded focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-primary/20"
                                                    x-on:click="resetUrl = @js(route('admin.enrollments.reset', $e)); resetName = @js($e->user->name); $dispatch('open-modal', 'reset-enrolment')">Reset enrolment</button>
                                        @endif
                                    </td>
                                @endif
                            </tr>
                        @empty
                            <tr><td colspan="{{ $canReset ? 11 : 10 }}"><x-empty-state icon="users" :title="$hasFilters ? 'No learners match these filters' : 'No learners yet'" :text="$hasFilters ? 'Try another department, status or quiz result.' : 'Students from any department will appear here once they enrol.'" /></td></tr>
                        @endforelse
                        </tbody>
                    </table>
                    @if ($canReset)
                        <x-modal name="reset-enrolment" maxWidth="md" focusable>
                            <form method="POST" x-bind:action="resetUrl" class="space-y-5 p-6">
                                @csrf
                                <div>
                                    <h2 class="font-display text-lg font-semibold text-ink">Reset enrolment<span x-show="resetName"> · <span x-text="resetName"></span></span></h2>
                                    <p class="mt-1 text-sm text-slate-500">Reset clears lesson progress and gives the student a fresh set of quiz attempts. Past attempts are kept for the record.</p>
                                </div>
                                <div class="flex justify-end gap-3">
                                    <button type="button" class="btn-secondary" x-on:click="$dispatch('close')">Cancel</button>
                                    <button class="btn-danger">Reset enrolment</button>
                                </div>
                            </form>
                        </x-modal>
                    @endif
                </div>
                <div>{{ $rows->links() }}</div>
                <p class="text-xs text-slate-500"><span class="badge-primary">Code</span> learner from this department · <span class="badge-orange">Code</span> learner from another department</p>
            </div>
        </div>
    </div>
</x-app-layout>
