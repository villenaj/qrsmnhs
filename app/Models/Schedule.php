<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Working hours for a group of employees.
 *
 * split:    a morning and an afternoon session, four scans a day (AM in/out, PM in/out).
 * straight: one shift with a time in and a time out. If it ends earlier than it
 *           starts (e.g. 19:00–07:00) it ends the next day; the record belongs
 *           to the day the shift started.
 *
 * grace_minutes: arriving up to this many minutes after the start isn't late.
 *                Beyond it, lateness counts from the scheduled start.
 * flex_until:    flexible hours. Arrive any time from the start until this time
 *                and work the scheduled number of hours; late means after this
 *                time, undertime means fewer hours than scheduled.
 */
class Schedule extends Model
{
    public const SPLIT = 'split';
    public const STRAIGHT = 'straight';

    protected $fillable = ['name', 'type', 'am_in', 'am_out', 'pm_in', 'pm_out', 'shift_start', 'shift_end', 'workdays', 'grace_minutes', 'flex_until'];

    public function employees(): HasMany
    {
        return $this->hasMany(Employee::class);
    }

    /** The office hours in config/attendance.php, for employees without a schedule. */
    public static function officeDefault(): self
    {
        $schedule = new self([
            'name' => 'Office hours',
            'type' => self::SPLIT,
            'am_in' => config('attendance.schedule.am_in'),
            'am_out' => config('attendance.schedule.am_out'),
            'pm_in' => config('attendance.schedule.pm_in'),
            'pm_out' => config('attendance.schedule.pm_out'),
            'workdays' => implode(',', config('attendance.workdays')),
            'grace_minutes' => (int) config('attendance.grace_minutes'),
            'flex_until' => config('attendance.flex_until') ?: null,
        ]);
        $schedule->isOfficeDefault = true;

        return $schedule;
    }

    public bool $isOfficeDefault = false;

    public function isFlexible(): bool
    {
        return (bool) $this->flex_until;
    }

    /**
     * Minutes late for an arrival, given when lateness starts. Within the grace
     * period it's 0; beyond it, all the minutes since $start count.
     */
    public function lateMinutes(Carbon $start, ?Carbon $arrival): int
    {
        if (!$arrival || !$arrival->gt($start)) {
            return 0;
        }
        $minutes = (int) floor($start->diffInMinutes($arrival));

        return $minutes <= (int) $this->grace_minutes ? 0 : $minutes;
    }

    /** Grace period and flexible hours, for showing with the hours; '' if neither. */
    public function rulesLabel(): string
    {
        $parts = [];
        if ($this->isFlexible()) {
            $parts[] = 'flexible: in by ' . $this->flex_until;
        }
        if ((int) $this->grace_minutes > 0) {
            $parts[] = $this->grace_minutes . ' min grace';
        }

        return implode(', ', $parts);
    }

    public function isStraight(): bool
    {
        return $this->type === self::STRAIGHT;
    }

    /** @return int[] ISO weekdays, 1 = Monday */
    public function workdayNumbers(): array
    {
        return array_values(array_filter(array_map('intval', explode(',', (string) $this->workdays))));
    }

    public function worksOn(Carbon $date): bool
    {
        return in_array($date->dayOfWeekIso, $this->workdayNumbers(), true);
    }

    /** Before this time a scan belongs to the morning. */
    public function noon(): string
    {
        return $this->isOfficeDefault ? config('attendance.noon') : $this->am_out;
    }

    /** From noon until this time, someone still checked in this morning is checked out. */
    public function afternoonStart(): string
    {
        return $this->isOfficeDefault ? config('attendance.pm_start') : $this->pm_in;
    }

    /** Whether a straight shift ends on the next day. */
    public function endsNextDay(): bool
    {
        return $this->isStraight() && $this->shift_end <= $this->shift_start;
    }

    /** Start and end of a straight shift that starts on $date. */
    public function shiftWindow(Carbon $date): array
    {
        $start = Carbon::parse($date->toDateString() . ' ' . $this->shift_start);
        $end = Carbon::parse($date->toDateString() . ' ' . $this->shift_end);
        if ($end->lte($start)) {
            $end->addDay();
        }

        return [$start, $end];
    }

    public function hoursLabel(): string
    {
        if ($this->isStraight()) {
            return $this->shift_start . '–' . $this->shift_end . ($this->endsNextDay() ? ' (next day)' : '');
        }

        return "{$this->am_in}–{$this->am_out}, {$this->pm_in}–{$this->pm_out}";
    }

    public function workdaysLabel(): string
    {
        $names = [1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'];
        $days = $this->workdayNumbers();
        if ($days === [1, 2, 3, 4, 5]) {
            return 'Mon–Fri';
        }
        if ($days === [1, 2, 3, 4, 5, 6]) {
            return 'Mon–Sat';
        }
        if (count($days) === 7) {
            return 'Every day';
        }

        return implode(', ', array_map(fn ($d) => $names[$d] ?? $d, $days));
    }
}
