<?php

namespace App\Notifications\Channels;

use App\Support\WebPushSender;
use Illuminate\Notifications\Notification;
use Throwable;

/**
 * Notification channel for phone notifications. A notification using it has
 * toWebPush($notifiable) returning ['title', 'body', 'url', 'tag']; the
 * notifiable says where to send with routeNotificationForWebpush().
 *
 * A failed phone notification never stops the request that caused it.
 */
class WebPushChannel
{
    public function __construct(private WebPushSender $sender)
    {
    }

    public function send($notifiable, Notification $notification): void
    {
        $subscriptions = $notifiable->routeNotificationFor('webpush', $notification);
        if (!$subscriptions || collect($subscriptions)->isEmpty()) {
            return;
        }

        try {
            $this->sender->send($subscriptions, $notification->toWebPush($notifiable));
        } catch (Throwable $e) {
            report($e);
        }
    }
}
