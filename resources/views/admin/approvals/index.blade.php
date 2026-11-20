<x-app-layout>
    <x-slot name="header"><x-breadcrumb :items="['Manage', 'Approvals']" /></x-slot>
    <div class="mx-auto max-w-6xl px-4 py-8 sm:px-6 lg:px-8">
        <x-page-header title="Pending sign-ups" subtitle="Students who registered themselves and are waiting for approval." />

        <div class="mt-6"><x-flash /></div>

        <div class="table-wrap">
            <table class="data-table">
                <thead><tr><th>Student</th><th>Roll number</th><th>Department</th><th>Requested</th><th class="text-right">Decision</th></tr></thead>
                <tbody>
                @forelse ($pending as $u)
                    <tr>
                        <td>
                            <div class="flex items-center gap-3">
                                <x-avatar :name="$u->name" />
                                <div class="min-w-0">
                                    <p class="truncate font-medium text-slate-900">{{ $u->name }}</p>
                                    <p class="truncate text-xs text-slate-500">{{ $u->email }}</p>
                                </div>
                            </div>
                        </td>
                        <td class="font-mono text-xs">{{ $u->roll_number }}</td>
                        <td>{{ $u->department?->name ?? '—' }}</td>
                        <td class="whitespace-nowrap text-slate-500">{{ $u->created_at?->diffForHumans() }}</td>
                        <td>
                            <div class="flex items-center justify-end gap-2">
                                <form method="POST" action="{{ route('admin.approvals.reject', $u) }}" onsubmit="return confirm('Reject and delete this sign-up?')">@csrf<button class="btn-secondary btn-sm text-danger">Reject</button></form>
                                <form method="POST" action="{{ route('admin.approvals.approve', $u) }}">@csrf<button class="btn-primary btn-sm">Approve</button></form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5"><x-empty-state icon="check-circle" title="All caught up" text="No pending sign-ups." /></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-app-layout>
