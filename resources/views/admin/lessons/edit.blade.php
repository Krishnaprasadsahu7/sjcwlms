<x-app-layout>
    <x-slot name="header"><x-breadcrumb :items="['Manage', 'Courses', $course->title, $lesson->title]" /></x-slot>
    <div class="max-w-3xl space-y-6">
        <x-page-header title="Edit lesson" :subtitle="$course->title" />
        <x-form-card :action="route('admin.lessons.update', $lesson)" method="PUT" files submit="Save lesson" :cancel="route('admin.courses.edit', $course)">
            @include('admin.lessons._fields')
        </x-form-card>
        <div class="card">
            <div class="card-head flex flex-wrap items-center justify-between gap-3">
                <h2 class="font-display text-base font-semibold text-ink">Quiz for this lesson</h2>
                <a href="{{ route('admin.lessons.quiz.edit', $lesson) }}" class="btn-soft btn-sm">
                    <x-icon name="clipboard" class="h-4 w-4" />
                    {{ $quizCount ? 'Edit quiz ('.$quizCount.' '.\Illuminate\Support\Str::plural('question', $quizCount).')' : 'Add quiz' }}
                </a>
            </div>
            <div class="space-y-2 p-6 text-sm text-slate-600">
                <p>{{ $quizCount ? 'Students take this quiz after finishing the lesson, and must pass it to open the next lesson.' : 'This lesson has no quiz. Add questions to give students a quiz after the lesson.' }}</p>
            </div>
        </div>
        <form method="POST" action="{{ route('admin.lessons.destroy', $lesson) }}" data-confirm="Delete this lesson and every student&#39;s progress on it?">
            @csrf
            @method('DELETE')
            <button class="btn-soft-danger btn-sm">Delete lesson</button>
        </form>
    </div>
</x-app-layout>
