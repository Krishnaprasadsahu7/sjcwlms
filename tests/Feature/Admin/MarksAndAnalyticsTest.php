<?php

use App\Models\AuditLog;
use App\Models\Certificate;
use App\Models\Course;
use App\Models\Department;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\Question;
use App\Models\QuizAnswer;
use App\Models\QuizAttempt;
use App\Models\User;
use PhpOffice\PhpSpreadsheet\IOFactory;

beforeEach(function () {
    $this->dept = Department::factory()->create(['code' => 'MKS']);
    $this->admin = User::factory()->deptAdmin($this->dept)->create();
    $this->course = Course::factory()->for($this->dept)->published()->create(['title' => 'Cell Biology']);
    $this->l1 = Lesson::factory()->textOnly()->for($this->course)->create(['position' => 1, 'title' => 'Cells']);
    $this->l2 = Lesson::factory()->textOnly()->for($this->course)->create(['position' => 2, 'title' => 'Reading only']);
    $this->l3 = Lesson::factory()->textOnly()->for($this->course)->create(['position' => 3, 'title' => 'Tissues']);
    $this->q1 = Question::factory()->inLesson($this->l1)->trueFalse(true)->create(['text' => 'Cells are alive?']);
    $this->q3 = Question::factory()->inLesson($this->l3)->trueFalse(true)->create(['text' => 'Bone is a tissue?']);
    $this->qf = Question::factory()->for($this->course)->trueFalse(true)->create(['text' => 'Final question?']);

    $this->asha = User::factory()->create(['name' => 'Asha Rao', 'roll_number' => '23CS101']);
    $this->ravi = User::factory()->create(['name' => 'Ravi Kumar', 'roll_number' => '23CS102']);
    $this->ea = Enrollment::factory()->for($this->asha)->for($this->course)->create();
    $this->er = Enrollment::factory()->for($this->ravi)->for($this->course)->create();

    $this->attempt = function (Enrollment $e, ?Lesson $l, int $got, int $of, bool $passed, string $at) {
        return QuizAttempt::factory()->for($e)->create([
            'lesson_id' => $l?->id, 'marks_obtained' => $got, 'marks_total' => $of, 'percent' => intdiv($got * 100, $of),
            'passed' => $passed, 'started_at' => $at, 'submitted_at' => $at,
        ]);
    };
});

it('shows each student\'s best mark per quiz with links to the answers, and the certificate score', function () {
    ($this->attempt)($this->ea, $this->l1, 6, 10, true, '2026-12-01 10:00');
    $best = ($this->attempt)($this->ea, $this->l1, 9, 10, true, '2026-12-01 11:00');
    ($this->attempt)($this->ea, $this->l3, 4, 4, true, '2026-12-02 10:00');
    $final = ($this->attempt)($this->ea, null, 8, 10, true, '2026-12-03 10:00');
    ($this->attempt)($this->er, $this->l1, 2, 10, false, '2026-12-01 10:00');

    $this->actingAs($this->admin)->get(route('admin.courses.marks', $this->course))->assertOk()
        ->assertSeeInOrder(['L1 · Cells', 'L3 · Tissues', 'Final quiz', 'Certificate score'])
        ->assertDontSee('Reading only')
        ->assertSee('9/10')->assertDontSee('6/10')
        ->assertSee(route('admin.quiz-attempts.show', $best))->assertSee(route('admin.quiz-attempts.show', $final))
        // 30 × (90% + 100%) / 2 = 28.5, + 70 × 80% = 56 → 84.5
        ->assertSee('84.5 out of 100')->assertSee('so far')
        ->assertSee('2/10')->assertSee('not passed')
        ->assertSee('Not yet')
        ->assertSee(route('admin.courses.marks.student', [$this->course, $this->ea]));
});

it('shows the issued certificate and its stored score', function () {
    $final = ($this->attempt)($this->ea, null, 8, 10, true, '2026-12-03 10:00');
    $c = Certificate::factory()->create(['user_id' => $this->asha->id, 'course_id' => $this->course->id, 'quiz_attempt_id' => $final->id,
        'enrollment_id' => $this->ea->id, 'number' => 'MKS-2026-000007',
        'data_snapshot' => ['score_marks' => '77 out of 100', 'score_percent' => '77%', 'grade' => 'B']]);

    $this->actingAs($this->admin)->get(route('admin.courses.marks', $this->course))->assertOk()
        ->assertSee('77 out of 100')->assertSee('Issued')->assertSee('MKS-2026-000007');
    $this->actingAs($this->admin)->get(route('admin.courses.marks.student', [$this->course, $this->ea]))->assertOk()
        ->assertSee('MKS-2026-000007')->assertSee('77 out of 100 (77%)')->assertSee(route('admin.certificates.show', $c));
});

it('leaves out attempts cleared by a reset', function () {
    ($this->attempt)($this->ea, $this->l1, 9, 10, true, '2026-12-01 10:00');
    $this->ea->forceFill(['attempts_reset_at' => '2026-12-05 00:00'])->save();
    ($this->attempt)($this->ea, $this->l1, 5, 10, true, '2026-12-06 10:00');

    $this->actingAs($this->admin)->get(route('admin.courses.marks', $this->course))->assertOk()
        ->assertSee('5/10')->assertDontSee('9/10');
    // The report card still lists the old attempt, marked as reset.
    $this->actingAs($this->admin)->get(route('admin.courses.marks.student', [$this->course, $this->ea]))->assertOk()
        ->assertSee('9/10')->assertSee('5/10')->assertSee('Reset');
});

it('searches by name, email or roll number', function () {
    $this->actingAs($this->admin)->get(route('admin.courses.marks', [$this->course, 'q' => '23CS102']))->assertOk()
        ->assertSee('Ravi Kumar')->assertDontSee('Asha Rao');
});

it('downloads the marks sheet as Excel and audits it', function () {
    ($this->attempt)($this->ea, $this->l1, 9, 10, true, '2026-12-01 10:00');
    ($this->attempt)($this->er, $this->l1, 2, 10, false, '2026-12-01 10:00');

    $response = $this->actingAs($this->admin)->get(route('admin.courses.marks.export', $this->course));
    $response->assertOk();
    $file = tempnam(sys_get_temp_dir(), 'marks');
    file_put_contents($file, $response->streamedContent());
    $rows = IOFactory::load($file)->getActiveSheet()->toArray();
    unlink($file);

    expect($rows[0])->toBe(['Student', 'Roll number', 'Email', 'Cells', 'Tissues', 'Final quiz', 'Certificate score', 'Certificate'])
        ->and($rows[1][0])->toBe('Asha Rao')->and($rows[1][3])->toBe('9/10 (90%)')->and($rows[1][6])->toBe('90 out of 100 (so far)')
        ->and($rows[2][3])->toBe('2/10 (20%) not passed')->and($rows[2][7])->toBe('Not yet')
        ->and(AuditLog::where('action', 'marks.exported')->count())->toBe(1);
});

it('shows a report card with every lesson, its attempts and the final quiz', function () {
    LessonProgress::factory()->create(['enrollment_id' => $this->ea->id, 'lesson_id' => $this->l1->id, 'completed_at' => now()]);
    $a = ($this->attempt)($this->ea, $this->l1, 7, 10, true, '2026-12-01 10:00');

    $this->actingAs($this->admin)->get(route('admin.courses.marks.student', [$this->course, $this->ea]))->assertOk()
        ->assertSee('Asha Rao')->assertSee('23CS101')
        ->assertSeeInOrder(['Lesson 1 · Cells', 'Completed', '7/10', 'View answers', 'Lesson 2 · Reading only', 'No quiz in this lesson', 'Lesson 3 · Tissues', 'Not attempted yet', 'Final quiz'])
        ->assertSee(route('admin.quiz-attempts.show', $a));
});

it('refuses a report card for an enrolment in another course', function () {
    $other = Enrollment::factory()->create();
    $this->actingAs($this->admin)->get(route('admin.courses.marks.student', [$this->course, $other]))->assertNotFound();
});

it('lets the course faculty in and keeps other departments and students out', function () {
    $faculty = User::factory()->faculty($this->dept)->create();
    $this->course->faculty()->attach($faculty);
    $outsider = User::factory()->deptAdmin(Department::factory()->create())->create();

    foreach (['admin.courses.marks', 'admin.courses.analytics', 'admin.courses.marks.export'] as $name) {
        $this->actingAs($faculty)->get(route($name, $this->course))->assertOk();
        $this->actingAs($outsider)->get(route($name, $this->course))->assertForbidden();
        $this->actingAs($this->asha)->get(route($name, $this->course))->assertForbidden();
    }
    $this->actingAs($outsider)->get(route('admin.courses.marks.student', [$this->course, $this->ea]))->assertForbidden();
});

it('shows course analytics: quiz pass rates, lesson progress, hardest questions and the score spread', function () {
    // Lesson 1 quiz: Asha fails then passes (2 attempts), Ravi fails once.
    $a1 = ($this->attempt)($this->ea, $this->l1, 4, 10, false, '2026-12-01 10:00');
    $a2 = ($this->attempt)($this->ea, $this->l1, 8, 10, true, '2026-12-01 11:00');
    $r1 = ($this->attempt)($this->er, $this->l1, 2, 10, false, '2026-12-01 10:00');
    foreach ([[$a1, false], [$a2, false], [$r1, false]] as [$att, $ok]) {
        QuizAnswer::factory()->create(['quiz_attempt_id' => $att->id, 'question_id' => $this->q1->id, 'is_correct' => $ok]);
    }
    LessonProgress::factory()->create(['enrollment_id' => $this->ea->id, 'lesson_id' => $this->l1->id, 'completed_at' => now()]);
    LessonProgress::factory()->create(['enrollment_id' => $this->er->id, 'lesson_id' => $this->l1->id, 'completed_at' => now()]);
    $this->ea->forceFill(['passed_at' => now(), 'completed_lessons_at' => now()])->save();
    $final = ($this->attempt)($this->ea, null, 9, 10, true, '2026-12-03 10:00');
    Certificate::factory()->create(['user_id' => $this->asha->id, 'course_id' => $this->course->id, 'quiz_attempt_id' => $final->id,
        'enrollment_id' => $this->ea->id, 'data_snapshot' => ['score_marks' => '85 out of 100', 'score_percent' => '85%', 'grade' => 'A']]);

    $this->actingAs($this->admin)->get(route('admin.courses.analytics', $this->course))->assertOk()
        ->assertSeeInOrder(['>2</span>', '>Learners</span>', '>1</span>', '>Finished all lessons</span>', '>1</span>', '>Passed the course</span>', '>1</span>', '>Certificates issued</span>', '>85%</span>', '>Average certificate score</span>'], false)
        // Lesson 1: 2 attempted, 1 passed, 50%, average best (80 + 20) / 2 = 50%, 2 attempts to pass.
        ->assertSeeInOrder(['L1 · Cells', '2', '1', '50%', '50%', '2'])
        ->assertSeeInOrder(['L3 · Tissues', '0', '0', '—'])
        ->assertSeeInOrder(['Final quiz', '1', '1', '100%', '90%', '1'])
        ->assertSeeInOrder(['L1 · Cells', '2 completed · 1 passed quiz', 'L2 · Reading only', '0 completed'])
        ->assertSeeInOrder(['Hardest questions', 'Cells are alive?', 'Cells', '3', '100%'])
        ->assertSeeInOrder(['80–89', '1']);
});

it('shows empty states on a course with no learners', function () {
    $empty = Course::factory()->for($this->dept)->create();
    $this->actingAs($this->admin)->get(route('admin.courses.marks', $empty))->assertOk()->assertSee('No learners yet');
    $this->actingAs($this->admin)->get(route('admin.courses.analytics', $empty))->assertOk()->assertSee('No quizzes yet')->assertSee('Not enough answers yet');
});
