<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Audit;
use App\Support\TwoFactor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Two-step sign-in: the code step after the password, and the page where a
 * user sets it up, turns it off or gets new recovery codes.
 */
class TwoFactorController extends Controller
{
	/** How long after the password the code must be entered. */
	private const CHALLENGE_MINUTES = 5;

	// ----- Signing in -----

	/** Called by the login form after a correct password, for a user with two-step sign-in. */
	public static function startChallenge(Request $request, User $user)
	{
		$request->session()->put('two_factor.login', ['user' => $user->username, 'at' => now()->timestamp]);

		return redirect()->route('login.two-factor');
	}

	public function challenge(Request $request)
	{
		if (!$this->pendingUser($request)) {
			return redirect()->route('login');
		}

		return view('auth.two-factor-challenge');
	}

	public function verifyChallenge(Request $request, TwoFactor $twoFactor)
	{
		$code = $request->validate(['code' => ['required', 'string', 'max:20']])['code'];
		$user = $this->pendingUser($request);
		if (!$user) {
			return redirect()->route('login')->withErrors(['email' => 'That took too long. Sign in again.']);
		}

		if (!$twoFactor->attempt($user, $code)) {
			return back()->withErrors(['code' => 'That code isn\'t right. Check the time on your phone, or use a recovery code.']);
		}

		$request->session()->forget('two_factor.login');
		Auth::login($user);
		$request->session()->regenerate();

		return redirect()->intended($user->homeUrl());
	}

	private function pendingUser(Request $request): ?User
	{
		$pending = $request->session()->get('two_factor.login');
		if (!$pending || now()->timestamp - $pending['at'] > self::CHALLENGE_MINUTES * 60) {
			return null;
		}
		$user = User::find($pending['user']);

		return $user && $user->canSignIn() && $user->hasTwoFactor() ? $user : null;
	}

	// ----- Settings -----

	public function show(Request $request, TwoFactor $twoFactor)
	{
		$user = $request->user();
		$secret = $request->session()->get('two_factor.setup');

		return view('auth.two-factor', [
			'user' => $user,
			'setupSecret' => $secret,
			'qr' => $secret ? $twoFactor->qrSvg($user, $secret) : null,
			'recoveryCodes' => session('two_factor.codes'),
		]);
	}

	/** Step 1: a new secret to scan, kept in the session until confirmed. */
	public function start(Request $request, TwoFactor $twoFactor)
	{
		$request->session()->put('two_factor.setup', $twoFactor->newSecret());

		return redirect()->route('two-factor');
	}

	/** Step 2: a code from the app proves it was set up; then it's switched on. */
	public function confirm(Request $request, TwoFactor $twoFactor)
	{
		$code = $request->validate(['code' => ['required', 'string', 'max:20']])['code'];
		$secret = $request->session()->get('two_factor.setup');
		if (!$secret) {
			return redirect()->route('two-factor');
		}

		$step = $twoFactor->verify($secret, $code);
		if ($step === null) {
			return back()->withErrors(['code' => 'That code isn\'t right. Scan the QR code again and enter the code the app shows now.']);
		}

		$user = $request->user();
		$codes = $twoFactor->newRecoveryCodes();
		$user->two_factor_secret = $secret;
		$user->two_factor_recovery_codes = $codes;
		$user->two_factor_confirmed_at = now();
		$user->two_factor_last_step = $step;
		$user->save();
		$request->session()->forget('two_factor.setup');
		Audit::record('user.two_factor_on', "{$user->username} turned on two-step sign-in", 'user', $user->username);

		return redirect()->route('two-factor')
			->with('two_factor.codes', $codes)
			->with('status', 'Two-step sign-in is on.');
	}

	public function disable(Request $request)
	{
		$request->validate(['password' => ['required', 'current_password']]);
		$user = $request->user();
		if ($user->mustUseTwoFactor()) {
			return back()->withErrors(['password' => 'Your role must use two-step sign-in, so it can\'t be turned off. To move it to a new phone, set it up again.']);
		}

		$user->clearTwoFactor();
		$user->save();
		Audit::record('user.two_factor_off', "{$user->username} turned off two-step sign-in", 'user', $user->username);

		return redirect()->route('two-factor')->with('status', 'Two-step sign-in is off.');
	}

	public function newRecoveryCodes(Request $request, TwoFactor $twoFactor)
	{
		$request->validate(['password' => ['required', 'current_password']]);
		$user = $request->user();
		abort_unless($user->hasTwoFactor(), 404);

		$codes = $twoFactor->newRecoveryCodes();
		$user->two_factor_recovery_codes = $codes;
		$user->save();
		Audit::record('user.recovery_codes', "{$user->username} made new recovery codes", 'user', $user->username);

		return redirect()->route('two-factor')->with('two_factor.codes', $codes)->with('status', 'New recovery codes made. The old ones no longer work.');
	}
}
