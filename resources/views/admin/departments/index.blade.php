<x-app-layout>
    <x-slot name="header"><h2 class="font-semibold text-xl text-gray-800 leading-tight">Departments</h2></x-slot>
    <div class="py-6 max-w-5xl mx-auto sm:px-6 lg:px-8">
        @if (session('status'))<p class="mb-4 text-green-700">{{ session('status') }}</p>@endif
        <a href="{{ route('admin.departments.create') }}" class="underline">New department</a>
        <table class="w-full mt-4 text-left bg-white">
            <thead><tr><th class="p-2">Name</th><th>Code</th><th>Status</th><th></th></tr></thead>
            <tbody>
            @foreach ($departments as $d)
                <tr class="border-t">
                    <td class="p-2">{{ $d->name }}</td>
                    <td>{{ $d->code }}</td>
                    <td>{{ $d->active ? 'Active' : 'Inactive' }}</td>
                    <td class="flex gap-3">
                        <a href="{{ route('admin.departments.edit', $d) }}" class="underline">Edit</a>
                        <form method="POST" action="{{ route('admin.departments.'.($d->active ? 'deactivate' : 'activate'), $d) }}">
                            @csrf
                            <button class="underline">{{ $d->active ? 'Deactivate' : 'Activate' }}</button>
                        </form>
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
</x-app-layout>
