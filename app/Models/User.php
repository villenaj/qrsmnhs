<?php

namespace App\Models;

use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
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

    /** Roles an admin can give an employee's login on the Users page. */
    public const ROLES = [self::ADMIN, self::TIMEKEEPER, self::EMPLOYEE];

    /** A learner: their own gate attendance only. */
    public const STUDENT = 'Student';
    /** A parent or guardian: the attendance of the learners whose guardian email is theirs. */
    public const PARENT = 'Parent';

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
            'notify_by_email' => 'boolean',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'idemp', 'id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /** Learners whose guardian email is this login's email (any role can be a parent). */
    public function children(): HasMany
    {
        return $this->hasMany(Student::class, 'guardian_email', 'email');
    }

    public function pushSubscriptions(): HasMany
    {
        return $this->hasMany(PushSubscription::class, 'username', 'username');
    }

    /** Where phone notifications for this login go. */
    public function routeNotificationForWebpush()
    {
        return $this->pushSubscriptions;
    }

    public function isStudent(): bool
    {
        return $this->role === self::STUDENT;
    }

    public function isParent(): bool
    {
        return $this->role === self::PARENT;
    }

    /** Has at least one active learner as their child. */
    public function hasChildren(): bool
    {
        return $this->email && $this->children()->where('active', true)->exists();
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

    /**
     * Signing in is blocked for disabled logins, deactivated employees and learners,
     * and parents with no active learner left.
     */
    public function canSignIn(): bool
    {
        if ($this->disabled_at) {
            return false;
        }

        return match ($this->role) {
            self::STUDENT => (bool) $this->student?->active,
            self::PARENT => $this->hasChildren(),
            default => $this->employee?->active ?? false,
        };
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
        return match (true) {
            $this->isStaff() => route('welcome'),
            $this->isStudent() => route('my.attendance'),
            $this->isParent() => route('family'),
            default => route('my.dtr'),
        };
    }
}
