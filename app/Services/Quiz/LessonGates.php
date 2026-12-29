<?php

namespace App\Services\Quiz;

use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\QuizAttempt;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Strict lesson order, read live for one enrolment: a lesson opens once every earlier lesson is
 * done, meaning completed and, when it has quiz questions, its quiz passed. "Passed" means a
 * passing, submitted attempt since the last enrolment reset and the last reset of that lesson quiz.
 * A lesson the student already completed is never locked, so students part-way through a course
 * when a quiz is added never lose finished work. The lessons.quiz_gates_next and
 * lessons.quiz_required_for_certificate columns are no longer read: every lesson quiz counts.
 */
class LessonGates
{
    /**
     * The first lesson in course order that is not done: not completed, or with a quiz the student
     * has not passed. Null when every lesson is done.
     */
    public function firstNotDone(Enrollment $e): ?Lesson
    {
        return $this->firstNotDoneOf($e, $this->lessons($e));
    }

    /**
     * The lesson the student must finish (or whose quiz they must pass) before opening $target:
     * the first lesson not done, when it comes before $target. Null when nothing before $target
     * blocks it, or when $target was already completed.
     */
    public function blockingLesson(Enrollment $e, Lesson $target): ?Lesson
    {
        if ($e->progressFor($target)?->completed_at !== null) {
            return null;
        }
        // Only the lessons before $target can block it: the first lesson costs no more queries.
        $before = $this->lessonsQuery($e)->where(fn ($q) => $q->where('position', '<', (int) $target->position)
            ->orWhere(fn ($q) => $q->where('position', (int) $target->position)->where('id', '<', (int) $target->id)))->get();

        return $this->firstNotDoneOf($e, $before);
    }

    /**
     * Every lesson of the course that is locked for the student, with the lesson that locks it.
     *
     * @return array<int, Lesson> lesson id => blocking lesson
     */
    public function locks(Enrollment $e): array
    {
        $lessons = $this->lessons($e);
        $completed = $this->completedIds($e);
        $blocker = $this->firstNotDoneOf($e, $lessons, $completed);
        if ($blocker === null) {
            return [];
        }

        $locks = [];
        foreach ($lessons as $lesson) {
            if ($this->isBefore($blocker, $lesson) && ! in_array((int) $lesson->id, $completed, true)) {
                $locks[$lesson->id] = $blocker;
            }
        }

        return $locks;
    }

    /** The first lesson in course order with a quiz the student has not passed, if any. */
    public function firstUnpassedGate(Enrollment $e): ?Lesson
    {
        $withQuiz = $this->withQuiz($e);
        $passed = $this->passedIds($e, $withQuiz->pluck('id')->all());

        return $withQuiz->first(fn (Lesson $l) => ! in_array((int) $l->id, $passed, true));
    }

    /** Every lesson quiz is passed. */
    public function allGatesPassed(Enrollment $e): bool
    {
        return $this->firstUnpassedGate($e) === null;
    }

    /** The first lesson whose quiz the certificate still needs: every lesson quiz counts, so the same as firstUnpassedGate(). */
    public function firstUnpassedForCertificate(Enrollment $e): ?Lesson
    {
        return $this->firstUnpassedGate($e);
    }

    /** Every lesson quiz the certificate needs is passed. */
    public function certificateQuizzesPassed(Enrollment $e): bool
    {
        return $this->firstUnpassedForCertificate($e) === null;
    }

    /**
     * The lessons whose quiz the certificate needs (every lesson with a quiz), in course order.
     *
     * @return Collection<int, Lesson>
     */
    public function certificateLessons(Enrollment $e): Collection
    {
        return $this->withQuiz($e);
    }

    /** Whether the student has passed this lesson's quiz. */
    public function passed(Enrollment $e, Lesson $l): bool
    {
        return $e->lessonAttempts($l)->where('passed', true)->whereNotNull('submitted_at')->exists();
    }

    /**
     * Which of these lessons' quizzes the student has passed, in one query: the same rule as
     * passed() (a passing, submitted attempt since the enrolment reset and that lesson quiz's reset).
     *
     * @param  array<int, int|string>  $lessonIds
     * @return list<int>
     */
    private function passedIds(Enrollment $e, array $lessonIds): array
    {
        if ($lessonIds === []) {
            return [];
        }

        return QuizAttempt::query()->where('enrollment_id', $e->id)->whereIn('lesson_id', $lessonIds)
            ->where('passed', true)->whereNotNull('submitted_at')->afterReset()->afterLessonReset()
            ->distinct()->pluck('lesson_id')->map(fn ($id) => (int) $id)->values()->all();
    }

    /**
     * The first of $lessons (in course order, with questions_count) that is not done. Passes are
     * looked up in one query, only for completed lessons with a quiz.
     *
     * @param  Collection<int, Lesson>  $lessons
     * @param  ?list<int>  $completed  completed lesson ids, when the caller already has them
     */
    private function firstNotDoneOf(Enrollment $e, Collection $lessons, ?array $completed = null): ?Lesson
    {
        if ($lessons->isEmpty()) {
            return null;
        }
        $completed ??= $this->completedIds($e);
        $quizIds = $lessons->filter(fn (Lesson $l) => $l->questions_count > 0 && in_array((int) $l->id, $completed, true))
            ->pluck('id')->all();
        $passed = $this->passedIds($e, $quizIds);

        return $lessons->first(fn (Lesson $l) => ! in_array((int) $l->id, $completed, true)
            || ($l->questions_count > 0 && ! in_array((int) $l->id, $passed, true)));
    }

    /**
     * The course's lessons in course order, with their question count.
     *
     * @return Collection<int, Lesson>
     */
    private function lessons(Enrollment $e): Collection
    {
        return $this->lessonsQuery($e)->get();
    }

    /** @return Builder<Lesson> */
    private function lessonsQuery(Enrollment $e): Builder
    {
        return Lesson::query()->where('course_id', $e->course_id)->withCount('questions')->orderBy('position')->orderBy('id');
    }

    /**
     * The course's lessons with a quiz (at least one question), in course order.
     *
     * @return Collection<int, Lesson>
     */
    private function withQuiz(Enrollment $e): Collection
    {
        return Lesson::query()->where('course_id', $e->course_id)
            ->whereHas('questions')->orderBy('position')->orderBy('id')->get();
    }

    /** @return list<int> */
    private function completedIds(Enrollment $e): array
    {
        return $e->progress()->whereNotNull('completed_at')->pluck('lesson_id')->map(fn ($id) => (int) $id)->all();
    }

    private function isBefore(Lesson $a, Lesson $b): bool
    {
        return [(int) $a->position, (int) $a->id] < [(int) $b->position, (int) $b->id];
    }
}
