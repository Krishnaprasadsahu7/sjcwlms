<?php

namespace App\Console\Commands;

use App\Enums\Role;
use App\Enums\UserStatus;
use App\Models\Course;
use App\Models\Department;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\QuizAttempt;
use App\Models\User;
use App\Notifications\WeeklySummary;
use App\Services\DashboardStats;
use App\Support\Settings;
use Illuminate\Console\Command;

/** Emails each department's active admins the last seven days, when the super admin has switched it on. */
class SendWeeklySummary extends Command
{
    protected $signature = 'lms:weekly-summary';

    protected $description = 'Email department admins a weekly summary (only when enabled in Settings)';

    public function handle(): int
    {
        if (! Settings::get('weekly_summary_enabled')) {
            $this->info('Weekly summary is switched off.');

            return self::SUCCESS;
        }

        $since = now()->subDays(7);
        $sent = 0;

        foreach (Department::where('active', true)->orderBy('id')->get() as $department) {
            $admins = User::query()->where('role', Role::DeptAdmin)
                ->where('department_id', $department->id)->where('status', UserStatus::Active)->get();
            if ($admins->isEmpty()) {
                continue;
            }

            $figures = $this->figures($department, $since);
            if ($figures['new_enrolments'] + $figures['completed'] + $figures['passed'] + $figures['flagged_videos'] === 0
                && $figures['pass_rate'] === null) {
                continue;
            }

            foreach ($admins as $admin) {
                $admin->notify(new WeeklySummary($department, $figures));
                $sent++;
            }
        }

        $this->info("Sent {$sent} weekly summaries.");

        return self::SUCCESS;
    }

    /** @return array{new_enrolments: int, completed: int, passed: int, pass_rate: int|null, flagged_videos: int} */
    private function figures(Department $department, $since): array
    {
        $courses = Course::query()->where('department_id', $department->id)->select('courses.id');
        $enrolments = fn () => Enrollment::query()->whereIn('course_id', $courses);

        return [
            'new_enrolments' => $enrolments()->where('created_at', '>=', $since)->count(),
            'completed' => $enrolments()->where('completed_lessons_at', '>=', $since)->count(),
            'passed' => $enrolments()->where('passed_at', '>=', $since)->count(),
            'pass_rate' => DashboardStats::passRate(QuizAttempt::query()
                ->whereIn('enrollment_id', $enrolments()->select('enrollments.id'))
                ->where('submitted_at', '>=', $since)),
            'flagged_videos' => Lesson::videoUnavailable()->whereIn('course_id', $courses)->count(),
        ];
    }
}
