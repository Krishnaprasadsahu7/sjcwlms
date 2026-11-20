<x-app-layout>
    <x-slot name="header"><x-breadcrumb :items="['Manage', 'Audit log']" /></x-slot>
    <div class="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8">
        <x-page-header title="Audit log" subtitle="Every important change, who made it and when." />

        <form method="GET" class="card mt-6 mb-4 flex flex-wrap items-end gap-4 p-4">
            <div>
                <label class="form-label" for="action">Action</label>
                <select id="action" name="action" class="form-input min-w-52">
                    <option value="">All actions</option>
                    @foreach ($actions as $a)<option value="{{ $a }}" @selected(request('action') === $a)>{{ $a }}</option>@endforeach
                </select>
            </div>
            <div>
                <label class="form-label" for="user_id">User</label>
                <select id="user_id" name="user_id" class="form-input min-w-52">
                    <option value="">All users</option>
                    @foreach ($users as $u)<option value="{{ $u->id }}" @selected((string) request('user_id') === (string) $u->id)>{{ $u->name }}</option>@endforeach
                </select>
            </div>
            <x-primary-button><x-icon name="filter" class="h-4 w-4" /> Filter</x-primary-button>
        </form>

        <div class="table-wrap">
            <table class="data-table">
                <thead><tr><th>When</th><th>User</th><th>Action</th><th>Subject</th><th>Details</th><th>IP</th></tr></thead>
                <tbody>
                @forelse ($logs as $log)
                    <tr class="align-top">
                        <td class="whitespace-nowrap text-slate-500">{{ $log->created_at?->format('Y-m-d H:i:s') }}</td>
                        <td class="whitespace-nowrap font-medium text-slate-900">{{ $log->user_id ? ($userNames[$log->user_id] ?? '#'.$log->user_id) : 'System' }}</td>
                        <td>{{ $log->action }}</td>
                        <td class="whitespace-nowrap">{{ $log->subject_type ? class_basename($log->subject_type).' #'.$log->subject_id : '—' }}</td>
                        <td class="max-w-xs"><code class="break-all rounded bg-slate-100 px-1.5 py-0.5 text-xs text-slate-600">{{ $log->details ? json_encode($log->details) : '' }}</code></td>
                        <td class="whitespace-nowrap font-mono text-xs text-slate-500">{{ $log->ip }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6"><x-empty-state icon="clipboard" title="No entries" text="Actions will be recorded here as people use the portal." /></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $logs->links() }}</div>
    </div>
</x-app-layout>
