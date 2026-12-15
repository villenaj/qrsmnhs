<?php

namespace App\Support;

use App\Models\attendance;
use App\Models\employee;
use Carbon\Carbon;
use Carbon\CarbonPeriod;

/**
 * Builds one employee's daily time record (DTR) for a month: the four scan
 * times per day, minutes late and undertime, and absences.
 *
 * Office hours, working days and holidays come from config/attendance.php.
 */
class DtrCalculator
{
    /**
     * @return array{employee: employee, month: Carbon, days: array<int, array>, totals: array}
     */
    public function month(employee $employee, int $year, int $month, ?Carbon $today = null): array
    {
        $today = ($today ?: Carbon::today())->copy()->startOfDay();
        $first = Carbon::create($year, $month, 1)->startOfDay();
        $last = $first->copy()->endOfMonth()->startOfDay();
        $startDate = $employee->startdate ? Carbon::parse($employee->startdate)->startOfDay() : null;

        $rows = attendance::where('idemp', $employee->id)
            ->whereBetween('date', [$first->toDateString(), $last->toDateString()])
            ->get()
            ->keyBy(fn ($row) => Carbon::parse($row->date)->toDateString());

        $days = [];
        $totals = ['present' => 0.0, 'absent' => 0.0, 'late_minutes' => 0, 'late_count' => 0, 'undertime_minutes' => 0];

        foreach (CarbonPeriod::create($first, $last) as $date) {
            $key = $date->toDateString();
            $row = $rows->get($key);
            $day = [
                'date' => $date->copy(),
                'amin' => $this->time($row?->amin),
                'amout' => $this->time($row?->amout),
                'pmin' => $this->time($row?->pmin),
                'pmout' => $this->time($row?->pmout),
                'late' => 0,
                'undertime' => 0,
                'status' => null,
            ];

            if (!$this->isWorkday($date)) {
                $day['status'] = $row ? 'worked (day off)' : 'day off';
            } elseif ($date->gt($today) || ($startDate && $date->lt($startDate))) {
                $day['status'] = '';
            } else {
                $this->measure($day, $date);
                $morning = (bool) $day['amin'];
                $afternoon = (bool) $day['pmin'];

                if ($morning && $afternoon) {
                    $day['status'] = 'present';
                    $totals['present'] += 1;
                } elseif ($morning || $afternoon) {
                    $day['status'] = $morning ? 'half day (AM)' : 'half day (PM)';
                    $totals['present'] += 0.5;
                    // Today's afternoon may still be to come.
                    if (!$date->eq($today)) {
                        $totals['absent'] += 0.5;
                    }
                } elseif ($date->eq($today)) {
                    $day['status'] = 'no scan yet';
                } else {
                    $day['status'] = 'absent';
                    $totals['absent'] += 1;
                }

                $totals['late_minutes'] += $day['late'];
                $totals['late_count'] += $day['late'] > 0 ? 1 : 0;
                $totals['undertime_minutes'] += $day['undertime'];
            }

            $days[] = $day;
        }

        return ['employee' => $employee, 'month' => $first, 'days' => $days, 'totals' => $totals];
    }

    /** Fills in minutes late and undertime for one day. */
    private function measure(array &$day, Carbon $date): void
    {
        $scheduled = fn (string $key) => Carbon::parse($date->toDateString() . ' ' . config("attendance.schedule.$key"));
        // Whole minutes from $from to $to, or 0 if $to isn't later.
        $gap = fn (?Carbon $from, ?Carbon $to) => $from && $to && $to->gt($from) ? (int) floor($from->diffInMinutes($to)) : 0;

        // Late: arrived after the start of the morning / afternoon.
        $day['late'] = $gap($scheduled('am_in'), $day['amin']) + $gap($scheduled('pm_in'), $day['pmin']);

        // Undertime: left before the end of the morning / afternoon.
        $day['undertime'] = $gap($day['amout'], $scheduled('am_out')) + $gap($day['pmout'], $scheduled('pm_out'));
    }

    private function isWorkday(Carbon $date): bool
    {
        return in_array($date->dayOfWeekIso, config('attendance.workdays'), true)
            && !in_array($date->toDateString(), config('attendance.holidays'), true);
    }

    private function time($value): ?Carbon
    {
        return $value ? Carbon::parse($value) : null;
    }
}
