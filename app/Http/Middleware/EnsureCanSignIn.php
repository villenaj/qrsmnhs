<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Signs out a user whose login was turned off, or whose employee record was
 * deactivated, since they signed in.
 */
class EnsureCanSignIn
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();

        if ($user && !$user->canSignIn()) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            if ($request->expectsJson()) {
                abort(401);
            }

            return redirect('/login')->withErrors(['email' => 'This account is turned off. Ask an administrator if you need access.']);
        }

        return $next($request);
    }
}
