<?php

namespace App\Console\Commands;

use App\Enums\Role;
use App\Enums\UserStatus;
use App\Models\Department;
use App\Models\Lesson;
use App\Models\User;
use App\Notifications\VideosUnavailable;
use App\Services\Video\VideoLookupException;
use App\Services\Video\VideoMetadata;
use App\Services\Video\VideoUnavailableException;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * Checks every distinct lesson video on YouTube first and writes nothing while doing so; the flags and the
 * department emails are then applied together in one transaction. A run killed part-way changes nothing,
 * so the next run retries every video and still sees (and emails about) each ok → unavailable change.
 */
class RecheckVideos extends Command
{
    /** Consecutive answers without a definite result after which YouTube is treated as unreachable. */
    public const MAX_CONSECUTIVE_FAILURES = 5;

    protected $signature = 'lms:recheck-videos';

    protected $description = 'Re-check every lesson video on YouTube, flag private or missing ones and email their departments';

    public function handle(VideoMetadata $videos): int
    {
        /** @var array<string, 'ok'|'unavailable'> $decisions */
        $decisions = [];
        $skipped = $consecutiveFailures = 0;
        $first = true;

        foreach ($this->videoIds() as $videoId) {
            if (! $first && ! app()->runningUnitTests()) {
                usleep(200_000); // be gentle with YouTube
            }
            $first = false;

            try {
                $videos->lookup($videoId);
                $decisions[$videoId] = 'ok';
                $consecutiveFailures = 0;
            } catch (VideoUnavailableException) {
                $decisions[$videoId] = 'unavailable';
                $consecutiveFailures = 0;
            } catch (VideoLookupException) {
                // Timeout, 429, 5xx: no definite answer, so this video's lessons are left alone.
                $skipped++;
                if (++$consecutiveFailures >= self::MAX_CONSECUTIVE_FAILURES) {
                    $checks = count($decisions) + $skipped;
                    $this->warn("YouTube unreachable, stopping after {$checks} checks");
                    break;
                }
            } catch (Throwable $e) {
                // A bug, not a YouTube answer: report it and change nothing at all.
                report($e);
                $this->error("Unexpected error while checking video {$videoId}; nothing was changed.");

                return self::FAILURE;
            }
        }

        [$flagged, $cleared] = DB::transaction(fn () => $this->apply($decisions));

        $this->info('checked '.count($decisions).", flagged {$flagged}, cleared {$cleared}, skipped {$skipped}");

        return self::SUCCESS;
    }

    /** @return list<string> distinct non-empty video ids, read before any lookup */
    private function videoIds(): array
    {
        return Lesson::query()
            ->whereNotNull('youtube_video_id')
            ->where('youtube_video_id', '!=', '')
            ->distinct()
            ->orderBy('youtube_video_id')
            ->pluck('youtube_video_id')
            ->all();
    }

    /**
     * Writes the statuses and queues the emails (afterCommit, so they land only if this commits).
     *
     * @param  array<string, 'ok'|'unavailable'>  $decisions
     * @return array{int, int} lessons newly flagged, lessons cleared
     */
    private function apply(array $decisions): array
    {
        $flagged = new Collection;
        $cleared = 0;
        $now = now();

        foreach (array_chunk($decisions, 200, true) as $chunk) {
            $lessons = Lesson::with('course.department')->whereIn('youtube_video_id', $this->keys($chunk))->get();

            foreach ($lessons as $lesson) {
                $status = $chunk[$lesson->youtube_video_id];
                if ($status === 'unavailable' && $lesson->video_status !== 'unavailable') {
                    $flagged->push($lesson);
                } elseif ($status === 'ok' && $lesson->video_status !== 'ok') {
                    $cleared++;
                }
                $lesson->video_status = $status;
            }

            foreach (['ok', 'unavailable'] as $status) {
                $ids = $this->keys(array_filter($chunk, fn ($s) => $s === $status));
                if ($ids !== []) {
                    // Query-builder update: a re-check is not an edit, so updated_at stays as it was.
                    Lesson::query()->whereIn('youtube_video_id', $ids)->toBase()
                        ->update(['video_status' => $status, 'video_checked_at' => $now]);
                }
            }
        }

        $this->notifyDepartments($flagged);

        return [$flagged->count(), $cleared];
    }

    /** @return list<string> keys back as strings (PHP turns an all-digit video id into an int key) */
    private function keys(array $chunk): array
    {
        return array_map('strval', array_keys($chunk));
    }

    /** One email per department: its active department admins, or the active super admins if it has none. */
    private function notifyDepartments(Collection $flagged): void
    {
        foreach ($flagged->groupBy(fn (Lesson $l) => $l->course->department_id) as $lessons) {
            /** @var Department $department */
            $department = $lessons->first()->course->department;

            $recipients = User::query()
                ->where('role', Role::DeptAdmin)
                ->where('department_id', $department->id)
                ->where('status', UserStatus::Active)
                ->get();
            if ($recipients->isEmpty()) {
                $recipients = User::query()
                    ->where('role', Role::SuperAdmin)
                    ->where('status', UserStatus::Active)
                    ->get();
            }

            Notification::send($recipients, new VideosUnavailable($department, new Collection($lessons->sortBy('id')->values()->all())));
        }
    }
}
