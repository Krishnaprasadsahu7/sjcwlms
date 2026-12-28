<?php

namespace Database\Seeders;

use App\Enums\CourseStatus;
use App\Enums\Role;
use App\Enums\UserStatus;
use App\Models\CertificateTemplate;
use App\Models\Course;
use App\Models\Department;
use App\Models\Enrollment;
use App\Models\GradeBand;
use App\Models\Lesson;
use App\Models\Question;
use App\Models\User;
use App\Support\Certificates\DefaultLayout;
use App\Support\Settings;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Manual/test-only sample data (a super admin and staff with the password "password", two departments,
 * ten students, courses): run with `php artisan migrate:fresh --seed`. It refuses to run in production,
 * with no override; a live install gets its first super admin from `php artisan lms:create-admin`.
 * Any new seeder must call DatabaseSeeder::refuses(app()->environment()) first and stop when it is true.
 */
class DatabaseSeeder extends Seeder
{
    public const REFUSAL = 'Sample data is for development only. Refusing to seed a production database.';

    /** True when sample data must not be written in this environment (only production). */
    public static function refuses(string $environment): bool
    {
        return $environment === 'production';
    }

    public function run(): void
    {
        if (self::refuses(app()->environment())) {
            $this->command?->error(self::REFUSAL);

            throw new RuntimeException(self::REFUSAL);
        }

        Settings::set('college_name', 'College LMS');
        Settings::set('signup_enabled', true);
        Settings::set('allowed_email_domains', ['college.test']);

        $this->user('admin@college.test', 'Super Admin', Role::SuperAdmin, null);

        $departments = [
            'PHAR' => ['Pharmacology', 'pharm'],
            'ANAT' => ['Anatomy', 'anat'],
        ];
        $first = null;
        foreach ($departments as $code => [$name, $slug]) {
            $dept = Department::firstOrCreate(['code' => $code], ['name' => $name, 'active' => true]);
            $first ??= $dept;
            $admin = $this->user("{$slug}.admin@college.test", "{$name} Admin", Role::DeptAdmin, $dept);
            $this->certificates($dept, $admin);
            $this->user("{$slug}.faculty@college.test", "{$name} Faculty", Role::Faculty, $dept);
        }

        for ($i = 1; $i <= 10; $i++) {
            $n = str_pad((string) $i, 2, '0', STR_PAD_LEFT);
            User::firstOrCreate(['email' => "student{$n}@college.test"], [
                'name' => "Student {$n}",
                'password' => 'password',
                'email_verified_at' => now(),
                'role' => Role::Student,
                'status' => UserStatus::Active,
                'department_id' => $first->id,
                'roll_number' => "R{$n}",
            ]);
        }

        $this->courses();
    }

    /**
     * A "Classic" certificate template (default layout) set as the department default, plus A/B/C grade bands
     * for Pharmacology. Template versions are immutable, so a template that already has a version is left alone.
     */
    private function certificates(Department $dept, User $admin): void
    {
        $template = CertificateTemplate::firstOrCreate(['department_id' => $dept->id, 'name' => 'Classic'], ['is_archived' => false]);
        if (! $template->versions()->exists()) {
            $template->versions()->create([
                'version' => 1,
                'page_size' => DefaultLayout::PAGE_SIZE,
                'orientation' => DefaultLayout::ORIENTATION,
                'elements' => DefaultLayout::elements(),
                'created_by' => $admin->id,
            ]);
        }
        if ($dept->default_template_id === null) {
            $dept->update(['default_template_id' => $template->id]);
        }

        if ($dept->code === 'PHAR') {
            foreach ([90 => 'A', 75 => 'B', 50 => 'C'] as $min => $label) {
                GradeBand::firstOrCreate(['department_id' => $dept->id, 'min_percent' => $min], ['label' => $label]);
            }
        }
    }

    /**
     * Sample courses. No network calls are made: the video titles, thumbnails and lengths below
     * are filled in by hand (lengths are approximate). Re-saving a lesson in the course editor
     * refreshes its title, thumbnail and length from YouTube.
     */
    private function courses(): void
    {
        $phar = Department::where('code', 'PHAR')->firstOrFail();
        $anat = Department::where('code', 'ANAT')->firstOrFail();

        $pharmacology = Course::firstOrCreate(['department_id' => $phar->id, 'title' => 'Foundations of Pharmacology'], [
            'description' => 'How drugs work in the body: sources, routes, absorption and effects.',
            'status' => CourseStatus::Published,
        ]);
        $this->lesson($pharmacology, 1, 'How drugs and vaccines work', [
            'youtube_video_id' => 'rb7TVW77ZCs',
            'video_title' => 'How do vaccines work?',
            'video_thumbnail' => 'https://i.ytimg.com/vi/rb7TVW77ZCs/hqdefault.jpg',
            'video_duration_seconds' => 270,
        ]);
        $this->lesson($pharmacology, 2, 'Essentials of anatomy and physiology', [
            'youtube_video_id' => 'uBGl2BujkPQ',
            'video_title' => 'Essentials of Anatomy & Physiology, Part 1',
            'video_thumbnail' => 'https://i.ytimg.com/vi/uBGl2BujkPQ/hqdefault.jpg',
            'video_duration_seconds' => 672,
        ]);
        $this->lesson($pharmacology, 3, 'Routes of administration (notes)', [
            'notes_text' => '## Routes of administration

- **Oral**: convenient, but subject to first-pass metabolism.
- **Intravenous**: 100% bioavailability, fastest onset.
- **Topical**: local effect, minimal systemic exposure.

Read the notes, then press **Mark as read**.',
        ]);
        $pharmacology->faculty()->syncWithoutDetaching([User::where('email', 'pharm.faculty@college.test')->value('id')]);

        $anatomy = Course::firstOrCreate(['department_id' => $anat->id, 'title' => 'Introduction to Anatomy'], [
            'description' => 'A first tour of the human body.',
            'status' => CourseStatus::Draft,
        ]);
        $this->lesson($anatomy, 1, 'Body systems overview', [
            'notes_text' => '## Body systems

The body is organised into systems such as the skeletal, muscular and nervous systems.',
        ]);

        $pharmacology->update(['pass_percent' => 50, 'show_answers' => 'after_attempt']);
        $this->quiz($pharmacology);

        Enrollment::firstOrCreate(
            ['user_id' => User::where('email', 'student01@college.test')->value('id'), 'course_id' => $pharmacology->id],
            ['enrolled_at' => now()],
        );
    }

    /** Four sample questions for the pharmacology quiz, keyed by (course, text) so re-seeding adds nothing. */
    private function quiz(Course $course): void
    {
        $ensure = function (int $position, string $type, string $text, array $attributes, array $options = [], array $blanks = []) use ($course) {
            $question = Question::firstOrCreate(
                ['course_id' => $course->id, 'text' => $text],
                ['type' => $type, 'marks' => 1, 'position' => $position] + $attributes,
            );
            if ($question->wasRecentlyCreated) {
                foreach ($options as $i => [$label, $correct]) {
                    $question->options()->create(['text' => $label, 'is_correct' => $correct, 'position' => $i + 1]);
                }
                foreach ($blanks as $answer) {
                    $question->blankAnswers()->create(['blank_index' => 0, 'answer_text' => $answer]);
                }
            }
        };

        $ensure(1, 'mcq', 'Which route of administration has 100% bioavailability?', [
            'allow_multiple' => false,
            'explanation' => 'Intravenous drugs go straight into the bloodstream.',
        ], [['Oral', false], ['Intravenous', true], ['Topical', false], ['Sublingual', false]]);
        $ensure(2, 'mcq', 'Which of these are routes of administration? Select all that apply.', [
            'allow_multiple' => true,
        ], [['Oral', true], ['Intravenous', true], ['Topical', true], ['Telepathic', false]]);
        $ensure(3, 'true_false', 'Oral drugs may be subject to first-pass metabolism.', [], [['True', true], ['False', false]]);
        $ensure(4, 'fill_blank', 'The study of how drugs act on the body is called ___.', [], [], ['pharmacodynamics', 'pharmacodynamic']);
    }

    private function lesson(Course $course, int $position, string $title, array $attributes): Lesson
    {
        return Lesson::firstOrCreate(
            ['course_id' => $course->id, 'title' => $title],
            $attributes + ['position' => $position, 'is_preview' => $position === 1],
        );
    }

    private function user(string $email, string $name, Role $role, ?Department $dept): User
    {
        return User::firstOrCreate(['email' => $email], [
            'name' => $name,
            'password' => 'password',
            'email_verified_at' => now(),
            'role' => $role,
            'status' => UserStatus::Active,
            'department_id' => $dept?->id,
        ]);
    }
}
