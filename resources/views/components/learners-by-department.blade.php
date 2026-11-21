@props(['items', 'total'])
@php
    $bars = ['bg-primary', 'bg-secondary', 'bg-accent', 'bg-success', 'bg-pink-500', 'bg-danger', 'bg-sky-500', 'bg-amber-500'];
@endphp
<div {{ $attributes->merge(['class' => 'card']) }}>
    <div class="card-head">
        <h2 class="section-title">Learners by home department</h2>
        <span class="badge-neutral">{{ $items->count() }} {{ \Illuminate\Support\Str::plural('department', $items->count()) }}</span>
    </div>
    @if ($items->isEmpty())
        <x-empty-state icon="building" title="No learners yet" text="When students from any department enrol, you'll see where they come from here." />
    @else
        <ul class="space-y-4 p-6">
            @foreach ($items as $i => $item)
                @php($share = $total > 0 ? round($item['count'] * 100 / $total) : 0)
                <li>
                    <div class="flex items-center justify-between gap-3 text-sm">
                        <span class="flex min-w-0 items-center gap-2">
                            <span class="h-2.5 w-2.5 shrink-0 rounded-full {{ $bars[$i % count($bars)] }}"></span>
                            <span class="truncate font-medium text-ink">{{ $item['name'] }}</span>
                            @if ($item['code'])<span class="badge-neutral font-mono">{{ $item['code'] }}</span>@endif
                        </span>
                        <span class="shrink-0 text-slate-500"><span class="font-semibold text-ink">{{ $item['count'] }}</span> · {{ $share }}%</span>
                    </div>
                    <div class="mt-1.5 h-2 overflow-hidden rounded-full bg-slate-100">
                        <div class="h-full rounded-full {{ $bars[$i % count($bars)] }}" style="width: {{ $share }}%"></div>
                    </div>
                </li>
            @endforeach
        </ul>
    @endif
</div>
