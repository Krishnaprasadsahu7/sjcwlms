<x-app-layout>
    <x-slot name="header"><x-breadcrumb :items="['Manage', 'Departments', $department->name]" /></x-slot>
    <div class="mx-auto max-w-3xl px-4 py-8 sm:px-6 lg:px-8">
        <x-page-header :title="$department->name" subtitle="Department settings and default course rules." />
        <div class="mt-6">
            <x-form-card :action="route('admin.departments.update', $department)" method="PUT" files submit="Save changes" :cancel="auth()->user()->isSuperAdmin() ? route('admin.departments.index') : route('admin.dashboard')">
                @include('admin.departments._fields')
            </x-form-card>
        </div>
    </div>
</x-app-layout>
