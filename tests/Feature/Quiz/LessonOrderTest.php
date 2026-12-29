<?php

use App\Models\Course;
use App\Models\Department;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\Question;
use App\Models\QuizAttempt;
use App\Models\User;
use App\Services\Quiz\LessonGates;
use App\Services\Quiz\QuizAttempts;
use App\Services\Quiz\QuizDefinition;
use App\Services\WatchTracker;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    Mail::fake();
    Notification::fake();
    $this->travelTo(Carbon::parse('2026-12-29 10:00'));

    $this->dept = Department::factory()->create(['code' => 'ORDR']);
    $this->course = Course::factory()->for($this->dept)->published()->create(['pass_percent' => 50]);
    $this->l1 = Lesson::factory()->textOnly()->for($this->course)->create(['position' => 1, 'title' => 'L1']);
    $this->l2 = Lesson::factory()->textOnly()->for($this->course)->create(['position' => 2, 'title' => 'L2']);
    $this->l3 = Lesson::factory()->textOnly()->for($this->course)->create(['position' => 3, 'title' => 'L3']);
    Question::factory()->for($this->course)->trueFalse(true)->create(['position' => 1]);
    $this->student = User::factory()->create();
    $this->enrollment = Enrollment::factory()->for($this->student)->for($this->course)->create();
    $this->svc = app(QuizAttempts::class);
    $this->gates = app(LessonGates::class);

    $this->e = fn () => $this->enrollment->fresh();
    $this->as = fn () => $this->actingAs($this->student);
    // Two true/false questions of one mark each: one right is 50%, both right 100%.
    $this->addQuiz = function (Lesson $l, ?int $passPercent = null, array $extra = []): void {
        Question::factory()->inLesson($l)->trueFalse(true)->create(['position' => 1]);
        Question::factory()->inLesson($l)->trueFalse(true)->create(['position' => 2]);
        $l->update(['quiz_pass_percent' => $passPercent] + $extra);
    };
    $this->takeLesson = function (Lesson $l, int $right): QuizAttempt {
        $a = $this->svc->start(($this->e)(), now(), QuizDefinition::forLesson($l->fresh()));
        $answers = [];
        foreach ($a->questions_snapshot as $i => $q) {
            $answers[$q['id']] = [collect($q['options'])->firstWhere('text', $i < $right ? 'True' : 'False')['id']];
        }

        return $this->svc->submit($a, $answers, now());
    };
    $this->read = fn (Lesson $l) => ($this->as)()->post(route('student.lessons.read', $l));
    $this->assertLocked = function (Lesson $l, string $message) {
        ($this->as)()->get(route('student.lessons.show', $l))
            ->assertRedirect(route('student.courses.show', $this->course))
            ->assertSessionHas('status', $message);
    };
});

it('locks a lesson until the one before it is finished', function () {
    ($this->assertLocked)($this->l2, 'Finish “L1” to unlock this lesson.');
    ($this->read)($this->l2)->assertRedirect(route('student.courses.show', $this->course));
    ($this->as)()->postJson(route('student.lessons.progress', $this->l2), ['intervals' => [[0, 10]]])
        ->assertStatus(423)->assertJson(['message' => 'Finish “L1” to unlock this lesson.']);

    ($this->read)($this->l1)->assertRedirect(route('student.lessons.show', $this->l1));
    ($this->as)()->get(route('student.lessons.show', $this->l2))->assertOk();
    ($this->assertLocked)($this->l3, 'Finish “L2” to unlock this lesson.');
});

it('keeps the next lesson locked until the lesson quiz is passed at the lesson pass mark', function () {
    ($this->addQuiz)($this->l1, passPercent: 100);
    ($this->read)($this->l1);
    ($this->assertLocked)($this->l2, 'Pass the quiz in “L1” to unlock this lesson.');

    $failed = ($this->takeLesson)($this->l1, 1);
    expect($failed->passed)->toBeFalse()->and((float) $failed->percent)->toBe(50.0);
    ($this->assertLocked)($this->l2, 'Pass the quiz in “L1” to unlock this lesson.');

    expect(($this->takeLesson)($this->l1, 2)->passed)->toBeTrue();
    ($this->as)()->get(route('student.lessons.show', $this->l2))->assertOk();
});

it('uses the course pass mark when the lesson quiz has none', function () {
    $this->course->update(['pass_percent' => 60]);
    ($this->addQuiz)($this->l1);
    ($this->read)($this->l1);

    expect(($this->takeLesson)($this->l1, 1)->passed)->toBeFalse();
    ($this->assertLocked)($this->l2, 'Pass the quiz in “L1” to unlock this lesson.');

    expect(($this->takeLesson)($this->l1, 2)->passed)->toBeTrue();
    ($this->as)()->get(route('student.lessons.show', $this->l2))->assertOk();
});

it('needs only completion for a lesson with no questions', function () {
    ($this->read)($this->l1);
    ($this->read)($this->l2);
    ($this->as)()->get(route('student.lessons.show', $this->l3))->assertOk();
    expect($this->gates->locks(($this->e)()))->toBe([]);
});

it('keeps a lesson open that the student already completed, even behind an unpassed quiz', function () {
    // A student already part-way through when strict order arrived.
    foreach ([$this->l1, $this->l2, $this->l3] as $l) {
        LessonProgress::create(['enrollment_id' => $this->enrollment->id, 'lesson_id' => $l->id, 'watched_intervals' => [], 'completed_at' => now()]);
    }
    ($this->addQuiz)($this->l1);

    ($this->as)()->get(route('student.lessons.show', $this->l3))->assertOk();
    expect($this->gates->blockingLesson(($this->e)(), $this->l3))->toBeNull()
        ->and($this->gates->firstNotDone(($this->e)())?->id)->toBe($this->l1->id);
});

it('waits for every lesson quiz before completing the course, whatever the old switch columns say', function () {
    ($this->addQuiz)($this->l2, extra: ['quiz_gates_next' => false, 'quiz_required_for_certificate' => false]);
    ($this->read)($this->l1);
    ($this->read)($this->l2);
    ($this->read)($this->l3);
    // L2's quiz blocks L3, so marking it read was refused.
    expect(LessonProgress::where('lesson_id', $this->l3->id)->exists())->toBeFalse();

    // Even with every lesson completed, completion waits for the quiz.
    LessonProgress::create(['enrollment_id' => $this->enrollment->id, 'lesson_id' => $this->l3->id, 'watched_intervals' => [], 'completed_at' => now()]);
    app(WatchTracker::class)->refreshCourseCompletion(($this->e)());
    expect(($this->e)()->completed_lessons_at)->toBeNull()
        ->and($this->gates->allGatesPassed(($this->e)()))->toBeFalse()
        ->and($this->gates->firstUnpassedForCertificate(($this->e)())?->id)->toBe($this->l2->id);

    ($this->takeLesson)($this->l2, 2);
    app(WatchTracker::class)->refreshCourseCompletion(($this->e)());
    expect(($this->e)()->completed_lessons_at)->not->toBeNull();
});

it('refuses the course final quiz until every lesson is done', function () {
    ($this->addQuiz)($this->l1);
    $reason = fn () => $this->svc->availability(($this->e)(), now())->reason;

    expect($reason())->toBe('lessons_incomplete');
    ($this->read)($this->l1);
    expect($reason())->toBe('lesson_quiz_required')
        ->and($this->svc->availability(($this->e)(), now())->message())->toBe('Pass the quiz in “L1” to unlock the course quiz.');
    ($this->takeLesson)($this->l1, 2);
    ($this->read)($this->l2);
    expect($reason())->toBe('lessons_incomplete');
    ($this->read)($this->l3);
    expect($this->svc->availability(($this->e)(), now())->canStart)->toBeTrue();
});

it('keeps the next lesson locked once attempts run out, and opens it after an admin reset and a pass', function () {
    $admin = User::factory()->deptAdmin($this->dept)->create();
    ($this->addQuiz)($this->l1, extra: ['quiz_max_attempts' => 1]);
    ($this->read)($this->l1);
    ($this->takeLesson)($this->l1, 0);
    expect($this->svc->availability(($this->e)(), now(), QuizDefinition::forLesson($this->l1->fresh()))->reason)->toBe('max_attempts');
    ($this->assertLocked)($this->l2, 'Pass the quiz in “L1” to unlock this lesson.');

    $this->travel(1)->minutes();
    $this->actingAs($admin)->post(route('admin.lessons.quiz.reset', [$this->l1, $this->enrollment]))->assertRedirect();
    expect(($this->takeLesson)($this->l1, 2)->passed)->toBeTrue();
    ($this->as)()->get(route('student.lessons.show', $this->l2))->assertOk();
});

it('moves the lock when lessons are reordered', function () {
    $admin = User::factory()->deptAdmin($this->dept)->create();
    ($this->read)($this->l1);
    ($this->assertLocked)($this->l3, 'Finish “L2” to unlock this lesson.');

    $this->actingAs($admin)->post(route('admin.courses.lessons.reorder', $this->course), ['lesson_ids' => [$this->l1->id, $this->l3->id, $this->l2->id]])->assertRedirect();
    ($this->as)()->get(route('student.lessons.show', $this->l3))->assertOk();
    ($this->assertLocked)($this->l2, 'Finish “L3” to unlock this lesson.');
});

it('shows the order rule on the admin lesson quiz page instead of the old switches', function () {
    $admin = User::factory()->deptAdmin($this->dept)->create();
    ($this->addQuiz)($this->l1);

    $this->actingAs($admin)->get(route('admin.lessons.quiz.edit', $this->l1))->assertOk()
        ->assertSee('Students must pass this quiz to open the next lesson.')
        ->assertDontSee('Must pass to move on')
        ->assertDontSee('Needed for the certificate')
        ->assertDontSee('Must pass for the certificate');
});
