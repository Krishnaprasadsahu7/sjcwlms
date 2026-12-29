<x-guest-layout>
    <h1 class="text-3xl font-bold text-ink">Create your student account</h1>
    <p class="mt-2 text-sm text-slate-500">Use your college email.@if (\App\Support\Settings::get('signup_requires_approval')) An admin will approve your account before you can sign in.@endif</p>

    <form method="POST" action="{{ route('register') }}" class="mt-8 space-y-5">
        @csrf

        <div>
            <x-input-label for="name" :value="__('Name')" />
            <x-text-input id="name" class="mt-1 block w-full" type="text" name="name" :value="old('name')" required autofocus autocomplete="name" />
            <x-input-error :messages="$errors->get('name')" class="mt-2" />
        </div>

        <div class="grid gap-5 sm:grid-cols-2">
            <div>
                <x-input-label for="roll_number" :value="__('Roll number')" />
                <x-text-input id="roll_number" class="mt-1 block w-full" type="text" name="roll_number" :value="old('roll_number')" required />
                <x-input-error :messages="$errors->get('roll_number')" class="mt-2" />
            </div>
            <div>
                <x-input-label for="department_id" :value="__('Department (optional)')" />
                <select id="department_id" name="department_id" class="form-input">
                    <option value="">—</option>
                    @foreach ($departments as $d)
                        <option value="{{ $d->id }}" @selected((string) old('department_id') === (string) $d->id)>{{ $d->name }}</option>
                    @endforeach
                </select>
                <x-input-error :messages="$errors->get('department_id')" class="mt-2" />
            </div>
        </div>

        <div>
            <x-input-label for="email" :value="__('Email')" />
            <x-text-input id="email" class="mt-1 block w-full" type="email" name="email" :value="old('email')" required autocomplete="username" placeholder="you@college.edu" />
            <x-input-error :messages="$errors->get('email')" class="mt-2" />
        </div>

        <div class="grid gap-5 sm:grid-cols-2">
            <div>
                <x-input-label for="password" :value="__('Password')" />
                <x-text-input id="password" class="mt-1 block w-full" type="password" name="password" required autocomplete="new-password" />
                <x-input-error :messages="$errors->get('password')" class="mt-2" />
            </div>
            <div>
                <x-input-label for="password_confirmation" :value="__('Confirm Password')" />
                <x-text-input id="password_confirmation" class="mt-1 block w-full" type="password" name="password_confirmation" required autocomplete="new-password" />
                <x-input-error :messages="$errors->get('password_confirmation')" class="mt-2" />
            </div>
        </div>

        <x-primary-button class="w-full py-2.5">{{ __('Register') }}</x-primary-button>
    </form>

    <p class="mt-8 text-center text-sm text-slate-500">
        {{ __('Already registered?') }}
        <a href="{{ route('login') }}" class="font-semibold text-link hover:text-link/80">{{ __('Log in') }}</a>
    </p>
</x-guest-layout>
