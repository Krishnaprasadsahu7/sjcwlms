@php
    $u = auth()->user();
    $links = [];
    if ($u && $u->isSuperAdmin()) {
        $links = [
            ['Departments', route('admin.departments.index'), 'admin.departments.*'],
            ['Staff', route('admin.staff.index'), 'admin.staff.*'],
            ['Students', route('admin.students.index'), 'admin.students.*'],
            ['Approvals', route('admin.approvals.index'), 'admin.approvals.*'],
            ['Settings', route('admin.settings.edit'), 'admin.settings.*'],
            ['Audit log', route('admin.audit.index'), 'admin.audit.*'],
        ];
    } elseif ($u && $u->role === \App\Enums\Role::DeptAdmin) {
        if ($u->department_id) {
            $links[] = ['My department', route('admin.departments.edit', $u->department_id), 'admin.departments.*'];
        }
        $links[] = ['Staff', route('admin.staff.index'), 'admin.staff.*'];
        $links[] = ['Students', route('admin.students.index'), 'admin.students.*'];
    } elseif ($u && $u->role === \App\Enums\Role::Faculty) {
        $links[] = ['Students', route('admin.students.index'), 'admin.students.*'];
    }
@endphp
@foreach ($links as [$label, $href, $pattern])
    @if ($responsive ?? false)
        <x-responsive-nav-link :href="$href" :active="request()->routeIs($pattern)">{{ $label }}</x-responsive-nav-link>
    @else
        <x-nav-link :href="$href" :active="request()->routeIs($pattern)">{{ $label }}</x-nav-link>
    @endif
@endforeach
