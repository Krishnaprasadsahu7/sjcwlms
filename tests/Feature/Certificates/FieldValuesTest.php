<?php

use App\Models\Course;
use App\Models\Department;
use App\Models\Enrollment;
use App\Models\GradeBand;
use App\Models\Lesson;
use App\Models\QuizAttempt;
use App\Models\User;
use App\Support\Certificates\FieldValues;
use App\Support\Certificates\TemplateElements;
use Illuminate\Support\Carbon;

// A Feature test (not Unit) because forEnrollment() reads the database.

it('formats score, dates, grade and duration from the passing attempt', function () {
    $d = Department::factory()->create(['code' => 'PHAR', 'name' => 'Pharmacology']);
    GradeBand::create(['department_id' => $d->id, 'min_percent' => 90, 'label' => 'A']);
    $course = Course::factory()->for($d)->create(['title' => 'Drug Basics']);
    Lesson::factory()->for($course)->video(3600)->create();
    Lesson::factory()->for($course)->video(900)->create();
    $user = User::factory()->create(['name' => 'Asha Verma', 'roll_number' => 'R-7']);
    $e = Enrollment::factory()->for($user)->for($course)->create();
    $a = QuizAttempt::factory()->for($e)->create(['marks_obtained' => 18, 'marks_total' => 20, 'percent' => 90, 'passed' => true, 'submitted_at' => '2026-11-20 10:00:00']);

    $v = FieldValues::forEnrollment($e, $a, Carbon::parse('2026-11-21'), 'PHAR-2026-000001');

    expect($v)->toMatchArray(['student_name' => 'Asha Verma', 'roll_number' => 'R-7', 'course_title' => 'Drug Basics', 'course_department' => 'Pharmacology',
        'score_marks' => '18 out of 20', 'score_percent' => '90%', 'grade' => 'A', 'completion_date' => '20 November 2026', 'issue_date' => '21 November 2026',
        'certificate_number' => 'PHAR-2026-000001', 'course_duration' => '1 h 15 min']);
    expect(array_keys($v))->toEqualCanonicalizing(TemplateElements::FIELDS);
    expect(FieldValues::fill('{student_name} scored {score_percent} {unknown}', $v))->toBe('Asha Verma scored 90% {unknown}');
});

it('formats durations under an hour as minutes and gives every field a sample value', function () {
    $course = Course::factory()->create();
    Lesson::factory()->for($course)->video(45 * 60 + 20)->create();
    $e = Enrollment::factory()->for($course)->create();
    $a = QuizAttempt::factory()->for($e)->create(['marks_obtained' => 5, 'marks_total' => 10, 'percent' => 50, 'passed' => true, 'submitted_at' => now()]);
    $v = FieldValues::forEnrollment($e, $a, now(), 'X-2026-000002');

    expect($v['course_duration'])->toBe('45 min')->and($v['grade'])->toBe('');

    $s = FieldValues::sample();
    expect(array_keys($s))->toEqualCanonicalizing(TemplateElements::FIELDS)
        ->and($s)->toMatchArray(['student_name' => 'Asha Verma (आशा वर्मा)', 'course_title' => 'Sample Certificate Course', 'score_marks' => '18 out of 20',
            'score_percent' => '90%', 'grade' => 'A', 'certificate_number' => 'DEPT-2026-000000', 'course_duration' => '1 h 30 min',
            'issue_date' => now()->setTimezone(config('certificates.timezone'))->format('j F Y')]);
});

it('formats certificate dates in the certificate timezone', function () {
    config(['certificates.timezone' => 'Asia/Kolkata']);
    $e = Enrollment::factory()->create();
    $a = QuizAttempt::factory()->for($e)->create(['marks_obtained' => 5, 'marks_total' => 10, 'percent' => 50, 'passed' => true, 'submitted_at' => '2026-11-20 20:00:00']);

    $v = FieldValues::forEnrollment($e, $a, Carbon::parse('2026-11-21 19:00:00', 'UTC'), 'X-2026-000003');

    expect($v['completion_date'])->toBe('21 November 2026')
        ->and($v['issue_date'])->toBe('22 November 2026');

    Carbon::setTestNow(Carbon::parse('2026-11-21 20:00:00', 'UTC'));
    expect(FieldValues::sample()['issue_date'])->toBe('22 November 2026');
    Carbon::setTestNow();
});
