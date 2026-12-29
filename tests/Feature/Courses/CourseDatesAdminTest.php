<?php

use App\Models\AuditLog;
use App\Models\Course;
use App\Models\Department;
use App\Models\User;
use Illuminate\Support\Carbon;

beforeEach(function () {
    $this->dept = Department::factory()->create();
    $this->admin = User::factory()->deptAdmin($this->dept)->create();
});

it('requires both dates when creating a course', function () {
    $this->actingAs($this->admin)->post(route('admin.courses.store'), ['title' => 'No dates'])
        ->assertSessionHasErrors([
            'starts_on' => 'Choose the date the course starts.',
            'ends_on' => 'Choose the date the course ends.',
        ]);

    expect(Course::count())->toBe(0);
});

it('refuses an end date before the start date', function () {
    $this->actingAs($this->admin)->post(route('admin.courses.store'), [
        'title' => 'Backwards', 'starts_on' => '2026-03-02', 'ends_on' => '2026-03-01',
    ])->assertSessionHasErrors(['ends_on' => "The end date can't be before the start date."])
        ->assertSessionDoesntHaveErrors('starts_on');

    expect(Course::count())->toBe(0);
});

it('stores both dates, past ones and a single day included', function (string $start, string $end) {
    $this->actingAs($this->admin)->post(route('admin.courses.store'), ['title' => 'Dated', 'starts_on' => $start, 'ends_on' => $end])
        ->assertSessionHasNoErrors()->assertRedirect();

    $course = Course::sole();
    expect($course->starts_on->toDateString())->toBe($start)
        ->and($course->ends_on->toDateString())->toBe($end);
})->with([
    'a start in the past' => ['2020-01-01', '2030-12-31'],
    'one day only' => ['2030-05-05', '2030-05-05'],
]);

it('requires both dates when updating a course that has none', function () {
    $course = Course::factory()->for($this->dept)->create();

    $this->actingAs($this->admin)->put(route('admin.courses.update', $course), ['title' => 'Renamed'])
        ->assertSessionHasErrors(['starts_on', 'ends_on']);

    expect($course->fresh()->title)->not->toBe('Renamed');
});

it('lets faculty who can edit the course set its dates, and audits the change', function () {
    $course = Course::factory()->for($this->dept)->create();
    $faculty = User::factory()->faculty($this->dept)->create();
    $course->faculty()->attach($faculty);

    $this->actingAs($faculty)->put(route('admin.courses.update', $course), [
        'title' => $course->title, 'description' => $course->description, 'starts_on' => '2026-03-01', 'ends_on' => '2026-03-31',
    ])->assertSessionHasNoErrors()->assertRedirect();

    expect($course->fresh()->starts_on->toDateString())->toBe('2026-03-01')
        ->and($course->fresh()->ends_on->toDateString())->toBe('2026-03-31')
        ->and(AuditLog::where('action', 'course.updated')->sole()->details['changed'])->toEqualCanonicalizing(['starts_on', 'ends_on']);
});

it('shows each course state and its dates in the admin list', function () {
    $this->travelTo(Carbon::parse('2026-03-15 06:00:00', 'UTC'));
    foreach ([['Later', '2026-04-01', '2026-04-30'], ['Now', '2026-03-01', '2026-03-31'], ['Past', '2026-01-01', '2026-01-31']] as [$title, $start, $end]) {
        Course::factory()->for($this->dept)->dated($start, $end)->create(['title' => $title]);
    }
    Course::factory()->for($this->dept)->create(['title' => 'Undated']);

    // Rows are ordered by title.
    $this->actingAs($this->admin)->get(route('admin.courses.index'))->assertOk()->assertSeeTextInOrder([
        'Later', 'Not started', '01 Apr 2026', '30 Apr 2026',
        'Now', 'Running', '01 Mar 2026', '31 Mar 2026',
        'Past', 'Ended', '01 Jan 2026', '31 Jan 2026',
        'Undated', 'No dates',
    ]);
});

it('shows the state, dates and filled date fields on the edit page', function () {
    $this->travelTo(Carbon::parse('2026-03-15 06:00:00', 'UTC'));
    $course = Course::factory()->for($this->dept)->dated('2026-03-01', '2026-03-31')->create();

    $this->actingAs($this->admin)->get(route('admin.courses.edit', $course))->assertOk()
        ->assertSeeText(['Running', '01 Mar 2026', '31 Mar 2026', 'Start date', 'End date'])
        ->assertSee('name="starts_on" value="2026-03-01"', false)
        ->assertSee('name="ends_on" value="2026-03-31"', false);
});

it('names the date state of a course', function (?string $start, ?string $end, string $state) {
    $course = Course::factory()->make(['starts_on' => $start, 'ends_on' => $end]);

    expect($course->dateState(Carbon::parse('2026-03-15 06:00:00', 'UTC')))->toBe($state);
})->with([
    'no dates' => [null, null, 'no_dates'],
    'starts later' => ['2026-03-16', '2026-03-31', 'not_started'],
    'first day' => ['2026-03-15', '2026-03-31', 'running'],
    'last day' => ['2026-03-01', '2026-03-15', 'running'],
    'over' => ['2026-03-01', '2026-03-14', 'ended'],
]);
