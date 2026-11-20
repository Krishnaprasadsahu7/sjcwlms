<x-app-layout>
    <x-slot name="header"><h2 class="font-semibold text-xl text-gray-800 leading-tight">Staff</h2></x-slot>
    <div class="py-6 max-w-5xl mx-auto sm:px-6 lg:px-8">
        @if (session('status'))<p class="mb-4 text-green-700">{{ session('status') }}</p>@endif
        @if (session('warning'))<p class="mb-4 text-amber-700">{{ session('warning') }}</p>@endif
        @if ($errors->any())
            <div class="mb-4 text-red-600 text-sm"><ul>@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
        @endif
        <a href="{{ route('admin.staff.create') }}" class="underline">Add staff member</a>
        @if ($departments->isNotEmpty())
            <form method="GET" class="mt-4">
                <select name="department_id" class="border-gray-300 rounded">
                    <option value="">All departments</option>
                    @foreach ($departments as $d)
                        <option value="{{ $d->id }}" @selected((string) request('department_id') === (string) $d->id)>{{ $d->name }}</option>
                    @endforeach
                </select>
                <button class="underline">Filter</button>
            </form>
        @endif
        <table class="w-full mt-4 text-left bg-white">
            <thead><tr><th class="p-2">Name</th><th>Email</th><th>Role</th><th>Department</th><th>Status</th><th></th></tr></thead>
            <tbody>
            @foreach ($staff as $s)
                <tr class="border-t">
                    <td class="p-2">{{ $s->name }}</td>
                    <td>{{ $s->email }}</td>
                    <td>{{ $s->role->label() }}</td>
                    <td>{{ $s->department?->name ?? '-' }}</td>
                    <td>{{ ucfirst($s->status->value) }}</td>
                    <td class="flex gap-3">
                        @can('manageStaff', $s)
                            <a href="{{ route('admin.staff.edit', $s) }}" class="underline">Edit</a>
                            <form method="POST" action="{{ route('admin.staff.'.($s->isActive() ? 'disable' : 'enable'), $s) }}">
                                @csrf
                                <button class="underline">{{ $s->isActive() ? 'Disable' : 'Enable' }}</button>
                            </form>
                        @endcan
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
</x-app-layout>
