<x-app-layout>
    <x-slot name="header"><x-breadcrumb :items="['Manage', 'Staff', $user->name]" /></x-slot>
    <div class="max-w-3xl">
        <div class="flex items-center gap-4">
            <x-avatar :name="$user->name" size="h-12 w-12 text-sm" />
            <x-page-header :title="'Edit '.$user->name" :subtitle="$user->email" />
        </div>
        <div class="mt-6">
            <x-form-card :action="route('admin.staff.update', $user)" method="PUT" submit="Save changes" :cancel="route('admin.staff.index')">
                @include('admin.staff._fields')
            </x-form-card>
        </div>
    </div>
</x-app-layout>
