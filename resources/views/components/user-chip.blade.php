@php
    // Who is signed in, at the top of the side menu (replaces the old profile ribbon).
    $me = Auth::user();
    $tone = $me->isSuperAdmin() ? 'badge-orange' : ($me->role === \App\Enums\Role::Student ? 'badge-success' : 'badge-primary');
@endphp
<a href="{{ route('profile.edit') }}" class="mb-2 flex items-center gap-3 rounded-xl bg-slate-50 p-3 transition hover:bg-primary/5" title="Edit profile">
    <x-avatar :name="$me->name" size="h-11 w-11 text-sm" />
    <span class="min-w-0 flex-1">
        <span class="block truncate font-display text-sm font-semibold text-ink">{{ $me->name }}</span>
        <span class="mt-0.5 flex flex-wrap items-center gap-1.5">
            <span class="{{ $tone }} px-2 py-0.5 text-[11px]">{{ $me->role->label() }}</span>
            @if ($me->department)<span class="truncate text-[11px] font-medium text-slate-500">{{ $me->department->code }}</span>@endif
        </span>
    </span>
</a>
