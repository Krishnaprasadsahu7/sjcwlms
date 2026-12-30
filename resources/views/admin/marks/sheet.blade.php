<x-app-layout>
    <x-slot name="header"><x-breadcrumb :items="['Manage', 'Courses', $course->title, 'Marks sheet']" /></x-slot>

    <div class="space-y-6">
        <x-page-header :title="'Marks sheet · '.$course->title" subtitle="Each student's best attempt on every quiz. Click a mark to see the answers, or a name for the full report.">
            <x-slot name="actions">
                <a href="{{ route('admin.courses.marks.export', [$course] + array_filter(['q' => $search])) }}" class="btn-primary"><x-icon name="download" class="h-4 w-4" /> Download Excel</a>
            </x-slot>
        </x-page-header>

        @include('admin.marks._nav', ['current' => 'marks'])

        <form method="GET" class="card flex flex-wrap items-end gap-3 p-4">
            <div class="min-w-[12rem] flex-1">
                <label class="form-label" for="q">Search</label>
                <input id="q" name="q" value="{{ $search }}" maxlength="100" class="form-input" placeholder="Name, email or roll number">
            </div>
            <button class="btn-soft"><x-icon name="filter" class="h-4 w-4" /> Search</button>
            @if ($search)<a href="{{ route('admin.courses.marks', $course) }}" class="link-action pb-2.5">Clear</a>@endif
        </form>

        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Student</th>
                        @foreach ($marks->quizLessons as $lesson)
                            <th class="whitespace-nowrap" title="{{ $lesson->title }}">L{{ $marks->lessonNumbers[$lesson->id] ?? '' }} · {{ \Illuminate\Support\Str::limit($lesson->title, 18) }}</th>
                        @endforeach
                        @if ($marks->hasFinal)<th class="whitespace-nowrap">Final quiz</th>@endif
                        <th class="whitespace-nowrap">Certificate score</th>
                        <th>Certificate</th>
                    </tr>
                </thead>
                <tbody>
                @forelse ($enrollments as $e)
                    @php($row = $rows[$e->id])
                    <tr>
                        <td>
                            <a href="{{ route('admin.courses.marks.student', [$course, $e]) }}" class="font-medium text-ink hover:underline">{{ $e->user->name }}</a>
                            <p class="text-xs text-slate-500">{{ $e->user->roll_number ?: $e->user->email }}</p>
                        </td>
                        @foreach ($marks->quizLessons as $lesson)
                            <td>@include('admin.marks._cell', ['attempt' => $row['lessons'][$lesson->id]])</td>
                        @endforeach
                        @if ($marks->hasFinal)<td>@include('admin.marks._cell', ['attempt' => $row['final']])</td>@endif
                        <td class="whitespace-nowrap">
                            @if ($row['score'])
                                <span class="font-semibold text-ink">{{ $row['score'] }}</span>
                                @unless ($row['score_final'])<span class="block text-xs text-slate-500">so far</span>@endunless
                            @else
                                <span class="text-slate-400">—</span>
                            @endif
                        </td>
                        <td class="whitespace-nowrap">
                            @if ($c = $e->activeCertificate)
                                <span class="badge-success">Issued</span>
                                <span class="block font-mono text-xs text-slate-500">{{ $c->number }}</span>
                            @else
                                <span class="badge-neutral">Not yet</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="{{ 4 + $marks->quizLessons->count() + ($marks->hasFinal ? 1 : 0) }}"><x-empty-state icon="users" :title="$search ? 'No students match this search' : 'No learners yet'" :text="$search ? 'Try another name, email or roll number.' : 'Marks appear here once students enrol and take the quizzes.'" /></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div>{{ $enrollments->links() }}</div>
        <p class="text-xs text-slate-500"><span class="text-success font-semibold">Green</span> passed · <span class="text-warning font-semibold">amber</span> not passed yet · the certificate score is lesson quizzes 30 + final quiz 70; "so far" means no certificate yet.</p>
    </div>
</x-app-layout>
