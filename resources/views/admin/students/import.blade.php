<x-app-layout>
    <x-slot name="header"><h2 class="font-semibold text-xl text-gray-800 leading-tight">Import students</h2></x-slot>
    <div class="py-6 max-w-3xl mx-auto sm:px-6 lg:px-8">
        @if ($errors->any())
            <div class="mb-4 text-red-600 text-sm"><ul>@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
        @endif
        <p class="mb-2 text-sm">Upload an .xlsx or .csv with columns name, roll_number, email, phone (optional), department_code (optional).
            <a href="{{ route('admin.students.import.template') }}" class="underline">Download template</a></p>
        <form method="POST" action="{{ route('admin.students.import') }}" enctype="multipart/form-data">
            @csrf
            <input type="file" name="file" accept=".xlsx,.csv" required>
            <x-primary-button>Import</x-primary-button>
        </form>
        @if ($result)
            <p class="mt-6 font-medium">Created: {{ $result->created }}</p>
            @if ($result->emailFailed)
                <p class="mt-4">Created, but the set-password email could not be sent: {{ count($result->emailFailed) }}</p>
                <table class="w-full mt-2 text-left bg-white">
                    <thead><tr><th class="p-2">Row</th><th>Email</th></tr></thead>
                    <tbody>
                    @foreach ($result->emailFailed as $f)
                        <tr class="border-t"><td class="p-2">{{ $f['row'] }}</td><td>{{ $f['email'] }}</td></tr>
                    @endforeach
                    </tbody>
                </table>
            @endif
            @if ($result->skipped)
                <p class="mt-4">Skipped rows: {{ count($result->skipped) }}</p>
                <table class="w-full mt-2 text-left bg-white">
                    <thead><tr><th class="p-2">Row</th><th>Reason</th></tr></thead>
                    <tbody>
                    @foreach ($result->skipped as $s)
                        <tr class="border-t"><td class="p-2">{{ $s['row'] }}</td><td>{{ $s['reason'] }}</td></tr>
                    @endforeach
                    </tbody>
                </table>
            @endif
        @endif
    </div>
</x-app-layout>
