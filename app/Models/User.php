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
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'disabled_at' => 'datetime',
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

    /** Where to go after signing in. */
    public function homeUrl(): string
    {
        return $this->isStaff() ? route('welcome') : route('my.dtr');
    }
}
