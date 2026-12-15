<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * Sends already-logged-in users from the login/signup pages to the dashboard.
 */
class guestOnly
{
    public function handle(Request $request, Closure $next)
    {
        if (session()->has('user')) {
            return redirect('/');
        }

        return $next($request);
    }
}
