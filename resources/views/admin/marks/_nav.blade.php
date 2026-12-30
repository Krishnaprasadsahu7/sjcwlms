{{-- Links between a course's learners, marks sheet and analytics. $current: learners, marks or analytics. --}}
<div class="flex flex-wrap gap-2">
    <a href="{{ route('admin.courses.edit', $course) }}" class="btn-secondary"><x-icon name="arrow-left" class="h-4 w-4" /> Course</a>
    <a href="{{ route('admin.courses.learners', $course) }}" class="{{ $current === 'learners' ? 'btn-primary' : 'btn-secondary' }}"><x-icon name="users" class="h-4 w-4" /> Learners</a>
    <a href="{{ route('admin.courses.marks', $course) }}" class="{{ $current === 'marks' ? 'btn-primary' : 'btn-secondary' }}"><x-icon name="award" class="h-4 w-4" /> Marks sheet</a>
    <a href="{{ route('admin.courses.analytics', $course) }}" class="{{ $current === 'analytics' ? 'btn-primary' : 'btn-secondary' }}"><x-icon name="chart" class="h-4 w-4" /> Analytics</a>
</div>
