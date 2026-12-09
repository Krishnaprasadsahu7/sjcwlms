<?php

namespace App\Notifications;

use App\Models\Department;
use App\Support\Settings;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Collection;

/** Sent once per department per re-check run, listing the lessons whose video newly became private or missing. */
class VideosUnavailable extends Notification implements ShouldQueue
{
    /** A queued email is dropped, not failed, when a model it needs was deleted before sending. */
    public $deleteWhenMissingModels = true;

    use Queueable;

    public function __construct(public Department $department, public Collection $lessons)
    {
        $this->afterCommit();
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject('Videos unavailable in '.$this->department->name)
            ->line('The daily check found that YouTube no longer plays the video in these lessons:');

        foreach ($this->lessons as $lesson) {
            $mail->line($lesson->course->title.' – '.$lesson->title.': '.route('admin.lessons.edit', $lesson));
        }

        return $mail
            ->line('Set each video to Public or Unlisted on YouTube, or replace the link in the lesson.')
            ->line('Students can still open these lessons; they see a notice that the video is unavailable.')
            ->salutation('Regards, '.Settings::get('college_name'));
    }
}
