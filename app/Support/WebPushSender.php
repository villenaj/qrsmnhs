<?php

namespace App\Support;

use App\Models\PushSubscription;
use GuzzleHttp\Client;
use GuzzleHttp\Psr7\HttpFactory;
use Illuminate\Support\Facades\Log;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\VAPID;
use Minishlink\WebPush\WebPush;

/**
 * Sends phone notifications (Web Push) to browsers and installed copies of the site.
 *
 * Needs VAPID_PUBLIC_KEY and VAPID_PRIVATE_KEY (make them with `php artisan
 * webpush:keys`). Without them nothing is sent. Subscriptions the push service
 * says are gone (the app was uninstalled, or notifications were turned off) are
 * removed.
 */
class WebPushSender
{
    public function enabled(): bool
    {
        return (bool) (config('services.webpush.public_key') && config('services.webpush.private_key'));
    }

    public function publicKey(): ?string
    {
        return config('services.webpush.public_key');
    }

    /**
     * @param iterable<PushSubscription> $subscriptions
     * @param array{title: string, body: string, url?: string, tag?: string} $payload
     * @return int how many were delivered to the push service
     */
    public function send(iterable $subscriptions, array $payload): int
    {
        $subscriptions = collect($subscriptions)->filter();
        if (!$this->enabled() || $subscriptions->isEmpty()) {
            return 0;
        }

        $factory = new HttpFactory;
        $webPush = new WebPush(
            ['VAPID' => [
                'subject' => config('services.webpush.subject') ?: config('app.url'),
                'publicKey' => config('services.webpush.public_key'),
                'privateKey' => config('services.webpush.private_key'),
            ]],
            // Kept by the push service for up to 12 hours if the phone is off.
            ['TTL' => 43200, 'urgency' => 'high'],
            new Client(['timeout' => 10, 'connect_timeout' => 5]),
            $factory,
            $factory,
            null,
            // The library's notices (e.g. "install GMP for speed") go to the log instead of stopping the send.
            app('log'),
        );

        $json = json_encode($payload);
        $byEndpoint = [];
        foreach ($subscriptions as $subscription) {
            $webPush->queueNotification(Subscription::create([
                'endpoint' => $subscription->endpoint,
                'publicKey' => $subscription->public_key,
                'authToken' => $subscription->auth_token,
                'contentEncoding' => $subscription->content_encoding,
            ]), $json);
            $byEndpoint[$subscription->endpoint] = $subscription;
        }

        $sent = 0;
        foreach ($webPush->flush() as $report) {
            $subscription = $byEndpoint[$report->getEndpoint()] ?? null;
            if ($report->isSuccess()) {
                $sent++;
                if ($subscription?->exists) {
                    $subscription->forceFill(['last_used_at' => now()])->saveQuietly();
                }
            } elseif ($report->isSubscriptionExpired()) {
                if ($subscription?->exists) {
                    $subscription->delete();
                }
            } else {
                Log::warning('Phone notification not delivered: ' . $report->getReason());
            }
        }

        return $sent;
    }

    /** @return array{publicKey: string, privateKey: string} */
    public static function newKeys(): array
    {
        return VAPID::createVapidKeys();
    }
}
