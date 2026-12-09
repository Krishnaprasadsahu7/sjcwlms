<?php

namespace App\Notifications;

use App\Support\Settings;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;

class QueuedResetPassword extends ResetPassword implements ShouldQueue
{
    use Queueable;

    public function __construct($token)
    {
        parent::__construct($token);
        $this->afterCommit();
    }

    public function toMail($notifiable)
    {
        return parent::toMail($notifiable)
            ->salutation('Regards, '.Settings::get('college_name'));
    }
}
