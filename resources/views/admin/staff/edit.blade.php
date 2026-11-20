<x-app-layout>
    <x-slot name="header"><h2 class="font-semibold text-xl text-gray-800 leading-tight">Edit {{ $user->name }}</h2></x-slot>
    <div class="py-6 max-w-xl mx-auto sm:px-6 lg:px-8">
        <form method="POST" action="{{ route('admin.staff.update', $user) }}">
            @csrf
            @method('PUT')
            @include('admin.staff._fields')
            <x-primary-button>Save</x-primary-button>
        </form>
    </div>
</x-app-layout>
