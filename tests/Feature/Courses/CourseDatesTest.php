<?php

use App\Models\Course;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;

it('treats a course without dates as always running', function () {
    $course = Course::factory()->published()->create();

    expect($course->hasStarted())->toBeTrue()
        ->and($course->hasEnded())->toBeFalse()
        ->and($course->isRunning())->toBeTrue()
        ->and($course->startsAt())->toBeNull()
        ->and($course->endsAt())->toBeNull();
});

it('has started from midnight IST on the start date', function () {
    $course = Course::factory()->dated('2026-03-01', '2026-03-31')->create()->fresh();

    $this->travelTo(Carbon::parse('2026-02-28 18:29:59', 'UTC'));
    expect($course->hasStarted())->toBeFalse()->and($course->isRunning())->toBeFalse();

    $this->travelTo(Carbon::parse('2026-02-28 18:30:00', 'UTC'));
    expect($course->hasStarted())->toBeTrue()->and($course->isRunning())->toBeTrue()
        ->and($course->startsAt()->toDateTimeString())->toBe('2026-02-28 18:30:00');
});

it('ends after the whole end date in IST', function () {
    $course = Course::factory()->dated('2026-03-01', '2026-03-31')->create()->fresh();

    $this->travelTo(Carbon::parse('2026-03-31 18:29:59', 'UTC'));
    expect($course->hasEnded())->toBeFalse()->and($course->isRunning())->toBeTrue();

    $this->travelTo(Carbon::parse('2026-03-31 18:30:00', 'UTC'));
    expect($course->hasEnded())->toBeTrue()->and($course->isRunning())->toBeFalse()
        ->and($course->endsAt()->toDateTimeString())->toBe('2026-03-31 18:29:59');
});

it('judges a given moment in the schedule zone, whatever its own zone', function () {
    $course = Course::factory()->dated('2026-03-01', '2026-03-31')->make();

    expect($course->hasStarted(Carbon::parse('2026-03-01 00:00:00', 'Asia/Kolkata')))->toBeTrue()
        ->and($course->hasEnded(Carbon::parse('2026-03-31 23:59:59', 'Asia/Kolkata')))->toBeFalse()
        ->and($course->hasEnded(Carbon::parse('2026-04-01 00:00:00', 'Asia/Kolkata')))->toBeTrue();
});

it('closes enrolment after the end date but not before the start', function () {
    $course = Course::factory()->published()->dated('2026-03-01', '2026-03-31')->create();

    $this->travelTo(Carbon::parse('2026-02-01 10:00', 'UTC'));
    expect($course->isOpenForEnrolment())->toBeTrue();

    $this->travelTo(Carbon::parse('2026-04-02 10:00', 'UTC'));
    expect($course->isOpenForEnrolment())->toBeFalse();
});

it('adds the columns again safely', function () {
    $migration = require database_path('migrations/2026_12_29_000400_add_course_dates.php');
    $migration->up();

    expect(Schema::hasColumns('courses', ['starts_on', 'ends_on']))->toBeTrue();
});
