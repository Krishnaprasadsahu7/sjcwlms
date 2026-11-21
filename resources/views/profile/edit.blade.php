<x-app-layout>
    <x-slot name="header"><x-breadcrumb :items="['Account', __('Profile')]" /></x-slot>

    <div class="max-w-3xl space-y-6">
        <div class="flex items-center gap-4">
            <x-page-header :title="Auth::user()->name" :subtitle="Auth::user()->role->label().' · '.Auth::user()->email" />
        </div>

        <div class="card card-body sm:p-8">
            @include('profile.partials.update-profile-information-form')
        </div>

        <div class="card card-body sm:p-8">
            @include('profile.partials.update-password-form')
        </div>
    </div>
</x-app-layout>
