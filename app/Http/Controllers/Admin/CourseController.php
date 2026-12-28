<?php

namespace App\Http\Controllers\Admin;

use App\Enums\CourseStatus;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CourseRequest;
use App\Models\CertificateTemplate;
use App\Models\Course;
use App\Models\Department;
use App\Models\User;
use App\Support\Audit;
use App\Support\ImageReencoder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class CourseController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Course::class);
        $user = $request->user();

        $query = Course::visibleTo($user)->with('department')->withCount('lessons')->orderBy('title');
        $departments = collect();
        if ($user->isSuperAdmin()) {
            $departments = Department::orderBy('name')->get();
            if ($request->filled('department_id')) {
                $query->where('department_id', $request->integer('department_id'));
            }
        }

        return view('admin.courses.index', [
            'courses' => $query->get(),
            'departments' => $departments,
        ]);
    }

    public function create(Request $request): View
    {
        Gate::authorize('create', Course::class);

        $user = $request->user();

        return view('admin.courses.create', [
            'departments' => $user->isSuperAdmin() ? Department::where('active', true)->orderBy('name')->get() : collect(),
            // The super admin picks the department first, so chooses the template on the edit page.
            'templates' => $user->isSuperAdmin() ? null : $this->templateOptions($user->department_id, null),
        ]);
    }

    public function store(CourseRequest $request): RedirectResponse
    {
        $user = $request->user();
        $data = $request->safe()->except(['cover', 'department_id']);
        $data['department_id'] = $user->isSuperAdmin() ? $request->validated('department_id') : $user->department_id;
        $data['status'] = CourseStatus::Draft;
        if ($request->hasFile('cover')) {
            $data['cover_path'] = ImageReencoder::store($request->file('cover'), 'courses/covers');
        }
        $course = Course::create($data);
        Audit::log('course.created', $course, ['title' => $course->title]);

        return redirect()->route('admin.courses.edit', $course)->with('status', 'Course created. Add lessons, then publish.');
    }

    public function edit(Course $course): View
    {
        Gate::authorize('update', $course);
        $course->load(['department', 'faculty', 'lessons' => fn ($q) => $q->withCount('questions')])->loadCount('questions');

        return view('admin.courses.edit', [
            'course' => $course,
            'departmentFaculty' => User::where('role', Role::Faculty->value)
                ->where('department_id', $course->department_id)->orderBy('name')->get(),
            'templates' => Gate::allows('assignFaculty', $course) ? $this->templateOptions($course->department_id, $course->template_id) : null,
        ]);
    }

    public function update(CourseRequest $request, Course $course): RedirectResponse
    {
        $data = $request->safe()->except(['cover', 'department_id']);
        if ($request->hasFile('cover')) {
            $old = $course->cover_path;
            $data['cover_path'] = ImageReencoder::store($request->file('cover'), 'courses/covers');
            if ($old) {
                Storage::disk('public')->delete($old);
            }
        }
        $course->fill($data);
        $changed = array_keys($course->getDirty());
        $course->save();
        Audit::log('course.updated', $course, ['changed' => $changed]);

        return redirect()->route('admin.courses.edit', $course)->with('status', 'Course updated.');
    }

    public function faculty(Request $request, Course $course): RedirectResponse
    {
        Gate::authorize('assignFaculty', $course);
        $data = $request->validate([
            'faculty_ids' => ['nullable', 'array'],
            'faculty_ids.*' => ['integer', Rule::exists('users', 'id')
                ->where('role', Role::Faculty->value)->where('department_id', $course->department_id)],
        ]);
        $ids = array_values(array_unique($data['faculty_ids'] ?? []));
        $course->faculty()->sync($ids);
        Audit::log('course.faculty_assigned', $course, ['faculty_ids' => $ids]);

        return back()->with('status', 'Faculty updated.');
    }

    public function publish(Course $course): RedirectResponse
    {
        Gate::authorize('update', $course);
        $this->requireStatus($course, CourseStatus::Draft);

        $lessons = $course->lessons()->get();
        $errors = [];
        if ($lessons->isEmpty()) {
            $errors[] = 'Add at least one lesson before publishing';
        }
        foreach ($lessons as $lesson) {
            if ($lesson->hasVideo() && ! $lesson->video_duration_seconds) {
                $errors[] = 'Lesson "'.$lesson->title.'" has no video length';
            }
        }
        if ($errors) {
            return back()->withErrors($errors);
        }

        return $this->move($course, CourseStatus::Published, 'course.published', 'Course published.');
    }

    public function archive(Course $course): RedirectResponse
    {
        Gate::authorize('update', $course);
        $this->requireStatus($course, CourseStatus::Published);

        return $this->move($course, CourseStatus::Archived, 'course.archived', 'Course archived.');
    }

    public function unarchive(Course $course): RedirectResponse
    {
        Gate::authorize('update', $course);
        $this->requireStatus($course, CourseStatus::Archived);

        return $this->move($course, CourseStatus::Published, 'course.unarchived', 'Course is published again.');
    }

    /** Non-archived templates of the department, plus the course's current one even if it was archived since. */
    private function templateOptions(?int $departmentId, ?int $currentId): Collection
    {
        return CertificateTemplate::where('department_id', $departmentId)
            ->where(fn ($q) => $q->where('is_archived', false)->when($currentId, fn ($q, $id) => $q->orWhere('id', $id)))
            ->orderBy('name')->get();
    }

    private function requireStatus(Course $course, CourseStatus $required): void
    {
        if ($course->status !== $required) {
            abort(422, 'That status change is not allowed.');
        }
    }

    private function move(Course $course, CourseStatus $to, string $action, string $message): RedirectResponse
    {
        $course->update(['status' => $to]);
        Audit::log($action, $course);

        return back()->with('status', $message);
    }
}
