<?php

use App\Console\Commands\LoadFixture;
use App\Models\Certificate;
use App\Models\Course;
use App\Models\Department;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\Question;
use App\Models\QuizAttempt;
use App\Models\User;
use App\Services\Quiz\QuizAttempts;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** Row counts of every table the fixture writes to (or that its use writes to). */
function fixtureCounts(): array
{
    return collect([
        'departments', 'users', 'courses', 'lessons', 'questions', 'question_options', 'enrollments', 'lesson_progress',
        'quiz_attempts', 'quiz_answers', 'certificates', 'certificate_templates', 'certificate_template_versions',
        'certificate_sequences', 'audit_logs', 'sessions', 'jobs',
    ])->mapWithKeys(fn ($t) => [$t => DB::table($t)->count()])->all();
}

afterEach(fn () => @unlink(LoadFixture::jsonPath()));

it('refuses to create the fixture outside a *_load database or in production', function () {
    $before = fixtureCounts();

    // Test database name does not end in _load and the allowance is off.
    $this->artisan('lms:load-fixture', ['action' => 'create', '--students' => 2])->assertFailed();

    // Even with the test allowance on, production is refused.
    config(['lms.load_fixture_allow' => true]);
    $this->app['env'] = 'production';
    $this->artisan('lms:load-fixture', ['action' => 'create', '--students' => 2])->assertFailed();
    $this->artisan('lms:load-fixture', ['action' => 'remove'])->assertFailed();

    expect(fixtureCounts())->toBe($before)->and(is_file(LoadFixture::jsonPath()))->toBeFalse();
});

it('removes exactly what it created', function () {
    Storage::fake('local');
    config(['lms.load_fixture_allow' => true, 'certificates.compress' => false, 'mail.default' => 'array']);

    // Pre-existing data that must survive.
    User::factory()->count(2)->create();
    Lesson::factory()->create();
    $before = fixtureCounts();

    $this->artisan('lms:load-fixture', ['action' => 'create', '--students' => 3])->assertSuccessful();

    $fixture = json_decode(file_get_contents(LoadFixture::jsonPath()), true);
    expect($fixture['emails'])->toHaveCount(3)
        ->and($fixture['password'])->toBe('LoadTest-Pass-1')
        ->and($fixture['answers'])->toHaveCount(5)
        ->and(Department::where('code', 'LOADTEST')->exists())->toBeTrue()
        ->and(Enrollment::count())->toBe($before['enrollments'] + 3)
        ->and(LessonProgress::count())->toBe($before['lesson_progress'] + 3)
        ->and(Question::where('course_id', Course::where('slug', 'loadtest-course')->value('id'))->count())->toBe(5);

    // A passing submit by one fixture student issues a certificate (and a PDF), which remove must delete too.
    $student = User::where('email', $fixture['emails'][0])->firstOrFail();
    $enrollment = Enrollment::where('user_id', $student->id)->firstOrFail();
    $svc = app(QuizAttempts::class);
    $attempt = $svc->start($enrollment, now());
    $svc->submit($attempt, $fixture['answers'], now());
    $certificate = Certificate::sole();
    Storage::disk('local')->assertExists($certificate->pdf_path);
    expect(QuizAttempt::count())->toBe(1);

    // Leftovers of use: a session and a queued certificate mail.
    DB::table('sessions')->insert(['id' => 'loadtest-session', 'user_id' => $student->id, 'payload' => '', 'last_activity' => time()]);
    DB::table('jobs')->insert(['queue' => 'default', 'payload' => '{"displayName":"App\\\\Notifications\\\\CertificateIssued"}', 'attempts' => 0, 'available_at' => time(), 'created_at' => time()]);

    $this->artisan('lms:load-fixture', ['action' => 'remove'])->assertSuccessful();

    expect(fixtureCounts())->toBe($before)
        ->and(is_file(LoadFixture::jsonPath()))->toBeFalse();
    Storage::disk('local')->assertMissing($certificate->pdf_path);
});

it('refuses to create unless the mailer is log or array', function () {
    config(['lms.load_fixture_allow' => true, 'mail.default' => 'smtp']);
    $before = fixtureCounts();

    $this->artisan('lms:load-fixture', ['action' => 'create', '--students' => 1])
        ->expectsOutputToContain('MAIL_MAILER=log')->assertFailed();

    expect(fixtureCounts())->toBe($before)->and(is_file(LoadFixture::jsonPath()))->toBeFalse();
});

it('refuses to create twice', function () {
    config(['lms.load_fixture_allow' => true, 'mail.default' => 'array']);
    $this->artisan('lms:load-fixture', ['action' => 'create', '--students' => 1])->assertSuccessful();
    $this->artisan('lms:load-fixture', ['action' => 'create', '--students' => 1])->assertFailed();
    $this->artisan('lms:load-fixture', ['action' => 'remove'])->assertSuccessful();
});
