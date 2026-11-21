<x-app-layout>
    <x-slot name="header"><x-breadcrumb :items="['Manage', 'Departments']" /></x-slot>
    <div class="mx-auto max-w-6xl px-4 py-8 sm:px-6 lg:px-8">
        <x-page-header title="Departments" subtitle="Each department runs its own courses, staff and certificates.">
            <x-slot name="actions">
                <a href="{{ route('admin.departments.create') }}" class="btn-primary"><x-icon name="plus" class="h-4 w-4" /> New department</a>
            </x-slot>
        </x-page-header>

        <div class="mt-6"><x-flash /></div>

        <div class="table-wrap">
            <table class="data-table">
                <thead><tr><th>Department</th><th>Code</th><th>Watch %</th><th>Pass %</th><th>Status</th><th class="text-right">Actions</th></tr></thead>
                <tbody>
                @forelse ($departments as $d)
                    <tr>
                        <td>
                            <div class="flex items-center gap-3">
                                @if ($d->logo_path)
                                    <img src="{{ asset('storage/'.$d->logo_path) }}" alt="" class="h-9 w-9 rounded-lg object-contain ring-1 ring-slate-200">
                                @else
                                    <span class="{{ ['tile-violet', 'tile-rose', 'tile-teal', 'tile-amber', 'tile-sky', 'tile-fuchsia'][$loop->index % 6] }} h-10 w-10"><x-icon name="building" class="h-5 w-5" /></span>
                                @endif
                                <span class="font-medium text-slate-900">{{ $d->name }}</span>
                            </div>
                        </td>
                        <td><span class="badge-primary font-mono">{{ $d->code }}</span></td>
                        <td>{{ $d->default_watch_percent }}%</td>
                        <td>{{ $d->default_pass_percent }}%</td>
                        <td><x-status-badge :status="$d->active ? 'active' : 'inactive'" /></td>
                        <td>
                            <div class="flex items-center justify-end gap-4">
                                <a href="{{ route('admin.departments.edit', $d) }}" class="link-action">Edit</a>
                                <form method="POST" action="{{ route('admin.departments.'.($d->active ? 'deactivate' : 'activate'), $d) }}">
                                    @csrf
                                    <button class="{{ $d->active ? 'link-danger' : 'link-action' }}">{{ $d->active ? 'Deactivate' : 'Activate' }}</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6"><x-empty-state icon="building" title="No departments yet" text="Create your first department to start adding staff and courses." /></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-app-layout>
