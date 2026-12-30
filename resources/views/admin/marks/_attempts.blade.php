{{-- A quiz's attempts for one student. $attempts: QuizAttempt collection; $counting: ids that still count. --}}
@if ($attempts->isEmpty())
    <p class="text-sm text-slate-400">Not attempted yet.</p>
@else
    <div class="overflow-x-auto">
        <table class="data-table">
            <thead><tr><th>Attempt</th><th>Marks</th><th>%</th><th>Result</th><th>Submitted</th><th><span class="sr-only">Answers</span></th></tr></thead>
            <tbody>
            @foreach ($attempts as $a)
                @php($counts = isset($counting[$a->id]))
                <tr class="{{ $counts ? '' : 'opacity-60' }}">
                    <td class="whitespace-nowrap">#{{ $loop->iteration }} @unless ($counts)<span class="badge-neutral ms-1">Reset</span>@endunless</td>
                    <td class="whitespace-nowrap font-semibold text-ink">{{ $a->marks_obtained }}/{{ $a->marks_total }}</td>
                    <td>{{ $a->percent }}%</td>
                    <td>@if ($a->passed)<span class="badge-success">Passed</span>@else<span class="badge-warning">Not passed</span>@endif</td>
                    <td class="whitespace-nowrap text-slate-500">{{ $a->submitted_at?->timezone(config('lms.schedule_timezone'))->format('d M Y, H:i') }}</td>
                    <td class="text-right"><a href="{{ route('admin.quiz-attempts.show', $a) }}" class="link-action">View answers</a></td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
@endif
