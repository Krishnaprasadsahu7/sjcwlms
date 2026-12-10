<section class="card" aria-live="polite">
    <div class="card-head"><h2 class="section-title">Readability</h2></div>
    <div class="p-6 text-sm">
        {{-- Server copy for the saved draft; Alpine replaces it with a live check as colours change. --}}
        <div x-show="false">
            @forelse ($warnings as $w)
                <p class="text-amber-800">{{ $w['pair'] }}: {{ number_format($w['ratio'], 2) }}:1</p>
            @empty
                <p class="text-success">All checked colour pairs are easy to read.</p>
            @endforelse
        </div>
        <template x-if="warnings.length === 0">
            <p class="text-success">All checked colour pairs are easy to read.</p>
        </template>
        <template x-if="warnings.length > 0">
            <div class="space-y-2">
                <p class="text-amber-900">Some colours may be hard to read (WCAG AA needs 4.5:1). You can still publish.</p>
                <ul class="space-y-1">
                    <template x-for="w in warnings" :key="w.label">
                        <li class="flex justify-between gap-3 rounded-lg bg-amber-50 px-3 py-1.5 text-amber-900"><span x-text="w.label"></span><span class="font-mono" x-text="w.ratio + ':1'"></span></li>
                    </template>
                </ul>
            </div>
        </template>
    </div>
</section>
