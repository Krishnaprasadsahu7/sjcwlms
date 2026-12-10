<section class="card">
    <div class="card-head"><h2 class="section-title">Versions</h2></div>
    @if ($versions->isEmpty())
        <p class="p-6 text-sm text-slate-500">Nothing published yet. Everyone sees the default look.</p>
    @else
        <ul class="divide-y divide-slate-100">
            @foreach ($versions as $version)
                <li class="flex items-center justify-between gap-3 px-6 py-3 text-sm">
                    <div class="min-w-0">
                        <p class="font-medium text-ink">{{ $version->created_at->format('j M Y, H:i') }}</p>
                        <p class="truncate text-slate-500">{{ $version->publisher?->name ?? 'Unknown' }} · version {{ $version->id }}</p>
                    </div>
                    @if ($version->id === $liveId)
                        <span class="badge-success">Live</span>
                    @else
                        <form method="POST" action="{{ route('admin.appearance.restore', $version) }}"
                              onsubmit="return confirm('Publish version {{ $version->id }} again? Everyone sees it straight away, and the draft is replaced by it, so unsaved draft edits are discarded.')">
                            @csrf
                            <button type="submit" class="btn-secondary btn-sm">Restore</button>
                        </form>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif
</section>
