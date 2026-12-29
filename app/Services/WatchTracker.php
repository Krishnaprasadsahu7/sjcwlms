<?php

namespace App\Services;

use App\Exceptions\ImplausibleProgressException;
use App\Models\Enrollment;
use App\Models\LessonProgress;
use App\Services\Quiz\LessonGates;
use App\Services\Quiz\NoFinalQuizPass;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Counts only the seconds of a lesson video a student actually played.
 * Intervals are [start, end] pairs in whole seconds of video time.
 */
class WatchTracker
{
    public function __construct(
        private readonly LessonGates $gates = new LessonGates,
        private readonly NoFinalQuizPass $pass = new NoFinalQuizPass,
    ) {}

    /**
     * Rounds bounds, drops empty pairs, sorts and joins overlapping or adjacent intervals.
     *
     * @param  array<int, array{0:int|float, 1:int|float}>  $intervals
     * @return list<array{0:int, 1:int}>
     */
    public static function merge(array $intervals): array
    {
        $pairs = [];
        foreach ($intervals as $interval) {
            $start = (int) round($interval[0]);
            $end = (int) round($interval[1]);
            if ($end > $start) {
                $pairs[] = [$start, $end];
            }
        }

        usort($pairs, fn ($a, $b) => $a[0] <=> $b[0]);

        $merged = [];
        foreach ($pairs as $pair) {
            $last = count($merged) - 1;
            if ($last >= 0 && $pair[0] <= $merged[$last][1] + 1) {
                $merged[$last][1] = max($merged[$last][1], $pair[1]);
            } else {
                $merged[] = $pair;
            }
        }

        return $merged;
    }

    /** @param  list<array{0:int, 1:int}>  $merged */
    public static function total(array $merged): int
    {
        return array_sum(array_map(fn ($i) => $i[1] - $i[0], $merged));
    }

    /**
     * Adds played intervals to the progress row. Throws, saving nothing, when the lesson has no
     * video or the new seconds exceed twice the real time since the last accepted heartbeat.
     *
     * @param  array<int, array{0:int|float, 1:int|float}>  $intervals
     *
     * @throws ImplausibleProgressException
     */
    public function record(LessonProgress $p, array $intervals, CarbonInterface $now): RecordResult
    {
        return DB::transaction(function () use ($p, $intervals, $now) {
            // Lock the enrolment first, before any plain read fixes this transaction's snapshot, so
            // lessons of one enrolment complete one after the other and the course check sees both.
            Enrollment::query()->whereKey($p->enrollment_id)->lockForUpdate()->first();

            // Re-read under a row lock so concurrent heartbeats are applied one after the other.
            $locked = LessonProgress::query()->whereKey($p->getKey())->lockForUpdate()->firstOrFail();
            $p->setRawAttributes($locked->getAttributes(), true);
            $p->unsetRelation('lesson')->unsetRelation('enrollment');

            $lesson = $p->lesson;
            $duration = (int) $lesson->video_duration_seconds;
            if (! $lesson->hasVideo() || $duration <= 0) {
                throw new ImplausibleProgressException('This lesson has no video to track.');
            }

            $incoming = array_map(fn ($i) => [
                min(max($i[0], 0), $duration),
                min(max($i[1], 0), $duration),
            ], $intervals);

            $stored = $p->watched_intervals ?? [];
            $before = self::total(self::merge($stored));
            $merged = self::merge([...$stored, ...$incoming]);
            $after = self::total($merged);

            $since = $p->last_heartbeat_at ?? $p->created_at;
            $elapsed = max(0, (int) $since->diffInSeconds($now));

            if ($after - $before > 2 * $elapsed + 5) {
                throw new ImplausibleProgressException('More was reported than could have been watched.');
            }

            $p->watched_intervals = $merged;
            $p->watched_seconds = $after;
            $p->percent_watched = min(100, intdiv($after * 100, $duration));
            $p->last_heartbeat_at = $now;

            $justCompleted = false;
            if ($p->completed_at === null && $p->percent_watched >= $lesson->course->requiredWatchPercent()) {
                $p->completed_at = $now;
                $justCompleted = true;
            }

            $p->save();

            $enrollment = $p->enrollment;
            if ($justCompleted) {
                $this->refreshCourseCompletion($enrollment);
            }

            return new RecordResult(
                $p->percent_watched,
                $p->completed_at !== null,
                $enrollment->completed_lessons_at !== null,
            );
        });
    }

    /** Completes a lesson that has no video. */
    public function markRead(LessonProgress $p): void
    {
        if ($p->lesson->hasVideo()) {
            throw new InvalidArgumentException('Video lessons are completed by watching.');
        }

        if ($p->completed_at === null) {
            $p->update(['completed_at' => now()]);
            $this->refreshCourseCompletion($p->enrollment);
        }
    }

    /**
     * Stamps the enrolment once every lesson that exists now is complete and every gating lesson
     * quiz is passed (completed_lessons_at unlocks the course quiz). Never un-stamps it.
     * On a course that needs no final quiz this also passes the student (NoFinalQuizPass), and with
     * $issue issues the certificate once committed. Safe to call at any time: pages call it so
     * deleted lessons, missed races or a switch turned off later heal themselves.
     */
    public function refreshCourseCompletion(Enrollment $e, bool $issue = true): void
    {
        if ($e->completed_lessons_at === null) {
            $this->stampCompletion($e);
        }
        if ($e->completed_lessons_at !== null && $e->passed_at === null) {
            $this->pass->record($e, $issue);
        }
    }

    private function stampCompletion(Enrollment $e): void
    {
        DB::transaction(function () use ($e) {
            // Concurrent completions queue on the enrolment row, so the last one sees the others.
            $locked = Enrollment::query()->whereKey($e->getKey())->lockForUpdate()->first();
            if ($locked === null) {
                return;
            }
            if ($locked->completed_lessons_at !== null) {
                $e->setRawAttributes($locked->getAttributes(), true);

                return;
            }

            $lessonIds = $e->course->lessons()->pluck('id');
            if ($lessonIds->isEmpty()) {
                return;
            }

            $done = $e->progress()->whereIn('lesson_id', $lessonIds)->whereNotNull('completed_at')->count();
            if ($done === $lessonIds->count() && $this->gates->allGatesPassed($e)) {
                $e->update(['completed_lessons_at' => now()]);
            }
        });
    }
}
