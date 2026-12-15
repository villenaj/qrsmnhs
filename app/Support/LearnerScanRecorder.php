<?php

namespace App\Support;

use App\Models\Student;
use App\Models\StudentScan;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Records a learner's gate scan.
 *
 * A day's scans alternate: the first is an arrival, the next a departure, the
 * next an arrival again (back from lunch), and so on. A scan saved offline that
 * arrives after later ones is put in its place and the directions are worked
 * out again in time order.
 *
 * Returns ['status' => recorded|duplicate, 'slot' => in|out, 'time' => Carbon, 'message', 'scan' => StudentScan]
 */
class LearnerScanRecorder
{
    public function record(Student $student, Carbon $at): array
    {
        return DB::transaction(function () use ($student, $at) {
            $date = $at->toDateString();
            $window = config('attendance.duplicate_minutes') * 60;

            $scans = StudentScan::where('student_id', $student->id)->where('date', $date)->lockForUpdate()->get();
            foreach ($scans as $scan) {
                if (abs($scan->scanned_at->diffInSeconds($at)) < $window) {
                    return [
                        'status' => 'duplicate',
                        'slot' => $scan->direction,
                        'time' => $scan->scanned_at,
                        'message' => StudentScan::label($scan->direction) . ' already recorded at ' . $scan->scanned_at->format('g:i A') . '.',
                        'scan' => $scan,
                    ];
                }
            }

            $scan = StudentScan::create(['student_id' => $student->id, 'date' => $date, 'scanned_at' => $at, 'direction' => StudentScan::IN]);
            self::renumber($student->id, $date);
            $scan->refresh();

            return [
                'status' => 'recorded',
                'slot' => $scan->direction,
                'time' => $at,
                'message' => $scan->direction === StudentScan::IN ? 'Arrival recorded.' : 'Departure recorded.',
                'scan' => $scan,
            ];
        });
    }

    /** Gives a day's scans alternating directions in time order. */
    public static function renumber(int $studentId, string $date): void
    {
        $scans = StudentScan::where('student_id', $studentId)->where('date', $date)->orderBy('scanned_at')->orderBy('id')->get();

        foreach ($scans->values() as $i => $scan) {
            $direction = $i % 2 === 0 ? StudentScan::IN : StudentScan::OUT;
            if ($scan->direction !== $direction) {
                $scan->direction = $direction;
                $scan->save();
            }
        }
    }
}
