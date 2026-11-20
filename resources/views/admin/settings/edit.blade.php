<x-app-layout>
    <x-slot name="header"><x-breadcrumb :items="['Manage', 'Settings']" /></x-slot>
    <div class="mx-auto max-w-3xl px-4 py-8 sm:px-6 lg:px-8">
        <x-page-header title="Settings" subtitle="Portal-wide options that apply to every department." />
        <div class="mt-6">
            <x-form-card :action="route('admin.settings.update')" method="PUT" submit="Save settings">
                <div>
                    <label class="form-label" for="college_name">College name</label>
                    <input id="college_name" name="college_name" value="{{ old('college_name', $college_name) }}" required maxlength="150" class="form-input">
                    <p class="form-hint">Shown in the sidebar, login page and emails.</p>
                </div>

                <div class="divide-y divide-slate-100 rounded-xl ring-1 ring-slate-200">
                    @foreach ([['signup_enabled', 'Allow student self sign-up', 'Students can register with an allowed college email and wait for approval.', $signup_enabled], ['bulk_upload_enabled', 'Allow bulk student upload', 'Super admins can import students from Excel or CSV.', $bulk_upload_enabled]] as [$key, $label, $hint, $value])
                        <label class="flex cursor-pointer items-start justify-between gap-4 p-4">
                            <span>
                                <span class="block text-sm font-medium text-slate-900">{{ $label }}</span>
                                <span class="block text-sm text-slate-500">{{ $hint }}</span>
                            </span>
                            <input type="hidden" name="{{ $key }}" value="0">
                            <input type="checkbox" name="{{ $key }}" value="1" class="form-check mt-1 h-5 w-5" @checked(old($key, $value))>
                        </label>
                    @endforeach
                </div>

                <div>
                    <label class="form-label" for="allowed_email_domains">Allowed email domains</label>
                    <textarea id="allowed_email_domains" name="allowed_email_domains" rows="4" class="form-input font-mono" placeholder="college.edu">{{ old('allowed_email_domains', $domains) }}</textarea>
                    <p class="form-hint">One per line. Self sign-up only accepts these domains.</p>
                </div>
            </x-form-card>
        </div>
    </div>
</x-app-layout>
