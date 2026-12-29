<?php

namespace App\Services\Quiz;

use App\Enums\CourseStatus;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\LessonQuizReset;
use App\Models\Question;
use App\Models\QuizAnswer;
use App\Models\QuizAttempt;
use App\Models\User;
use App\Services\Certificates\CertificateIssuer;
use App\Services\WatchTracker;
use App\Support\Audit;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Throwable;

/**
 * Starts, saves, submits and grades quiz attempts. All timing uses the server
 * clock passed in as $now; the client's idea of time is never trusted.
 */
class QuizAttempts
{
    /** Seconds after expires_at during which a submit's answers are still accepted. */
    public const GRACE_SECONDS = 30;

    private const MAX_TEXT_LENGTH = 255;

    public function __construct(private readonly LessonGates $gates = new LessonGates) {}

    /** @param  ?QuizDefinition  $quiz  null for the course quiz */
    public function availability(Enrollment $e, CarbonInterface $now, ?QuizDefinition $quiz = null): QuizAvailability
    {
        $course = $e->course;
        $quiz ??= QuizDefinition::forCourse($course);
        if ((int) $quiz->course->getKey() !== (int) $e->course_id) {
            throw new InvalidArgumentException('The quiz belongs to another course.');
        }
        // Attempts before a reset are kept as history but no longer count.
        $submitted = $quiz->attempts($e)->whereNotNull('submitted_at')->get();
        $used = $submitted->count();

        if ($course->status === CourseStatus::Draft) {
            return new QuizAvailability(false, 'draft', attemptsUsed: $used);
        }
        // The course's dates come first: no quiz before the start date, and none after the end date,
        // not even an attempt left open at the end.
        if (! $course->hasStarted($now)) {
            return new QuizAvailability(false, 'not_started', attemptsUsed: $used, courseDate: $course->starts_on);
        }
        if ($course->hasEnded($now)) {
            return new QuizAvailability(false, 'ended', attemptsUsed: $used, courseDate: $course->ends_on);
        }
        // A course that needs no final quiz is completed by its lessons: the course quiz is not offered,
        // not even an attempt left open from before the switch was turned off.
        if (! $quiz->isLesson() && ! $course->requiresFinalQuiz()) {
            return new QuizAvailability(false, $e->passed_at !== null ? 'passed' : 'not_required', attemptsUsed: $used);
        }

        $open = $quiz->attempts($e)->whereNull('submitted_at')->first();
        if ($open !== null) {
            return new QuizAvailability(true, null, $open, $used);
        }

        // A pass stands even if lessons are added or the question bank is removed later.
        $passed = $quiz->isLesson() ? $submitted->contains('passed', true) : $e->passed_at !== null;
        if ($passed) {
            return new QuizAvailability(false, 'passed', attemptsUsed: $used);
        }
        if ($quiz->isLesson()) {
            if ($e->progressFor($quiz->lesson)?->completed_at === null) {
                return new QuizAvailability(false, 'lesson_incomplete', attemptsUsed: $used);
            }
        } elseif ($e->completed_lessons_at === null) {
            // Once completed_lessons_at is set the course quiz never locks again, so the lessons are only read before.
            // refreshCourseCompletion() does not set it while a lesson quiz is unpassed; the reason names that
            // quiz when the first lesson not done is completed, as passing its quiz is then the next step.
            $gate = $this->gates->firstNotDone($e);
            if ($gate !== null && $e->progressFor($gate)?->completed_at !== null) {
                return new QuizAvailability(false, 'lesson_quiz_required', attemptsUsed: $used, gateLesson: $gate->title);
            }

            return new QuizAvailability(false, 'lessons_incomplete', attemptsUsed: $used);
        }
        if (! $quiz->questions()->exists()) {
            return new QuizAvailability(false, 'no_questions', attemptsUsed: $used);
        }
        if ($quiz->maxAttempts() !== null && $used >= $quiz->maxAttempts()) {
            return new QuizAvailability(false, 'max_attempts', attemptsUsed: $used);
        }

        $last = $submitted->sortBy([['submitted_at', 'asc'], ['id', 'asc']])->last();
        if ($quiz->cooldownHours() && $last !== null) {
            $next = $last->submitted_at->copy()->addHours($quiz->cooldownHours());
            if ($now->lessThan($next)) {
                return new QuizAvailability(false, 'cooldown', attemptsUsed: $used, nextAllowedAt: $next);
            }
        }

        return new QuizAvailability(true, null, null, $used);
    }

    /**
     * Resume the open attempt, or start a new one when the quiz is available.
     *
     * @param  ?QuizDefinition  $quiz  null for the course quiz
     *
     * @throws QuizUnavailableException
     */
    public function start(Enrollment $e, CarbonInterface $now, ?QuizDefinition $quiz = null): QuizAttempt
    {
        // A refusal is returned out of the transaction, not thrown inside it, so the
        // finalisation of an expired attempt (and any pass it records) is committed.
        $result = DB::transaction(function () use ($e, $now, $quiz) {
            $e = Enrollment::whereKey($e->getKey())->lockForUpdate()->firstOrFail();

            // An abandoned attempt past its grace period is closed before deciding.
            $this->finalizeExpired($e, $now);
            $e->refresh();

            $quiz ??= QuizDefinition::forCourse($e->course);
            $availability = $this->availability($e, $now, $quiz);
            if ($availability->openAttempt !== null) {
                return $availability->openAttempt;
            }
            if (! $availability->canStart) {
                return $availability->reason;
            }

            $shuffle = $quiz->shuffle();
            $minutes = $quiz->timeLimitMinutes();
            $questions = $this->drawQuestions($quiz->questions()->with(['options', 'blankAnswers'])->get(), $quiz->questionsPerAttempt(), $shuffle);

            // Not $e->attempts(): that relation is filtered to course quiz attempts.
            $attempt = QuizAttempt::create([
                'enrollment_id' => $e->id,
                'lesson_id' => $quiz->lesson?->id,
                'started_at' => $now,
                'expires_at' => $minutes ? $now->copy()->addMinutes($minutes) : null,
                'pass_percent' => $quiz->passPercent(),
                'questions_snapshot' => $questions->map(function (Question $q) use ($shuffle) {
                    $snapshot = $q->toSnapshot();
                    if ($shuffle && $snapshot['type'] === 'mcq') {
                        $snapshot['options'] = collect($snapshot['options'])->shuffle()->values()->all();
                    }

                    return $snapshot;
                })->values()->all(),
            ]);

            foreach ($attempt->questions_snapshot as $q) {
                $attempt->answers()->create(['question_id' => $q['id']]);
            }

            return $attempt;
        });

        if (is_string($result)) {
            throw new QuizUnavailableException($result);
        }

        return $result;
    }

    /**
     * Save in-progress answers. Silently ignored once the attempt is submitted or past its grace period.
     *
     * @param  array<int|string, mixed>  $answers  question id => option ids or blank strings
     */
    public function saveDraft(QuizAttempt $a, array $answers, CarbonInterface $now): void
    {
        DB::transaction(function () use ($a, $answers, $now) {
            $locked = QuizAttempt::whereKey($a->getKey())->lockForUpdate()->first();
            if ($locked === null || ! $locked->isOpen() || $this->pastGrace($locked, $now) || $locked->predatesLessonReset()) {
                return;
            }
            if ($this->closedByCourseEnd($locked, $locked->enrollment->course, $now)) {
                return;
            }
            $this->storeAnswers($locked, $answers);
        });
    }

    /**
     * Grade and close the attempt. A second submit returns the already-submitted attempt unchanged.
     * An open attempt older than its lesson quiz reset is refused: it is returned still open, and so
     * is one whose course has ended (see closedByCourseEnd()).
     *
     * @param  ?array<int|string, mixed>  $answers
     */
    public function submit(QuizAttempt $a, ?array $answers, CarbonInterface $now): QuizAttempt
    {
        return DB::transaction(function () use ($a, $answers, $now) {
            // Lock order is always enrollment then attempt, matching start(), so the two cannot deadlock.
            $enrollment = Enrollment::whereKey($a->enrollment_id)->lockForUpdate()->firstOrFail();
            $locked = QuizAttempt::whereKey($a->getKey())->lockForUpdate()->firstOrFail();
            if (! $locked->isOpen() || $locked->predatesLessonReset()) {
                return $locked;
            }
            if ($this->closedByCourseEnd($locked, $enrollment->course, $now)) {
                return $locked;
            }

            $late = $this->pastGrace($locked, $now);
            if (! $late && $answers !== null) {
                $this->storeAnswers($locked, $answers);
            }

            $stored = $locked->answers()->get()->keyBy('question_id');
            $obtained = 0;
            $total = 0;
            foreach ($locked->questions_snapshot as $q) {
                $row = $stored->get($q['id']) ?? $locked->answers()->create(['question_id' => $q['id']]);
                $given = $q['type'] === 'fill_blank' ? ($row->text_answers ?? []) : ($row->selected_option_ids ?? []);
                $result = QuizGrader::grade($q, $given);
                $row->update(['is_correct' => $result['correct'], 'marks_awarded' => $result['marks']]);
                $obtained += $result['marks'];
                $total += (int) $q['marks'];
            }

            $expired = $locked->expires_at !== null && $now->greaterThan($locked->expires_at);
            $locked->update([
                'marks_obtained' => $obtained,
                'marks_total' => $total,
                // Floored so a score just under the pass mark never displays as the pass mark.
                'percent' => $total > 0 ? intdiv($obtained * 100, $total) : 0,
                'passed' => $total > 0 && $obtained * 100 >= $locked->pass_percent * $total,
                'submitted_at' => $expired ? $locked->expires_at : $now,
            ]);

            // Only the course quiz sets passed_at. A lesson pass may open a gate or meet a certificate
            // requirement, so completion and the certificate are re-checked once this commits.
            if ($locked->lesson_id === null) {
                $this->recordPass($enrollment);
            } elseif ($locked->passed) {
                $id = $enrollment->id;
                DB::afterCommit(fn () => $this->afterLessonPass($id));
            }

            return $locked->fresh();
        });
    }

    /** Submit any open attempt, course or lesson quiz, whose grace period has passed, grading only what was saved in time. */
    public function finalizeExpired(Enrollment $e, CarbonInterface $now): void
    {
        QuizAttempt::query()->where('enrollment_id', $e->getKey())->afterReset()->afterLessonReset()
            ->whereNull('submitted_at')->whereNotNull('expires_at')->orderBy('started_at')->get()
            ->filter(fn (QuizAttempt $a) => $this->pastGrace($a, $now))
            ->each(fn (QuizAttempt $a) => $this->submit($a, null, $now));
    }

    /**
     * Submit every open attempt of the course's enrolments whose grace period has passed,
     * so staff pages show abandoned attempts graded. Call outside any transaction.
     *
     * @return int the number of attempts finalised
     */
    public function finalizeExpiredForCourse(Course $course, CarbonInterface $now): int
    {
        return $this->finalizeExpiredForCourses(Course::query()->whereKey($course->getKey()), $now);
    }

    /**
     * As finalizeExpiredForCourse(), for every course in the query, with one query for the candidates.
     *
     * @param  Builder<Course>  $courses
     */
    public function finalizeExpiredForCourses(Builder $courses, CarbonInterface $now): int
    {
        $expired = QuizAttempt::query()
            ->afterReset()
            ->afterLessonReset()
            ->whereNull('submitted_at')
            ->whereNotNull('expires_at')
            ->where('expires_at', '<', $now->copy()->subSeconds(self::GRACE_SECONDS))
            ->whereIn('enrollment_id', Enrollment::query()->select('id')
                ->whereIn('course_id', $courses->clone()->select('courses.id')))
            ->get();

        // submit() re-checks the attempt under lock, so one finished meanwhile is left untouched.
        $expired->each(fn (QuizAttempt $a) => $this->submit($a, null, $now));

        return $expired->count();
    }

    /**
     * Discard one student's attempts on one lesson quiz (kept as history) so they can try again.
     * An open attempt is submitted first, because after the reset it could no longer be. A lesson
     * submit never sets passed_at, and issued certificates are not touched.
     */
    public function resetLessonQuiz(Enrollment $e, Lesson $lesson, User $by): void
    {
        DB::transaction(function () use ($e, $lesson, $by) {
            // The enrollment lock stops an attempt being started or submitted across the reset.
            $locked = Enrollment::whereKey($e->getKey())->lockForUpdate()->firstOrFail();
            // Read after the lock: an attempt started while this waited must fall before the cutoff.
            $now = now();
            $locked->lessonAttempts($lesson)->whereNull('submitted_at')->get()
                ->each(fn (QuizAttempt $a) => $this->submit($a, null, $now));

            LessonQuizReset::updateOrCreate(
                ['enrollment_id' => $locked->id, 'lesson_id' => $lesson->id],
                ['reset_at' => $now, 'reset_by' => $by->id],
            );

            Audit::log('lesson_quiz.reset', $lesson, [
                'enrollment_id' => $locked->id,
                'lesson_id' => $lesson->id,
                'user_id' => $locked->user_id,
            ], $by);
        });
    }

    /**
     * Stamp passed_at from the earliest passing attempt, once. A newly recorded pass issues
     * the certificate after the outermost transaction commits (submit's, start's or this
     * one), so a failure to issue can never roll back or break the quiz result.
     */
    public function recordPass(Enrollment $e): void
    {
        DB::transaction(function () use ($e) {
            $locked = Enrollment::whereKey($e->getKey())->lockForUpdate()->first();
            if ($locked === null || $locked->passed_at !== null) {
                return;
            }
            $first = $locked->firstPassingAttempt();
            if ($first !== null) {
                $locked->update(['passed_at' => $first->submitted_at]);
                $id = $locked->id;
                DB::afterCommit(fn () => $this->issueCertificate($id));
            }
        });
    }

    /**
     * After a lesson quiz pass (a submit or an accepted answer): the pass may open the last gate, so
     * course completion is re-checked, and it may meet the last certificate requirement. Call outside
     * any transaction; a failure is logged (ids only) and left for the self-heal hooks.
     */
    public function afterLessonPass(int $enrollmentId): void
    {
        try {
            $enrollment = Enrollment::find($enrollmentId);
            if ($enrollment === null) {
                return;
            }
            app(WatchTracker::class)->refreshCourseCompletion($enrollment);
        } catch (Throwable $ex) {
            Log::warning('Course completion after a lesson quiz pass failed.', ['enrollment_id' => $enrollmentId, 'exception' => $ex::class]);
        }
        $this->issueCertificate($enrollmentId);
    }

    /** Runs after commit; any failure is logged (ids only) and left for the self-heal hooks. */
    private function issueCertificate(int $enrollmentId): void
    {
        try {
            $enrollment = Enrollment::find($enrollmentId);
            if ($enrollment !== null) {
                app(CertificateIssuer::class)->issueIfEligible($enrollment);
            }
        } catch (Throwable $ex) {
            Log::warning('Certificate issue after a pass failed.', ['enrollment_id' => $enrollmentId, 'exception' => $ex::class]);
        }
    }

    /**
     * Whether the course's end refuses this open attempt at $now: nothing is stored or graded after the end
     * date. The one exception is a timed attempt whose time ran out by the end and whose grace period has
     * passed: it was over before the end, so it is still graded from the answers saved in time.
     */
    private function closedByCourseEnd(QuizAttempt $a, Course $course, CarbonInterface $now): bool
    {
        if (! $course->hasEnded($now)) {
            return false;
        }

        return ! ($a->expires_at !== null && $this->pastGrace($a, $now)
            && $a->expires_at->getTimestamp() <= $course->endsAt()->getTimestamp());
    }

    private function pastGrace(QuizAttempt $a, CarbonInterface $now): bool
    {
        return $a->expires_at !== null
            && $now->greaterThan($a->expires_at->copy()->addSeconds(self::GRACE_SECONDS));
    }

    /**
     * @param  Collection<int, Question>  $bank  in position order
     * @return Collection<int, Question>
     */
    private function drawQuestions(Collection $bank, ?int $perAttempt, bool $shuffle): Collection
    {
        if ($perAttempt !== null && $perAttempt > 0 && $perAttempt < $bank->count()) {
            $keep = $bank->random($perAttempt)->pluck('id')->all();
            $bank = $bank->filter(fn (Question $q) => in_array($q->id, $keep, true))->values();
        }

        return $shuffle ? $bank->shuffle()->values() : $bank->values();
    }

    /**
     * Write answers for questions in the snapshot, keeping only option ids and blank
     * indexes that the snapshot knows. Malformed values are dropped, never thrown on.
     *
     * @param  array<int|string, mixed>  $answers
     */
    private function storeAnswers(QuizAttempt $a, array $answers): void
    {
        foreach ($a->questions_snapshot as $q) {
            if (! array_key_exists($q['id'], $answers) || ! is_array($answers[$q['id']])) {
                continue;
            }
            $value = $answers[$q['id']];

            if ($q['type'] === 'fill_blank') {
                $texts = [];
                for ($i = 0; $i < count($q['blanks']); $i++) {
                    $given = $value[$i] ?? null;
                    $texts[] = is_string($given) ? mb_substr($given, 0, self::MAX_TEXT_LENGTH) : null;
                }
                $fields = ['text_answers' => $texts];
            } else {
                $allowed = array_map(fn ($o) => (int) $o['id'], $q['options']);
                $ids = [];
                foreach ($value as $id) {
                    if ((is_int($id) || (is_string($id) && ctype_digit($id))) && in_array((int) $id, $allowed, true)) {
                        $ids[] = (int) $id;
                    }
                }
                $fields = ['selected_option_ids' => array_values(array_unique($ids))];
            }

            QuizAnswer::updateOrCreate(['quiz_attempt_id' => $a->id, 'question_id' => $q['id']], $fields);
        }
    }
}
