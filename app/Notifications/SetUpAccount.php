<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\URL;

/**
 * The link someone opens to choose a username and password: an employee, a
 * learner (the email on their learner record) or a parent (the guardian email
 * on a learner record).
 */
class SetUpAccount extends Notification
{
    public const MINUTES = 60;

    /**
     * @param string $route signup.complete, signup.learner or signup.parent
     */
    public function __construct(private string $route, private array $parameters, private ?string $firstName = null)
    {
    }

    public function via($notifiable): array
    {
        return ['mail'];
    }

    public function toMail($notifiable): MailMessage
    {
        $url = URL::temporarySignedRoute($this->route, now()->addMinutes(self::MINUTES), $this->parameters);

        return (new MailMessage)
            ->subject('Set up your ' . config('app.name') . ' account')
            ->greeting($this->firstName ? 'Hello ' . $this->firstName . ',' : 'Hello,')
            ->line('Someone asked to create an account for this email address. If it was you, choose a username and password here:')
            ->action('Set up my account', $url)
            ->line('The link works for ' . self::MINUTES . ' minutes. If you didn\'t ask for this, you can ignore this email.');
    }
}
