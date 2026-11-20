<x-app-layout>
    <x-slot name="header"><h2 class="font-semibold text-xl text-gray-800 leading-tight">Settings</h2></x-slot>
    <div class="py-6 max-w-xl mx-auto sm:px-6 lg:px-8">
        @if (session('status'))<p class="mb-4 text-green-700">{{ session('status') }}</p>@endif
        @if ($errors->any())
            <div class="mb-4 text-red-600 text-sm"><ul>@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
        @endif
        <form method="POST" action="{{ route('admin.settings.update') }}">
            @csrf
            @method('PUT')
            <div class="mb-4">
                <label class="block text-sm font-medium" for="college_name">College name</label>
                <input id="college_name" name="college_name" value="{{ old('college_name', $college_name) }}" required maxlength="150" class="mt-1 w-full border-gray-300 rounded">
            </div>
            <div class="mb-4">
                <input type="hidden" name="signup_enabled" value="0">
                <label><input type="checkbox" name="signup_enabled" value="1" @checked(old('signup_enabled', $signup_enabled))> Allow student self sign-up</label>
            </div>
            <div class="mb-4">
                <input type="hidden" name="bulk_upload_enabled" value="0">
                <label><input type="checkbox" name="bulk_upload_enabled" value="1" @checked(old('bulk_upload_enabled', $bulk_upload_enabled))> Allow bulk student upload</label>
            </div>
            <div class="mb-4">
                <label class="block text-sm font-medium" for="allowed_email_domains">Allowed email domains (one per line)</label>
                <textarea id="allowed_email_domains" name="allowed_email_domains" rows="5" class="mt-1 w-full border-gray-300 rounded">{{ old('allowed_email_domains', $domains) }}</textarea>
            </div>
            <x-primary-button>Save</x-primary-button>
        </form>
    </div>
</x-app-layout>
