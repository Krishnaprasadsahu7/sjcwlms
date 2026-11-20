<x-app-layout>
    <x-slot name="header"><h2 class="font-semibold text-xl text-gray-800 leading-tight">Students</h2></x-slot>
    <div class="py-6 max-w-5xl mx-auto sm:px-6 lg:px-8">
        @if (session('status'))<p class="mb-4 text-green-700">{{ session('status') }}</p>@endif
        @if (auth()->user()->isSuperAdmin())
            <a href="{{ route('admin.students.import.form') }}" class="underline">Bulk import</a>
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
            <thead><tr><th class="p-2">Name</th><th>Roll number</th><th>Email</th><th>Department</th><th>Status</th><th></th></tr></thead>
            <tbody>
            @foreach ($students as $s)
                <tr class="border-t">
                    <td class="p-2">{{ $s->name }}</td>
                    <td>{{ $s->roll_number }}</td>
                    <td>{{ $s->email }}</td>
                    <td>{{ $s->department?->name ?? '-' }}</td>
                    <td>{{ ucfirst($s->status->value) }}</td>
                    <td>@if (auth()->user()->isSuperAdmin())<a href="{{ route('admin.students.edit', $s) }}" class="underline">Edit</a>@endif</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
</x-app-layout>
