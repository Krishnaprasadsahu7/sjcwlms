{{-- Placeholder until the designer (Task 4) replaces this view. --}}
<x-app-layout>
    <x-slot name="header"><x-breadcrumb :items="['Manage', 'Certificates', $template->name]" /></x-slot>
    <div class="space-y-6">
        <x-page-header :title="$template->name" :subtitle="$template->department->name">
            <x-slot name="actions">
                <a href="{{ route('admin.templates.index', auth()->user()->isSuperAdmin() ? ['department_id' => $template->department_id] : []) }}" class="btn-secondary btn-sm">
                    <x-icon name="arrow-left" class="h-4 w-4" /> Templates
                </a>
            </x-slot>
        </x-page-header>

        <x-flash />

        <div class="card">
            <x-empty-state icon="award" title="The designer is on its way"
                :text="'Version '.($template->latestVersion?->version ?? 0).' is saved. The visual designer will open here.'" />
        </div>
    </div>
</x-app-layout>
