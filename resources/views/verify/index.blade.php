<x-public-layout title="Verify a certificate" noindex>
    <section class="relative overflow-hidden">
        <span class="absolute -left-32 top-10 h-72 w-72 rounded-full bg-primary/[0.06]" aria-hidden="true"></span>
        <span class="dots absolute right-0 top-0 h-40 w-56 opacity-40" aria-hidden="true"></span>

        <div class="relative mx-auto max-w-3xl space-y-8 px-4 py-12 sm:px-6 sm:py-16">
            <div class="text-center">
                <span class="tile-teal mx-auto h-14 w-14"><x-icon name="award" class="h-7 w-7" /></span>
                <h1 class="mt-5 text-3xl font-bold sm:text-4xl">Verify a certificate</h1>
                <p class="mx-auto mt-3 max-w-xl text-slate-500">Enter the certificate number printed on the certificate, or scan its QR code.</p>
            </div>

            <form method="GET" action="{{ route('verify.index') }}" class="card p-4 sm:p-5" role="search">
                <label for="number" class="form-label">Certificate number</label>
                <div class="mt-1.5 flex flex-col gap-3 sm:flex-row">
                    <input id="number" name="number" type="text" value="{{ $number }}" placeholder="PHAR-2026-000123"
                           maxlength="40" required autocomplete="off" autocapitalize="characters" spellcheck="false"
                           class="form-input !mt-0 flex-1 py-3 font-mono text-base focus-visible:ring-4 focus-visible:ring-primary/20 sm:text-lg">
                    <button type="submit" class="btn-primary px-6 py-3 text-base"><x-icon name="check-circle" class="h-5 w-5" /> Verify</button>
                </div>
            </form>

            @if ($result)
                @include('verify.partials.result', ['result' => $result])
            @endif
        </div>
    </section>
</x-public-layout>
