<?php

namespace Tests\Feature;

use App\Models\LeaveRequest;
use App\Models\PushSubscription;
use App\Notifications\Channels\WebPushChannel;
use App\Notifications\LeaveRequestDecided;
use App\Support\WebPushSender;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Phone notifications and installing the site as an app. */
class NotificationsTest extends TestCase
{
    use RefreshDatabase;

    private FakeWebPushSender $sender;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sender = new FakeWebPushSender;
        $this->app->instance(WebPushSender::class, $this->sender);
    }

    private function subscription(string $endpoint = 'https://fcm.googleapis.com/fcm/send/abc123'): array
    {
        return ['endpoint' => $endpoint, 'keys' => ['p256dh' => 'BPublicKey', 'auth' => 'authSecret'], 'contentEncoding' => 'aes128gcm'];
    }

    public function test_a_device_turns_notifications_on_and_off(): void
    {
        $user = $this->makeUser($this->makeEmployee());
        $this->actingAs($user)->get('/account/notifications')->assertOk()->assertSee('Turn on notifications')->assertSee('data-key="BServerKey"', false);

        $this->postJson('/account/notifications/subscribe', $this->subscription(), ['User-Agent' => 'Mozilla/5.0 (Linux; Android 14) Chrome/130'])->assertOk();
        $subscription = PushSubscription::firstOrFail();
        $this->assertSame([$user->username, 'Chrome on Android'], [$subscription->username, $subscription->device]);

        // The same browser again (or signed in as someone else) keeps one subscription.
        $this->postJson('/account/notifications/subscribe', $this->subscription())->assertOk();
        $this->assertSame(1, PushSubscription::count());

        $this->postJson('/account/notifications/test')->assertOk()->assertJsonPath('sent', 1);
        $this->assertSame('Notifications work', $this->sender->sent[0]['payload']['title']);

        $this->postJson('/account/notifications/unsubscribe', ['endpoint' => $subscription->endpoint])->assertOk();
        $this->assertSame(0, PushSubscription::count());
    }

    public function test_only_real_push_services_are_accepted(): void
    {
        $this->actingAs($this->makeUser($this->makeEmployee()));

        foreach (['http://fcm.googleapis.com/x', 'https://169.254.169.254/latest', 'https://evil.example.com/fcm.googleapis.com', 'https://fcm.googleapis.com.evil.com/x'] as $endpoint) {
            $this->postJson('/account/notifications/subscribe', $this->subscription($endpoint))->assertStatus(422);
        }
        foreach (['https://web.push.apple.com/abc', 'https://updates.push.services.mozilla.com/wpush/v2/x', 'https://wns2-par02p.notify.windows.com/w/?token=x'] as $endpoint) {
            $this->postJson('/account/notifications/subscribe', $this->subscription($endpoint))->assertOk();
        }
    }

    public function test_a_lost_phone_is_removed_from_the_list(): void
    {
        $user = $this->makeUser($this->makeEmployee());
        $other = $this->makeUser($this->makeEmployee());
        $mine = PushSubscription::create(['username' => $user->username, 'endpoint' => 'https://fcm.googleapis.com/a', 'endpoint_hash' => PushSubscription::hashEndpoint('https://fcm.googleapis.com/a'), 'public_key' => 'k', 'auth_token' => 'a']);
        $theirs = PushSubscription::create(['username' => $other->username, 'endpoint' => 'https://fcm.googleapis.com/b', 'endpoint_hash' => PushSubscription::hashEndpoint('https://fcm.googleapis.com/b'), 'public_key' => 'k', 'auth_token' => 'a']);

        $this->actingAs($user)->delete("/account/notifications/devices/{$theirs->id}");
        $this->delete("/account/notifications/devices/{$mine->id}");
        $this->assertSame([$theirs->id], PushSubscription::pluck('id')->all());
    }

    public function test_a_decided_leave_request_reaches_the_employees_phone(): void
    {
        Carbon::setTestNow('2030-04-10 09:00:00');
        $employee = $this->makeEmployee();
        $user = $this->makeUser($employee);
        PushSubscription::create(['username' => $user->username, 'endpoint' => 'https://fcm.googleapis.com/a', 'endpoint_hash' => PushSubscription::hashEndpoint('https://fcm.googleapis.com/a'), 'public_key' => 'k', 'auth_token' => 'a']);
        $request = new LeaveRequest;
        $request->forceFill(['idemp' => $employee->id, 'type' => 'Sick leave', 'start_date' => '2030-04-11', 'end_date' => '2030-04-11', 'reason' => 'Flu', 'status' => LeaveRequest::APPROVED, 'decided_by' => 'tk'])->save();

        $notification = new LeaveRequestDecided($request);
        $this->assertContains(WebPushChannel::class, $notification->via($employee));
        app(WebPushChannel::class)->send($employee, $notification);

        $this->assertSame('Sick leave approved', $this->sender->sent[0]['payload']['title']);
        $this->assertSame(1, $this->sender->sent[0]['count']);
        Carbon::setTestNow();
    }

    public function test_without_keys_nothing_is_sent_and_the_page_says_so(): void
    {
        $this->app->instance(WebPushSender::class, new WebPushSender);
        config(['services.webpush.public_key' => null, 'services.webpush.private_key' => null]);

        $this->actingAs($this->makeUser($this->makeEmployee()))->get('/account/notifications')->assertOk()->assertSee('aren\'t set up on this server yet', false);
        $this->assertSame(0, (new WebPushSender)->send([new PushSubscription], ['title' => 'x', 'body' => 'y']));
    }

    public function test_the_site_can_be_installed(): void
    {
        $this->get('/manifest.webmanifest')->assertOk()->assertHeader('Content-Type', 'application/manifest+json')
            ->assertJsonPath('start_url', '/home')->assertJsonPath('display', 'standalone')->assertJsonCount(3, 'icons');
        $this->assertFileExists(public_path('sw.js'));
        $this->assertFileExists(public_path('offline.html'));
        $this->assertFileExists(public_path('icons/icon-512.png'));

        $this->get('/home')->assertRedirect('/login');
        $this->actingAs($this->makeUser($this->makeEmployee()))->get('/home')->assertRedirect('/my/dtr');
        $this->get('/my/dtr')->assertSee('rel="manifest"', false)->assertSee('Notifications');
    }

    public function test_the_key_command_makes_a_key_pair(): void
    {
        $this->artisan('webpush:keys')->expectsOutputToContain('VAPID_PUBLIC_KEY=')->assertSuccessful();
    }
}

/** Records what would be sent instead of calling push services. */
class FakeWebPushSender extends WebPushSender
{
    public array $sent = [];

    public function enabled(): bool
    {
        return true;
    }

    public function publicKey(): ?string
    {
        return 'BServerKey';
    }

    public function send(iterable $subscriptions, array $payload): int
    {
        $count = collect($subscriptions)->count();
        $this->sent[] = ['count' => $count, 'payload' => $payload];

        return $count;
    }
}
