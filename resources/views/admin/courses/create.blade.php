<x-app-layout>
    <x-slot name="header"><x-breadcrumb :items="['Manage', 'Courses', 'New']" /></x-slot>
    <div class="max-w-3xl">
        <x-page-header title="New course" subtitle="Start with the details; add lessons and publish afterwards." />
        <div class="mt-6">
            <x-form-card :action="route('admin.courses.store')" files submit="Create course" :cancel="route('admin.courses.index')">
                @include('admin.courses._fields')
            </x-form-card>
        </div>
    </div>
</x-app-layout>
