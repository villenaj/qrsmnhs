<?php

namespace App\Http\Controllers;

use App\Models\PushSubscription;
use App\Support\WebPushSender;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** The Notifications page: phone notifications on this device, and email for parents. */
class NotificationController extends Controller
{
	/**
	 * Push services browsers use. A subscription must point at one of them, so a
	 * signed-in user can't make the server send requests anywhere else.
	 */
	private const PUSH_HOSTS = ['fcm.googleapis.com', 'android.googleapis.com', 'push.services.mozilla.com', 'push.apple.com', 'notify.windows.com'];

	public function show(Request $request, WebPushSender $sender)
	{
		$user = $request->user();

		return view('notifications', [
			'pushReady' => $sender->enabled(),
			'publicKey' => $sender->publicKey(),
			'devices' => $user->pushSubscriptions()->latest()->get(),
			'hasChildren' => $user->hasChildren(),
		]);
	}

	public function subscribe(Request $request)
	{
		$data = $request->validate([
			'endpoint' => ['required', 'string', 'url:https', 'max:2000', function ($attribute, $value, $fail) {
				if (!self::isPushService((string) parse_url($value, PHP_URL_HOST))) {
					$fail('That isn\'t a known push service.');
				}
			}],
			'keys.p256dh' => 'required|string|max:255',
			'keys.auth' => 'required|string|max:255',
			'contentEncoding' => 'nullable|in:aesgcm,aes128gcm',
		]);

		// The same browser signed in as someone else now belongs to this login.
		PushSubscription::updateOrCreate(
			['endpoint_hash' => PushSubscription::hashEndpoint($data['endpoint'])],
			[
				'username' => $request->user()->username,
				'endpoint' => $data['endpoint'],
				'public_key' => $data['keys']['p256dh'],
				'auth_token' => $data['keys']['auth'],
				'content_encoding' => $data['contentEncoding'] ?? 'aes128gcm',
				'device' => Str::limit(self::deviceName((string) $request->userAgent()), 100, ''),
			],
		);

		return response()->json(['message' => 'Notifications are on for this device.']);
	}

	public function unsubscribe(Request $request)
	{
		$endpoint = (string) $request->input('endpoint');
		$request->user()->pushSubscriptions()->where('endpoint_hash', PushSubscription::hashEndpoint($endpoint))->delete();

		return response()->json(['message' => 'Notifications are off for this device.']);
	}

	/** Turns off notifications on a device from the list (e.g. a lost phone). */
	public function forget(Request $request, $id)
	{
		$request->user()->pushSubscriptions()->whereKey($id)->delete();

		return back()->with('message', 'That device won\'t be notified any more.');
	}

	public function test(Request $request, WebPushSender $sender)
	{
		$sent = $sender->send($request->user()->pushSubscriptions()->get(), [
			'title' => 'Notifications work',
			'body' => 'This device will be notified by ' . config('app.name') . '.',
			'url' => route('notifications'),
			'tag' => 'test',
		]);

		return $request->expectsJson()
			? response()->json(['sent' => $sent])
			: back()->with('message', $sent ? "Sent a test notification to $sent device(s)." : 'No device received it. Turn notifications on first.');
	}

	public function email(Request $request)
	{
		$data = $request->validate(['notify_by_email' => 'required|boolean']);
		$request->user()->forceFill(['notify_by_email' => (bool) $data['notify_by_email']])->save();

		return back()->with('message', $data['notify_by_email'] ? 'You\'ll also get an email for each arrival and departure.' : 'Emails for arrivals and departures are off.');
	}

	public static function isPushService(string $host): bool
	{
		$host = strtolower($host);
		foreach (self::PUSH_HOSTS as $allowed) {
			if ($host === $allowed || str_ends_with($host, '.' . $allowed)) {
				return true;
			}
		}

		return false;
	}

	/** "Chrome on Android" from a user agent, for the device list. */
	private static function deviceName(string $agent): string
	{
		$browser = match (true) {
			str_contains($agent, 'Edg/') => 'Edge',
			str_contains($agent, 'SamsungBrowser') => 'Samsung Internet',
			str_contains($agent, 'Firefox') => 'Firefox',
			str_contains($agent, 'Chrome') => 'Chrome',
			str_contains($agent, 'Safari') => 'Safari',
			default => 'Browser',
		};
		$system = match (true) {
			str_contains($agent, 'Android') => 'Android',
			str_contains($agent, 'iPhone'), str_contains($agent, 'iPad') => 'iPhone/iPad',
			str_contains($agent, 'Windows') => 'Windows',
			str_contains($agent, 'Mac OS') => 'Mac',
			str_contains($agent, 'Linux') => 'Linux',
			default => 'a device',
		};

		return "$browser on $system";
	}
}
