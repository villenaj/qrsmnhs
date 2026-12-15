<?php

namespace App\Models;

use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable implements MustVerifyEmail
{
    use HasFactory, Notifiable;

    /** Everything, including users, scanner devices, schedules and removing records. */
    public const ADMIN = 'Admin';
    /** Attendance: corrections, leave, holidays, verifying DTRs, events. */
    public const TIMEKEEPER = 'Timekeeper';
    /** Their own DTR only. */
    public const EMPLOYEE = 'Employee';

    public const ROLES = [self::ADMIN, self::TIMEKEEPER, self::EMPLOYEE];

    // The users table is keyed by username, not an auto-increment id.
    protected $primaryKey = 'username';
    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'username',
        'email',
        'password',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_secret',
        'two_factor_recovery_codes',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'disabled_at' => 'datetime',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:array',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'idemp', 'id');
    }

    public function isAdmin(): bool
    {
        return $this->role === self::ADMIN;
    }

    /** Admins and timekeepers: can see and manage everyone's attendance. */
    public function isStaff(): bool
    {
        return in_array($this->role, [self::ADMIN, self::TIMEKEEPER], true);
    }

    /** Signing in is blocked for disabled logins and deactivated employees. */
    public function canSignIn(): bool
    {
        return !$this->disabled_at && ($this->employee?->active ?? false);
    }

    /** Two-step sign-in is set up. */
    public function hasTwoFactor(): bool
    {
        return $this->two_factor_confirmed_at !== null && $this->two_factor_secret;
    }

    /** Whether this role must use two-step sign-in (TWO_FACTOR_REQUIRED_ROLES, default Admin). */
    public function mustUseTwoFactor(): bool
    {
        return in_array($this->role, config('auth.two_factor.required_roles'), true);
    }

    public function clearTwoFactor(): void
    {
        $this->two_factor_secret = null;
        $this->two_factor_recovery_codes = null;
        $this->two_factor_confirmed_at = null;
        $this->two_factor_last_step = null;
    }

    /** Where to go after signing in. */
    public function homeUrl(): string
    {
        return $this->isStaff() ? route('welcome') : route('my.dtr');
    }
}
