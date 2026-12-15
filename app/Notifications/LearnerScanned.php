<?php

namespace App\Notifications;

use App\Models\Student;
use App\Models\StudentScan;
use App\Notifications\Channels\WebPushChannel;
use Carbon\Carbon;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells a parent or guardian that their child arrived at or left school, or
 * that such a scan was a mistake and was removed ($undone).
 *
 * Sent to the phone; by email too if the parent asked for it on the
 * Notifications page.
 */
class LearnerScanned extends Notification
{
    public function __construct(
        private Student $student,
        private int $scanId,
        private string $direction,
        private Carbon $at,
        private bool $undone = false,
    ) {
    }

    public function via($notifiable): array
    {
        return $notifiable->notify_by_email ? [WebPushChannel::class, 'mail'] : [WebPushChannel::class];
    }

    public function title(): string
    {
        $name = $this->student->firstname;
        if ($this->undone) {
            return "Correction for {$name}";
        }

        return $this->direction === StudentScan::IN ? "{$name} arrived at school" : "{$name} left school";
    }

    public function body(): string
    {
        $when = $this->at->format('g:i A') . ($this->at->isToday() ? ' today' : ', ' . $this->at->format('D, M j'));
        if ($this->undone) {
            $what = $this->direction === StudentScan::IN ? 'arrival' : 'departure';

            return "The {$what} scan at {$when} was a mistake and has been removed.";
        }

        return $when . ' · ' . $this->student->class_label;
    }

    public function toWebPush($notifiable): array
    {
        return [
            'title' => $this->title(),
            'body' => $this->body(),
            'url' => route('family', ['child' => $this->student->id]),
            // The same tag replaces the earlier notice on the phone, so a correction takes its place.
            'tag' => 'scan-' . $this->scanId,
        ];
    }

    public function toMail($notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->title())
            ->line($this->title() . '. ' . $this->body())
            ->action('Open attendance', route('family', ['child' => $this->student->id]))
            ->line('You get these emails because you turned them on in Notifications. You can turn them off there.');
    }
}
