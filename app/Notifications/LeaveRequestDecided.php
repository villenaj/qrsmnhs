<?php

namespace App\Notifications;

use App\Models\LeaveRequest;
use App\Notifications\Channels\WebPushChannel;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Tells an employee their leave request was approved or rejected. */
class LeaveRequestDecided extends Notification
{
    public function __construct(private LeaveRequest $leaveRequest)
    {
    }

    public function via($notifiable): array
    {
        return ['mail', WebPushChannel::class];
    }

    public function toWebPush($notifiable): array
    {
        $r = $this->leaveRequest;
        $approved = $r->status === LeaveRequest::APPROVED;

        return [
            'title' => "{$r->type} " . ($approved ? 'approved' : 'not approved'),
            'body' => $r->span() . ($r->decision_note ? ' · ' . $r->decision_note : ''),
            'url' => route('my.dtr', ['month' => $r->start_date->format('Y-m')]),
            'tag' => 'leave-request-' . $r->id,
        ];
    }

    public function toMail($notifiable): MailMessage
    {
        $r = $this->leaveRequest;
        $approved = $r->status === LeaveRequest::APPROVED;
        $message = (new MailMessage)
            ->subject("Your {$r->type} request was " . ($approved ? 'approved' : 'not approved'))
            ->greeting('Hello ' . $notifiable->firstname . ',')
            ->line("Your request for {$r->type}, {$r->span()}, was " . ($approved ? 'approved' : 'not approved') . " by {$r->decided_by}.");
        if ($r->decision_note) {
            $message->line('Note: ' . $r->decision_note);
        }

        return $message
            ->line($approved ? 'It now shows on your DTR.' : 'Ask the timekeeper if you have questions.')
            ->action('Open my DTR', route('my.dtr', ['month' => $r->start_date->format('Y-m')]));
    }
}
