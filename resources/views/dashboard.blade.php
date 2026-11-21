<x-app-layout>
    <x-slot name="header"><x-breadcrumb :items="['Dashboard']" /></x-slot>
    <div class="">
        <div class="card card-body">{{ __("You're logged in!") }}</div>
    </div>
</x-app-layout>
