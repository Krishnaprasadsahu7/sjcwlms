<nav class="flex flex-col gap-1" aria-label="Main">
    <x-nav-link :href="route('dashboard')" icon="home" :active="request()->routeIs('admin.dashboard', 'student.dashboard')">
        {{ __('Dashboard') }}
    </x-nav-link>

    @if (auth()->user()->role === \App\Enums\Role::Student)
        <x-nav-link :href="route('student.catalogue')" icon="book" :active="request()->routeIs('student.catalogue')">{{ \App\Support\Appearance\Appearance::label('catalogue') }}</x-nav-link>
        <x-nav-link :href="route('student.courses.index')" icon="cap" :active="request()->routeIs('student.courses.*')">{{ \App\Support\Appearance\Appearance::label('my_courses') }}</x-nav-link>
        <x-nav-link :href="route('student.certificates.index')" icon="award" :active="request()->routeIs('student.certificates.*')">{{ \App\Support\Appearance\Appearance::label('my_certificates') }}</x-nav-link>
    @endif

    @php($adminLinks = trim(view('layouts.admin-nav')->render()))
    @if ($adminLinks !== '')
        <p class="px-3 pb-1 pt-4 text-[11px] font-semibold uppercase tracking-wider text-slate-400">Manage</p>
        {!! $adminLinks !!}
    @endif

    <p class="px-3 pb-1 pt-4 text-[11px] font-semibold uppercase tracking-wider text-slate-400">Account</p>
    <x-nav-link :href="route('profile.edit')" icon="user" :active="request()->routeIs('profile.*')">
        {{ __('Profile') }}
    </x-nav-link>
    <form method="POST" action="{{ route('logout') }}">
        @csrf
        <button type="submit" class="side-link w-full hover:bg-danger/5 hover:text-danger">
            <x-icon name="logout" class="h-5 w-5" />
            <span>{{ __('Log Out') }}</span>
        </button>
    </form>
</nav>
