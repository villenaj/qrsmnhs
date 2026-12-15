<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Only lets signed-in administrators through.
 *
 * Applied as a route group in routes/web.php so that every page *and* every
 * form/JSON endpoint behind it is protected.
 */
class userAuth
{
    public function handle(Request $request, Closure $next)
    {
        $user = Auth::user();

        if (!$user || !$user->isAdmin()) {
            if ($user) {
                Auth::logout();
            }

            if ($request->expectsJson() || $request->ajax()) {
                abort(401);
            }

            return redirect('login');
        }

        return $next($request);
    }
}
