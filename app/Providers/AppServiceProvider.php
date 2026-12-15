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
        // Logins tied to an employee record (their own DTR and leave).
        Gate::define('employee', fn (User $user) => $user->employee !== null && !$user->isStudent() && !$user->isParent());
        Gate::define('student', fn (User $user) => $user->isStudent() && $user->student !== null);
        // Anyone whose email is a learner's guardian email, whatever their role.
        Gate::define('family', fn (User $user) => $user->hasChildren());
        // Learner attendance: staff see every section; an employee sees the sections they advise.
        Gate::define('learners', fn (User $user) => $user->isStaff()
            || ($user->employee && \App\Models\Student::active()->advisedBy($user->employee)->exists()));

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

        RateLimiter::for('scans', fn (Request $request) => Limit::perMinute(600)->by('token:' . ($request->user()?->currentAccessToken()?->id ?? $request->ip())));
    }
}
