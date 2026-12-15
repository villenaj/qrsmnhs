<?php

namespace App\Http\Controllers;

use App\Models\employee;
use App\Models\user;
use Carbon\Carbon;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\Rules\Password as PasswordRule;

class userController extends Controller
{
	// ----- Sign in (two steps: email, then password) -----

	public function login()
	{
		return view('login');
	}

	public function checkEmail(Request $request)
	{
		$email = $request->validate(['email' => 'required|email'])['email'];

		if (!employee::where('email', $email)->exists()) {
			return redirect('login')->withInput()->withErrors(['email' => 'Email does not exist. Please contact administrators.']);
		}

		$user = user::where('email', $email)->first();
		if (!$user) {
			return redirect('signup')->with('signup_email', $email)->with('message', 'You need to register your email first.');
		}
		if (!$user->isAdmin()) {
			return redirect('login')->withInput()->withErrors(['email' => 'You are not an administrator. You do not have privilege to access the panel.']);
		}

		return redirect('login')->with('login_email', $email);
	}

	public function userAuth(Request $request)
	{
		$data = $request->validate(['email' => 'required|email', 'password' => 'required|string']);
		$user = user::where('email', $data['email'])->first();

		$backToPassword = fn (string $message) => redirect('login')
			->with('login_email', $data['email'])
			->withErrors(['password' => $message]);

		if (!$user || !employee::where('email', $data['email'])->exists()) {
			return redirect('login')->withErrors(['email' => 'The email you entered has no account.']);
		}
		if (!$user->isAdmin()) {
			return redirect('login')->withErrors(['email' => 'You are not an administrator. You do not have privilege to access the panel.']);
		}
		if (!Hash::check($data['password'], $user->password)) {
			return $backToPassword('The password is incorrect.');
		}
		if (!$user->hasVerifiedEmail()) {
			return $backToPassword('Confirm your email address first: open the link we sent to ' . $user->email . '.')
				->with('can_resend', true);
		}

		Auth::login($user);
		$request->session()->regenerate();

		return redirect()->intended(route('welcome'));
	}

	public function logout(Request $request)
	{
		Auth::logout();
		$request->session()->invalidate();
		$request->session()->regenerateToken();

		return redirect('/login');
	}

	// ----- Registration and email confirmation -----

	public function signup()
	{
		return view('register');
	}

	public function saveRegistration(Request $request)
	{
		$data = $request->validate([
			'username' => ['required', 'string', 'max:50', 'alpha_dash', 'unique:users,username'],
			'email' => ['required', 'email', 'unique:users,email'],
			'password' => ['required', 'confirmed', PasswordRule::min(8)],
		], [
			'email.unique' => 'This email is already registered.',
			'username.unique' => 'This username is already taken.',
		]);

		$employee = employee::where('email', $data['email'])->first();
		if (!$employee) {
			return back()->withInput()->withErrors(['email' => 'Email does not exist. Please contact administrators.']);
		}

		$newUser = new user;
		$newUser->username = $data['username'];
		$newUser->idemp = $employee->id;
		$newUser->email = $data['email'];
		$newUser->password = Hash::make($data['password']);
		$newUser->role = $employee->position === 'Administrator' ? 'Admin' : 'User';
		$newUser->save();

		$newUser->sendEmailVerificationNotification();

		return redirect('/login')->with('status', "Almost done: open the link we sent to {$newUser->email} to confirm your account, then sign in.");
	}

	/** The link in the confirmation email. */
	public function verifyEmail(Request $request, string $id, string $hash)
	{
		$user = user::find($id);

		if (!$user || !hash_equals(sha1($user->getEmailForVerification()), $hash)) {
			abort(403, 'This confirmation link is not valid.');
		}

		$user->markEmailAsVerified();

		return redirect('/login')->with('status', 'Your email is confirmed. You can sign in now.');
	}

	public function resendVerification(Request $request)
	{
		$email = $request->validate(['email' => 'required|email'])['email'];
		$user = user::where('email', $email)->first();

		if ($user && !$user->hasVerifiedEmail()) {
			$user->sendEmailVerificationNotification();
		}

		return redirect('/login')->with('status', 'If that account still needs confirming, a new link is on its way.');
	}

	// ----- Forgotten password -----

	public function forgotPassword()
	{
		return view('auth.forgot-password');
	}

	public function sendResetLink(Request $request)
	{
		$request->validate(['email' => 'required|email']);

		$status = Password::sendResetLink($request->only('email'));

		if ($status === Password::RESET_THROTTLED) {
			return back()->withInput()->withErrors(['email' => __($status)]);
		}

		// Same answer whether or not the email has an account.
		return back()->with('status', 'If that email has an account, a link to reset the password is on its way.');
	}

	public function resetPasswordForm(Request $request, string $token)
	{
		return view('auth.reset-password', ['token' => $token, 'email' => $request->query('email')]);
	}

	public function resetPassword(Request $request)
	{
		$request->validate([
			'token' => 'required',
			'email' => 'required|email',
			'password' => ['required', 'confirmed', PasswordRule::min(8)],
		]);

		$status = Password::reset(
			$request->only('email', 'password', 'password_confirmation', 'token'),
			function (user $user, string $password) {
				$user->password = Hash::make($password);
				// Following a link sent to the address also proves the address is theirs.
				if (!$user->hasVerifiedEmail()) {
					$user->email_verified_at = now();
				}
				$user->save();
				event(new PasswordReset($user));
			},
		);

		if ($status !== Password::PASSWORD_RESET) {
			return back()->withInput($request->only('email'))->withErrors(['email' => __($status)]);
		}

		return redirect('/login')->with('status', 'Your password has been changed. You can sign in now.');
	}

	// ----- Change password while signed in -----

	public function changePasswordForm()
	{
		return view('auth.change-password');
	}

	public function changePassword(Request $request)
	{
		$data = $request->validate([
			'current_password' => ['required', 'current_password'],
			'password' => ['required', 'confirmed', PasswordRule::min(8), 'different:current_password'],
		]);

		$user = $request->user();
		$user->password = Hash::make($data['password']);
		$user->save();

		return redirect()->route('password.change')->with('status', 'Your password has been changed.');
	}

	// ----- Dashboard -----

	public function welcome()
	{
		$today = Carbon::today();

		$countday = DB::table('attendances')->whereDate('date', $today)->count();
		$countmonth = DB::table('attendances')
			->whereYear('date', $today->year)
			->whereMonth('date', $today->month)
			->count();
		$countevent = DB::table('events')->where('start', '>', Carbon::now())->count();
		$countemp = DB::table('employees')->count();

		return view('welcome')
			->with('countday', $countday)
			->with('countmonth', $countmonth)
			->with('countevent', $countevent)
			->with('countemp', $countemp);
	}
}
