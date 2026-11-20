<x-app-layout>
    <x-slot name="header"><h2 class="font-semibold text-xl text-gray-800 leading-tight">Audit log</h2></x-slot>
    <div class="py-6 max-w-6xl mx-auto sm:px-6 lg:px-8">
        <form method="GET" class="mb-4 flex gap-2 items-end">
            <div>
                <label class="block text-sm" for="action">Action</label>
                <select id="action" name="action" class="border-gray-300 rounded">
                    <option value="">All</option>
                    @foreach ($actions as $a)<option value="{{ $a }}" @selected(request('action') === $a)>{{ $a }}</option>@endforeach
                </select>
            </div>
            <div>
                <label class="block text-sm" for="user_id">User</label>
                <select id="user_id" name="user_id" class="border-gray-300 rounded">
                    <option value="">All</option>
                    @foreach ($users as $u)<option value="{{ $u->id }}" @selected((string) request('user_id') === (string) $u->id)>{{ $u->name }}</option>@endforeach
                </select>
            </div>
            <x-primary-button>Filter</x-primary-button>
        </form>
        <table class="w-full text-left bg-white text-sm">
            <thead><tr><th class="p-2">When</th><th>User</th><th>Action</th><th>Subject</th><th>Details</th><th>IP</th></tr></thead>
            <tbody>
            @forelse ($logs as $log)
                <tr class="border-t align-top">
                    <td class="p-2 whitespace-nowrap">{{ $log->created_at?->format('Y-m-d H:i:s') }}</td>
                    <td>{{ $log->user_id ? ($userNames[$log->user_id] ?? '#'.$log->user_id) : 'System' }}</td>
                    <td>{{ $log->action }}</td>
                    <td>{{ $log->subject_type ? class_basename($log->subject_type).' #'.$log->subject_id : '-' }}</td>
                    <td><code>{{ $log->details ? json_encode($log->details) : '' }}</code></td>
                    <td>{{ $log->ip }}</td>
                </tr>
            @empty
                <tr><td class="p-2" colspan="6">No entries.</td></tr>
            @endforelse
            </tbody>
        </table>
        <div class="mt-4">{{ $logs->links() }}</div>
    </div>
</x-app-layout>
