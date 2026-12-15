<?php

namespace App\Support;

use App\Models\Attendance;
use App\Models\DtrSignoff;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\Leave;
use App\Models\ScanLog;
use App\Models\Schedule;
use Carbon\Carbon;
use Carbon\CarbonPeriod;

/**
 * Builds one employee's daily time record (DTR) for a month: the scan times per
 * day, minutes late and undertime, absences, leave and holidays.
 *
 * Hours and working days come from the employee's schedule (or the office hours
 * in config/attendance.php). Holidays come from the Holidays page and from
 * ATTENDANCE_HOLIDAYS; leave and official business from the DTR page.
 */
class DtrCalculator
{
    /**
     * @return array{employee: Employee, month: Carbon, schedule: Schedule, days: array<int, array>, totals: array, signoff: ?DtrSignoff}
     */
    public function month(Employee $employee, int $year, int $month, ?Carbon $today = null): array
    {
        $now = $today ? $today->copy() : Carbon::now();
        $today = $now->copy()->startOfDay();
        $first = Carbon::create($year, $month, 1)->startOfDay();
        $last = $first->copy()->endOfMonth()->startOfDay();
        $startDate = $employee->startdate ? Carbon::parse($employee->startdate)->startOfDay() : null;
        $schedule = $employee->workSchedule();

        $rows = Attendance::where('idemp', $employee->id)
            ->whereBetween('date', [$first->toDateString(), $last->toDateString()])
            ->get()
            ->keyBy(fn ($row) => Carbon::parse($row->date)->toDateString());

        // Scans saved on a phone while offline, matched to the times on each day.
        $offlineScans = ScanLog::with('device')
            ->where('idemp', $employee->id)
            ->where('offline', true)
            ->where('status', 'recorded')
            ->whereNull('undone_at')
            ->whereBetween('scanned_at', [$first->toDateTimeString(), $last->copy()->addDays(2)->toDateTimeString()])
            ->get()
            ->keyBy(fn ($log) => $log->scanned_at->format('Y-m-d H:i:s'));
        $offlineToCheck = 0;

        $holidays = $this->holidays($first, $last);
        $leaves = Leave::where('idemp', $employee->id)
            ->where('start_date', '<=', $last->toDateString())
            ->where('end_date', '>=', $first->toDateString())
            ->get();

        $days = [];
        $totals = ['present' => 0.0, 'absent' => 0.0, 'leave' => 0.0, 'late_minutes' => 0, 'late_count' => 0, 'undertime_minutes' => 0];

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
                'attendance_id' => $row?->idattend,
                'edited' => $row?->edited_at ? ['by' => $row->edited_by, 'reason' => $row->edit_reason, 'at' => $row->edited_at] : null,
                'offline' => [],
                'offline_check' => false,
            ];
            foreach (['amin', 'amout', 'pmin', 'pmout'] as $slot) {
                if ($day[$slot] && ($scan = $offlineScans->get($day[$slot]->format('Y-m-d H:i:s')))) {
                    $day['offline'][] = $scan;
                    if ($scan->concerns()) {
                        $day['offline_check'] = true;
                        $offlineToCheck++;
                    }
                }
            }

            // What excuses each half of the day (a holiday name or a leave type).
            $excused = $this->excused($date, $holidays, $leaves);

            if (!$schedule->worksOn($date)) {
                $day['status'] = $row ? 'worked (day off)' : 'day off';
            } elseif ($date->gt($today) || ($startDate && $date->lt($startDate))) {
                $day['status'] = $excused['am'] && $excused['am'] === $excused['pm'] ? $excused['am'] : '';
            } elseif ($schedule->isStraight()) {
                $this->shiftDay($day, $date, $schedule, $excused, $now, $totals);
            } else {
                $this->splitDay($day, $date, $schedule, $excused, $today, $totals);
            }

            $days[] = $day;
        }

        return [
            'employee' => $employee,
            'month' => $first,
            'schedule' => $schedule,
            'days' => $days,
            'totals' => $totals,
            'signoff' => DtrSignoff::for($employee->id, $first->format('Y-m')),
            // Saved offline scans with something to check (wrong phone clock, sent late).
            'offline_to_check' => $offlineToCheck,
        ];
    }

    /** A morning-and-afternoon day. */
    private function splitDay(array &$day, Carbon $date, Schedule $schedule, array $excused, Carbon $today, array &$totals): void
    {
        $scheduled = fn (string $key) => Carbon::parse($date->toDateString() . ' ' . $schedule->$key);
        // Whole minutes from $from to $to, or 0 if $to isn't later.
        $gap = fn (?Carbon $from, ?Carbon $to) => $from && $to && $to->gt($from) ? (int) floor($from->diffInMinutes($to)) : 0;

        if ($schedule->isFlexible()) {
            // Flexible hours: late only means arriving after the latest time in (for an
            // afternoon-only day, after the afternoon start). A late return from lunch
            // isn't lateness: it only matters if it leaves the day short, as undertime.
            $day['late'] = $day['amin']
                ? $schedule->lateMinutes($scheduled('flex_until'), $day['amin'])
                : $schedule->lateMinutes($scheduled('pm_in'), $day['pmin']);
        } else {
            // Late: arrived after the start of the morning or of the afternoon, beyond any grace period.
            $day['late'] = $schedule->lateMinutes($scheduled('am_in'), $day['amin']) + $schedule->lateMinutes($scheduled('pm_in'), $day['pmin']);
        }

        if ($schedule->isFlexible()) {
            // Undertime: fewer minutes worked than scheduled for the sessions attended.
            // Time before the earliest start doesn't count; a session without its out
            // scan counts in full, as with fixed hours.
            $required = 0;
            $worked = 0;
            foreach ([['amin', 'amout', 'am_in', 'am_out'], ['pmin', 'pmout', 'pm_in', 'pm_out']] as [$in, $out, $from, $to]) {
                if (!$day[$in]) {
                    continue;
                }
                $span = $gap($scheduled($from), $scheduled($to));
                $required += $span;
                $worked += $day[$out] ? $gap($day[$in]->max($scheduled($from)), $day[$out]) : $span;
            }
            $day['undertime'] = max(0, $required - $worked);
        } else {
            // Undertime: left before the end of the morning / afternoon.
            $day['undertime'] = $gap($day['amout'], $scheduled('am_out')) + $gap($day['pmout'], $scheduled('pm_out'));
        }

        $isToday = $date->eq($today);
        $state = [];
        foreach (['am' => (bool) $day['amin'], 'pm' => (bool) $day['pmin']] as $half => $attended) {
            if ($attended) {
                $state[$half] = 'present';
                $totals['present'] += 0.5;
            } elseif ($excused[$half]) {
                $state[$half] = $excused[$half];
                if ($excused[$half . '_leave']) {
                    $totals['leave'] += 0.5;
                }
            } elseif ($isToday) {
                // Today's scans may still be to come.
                $state[$half] = 'pending';
            } else {
                $state[$half] = 'absent';
                $totals['absent'] += 0.5;
            }
        }

        $day['status'] = $this->splitLabel($state['am'], $state['pm']);

        $totals['late_minutes'] += $day['late'];
        $totals['late_count'] += $day['late'] > 0 ? 1 : 0;
        $totals['undertime_minutes'] += $day['undertime'];
    }

    private function splitLabel(string $am, string $pm): string
    {
        if ($am === $pm) {
            // present, absent, or the same leave / holiday all day
            return $am === 'pending' ? 'no scan yet' : $am;
        }
        if ($am === 'present' && in_array($pm, ['absent', 'pending'], true)) {
            return 'half day (AM)';
        }
        if ($pm === 'present' && in_array($am, ['absent', 'pending'], true)) {
            return 'half day (PM)';
        }

        $show = fn ($s) => $s === 'pending' ? 'no scan yet' : $s;

        return 'AM ' . $show($am) . ' · PM ' . $show($pm);
    }

    /** A straight shift (one time in, one time out). */
    private function shiftDay(array &$day, Carbon $date, Schedule $schedule, array $excused, Carbon $now, array &$totals): void
    {
        [$start, $end] = $schedule->shiftWindow($date);
        $in = $day['amin'];
        $out = $day['pmout'];

        if ($in) {
            if ($schedule->isFlexible()) {
                // Arrive by the latest time in, then work the shift's length.
                $latest = Carbon::parse($date->toDateString() . ' ' . $schedule->flex_until);
                if ($latest->lt($start)) {
                    $latest->addDay();
                }
                $day['late'] = $schedule->lateMinutes($latest, $in);
                $required = (int) floor($start->diffInMinutes($end));
                $worked = $out && $out->gt($in) ? (int) floor($in->max($start)->diffInMinutes($out)) : $required;
                $day['undertime'] = max(0, $required - $worked);
            } else {
                $day['late'] = $schedule->lateMinutes($start, $in);
                $day['undertime'] = $out && $out->lt($end) ? (int) floor($out->diffInMinutes($end)) : 0;
            }
            $totals['present'] += 1;
            $day['status'] = $out || $now->lt($end) ? 'present' : 'present (no time out)';
            $totals['late_minutes'] += $day['late'];
            $totals['late_count'] += $day['late'] > 0 ? 1 : 0;
            $totals['undertime_minutes'] += $day['undertime'];
        } elseif ($excused['am'] || $excused['pm']) {
            // Any holiday or leave on the day the shift starts covers the shift.
            $day['status'] = $excused['am'] ?: $excused['pm'];
            if ($excused['am_leave'] || $excused['pm_leave']) {
                $totals['leave'] += 1;
            }
        } elseif ($now->lt($end)) {
            $day['status'] = 'no scan yet';
        } else {
            $day['status'] = 'absent';
            $totals['absent'] += 1;
        }
    }

    /**
     * @return array{am: ?string, pm: ?string, am_leave: bool, pm_leave: bool}
     */
    private function excused(Carbon $date, array $holidays, $leaves): array
    {
        $result = ['am' => null, 'pm' => null, 'am_leave' => false, 'pm_leave' => false];

        foreach ($holidays[$date->toDateString()] ?? [] as $holiday) {
            foreach ($holiday['half'] ? [$holiday['half']] : ['am', 'pm'] as $half) {
                $result[$half] ??= $holiday['name'];
            }
        }

        foreach ($leaves as $leave) {
            if ($date->between($leave->start_date->copy()->startOfDay(), $leave->end_date->copy()->endOfDay())) {
                foreach ($leave->half ? [$leave->half] : ['am', 'pm'] as $half) {
                    if (!$result[$half]) {
                        $result[$half] = $leave->type;
                        $result[$half . '_leave'] = true;
                    }
                }
            }
        }

        return $result;
    }

    /** @return array<string, array<int, array{name: string, half: ?string}>> keyed by Y-m-d */
    private function holidays(Carbon $first, Carbon $last): array
    {
        $holidays = [];

        foreach (Holiday::whereBetween('date', [$first->toDateString(), $last->toDateString()])->get() as $holiday) {
            $holidays[$holiday->date->toDateString()][] = ['name' => 'holiday: ' . $holiday->name, 'half' => $holiday->half];
        }

        // Dates listed in ATTENDANCE_HOLIDAYS on the server.
        foreach (config('attendance.holidays') as $date) {
            $holidays[$date][] = ['name' => 'holiday', 'half' => null];
        }

        return $holidays;
    }

    private function time($value): ?Carbon
    {
        return $value ? Carbon::parse($value) : null;
    }
}
