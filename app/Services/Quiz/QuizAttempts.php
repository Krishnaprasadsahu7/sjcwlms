<?php

namespace App\Services\Quiz;

use App\Enums\CourseStatus;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Question;
use App\Models\QuizAnswer;
use App\Models\QuizAttempt;
use App\Services\Certificates\CertificateIssuer;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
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

    public function availability(Enrollment $e, CarbonInterface $now): QuizAvailability
    {
        $course = $e->course;
        // Attempts before a reset are kept as history but no longer count.
        $submitted = $e->currentAttempts()->whereNotNull('submitted_at')->get();
        $used = $submitted->count();

        if ($course->status === CourseStatus::Draft) {
            return new QuizAvailability(false, 'draft', attemptsUsed: $used);
        }

        $open = $e->currentAttempts()->whereNull('submitted_at')->first();
        if ($open !== null) {
            return new QuizAvailability(true, null, $open, $used);
        }

        // A pass stands even if lessons are added or the question bank is removed later.
        if ($e->passed_at !== null) {
            return new QuizAvailability(false, 'passed', attemptsUsed: $used);
        }
        if ($e->completed_lessons_at === null) {
            return new QuizAvailability(false, 'lessons_incomplete', attemptsUsed: $used);
        }
        if (! $course->questions()->exists()) {
            return new QuizAvailability(false, 'no_questions', attemptsUsed: $used);
        }
        if ($course->max_attempts !== null && $used >= $course->max_attempts) {
            return new QuizAvailability(false, 'max_attempts', attemptsUsed: $used);
        }

        $last = $submitted->sortBy([['submitted_at', 'asc'], ['id', 'asc']])->last();
        if ($course->cooldown_hours && $last !== null) {
            $next = $last->submitted_at->copy()->addHours((int) $course->cooldown_hours);
            if ($now->lessThan($next)) {
                return new QuizAvailability(false, 'cooldown', attemptsUsed: $used, nextAllowedAt: $next);
            }
        }

        return new QuizAvailability(true, null, null, $used);
    }

    /**
     * Resume the open attempt, or start a new one when the quiz is available.
     *
     * @throws QuizUnavailableException
     */
    public function start(Enrollment $e, CarbonInterface $now): QuizAttempt
    {
        // A refusal is returned out of the transaction, not thrown inside it, so the
        // finalisation of an expired attempt (and any pass it records) is committed.
        $result = DB::transaction(function () use ($e, $now) {
            $e = Enrollment::whereKey($e->getKey())->lockForUpdate()->firstOrFail();

            // An abandoned attempt past its grace period is closed before deciding.
            $this->finalizeExpired($e, $now);
            $e->refresh();

            $availability = $this->availability($e, $now);
            if ($availability->openAttempt !== null) {
                return $availability->openAttempt;
            }
            if (! $availability->canStart) {
                return $availability->reason;
            }

            $course = $e->course;
            $questions = $this->drawQuestions($course->questions()->with(['options', 'blankAnswers'])->get(), $course->questions_per_attempt, (bool) $course->shuffle);

            $attempt = $e->attempts()->create([
                'started_at' => $now,
                'expires_at' => $course->time_limit_minutes ? $now->copy()->addMinutes((int) $course->time_limit_minutes) : null,
                'pass_percent' => $course->passPercent(),
                'questions_snapshot' => $questions->map(function (Question $q) use ($course) {
                    $snapshot = $q->toSnapshot();
                    if ($course->shuffle && $snapshot['type'] === 'mcq') {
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
            if ($locked === null || ! $locked->isOpen() || $this->pastGrace($locked, $now)) {
                return;
            }
            $this->storeAnswers($locked, $answers);
        });
    }

    /**
     * Grade and close the attempt. A second submit returns the already-submitted attempt unchanged.
     *
     * @param  ?array<int|string, mixed>  $answers
     */
    public function submit(QuizAttempt $a, ?array $answers, CarbonInterface $now): QuizAttempt
    {
        return DB::transaction(function () use ($a, $answers, $now) {
            // Lock order is always enrollment then attempt, matching start(), so the two cannot deadlock.
            $enrollment = Enrollment::whereKey($a->enrollment_id)->lockForUpdate()->firstOrFail();
            $locked = QuizAttempt::whereKey($a->getKey())->lockForUpdate()->firstOrFail();
            if (! $locked->isOpen()) {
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

            $this->recordPass($enrollment);

            return $locked->fresh();
        });
    }

    /** Submit any open attempt whose grace period has passed, grading only what was saved in time. */
    public function finalizeExpired(Enrollment $e, CarbonInterface $now): void
    {
        $e->currentAttempts()->whereNull('submitted_at')->whereNotNull('expires_at')->get()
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
