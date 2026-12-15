<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\User;
use App\Notifications\SetUpAccount;
use App\Support\Audit;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\Rules\Password as PasswordRule;

/**
 * Signing in and out, registering, confirming email and passwords.
 *
 * None of the answers given before a correct password reveal whether an email
 * belongs to an employee or has an account.
 */
class AuthController extends Controller
{
	private const WRONG_LOGIN = 'That email and password don\'t match an account.';

	// ----- Sign in -----

	public function login()
	{
		return view('login');
	}

	public function authenticate(Request $request)
	{
		$data = $request->validate(['email' => 'required|email', 'password' => 'required|string']);
		$user = User::where('email', $data['email'])->first();

		if (!$user || !Hash::check($data['password'], $user->password)) {
			return back()->withInput($request->only('email'))->withErrors(['email' => self::WRONG_LOGIN]);
		}
		if (!$user->hasVerifiedEmail()) {
			return back()->withInput($request->only('email'))
				->withErrors(['email' => 'Confirm your email address first: open the link we sent to ' . $user->email . '.'])
				->with('can_resend', true);
		}
		if (!$user->canSignIn()) {
			return back()->withInput($request->only('email'))
				->withErrors(['email' => 'This account is turned off. Ask an administrator if you need access.']);
		}

		if ($user->hasTwoFactor()) {
			$request->session()->regenerate();

			return TwoFactorController::startChallenge($request, $user);
		}

		Auth::login($user);
		$request->session()->regenerate();

		return redirect()->intended($user->homeUrl());
	}

	public function logout(Request $request)
	{
		Auth::logout();
		$request->session()->invalidate();
		$request->session()->regenerateToken();

		return redirect('/login');
	}

	// ----- Registration: an emailed link proves the address before an account exists -----

	public function signup()
	{
		return view('register');
	}

	public function sendSignupLink(Request $request)
	{
		$email = $request->validate(['email' => 'required|email'])['email'];
		$employee = Employee::active()->where('email', $email)->first();

		if ($employee) {
			if (User::where('email', $email)->exists()) {
				// Already registered: a password reset link is the useful thing to send.
				Password::sendResetLink(['email' => $email]);
			} else {
				$employee->notify(new SetUpAccount($employee));
			}
		}

		// Same answer either way.
		return back()->with('status', 'If that email is on an employee record, we\'ve sent it a link to set up the account. Check your inbox (and spam folder).');
	}

	public function completeSignupForm(Employee $employee)
	{
		if (!$employee->active || User::where('email', $employee->email)->exists()) {
			return redirect('/login')->with('status', 'This account is already set up. Sign in, or use "Forgot password?".');
		}

		return view('auth.complete-signup', ['employee' => $employee]);
	}

	public function completeSignup(Request $request, Employee $employee)
	{
		if (!$employee->active || User::where('email', $employee->email)->exists()) {
			return redirect('/login')->with('status', 'This account is already set up. Sign in, or use "Forgot password?".');
		}

		$data = $request->validate([
			'username' => ['required', 'string', 'max:50', 'alpha_dash', 'unique:users,username'],
			'password' => ['required', 'confirmed', PasswordRule::min(8)],
		], ['username.unique' => 'This username is already taken.']);

		$user = new User;
		$user->username = $data['username'];
		$user->idemp = $employee->id;
		$user->email = $employee->email;
		$user->password = Hash::make($data['password']);
		// Employees whose record says Administrator are administrators; everyone else
		// starts as an employee. Admins can change roles on the Users page.
		$user->role = $employee->position === 'Administrator' ? User::ADMIN : User::EMPLOYEE;
		// Opening the emailed link proved the address.
		$user->email_verified_at = now();
		$user->save();

		Audit::as($user->username, fn () => Audit::record('user.registered', "{$user->username} registered as {$user->role}", 'user', $user->username));

		Auth::login($user);
		$request->session()->regenerate();

		return redirect($user->homeUrl())->with('status', 'Welcome! Your account is ready.');
	}

	// ----- Email confirmation for accounts made before registration links -----

	public function verifyEmail(Request $request, string $id, string $hash)
	{
		$user = User::find($id);

		if (!$user || !hash_equals(sha1($user->getEmailForVerification()), $hash)) {
			abort(403, 'This confirmation link is not valid.');
		}

		$user->markEmailAsVerified();

		return redirect('/login')->with('status', 'Your email is confirmed. You can sign in now.');
	}

	public function resendVerification(Request $request)
	{
		$email = $request->validate(['email' => 'required|email'])['email'];
		$user = User::where('email', $email)->first();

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
			function (User $user, string $password) {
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
}
