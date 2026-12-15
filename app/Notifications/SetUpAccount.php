<?php

namespace App\Notifications;

use App\Models\Employee;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\URL;

/** The link an employee opens to choose a username and password. */
class SetUpAccount extends Notification
{
    public const MINUTES = 60;

    public function __construct(private Employee $employee)
    {
    }

    public function via($notifiable): array
    {
        return ['mail'];
    }

    public function toMail($notifiable): MailMessage
    {
        $url = URL::temporarySignedRoute('signup.complete', now()->addMinutes(self::MINUTES), ['employee' => $this->employee->id]);

        return (new MailMessage)
            ->subject('Set up your ' . config('app.name') . ' account')
            ->greeting('Hello ' . $this->employee->firstname . ',')
            ->line('Someone asked to create an account for this email address. If it was you, choose a username and password here:')
            ->action('Set up my account', $url)
            ->line('The link works for ' . self::MINUTES . ' minutes. If you didn\'t ask for this, you can ignore this email.');
    }
}
