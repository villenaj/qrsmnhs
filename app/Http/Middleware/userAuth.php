<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * Only lets logged-in administrators through.
 *
 * Applied as a route group in routes/web.php so that every page *and* every
 * form/JSON endpoint behind it is protected, not just a list of paths.
 */
class userAuth
{
    public function handle(Request $request, Closure $next)
    {
        $user = session('user');

        if (!$user || $user->role !== 'Admin') {
            session()->forget('user');

            if ($request->expectsJson() || $request->ajax()) {
                abort(401);
            }

            return redirect('login');
        }

        return $next($request);
    }
}
