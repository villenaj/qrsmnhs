<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One employee's month: certified by the employee, verified by a timekeeper or admin. */
class DtrSignoff extends Model
{
    protected $fillable = ['idemp', 'month', 'certified_at', 'verified_by', 'verified_at'];

    protected function casts(): array
    {
        return ['certified_at' => 'datetime', 'verified_at' => 'datetime'];
    }

    public static function for($employeeId, string $month): ?self
    {
        return self::where('idemp', $employeeId)->where('month', $month)->first();
    }

    public static function isVerified($employeeId, string $month): bool
    {
        return (bool) self::for($employeeId, $month)?->verified_at;
    }
}
