<?php

namespace App\Notifications;

use App\Support\Settings;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class AccountApproved extends Notification implements ShouldQueue
{
    /** A queued email is dropped, not failed, when a model it needs was deleted before sending. */
    public $deleteWhenMissingModels = true;

    use Queueable;

    public function __construct()
    {
        $this->afterCommit();
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Your account has been approved')
            ->line('Your account has been approved. You can now sign in.')
            ->action('Sign in', url('/login'))
            ->salutation('Regards, '.Settings::get('college_name'));
    }
}
