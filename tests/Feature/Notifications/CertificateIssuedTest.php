<?php

use App\Models\Certificate;
use App\Models\CertificateTemplate;
use App\Models\Course;
use App\Models\Department;
use App\Models\Enrollment;
use App\Models\Question;
use App\Models\User;
use App\Notifications\AccountApproved;
use App\Notifications\CertificateIssued;
use App\Notifications\QueuedResetPassword;
use App\Notifications\VideosUnavailable;
use App\Notifications\WeeklySummary;
use App\Services\Certificates\CertificateIssuer;
use App\Services\Certificates\CertificateRenderer;
use App\Services\Quiz\QuizAttempts;
use Illuminate\Contracts\Notifications\Dispatcher;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    config(['certificates.compress' => false]);
    $this->travelTo(Carbon::parse('2026-11-21 10:00'));
    $dept = Department::factory()->create(['code' => 'PHAR']);
    $t = CertificateTemplate::factory()->for($dept)->withVersion()->create();
    $dept->update(['default_template_id' => $t->id]);
    $this->course = Course::factory()->for($dept)->published()->create(['pass_percent' => 50, 'title' => 'Pharmacology 101']);
    $this->q = Question::factory()->for($this->course)->trueFalse(true)->create(['position' => 1]);
    $this->student = User::factory()->create();
    $this->enrollment = Enrollment::factory()->for($this->student)->for($this->course)->create(['completed_lessons_at' => now()]);
    $this->pass = function () {
        $svc = app(QuizAttempts::class);
        $a = $svc->start($this->enrollment->fresh(), now());

        return $svc->submit($a, [$this->q->id => [collect($a->questions_snapshot[0]['options'])->firstWhere('text', 'True')['id']]], now());
    };
});

it('emails the student when a certificate is issued', function () {
    Notification::fake();
    ($this->pass)();
    $cert = Certificate::sole();

    Notification::assertSentTo($this->student, CertificateIssued::class, fn ($n) => $n->certificate->is($cert) && ! $n->reissued);
    $mail = (new CertificateIssued($cert))->toMail($this->student);
    expect($mail->subject)->toBe('Your certificate for Pharmacology 101')
        ->and($mail->actionUrl)->toBe(route('student.certificates.download', $cert))
        ->and(implode(' ', $mail->introLines))->toContain($cert->number);
});

it('emails the reissued certificate', function () {
    ($this->pass)();
    Notification::fake();
    $new = app(CertificateIssuer::class)->reissue(Certificate::sole(), User::factory()->create());

    Notification::assertSentTo($this->student, CertificateIssued::class, fn ($n) => $n->certificate->is($new) && $n->reissued);
    expect((new CertificateIssued($new, true))->toMail($this->student)->subject)
        ->toBe('Your certificate for Pharmacology 101 has been reissued');
});

it('sends nothing when rendering fails', function () {
    Notification::fake();
    $this->mock(CertificateRenderer::class)->shouldReceive('render')->andThrow(new RuntimeException('boom'));

    expect(app(CertificateIssuer::class)->issueIfEligible($this->enrollment->fresh()))->toBeNull();
    Notification::assertNothingSent();
});

it('does not email again on self-heal of an existing certificate', function () {
    Notification::fake();
    ($this->pass)();
    $again = app(CertificateIssuer::class)->issueIfEligible($this->enrollment->fresh());

    expect($again->is(Certificate::sole()))->toBeTrue();
    Notification::assertSentToTimes($this->student, CertificateIssued::class, 1);
});

it('is queued and deferred until the transaction commits', function () {
    ($this->pass)();

    expect((new CertificateIssued(Certificate::sole()))->afterCommit)->toBeTrue();
});

it('keeps an issued certificate when the email cannot be dispatched', function () {
    $this->mock(Dispatcher::class)->shouldReceive('send')->andThrow(new RuntimeException('queue down'));

    $attempt = ($this->pass)();
    $cert = Certificate::sole();

    expect($attempt->passed)->toBeTrue()->and(app(CertificateIssuer::class)->issueIfEligible($this->enrollment->fresh())->is($cert))->toBeTrue();
    Storage::disk('local')->assertExists($cert->pdf_path);
});

it('keeps both certificates when the reissue email cannot be dispatched', function () {
    ($this->pass)();
    $old = Certificate::sole();
    $this->mock(Dispatcher::class)->shouldReceive('send')->andThrow(new RuntimeException('queue down'));

    $new = app(CertificateIssuer::class)->reissue($old, User::factory()->create());

    expect($new->is($old))->toBeFalse()->and(Certificate::count())->toBe(2);
    Storage::disk('local')->assertExists($old->pdf_path);
    Storage::disk('local')->assertExists($new->pdf_path);
});

it('links to My certificates instead of the download when the certificate was revoked before sending', function () {
    ($this->pass)();
    $cert = Certificate::sole();
    $notification = new CertificateIssued($cert);
    Certificate::whereKey($cert->id)->update(['revoked_at' => now()]);

    expect($notification->toMail($this->student)->actionUrl)->toBe(route('student.certificates.index'));
});

it('drops queued notifications whose models were deleted', function () {
    foreach ([CertificateIssued::class, AccountApproved::class, QueuedResetPassword::class, VideosUnavailable::class, WeeklySummary::class] as $class) {
        expect((new ReflectionClass($class))->getDefaultProperties()['deleteWhenMissingModels'] ?? false)->toBeTrue();
    }
});

it('leaves the score line out of the email when the certificate has no score, and shows what there is', function () {
    $cert = Certificate::factory()->withoutQuizAttempt()->create(['user_id' => $this->student->id, 'course_id' => $this->course->id]);
    $lines = fn (array $snapshot) => (new CertificateIssued(tap($cert)->forceFill(['data_snapshot' => $snapshot + $cert->data_snapshot])))
        ->toMail($this->student)->introLines;

    expect(collect($lines(['score_marks' => '', 'score_percent' => '']))->filter(fn ($l) => str_contains($l, 'Score'))->all())->toBe([])
        ->and($lines(['score_marks' => '18 out of 20', 'score_percent' => '90%']))->toContain('Score: 18 out of 20 (90%)')
        ->and($lines(['score_marks' => '18 out of 20', 'score_percent' => '']))->toContain('Score: 18 out of 20')
        ->and($lines(['score_marks' => '', 'score_percent' => '90%']))->toContain('Score: 90%');
});
