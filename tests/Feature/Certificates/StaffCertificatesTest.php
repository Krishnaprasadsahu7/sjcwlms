<?php

use App\Models\AuditLog;
use App\Models\Certificate;
use App\Models\CertificateTemplate;
use App\Models\Course;
use App\Models\Department;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\Question;
use App\Models\QuizAttempt;
use App\Models\User;
use App\Services\Certificates\CertificateIssuer;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\IOFactory;

beforeEach(function () {
    Storage::fake('local');
    config(['certificates.compress' => false]);
    $this->dept = Department::factory()->create(['code' => 'PHAR']);
    $this->dept->update(['default_template_id' => CertificateTemplate::factory()->for($this->dept)->withVersion()->create()->id]);
    $this->course = Course::factory()->for($this->dept)->published()->create();
    $this->student = User::factory()->create(['name' => 'Old Name']);
    $this->enrollment = Enrollment::factory()->for($this->student)->for($this->course)->create(['completed_lessons_at' => now(), 'passed_at' => now()->subDay()]);
    $this->attempt = QuizAttempt::factory()->for($this->enrollment)->create(['started_at' => now()->subDay()->subMinutes(10), 'submitted_at' => now()->subDay(), 'passed' => true, 'marks_obtained' => 9, 'marks_total' => 10, 'percent' => 90]);
    $this->cert = app(CertificateIssuer::class)->issueIfEligible($this->enrollment);
    $this->admin = User::factory()->deptAdmin($this->dept)->create();
});

it('revokes with a reason and audits it', function () {
    $this->actingAs($this->admin)->post(route('admin.certificates.revoke', $this->cert), ['reason' => 'Issued in error'])->assertRedirect();
    expect($this->cert->fresh()->revoked_at)->not->toBeNull()->and(AuditLog::where('action', 'certificate.revoked')->exists())->toBeTrue();
    $this->actingAs($this->admin)->post(route('admin.certificates.revoke', Certificate::factory()->create()), ['reason' => 'x'])->assertForbidden();
});

it('reissues with a new number, the refreshed name and the original score and completion date', function () {
    $this->student->update(['name' => 'Corrected Name']);
    $this->actingAs($this->admin)->post(route('admin.certificates.reissue', $this->cert))->assertRedirect();
    $new = Certificate::whereNull('revoked_at')->sole();
    expect($new->number)->not->toBe($this->cert->number)->and($new->data_snapshot['student_name'])->toBe('Corrected Name')
        ->and($new->data_snapshot['score_percent'])->toBe('90%')->and($new->data_snapshot['completion_date'])->toBe($this->cert->data_snapshot['completion_date'])
        ->and($this->cert->fresh()->replaced_by_id)->toBe($new->id)->and(AuditLog::where('action', 'certificate.reissued')->exists())->toBeTrue();
});

it('resets an enrolment only after the certificate is revoked', function () {
    $this->actingAs($this->admin)->post(route('admin.enrollments.reset', $this->enrollment))->assertSessionHasErrors();
    $this->cert->update(['revoked_at' => now(), 'revoke_reason' => 'Needs to redo']);
    $this->actingAs($this->admin)->post(route('admin.enrollments.reset', $this->enrollment))->assertRedirect();
    $e = $this->enrollment->fresh();
    expect($e->completed_lessons_at)->toBeNull()->and($e->passed_at)->toBeNull()->and($e->attempts_reset_at)->not->toBeNull()
        ->and(QuizAttempt::count())->toBe(1)->and($e->firstPassingAttempt())->toBeNull()
        ->and(AuditLog::where('action', 'enrollment.reset')->exists())->toBeTrue();
});

it('lists certificates for staff with search, and blocks faculty from revoking', function () {
    $this->actingAs($this->admin)->get(route('admin.certificates.index', ['q' => 'PHAR-']))->assertOk()->assertSee($this->cert->number)->assertSee('Old Name');
    $faculty = User::factory()->faculty($this->dept)->create();
    $this->course->faculty()->attach($faculty);
    $this->actingAs($faculty)->get(route('admin.certificates.show', $this->cert))->assertOk();
    $this->actingAs($faculty)->post(route('admin.certificates.revoke', $this->cert), ['reason' => 'Because'])->assertForbidden();
    $this->actingAs(User::factory()->deptAdmin(Department::factory()->create())->create())->get(route('certificates.download', $this->cert))->assertForbidden();
});

it('shows the certificate number in the learners report', function () {
    $this->actingAs($this->admin)->get(route('admin.courses.learners', $this->course))->assertSee($this->cert->number);
});

it('requires a 5 to 500 character reason and never revokes twice', function () {
    $this->actingAs($this->admin)->post(route('admin.certificates.revoke', $this->cert), ['reason' => 'abcd'])->assertSessionHasErrors('reason');
    $this->actingAs($this->admin)->post(route('admin.certificates.revoke', $this->cert), ['reason' => str_repeat('a', 501)])->assertSessionHasErrors('reason');
    expect($this->cert->fresh()->revoked_at)->toBeNull();

    $this->actingAs($this->admin)->post(route('admin.certificates.revoke', $this->cert), ['reason' => 'Issued in error'])->assertSessionHasNoErrors();
    $this->actingAs($this->admin)->post(route('admin.certificates.revoke', $this->cert), ['reason' => 'Second time'])->assertSessionHasErrors();
    expect(AuditLog::where('action', 'certificate.revoked')->count())->toBe(1)
        ->and($this->cert->fresh()->revoke_reason)->toBe('Issued in error');
});

it('refuses to reissue a revoked certificate with a validation error', function () {
    $this->cert->update(['revoked_at' => now(), 'revoke_reason' => 'Issued in error']);
    $this->actingAs($this->admin)->post(route('admin.certificates.reissue', $this->cert))->assertRedirect()->assertSessionHasErrors();
    expect(Certificate::count())->toBe(1)->and(AuditLog::where('action', 'certificate.reissued')->exists())->toBeFalse();
});

it('submits an open attempt and clears lesson progress when resetting', function () {
    $this->cert->update(['revoked_at' => now(), 'revoke_reason' => 'Needs to redo']);
    $open = QuizAttempt::factory()->for($this->enrollment)->create(['started_at' => now()->subMinutes(5)]);
    $lesson = Lesson::factory()->video()->for($this->course)->create();
    LessonProgress::factory()->create(['lesson_id' => $lesson->id, 'enrollment_id' => $this->enrollment->id, 'completed_at' => now()]);

    $this->actingAs($this->admin)->post(route('admin.enrollments.reset', $this->enrollment))->assertRedirect()->assertSessionHasNoErrors();

    expect($open->fresh()->submitted_at)->not->toBeNull()
        ->and(LessonProgress::where('enrollment_id', $this->enrollment->id)->exists())->toBeFalse()
        ->and(QuizAttempt::count())->toBe(2);
});

it('lets only the course department admin or the super admin reset, reissue and revoke', function () {
    $this->cert->update(['revoked_at' => now(), 'revoke_reason' => 'Needs to redo']);
    $faculty = User::factory()->faculty($this->dept)->create();
    $this->course->faculty()->attach($faculty);
    $other = User::factory()->deptAdmin(Department::factory()->create())->create();

    $this->actingAs($faculty)->post(route('admin.enrollments.reset', $this->enrollment))->assertForbidden();
    $this->actingAs($other)->post(route('admin.enrollments.reset', $this->enrollment))->assertForbidden();
    $this->actingAs($other)->post(route('admin.certificates.reissue', $this->cert))->assertForbidden();
    $this->actingAs($other)->get(route('admin.certificates.show', $this->cert))->assertForbidden();
    expect($this->enrollment->fresh()->attempts_reset_at)->toBeNull();

    $this->actingAs(User::factory()->superAdmin()->create())
        ->post(route('admin.enrollments.reset', $this->enrollment))->assertSessionHasNoErrors();
    expect($this->enrollment->fresh()->attempts_reset_at)->not->toBeNull();
});

it('serves the stored PDF to staff viewers, revoked or not', function () {
    Storage::disk('local')->put($this->cert->pdf_path, '%PDF-1.4 test');
    $this->cert->update(['revoked_at' => now(), 'revoke_reason' => 'Issued in error']);
    $response = $this->actingAs($this->admin)->get(route('certificates.download', $this->cert))->assertOk()->assertDownload($this->cert->number.'.pdf');
    expect($response->headers->get('X-Content-Type-Options'))->toBe('nosniff')
        ->and($response->headers->get('Cache-Control'))->toContain('no-store');

    Storage::disk('local')->delete($this->cert->pdf_path);
    $this->actingAs($this->admin)->get(route('certificates.download', $this->cert))->assertNotFound();
    $this->actingAs($this->student)->get(route('certificates.download', $this->cert))->assertForbidden();
});

it('filters the list by status and course and keeps other departments out', function () {
    $other = Certificate::factory()->create(['number' => 'CHEM-2026-000001']);
    $revoked = Certificate::factory()->revoked()->create(['course_id' => Course::factory()->for($this->dept)->create()->id, 'number' => 'PHAR-2026-000999']);

    $this->actingAs($this->admin)->get(route('admin.certificates.index'))->assertOk()
        ->assertSee($this->cert->number)->assertSee($revoked->number)->assertDontSee($other->number);
    $this->actingAs($this->admin)->get(route('admin.certificates.index', ['status' => 'revoked']))
        ->assertSee($revoked->number)->assertDontSee($this->cert->number);
    $this->actingAs($this->admin)->get(route('admin.certificates.index', ['course' => $this->course->id]))
        ->assertSee($this->cert->number)->assertDontSee($revoked->number);
    $this->actingAs($this->admin)->get(route('admin.certificates.index', ['q' => 'Old Na']))
        ->assertSee($this->cert->number)->assertDontSee($revoked->number);
});

it('shows a revoked certificate as revoked in the learners report, without pending on the student course page', function () {
    $this->actingAs($this->admin)->post(route('admin.certificates.revoke', $this->cert), ['reason' => 'Issued in error']);
    $this->actingAs($this->admin)->get(route('admin.courses.learners', $this->course))->assertSee($this->cert->number)->assertSee('Revoked');

    Question::factory()->for($this->course)->trueFalse(true)->create(['position' => 1]);
    $this->actingAs($this->student)->get(route('student.courses.show', $this->course))->assertOk()
        ->assertSee('Passed!')->assertDontSee('Certificate pending')->assertDontSee('Download certificate');
});

it('adds the certificate number to the learners Excel export', function () {
    $this->cert->update(['revoked_at' => now(), 'revoke_reason' => 'Issued in error']);
    $response = $this->actingAs($this->admin)->get(route('admin.courses.learners.export', $this->course))->assertOk();
    $path = tempnam(sys_get_temp_dir(), 'lx').'.xlsx';
    file_put_contents($path, $response->streamedContent());
    $rows = IOFactory::load($path)->getActiveSheet()->toArray();
    unlink($path);

    $column = array_search('Certificate number', $rows[0], true);
    expect($column)->not->toBeFalse()->and($rows[1][$column])->toBe($this->cert->number.' (revoked)');
});
