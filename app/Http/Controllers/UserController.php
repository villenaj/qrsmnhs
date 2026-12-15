<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Logins: roles, and turning a login off without deleting it. */
class UserController extends Controller
{
	public function index()
	{
		return view('users', [
			'users' => User::with(['employee', 'student', 'children'])->orderBy('role')->orderBy('username')->get(),
			'roles' => User::ROLES,
		]);
	}

	public function update(Request $request, $username)
	{
		$user = User::findOrFail($username);
		// Learner and parent logins keep their role; only an employee's login can become staff.
		$roles = ($user->isStudent() || $user->isParent()) ? [$user->role] : User::ROLES;
		$data = $request->validate([
			'role' => ['required', Rule::in($roles)],
			'enabled' => ['required', 'boolean'],
		]);
		$enabled = (bool) $data['enabled'];

		if ($user->is($request->user()) && ($data['role'] !== User::ADMIN || !$enabled)) {
			return back()->withErrors(['user' => 'You can\'t remove your own admin access. Ask another administrator.']);
		}
		$otherAdmins = User::where('role', User::ADMIN)->whereNull('disabled_at')->where('username', '!=', $user->username)->count();
		if ($user->isAdmin() && !$user->disabled_at && ($data['role'] !== User::ADMIN || !$enabled) && $otherAdmins === 0) {
			return back()->withErrors(['user' => 'There must always be at least one administrator.']);
		}

		$before = ['role' => $user->role, 'login' => $user->disabled_at ? 'off' : 'on'];
		$user->role = $data['role'];
		$user->disabled_at = $enabled ? null : ($user->disabled_at ?? now());
		$user->save();

		if ($changes = Audit::diff($before, ['role' => $user->role, 'login' => $enabled ? 'on' : 'off'])) {
			Audit::record('user.updated', "Changed {$user->username}'s access", 'user', $user->username, $changes);
		}

		return back()->with('message', "Saved {$user->username}.");
	}

	/** For someone who lost their phone and their recovery codes: they set it up again when they next sign in. */
	public function resetTwoFactor(Request $request, $username)
	{
		$user = User::findOrFail($username);
		if ($user->is($request->user())) {
			return back()->withErrors(['user' => 'Change your own two-step sign-in on the Two-step sign-in page.']);
		}

		$user->clearTwoFactor();
		$user->save();
		Audit::record('user.two_factor_reset', "Reset {$user->username}'s two-step sign-in", 'user', $user->username);

		return back()->with('message', "Reset {$user->username}'s two-step sign-in. " . ($user->mustUseTwoFactor() ? 'They must set it up again after signing in.' : ''));
	}
}
