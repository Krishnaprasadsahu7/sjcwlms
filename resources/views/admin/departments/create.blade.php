<x-app-layout>
    <x-slot name="header"><x-breadcrumb :items="['Manage', 'Departments', 'New']" /></x-slot>
    <div class="mx-auto max-w-3xl px-4 py-8 sm:px-6 lg:px-8">
        <x-page-header title="New department" subtitle="Set the department's identity and default course rules." />
        <div class="mt-6">
            <x-form-card :action="route('admin.departments.store')" files submit="Create department" :cancel="route('admin.departments.index')">
                @include('admin.departments._fields')
            </x-form-card>
        </div>
    </div>
</x-app-layout>
