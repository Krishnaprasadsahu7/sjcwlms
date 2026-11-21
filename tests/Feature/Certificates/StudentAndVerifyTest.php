<?php

use App\Enums\CourseStatus;
use App\Models\Certificate;
use App\Models\CertificateTemplate;
use App\Models\Course;
use App\Models\Department;
use App\Models\Enrollment;
use App\Models\Question;
use App\Models\QuizAttempt;
use App\Models\User;
use App\Support\Certificates\FieldValues;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    $this->cert = Certificate::factory()->create(['number' => 'PHAR-2026-000007', 'verify_code' => 'AbCdEfGhIjKl',
        'data_snapshot' => ['student_name' => 'Asha Verma', 'student_email' => 'asha@college.test', 'roll_number' => 'R-99', 'course_title' => 'Drug Basics',
            'course_department' => 'Pharmacology', 'score_marks' => '18/20', 'score_percent' => '90%', 'issue_date' => '21 November 2026'] + FieldValues::sample()]);
    Storage::disk('local')->put($this->cert->pdf_path, '%PDF-1.4 test');
});

it('lets the owner download, and nobody else', function () {
    $this->actingAs($this->cert->user)->get(route('student.certificates.download', $this->cert))->assertOk()->assertDownload('PHAR-2026-000007.pdf');
    $this->actingAs(User::factory()->create())->get(route('student.certificates.download', $this->cert))->assertNotFound();
    $this->actingAs($this->cert->user)->get(route('student.certificates.index'))->assertSee('Drug Basics')->assertSee('PHAR-2026-000007');
});

it('verifies by code and by number showing only allowed fields', function () {
    $html = $this->get('/verify/AbCdEfGhIjKl')->assertOk()->assertSee('Valid')->assertSee('Asha Verma')->assertSee('Drug Basics')->assertSee('90%')->getContent();
    expect($html)->not->toContain('asha@college.test')->not->toContain('R-99');
    $this->get('/verify?number=PHAR-2026-000007')->assertOk()->assertSee('Asha Verma');
    $this->get('/verify/ZZZZZZZZZZZZ')->assertOk()->assertSee('not found');
    $this->get('/verify?number=PHAR-2026-000008')->assertOk()->assertSee('not found');
});

it('shows revoked certificates as revoked', function () {
    $this->cert->update(['revoked_at' => '2026-12-01 09:00:00', 'revoke_reason' => 'Error']);
    $this->get('/verify/AbCdEfGhIjKl')->assertSee('Revoked on 1 December 2026')->assertDontSee('Error');
});

it('rate-limits verification', function () {
    foreach (range(1, 30) as $i) {
        $this->get('/verify/AAAAAAAAAAA'.($i % 10));
    }
    $this->get('/verify/AbCdEfGhIjKl')->assertStatus(429);
});

it('counts certificates on the dashboard and offers the download on the course page', function () {
    $html = $this->actingAs($this->cert->user)->get(route('student.dashboard'))->getContent();
    expect(preg_match('/>\s*1\s*<\/span>\s*<span[^>]*>\s*Certificates earned\s*</', $html))->toBe(1);
});

// Controller rulings 1–3.

it('treats a malformed code as not found, without a 404', function () {
    foreach (['/verify/short', '/verify/AbCdEfGhIjKlM', '/verify/AbCdEfGh-jKl'] as $url) {
        $this->get($url)->assertOk()->assertSee('not found')->assertDontSee('Asha Verma');
    }
    // Codes are case-sensitive even on a case-insensitive collation.
    $this->get('/verify/abcdefghijkl')->assertOk()->assertSee('not found')->assertDontSee('Asha Verma');
});

it('finds a number case-insensitively and ignoring surrounding spaces', function () {
    $this->get('/verify?number='.urlencode('  phar-2026-000007 '))->assertOk()->assertSee('Valid certificate')->assertSee('Asha Verma');
    $this->get('/verify?number='.urlencode('PHAR-2026-0000071'))->assertOk()->assertSee('not found');
    $this->get('/verify')->assertOk()->assertSee('Verify a certificate')->assertDontSee('not found');
});

it('shows a reissued certificate as revoked, never its reason or replacement', function () {
    $new = Certificate::factory()->create(['number' => 'PHAR-2026-000099']);
    $this->cert->update(['revoked_at' => '2026-12-01 09:00:00', 'revoke_reason' => 'Reissued', 'replaced_by_id' => $new->id]);
    $this->get('/verify/AbCdEfGhIjKl')->assertOk()->assertSee('Revoked on 1 December 2026')
        ->assertSee('Asha Verma')->assertDontSee('Reissued')->assertDontSee('PHAR-2026-000099')->assertDontSee($new->verify_code);
});

it('marks verify pages noindex and keeps storage paths and admin urls off them', function () {
    foreach (['/verify', '/verify/AbCdEfGhIjKl', '/verify/ZZZZZZZZZZZZ'] as $url) {
        $html = $this->get($url)->assertOk()->getContent();
        expect($html)->toContain('<meta name="robots" content="noindex">')
            ->not->toContain($this->cert->pdf_path)
            ->not->toContain('/admin/');
    }
});

it('shows a friendly page when verification is throttled', function () {
    foreach (range(1, 30) as $i) {
        $this->get('/verify/ZZZZZZZZZZZZ');
    }
    $this->get('/verify/ZZZZZZZZZZZZ')->assertStatus(429)->assertSee('Too many checks. Please wait a minute and try again.');
});

it('does not let the student download a revoked certificate', function () {
    $this->cert->update(['revoked_at' => now(), 'revoke_reason' => 'Error']);
    $this->actingAs($this->cert->user)->get(route('student.certificates.download', $this->cert))->assertNotFound();
    $this->actingAs($this->cert->user)->get(route('student.certificates.index'))->assertOk()
        ->assertSee('Revoked on')->assertDontSee(route('student.certificates.download', $this->cert))->assertDontSee('Error');
});

it('sends the PDF with no-store caching', function () {
    $response = $this->actingAs($this->cert->user)->get(route('student.certificates.download', $this->cert))->assertOk();
    expect($response->headers->get('Cache-Control'))->toContain('no-store');
});

it('shows the empty state when the student has no certificates', function () {
    $this->actingAs(User::factory()->create())->get(route('student.certificates.index'))->assertOk()->assertSee('No certificates yet');
});

it('offers the certificate download on the passed quiz card', function () {
    $this->cert->course->update(['status' => CourseStatus::Published]);
    Question::factory()->for($this->cert->course)->trueFalse(true)->create(['position' => 1]);
    $this->actingAs($this->cert->user)->get(route('student.courses.show', $this->cert->course))->assertOk()
        ->assertSee('Download certificate')->assertSee(route('student.certificates.download', $this->cert));
});

it('shows a pending card for a passed course without a certificate', function () {
    $student = User::factory()->create();
    $course = Course::factory()->published()->create(['title' => 'Awaiting Design']);
    Enrollment::factory()->for($student)->for($course)->create(['completed_lessons_at' => now(), 'passed_at' => now()]);
    $this->actingAs($student)->get(route('student.certificates.index'))->assertOk()
        ->assertSee('Certificate pending')->assertSee('Awaiting Design')->assertDontSee('No certificates yet');
});

it('issues a missing certificate when the student opens My certificates', function () {
    $dept = Department::factory()->create(['code' => 'CHEM']);
    $template = CertificateTemplate::factory()->for($dept)->withVersion()->create();
    $dept->update(['default_template_id' => $template->id]);
    $course = Course::factory()->for($dept)->published()->create(['title' => 'Late Template']);
    $student = User::factory()->create();
    $enrollment = Enrollment::factory()->for($student)->for($course)->create(['completed_lessons_at' => now(), 'passed_at' => now()]);
    QuizAttempt::factory()->for($enrollment)->create(['started_at' => now()->subMinutes(5), 'submitted_at' => now(),
        'marks_obtained' => 9, 'marks_total' => 10, 'percent' => 90, 'passed' => true]);

    $this->actingAs($student)->get(route('student.certificates.index'))->assertOk()
        ->assertSee('Late Template')->assertSee('CHEM-')->assertDontSee('Certificate pending');
    expect(Certificate::where('user_id', $student->id)->active()->count())->toBe(1);
});
