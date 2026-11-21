<x-app-layout>
    <x-slot name="header"><x-breadcrumb :items="['Manage', 'Courses', $course->title, $lesson->title]" /></x-slot>
    <div class="max-w-3xl space-y-6">
        <x-page-header title="Edit lesson" :subtitle="$course->title" />
        <x-form-card :action="route('admin.lessons.update', $lesson)" method="PUT" files submit="Save lesson" :cancel="route('admin.courses.edit', $course)">
            @include('admin.lessons._fields')
        </x-form-card>
        <form method="POST" action="{{ route('admin.lessons.destroy', $lesson) }}" onsubmit="return confirm('Delete this lesson and every student&#39;s progress on it?')">
            @csrf
            @method('DELETE')
            <button class="btn-soft-danger btn-sm">Delete lesson</button>
        </form>
    </div>
</x-app-layout>
