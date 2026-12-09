<?php

use App\Models\AuditLog;
use App\Models\Course;
use App\Models\Department;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\QuizAttempt;
use App\Models\User;
use App\Notifications\WeeklySummary;
use App\Support\Settings;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Notification;

function summaryEnrol(Course $course, array $attrs = []): Enrollment
{
    return Enrollment::factory()->create(['course_id' => $course->id, 'user_id' => User::factory()->student()->create()->id] + $attrs);
}

it('sends nothing while the summary is switched off', function () {
    Notification::fake();
    $d = Department::factory()->create();
    User::factory()->deptAdmin($d)->create();
    summaryEnrol(Course::factory()->published()->for($d)->create());

    $this->artisan('lms:weekly-summary')->assertSuccessful();

    Notification::assertNothingSent();
});

it('emails each department admin their department’s last seven days', function () {
    Notification::fake();
    Settings::set('weekly_summary_enabled', true);
    $this->travelTo(now()->next('Monday')->setTime(8, 0));
    $phar = Department::factory()->create(['code' => 'PHAR']);
    $anat = Department::factory()->create(['code' => 'ANAT']);
    $pc = Course::factory()->published()->for($phar)->create();
    $ac = Course::factory()->published()->for($anat)->create();
    $pharAdmin = User::factory()->deptAdmin($phar)->create();
    $anatAdmin = User::factory()->deptAdmin($anat)->create();

    $e1 = summaryEnrol($pc, ['completed_lessons_at' => now()->subDay(), 'passed_at' => now()->subDay()]);
    $e2 = summaryEnrol($pc, ['completed_lessons_at' => now()->subDays(2)]);
    summaryEnrol($pc);
    summaryEnrol($pc, ['created_at' => now()->subDays(10), 'enrolled_at' => now()->subDays(10)]);
    QuizAttempt::factory()->for($e1)->create(['submitted_at' => now()->subDay(), 'passed' => true]);
    QuizAttempt::factory()->for($e2)->create(['submitted_at' => now()->subDay(), 'passed' => false]);
    Lesson::factory()->for($pc)->create(['video_status' => 'unavailable']);
    summaryEnrol($ac);
    summaryEnrol($ac);

    $this->artisan('lms:weekly-summary')->assertSuccessful();

    Notification::assertSentTo($pharAdmin, WeeklySummary::class, function (WeeklySummary $n) use ($phar) {
        return $n->department->is($phar)
            && $n->figures['new_enrolments'] === 3 && $n->figures['completed'] === 2
            && $n->figures['passed'] === 1 && $n->figures['pass_rate'] === 50
            && $n->figures['flagged_videos'] === 1;
    });
    Notification::assertSentTo($anatAdmin, WeeklySummary::class, fn (WeeklySummary $n) => $n->figures['new_enrolments'] === 2
        && $n->figures['pass_rate'] === null && $n->figures['flagged_videos'] === 0);
    Notification::assertSentTimes(WeeklySummary::class, 2);

    $mail = (new WeeklySummary($phar, ['new_enrolments' => 3, 'completed' => 2, 'passed' => 1, 'pass_rate' => 50, 'flagged_videos' => 1]))->toMail($pharAdmin);
    expect($mail->subject)->toBe('Weekly summary for '.$phar->name)
        ->and($mail->actionText)->toBe('Open dashboard')
        ->and($mail->actionUrl)->toBe(route('admin.dashboard'))
        ->and(implode("\n", $mail->introLines))->toContain('Quiz pass rate: 50% of submitted attempts')
        ->and(new WeeklySummary($phar, []))->toBeInstanceOf(ShouldQueue::class);
});

it('skips a department with no activity and no flagged videos', function () {
    Notification::fake();
    Settings::set('weekly_summary_enabled', true);
    $d = Department::factory()->create();
    User::factory()->deptAdmin($d)->create();
    Course::factory()->published()->for($d)->create();

    $this->artisan('lms:weekly-summary')->assertSuccessful();

    Notification::assertNothingSent();
});

it('lets only the super admin switch it on', function () {
    $payload = ['college_name' => 'City College', 'weekly_summary_enabled' => '1'];

    $this->actingAs(User::factory()->superAdmin()->create())
        ->put(route('admin.settings.update'), $payload)->assertRedirect();
    expect(Settings::get('weekly_summary_enabled'))->toBeTrue()
        ->and(AuditLog::where('action', 'settings.updated')->exists())->toBeTrue();

    Settings::set('weekly_summary_enabled', false);
    $this->actingAs(User::factory()->deptAdmin(Department::factory()->create())->create())
        ->put(route('admin.settings.update'), $payload)->assertForbidden();
    expect(Settings::get('weekly_summary_enabled'))->toBeFalse();
});
