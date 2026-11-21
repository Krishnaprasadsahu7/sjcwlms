<x-app-layout>
    <x-slot name="header"><x-breadcrumb :items="['Manage', 'Courses', $course->title, 'New lesson']" /></x-slot>
    <div class="max-w-3xl">
        <x-page-header title="New lesson" :subtitle="$course->title" />
        <div class="mt-6">
            <x-form-card :action="route('admin.courses.lessons.store', $course)" files submit="Add lesson" :cancel="route('admin.courses.edit', $course)">
                @include('admin.lessons._fields')
            </x-form-card>
        </div>
    </div>
</x-app-layout>
