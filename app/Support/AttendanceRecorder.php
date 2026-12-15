<?php

namespace App\Support;

use App\Models\Attendance;
use App\Models\Employee;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Records one QR scan into an employee's attendance.
 *
 * Split schedules (morning + afternoon) fill AM in, AM out, PM in and PM out in
 * turn, using the time of day to tell morning from afternoon. Straight shifts
 * fill a time in (stored as AM in) and a time out (stored as PM out); a night
 * shift's time out the next morning goes on the day the shift started.
 *
 * Scans saved on a phone while offline can arrive after later scans from another
 * gate. A scan earlier than ones already recorded is put in its place: the day's
 * (or shift's) times are sorted again and given their slots in order.
 *
 * Returns ['status' => recorded|duplicate|complete, 'slot', 'time' => Carbon, 'message', 'attendance' => ?Attendance]
 */
class AttendanceRecorder
{
    public const SLOTS = [
        'amin' => 'AM in',
        'amout' => 'AM out',
        'pmin' => 'PM in',
        'pmout' => 'PM out',
    ];

    public const SHIFT_SLOTS = [
        'amin' => 'Time in',
        'pmout' => 'Time out',
    ];

    /** A straight shift still open after this many hours is treated as forgotten. */
    private const MAX_SHIFT_HOURS = 20;

    public function record(Employee $employee, ?Carbon $now = null): array
    {
        $now = $now ?: Carbon::now();
        $schedule = $employee->workSchedule();

        return DB::transaction(fn () => $schedule->isStraight()
            ? $this->recordShift($employee, $now)
            : $this->recordSplit($employee, $now, $schedule->noon(), $schedule->afternoonStart()));
    }

    public static function slotLabel(?string $slot, Employee $employee): ?string
    {
        if (!$slot) {
            return null;
        }

        return $employee->workSchedule()->isStraight()
            ? (self::SHIFT_SLOTS[$slot] ?? self::SLOTS[$slot])
            : self::SLOTS[$slot];
    }

    private function recordSplit(Employee $employee, Carbon $now, string $noon, string $afternoonStart): array
    {
        $row = $this->row($employee, $now->toDateString());

        if ($duplicate = $this->duplicate($row, $now, self::SLOTS)) {
            return $duplicate;
        }

        [, $last] = self::lastScan($row);
        if ($last && $now->lt($last)) {
            return $this->insertSplitInOrder($row, $now, $noon, $afternoonStart);
        }

        $slot = $this->nextSplitSlot($row, $now->format('H:i'), $noon, $afternoonStart);
        if (!$slot) {
            return $this->result('complete', null, $now, $now->format('H:i') < $noon
                ? 'Morning attendance is already complete.'
                : 'Attendance for today is already complete.', $row->exists ? $row : null);
        }

        $row->$slot = $now->format('Y-m-d H:i:s');
        $row->save();

        return $this->result('recorded', $slot, $now, self::SLOTS[$slot] . ' recorded.', $row);
    }

    /** An earlier scan arriving late: sort the day's times again and give each its slot. */
    private function insertSplitInOrder(Attendance $row, Carbon $now, string $noon, string $afternoonStart): array
    {
        $times = [$now];
        foreach (array_keys(self::SLOTS) as $slot) {
            if ($row->$slot) {
                $times[] = Carbon::parse($row->$slot);
            }
        }
        usort($times, fn (Carbon $a, Carbon $b) => $a <=> $b);

        $sorted = new Attendance;
        $placed = null;
        foreach ($times as $time) {
            $slot = $this->nextSplitSlot($sorted, $time->format('H:i'), $noon, $afternoonStart);
            if (!$slot) {
                // The times don't fit four slots: leave the day as it is for a timekeeper.
                return $this->result('complete', null, $now, 'This scan came in late and doesn\'t fit the day\'s other scans. A timekeeper should check this day.', $row);
            }
            $sorted->$slot = $time->format('Y-m-d H:i:s');
            if ($time === $now) {
                $placed = $slot;
            }
        }

        foreach (array_keys(self::SLOTS) as $slot) {
            $row->$slot = $sorted->$slot;
        }
        $row->save();

        return $this->result('recorded', $placed, $now, self::SLOTS[$placed] . ' recorded.', $row);
    }

    private function recordShift(Employee $employee, Carbon $now): array
    {
        // Rows that could share a shift with this scan.
        $nearby = Attendance::where('idemp', $employee->id)
            ->whereBetween('date', [$now->copy()->subDay()->toDateString(), $now->copy()->addDay()->toDateString()])
            ->orderBy('date')
            ->lockForUpdate()
            ->get();
        foreach ($nearby as $row) {
            foreach (['amin', 'pmout'] as $slot) {
                if ($row->$slot && Carbon::parse($row->$slot)->gt($now)) {
                    return $this->insertShiftInOrder($employee, $nearby, $now);
                }
            }
        }

        // An open shift (timed in, not out) from today or yesterday is closed by this scan.
        $open = Attendance::where('idemp', $employee->id)
            ->whereIn('date', [$now->toDateString(), $now->copy()->subDay()->toDateString()])
            ->whereNotNull('amin')
            ->whereNull('pmout')
            ->orderByDesc('date')
            ->lockForUpdate()
            ->first();

        if ($open && Carbon::parse($open->amin)->lte($now) && Carbon::parse($open->amin)->diffInHours($now) < self::MAX_SHIFT_HOURS) {
            if ($duplicate = $this->duplicate($open, $now, self::SHIFT_SLOTS)) {
                return $duplicate;
            }
            $open->pmout = $now->format('Y-m-d H:i:s');
            $open->save();

            return $this->result('recorded', 'pmout', $now, 'Time out recorded.', $open);
        }

        $row = $this->row($employee, $now->toDateString());
        if ($duplicate = $this->duplicate($row, $now, self::SHIFT_SLOTS)) {
            return $duplicate;
        }
        if ($row->amin) {
            return $this->result('complete', null, $now, 'This shift already has a time in and a time out.', $row);
        }

        $row->amin = $now->format('Y-m-d H:i:s');
        $row->save();

        return $this->result('recorded', 'amin', $now, 'Time in recorded.', $row);
    }

    /**
     * An earlier scan arriving late for a shift worker: pair all nearby times again
     * in order (time in, then a time out within the shift limit) and rewrite the rows.
     */
    private function insertShiftInOrder(Employee $employee, $nearby, Carbon $now): array
    {
        $needsCheck = fn () => $this->result('complete', null, $now, 'This scan came in late and doesn\'t fit the other scans. A timekeeper should check these days.', null);

        $times = [$now];
        foreach ($nearby as $row) {
            if ($row->amout || $row->pmin || ($row->pmout && !$row->amin)) {
                return $needsCheck();
            }
            foreach (['amin', 'pmout'] as $slot) {
                if ($row->$slot) {
                    $time = Carbon::parse($row->$slot);
                    if (abs($time->diffInMinutes($now)) < config('attendance.duplicate_minutes')) {
                        return $this->result('duplicate', $slot, $time, self::SHIFT_SLOTS[$slot] . ' already recorded at ' . $time->format('g:i A') . '.', $row);
                    }
                    $times[] = $time;
                }
            }
        }
        usort($times, fn (Carbon $a, Carbon $b) => $a <=> $b);

        // date => ['amin' => Carbon, 'pmout' => ?Carbon]
        $shifts = [];
        $open = null;
        $placed = null;
        foreach ($times as $time) {
            if ($open !== null && $shifts[$open]['amin']->diffInHours($time) < self::MAX_SHIFT_HOURS) {
                $shifts[$open]['pmout'] = $time;
                $slot = 'pmout';
                $date = $open;
                $open = null;
            } else {
                $date = $time->toDateString();
                if (isset($shifts[$date])) {
                    return $needsCheck();
                }
                $shifts[$date] = ['amin' => $time, 'pmout' => null];
                $slot = 'amin';
                $open = $date;
            }
            if ($time === $now) {
                $placed = [$slot, $date];
            }
        }

        $rows = $nearby->keyBy(fn ($row) => Carbon::parse($row->date)->toDateString());
        foreach ($shifts as $date => $shift) {
            $row = $rows->get($date) ?? new Attendance(['idemp' => $employee->id, 'date' => $date]);
            $row->amin = $shift['amin']->format('Y-m-d H:i:s');
            $row->pmout = $shift['pmout']?->format('Y-m-d H:i:s');
            $row->save();
            $rows->put($date, $row);
        }
        foreach ($rows as $date => $row) {
            if (!isset($shifts[$date])) {
                // Its scan now belongs to another day's shift.
                $row->delete();
            }
        }

        [$slot, $date] = $placed;

        return $this->result('recorded', $slot, $now, self::SHIFT_SLOTS[$slot] . ' recorded.', $rows->get($date));
    }

    private function row(Employee $employee, string $date): Attendance
    {
        return Attendance::where('idemp', $employee->id)
            ->whereDate('date', $date)
            ->lockForUpdate()
            ->first()
            ?? new Attendance(['idemp' => $employee->id, 'date' => $date]);
    }

    /** A repeat scan within the duplicate window of any recorded scan is ignored. */
    private function duplicate(Attendance $row, Carbon $now, array $labels): ?array
    {
        foreach (array_keys(self::SLOTS) as $slot) {
            if (!$row->$slot) {
                continue;
            }
            $time = Carbon::parse($row->$slot);
            if (abs($time->diffInMinutes($now)) < config('attendance.duplicate_minutes')) {
                return $this->result('duplicate', $slot, $time, ($labels[$slot] ?? self::SLOTS[$slot]) . ' already recorded at ' . $time->format('g:i A') . '.', $row);
            }
        }

        return null;
    }

    private function nextSplitSlot(Attendance $row, string $time, string $noon, string $afternoonStart): ?string
    {
        if ($time < $noon) {
            if (!$row->amin) return 'amin';
            if (!$row->amout) return 'amout';
            return null;
        }

        if ($time < $afternoonStart && $row->amin && !$row->amout) {
            return 'amout';
        }

        if (!$row->pmin) return 'pmin';
        if (!$row->pmout) return 'pmout';
        return null;
    }

    private function result(string $status, ?string $slot, Carbon $time, string $message, ?Attendance $row): array
    {
        return ['status' => $status, 'slot' => $slot, 'time' => $time, 'message' => $message, 'attendance' => $row];
    }

    /**
     * @return array{0: ?string, 1: ?Carbon} the most recent slot filled on the row and its time
     */
    public static function lastScan(Attendance $row): array
    {
        $lastSlot = null;
        $last = null;
        foreach (array_keys(self::SLOTS) as $slot) {
            if ($row->$slot) {
                $time = Carbon::parse($row->$slot);
                if (!$last || $time->gt($last)) {
                    $lastSlot = $slot;
                    $last = $time;
                }
            }
        }

        return [$lastSlot, $last];
    }
}
