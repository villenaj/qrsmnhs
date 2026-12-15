<?php

namespace App\Support;

use App\Models\attendance;
use App\Models\employee;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Records one QR scan into today's attendance row for an employee.
 *
 * Returns ['status' => recorded|duplicate|complete, 'slot' => ..., 'time' => Carbon, 'message' => ...]
 */
class AttendanceRecorder
{
    public const SLOTS = [
        'amin' => 'AM in',
        'amout' => 'AM out',
        'pmin' => 'PM in',
        'pmout' => 'PM out',
    ];

    public function record(employee $employee, ?Carbon $now = null): array
    {
        $now = $now ?: Carbon::now();

        return DB::transaction(function () use ($employee, $now) {
            $row = attendance::where('idemp', $employee->id)
                ->whereDate('date', $now->toDateString())
                ->lockForUpdate()
                ->first();

            if (!$row) {
                $row = new attendance(['idemp' => $employee->id, 'date' => $now->toDateString()]);
            }

            // Ignore a repeat scan within the duplicate window.
            [$lastSlot, $last] = $this->lastScan($row);
            if ($last && $last->diffInMinutes($now) < config('attendance.duplicate_minutes')) {
                return [
                    'status' => 'duplicate',
                    'slot' => $lastSlot,
                    'time' => $last,
                    'message' => self::SLOTS[$lastSlot] . ' already recorded at ' . $last->format('h:i A') . '.',
                ];
            }

            $slot = $this->nextSlot($row, $now);
            if (!$slot) {
                return [
                    'status' => 'complete',
                    'slot' => null,
                    'time' => $now,
                    'message' => $now->format('H:i') < config('attendance.noon')
                        ? 'Morning attendance is already complete.'
                        : 'Attendance for today is already complete.',
                ];
            }

            $row->$slot = $now->format('Y-m-d H:i:s');
            $row->save();

            return [
                'status' => 'recorded',
                'slot' => $slot,
                'time' => $now,
                'message' => self::SLOTS[$slot] . ' recorded.',
            ];
        });
    }

    private function nextSlot(attendance $row, Carbon $now): ?string
    {
        $time = $now->format('H:i');

        if ($time < config('attendance.noon')) {
            if (!$row->amin) return 'amin';
            if (!$row->amout) return 'amout';
            return null;
        }

        if ($time < config('attendance.pm_start') && $row->amin && !$row->amout) {
            return 'amout';
        }

        if (!$row->pmin) return 'pmin';
        if (!$row->pmout) return 'pmout';
        return null;
    }

    /**
     * @return array{0: ?string, 1: ?Carbon} the most recent slot filled today and its time
     */
    private function lastScan(attendance $row): array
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
