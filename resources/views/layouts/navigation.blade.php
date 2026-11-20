@php
    $u = Auth::user();
    $college = \App\Support\Settings::get('college_name');
@endphp
<div class="flex h-full flex-col gap-y-6 overflow-y-auto px-4 pb-4">
    <a href="{{ route('dashboard') }}" class="flex h-16 shrink-0 items-center gap-3 px-2">
        <x-application-logo class="h-9 w-9" />
        <span class="min-w-0">
            <span class="block truncate text-sm font-semibold text-white">{{ $college }}</span>
            <span class="block text-xs text-sidebar-fg">Certificate courses</span>
        </span>
    </a>

    <nav class="flex flex-1 flex-col gap-y-6" aria-label="Main">
        <div class="space-y-1">
            <x-nav-link :href="route('dashboard')" icon="home" :active="request()->routeIs('admin.dashboard', 'student.dashboard')">
                {{ __('Dashboard') }}
            </x-nav-link>
        </div>

        @php($adminLinks = trim(view('layouts.admin-nav')->render()))
        @if ($adminLinks !== '')
            <div>
                <p class="px-3 pb-2 text-[11px] font-semibold uppercase tracking-wider text-sidebar-fg/60">Manage</p>
                <div class="space-y-1">{!! $adminLinks !!}</div>
            </div>
        @endif

        <div class="mt-auto space-y-1 border-t border-white/10 pt-4">
            <x-nav-link :href="route('profile.edit')" icon="user" :active="request()->routeIs('profile.*')">
                {{ __('Profile') }}
            </x-nav-link>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="side-link w-full">
                    <x-icon name="logout" class="h-5 w-5 opacity-70" />
                    <span>{{ __('Log Out') }}</span>
                </button>
            </form>
        </div>
    </nav>
</div>
