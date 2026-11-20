<x-app-layout>
    <x-slot name="header"><h2 class="font-semibold text-xl text-gray-800 leading-tight">Pending sign-ups</h2></x-slot>
    <div class="py-6 max-w-5xl mx-auto sm:px-6 lg:px-8">
        @if (session('status'))<p class="mb-4 text-green-700">{{ session('status') }}</p>@endif
        <table class="w-full text-left bg-white">
            <thead><tr><th class="p-2">Name</th><th>Roll number</th><th>Email</th><th>Department</th><th></th></tr></thead>
            <tbody>
            @forelse ($pending as $u)
                <tr class="border-t">
                    <td class="p-2">{{ $u->name }}</td>
                    <td>{{ $u->roll_number }}</td>
                    <td>{{ $u->email }}</td>
                    <td>{{ $u->department?->name ?? '-' }}</td>
                    <td class="flex gap-2">
                        <form method="POST" action="{{ route('admin.approvals.approve', $u) }}">@csrf<button class="underline">Approve</button></form>
                        <form method="POST" action="{{ route('admin.approvals.reject', $u) }}" onsubmit="return confirm('Reject and delete this sign-up?')">@csrf<button class="underline text-red-700">Reject</button></form>
                    </td>
                </tr>
            @empty
                <tr><td class="p-2" colspan="5">No pending sign-ups.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</x-app-layout>
