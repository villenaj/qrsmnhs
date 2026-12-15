<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * Roles that must use two-step sign-in (see config/auth.php) are sent to set
 * it up before they can use the rest of the site.
 */
class EnsureTwoFactor
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();

        if ($user && $user->mustUseTwoFactor() && !$user->hasTwoFactor()
            && !$request->routeIs('two-factor', 'two-factor.*', 'password.change', 'password.change.update', 'logout')) {
            if ($request->expectsJson()) {
                abort(403, 'Set up two-step sign-in first.');
            }

            return redirect()->route('two-factor')->with('status', 'Your role needs two-step sign-in. Set it up to continue.');
        }

        return $next($request);
    }
}
