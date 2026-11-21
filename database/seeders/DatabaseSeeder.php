<?php

namespace Database\Seeders;

use App\Enums\CourseStatus;
use App\Enums\Role;
use App\Enums\UserStatus;
use App\Models\Course;
use App\Models\Department;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\User;
use App\Support\Settings;
use Illuminate\Database\Seeder;

/** Manual/test-only dataset: run with `php artisan migrate:fresh --seed`. */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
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
            $this->user("{$slug}.admin@college.test", "{$name} Admin", Role::DeptAdmin, $dept);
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
            'notes_text' => "## Routes of administration

- **Oral**: convenient, but subject to first-pass metabolism.
- **Intravenous**: 100% bioavailability, fastest onset.
- **Topical**: local effect, minimal systemic exposure.

Read the notes, then press **Mark as read**.",
        ]);
        $pharmacology->faculty()->syncWithoutDetaching([User::where('email', 'pharm.faculty@college.test')->value('id')]);

        $anatomy = Course::firstOrCreate(['department_id' => $anat->id, 'title' => 'Introduction to Anatomy'], [
            'description' => 'A first tour of the human body.',
            'status' => CourseStatus::Draft,
        ]);
        $this->lesson($anatomy, 1, 'Body systems overview', [
            'notes_text' => "## Body systems

The body is organised into systems such as the skeletal, muscular and nervous systems.",
        ]);

        Enrollment::firstOrCreate(
            ['user_id' => User::where('email', 'student01@college.test')->value('id'), 'course_id' => $pharmacology->id],
            ['enrolled_at' => now()],
        );
    }

    private function lesson(Course $course, int $position, string $title, array $attributes): Lesson
    {
        return Lesson::firstOrCreate(
            ['course_id' => $course->id, 'title' => $title],
            $attributes + ['position' => $position],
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
