<x-app-layout>
    <x-slot name="header"><x-breadcrumb :items="['Manage', 'Students']" /></x-slot>
    <div class="mx-auto max-w-6xl px-4 py-8 sm:px-6 lg:px-8">
        <x-page-header title="Students" :subtitle="$students->count().' '.\Illuminate\Support\Str::plural('student', $students->count())">
            @if (auth()->user()->isSuperAdmin())
                <x-slot name="actions">
                    <a href="{{ route('admin.students.import.form') }}" class="btn-primary"><x-icon name="upload" class="h-4 w-4" /> Bulk import</a>
                </x-slot>
            @endif
        </x-page-header>

        <div class="mt-6"><x-flash /></div>

        @if (auth()->user()->isSuperAdmin())
            <form method="GET" class="mb-4 flex flex-wrap items-center gap-2">
                <select name="department_id" class="form-input mt-0 w-auto min-w-56">
                    <option value="">All departments</option>
                    @foreach ($departments as $d)
                        <option value="{{ $d->id }}" @selected((string) request('department_id') === (string) $d->id)>{{ $d->name }}</option>
                    @endforeach
                </select>
                <button class="btn-secondary"><x-icon name="filter" class="h-4 w-4" /> Filter</button>
            </form>
        @endif

        <div class="table-wrap">
            <table class="data-table">
                <thead><tr><th>Student</th><th>Roll number</th><th>Department</th><th>Status</th><th class="text-right"></th></tr></thead>
                <tbody>
                @forelse ($students as $s)
                    <tr>
                        <td>
                            <div class="flex items-center gap-3">
                                <x-avatar :name="$s->name" />
                                <div class="min-w-0">
                                    <p class="truncate font-medium text-slate-900">{{ $s->name }}</p>
                                    <p class="truncate text-xs text-slate-500">{{ $s->email }}</p>
                                </div>
                            </div>
                        </td>
                        <td class="font-mono text-xs">{{ $s->roll_number ?? '—' }}</td>
                        <td>{{ $s->department?->name ?? '—' }}</td>
                        <td><x-status-badge :status="$s->status" /></td>
                        <td class="text-right">@if (auth()->user()->isSuperAdmin())<a href="{{ route('admin.students.edit', $s) }}" class="link-action">Edit</a>@endif</td>
                    </tr>
                @empty
                    <tr><td colspan="5"><x-empty-state icon="cap" title="No students found" text="Students appear here once they're imported or their sign-ups are approved." /></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-app-layout>
