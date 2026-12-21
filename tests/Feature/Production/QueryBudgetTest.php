<?php

use App\Models\Certificate;
use App\Models\CertificateTemplate;
use App\Models\Course;
use App\Models\Department;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\Question;
use App\Models\User;
use App\Services\Quiz\QuizAttempts;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

it('saves a heartbeat in at most 13 queries', function () {
    $this->travelTo(Carbon::parse('2026-12-21 10:00'));
    $course = Course::factory()->published()->create();
    $lesson = Lesson::factory()->for($course)->video(600)->create();
    $student = User::factory()->create();
    $enrollment = Enrollment::factory()->for($student)->for($course)->create();
    LessonProgress::factory()->create([
        'lesson_id' => $lesson->id, 'enrollment_id' => $enrollment->id,
        'watched_intervals' => [], 'last_heartbeat_at' => now()->subSeconds(15),
    ]);

    $this->actingAs($student);
    DB::enableQueryLog();
    $this->postJson(route('student.lessons.progress', $lesson), ['intervals' => [[0, 15]]])
        ->assertOk()->assertJsonPath('percent', 2);
    $count = count(DB::getQueryLog());
    DB::disableQueryLog();

    // Measured: 11 queries; the limit is that plus 2.
    expect($count)->toBeLessThanOrEqual(13);
});

it('submits a passing quiz and issues the certificate in under 2 s and 64 MB extra memory', function () {
    Storage::fake('local');
    config(['certificates.compress' => false]);
    $dept = Department::factory()->create(['code' => 'BUDG']);
    $template = CertificateTemplate::factory()->for($dept)->withVersion()->create();
    $dept->update(['default_template_id' => $template->id]);
    $course = Course::factory()->for($dept)->published()->create(['pass_percent' => 60]);
    $answers = [];
    foreach (range(1, 5) as $i) {
        $q = Question::factory()->for($course)->mcq(['Right' => true, 'Wrong' => false])->create(['position' => $i]);
        $answers[$q->id] = [$q->options()->where('is_correct', true)->value('id')];
    }
    $svc = app(QuizAttempts::class);
    $enroll = fn () => Enrollment::factory()->for(User::factory()->create())->for($course)->create(['completed_lessons_at' => now()]);

    // The very first PDF on a host builds mPDF's font cache (about 2 s extra, once); that is not what is measured here.
    $svc->submit($svc->start($enroll(), now()), $answers, now());

    $attempt = $svc->start($enroll(), now());

    gc_collect_cycles();
    memory_reset_peak_usage();
    $memoryBefore = memory_get_usage();
    $started = hrtime(true);
    $svc->submit($attempt, $answers, now());
    $seconds = (hrtime(true) - $started) / 1e9;
    $extraMb = (memory_get_peak_usage() - $memoryBefore) / 1048576;

    expect(Certificate::count())->toBe(2)
        ->and($seconds)->toBeLessThan(2.0)
        ->and($extraMb)->toBeLessThan(64.0);
})->group('slow');
