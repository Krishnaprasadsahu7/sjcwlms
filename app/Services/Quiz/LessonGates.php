<?php

namespace App\Services\Quiz;

use App\Models\Enrollment;
use App\Models\Lesson;
use Illuminate\Support\Collection;

/**
 * The two lesson quiz switches, read live for one enrolment. "Passed" means a passing,
 * submitted attempt since the last enrolment reset and the last reset of that lesson quiz.
 * A lesson the student already completed is never locked, so a gate switched on late
 * never locks finished work.
 */
class LessonGates
{
    /**
     * The gating lesson the student must pass before opening $target: the first lesson in
     * course order with "must pass to move on" on, a quiz, and no pass. Null when nothing
     * before $target blocks it, or when $target was already completed.
     */
    public function blockingLesson(Enrollment $e, Lesson $target): ?Lesson
    {
        if ($e->progressFor($target)?->completed_at !== null) {
            return null;
        }
        $blocker = $this->firstUnpassedGate($e);
        if ($blocker === null) {
            return null;
        }

        return $this->isBefore($blocker, $target) ? $blocker : null;
    }

    /**
     * Every lesson of the course that is locked for the student, with the gating lesson that locks it.
     *
     * @return array<int, Lesson> lesson id => gating lesson
     */
    public function locks(Enrollment $e): array
    {
        $blocker = $this->firstUnpassedGate($e);
        if ($blocker === null) {
            return [];
        }
        $completed = $e->progress()->whereNotNull('completed_at')->pluck('lesson_id')->map(fn ($id) => (int) $id)->all();

        $locks = [];
        foreach ($e->course->lessons()->get() as $lesson) {
            if ($this->isBefore($blocker, $lesson) && ! in_array((int) $lesson->id, $completed, true)) {
                $locks[$lesson->id] = $blocker;
            }
        }

        return $locks;
    }

    /** The first gating lesson in course order whose quiz the student has not passed, if any. */
    public function firstUnpassedGate(Enrollment $e): ?Lesson
    {
        return $this->withQuiz($e, 'quiz_gates_next')->first(fn (Lesson $l) => ! $this->passed($e, $l));
    }

    /** Every gating lesson quiz is passed. */
    public function allGatesPassed(Enrollment $e): bool
    {
        return $this->firstUnpassedGate($e) === null;
    }

    /** The first lesson needed for the certificate whose quiz the student has not passed, if any. */
    public function firstUnpassedForCertificate(Enrollment $e): ?Lesson
    {
        return $this->withQuiz($e, 'quiz_required_for_certificate')->first(fn (Lesson $l) => ! $this->passed($e, $l));
    }

    /** Every lesson quiz needed for the certificate is passed. */
    public function certificateQuizzesPassed(Enrollment $e): bool
    {
        return $this->firstUnpassedForCertificate($e) === null;
    }

    /**
     * The lessons whose quiz the certificate needs (switch on and a quiz), in course order.
     *
     * @return Collection<int, Lesson>
     */
    public function certificateLessons(Enrollment $e): Collection
    {
        return $this->withQuiz($e, 'quiz_required_for_certificate');
    }

    /** Whether the student has passed this lesson's quiz. */
    public function passed(Enrollment $e, Lesson $l): bool
    {
        return $e->lessonAttempts($l)->where('passed', true)->whereNotNull('submitted_at')->exists();
    }

    /**
     * The course's lessons with the switch on and a quiz, in course order.
     *
     * @return Collection<int, Lesson>
     */
    private function withQuiz(Enrollment $e, string $switch): Collection
    {
        return Lesson::query()->where('course_id', $e->course_id)->where($switch, true)
            ->whereHas('questions')->orderBy('position')->orderBy('id')->get();
    }

    private function isBefore(Lesson $a, Lesson $b): bool
    {
        return [(int) $a->position, (int) $a->id] < [(int) $b->position, (int) $b->id];
    }
}
