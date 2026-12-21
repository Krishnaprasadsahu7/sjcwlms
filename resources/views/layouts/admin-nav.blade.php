@php
    $u = auth()->user();
    $links = [];
    // Renamable in Appearance → Menu labels.
    $courses = \App\Support\Appearance\Appearance::label('courses');
    $certificates = \App\Support\Appearance\Appearance::label('certificates');
    if ($u && $u->isSuperAdmin()) {
        $links = [
            ['Departments', route('admin.departments.index'), 'admin.departments.*', 'building'],
            [$courses, route('admin.courses.index'), 'admin.courses.*', 'book'],
            ['Learners', route('admin.learners.index'), 'admin.learners.*', 'chart'],
            [$certificates, route('admin.templates.index'), ['admin.templates.*', 'admin.grade-bands.*', 'admin.certificates.*'], 'award'],
            ['Staff', route('admin.staff.index'), 'admin.staff.*', 'users'],
            ['Students', route('admin.students.index'), 'admin.students.*', 'cap'],
            ['Approvals', route('admin.approvals.index'), 'admin.approvals.*', 'check-circle'],
            ['Appearance', route('admin.appearance.edit'), 'admin.appearance.*', 'palette'],
            ['Settings', route('admin.settings.edit'), 'admin.settings.*', 'sliders'],
            ['Audit log', route('admin.audit.index'), 'admin.audit.*', 'clipboard'],
        ];
    } elseif ($u && $u->role === \App\Enums\Role::DeptAdmin) {
        if ($u->department_id) {
            $links[] = ['My department', route('admin.departments.edit', $u->department_id), 'admin.departments.*', 'building'];
        }
        $links[] = [$courses, route('admin.courses.index'), 'admin.courses.*', 'book'];
        $links[] = ['Learners', route('admin.learners.index'), 'admin.learners.*', 'chart'];
        if ($u->department_id) {
            $links[] = [$certificates, route('admin.templates.index'), ['admin.templates.*', 'admin.grade-bands.*', 'admin.certificates.*'], 'award'];
        }
        $links[] = ['Staff', route('admin.staff.index'), 'admin.staff.*', 'users'];
        $links[] = ['Students', route('admin.students.index'), 'admin.students.*', 'cap'];
    } elseif ($u && $u->role === \App\Enums\Role::Faculty) {
        $links[] = [$courses, route('admin.courses.index'), 'admin.courses.*', 'book'];
        $links[] = ['Learners', route('admin.learners.index'), 'admin.learners.*', 'chart'];
        // Faculty see the issued list; template design stays with admins.
        $links[] = [$certificates, route('admin.certificates.index'), 'admin.certificates.*', 'award'];
        $links[] = ['Students', route('admin.students.index'), 'admin.students.*', 'cap'];
    }
@endphp
@foreach ($links as [$label, $href, $pattern, $icon])
    <x-nav-link :href="$href" :icon="$icon" :active="request()->routeIs($pattern)">{{ $label }}</x-nav-link>
@endforeach
