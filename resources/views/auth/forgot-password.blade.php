<x-guest-layout>
    <h1 class="font-display text-3xl font-semibold tracking-tight text-slate-900">Reset your password</h1>
    <p class="mt-2 text-sm text-slate-500">{{ __('Forgot your password? No problem. Just let us know your email address and we will email you a password reset link that will allow you to choose a new one.') }}</p>

    <x-auth-session-status class="mt-6" :status="session('status')" />

    <form method="POST" action="{{ route('password.email') }}" class="mt-8 space-y-5">
        @csrf
        <div>
            <x-input-label for="email" :value="__('Email')" />
            <x-text-input id="email" class="mt-1 block w-full" type="email" name="email" :value="old('email')" required autofocus />
            <x-input-error :messages="$errors->get('email')" class="mt-2" />
        </div>

        <x-primary-button class="w-full py-2.5">{{ __('Email Password Reset Link') }}</x-primary-button>
    </form>

    <p class="mt-8 text-center text-sm">
        <a href="{{ route('login') }}" class="inline-flex items-center gap-1 font-semibold text-primary hover:text-primary/80"><x-icon name="arrow-left" class="h-4 w-4" /> Back to sign in</a>
    </p>
</x-guest-layout>
