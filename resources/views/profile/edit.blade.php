<x-app-layout>
    <x-slot name="header"><x-breadcrumb :items="['Account', __('Profile')]" /></x-slot>

    <div class="mx-auto max-w-3xl space-y-6 px-4 py-8 sm:px-6 lg:px-8">
        <div class="flex items-center gap-4">
            <x-avatar :name="Auth::user()->name" size="h-14 w-14 text-base" />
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
