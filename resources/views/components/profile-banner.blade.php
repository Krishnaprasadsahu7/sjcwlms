@php
    $me = Auth::user();
    $tone = $me->isSuperAdmin() ? 'badge-orange' : ($me->role === \App\Enums\Role::Student ? 'badge-success' : 'badge-primary');
@endphp
<div class="card overflow-hidden">
    <div class="relative h-24 overflow-hidden bg-gradient-to-r from-primary/90 via-primary to-accent sm:h-28">
        <div class="dots-light absolute inset-0 opacity-40"></div>
        <span class="absolute -right-10 -top-16 h-48 w-48 rounded-full bg-white/10"></span>
        <span class="absolute right-40 top-6 h-16 w-16 rounded-full border-4 border-white/20"></span>
        <svg class="absolute bottom-3 left-1/2 h-10 w-24 text-secondary/80" viewBox="0 0 96 40" fill="none"><path d="M4 28c10-18 22-18 32 0s22 18 32 0 18-18 24-8" stroke="currentColor" stroke-width="5" stroke-linecap="round"/></svg>
    </div>
    <div class="flex flex-col gap-4 px-6 pb-5 sm:flex-row sm:items-end sm:justify-between">
        <div class="flex items-end gap-4">
            <x-avatar :name="$me->name" size="-mt-10 h-20 w-20 text-2xl ring-4 ring-white" />
            <div class="pb-1">
                <p class="font-display text-xl font-bold text-ink">{{ $me->name }}</p>
                <div class="mt-1 flex flex-wrap items-center gap-2 text-sm text-slate-500">
                    <span class="{{ $tone }}">{{ $me->role->label() }}</span>
                    @if ($me->department)<span class="inline-flex items-center gap-1"><x-icon name="building" class="h-4 w-4" /> {{ $me->department->name }}</span>@endif
                    @if ($me->roll_number)<span class="inline-flex items-center gap-1"><x-icon name="cap" class="h-4 w-4" /> {{ $me->roll_number }}</span>@endif
                </div>
            </div>
        </div>
        <a href="{{ route('profile.edit') }}" class="btn-soft btn-sm self-start sm:self-auto"><x-icon name="user" class="h-4 w-4" /> Edit profile</a>
    </div>
</div>
