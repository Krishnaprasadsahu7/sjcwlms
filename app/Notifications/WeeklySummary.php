<?php

namespace App\Notifications;

use App\Models\Department;
use App\Support\Settings;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** The optional Monday email to a department admin: the department's last seven days in a few lines. */
class WeeklySummary extends Notification implements ShouldQueue
{
    /** A queued email is dropped, not failed, when a model it needs was deleted before sending. */
    public $deleteWhenMissingModels = true;

    use Queueable;

    /** @param array{new_enrolments?: int, completed?: int, passed?: int, pass_rate?: int|null, flagged_videos?: int} $figures */
    public function __construct(public Department $department, public array $figures)
    {
        $this->afterCommit();
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $f = $this->figures;
        $rate = ($f['pass_rate'] ?? null) === null ? 'no attempts' : $f['pass_rate'].'% of submitted attempts';

        return (new MailMessage)
            ->subject('Weekly summary for '.$this->department->name)
            ->line('Your department over the last seven days:')
            ->line('New enrolments: '.($f['new_enrolments'] ?? 0))
            ->line('Completed all lessons: '.($f['completed'] ?? 0))
            ->line('Passed the quiz: '.($f['passed'] ?? 0))
            ->line('Quiz pass rate: '.$rate)
            ->line('Videos needing attention: '.($f['flagged_videos'] ?? 0))
            ->action('Open dashboard', route('admin.dashboard'))
            ->salutation('Regards, '.Settings::get('college_name'));
    }
}
