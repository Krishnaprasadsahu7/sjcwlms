<x-public-layout title="Too many checks" noindex>
    <section class="mx-auto max-w-3xl px-4 py-16 sm:px-6">
        <div class="card">
            <x-empty-state icon="clock" title="Too many checks" text="Too many checks. Please wait a minute and try again.">
                <a href="{{ route('verify.index') }}" class="btn-primary btn-sm mt-5">Back to verification</a>
            </x-empty-state>
        </div>
    </section>
</x-public-layout>
