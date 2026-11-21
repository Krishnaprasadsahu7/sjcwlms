<x-public-layout title="Verify a certificate" noindex>
    <section class="relative overflow-hidden">
        <span class="absolute -left-32 top-10 h-72 w-72 rounded-full bg-primary/[0.06]" aria-hidden="true"></span>
        <span class="dots absolute right-0 top-0 h-40 w-56 opacity-40" aria-hidden="true"></span>

        <div class="relative mx-auto max-w-3xl space-y-6 px-4 py-12 sm:px-6 sm:py-16">
            <div class="text-center">
                <h1 class="text-3xl font-bold sm:text-4xl">Certificate verification</h1>
                <p class="mx-auto mt-3 max-w-xl text-slate-500">The result of the QR code you scanned.</p>
            </div>

            @include('verify.partials.result', ['result' => $result])

            <p class="text-center">
                <a href="{{ route('verify.index') }}" class="link-action inline-flex items-center gap-1.5 rounded focus:outline-none focus-visible:ring-4 focus-visible:ring-primary/20"><x-icon name="arrow-left" class="h-4 w-4" /> Verify another certificate</a>
            </p>
        </div>
    </section>
</x-public-layout>
