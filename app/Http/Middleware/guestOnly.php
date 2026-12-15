<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Sends already signed-in users from the login and registration pages to the dashboard.
 */
class guestOnly
{
    public function handle(Request $request, Closure $next)
    {
        if (Auth::check()) {
            return redirect('/');
        }

        return $next($request);
    }
}
