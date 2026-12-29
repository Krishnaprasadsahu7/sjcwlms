<?php

namespace Tests\Feature\Access\Matrix;

use App\Models\AppearanceVersion;
use App\Models\Certificate;
use App\Models\CertificateTemplate;
use App\Models\Course;
use App\Models\Department;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\Question;
use App\Models\QuizAttempt;
use App\Models\TemplateAsset;
use App\Models\User;
use App\Support\Certificates\PrincipalSignature;
use App\Support\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

/**
 * One shared world for the permission matrix tests: two departments, each with a published
 * course (video lesson with notes PDF, one question, quiz), one enrolled student with a passed
 * attempt and an issued certificate (PDF file written), a template and an image asset.
 *
 * Build it inside a test (the database must be ready). Actors are addressed by property name.
 */
final class MatrixWorld
{
    public User $superAdmin;

    public User $deptAdminA;

    public User $deptAdminB;

    /** Assigned to courseA. */
    public User $facultyA;

    /** Department A, assigned to no course. */
    public User $facultyAUnassigned;

    /** Assigned to courseB. */
    public User $facultyB;

    /** Home department A, enrolled in courseA, passed, certificate issued. */
    public User $studentA;

    /** Home department B, enrolled in courseB only. */
    public User $studentB;

    public User $pendingStudent;

    /** A classmate of studentA: home department A, enrolled in courseA with their own passed attempt and certificate. */
    public User $studentA2;

    public Enrollment $enrollmentA2;

    public QuizAttempt $attemptA2;

    public Certificate $certificateA2;

    public Department $deptA;

    public Course $courseA;

    public Lesson $lessonA;

    public Question $questionA;

    public Enrollment $enrollmentA;

    public QuizAttempt $attemptA;

    public Certificate $certificateA;

    public CertificateTemplate $templateA;

    public TemplateAsset $assetA;

    public Department $deptB;

    public Course $courseB;

    public Lesson $lessonB;

    public Question $questionB;

    public Enrollment $enrollmentB;

    public QuizAttempt $attemptB;

    public Certificate $certificateB;

    public CertificateTemplate $templateB;

    public TemplateAsset $assetB;

    /** A non-live appearance version, for the restore route. */
    public AppearanceVersion $appearanceVersion;

    public static function build(): static
    {
        Storage::fake('local');
        Storage::fake('public');
        $w = new self;

        $w->superAdmin = User::factory()->superAdmin()->create();
        $w->deptA = Department::factory()->create(['code' => 'AAA']);
        $w->deptB = Department::factory()->create(['code' => 'BBB']);
        $w->deptAdminA = User::factory()->deptAdmin($w->deptA)->create();
        $w->deptAdminB = User::factory()->deptAdmin($w->deptB)->create();
        $w->facultyA = User::factory()->faculty($w->deptA)->create();
        $w->facultyAUnassigned = User::factory()->faculty($w->deptA)->create();
        $w->facultyB = User::factory()->faculty($w->deptB)->create();
        $w->studentA = User::factory()->student()->create(['department_id' => $w->deptA->id, 'roll_number' => 'RA1']);
        $w->studentB = User::factory()->student()->create(['department_id' => $w->deptB->id, 'roll_number' => 'RB1']);
        $w->pendingStudent = User::factory()->student()->pending()->create(['department_id' => $w->deptA->id, 'roll_number' => 'RP1']);

        foreach (['A' => [$w->deptA, $w->facultyA, $w->studentA], 'B' => [$w->deptB, $w->facultyB, $w->studentB]] as $k => [$dept, $faculty, $student]) {
            $course = Course::factory()->for($dept)->published()->create();
            $course->faculty()->attach($faculty);
            $lesson = Lesson::factory()->video()->for($course)->create(['notes_pdf_path' => "lesson-notes/{$k}.pdf"]);
            Storage::disk('local')->put($lesson->notes_pdf_path, "%PDF-1.4 notes {$k}");
            $question = Question::factory()->mcq()->for($course)->create();
            $template = CertificateTemplate::factory()->for($dept)->withVersion()->create();
            $dept->update(['default_template_id' => $template->id]);
            $asset = TemplateAsset::factory()->for($dept)->png()->create();
            $enrollment = Enrollment::factory()->for($student)->for($course)->create([
                'enrolled_at' => now()->subDays(2), 'completed_lessons_at' => now()->subDay(), 'passed_at' => now(),
            ]);
            $attempt = QuizAttempt::factory()->for($enrollment)->create([
                'started_at' => now()->subMinutes(20), 'submitted_at' => now(), 'marks_obtained' => 9, 'marks_total' => 10, 'percent' => 90, 'passed' => true,
            ]);
            $certificate = Certificate::factory()->create([
                'user_id' => $student->id, 'course_id' => $course->id, 'quiz_attempt_id' => $attempt->id,
                'template_version_id' => $template->latestVersion->id,
            ]);
            Storage::disk('local')->put($certificate->pdf_path, "%PDF-1.4 certificate {$k}");

            $w->{"course{$k}"} = $course;
            $w->{"lesson{$k}"} = $lesson;
            $w->{"question{$k}"} = $question;
            $w->{"template{$k}"} = $template;
            $w->{"asset{$k}"} = $asset;
            $w->{"enrollment{$k}"} = $enrollment;
            $w->{"attempt{$k}"} = $attempt;
            $w->{"certificate{$k}"} = $certificate;
        }

        $w->studentA2 = User::factory()->student()->create(['department_id' => $w->deptA->id, 'roll_number' => 'RA2']);
        $w->enrollmentA2 = Enrollment::factory()->for($w->studentA2)->for($w->courseA)->create([
            'enrolled_at' => now()->subDays(2), 'completed_lessons_at' => now()->subDay(), 'passed_at' => now(),
        ]);
        $w->attemptA2 = QuizAttempt::factory()->for($w->enrollmentA2)->create([
            'started_at' => now()->subMinutes(20), 'submitted_at' => now(), 'marks_obtained' => 8, 'marks_total' => 10, 'percent' => 80, 'passed' => true,
        ]);
        $w->certificateA2 = Certificate::factory()->create([
            'user_id' => $w->studentA2->id, 'course_id' => $w->courseA->id, 'quiz_attempt_id' => $w->attemptA2->id,
            'template_version_id' => $w->templateA->latestVersion->id,
        ]);
        Storage::disk('local')->put($w->certificateA2->pdf_path, '%PDF-1.4 certificate A2');

        // The college-wide Principal signature, so its image route has something to serve.
        Storage::disk('local')->put('principal-signature/matrix.png', (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=='));
        Settings::set(PrincipalSignature::KEY, ['path' => 'principal-signature/matrix.png', 'name' => 'Dr Principal', 'title' => 'Principal']);

        $w->appearanceVersion = AppearanceVersion::create(['data' => [], 'published_by' => $w->superAdmin->id]);
        AppearanceVersion::create(['data' => [], 'published_by' => $w->superAdmin->id]);

        return $w;
    }

    /** Act as the named actor ('guest' stays logged out). */
    public function as(string $actor): static
    {
        if ($actor !== 'guest') {
            test()->actingAs($this->{$actor});
        }

        return $this;
    }

    /** Tables whose row counts must not move when a request is denied. */
    private const WATCHED_TABLES = [
        'users', 'departments', 'courses', 'course_faculty', 'lessons', 'questions', 'enrollments', 'quiz_attempts', 'quiz_answers',
        'lesson_progress', 'lesson_quiz_resets', 'certificates', 'certificate_templates', 'certificate_template_versions', 'template_assets', 'grade_bands',
        'settings', 'appearance_versions', 'audit_logs',
    ];

    /** Row counts of the watched tables plus the full attributes of the given models, to compare before and after a denied request. */
    public function snapshot(string ...$props): array
    {
        $snap = ['counts' => []];
        foreach (self::WATCHED_TABLES as $table) {
            $snap['counts'][$table] = DB::table($table)->count();
        }
        foreach ($props as $prop) {
            $snap[$prop] = $this->{$prop}->newQuery()->whereKey($this->{$prop}->getKey())->first()?->getAttributes();
        }

        return $snap;
    }

    /** Send the request as the already-chosen actor. */
    public static function send(string $method, string $url, array $payload = []): TestResponse
    {
        return test()->call($method, $url, $payload);
    }

    /** allow: 2xx, 422 or a redirect that is not to /login. deny: 403 or 404. */
    public static function assertOutcome(TestResponse $response, string $expected, string $label): void
    {
        $status = $response->getStatusCode();
        if ($expected === 'allow') {
            $location = (string) $response->headers->get('Location');
            // 422 after the gate: authorised, then refused for state or input (e.g. publishing a published course).
            $ok = $status === 422 || ($status >= 200 && $status < 300) || ($status >= 300 && $status < 400 && parse_url($location, PHP_URL_PATH) !== '/login');
            expect($ok)->toBeTrue("{$label}: expected allow, got {$status} {$location}");
        } else {
            expect(in_array($status, [403, 404], true))->toBeTrue("{$label}: expected deny (403/404), got {$status}");
        }
    }

    /**
     * Run one request per actor against one world, each inside a savepoint that is rolled back, so an
     * allowed write cannot change what the next actor sees. Returns the list of mismatches.
     *
     * @param  array<string, string>  $expectations  actor => allow|deny
     * @param  list<string>  $watched  World property names whose rows must not change on a denied write
     * @return list<string>
     */
    public function run(string $method, string $label, callable $url, array $expectations, array $payload, array $watched = []): array
    {
        $failures = [];
        foreach ($expectations as $actor => $expected) {
            DB::beginTransaction();
            $before = $expected === 'deny' ? $this->snapshot(...$watched) : null;
            $this->as($actor);
            $response = MatrixWorld::send($method, $url(), $payload);
            $status = $response->getStatusCode();
            $location = (string) $response->headers->get('Location');
            if ($expected === 'allow') {
                // 422 after the gate: authorised, then refused for state or input (e.g. publishing a published course).
                $ok = $status === 422 || ($status >= 200 && $status < 300) || ($status >= 300 && $status < 400 && parse_url($location, PHP_URL_PATH) !== '/login');
            } else {
                $ok = in_array($status, [403, 404], true);
            }
            $ok || $failures[] = "{$actor} {$method} {$label}: expected {$expected}, got {$status} {$location}";
            if ($expected === 'deny' && $this->snapshot(...$watched) != $before) {
                $failures[] = "{$actor} {$method} {$label}: denied but data changed";
            }
            DB::rollBack();
            auth()->logout();
        }

        return $failures;
    }
}
