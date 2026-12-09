<?php

use App\Models\AuditLog;
use App\Models\Certificate;
use App\Models\CertificateTemplate;
use App\Models\Course;
use App\Models\Department;
use App\Models\Enrollment;
use App\Models\Question;
use App\Models\QuizAttempt;
use App\Models\User;
use App\Services\Certificates\CertificateIssuer;
use App\Services\Certificates\CertificateRenderer;
use App\Services\Quiz\QuizAttempts;
use App\Services\Quiz\QuizRegrader;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    config(['certificates.compress' => false]);
    $this->travelTo(Carbon::parse('2026-11-21 10:00'));
    $this->dept = Department::factory()->create(['code' => 'PHAR']);
    $t = CertificateTemplate::factory()->for($this->dept)->withVersion()->create();
    $this->dept->update(['default_template_id' => $t->id]);
    $this->course = Course::factory()->for($this->dept)->published()->create(['pass_percent' => 50]);
    $this->q = Question::factory()->for($this->course)->trueFalse(true)->create(['position' => 1]);
    $this->student = User::factory()->create(['name' => 'Asha Verma']);
    $this->enrollment = Enrollment::factory()->for($this->student)->for($this->course)->create(['completed_lessons_at' => now()]);
    $this->pass = function () {
        $svc = app(QuizAttempts::class);
        $a = $svc->start($this->enrollment->fresh(), now());

        return $svc->submit($a, [$this->q->id => [collect($a->questions_snapshot[0]['options'])->firstWhere('text', 'True')['id']]], now());
    };
});

it('issues a numbered, snapshotted certificate the moment the quiz is passed', function () {
    ($this->pass)();
    $c = Certificate::sole();
    expect($c->number)->toBe('PHAR-2026-000001')->and($c->verify_code)->toMatch('/^[A-Za-z0-9]{12}$/')
        ->and($c->data_snapshot)->toMatchArray(['student_name' => 'Asha Verma', 'score_percent' => '100%'])
        ->and(AuditLog::where('action', 'certificate.issued')->exists())->toBeTrue();
    Storage::disk('local')->assertExists($c->pdf_path);
    expect(Storage::disk('local')->get($c->pdf_path))->toStartWith('%PDF');
});

it('issues only one active certificate and numbers per department and year', function () {
    ($this->pass)();
    app(CertificateIssuer::class)->issueIfEligible($this->enrollment->fresh());
    expect(Certificate::count())->toBe(1);
    $e2 = Enrollment::factory()->for(User::factory()->create())->for($this->course)->create(['completed_lessons_at' => now(), 'passed_at' => now()]);
    QuizAttempt::factory()->for($e2)->create(['submitted_at' => now(), 'passed' => true, 'marks_obtained' => 1, 'marks_total' => 1, 'percent' => 100]);
    expect(app(CertificateIssuer::class)->issueIfEligible($e2)->number)->toBe('PHAR-2026-000002');
    $this->travelTo(Carbon::parse('2027-01-02'));
    $e3 = Enrollment::factory()->for(User::factory()->create())->for($this->course)->create(['completed_lessons_at' => now(), 'passed_at' => now()]);
    QuizAttempt::factory()->for($e3)->create(['submitted_at' => now(), 'passed' => true, 'marks_obtained' => 1, 'marks_total' => 1, 'percent' => 100]);
    expect(app(CertificateIssuer::class)->issueIfEligible($e3)->number)->toBe('PHAR-2027-000001');
});

it('keeps the stored PDF unchanged after names, titles and templates change', function () {
    ($this->pass)();
    $c = Certificate::sole();
    $before = Storage::disk('local')->get($c->pdf_path);
    $this->student->update(['name' => 'Changed Name']);
    $this->course->update(['title' => 'Renamed']);
    expect(Storage::disk('local')->get($c->fresh()->pdf_path))->toBe($before)->and($c->fresh()->data_snapshot['student_name'])->toBe('Asha Verma');
});

it('waits without a template and issues once one is set (self-heal)', function () {
    $this->dept->update(['default_template_id' => null]);
    ($this->pass)();
    expect(Certificate::count())->toBe(0);
    $this->dept->update(['default_template_id' => CertificateTemplate::factory()->for($this->dept)->withVersion()->create()->id]);
    $this->actingAs($this->student)->get(route('student.courses.show', $this->course))->assertOk();
    expect(Certificate::count())->toBe(1);
});

it('does not break the quiz result when rendering fails', function () {
    $this->mock(CertificateRenderer::class)->shouldReceive('render')->andThrow(new RuntimeException('boom'));
    $attempt = ($this->pass)();
    expect($attempt->passed)->toBeTrue()->and($this->enrollment->fresh()->passed_at)->not->toBeNull()->and(Certificate::count())->toBe(0);
});

it('does not use up a number or leave a file when rendering fails', function () {
    $this->mock(CertificateRenderer::class)->shouldReceive('render')->once()->andThrow(new RuntimeException('boom'));
    ($this->pass)();
    expect(Storage::disk('local')->allFiles())->toBe([]);
    $this->app->forgetInstance(CertificateRenderer::class);
    expect(app(CertificateIssuer::class)->issueIfEligible($this->enrollment->fresh())->number)->toBe('PHAR-2026-000001');
});

it('issues from a re-grade that creates the pass', function () {
    $fill = Question::factory()->for($this->course)->fillBlank('Colour: ___', [['grey']])->create(['position' => 2]);
    $this->course->update(['pass_percent' => 100]);
    $svc = app(QuizAttempts::class);
    $a = $svc->start($this->enrollment, now());
    $tf = collect($a->questions_snapshot)->firstWhere('type', 'true_false');
    $svc->submit($a, [$this->q->id => [collect($tf['options'])->firstWhere('text', 'True')['id']], $fill->id => ['gray']], now());
    expect(Certificate::count())->toBe(0);
    app(QuizRegrader::class)->acceptAnswer($fill, 0, 'gray');
    expect(Certificate::count())->toBe(1);
});

it('self-heals passed enrolments without a certificate on the course learners page', function () {
    $this->dept->update(['default_template_id' => null]);
    ($this->pass)();
    expect(Certificate::count())->toBe(0);
    $this->dept->update(['default_template_id' => CertificateTemplate::factory()->for($this->dept)->withVersion()->create()->id]);
    $admin = User::factory()->deptAdmin($this->dept)->create();
    $this->actingAs($admin)->get(route('admin.courses.learners', $this->course))->assertOk();
    expect(Certificate::count())->toBe(1);
});

it('reissues with a new number and refreshed name, keeping the score, completion date and attempt', function () {
    $this->dept->gradeBands()->create(['label' => 'A', 'min_percent' => 90]);
    ($this->pass)();
    $old = Certificate::sole();
    expect($old->data_snapshot['grade'])->toBe('A');
    $this->student->update(['name' => 'Asha V. Verma']);
    $this->dept->gradeBands()->update(['label' => 'Distinction']);
    $this->travelTo(Carbon::parse('2026-12-05 10:00'));
    $actor = User::factory()->deptAdmin($this->dept)->create();

    $new = app(CertificateIssuer::class)->reissue($old, $actor);

    $old->refresh();
    expect($new->number)->toBe('PHAR-2026-000002')->and($new->verify_code)->not->toBe($old->verify_code)
        ->and($new->quiz_attempt_id)->toBe($old->quiz_attempt_id)
        ->and($new->data_snapshot['student_name'])->toBe('Asha V. Verma')
        ->and($new->data_snapshot['certificate_number'])->toBe('PHAR-2026-000002')
        ->and($new->data_snapshot['issue_date'])->toBe('5 December 2026')
        ->and($new->data_snapshot['score_percent'])->toBe($old->data_snapshot['score_percent'])
        ->and($new->data_snapshot['score_marks'])->toBe($old->data_snapshot['score_marks'])
        ->and($new->data_snapshot['grade'])->toBe('A')
        ->and($new->data_snapshot['completion_date'])->toBe($old->data_snapshot['completion_date'])
        ->and($old->revoked_at)->not->toBeNull()->and($old->revoke_reason)->toBe('Reissued')
        ->and($old->replaced_by_id)->toBe($new->id)
        ->and(Certificate::active()->sole()->id)->toBe($new->id)
        ->and(AuditLog::where('action', 'certificate.reissued')->exists())->toBeTrue();
    Storage::disk('local')->assertExists($new->pdf_path);
    Storage::disk('local')->assertExists($old->pdf_path);
});

it('leaves the old certificate active when a reissue fails to render', function () {
    ($this->pass)();
    $old = Certificate::sole();
    $this->mock(CertificateRenderer::class)->shouldReceive('render')->andThrow(new RuntimeException('boom'));

    expect(fn () => app(CertificateIssuer::class)->reissue($old, User::factory()->create()))->toThrow(RuntimeException::class);
    expect($old->fresh()->revoked_at)->toBeNull()->and(Certificate::count())->toBe(1);
});

it('does not issue again after a revoke until the enrolment is reset', function () {
    ($this->pass)();
    $old = Certificate::sole();
    $old->update(['revoked_at' => now(), 'revoke_reason' => 'Issued in error']);

    expect(app(CertificateIssuer::class)->issueIfEligible($this->enrollment->fresh()))->toBeNull();
    $this->actingAs($this->student)->get(route('student.courses.show', $this->course))->assertOk();
    $this->actingAs(User::factory()->deptAdmin($this->dept)->create())->get(route('admin.courses.learners', $this->course))->assertOk();
    expect(Certificate::count())->toBe(1);

    // A reset starts a new pass cycle; the new passing attempt earns a new certificate.
    $this->travelTo(Carbon::parse('2026-11-25 10:00'));
    $this->enrollment->update(['attempts_reset_at' => now()]);
    $this->travel(1)->minutes();
    QuizAttempt::factory()->for($this->enrollment)->create(['started_at' => now(), 'submitted_at' => now(), 'passed' => true, 'marks_obtained' => 1, 'marks_total' => 1, 'percent' => 100]);
    $new = app(CertificateIssuer::class)->issueIfEligible($this->enrollment->fresh());
    expect($new)->not->toBeNull()->and($new->id)->not->toBe($old->id)->and($new->number)->toBe('PHAR-2026-000002');
});

it('heals at most five certificates per learners page and stops at the first failure', function () {
    $this->dept->update(['default_template_id' => null]);
    foreach (range(1, 7) as $i) {
        $e = Enrollment::factory()->for(User::factory()->create())->for($this->course)->create(['completed_lessons_at' => now(), 'passed_at' => now()]);
        QuizAttempt::factory()->for($e)->create(['submitted_at' => now(), 'passed' => true, 'marks_obtained' => 1, 'marks_total' => 1, 'percent' => 100]);
    }
    $this->dept->update(['default_template_id' => CertificateTemplate::factory()->for($this->dept)->withVersion()->create()->id]);
    $admin = User::factory()->deptAdmin($this->dept)->create();

    $this->mock(CertificateRenderer::class)->shouldReceive('render')->once()->andThrow(new RuntimeException('boom'));
    $this->actingAs($admin)->get(route('admin.courses.learners', $this->course))->assertOk();
    expect(Certificate::count())->toBe(0);

    $this->app->forgetInstance(CertificateRenderer::class);
    $this->actingAs($admin)->get(route('admin.courses.learners', $this->course))->assertOk();
    expect(Certificate::count())->toBe(5);
});

it('skips numbers already taken when a department code is reused', function () {
    ($this->pass)();
    expect(Certificate::sole()->number)->toBe('PHAR-2026-000001');

    // Department A moves to PHA and department B takes the freed PHAR code.
    $this->dept->update(['code' => 'PHA']);
    $other = Department::factory()->create(['code' => 'PHAR']);
    $t = CertificateTemplate::factory()->for($other)->withVersion()->create();
    $other->update(['default_template_id' => $t->id]);
    $course = Course::factory()->for($other)->published()->create(['pass_percent' => 50]);
    $e = Enrollment::factory()->for(User::factory()->create())->for($course)->create(['completed_lessons_at' => now(), 'passed_at' => now()]);
    QuizAttempt::factory()->for($e)->create(['submitted_at' => now(), 'passed' => true, 'marks_obtained' => 1, 'marks_total' => 1, 'percent' => 100]);

    expect(app(CertificateIssuer::class)->issueIfEligible($e)->number)->toBe('PHAR-2026-000002')
        ->and(DB::table('certificate_sequences')->where('department_id', $other->id)->where('year', 2026)->value('last_value'))->toBe(2);
});

it('heals at most five of the student\'s certificates on My certificates and stops at the first failure', function () {
    // A course with no template comes first: it is skipped and does not use up the five.
    $bare = Course::factory()->for(Department::factory()->create())->published()->create();
    $courses = collect([$bare])->merge(Course::factory()->count(7)->for($this->dept)->published()->create());
    foreach ($courses as $course) {
        $e = Enrollment::factory()->for($this->student)->for($course)->create(['completed_lessons_at' => now(), 'passed_at' => now()]);
        QuizAttempt::factory()->for($e)->create(['submitted_at' => now(), 'passed' => true, 'marks_obtained' => 1, 'marks_total' => 1, 'percent' => 100]);
    }

    $this->mock(CertificateRenderer::class)->shouldReceive('render')->once()->andThrow(new RuntimeException('boom'));
    $this->actingAs($this->student)->get(route('student.certificates.index'))->assertOk();
    expect(Certificate::count())->toBe(0);

    $this->app->forgetInstance(CertificateRenderer::class);
    $this->actingAs($this->student)->get(route('student.certificates.index'))->assertOk();
    expect(Certificate::count())->toBe(5)->and(Certificate::where('course_id', $bare->id)->exists())->toBeFalse();
});
