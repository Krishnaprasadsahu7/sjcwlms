@php
    use App\Enums\Role;
    use App\Enums\UserStatus;
    use App\Models\Department;
    use App\Models\User;

    $me = auth()->user();
    $super = $me->isSuperAdmin();
    $scope = fn ($q) => $super ? $q : $q->where('department_id', $me->department_id);

    $students = $scope(User::where('role', Role::Student)->where('status', '!=', UserStatus::Pending))->count();
    $faculty = $scope(User::where('role', Role::Faculty))->count();
    $deptAdmins = $scope(User::where('role', Role::DeptAdmin))->count();
    $departments = $super ? Department::where('active', true)->count() : null;
    $pending = $super ? User::where('role', Role::Student)->where('status', UserStatus::Pending)->count() : null;
    $myDept = $me->department;
    $hour = (int) now()->format('G');
    $greeting = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');
@endphp
<x-app-layout>
    <x-slot name="header"><x-breadcrumb :items="['Dashboard']" /></x-slot>

    <div class="mx-auto max-w-6xl space-y-8 px-4 py-8 sm:px-6 lg:px-8">
        {{-- Welcome banner --}}
        <section class="relative overflow-hidden rounded-3xl bg-hero px-6 py-9 shadow-xl shadow-violet-900/20 sm:px-10">
            <div class="pointer-events-none absolute -right-16 -top-20 h-72 w-72 rounded-full bg-fuchsia-400/40 blur-3xl"></div>
            <div class="pointer-events-none absolute -bottom-24 right-48 h-56 w-56 rounded-full bg-teal-300/30 blur-3xl"></div>
            <svg class="pointer-events-none absolute right-6 top-6 h-32 w-32 text-white/10" viewBox="0 0 100 100" fill="none" stroke="currentColor" stroke-width="1"><circle cx="50" cy="50" r="48"/><circle cx="50" cy="50" r="34"/><circle cx="50" cy="50" r="20"/></svg>
            <div class="relative flex flex-col gap-6 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <p class="text-sm font-medium text-violet-200">{{ $greeting }},</p>
                    <h1 class="mt-1 font-display text-3xl font-semibold tracking-tight text-white sm:text-4xl">{{ $me->name }}</h1>
                    <p class="mt-3 inline-flex items-center gap-2 rounded-full bg-white/10 px-3 py-1 text-xs font-medium text-white ring-1 ring-white/20">
                        {{ $me->role->label() }}@if (! $super && $myDept) &middot; {{ $myDept->name }}@endif
                    </p>
                </div>
                @if ($super)
                    <div class="flex flex-wrap gap-2">
                        <a href="{{ route('admin.departments.create') }}" class="btn bg-white text-slate-900 hover:bg-slate-100"><x-icon name="plus" class="h-4 w-4" /> New department</a>
                        <a href="{{ route('admin.students.import.form') }}" class="btn bg-white/10 text-white ring-1 ring-inset ring-white/20 hover:bg-white/20"><x-icon name="upload" class="h-4 w-4" /> Import students</a>
                    </div>
                @elseif ($me->role === Role::DeptAdmin)
                    <a href="{{ route('admin.staff.create') }}" class="btn bg-white text-slate-900 hover:bg-slate-100"><x-icon name="plus" class="h-4 w-4" /> Add faculty</a>
                @endif
            </div>
        </section>

        {{-- Stats --}}
        <section class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            @if ($super)
                <x-stat-card label="Active departments" :value="$departments" icon="building" tone="violet" hint="Running certificate courses" :href="route('admin.departments.index')" />
            @endif
            <x-stat-card label="Students" :value="$students" icon="cap" tone="teal" hint="Active and disabled accounts" :href="route('admin.students.index')" />
            <x-stat-card label="Faculty" :value="$faculty" icon="users" tone="sky" hint="Teaching staff" :href="$me->role === Role::Faculty ? null : route('admin.staff.index')" />
            @if ($super)
                <x-stat-card label="Pending sign-ups" :value="$pending" icon="clock" tone="amber" hint="Waiting for your approval" :href="route('admin.approvals.index')" />
            @else
                <x-stat-card label="Department admins" :value="$deptAdmins" icon="building" tone="rose" hint="Managing this department" />
            @endif
        </section>

        <section class="grid gap-6 lg:grid-cols-3">
            {{-- Quick links --}}
            <div class="card lg:col-span-2">
                <div class="border-b border-slate-100 px-6 py-4">
                    <h2 class="section-title">Quick actions</h2>
                </div>
                <div class="grid gap-3 p-6 sm:grid-cols-2">
                    @php
                        $actions = match (true) {
                            $super => [
                                ['building', 'Manage departments', 'Logos, watch % and pass marks', route('admin.departments.index')],
                                ['users', 'Manage staff', 'Appoint department admins', route('admin.staff.index')],
                                ['check-circle', 'Review sign-ups', 'Approve new student accounts', route('admin.approvals.index')],
                                ['sliders', 'Portal settings', 'College name, sign-up rules', route('admin.settings.edit')],
                            ],
                            $me->role === Role::DeptAdmin => array_values(array_filter([
                                $me->department_id ? ['building', 'Department settings', 'Logo, watch % and pass mark', route('admin.departments.edit', $me->department_id)] : null,
                                ['users', 'Faculty', 'Add and manage teachers', route('admin.staff.index')],
                                ['cap', 'Students', 'Students in your department', route('admin.students.index')],
                            ])),
                            default => [
                                ['cap', 'Students', 'Students in your department', route('admin.students.index')],
                                ['user', 'My profile', 'Update your details and password', route('profile.edit')],
                            ],
                        };
                    @endphp
                    @php($tiles = ['tile-violet', 'tile-rose', 'tile-teal', 'tile-amber'])
                    @foreach ($actions as $i => [$icon, $title, $text, $href])
                        <a href="{{ $href }}" class="group flex items-start gap-4 rounded-2xl bg-white p-4 ring-1 ring-slate-200/80 transition duration-300 hover:-translate-y-0.5 hover:shadow-lg hover:ring-violet-300">
                            <span class="{{ $tiles[$i % 4] }} h-11 w-11 transition duration-300 group-hover:scale-110 group-hover:rotate-3">
                                <x-icon :name="$icon" />
                            </span>
                            <span>
                                <span class="block text-sm font-semibold text-slate-900">{{ $title }}</span>
                                <span class="block text-sm text-slate-500">{{ $text }}</span>
                            </span>
                        </a>
                    @endforeach
                </div>
            </div>

            {{-- Coming next --}}
            <div class="card">
                <div class="border-b border-slate-100 px-6 py-4">
                    <h2 class="section-title">Coming next</h2>
                </div>
                <ul class="space-y-4 p-6">
                    @foreach ([['book', 'Courses & video lessons', 'Add YouTube lessons and notes', 'tile-sky'], ['check-circle', 'Quizzes', 'MCQ, fill in the blank, true/false', 'tile-fuchsia'], ['award', 'Certificates', 'Design your own certificate', 'tile-amber']] as [$icon, $title, $text, $tile])
                        <li class="flex items-start gap-3">
                            <span class="{{ $tile }} h-9 w-9 rounded-lg"><x-icon :name="$icon" class="h-5 w-5" /></span>
                            <span>
                                <span class="block text-sm font-medium text-slate-900">{{ $title }}</span>
                                <span class="block text-xs text-slate-500">{{ $text }}</span>
                            </span>
                        </li>
                    @endforeach
                </ul>
            </div>
        </section>
    </div>
</x-app-layout>
