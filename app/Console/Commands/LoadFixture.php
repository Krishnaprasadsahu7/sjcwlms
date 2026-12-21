<?php

namespace App\Console\Commands;

use App\Enums\CourseStatus;
use App\Enums\QuestionType;
use App\Enums\Role;
use App\Enums\UserStatus;
use App\Models\AuditLog;
use App\Models\Certificate;
use App\Models\CertificateTemplate;
use App\Models\CertificateTemplateVersion;
use App\Models\Course;
use App\Models\Department;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\Question;
use App\Models\User;
use App\Support\Certificates\DefaultLayout;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * Test data for tools/loadtest/run.php: one course (a video lesson and a quiz), many students.
 * Only ever for a scratch database whose name ends in _load, never in production.
 */
class LoadFixture extends Command
{
    public const DEPARTMENT_CODE = 'LOADTEST';

    public const COURSE_SLUG = 'loadtest-course';

    public const PASSWORD = 'LoadTest-Pass-1';

    public const EMAIL_PATTERN = 'load-student-%s@example.test';

    private const ADMIN_EMAIL = 'load-admin@example.test';

    private const VIDEO_ID = 'LoadTest001';

    /** Long enough that a run of several minutes of heartbeats never completes the lesson. */
    private const VIDEO_SECONDS = 36000;

    protected $signature = 'lms:load-fixture {action : create|remove} {--students=200 : Number of students to create}';

    protected $description = 'Create or remove the load-test fixture (scratch *_load database only)';

    public static function jsonPath(): string
    {
        return storage_path('app/loadtest.json');
    }

    public function handle(): int
    {
        $action = (string) $this->argument('action');
        if (! in_array($action, ['create', 'remove'], true)) {
            $this->error('The action must be create or remove.');

            return self::FAILURE;
        }

        if ($refusal = $this->refusal()) {
            $this->error($refusal);

            return self::FAILURE;
        }

        return $action === 'create' ? $this->create((int) $this->option('students')) : $this->remove();
    }

    private function refusal(): ?string
    {
        if (app()->isProduction()) {
            return 'Refusing to run in production.';
        }

        $database = (string) DB::connection()->getDatabaseName();
        $allowed = str_ends_with($database, '_load')
            || (config('lms.load_fixture_allow') === true && (str_ends_with($database, '_test') || str_contains($database, '_test_')));
        if (! $allowed) {
            return "Refusing to run: the database '{$database}' does not end in _load.";
        }

        return null;
    }

    private function create(int $students): int
    {
        // Passing submits queue a certificate email to every fixture student: never with a real mailer.
        if (! in_array(config('mail.default'), ['log', 'array'], true)) {
            $this->error('Refusing to create the fixture: set MAIL_MAILER=log (a real mailer would email every fixture student).');

            return self::FAILURE;
        }
        if ($students < 1 || $students > 5000) {
            $this->error('--students must be between 1 and 5000.');

            return self::FAILURE;
        }
        if (Department::where('code', self::DEPARTMENT_CODE)->exists()) {
            $this->error('The fixture already exists; run remove first.');

            return self::FAILURE;
        }

        $hash = Hash::make(self::PASSWORD);
        $now = now();
        $data = [];

        DB::transaction(function () use ($students, $hash, $now, &$data) {
            $department = Department::create(['name' => 'Load test', 'code' => self::DEPARTMENT_CODE, 'active' => true]);

            $admin = new User(['name' => 'Load admin', 'email' => self::ADMIN_EMAIL, 'password' => $hash,
                'role' => Role::DeptAdmin, 'department_id' => $department->id, 'status' => UserStatus::Active]);
            $admin->forceFill(['email_verified_at' => $now])->save();

            $template = CertificateTemplate::create(['department_id' => $department->id, 'name' => 'Load test certificate', 'is_archived' => false]);
            CertificateTemplateVersion::create([
                'template_id' => $template->id, 'version' => 1, 'page_size' => DefaultLayout::PAGE_SIZE,
                'orientation' => DefaultLayout::ORIENTATION, 'elements' => DefaultLayout::elements(), 'created_by' => $admin->id,
            ]);
            $department->update(['default_template_id' => $template->id]);

            $course = Course::create([
                'department_id' => $department->id, 'title' => 'Load test course', 'slug' => self::COURSE_SLUG,
                'description' => 'Fixture for the load runner.', 'status' => CourseStatus::Published,
                'pass_percent' => 60, 'shuffle' => false,
            ]);

            // A made-up video id with the length set directly: nothing ever calls YouTube.
            $lesson = Lesson::create([
                'course_id' => $course->id, 'position' => 1, 'title' => 'Load test video', 'youtube_video_id' => self::VIDEO_ID,
                'video_duration_seconds' => self::VIDEO_SECONDS, 'video_status' => 'ok',
            ]);

            $answers = [];
            for ($i = 1; $i <= 5; $i++) {
                $question = Question::create(['course_id' => $course->id, 'type' => QuestionType::Mcq, 'text' => "Load question {$i}?",
                    'allow_multiple' => false, 'marks' => 1, 'position' => $i]);
                $right = $question->options()->create(['text' => 'Right', 'is_correct' => true, 'position' => 1]);
                $question->options()->create(['text' => 'Wrong', 'is_correct' => false, 'position' => 2]);
                $answers[$question->id] = [$right->id];
            }

            $emails = [];
            foreach (range(1, $students) as $n) {
                $email = sprintf(self::EMAIL_PATTERN, $n);
                $user = new User(['name' => "Load Student {$n}", 'email' => $email, 'password' => $hash,
                    'role' => Role::Student, 'department_id' => $department->id, 'status' => UserStatus::Active]);
                $user->forceFill(['email_verified_at' => $now])->save();

                // Lessons done, so the quiz opens; the lesson row stays open (not completed) for heartbeats.
                $enrollment = Enrollment::create(['user_id' => $user->id, 'course_id' => $course->id,
                    'enrolled_at' => $now, 'completed_lessons_at' => $now]);
                LessonProgress::create(['enrollment_id' => $enrollment->id, 'lesson_id' => $lesson->id,
                    'watched_intervals' => [], 'last_heartbeat_at' => $now->copy()->subMinutes(5)]);
                $emails[] = $email;
            }

            $data = [
                'password' => self::PASSWORD,
                'emails' => $emails,
                'lesson_id' => $lesson->id,
                'course_slug' => $course->slug,
                'video_seconds' => self::VIDEO_SECONDS,
                'answers' => $answers,
            ];
        });

        file_put_contents(self::jsonPath(), json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        $this->info("Created {$students} students; wrote ".self::jsonPath());

        return self::SUCCESS;
    }

    private function remove(): int
    {
        $department = Department::where('code', self::DEPARTMENT_CODE)->first();
        $path = self::jsonPath();

        if ($department !== null) {
            $courseIds = Course::where('department_id', $department->id)->pluck('id');
            $userIds = User::where('department_id', $department->id)->pluck('id');
            $certificates = Certificate::whereIn('course_id', $courseIds)->get(['id', 'pdf_path']);

            DB::transaction(function () use ($department, $courseIds, $userIds, $certificates) {
                // Rows that point at the certificates, then the certificates themselves (newest first: replaced_by_id).
                Certificate::whereIn('id', $certificates->pluck('id'))->update(['replaced_by_id' => null]);
                Certificate::whereIn('id', $certificates->pluck('id'))->delete();

                AuditLog::where(fn ($q) => $q
                    ->whereIn('user_id', $userIds)
                    ->orWhere(fn ($q) => $q->where('subject_type', Certificate::class)->whereIn('subject_id', $certificates->pluck('id')))
                )->delete();

                // Attempts, answers, progress go with the enrolments (cascade).
                Enrollment::whereIn('course_id', $courseIds)->delete();
                Question::withTrashed()->whereIn('course_id', $courseIds)->forceDelete();
                Lesson::whereIn('course_id', $courseIds)->delete();
                Course::whereIn('id', $courseIds)->delete();

                DB::table('certificate_sequences')->where('department_id', $department->id)->delete();
                $department->update(['default_template_id' => null]);
                $templateIds = CertificateTemplate::where('department_id', $department->id)->pluck('id');
                CertificateTemplateVersion::whereIn('template_id', $templateIds)->delete();
                CertificateTemplate::whereIn('id', $templateIds)->delete();

                // Sessions and queued certificate mails of the fixture students.
                if (Schema::hasTable('sessions')) {
                    DB::table('sessions')->whereIn('user_id', $userIds)->delete();
                }
                if (Schema::hasTable('notifications')) {
                    DB::table('notifications')->where('notifiable_type', User::class)->whereIn('notifiable_id', $userIds)->delete();
                }
                if (Schema::hasTable('jobs') && $certificates->isNotEmpty()) {
                    DB::table('jobs')->where('payload', 'like', '%CertificateIssued%')->delete();
                }

                User::whereIn('id', $userIds)->delete();
                $department->delete();
            });

            // Files only once the rows are gone for good.
            foreach ($certificates as $certificate) {
                if ($certificate->pdf_path !== null) {
                    Storage::disk('local')->delete($certificate->pdf_path);
                }
            }
        }

        if (is_file($path)) {
            unlink($path);
        }

        $this->info('Fixture removed.');

        return self::SUCCESS;
    }
}
