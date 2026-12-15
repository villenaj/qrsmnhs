<?php

namespace App\Providers;

use App\Models\User;
use App\Support\PhotoStore;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(PhotoStore::class, fn () => new PhotoStore(config('services.cloudinary.url')));
    }

    public function boot(): void
    {
        // Older MySQL versions (e.g. ClearDB) can't index longer utf8mb4 strings.
        Schema::defaultStringLength(191);

        // Roles: admins can do everything; timekeepers handle attendance; employees see their own DTR.
        Gate::define('staff', fn (User $user) => $user->isStaff());
        Gate::define('admin', fn (User $user) => $user->isAdmin());

        // Each limit has its own counter, keyed by the email being used as well as
        // the IP, so staff sharing the school's internet connection don't lock
        // each other out.
        $email = fn (Request $request) => strtolower((string) $request->input('email'));

        RateLimiter::for('login', fn (Request $request) => [
            Limit::perMinute(10)->by('email:' . $email($request) . '|' . $request->ip()),
            Limit::perMinute(60)->by('ip:' . $request->ip()),
        ]);

        // Anything that sends an email.
        RateLimiter::for('email-links', fn (Request $request) => [
            Limit::perMinute(3)->by('email:' . $email($request)),
            Limit::perMinute(30)->by('ip:' . $request->ip()),
        ]);

        RateLimiter::for('scans', fn (Request $request) => Limit::perMinute(120)->by('token:' . ($request->user()?->currentAccessToken()?->id ?? $request->ip())));
    }
}
