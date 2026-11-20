<x-app-layout>
    <x-slot name="header"><x-breadcrumb :items="['Manage', 'Staff']" /></x-slot>
    <div class="mx-auto max-w-6xl px-4 py-8 sm:px-6 lg:px-8">
        <x-page-header title="Staff" subtitle="Department admins and faculty who run courses.">
            <x-slot name="actions">
                <a href="{{ route('admin.staff.create') }}" class="btn-primary"><x-icon name="plus" class="h-4 w-4" /> Add staff member</a>
            </x-slot>
        </x-page-header>

        <div class="mt-6">
            <x-flash />
            @if (session('warning'))
                <div class="alert-warning mb-6" role="status"><span>{{ session('warning') }}</span></div>
            @endif
        </div>

        @if ($departments->isNotEmpty())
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
                <thead><tr><th>Name</th><th>Role</th><th>Department</th><th>Status</th><th class="text-right">Actions</th></tr></thead>
                <tbody>
                @forelse ($staff as $s)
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
                        <td><span class="{{ $s->role === \App\Enums\Role::Faculty ? 'badge-neutral' : 'badge-primary' }}">{{ $s->role->label() }}</span></td>
                        <td>{{ $s->department?->name ?? '—' }}</td>
                        <td><x-status-badge :status="$s->status" /></td>
                        <td>
                            <div class="flex items-center justify-end gap-4">
                                @can('manageStaff', $s)
                                    <a href="{{ route('admin.staff.edit', $s) }}" class="link-action">Edit</a>
                                    <form method="POST" action="{{ route('admin.staff.'.($s->isActive() ? 'disable' : 'enable'), $s) }}">
                                        @csrf
                                        <button class="{{ $s->isActive() ? 'link-danger' : 'link-action' }}">{{ $s->isActive() ? 'Disable' : 'Enable' }}</button>
                                    </form>
                                @endcan
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5"><x-empty-state icon="users" title="No staff yet" text="Add department admins and faculty to get started." /></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-app-layout>
