<?php

namespace App\Http\Controllers\Admin;

use App\Enums\CourseStatus;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\Department;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\User;
use App\Support\Appearance\Appearance;
use App\Support\Appearance\AppearanceStore;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * Super admin preview of the saved draft on three real screens (student dashboard, login,
 * course page), rendered with the real layouts and components and the draft CSS inline.
 *
 * The draft never reaches /theme.css or any other page: it is shown only while this
 * controller renders (Appearance::preview() switches back afterwards). The student screens
 * use unsaved sample models, so no real student data is shown and nothing is written.
 */
class AppearancePreviewController extends Controller
{
    public const SCREENS = ['dashboard', 'login', 'course'];

    public function __construct(private readonly AppearanceStore $store) {}

    public function __invoke(Request $request, string $screen): Response
    {
        abort_unless($request->user()->isSuperAdmin(), 403);
        abort_unless(in_array($screen, self::SCREENS, true), 404);

        // Not a page the session should remember as "previous": validation redirects and
        // back links keep pointing at the editor rather than at an iframe.
        $request->headers->set('Purpose', 'prefetch');

        $html = Appearance::preview($this->store->draft(), fn () => match ($screen) {
            'login' => view('auth.login')->render(),
            default => $this->asSampleStudent($request, fn () => view(
                'admin.appearance.preview.'.$screen,
                $screen === 'dashboard' ? $this->dashboardData() : $this->courseData(),
            )->render()),
        });

        // Links and forms do nothing inside the preview frame.
        $html = Str::replaceLast('</body>', view('admin.appearance.preview.guard')->render().'</body>', $html);

        return response($html)
            ->header('Cache-Control', 'no-store, private')
            ->header('X-Robots-Tag', 'noindex, nofollow')
            ->header('X-Frame-Options', 'SAMEORIGIN');
    }

    /**
     * Renders with an unsaved sample student as the signed-in user (the app layout, menu and
     * profile banner read Auth::user()), then puts the super admin back. Nothing touches the
     * session: setUser() only changes the in-memory user for this request.
     *
     * @param  \Closure(): string  $render
     */
    private function asSampleStudent(Request $request, \Closure $render): string
    {
        $admin = $request->user();
        $guard = Auth::guard('web');
        // setUser() fires the Authenticated event with this unsaved user (id null); listeners must cope.
        $guard->setUser($this->sampleStudent());
        try {
            return $render();
        } finally {
            $guard->setUser($admin);
        }
    }

    private function sampleStudent(): User
    {
        $student = (new User)->forceFill([
            'name' => 'Asha Sample',
            'email' => 'asha.sample@example.com',
            'role' => Role::Student,
            'roll_number' => 'SAMPLE-001',
        ]);

        return $student->setRelation('department', $this->sampleDepartment());
    }

    private function sampleDepartment(): Department
    {
        return (new Department)->forceFill(['name' => 'Computer Science']);
    }

    /** Two sample courses, one half done and one just started. */
    private function dashboardData(): array
    {
        $courses = collect([
            ['Introduction to Data Science', 8, 4],
            ['Communication Skills for Professionals', 6, 1],
        ])->map(function (array $row, int $i) {
            [$title, $lessons, $done] = $row;
            $course = $this->sampleCourse($i, $title)->forceFill(['lessons_count' => $lessons]);
            $enrollment = (new Enrollment)->forceFill(['completed_count' => $done, 'enrolled_at' => now()]);

            return ['course' => $course, 'enrollment' => $enrollment];
        });

        return ['courses' => $courses, 'stats' => ['in_progress' => 2, 'completed' => 1, 'passed' => 1, 'certificates' => 1]];
    }

    /** A sample course with three lessons: one done, one part-watched, one not started. */
    private function courseData(): array
    {
        $course = $this->sampleCourse(0, 'Introduction to Data Science')->forceFill([
            'description' => "Learn how to collect, clean and explore data.\nEach lesson ends with a short exercise.",
        ]);
        /** @var Collection<int, Lesson> $lessons */
        $lessons = collect(['What is data science?', 'Collecting and cleaning data', 'Exploring data with charts'])
            ->map(fn (string $title, int $i) => (new Lesson)->forceFill(['id' => $i + 1, 'position' => $i + 1, 'title' => $title]));
        $progress = collect([
            1 => (new LessonProgress)->forceFill(['percent_watched' => 100, 'completed_at' => now()]),
            2 => (new LessonProgress)->forceFill(['percent_watched' => 40]),
        ]);

        return ['course' => $course, 'lessons' => $lessons, 'progress' => $progress];
    }

    private function sampleCourse(int $i, string $title): Course
    {
        $course = (new Course)->forceFill([
            // Links use the slug; this one matches no real course (and links are inert in the preview).
            'slug' => 'appearance-preview-sample-'.($i + 1),
            'title' => $title,
            'status' => CourseStatus::Published,
            'cover_path' => null,
        ]);

        return $course->setRelation('department', $this->sampleDepartment());
    }
}
