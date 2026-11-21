<x-guest-layout>
    <h1 class="font-display text-3xl font-semibold tracking-tight text-slate-900">Welcome back</h1>
    <p class="mt-2 text-sm text-slate-500">Sign in to continue to your courses.</p>

    <x-auth-session-status class="mt-6" :status="session('status')" />

    <form method="POST" action="{{ route('login') }}" class="mt-8 space-y-5">
        @csrf

        <div>
            <x-input-label for="email" :value="__('Email')" />
            <x-text-input id="email" class="mt-1 block w-full" type="email" name="email" :value="old('email')" required autofocus autocomplete="username" placeholder="you@college.edu" />
            <x-input-error :messages="$errors->get('email')" class="mt-2" />
        </div>

        <div>
            <div class="flex items-center justify-between">
                <x-input-label for="password" :value="__('Password')" />
                @if (Route::has('password.request'))
                    <a class="text-sm font-medium text-primary hover:text-primary/80" href="{{ route('password.request') }}">{{ __('Forgot your password?') }}</a>
                @endif
            </div>
            <x-text-input id="password" class="mt-1 block w-full" type="password" name="password" required autocomplete="current-password" />
            <x-input-error :messages="$errors->get('password')" class="mt-2" />
        </div>

        <label for="remember_me" class="flex items-center gap-2">
            <input id="remember_me" type="checkbox" class="form-check" name="remember">
            <span class="text-sm text-slate-600">{{ __('Remember me') }}</span>
        </label>

        <x-primary-button class="w-full py-2.5">{{ __('Log in') }}</x-primary-button>
    </form>

    @if (Route::has('register') && \App\Support\Settings::get('signup_enabled'))
        <p class="mt-8 text-center text-sm text-slate-500">
            New student?
            <a href="{{ route('register') }}" class="font-semibold text-primary hover:text-primary/80">Create an account</a>
        </p>
    @endif
</x-guest-layout>
