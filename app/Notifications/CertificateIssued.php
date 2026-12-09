<?php

namespace App\Notifications;

use App\Models\Certificate;
use App\Support\Settings;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class CertificateIssued extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Certificate $certificate, public bool $reissued = false)
    {
        $this->afterCommit();
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $snapshot = $this->certificate->data_snapshot ?? [];
        $course = $snapshot['course_title'] ?? '';

        return (new MailMessage)
            ->subject('Your certificate for '.$course.($this->reissued ? ' has been reissued' : ''))
            ->line('Certificate number: '.$this->certificate->number)
            ->line('Score: '.($snapshot['score_marks'] ?? '').' ('.($snapshot['score_percent'] ?? '').')')
            ->action('Download certificate', route('student.certificates.download', $this->certificate))
            ->line('You can also find it under My certificates: '.route('student.certificates.index'))
            ->salutation('Regards, '.Settings::get('college_name'));
    }
}
