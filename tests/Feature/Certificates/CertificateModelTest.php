<?php

use App\Models\Certificate;
use App\Models\CertificateTemplate;
use App\Models\Course;
use App\Models\Department;
use App\Models\Enrollment;
use App\Models\GradeBand;
use App\Models\Question;
use App\Models\QuizAttempt;
use App\Models\TemplateAsset;
use App\Services\LearnerReport;
use App\Services\Quiz\QuizAttempts;
use App\Support\Certificates\TemplateElements;
use Illuminate\Support\Facades\Storage;

it('picks the course template, then the department default, never an archived one', function () {
    $d = Department::factory()->create();
    $default = CertificateTemplate::factory()->for($d)->create();
    $d->update(['default_template_id' => $default->id]);
    $course = Course::factory()->for($d)->create();
    expect($course->effectiveTemplate()->id)->toBe($default->id);
    $own = CertificateTemplate::factory()->for($d)->create();
    $course->update(['template_id' => $own->id]);
    expect($course->fresh()->effectiveTemplate()->id)->toBe($own->id);
    $own->update(['is_archived' => true]);
    expect($course->fresh()->effectiveTemplate()->id)->toBe($default->id);
});

it('has no effective template when the default is archived or missing', function () {
    $d = Department::factory()->create();
    $course = Course::factory()->for($d)->create();
    expect($course->effectiveTemplate())->toBeNull();
    $default = CertificateTemplate::factory()->for($d)->create(['is_archived' => true]);
    $d->update(['default_template_id' => $default->id]);
    expect($course->fresh()->effectiveTemplate())->toBeNull();
});

it('maps percent to the highest matching grade band', function () {
    $d = Department::factory()->create();
    GradeBand::insert([['department_id' => $d->id, 'min_percent' => 90, 'label' => 'A'], ['department_id' => $d->id, 'min_percent' => 75, 'label' => 'B']]);
    expect($d->gradeFor(95))->toBe('A')->and($d->gradeFor(75))->toBe('B')->and($d->gradeFor(50))->toBeNull();
});

it('never updates or deletes template assets', function () {
    $a = TemplateAsset::factory()->create();
    expect(fn () => $a->update(['original_name' => 'x']))->toThrow(LogicException::class)
        ->and(fn () => $a->delete())->toThrow(LogicException::class);
});

it('ignores attempts before a reset', function () {
    $e = Enrollment::factory()->create();
    QuizAttempt::factory()->for($e)->create(['started_at' => now()->subDays(3), 'submitted_at' => now()->subDays(3), 'passed' => true]);
    $e->update(['attempts_reset_at' => now()->subDay()]);
    expect($e->fresh()->firstPassingAttempt())->toBeNull()->and($e->fresh()->currentAttempts()->count())->toBe(0);
});

it('applies the reset cutoff to the eager passing attempt, availability and the learner report', function () {
    $course = Course::factory()->published()->create(['max_attempts' => 1]);
    $e = Enrollment::factory()->for($course)->create(['completed_lessons_at' => now()]);
    Question::factory()->for($course)->trueFalse(true)->create();
    $old = QuizAttempt::factory()->for($e)->create(['started_at' => now()->subDays(3), 'submitted_at' => now()->subDays(3), 'passed' => true, 'percent' => 100]);
    $e->update(['attempts_reset_at' => now()->subDay()]);

    expect(app(QuizAttempts::class)->availability($e->fresh(), now()))
        ->canStart->toBeTrue()->attemptsUsed->toBe(0);

    $row = LearnerReport::forCourse($course)->rows()->first();
    expect($row->passingAttempt)->toBeNull()
        ->and((int) $row->submitted_attempts_count)->toBe(0)
        ->and($row->best_percent)->toBeNull();

    $new = QuizAttempt::factory()->for($e)->create(['started_at' => now(), 'submitted_at' => now(), 'passed' => true, 'percent' => 80]);
    $row = LearnerReport::forCourse($course)->rows()->first();
    expect($row->passingAttempt->id)->toBe($new->id)
        ->and((int) $row->submitted_attempts_count)->toBe(1)
        ->and((int) $row->best_percent)->toBe(80)
        ->and($e->fresh()->firstPassingAttempt()->id)->toBe($new->id)
        ->and($e->fresh()->attempts()->count())->toBe(2)
        ->and($old->fresh())->not->toBeNull();
});

it('builds certificates, templates and assets from factories', function () {
    Storage::fake('local');
    $asset = TemplateAsset::factory()->png()->create(['type' => 'background']);
    Storage::disk('local')->assertExists($asset->path);
    expect(Storage::disk('local')->get($asset->path))->toStartWith("\x89PNG");

    $t = CertificateTemplate::factory()->withVersion(['background_asset_id' => $asset->id])->create(['department_id' => $asset->department_id]);
    $v = $t->latestVersion;
    expect($v->version)->toBe(1)->and($v->background->id)->toBe($asset->id)
        ->and(TemplateElements::validateForPage($v->elements, $v->page_size, $v->orientation, $t->department_id))->toHaveCount(count($v->elements));

    $c = Certificate::factory()->create();
    expect($c->department_id)->toBe($c->course->department_id)
        ->and($c->quizAttempt->enrollment->user_id)->toBe($c->user_id)
        ->and($c->quizAttempt->enrollment->course_id)->toBe($c->course_id)
        ->and($c->verify_code)->toMatch('/^[A-Za-z0-9]{12}$/')
        ->and($c->data_snapshot)->toHaveKeys(TemplateElements::FIELDS)
        ->and($c->isRevoked())->toBeFalse()
        ->and(Certificate::active()->count())->toBe(1)
        ->and($c->quizAttempt->enrollment->activeCertificate->id)->toBe($c->id);

    $c->update(['revoked_at' => now(), 'revoke_reason' => 'Reissued']);
    expect($c->fresh()->isRevoked())->toBeTrue()->and(Certificate::active()->count())->toBe(0)
        ->and($c->quizAttempt->enrollment->fresh()->activeCertificate)->toBeNull()
        ->and($c->quizAttempt->enrollment->certificates()->count())->toBe(1);
});
