<?php

use App\Enums\CourseStatus;
use App\Models\AuditLog;
use App\Models\Course;
use App\Models\Department;
use App\Models\Lesson;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

it('lets a dept admin create a course in their own department only', function () {
    [$own, $other] = Department::factory()->count(2)->create();
    $admin = User::factory()->deptAdmin($own)->create();
    $this->actingAs($admin)->post(route('admin.courses.store'), ['title' => 'Pharma 101', 'department_id' => $other->id, 'watch_percent' => 90])
        ->assertRedirect();
    $course = Course::firstWhere('title', 'Pharma 101');
    expect($course->department_id)->toBe($own->id)->and($course->status)->toBe(CourseStatus::Draft)
        ->and(AuditLog::where('action', 'course.created')->exists())->toBeTrue();
});

it('forbids staff from other departments and unassigned faculty', function () {
    $course = Course::factory()->create();
    $otherAdmin = User::factory()->deptAdmin(Department::factory()->create())->create();
    $faculty = User::factory()->faculty($course->department)->create();
    $this->actingAs($otherAdmin)->get(route('admin.courses.edit', $course))->assertForbidden();
    $this->actingAs($faculty)->put(route('admin.courses.update', $course), ['title' => 'X'])->assertForbidden();
    $course->faculty()->attach($faculty);
    $this->actingAs($faculty)->put(route('admin.courses.update', $course), ['title' => 'Renamed'])->assertRedirect();
    $this->actingAs($faculty)->post(route('admin.courses.store'), ['title' => 'New'])->assertForbidden();
    $this->actingAs($faculty)->put(route('admin.courses.faculty', $course), ['faculty_ids' => [$faculty->id]])->assertForbidden();
});

it('forbids students from course management', function () {
    $this->actingAs(User::factory()->create())->get(route('admin.courses.index'))->assertForbidden();
});

it('scopes the course list', function () {
    $d = Department::factory()->create();
    Course::factory()->for($d)->create(['title' => 'Mine']);
    Course::factory()->create(['title' => 'Theirs']);
    $this->actingAs(User::factory()->deptAdmin($d)->create())->get(route('admin.courses.index'))
        ->assertSee('Mine')->assertDontSee('Theirs');
});

it('assigns only faculty from the course department', function () {
    $course = Course::factory()->create();
    $admin = User::factory()->deptAdmin($course->department)->create();
    $ownFaculty = User::factory()->faculty($course->department)->create();
    $foreign = User::factory()->faculty(Department::factory()->create())->create();
    $this->actingAs($admin)->put(route('admin.courses.faculty', $course), ['faculty_ids' => [$foreign->id]])->assertSessionHasErrors('faculty_ids.0');
    $this->actingAs($admin)->put(route('admin.courses.faculty', $course), ['faculty_ids' => [$ownFaculty->id]])->assertRedirect();
    expect($course->faculty()->pluck('users.id')->all())->toBe([$ownFaculty->id]);
});

it('publishes only when lessons are ready, then archives and unarchives with audits', function () {
    $course = Course::factory()->create();
    $admin = User::factory()->deptAdmin($course->department)->create();
    $this->actingAs($admin)->post(route('admin.courses.publish', $course))->assertSessionHasErrors();
    Lesson::factory()->for($course)->create(['youtube_video_id' => 'dQw4w9WgXcQ', 'video_duration_seconds' => null]);
    $this->actingAs($admin)->post(route('admin.courses.publish', $course))->assertSessionHasErrors();
    $course->lessons()->update(['video_duration_seconds' => 120]);
    $this->actingAs($admin)->post(route('admin.courses.publish', $course))->assertRedirect();
    expect($course->fresh()->status)->toBe(CourseStatus::Published);
    $this->actingAs($admin)->post(route('admin.courses.archive', $course));
    $this->actingAs($admin)->post(route('admin.courses.unarchive', $course));
    expect($course->fresh()->status)->toBe(CourseStatus::Published)
        ->and(AuditLog::whereIn('action', ['course.published', 'course.archived', 'course.unarchived'])->count())->toBe(3);
});

it('validates watch percent and re-encodes the cover', function () {
    Storage::fake('public');
    $d = Department::factory()->create();
    $admin = User::factory()->deptAdmin($d)->create();
    $this->actingAs($admin)->post(route('admin.courses.store'), ['title' => 'T', 'watch_percent' => 101])->assertSessionHasErrors('watch_percent');
    $this->actingAs($admin)->post(route('admin.courses.store'), ['title' => 'T', 'cover' => UploadedFile::fake()->image('c.png', 800, 450)])->assertRedirect();
    Storage::disk('public')->assertExists(Course::firstWhere('title', 'T')->cover_path);
    $this->actingAs($admin)->post(route('admin.courses.store'), ['title' => 'S', 'cover' => UploadedFile::fake()->create('x.svg', 5, 'image/svg+xml')])->assertSessionHasErrors('cover');
});

it('rejects invalid status moves with 422', function () {
    $course = Course::factory()->create();
    $admin = User::factory()->deptAdmin($course->department)->create();
    $this->actingAs($admin)->post(route('admin.courses.archive', $course))->assertStatus(422);
    $this->actingAs($admin)->post(route('admin.courses.unarchive', $course))->assertStatus(422);
});

it('rejects a corrupt cover with a validation error and stores nothing', function () {
    Storage::fake('public');
    $admin = User::factory()->deptAdmin(Department::factory()->create())->create();
    $this->actingAs($admin)->post(route('admin.courses.store'), [
        'title' => 'Corrupt',
        'cover' => UploadedFile::fake()->createWithContent('c.png', "\x89PNG\r\n\x1a\n".'junk'),
    ])->assertSessionHasErrors('cover');
    expect(Course::where('title', 'Corrupt')->exists())->toBeFalse()
        ->and(Storage::disk('public')->allFiles())->toBe([]);
});
