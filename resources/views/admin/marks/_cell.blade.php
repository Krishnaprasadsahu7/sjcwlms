{{-- One quiz mark: the best attempt that counts, linked to its answers. --}}
@if ($attempt)
    <a href="{{ route('admin.quiz-attempts.show', $attempt) }}" class="group inline-flex flex-col leading-tight" title="View answers">
        <span class="font-semibold {{ $attempt->passed ? 'text-success' : 'text-warning' }} group-hover:underline">{{ $attempt->marks_obtained }}/{{ $attempt->marks_total }}</span>
        <span class="text-xs text-slate-500">{{ $attempt->percent }}%{{ $attempt->passed ? '' : ' · not passed' }}</span>
    </a>
@else
    <span class="text-slate-400">—</span>
@endif
