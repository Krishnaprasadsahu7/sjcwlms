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
        <section class="relative overflow-hidden rounded-3xl bg-sidebar px-6 py-8 sm:px-10">
            <div class="pointer-events-none absolute -right-20 -top-24 h-72 w-72 rounded-full bg-primary/50 blur-3xl"></div>
            <div class="pointer-events-none absolute -bottom-24 right-40 h-56 w-56 rounded-full bg-accent/30 blur-3xl"></div>
            <div class="relative flex flex-col gap-6 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <p class="text-sm font-medium text-sidebar-fg">{{ $greeting }},</p>
                    <h1 class="mt-1 text-2xl font-semibold tracking-tight text-white sm:text-3xl">{{ $me->name }}</h1>
                    <p class="mt-2 text-sm text-sidebar-fg">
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
                <x-stat-card label="Active departments" :value="$departments" icon="building" :href="route('admin.departments.index')" />
            @endif
            <x-stat-card label="Students" :value="$students" icon="cap" tone="accent" :href="route('admin.students.index')" />
            <x-stat-card label="Faculty" :value="$faculty" icon="users" tone="success" :href="$me->role === Role::Faculty ? null : route('admin.staff.index')" />
            @if ($super)
                <x-stat-card label="Pending sign-ups" :value="$pending" icon="clock" tone="warning" :href="route('admin.approvals.index')" />
            @else
                <x-stat-card label="Department admins" :value="$deptAdmins" icon="building" />
            @endif
        </section>

        <section class="grid gap-6 lg:grid-cols-3">
            {{-- Quick links --}}
            <div class="card lg:col-span-2">
                <div class="border-b border-slate-100 px-6 py-4">
                    <h2 class="text-base font-semibold">Quick actions</h2>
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
                    @foreach ($actions as [$icon, $title, $text, $href])
                        <a href="{{ $href }}" class="group flex items-start gap-4 rounded-xl p-4 ring-1 ring-slate-200 transition hover:bg-slate-50 hover:ring-primary/30">
                            <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-primary/10 text-primary transition group-hover:bg-primary group-hover:text-primary-fg">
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
                    <h2 class="text-base font-semibold">Coming next</h2>
                </div>
                <ul class="space-y-4 p-6">
                    @foreach ([['book', 'Courses & video lessons', 'Add YouTube lessons and notes'], ['check-circle', 'Quizzes', 'MCQ, fill in the blank, true/false'], ['award', 'Certificates', 'Design your own certificate']] as [$icon, $title, $text])
                        <li class="flex items-start gap-3">
                            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-accent/10 text-accent"><x-icon :name="$icon" class="h-5 w-5" /></span>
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
