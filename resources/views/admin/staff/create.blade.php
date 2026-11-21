<x-app-layout>
    <x-slot name="header"><x-breadcrumb :items="['Manage', 'Staff', 'Add']" /></x-slot>
    <div class="max-w-3xl">
        <x-page-header title="Add staff member" subtitle="They'll get an email with a link to set their password." />
        <div class="mt-6">
            <x-form-card :action="route('admin.staff.store')" submit="Add and send set-password email" :cancel="route('admin.staff.index')">
                @include('admin.staff._fields')
            </x-form-card>
        </div>
    </div>
</x-app-layout>
