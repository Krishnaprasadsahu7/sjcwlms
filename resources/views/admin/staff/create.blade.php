<x-app-layout>
    <x-slot name="header"><h2 class="font-semibold text-xl text-gray-800 leading-tight">Add staff member</h2></x-slot>
    <div class="py-6 max-w-xl mx-auto sm:px-6 lg:px-8">
        <form method="POST" action="{{ route('admin.staff.store') }}">
            @csrf
            @include('admin.staff._fields')
            <x-primary-button>Add and send set-password email</x-primary-button>
        </form>
    </div>
</x-app-layout>
