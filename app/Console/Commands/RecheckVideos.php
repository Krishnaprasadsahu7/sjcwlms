<?php

namespace App\Console\Commands;

use App\Enums\Role;
use App\Enums\UserStatus;
use App\Models\Department;
use App\Models\Lesson;
use App\Models\User;
use App\Notifications\VideosUnavailable;
use App\Services\Video\VideoMetadata;
use App\Services\Video\VideoUnavailableException;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Notification;
use Throwable;

class RecheckVideos extends Command
{
    protected $signature = 'lms:recheck-videos';

    protected $description = 'Re-check every lesson video on YouTube, flag private or missing ones and email their departments';

    public function handle(VideoMetadata $videos): int
    {
        $checked = $skipped = $cleared = 0;
        $flagged = new Collection;
        $first = true;

        Lesson::query()
            ->select('youtube_video_id')
            ->whereNotNull('youtube_video_id')
            ->where('youtube_video_id', '!=', '')
            ->groupBy('youtube_video_id')
            ->orderBy('youtube_video_id')
            ->chunk(100, function ($rows) use ($videos, &$checked, &$skipped, &$cleared, $flagged, &$first) {
                foreach ($rows as $row) {
                    $videoId = $row->youtube_video_id;
                    if (! $first && ! app()->runningUnitTests()) {
                        usleep(200_000); // be gentle with YouTube
                    }
                    $first = false;

                    try {
                        $videos->lookup($videoId);
                        $status = 'ok';
                    } catch (VideoUnavailableException) {
                        $status = 'unavailable';
                    } catch (Throwable $e) {
                        // Timeouts, 429, 5xx or anything unexpected: no definite answer, so leave the lessons alone.
                        $skipped++;

                        continue;
                    }
                    $checked++;

                    foreach (Lesson::with('course.department')->where('youtube_video_id', $videoId)->get() as $lesson) {
                        $was = $lesson->video_status;
                        $lesson->forceFill(['video_status' => $status, 'video_checked_at' => now()])->save();
                        if ($status === 'unavailable' && $was !== 'unavailable') {
                            $flagged->push($lesson);
                        } elseif ($status === 'ok' && $was !== 'ok') {
                            $cleared++;
                        }
                    }
                }
            });

        $this->notifyDepartments($flagged);

        $this->info("checked {$checked}, flagged {$flagged->count()}, cleared {$cleared}, skipped {$skipped}");

        return self::SUCCESS;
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
