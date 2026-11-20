<x-app-layout>
    <x-slot name="header"><h2 class="font-semibold text-xl text-gray-800 leading-tight">Edit {{ $user->name }}</h2></x-slot>
    <div class="py-6 max-w-xl mx-auto sm:px-6 lg:px-8">
        @if ($errors->any())
            <div class="mb-4 text-red-600 text-sm"><ul>@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
        @endif
        <form method="POST" action="{{ route('admin.students.update', $user) }}">
            @csrf
            @method('PUT')
            @foreach ([['name', 'Name', 'text'], ['roll_number', 'Roll number', 'text'], ['email', 'Email', 'email'], ['phone', 'Phone', 'text']] as [$f, $label, $type])
                <div class="mb-4">
                    <label class="block text-sm font-medium" for="{{ $f }}">{{ $label }}</label>
                    <input id="{{ $f }}" type="{{ $type }}" name="{{ $f }}" value="{{ old($f, $user->$f) }}" @required($f !== 'phone') class="mt-1 w-full border-gray-300 rounded">
                </div>
            @endforeach
            <div class="mb-4">
                <label class="block text-sm font-medium" for="department_id">Home department</label>
                <select id="department_id" name="department_id" class="mt-1 w-full border-gray-300 rounded">
                    <option value="">None</option>
                    @foreach ($departments as $d)
                        <option value="{{ $d->id }}" @selected((int) old('department_id', $user->department_id) === $d->id)>{{ $d->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="mb-4">
                <label class="block text-sm font-medium" for="status">Status</label>
                <select id="status" name="status" class="mt-1 w-full border-gray-300 rounded">
                    @foreach (\App\Enums\UserStatus::cases() as $st)
                        <option value="{{ $st->value }}" @selected(old('status', $user->status->value) === $st->value)>{{ ucfirst($st->value) }}</option>
                    @endforeach
                </select>
            </div>
            <x-primary-button>Save</x-primary-button>
        </form>
    </div>
</x-app-layout>
