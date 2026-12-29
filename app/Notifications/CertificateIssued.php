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
    /** A queued email is dropped, not failed, when a model it needs was deleted before sending. */
    public $deleteWhenMissingModels = true;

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
        // Re-read at send time: the certificate may have been revoked while the email waited in the queue.
        $current = $this->certificate->fresh() ?? $this->certificate;
        $snapshot = $this->certificate->data_snapshot ?? [];
        $course = $snapshot['course_title'] ?? '';

        $marks = trim((string) ($snapshot['score_marks'] ?? ''));
        $percent = trim((string) ($snapshot['score_percent'] ?? ''));
        // A course completed without any quiz has no score: no line rather than "Score:  ()".
        $score = match (true) {
            $marks !== '' && $percent !== '' => $marks.' ('.$percent.')',
            default => $marks.$percent,
        };

        $mail = (new MailMessage)
            ->subject('Your certificate for '.$course.($this->reissued ? ' has been reissued' : ''))
            ->line('Certificate number: '.$this->certificate->number);
        if ($score !== '') {
            $mail->line('Score: '.$score);
        }

        return $mail
            ->action(
                $current->isRevoked() ? 'My certificates' : 'Download certificate',
                $current->isRevoked() ? route('student.certificates.index') : route('student.certificates.download', $this->certificate)
            )
            ->line('You can also find it under My certificates: '.route('student.certificates.index'))
            ->salutation('Regards, '.Settings::get('college_name'));
    }
}
