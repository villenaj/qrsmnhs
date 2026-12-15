<?php

namespace App\Support;

use App\Models\Holiday;
use App\Models\Student;
use App\Models\StudentScan;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * A month of learners' gate attendance, the way School Form 2 counts it.
 *
 * A school day is a working day (ATTENDANCE_WORKDAYS) that isn't a whole-day
 * holiday or suspension. A learner with any scan on a day is present, and late
 * if the first scan is after LEARNER_CLASS_START. A past school day with no scan
 * is an absence; today isn't counted until it's over.
 */
class LearnerMonth
{
    public const PRESENT = 'present';
    public const LATE = 'late';
    public const ABSENT = 'absent';
    public const WAITING = 'waiting';

    /**
     * @param Collection<int, Student> $students
     * @return array{
     *   month: Carbon,
     *   days: array<string, array{date: Carbon, type: string, name: ?string}>,
     *   rows: array<int, array{student: Student, days: array<string, array{status: ?string, in: ?Carbon, out: ?Carbon, scans: int}>, present: int, late: int, absent: int}>
     * }
     */
    public static function build(Collection $students, Carbon $month): array
    {
        $first = $month->copy()->startOfMonth();
        $last = $month->copy()->endOfMonth();
        $today = Carbon::today();
        $holidays = self::holidays($first, $last);
        $workdays = config('attendance.workdays');
        $start = config('attendance.learner_start');

        $days = [];
        for ($date = $first->copy(); $date->lte($last); $date->addDay()) {
            $key = $date->toDateString();
            $type = match (true) {
                !in_array($date->dayOfWeekIso, $workdays, true) => 'off',
                isset($holidays[$key]) => 'holiday',
                $date->gt($today) => 'future',
                default => 'school',
            };
            $days[$key] = ['date' => $date->copy(), 'type' => $type, 'name' => $holidays[$key] ?? null];
        }

        $scans = StudentScan::whereIn('student_id', $students->pluck('id'))
            ->whereBetween('date', [$first->toDateString(), $last->toDateString()])
            ->orderBy('scanned_at')->orderBy('id')
            ->get()
            ->groupBy(fn (StudentScan $scan) => $scan->student_id . '|' . $scan->date->toDateString());

        $rows = [];
        foreach ($students as $student) {
            $row = ['student' => $student, 'days' => [], 'present' => 0, 'late' => 0, 'absent' => 0];
            foreach ($days as $key => $day) {
                $list = $scans[$student->id . '|' . $key] ?? collect();
                $in = $list->first()?->scanned_at;
                $lastScan = $list->last();
                $out = $lastScan && $lastScan->direction === StudentScan::OUT ? $lastScan->scanned_at : null;

                $status = null;
                if ($in) {
                    $status = $in->format('H:i') > $start ? self::LATE : self::PRESENT;
                    // present counts late arrivals too; late is how many of them were late.
                    if ($day['type'] === 'school') {
                        $row['present']++;
                        if ($status === self::LATE) {
                            $row['late']++;
                        }
                    }
                } elseif ($day['type'] === 'school') {
                    if ($day['date']->lt($today)) {
                        $status = self::ABSENT;
                        $row['absent']++;
                    } else {
                        $status = self::WAITING;
                    }
                }

                $row['days'][$key] = ['status' => $status, 'in' => $in, 'out' => $out, 'scans' => $list->count()];
            }
            $rows[] = $row;
        }

        return ['month' => $first, 'days' => $days, 'rows' => $rows];
    }

    /** Whole-day holidays and suspensions: Y-m-d => name. */
    private static function holidays(Carbon $first, Carbon $last): array
    {
        $holidays = [];
        foreach (Holiday::whereBetween('date', [$first->toDateString(), $last->toDateString()])->whereNull('half')->get() as $holiday) {
            $holidays[$holiday->date->toDateString()] = $holiday->name;
        }
        foreach (config('attendance.holidays') as $date) {
            $holidays[$date] ??= 'Holiday';
        }

        return $holidays;
    }

    /** "2027-03" → that month; anything else → this month. Never later than this month. */
    public static function month(?string $value): Carbon
    {
        $month = ($value && preg_match('/^\d{4}-\d{2}$/', $value)) ? Carbon::createFromFormat('Y-m-d', $value . '-01')->startOfDay() : Carbon::today()->startOfMonth();

        return $month->gt(Carbon::today()) ? Carbon::today()->startOfMonth() : $month;
    }
}
